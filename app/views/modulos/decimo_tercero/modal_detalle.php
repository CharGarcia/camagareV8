<?php
/** @var array $perm */
?>
<style>
    /* Solo se desplaza la tabla: barra de acciones, encabezado y pestaña quedan fijos */
    #modalDetalleDt .modal-body { display:flex; flex-direction:column; overflow:hidden; }
    #modalDetalleDt .modal-body > :not(.tab-content) { flex-shrink:0; }
    #modalDetalleDt .modal-body > .tab-content { flex:1 1 auto; min-height:0; display:flex; flex-direction:column; }
    #modalDetalleDt #dtTabDetalle.active { flex:1 1 auto; min-height:0; display:flex; flex-direction:column; }
    #modalDetalleDt #dtTabDetalle > * { flex-shrink:0; }
    #modalDetalleDt #dtTabDetalle > .table-responsive { flex:1 1 auto; flex-shrink:1; min-height:120px; overflow:auto; }
</style>
<div class="modal fade" id="modalDetalleDt" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="z-index:1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width:min(1700px, 97vw);">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-cash-coin me-2 text-primary"></i>Décimo Tercero <span id="dt_det_titulo" class="text-muted fw-normal"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0 position-relative">
                <div id="dt-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Cargando información...</div>
                </div>
                <input type="hidden" id="dt_det_id" value="">

                <!-- Barra de Acciones Superior -->
                <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                    <button type="button" class="btn btn-outline-danger btn-sm px-2" onclick="window.exportarBorradorPdf()" title="PDF borrador para revisar antes del Ministerio"><i class="bi bi-file-earmark-pdf"></i></button>
                    <div class="vr mx-1"></div>
                    <button type="button" class="btn btn-outline-success btn-sm" onclick="window.exportarCsv()" title="Archivo CSV para el Ministerio del Trabajo"><i class="bi bi-file-earmark-spreadsheet me-1"></i>CSV Ministerio</button>
                </div>

                <!-- Encabezado del décimo (antes pestaña Resumen) -->
                <div class="px-3 pt-3 pb-2 border-bottom bg-white">
                    <div class="alert alert-warning small py-2 px-3 mb-2 d-none" id="dt_aviso_recalculo"></div>
                    <div class="d-flex flex-wrap gap-4 small">
                        <div><span class="text-muted d-block">Año</span><b id="dt_r_anio">—</b></div>
                        <div><span class="text-muted d-block">Base de cálculo</span><b id="dt_r_base">—</b></div>
                        <div><span class="text-muted d-block">Período</span><b id="dt_r_periodo">—</b></div>
                        <div><span class="text-muted d-block">Fecha límite de pago</span><b id="dt_r_limite">—</b></div>
                        <div><span class="text-muted d-block">Empleados</span><b id="dt_r_empleados">—</b></div>
                        <div><span class="text-muted d-block">Total calculado</span><b id="dt_r_total" class="text-success">—</b></div>
                        <div><span class="text-muted d-block">Pagado</span><b id="dt_r_pagado" class="text-primary">—</b></div>
                    </div>
                    <div class="small text-muted mt-2">
                        <i class="bi bi-info-circle me-1 text-info"></i>El pago se hace desde <b>Egresos → Nómina</b>, igual que un anticipo:
                        ahí aparece cada empleado con su valor pendiente (los que mensualizan no aparecen, ya se les pagó en el rol).
                        Ese egreso debita la cuenta "Décimo Tercero por Pagar" provisionada mes a mes en el rol, así que no se duplica el gasto.
                    </div>
                </div>

                <ul class="nav nav-tabs px-3 pt-2" id="dtDetTabs">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#dtTabDetalle" type="button">Detalle</button></li>
                </ul>

                <div class="tab-content p-3">
                    <div class="tab-pane fade show active" id="dtTabDetalle">
                        <div id="dt_aviso_meses" class="alert alert-warning small py-2 d-none"></div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0 text-nowrap" id="dt_tabla_empleados">
                                <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                                    <tr>
                                        <th>Identificación</th>
                                        <th style="min-width:170px;">Nombres</th>
                                        <th style="min-width:170px;">Apellidos</th>
                                        <th class="text-center">Días</th>
                                        <th class="text-center" title="Meses del período que tienen rol mensual en el sistema, frente a los meses laborados">Meses con rol</th>
                                        <th class="text-end" title="Lo que suman los roles mensuales del sistema">Ganado en roles</th>
                                        <th class="text-end" title="Lo ganado en los meses que no tienen rol en el sistema">Fuera del sistema</th>
                                        <th class="text-end">Total Ganado</th>
                                        <th class="text-end">Valor</th>
                                        <th class="text-end">Pagado</th>
                                        <th class="text-center">Mensualiza</th>
                                        <th style="min-width:170px;">Tipo Pago</th>
                                        <th class="text-center">Discap.</th>
                                        <th class="text-end" style="min-width:95px;">Retención</th>
                                    </tr>
                                </thead>
                                <tbody id="dt_tbody_empleados"></tbody>
                            </table>
                        </div>
                        <div class="small text-muted mt-2">Los cambios en esta tabla se guardan automáticamente al salir del campo. <b>Total Ganado</b> = Ganado en roles + Fuera del sistema, y el Valor es ese total ÷ 12. Use <b>Fuera del sistema</b> para el empleado que ya trabajaba antes de usar el sistema: escriba lo que ganó en los meses que no tienen rol aquí, o use la varita <i class="bi bi-magic text-warning"></i> para tomar el valor sugerido (sueldo base × meses sin rol). Lo que usted escribe o acepta se conserva al recalcular. Con la base <b>Solo IESS</b> el sistema pone ese valor sugerido por sí solo <i class="bi bi-cpu text-info"></i> y lo vuelve a calcular en cada recálculo.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div>
                    <?php if (!empty($perm['eliminar'])): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm px-3" id="btnAnularDt" onclick="window.anularDecimoTercero()"><i class="bi bi-trash3 me-1"></i> Anular</button>
                    <?php endif; ?>
                </div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button>
                </div>
            </div>
        </div>
    </div>
</div>
