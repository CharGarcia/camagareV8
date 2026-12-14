<?php
/**
 * Conciliación Bancaria › Cargar estado de cuenta (fase 1). Tres ventanas, hermanas de las demás
 * del módulo (nunca dentro de otro modal): cargar + cargas anteriores, revisión del cruce y
 * elección manual de movimientos. JS: public/js/modulos/control_bancario_extracto.js.
 *
 * @var array $perm
 */
$cbxPuedeActualizar = !empty($perm['actualizar']);
$cbxPuedeEliminar = !empty($perm['eliminar']);
// Fase 2: registrar comisiones/intereses exige poder crear en Egresos / Ingresos.
$cbxPuedeEgreso = $cbxPuedeActualizar && !empty(\App\Helpers\Permisos::porRuta('modulos/egresos')['crear']);
$cbxPuedeIngreso = $cbxPuedeActualizar && !empty(\App\Helpers\Permisos::porRuta('modulos/ingresos')['crear']);
?>
<style>
    #modalExtractoCruceCB .cbx-tabla td, #modalExtractoCruceCB .cbx-tabla th { font-size: .78rem; vertical-align: middle; }
    #modalExtractoCruceCB .cbx-desc { max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #modalExtractoCruceCB .cbx-mov { font-size: .74rem; line-height: 1.25; }
    #modalExtractoCruceCB .cbx-mov + .cbx-mov { border-top: 1px dashed #dee2e6; margin-top: 2px; padding-top: 2px; }
    #modalExtractoCruceCB .cbx-scroll { max-height: calc(100vh - 330px); overflow: auto; }
    #modalExtractoCruceCB .cbx-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    #modalExtractoElegirCB .cbx-elegir-scroll { max-height: 55vh; overflow: auto; }
    #modalExtractoElegirCB .cbx-elegir-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; }
    #modalExtractoElegirCB td, #modalExtractoElegirCB th { font-size: .78rem; }
</style>

<!-- ═══════════════════ MODAL: Cargar estado de cuenta ═══════════════════ -->
<div class="modal fade" id="modalExtractoCargaCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-info text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-arrow-up me-2"></i>Cargar estado de cuenta</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="p-2 border rounded-3 bg-light mb-3 small">
                    <span class="text-muted">Cuenta:</span> <span id="cbx-carga-cuenta" class="fw-bold"></span>
                </div>
                <div id="cbx-carga-aviso"></div>
                <?php if ($cbxPuedeActualizar): ?>
                <form id="cbx-form-carga" class="row g-2 mb-3" onsubmit="event.preventDefault(); CBX_subir();">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-perfil">Formato del banco</label>
                        <select id="cbx-perfil" class="form-select form-select-sm shadow-none"></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-archivo">Archivo del estado de cuenta</label>
                        <input type="file" id="cbx-archivo" class="form-control form-control-sm shadow-none" accept=".xlsx,.xls,.csv,.pdf">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-saldo-final">Saldo final según el banco (opcional)</label>
                        <input type="number" step="0.01" id="cbx-saldo-final" class="form-control form-control-sm shadow-none" placeholder="Se toma del archivo si trae la columna Saldo">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" class="btn btn-info btn-sm text-white px-3" id="cbx-btn-subir">
                            <i class="bi bi-upload me-1"></i> Cargar y cruzar
                        </button>
                    </div>
                    <div class="col-12 form-text mt-0">
                        El sistema lee los movimientos del extracto y <strong>propone</strong> con qué cobro o pago registrado va cada uno.
                        Nada cambia en la cuenta hasta que usted revise y pulse <strong>Aplicar</strong>.
                    </div>
                </form>
                <?php endif; ?>
                <div class="fw-semibold small mb-1"><i class="bi bi-clock-history me-1"></i>Cargas anteriores de la cuenta</div>
                <div class="table-responsive" style="max-height:300px; overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Cargado</th><th>Archivo</th><th>Período</th>
                                <th class="text-end">Líneas</th><th class="text-end">Saldo banco</th><th>Estado</th>
                            </tr>
                        </thead>
                        <tbody id="cbx-tbody-cargas"><tr><td colspan="6" class="text-center text-muted py-3">Cargando…</td></tr></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Revisión del cruce ═══════════════════ -->
<div class="modal fade" id="modalExtractoCruceCB" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width:min(1500px, 96vw);">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-info text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-arrow-left-right me-2"></i>Cruce con el estado de cuenta <span id="cbx-titulo-estado" class="ms-2"></span></h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 position-relative">
                <div id="cbx-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-info mb-2" role="status"></div>
                    <div class="small text-muted" id="cbx-loader-texto">Cargando…</div>
                </div>
                <div class="small text-muted mb-2" id="cbx-info"></div>
                <div class="cmg-control-card__stats mb-2" id="cbx-stats"></div>
                <div id="cbx-aviso-estado"></div>
                <ul class="nav nav-tabs mb-2" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#cbx-tab-cruzados" type="button">Cruzados <span class="badge bg-success bg-opacity-10 text-success" id="cbx-n-cruzados">0</span></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cbx-tab-banco" type="button">Solo en el banco <span class="badge bg-danger bg-opacity-10 text-danger" id="cbx-n-banco">0</span></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cbx-tab-sistema" type="button">Solo en el sistema <span class="badge bg-warning bg-opacity-25 text-warning-emphasis" id="cbx-n-sistema">0</span></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cbx-tab-otras" type="button">Ignoradas y repetidas <span class="badge bg-secondary bg-opacity-10 text-secondary" id="cbx-n-otras">0</span></button></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="cbx-tab-cruzados">
                        <div class="cbx-scroll"><table class="table table-sm table-hover mb-0 cbx-tabla" data-sin-cabecera-fija data-sin-marca-anulado>
                            <thead><tr><th>Fecha banco</th><th>Descripción del banco</th><th class="text-end">Monto</th><th>Movimiento del sistema</th><th>Cómo se cruzó</th><th class="text-center">Estado</th><th class="text-end">Acciones</th></tr></thead>
                            <tbody id="cbx-tbody-cruzados"></tbody>
                        </table></div>
                    </div>
                    <div class="tab-pane fade" id="cbx-tab-banco">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <div class="small text-muted flex-grow-1">Movimientos del banco sin un cobro o pago registrado: comisiones, débitos, intereses, depósitos que nadie registró, o líneas con varios candidatos (<em>ambiguas</em>). Crúcelos a mano con la lupa, <strong>regístrelos</strong> como egreso o ingreso, o ignórelos con un motivo.</div>
                            <button type="button" class="btn btn-outline-primary btn-sm cbx-solo-borrador" id="cbx-btn-registrar-sel" onclick="CBX_abrirRegistrar()" disabled title="Registra cada línea marcada como su propio egreso (salidas) o ingreso (entradas) y la deja cruzada"><i class="bi bi-journal-plus me-1"></i> Registrar marcadas</button>
                        </div>
                        <div class="cbx-scroll"><table class="table table-sm table-hover mb-0 cbx-tabla" data-sin-cabecera-fija data-sin-marca-anulado>
                            <thead><tr><th style="width:28px"><input type="checkbox" class="form-check-input" id="cbx-chk-banco-todos" title="Marcar todas"></th><th>Fecha</th><th>Descripción del banco</th><th>Referencia</th><th class="text-end">Monto</th><th class="text-center">Estado</th><th class="text-end">Acciones</th></tr></thead>
                            <tbody id="cbx-tbody-banco"></tbody>
                        </table></div>
                    </div>
                    <div class="tab-pane fade" id="cbx-tab-sistema">
                        <div class="small text-muted mb-1">Cobros y pagos registrados en el período del extracto que el banco no muestra: depósitos en tránsito, cheques en circulación o registros con error.</div>
                        <div class="cbx-scroll"><table class="table table-sm table-hover mb-0 cbx-tabla" data-sin-cabecera-fija data-sin-marca-anulado>
                            <thead><tr><th>Fecha</th><th>Comprobante</th><th>Tipo</th><th>Tercero</th><th>Glosa</th><th class="text-end">Monto</th><th>Situación</th></tr></thead>
                            <tbody id="cbx-tbody-sistema"></tbody>
                        </table></div>
                    </div>
                    <div class="tab-pane fade" id="cbx-tab-otras">
                        <div class="cbx-scroll"><table class="table table-sm table-hover mb-0 cbx-tabla" data-sin-cabecera-fija data-sin-marca-anulado>
                            <thead><tr><th>Fecha</th><th>Descripción del banco</th><th class="text-end">Monto</th><th>Motivo</th><th class="text-end">Acciones</th></tr></thead>
                            <tbody id="cbx-tbody-otras"></tbody>
                        </table></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <?php if ($cbxPuedeEliminar): ?>
                <button type="button" class="btn btn-outline-danger btn-sm me-auto cbx-solo-borrador" onclick="CBX_descartar()"><i class="bi bi-trash me-1"></i> Descartar carga</button>
                <?php endif; ?>
                <?php if ($cbxPuedeActualizar): ?>
                <button type="button" class="btn btn-outline-danger btn-sm me-auto cbx-solo-aplicado" onclick="CBX_anular()"><i class="bi bi-arrow-counterclockwise me-1"></i> Anular carga</button>
                <button type="button" class="btn btn-outline-secondary btn-sm cbx-solo-borrador" onclick="CBX_accion('reproponer')" title="Vuelve a buscar cruces para las líneas sin cruce (p. ej. después de registrar un cobro que faltaba)"><i class="bi bi-arrow-repeat me-1"></i> Volver a proponer</button>
                <button type="button" class="btn btn-outline-success btn-sm cbx-solo-borrador" onclick="CBX_accion('confirmar_todos')"><i class="bi bi-check2-all me-1"></i> Confirmar sugeridos</button>
                <button type="button" class="btn btn-success btn-sm px-3 cbx-solo-borrador" id="cbx-btn-aplicar" onclick="CBX_aplicar()"><i class="bi bi-check2-circle me-1"></i> Aplicar</button>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Elegir movimientos para una línea ═══════════════════ -->
<div class="modal fade" id="modalExtractoElegirCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-search me-2"></i>Cruzar a mano</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="p-2 border rounded-3 bg-light mb-2 small" id="cbx-elegir-linea"></div>
                <div class="input-group input-group-sm mb-2">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" id="cbx-elegir-buscar" class="form-control shadow-none" placeholder="Buscar por comprobante, tercero, glosa, cheque o monto" autocomplete="off">
                </div>
                <div class="cbx-elegir-scroll">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th></th><th>Fecha</th><th>Comprobante</th><th>Tipo</th><th>Tercero / glosa</th><th class="text-end">Monto</th></tr></thead>
                        <tbody id="cbx-tbody-elegir"></tbody>
                    </table>
                </div>
                <div class="small mt-2">Seleccionado: <strong id="cbx-elegir-suma">0.00</strong> de <strong id="cbx-elegir-objetivo">0.00</strong> <span id="cbx-elegir-diferencia"></span></div>
                <div class="form-text">Puede marcar varios movimientos si el banco los muestra juntos (p. ej. un depósito de varios cobros del día). Deben sumar exactamente el monto de la línea.</div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-3" id="cbx-btn-elegir" onclick="CBX_guardarEleccion()" disabled><i class="bi bi-link-45deg me-1"></i> Cruzar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Registrar como egreso / ingreso (fase 2) ═══════════════════ -->
<div class="modal fade" id="modalExtractoRegistrarCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:620px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-journal-plus me-2"></i><span id="cbx-reg-titulo">Registrar</span></h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="p-2 border rounded-3 bg-light mb-3 small" id="cbx-reg-resumen"></div>
                <form id="cbx-form-registrar" class="row g-2" onsubmit="event.preventDefault(); CBX_registrar();">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-reg-punto">Serie</label>
                        <select id="cbx-reg-punto" class="form-select form-select-sm shadow-none"></select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-reg-concepto">Concepto</label>
                        <select id="cbx-reg-concepto" class="form-select form-select-sm shadow-none"></select>
                        <div class="form-text mt-0" id="cbx-reg-cuenta"></div>
                    </div>
                    <div class="col-12 position-relative cbx-reg-egreso">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-reg-proveedor">Proveedor</label>
                        <input type="text" id="cbx-reg-proveedor" class="form-control form-control-sm shadow-none" placeholder="Busque el banco por nombre o RUC" autocomplete="off">
                        <input type="hidden" id="cbx-reg-id-proveedor">
                        <div class="list-group position-absolute w-100 shadow-sm d-none" id="cbx-reg-proveedor-lista" style="z-index:10; max-height:220px; overflow-y:auto;"></div>
                    </div>
                    <div class="col-12 cbx-reg-ingreso">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-reg-recibo">Recibido de</label>
                        <input type="text" id="cbx-reg-recibo" class="form-control form-control-sm shadow-none" maxlength="300" placeholder="p. ej. el nombre del banco">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1 d-block" for="cbx-reg-observacion">Detalle (opcional)</label>
                        <input type="text" id="cbx-reg-observacion" class="form-control form-control-sm shadow-none" maxlength="300" placeholder="Vacío = la descripción de cada línea del banco">
                    </div>
                    <div class="col-12 form-text mt-1">
                        Se crea <strong>un documento por línea</strong>, con la fecha de la línea del banco y esta cuenta como forma de pago.
                        Lleva su número de serie y su asiento como cualquier otro, y la línea queda cruzada y confirmada.
                    </div>
                </form>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" form="cbx-form-registrar" class="btn btn-primary btn-sm px-3" id="cbx-btn-registrar"><i class="bi bi-check2-circle me-1"></i> Registrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.CBX_PERM = {
        actualizar: <?= $cbxPuedeActualizar ? 'true' : 'false' ?>,
        eliminar: <?= $cbxPuedeEliminar ? 'true' : 'false' ?>,
        egreso: <?= $cbxPuedeEgreso ? 'true' : 'false' ?>,
        ingreso: <?= $cbxPuedeIngreso ? 'true' : 'false' ?>,
    };
</script>
