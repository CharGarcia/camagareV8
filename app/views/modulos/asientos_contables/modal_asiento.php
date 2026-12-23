<!-- Modal Asiento Contable -->
<div class="modal fade" id="modalAsientoContable" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width: 1400px; width: 95%;">
        <div class="modal-content border-0 shadow-lg">
            <form id="formAsientoContable" onsubmit="event.preventDefault(); window.ASIENTO_guardar();">
                <div class="modal-header bg-light border-bottom px-4 py-3">
                    <h5 class="modal-title fw-bold mb-0">
                        <i class="bi bi-journal-check me-2 text-primary"></i> <span id="asientoModalTitle">Asiento Contable</span>
                    </h5>
                    <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="px-4 py-2 bg-light border-bottom gap-1 align-items-center flex-wrap d-none" style="display:flex;" id="asientoBarraAcciones">
                    <button type="button" class="btn btn-outline-danger btn-sm px-2" onclick="window.ASIENTO_exportarPdf()" title="Exportar PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                    <button type="button" class="btn btn-outline-success btn-sm px-2" onclick="window.ASIENTO_exportarExcel()" title="Exportar Excel"><i class="bi bi-file-earmark-excel"></i></button>
                    <div class="vr mx-1"></div>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-2 d-none" id="btnDuplicarAsiento" onclick="window.ASIENTO_duplicar()" title="Duplicar asiento (solo tipo Diario)"><i class="bi bi-copy"></i> Duplicar</button>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2 d-none" id="btnVerDocumentoOrigenAsiento" onclick="window.ASIENTO_verDocumentoOrigen()" title="Ver documento origen"><i class="bi bi-file-earmark-text"></i> Ver Documento</button>
                </div>
                <div class="modal-body px-4 py-3">
                    <input type="hidden" id="asiento_id" name="id">
                    <input type="hidden" id="asiento_modulo_origen" name="modulo_origen" value="manual">
                    <input type="hidden" id="asiento_id_referencia_origen" name="id_referencia_origen" value="">
                    <!-- Id del asiento de Diario del que este es copia (solo al duplicar). -->
                    <input type="hidden" id="asiento_duplicado_de" name="duplicado_de" value="">

                    <!-- Cabecera -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label small fw-medium mb-1">Fecha <span class="text-danger">*</span></label>
                            <input type="date" class="form-control form-control-sm" id="asiento_fecha" name="fecha_asiento" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium mb-1">Tipo Comprobante</label>
                            <!-- Solo en asientos manuales; en los demás se ve el tipo, sin poder cambiarlo. -->
                            <select class="form-select form-select-sm d-none" id="asiento_tipo_select" onchange="window.ASIENTO_cambiarTipo(this.value)">
                                <option value="diario">Diario</option>
                                <option value="apertura">Apertura (saldos iniciales)</option>
                            </select>
                            <input type="text" class="form-control form-control-sm bg-light text-capitalize" id="asiento_tipo_label" readonly tabindex="-1">
                            <input type="hidden" id="asiento_tipo" name="tipo_comprobante">
                            <div class="form-text small mt-1 d-none" id="asiento_tipo_ayuda">Solo cuentas de activo, pasivo y patrimonio. Use la fecha en que empieza, normalmente el 01-01.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium mb-1">Nro. Comprobante</label>
                            <input type="text" class="form-control form-control-sm bg-light text-primary fw-bold" id="asiento_numero" name="numero_comprobante" placeholder="(Automático)" readonly tabindex="-1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium mb-1">Estado</label>
                            <input type="text" class="form-control form-control-sm bg-light text-capitalize" id="asiento_estado_label" readonly tabindex="-1">
                            <input type="hidden" id="asiento_estado" name="estado">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-medium mb-1">Concepto / Glosa <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="asiento_concepto" name="concepto" required placeholder="Concepto general del asiento...">
                        </div>
                        <!-- Documento que originó el asiento (solo lectura): factura de compra,
                             nota de crédito en compras, ingreso… con su número y tercero. -->
                        <div class="col-md-5">
                            <label class="form-label small fw-medium mb-1">Documento origen</label>
                            <input type="text" class="form-control form-control-sm bg-light fw-semibold text-truncate" id="asiento_documento_origen" readonly tabindex="-1" value="Asiento manual (sin documento)">
                        </div>
                    </div>

                    <!-- Detalles -->
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold mb-0">Detalles del Asiento</h6>
                    </div>
                    <div class="border rounded-3 bg-white shadow-sm">
                        <div class="table-responsive" style="overflow: visible !important;">
                            <table class="table table-sm table-bordered mb-0 align-middle" id="tablaAsientoDetalles">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="min-width: 250px;">Cuenta Contable</th>
                                    <th style="min-width: 150px;" class="asiento-col-centro">Centro Costo</th>
                                    <th style="min-width: 150px;" class="asiento-col-proyecto">Proyecto</th>
                                    <th style="min-width: 150px;">Documento/Ref</th>
                                    <th style="min-width: 200px;">Detalle</th>
                                    <th style="width: 130px;" class="text-end">Debe</th>
                                    <th style="width: 130px;" class="text-end">Haber</th>
                                    <th style="width: 40px;" class="text-center"></th>
                                    <th style="width: 40px;" class="text-center small asiento-col-saldo d-none" title="Saldo inicial y final de la cuenta en este asiento, igual que en el Mayor">Saldos</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyAsientoDetalles">
                                <!-- Filas dinámicas -->
                            </tbody>
                            <tfoot class="table-light sticky-bottom">
                                <tr>
                                    <td colspan="5" class="text-end fw-bold asiento-colspan-etiqueta">TOTALES</td>
                                    <td class="text-end fw-bold text-success fs-6" id="asientoTotalDebe">$0.00</td>
                                    <td class="text-end fw-bold text-danger fs-6" id="asientoTotalHaber">$0.00</td>
                                    <td></td>
                                    <td class="asiento-col-saldo d-none"></td>
                                </tr>
                                <tr>
                                    <td colspan="5" class="text-end fw-bold text-muted small asiento-colspan-etiqueta">DIFERENCIA</td>
                                    <td colspan="2" class="text-center fw-bold fs-6" id="asientoDiferencia">$0.00</td>
                                    <td></td>
                                    <td class="asiento-col-saldo d-none"></td>
                                </tr>
                                <!-- Cuadre contra el documento origen: solo aparece en asientos que
                                     vienen de un documento (factura, compra, ingreso…). -->
                                <tr id="asientoFilaCuadreDoc" class="d-none">
                                    <td colspan="5" class="text-end fw-bold text-muted small asiento-colspan-etiqueta" id="asientoCuadreDocEtiqueta">TOTAL DOCUMENTO</td>
                                    <td class="text-end fw-bold fs-6" id="asientoCuadreDocTotal">$0.00</td>
                                    <td colspan="2" class="small" id="asientoCuadreDocEstado"></td>
                                    <td class="asiento-col-saldo d-none"></td>
                                </tr>
                            </tfoot>
                        </table>
                        </div>
                        <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                            <button type="button" id="btnAgregarLineaAsiento" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold ms-2" onclick="window.ASIENTO_agregarFila()">
                                <i class="bi bi-plus-circle me-1"></i> Agregar línea
                            </button>
                            <div class="small fw-bold text-muted pe-3">
                                Items: <span id="m-count-items-asiento">0</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top px-4 py-3 d-flex justify-content-between">
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger btn-sm d-none" id="btnAnularAsiento" onclick="window.ASIENTO_anular()"><i class="bi bi-x-circle me-1"></i> Anular</button>
                        <button type="button" class="btn btn-outline-success btn-sm d-none" id="btnRestablecerAsiento" onclick="window.ASIENTO_restablecer()"><i class="bi bi-arrow-counterclockwise me-1"></i> Restablecer a contabilizado</button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm" id="btnGuardarAsiento">
                            <i class="bi bi-check2-circle me-1"></i> Guardar Asiento
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Autocomplete Dropdown Template -->
<template id="asientoCuentaAutocompleteTemplate">
    <div class="position-relative">
        <input type="text" class="form-control form-control-sm cuenta-search" placeholder="Buscar por código o nombre..." autocomplete="off">
        <input type="hidden" class="cuenta-id">
        <div class="list-group position-absolute shadow cuenta-results" style="z-index: 1050; max-height: 250px; min-width: 450px; max-width: 600px; width: max-content; overflow-y: auto; display: none;"></div>
    </div>
</template>
