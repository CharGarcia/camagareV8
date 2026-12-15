<div class="modal fade" id="modalRolEmp" tabindex="-1" aria-hidden="true" style="z-index:1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-person-badge me-2 text-primary"></i>
                    <span id="rolemp_nombre">Empleado</span>
                    <span class="text-muted small ms-2" id="rolemp_ident"></span>
                </h5>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="rolemp_pdf" title="PDF del rol"><i class="bi bi-file-earmark-pdf"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="rolemp_recibo" title="Recibo para firmar"><i class="bi bi-pen"></i></button>
                    <button type="button" class="btn btn-outline-success btn-sm px-2" id="rolemp_excel" title="Exportar Excel"><i class="bi bi-file-earmark-excel"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-info" id="rolemp_email" title="Enviar por correo"><i class="bi bi-envelope"></i></button>
                    <button type="button" class="btn-close shadow-none ms-1" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><a class="nav-link active py-2 small" data-bs-toggle="tab" href="#rolemp-general" role="tab"><i class="bi bi-cash-coin me-1"></i>General</a></li>
                    <?php // Provisiones y Asiento solo aplican al rol MENSUAL: en quincena/semana el JS los oculta (solo_mensual). ?>
                    <li class="nav-item" data-solo-mensual="1"><a class="nav-link py-2 small" data-bs-toggle="tab" href="#rolemp-prov" role="tab"><i class="bi bi-piggy-bank me-1"></i>Provisiones</a></li>
                    <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                    <li class="nav-item" data-solo-mensual="1"><a class="nav-link py-2 small" data-bs-toggle="tab" href="#rolemp-asiento" role="tab"><i class="bi bi-journal-text me-1"></i>Asiento contable</a></li>
                    <?php endif; ?>
                    <li class="nav-item"><a class="nav-link py-2 small" data-bs-toggle="tab" href="#rolemp-asist" role="tab"><i class="bi bi-clock-history me-1"></i>Asistencia</a></li>
                    <li class="nav-item"><a class="nav-link py-2 small" id="rolemp-tab-pago" data-bs-toggle="tab" href="#rolemp-pago" role="tab"><i class="bi bi-cash-stack me-1"></i>Pago <span id="rolemp_pago_badge" class="badge ms-1 d-none"></span></a></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="rolemp-general" role="tabpanel"><div id="rolemp_general_body"></div></div>
                    <div class="tab-pane fade" id="rolemp-prov" role="tabpanel"><div id="rolemp_prov_body"></div></div>
                    <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                    <div class="tab-pane fade" id="rolemp-asiento" role="tabpanel"><div id="rolemp_asiento_body"></div></div>
                    <?php endif; ?>
                    <div class="tab-pane fade" id="rolemp-asist" role="tabpanel"><div id="rolemp_asist_body"></div></div>
                    <div class="tab-pane fade" id="rolemp-pago" role="tabpanel"><div id="rolemp_pago_body"></div></div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top p-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button>
            </div>
        </div>
    </div>
</div>
