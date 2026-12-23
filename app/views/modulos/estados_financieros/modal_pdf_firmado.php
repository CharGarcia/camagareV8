<?php
/**
 * Ventana «PDF firmado» de Estados Financieros: quién firma electrónicamente el PDF del reporte.
 * JS: public/js/modulos/estados_financieros_pdf_firmado.js.
 */
?>
<div class="modal fade" id="modalPdfFirmado" tabindex="-1" aria-labelledby="modalPdfFirmadoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="formPdfFirmado" autocomplete="off">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="modalPdfFirmadoTitulo"><i class="bi bi-pen me-2 text-danger"></i>PDF con firma electrónica</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                <div id="pf-cargando" class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-1"></span> Revisando las firmas…</div>
                <div id="pf-contenido" class="d-none">
                    <div class="border rounded-3 p-2 mb-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="firma_representante" value="1" id="pf-representante">
                            <label class="form-check-label d-block" for="pf-representante">
                                <span class="fw-bold">Representante legal</span>
                                <span class="d-block" id="pf-representante-nombre"></span>
                                <span class="d-block text-muted">Firma con la firma electrónica de la empresa.</span>
                            </label>
                        </div>
                        <div class="text-danger mt-1 d-none" id="pf-representante-problema"></div>
                    </div>
                    <div class="border rounded-3 p-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="firma_contador_si" value="1" id="pf-contador">
                            <label class="form-check-label d-block" for="pf-contador">
                                <span class="fw-bold">Contador</span>
                                <span class="d-block" id="pf-contador-nombre"></span>
                                <span class="d-block text-muted">Firma con su propio archivo de firma electrónica.</span>
                            </label>
                        </div>
                        <div class="text-danger mt-1 d-none" id="pf-contador-problema"></div>
                        <div class="row g-2 mt-1 d-none" id="pf-contador-datos">
                            <div class="col-sm-7">
                                <label class="form-label small fw-bold mb-1 d-block" for="pf-archivo">Archivo (.p12 o .pfx)</label>
                                <input type="file" class="form-control form-control-sm" id="pf-archivo" name="firma_contador" accept=".p12,.pfx">
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label small fw-bold mb-1 d-block" for="pf-clave">Clave</label>
                                <input type="password" class="form-control form-control-sm" id="pf-clave" name="clave_contador" autocomplete="new-password">
                            </div>
                            <div class="col-12 text-muted">El archivo y la clave se usan solo para firmar ahora: no se guardan.</div>
                        </div>
                    </div>
                    <div class="text-muted mt-2">Quien no firme aquí queda con su nombre y la línea para firmar a mano.</div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-danger" id="pf-firmar" disabled><i class="bi bi-pen me-1"></i>Firmar y descargar</button>
            </div>
        </form>
    </div>
</div>
