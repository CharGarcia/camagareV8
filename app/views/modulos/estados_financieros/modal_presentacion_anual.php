<?php
/**
 * Ventana «Presentación anual» de Estados Financieros (Presentación Supercias, Fase 2): el
 * paquete del año para la Superintendencia de Compañías con la copia fija de las cifras de los
 * 4 estados (año y año anterior) y sus notas explicativas editables; y (Fase 3) los documentos
 * redactados: informe de gerencia, informe del comisario, acta de la junta y nómina; y (Fase 4)
 * sus firmas electrónicas; y (Fase 5) la entrega: adjuntos y ZIP.
 * JS: public/js/modulos/estados_financieros_presentacion.js.
 *
 * @var string $rutaModulo
 * @var array  $perm
 * @var int[]  $aniosDisponibles
 */
use App\Helpers\PreferenciasHelper;
use App\Rules\modulos\PresentacionAnualRules as PAR;
use App\Rules\modulos\PresentacionDocumentosRules as PDR;

$paVista = PreferenciasHelper::getPreferenciasVista($rutaModulo);
$paPestanas = [
    'pa-pane-resumen' => 'Resumen',
    'pa-pane-notas'   => 'Notas',
    'pa-pane-docs'    => 'Documentos',
    'pa-pane-firmas'  => 'Firmas',
    'pa-pane-entrega' => 'Entrega',
];
$paAnios = array_values(array_unique(array_filter(array_map('intval', $aniosDisponibles ?? []), static fn (int $a): bool => $a <= (int) date('Y'))));
rsort($paAnios);
if (!$paAnios) {
    $paAnios = [(int) date('Y') - 1];
}
$paLabel = 'form-label small fw-bold mb-1 d-block';
?>
<?= PreferenciasHelper::renderEstilosPestanasOcultas($paVista, 'estiloVistaPestanasPa') ?>
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<style>
    #modalPresentacionAnual .pa-tabla td, #modalPresentacionAnual .pa-tabla th { font-size: .78rem; vertical-align: middle; }
    #modalPresentacionAnual .pa-tabla td.pa-num { white-space: nowrap; text-align: right; font-variant-numeric: tabular-nums; }
    #modalPresentacionAnual .pa-editor-caja { background: #f8f9fa; }
    #modalPresentacionAnual #pa-quill .ql-editor { min-height: 220px; max-height: 420px; overflow-y: auto; font-size: .85rem; }
    #modalPresentacionAnual .ql-toolbar.ql-snow { background: #fff; }
    #modalPresentacionAnual #pa-doc-quill .ql-editor { min-height: 320px; max-height: 520px; overflow-y: auto; font-size: .85rem; }
    #modalPresentacionAnual .pa-doc-datos .form-control, #modalPresentacionAnual .pa-doc-datos .form-select { height: 28px; font-size: .78rem; }
</style>

<div class="modal fade" id="modalPresentacionAnual" tabindex="-1" aria-hidden="true"
     data-url="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/' . ltrim($rutaModulo, '/')) ?>"
     data-crear="<?= !empty($perm['crear']) ? '1' : '0' ?>"
     data-actualizar="<?= !empty($perm['actualizar']) ? '1' : '0' ?>"
     data-eliminar="<?= !empty($perm['eliminar']) ? '1' : '0' ?>">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-journal-check text-primary me-2"></i>Presentación anual a la Superintendencia</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Elegir o crear la presentación del año -->
                <div class="d-flex flex-wrap align-items-end gap-2 px-3 py-2 border-bottom">
                    <div style="width:220px">
                        <label class="<?= $paLabel ?>" for="pa-sel">Presentación</label>
                        <select class="form-select form-select-sm" id="pa-sel" onchange="PA_seleccionar(this.value)"></select>
                    </div>
                    <?php if (!empty($perm['crear'])): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="pa-btn-nueva" onclick="PA_nueva()">
                        <i class="bi bi-plus-lg me-1"></i>Nueva presentación
                    </button>
                    <div class="d-none align-items-end gap-2 flex-wrap" id="pa-form-nueva">
                        <div style="width:110px">
                            <label class="<?= $paLabel ?>" for="pa-nueva-anio">Año</label>
                            <select class="form-select form-select-sm" id="pa-nueva-anio">
                                <?php foreach ($paAnios as $a): ?>
                                <option value="<?= $a ?>"><?= $a ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="width:130px">
                            <label class="<?= $paLabel ?>" for="pa-nueva-nivel">Nivel de cuentas</label>
                            <select class="form-select form-select-sm" id="pa-nueva-nivel">
                                <?php foreach (PAR::NIVELES as $n): ?>
                                <option value="<?= $n ?>"<?= $n === PAR::NIVEL_DEFECTO ? ' selected' : '' ?>>Nivel <?= $n ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-check mb-1" title="Primer año de operación de la compañía: los estados se presentan sin la columna del año anterior.">
                            <input class="form-check-input" type="checkbox" id="pa-nueva-primer">
                            <label class="form-check-label small" for="pa-nueva-primer">Primer ejercicio</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary" id="pa-btn-crear" onclick="PA_crear()"><i class="bi bi-check-lg me-1"></i>Crear</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="PA_cancelarNueva()">Cancelar</button>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="px-3 pt-3" id="pa-avisos"></div>

                <div id="pa-vacio" class="text-center text-muted py-5 d-none">
                    <i class="bi bi-journal-plus fs-1 d-block mb-2"></i>
                    Aún no hay presentaciones. <?= !empty($perm['crear']) ? 'Use «Nueva presentación» y elija el año.' : '' ?>
                </div>

                <div id="pa-detalle" class="d-none">
                    <!-- Barra de acciones del documento -->
                    <div class="d-flex gap-1 align-items-center flex-wrap px-3 py-2 border-bottom">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="PA_pdf()" title="PDF del paquete: portada, 4 estados, notas y firmas"><i class="bi bi-file-earmark-pdf"></i></button>
                        <div class="vr mx-1"></div>
                        <?php if (!empty($perm['actualizar'])): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary pa-solo-borrador" id="pa-btn-cifras" onclick="PA_actualizarCifras()" title="Volver a tomar las cifras de la contabilidad de hoy (las notas no cambian)">
                            <i class="bi bi-arrow-repeat me-1"></i>Actualizar cifras
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success pa-solo-borrador" onclick="PA_estado('cerrada')" title="Cerrar: la presentación ya no cambia">
                            <i class="bi bi-lock me-1"></i>Cerrar
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-warning pa-solo-cerrada" onclick="PA_estado('borrador')" title="Reabrir para modificarla">
                            <i class="bi bi-unlock me-1"></i>Reabrir
                        </button>
                        <?php endif; ?>
                        <span class="ms-auto small text-muted" id="pa-info"></span>
                        <span class="badge" id="pa-badge-estado"></span>
                    </div>

                    <ul class="nav nav-tabs px-3 pt-2" role="tablist">
                        <li class="nav-item" role="presentation">
                            <a class="nav-link active" id="pa-tab-resumen" data-bs-toggle="tab" href="#pa-pane-resumen" data-bs-target="#pa-pane-resumen" role="tab">
                                <i class="bi bi-clipboard-data me-1"></i> Resumen
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link" id="pa-tab-notas" data-bs-toggle="tab" href="#pa-pane-notas" data-bs-target="#pa-pane-notas" role="tab">
                                <i class="bi bi-card-text me-1"></i> Notas <span class="badge bg-secondary ms-1" id="pa-badge-notas">0</span>
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link" id="pa-tab-docs" data-bs-toggle="tab" href="#pa-pane-docs" data-bs-target="#pa-pane-docs" role="tab">
                                <i class="bi bi-file-earmark-text me-1"></i> Documentos
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link" id="pa-tab-firmas" data-bs-toggle="tab" href="#pa-pane-firmas" data-bs-target="#pa-pane-firmas" role="tab">
                                <i class="bi bi-pen me-1"></i> Firmas <span class="badge bg-secondary ms-1 d-none" id="pa-badge-firmas"></span>
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a class="nav-link" id="pa-tab-entrega" data-bs-toggle="tab" href="#pa-pane-entrega" data-bs-target="#pa-pane-entrega" role="tab">
                                <i class="bi bi-box-seam me-1"></i> Entrega
                            </a>
                        </li>
                        <?= PreferenciasHelper::renderDropdownPestanas($paPestanas, $paVista, $rutaModulo, '__pestanas_ocultas__', 'estiloVistaPestanasPa') ?>
                    </ul>

                    <div class="tab-content p-3 pt-2">
                        <!-- ── Resumen ──────────────────────────────────────── -->
                        <div class="tab-pane fade show active" id="pa-pane-resumen" role="tabpanel">
                            <p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i>
                                Las cifras son una <strong>copia fija</strong> tomada de la contabilidad (asientos de producción de
                                toda la empresa, sin centro de costo ni proyecto). Si luego corrige un asiento, use
                                <strong>Actualizar cifras</strong> mientras la presentación esté en borrador.</p>
                            <div id="pa-alertas"></div>
                            <div class="row g-3">
                                <div class="col-lg-7">
                                    <table class="table table-sm table-bordered mb-0 pa-tabla">
                                        <thead class="table-light"><tr>
                                            <th>Concepto</th><th class="text-end" id="pa-th-anio"></th><th class="text-end pa-col-anterior" id="pa-th-anterior"></th>
                                        </tr></thead>
                                        <tbody id="pa-tbody-resumen"></tbody>
                                    </table>
                                </div>
                                <div class="col-lg-5">
                                    <div class="mb-2" style="width:160px">
                                        <label class="<?= $paLabel ?>" for="pa-nivel">Nivel de cuentas en los estados</label>
                                        <select class="form-select form-select-sm pa-editable" id="pa-nivel">
                                            <?php foreach (PAR::NIVELES as $n): ?>
                                            <option value="<?= $n ?>">Nivel <?= $n ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-check mb-2" title="Primer año de operación de la compañía: los estados se presentan sin la columna del año anterior.">
                                        <input class="form-check-input pa-editable" type="checkbox" id="pa-primer">
                                        <label class="form-check-label small" for="pa-primer">Primer ejercicio de la compañía (sin el año anterior)</label>
                                    </div>
                                    <div class="mb-2">
                                        <label class="<?= $paLabel ?>" for="pa-observaciones">Observaciones internas (no salen en el PDF)</label>
                                        <textarea class="form-control form-control-sm pa-editable" id="pa-observaciones" rows="4" maxlength="2000"></textarea>
                                    </div>
                                    <?php if (!empty($perm['actualizar'])): ?>
                                    <button type="button" class="btn btn-sm btn-primary pa-solo-borrador" id="pa-btn-datos" onclick="PA_guardarDatos()"><i class="bi bi-save me-1"></i>Guardar</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- ── Notas ────────────────────────────────────────── -->
                        <div class="tab-pane fade" id="pa-pane-notas" role="tabpanel">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <p class="text-muted small mb-0"><i class="bi bi-info-circle me-1"></i>
                                    Se numeran por orden al imprimir. El detalle de una cuenta se toma de las cifras de la presentación.</p>
                                <?php if (!empty($perm['crear'])): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary pa-solo-borrador" onclick="PA_nuevaNota()"><i class="bi bi-plus-lg me-1"></i>Agregar nota</button>
                                <?php endif; ?>
                            </div>

                            <div class="border rounded p-2 mb-3 pa-editor-caja d-none" id="pa-editor">
                                <input type="hidden" id="pa-nota-id" value="0">
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <div style="flex:1 1 320px">
                                        <label class="<?= $paLabel ?>" for="pa-nota-titulo">Título</label>
                                        <input type="text" class="form-control form-control-sm" id="pa-nota-titulo" maxlength="200">
                                    </div>
                                    <div style="width:280px">
                                        <label class="<?= $paLabel ?>" for="pa-nota-anexo">Agregar al final</label>
                                        <select class="form-select form-select-sm" id="pa-nota-anexo" onchange="PA_anexoCambio()">
                                            <option value="">Nada</option>
                                            <?php foreach (PAR::ANEXOS as $k => $t): ?>
                                            <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($t) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div style="width:320px" class="d-none" id="pa-nota-cuenta-caja">
                                        <label class="<?= $paLabel ?>" for="pa-nota-cuenta">Cuenta</label>
                                        <select class="form-select form-select-sm" id="pa-nota-cuenta"></select>
                                    </div>
                                </div>
                                <div id="pa-quill" class="bg-white"></div>
                                <div class="d-flex justify-content-end gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="PA_cancelarNota()">Cancelar</button>
                                    <button type="button" class="btn btn-sm btn-primary" id="pa-btn-nota" onclick="PA_guardarNota()"><i class="bi bi-save me-1"></i>Guardar nota</button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-sm table-hover table-bordered mb-0 pa-tabla">
                                    <thead class="table-light"><tr>
                                        <th style="width:50px" class="text-center">N.º</th><th>Título</th><th>Al final</th><th style="width:150px"></th>
                                    </tr></thead>
                                    <tbody id="pa-tbody-notas"></tbody>
                                </table>
                            </div>
                        </div>

                        <!-- ── Documentos (Fase 3) ──────────────────────────── -->
                        <div class="tab-pane fade" id="pa-pane-docs" role="tabpanel">
                            <p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i>
                                «Generar texto base» redacta el documento con sus datos, las cifras de la presentación y los Datos societarios;
                                luego puede editarlo. Lo que va <strong>[entre corchetes]</strong> debe completarlo usted. Las marcas
                                <code>[[CIFRAS]]</code>, <code>[[DESTINO_UTILIDADES]]</code>, <code>[[ASISTENTES]]</code>… se cambian por tablas en el PDF:
                                muévalas o bórrelas, pero no cambie su texto.</p>
                            <div class="alert alert-warning small py-2 d-none" id="pa-docs-sin-tablas">
                                Falta aplicar en la base de datos el script <code>database/2026-12-15_presentacion_documentos.sql</code>.
                            </div>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-hover table-bordered mb-0 pa-tabla">
                                    <thead class="table-light"><tr>
                                        <th>Documento</th><th style="width:110px">Fecha</th><th style="width:170px">Estado</th><th style="width:150px"></th>
                                    </tr></thead>
                                    <tbody id="pa-tbody-docs"></tbody>
                                </table>
                            </div>

                            <div class="border rounded p-2 pa-editor-caja d-none" id="pa-doc-editor">
                                <input type="hidden" id="pa-doc-tipo" value="">
                                <h6 class="fw-bold mb-2" id="pa-doc-titulo"></h6>
                                <div class="d-flex flex-wrap gap-2 mb-2 pa-doc-datos">
                                    <div style="width:130px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-fecha">Fecha</label>
                                        <input type="date" class="form-control pa-editable" id="pa-doc-fecha">
                                    </div>
                                    <div style="width:160px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-ciudad">Ciudad</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-ciudad" maxlength="100">
                                    </div>
                                    <!-- Informe de gerencia: destino de utilidades -->
                                    <div class="pa-doc-campo" data-tipo="informe_gerencia" style="width:150px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-participacion" title="Si aún no está registrada como gasto en la contabilidad">15 % trabajadores</label>
                                        <input type="number" step="0.01" min="0" class="form-control text-end pa-editable" id="pa-doc-participacion">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="informe_gerencia" style="width:150px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-impuesto" title="Si aún no está registrado como gasto en la contabilidad">Impuesto a la renta</label>
                                        <input type="number" step="0.01" min="0" class="form-control text-end pa-editable" id="pa-doc-impuesto">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="informe_gerencia" style="width:120px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-reserva">Reserva legal %</label>
                                        <input type="number" step="0.01" min="0" max="100" class="form-control text-end pa-editable" id="pa-doc-reserva">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="informe_gerencia" style="width:150px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-dividendos">Dividendos</label>
                                        <input type="number" step="0.01" min="0" class="form-control text-end pa-editable" id="pa-doc-dividendos">
                                    </div>
                                    <!-- Informe del comisario -->
                                    <div class="pa-doc-campo" data-tipo="informe_comisario" style="width:300px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-com-nombre">Comisario</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-com-nombre" maxlength="200">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="informe_comisario" style="width:150px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-com-id">Identificación</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-com-id" maxlength="20">
                                    </div>
                                    <!-- Acta de la junta -->
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:130px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-junta">Junta</label>
                                        <select class="form-select pa-editable" id="pa-doc-junta" onchange="PA_docJuntaCambio()">
                                            <?php foreach (PDR::TIPOS_JUNTA as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:180px" id="pa-doc-convocatoria-caja">
                                        <label class="<?= $paLabel ?>" for="pa-doc-convocatoria">Convocatoria</label>
                                        <select class="form-select pa-editable" id="pa-doc-convocatoria" onchange="PA_docQuorum()">
                                            <?php foreach (PDR::CONVOCATORIAS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:95px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-hora">Hora</label>
                                        <input type="time" class="form-control pa-editable" id="pa-doc-hora">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:300px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-lugar">Lugar</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-lugar" maxlength="300" placeholder="las oficinas de la compañía, ubicadas en…">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:240px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-presidente">Preside</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-presidente" maxlength="200">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:130px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-presidente-id">C.I. preside</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-presidente-id" maxlength="20">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:240px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-secretario">Secretario</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-secretario" maxlength="200">
                                    </div>
                                    <div class="pa-doc-campo" data-tipo="acta_junta" style="width:130px">
                                        <label class="<?= $paLabel ?>" for="pa-doc-secretario-id">C.I. secretario</label>
                                        <input type="text" class="form-control pa-editable" id="pa-doc-secretario-id" maxlength="20">
                                    </div>
                                </div>
                                <div class="pa-doc-campo mb-2" data-tipo="informe_gerencia">
                                    <div class="small text-muted" id="pa-doc-destino"></div>
                                </div>
                                <div class="pa-doc-campo mb-2" data-tipo="acta_junta">
                                    <label class="<?= $paLabel ?>">Asistentes <span class="fw-normal text-muted" id="pa-doc-quorum"></span></label>
                                    <table class="table table-sm table-bordered mb-0 pa-tabla bg-white">
                                        <thead class="table-light"><tr>
                                            <th style="width:36px"></th><th>Socio</th><th style="width:110px" class="text-end">Capital</th><th style="width:70px" class="text-end">%</th><th style="width:260px">Representado por</th>
                                        </tr></thead>
                                        <tbody id="pa-doc-asistentes"></tbody>
                                    </table>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mb-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary pa-solo-borrador" id="pa-btn-doc-generar" onclick="PA_docGuardar(true)"
                                            title="Redacta el texto con los datos de arriba (reemplaza lo escrito)"><i class="bi bi-magic me-1"></i>Generar texto base</button>
                                </div>
                                <div id="pa-doc-quill" class="bg-white"></div>
                                <div class="d-flex justify-content-end gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="PA_docCerrar()">Cerrar</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="pa-btn-doc-pdf" onclick="PA_docPdf()" title="PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                                    <button type="button" class="btn btn-sm btn-primary pa-solo-borrador" id="pa-btn-doc-guardar" onclick="PA_docGuardar(false)"><i class="bi bi-save me-1"></i>Guardar</button>
                                </div>
                            </div>
                        </div>

                        <!-- ── Firmas (Fase 4) ──────────────────────────────── -->
                        <div class="tab-pane fade" id="pa-pane-firmas" role="tabpanel">
                            <div class="alert alert-warning small py-2 d-none" id="pa-firmas-sin-tablas">
                                Falta aplicar en la base de datos el script <code>database/2026-12-15_presentacion_firmas.sql</code>.
                            </div>
                            <div class="text-muted small d-none" id="pa-firmas-borrador"><i class="bi bi-info-circle me-1"></i>
                                Cierre la presentación para firmarla: lo que se firma ya no debe cambiar. Si se reabre, las firmas se anulan.</div>
                            <div class="d-none" id="pa-firmas-iniciar">
                                <p class="small mb-2"><i class="bi bi-info-circle me-1"></i>
                                    «Iniciar firmas» genera el PDF de los estados financieros y de cada documento ya guardado, y la lista de
                                    firmantes. El representante legal firma con la firma electrónica de la empresa; los demás reciben un
                                    enlace por correo para firmar con su propio archivo .p12.</p>
                                <?php if (!empty($perm['actualizar'])): ?>
                                <button type="button" class="btn btn-sm btn-primary" id="pa-btn-iniciar-firmas" onclick="PA_firmasIniciar()"><i class="bi bi-pen me-1"></i>Iniciar firmas</button>
                                <?php endif; ?>
                            </div>
                            <div class="d-none" id="pa-firmas-proceso">
                                <h6 class="fw-bold small mb-1">Documentos</h6>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered mb-0 pa-tabla">
                                        <thead class="table-light"><tr><th>Documento</th><th style="width:120px" class="text-center">Firmas</th><th style="width:60px"></th></tr></thead>
                                        <tbody id="pa-tbody-firma-docs"></tbody>
                                    </table>
                                </div>
                                <h6 class="fw-bold small mb-1">Firmantes</h6>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered mb-0 pa-tabla">
                                        <thead class="table-light"><tr>
                                            <th>Firmante</th><th>Documentos</th><th style="width:240px">Correo</th><th style="width:110px">Estado</th><th style="width:120px"></th>
                                        </tr></thead>
                                        <tbody id="pa-tbody-firmantes"></tbody>
                                    </table>
                                </div>
                                <details>
                                    <summary class="small fw-bold mb-1">Registro de firmas</summary>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 pa-tabla">
                                            <thead class="table-light"><tr><th>Fecha</th><th>Documento</th><th>Firmante</th><th>Forma</th><th>Certificado</th><th>IP</th></tr></thead>
                                            <tbody id="pa-tbody-firmas"></tbody>
                                        </table>
                                    </div>
                                </details>
                            </div>
                        </div>

                        <!-- ── Entrega (Fase 5) ─────────────────────────────── -->
                        <div class="tab-pane fade" id="pa-pane-entrega" role="tabpanel">
                            <div class="alert alert-warning small py-2 d-none" id="pa-entrega-sin-tablas">
                                Falta aplicar en la base de datos el script <code>database/2026-12-15_presentacion_adjuntos.sql</code>.
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <p class="text-muted small mb-0"><i class="bi bi-info-circle me-1"></i>
                                    Lo que se carga en el portal de la Superintendencia. El ZIP lleva cada documento (firmado, si se firmó),
                                    los adjuntos y un índice; solo con la presentación cerrada.</p>
                                <button type="button" class="btn btn-sm btn-success text-nowrap ms-2" id="pa-btn-zip" onclick="PA_zip()"><i class="bi bi-file-zip me-1"></i>Descargar ZIP</button>
                            </div>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered mb-0 pa-tabla">
                                    <thead class="table-light"><tr><th>Documento</th><th style="width:150px">Estado</th><th>Detalle</th></tr></thead>
                                    <tbody id="pa-tbody-entrega"></tbody>
                                </table>
                            </div>
                            <h6 class="fw-bold small mb-1">Adjuntos (PDF)</h6>
                            <div class="table-responsive mb-2">
                                <table class="table table-sm table-bordered mb-0 pa-tabla">
                                    <thead class="table-light"><tr><th>Documento</th><th>Archivo</th><th style="width:150px">Subido</th><th style="width:90px"></th></tr></thead>
                                    <tbody id="pa-tbody-adjuntos"></tbody>
                                </table>
                            </div>
                            <?php if (!empty($perm['actualizar'])): ?>
                            <div class="d-flex flex-wrap align-items-start gap-2 border rounded p-2 pa-editor-caja pa-doc-datos">
                                <div style="width:220px">
                                    <label class="<?= $paLabel ?>" for="pa-adj-tipo">Documento</label>
                                    <select class="form-select" id="pa-adj-tipo" onchange="PA_adjTipo()">
                                        <option value="auditoria_externa">Informe de auditoría externa</option>
                                        <option value="otro">Otro anexo</option>
                                    </select>
                                </div>
                                <div style="width:260px" class="d-none" id="pa-adj-desc-caja">
                                    <label class="<?= $paLabel ?>" for="pa-adj-desc">Descripción</label>
                                    <input type="text" class="form-control" id="pa-adj-desc" maxlength="200">
                                </div>
                                <div style="width:300px">
                                    <label class="<?= $paLabel ?>" for="pa-adj-archivo">Archivo PDF (hasta 20 MB)</label>
                                    <input type="file" class="form-control" id="pa-adj-archivo" accept="application/pdf,.pdf" style="height:auto">
                                </div>
                                <div>
                                    <label class="<?= $paLabel ?>">&nbsp;</label>
                                    <button type="button" class="btn btn-sm btn-primary" id="pa-btn-adj" onclick="PA_adjSubir()"><i class="bi bi-upload me-1"></i>Subir</button>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <?php if (!empty($perm['eliminar'])): ?>
                <button type="button" class="btn btn-sm btn-outline-danger me-auto d-none pa-solo-borrador" id="pa-btn-eliminar" onclick="PA_eliminar()"><i class="bi bi-trash me-1"></i>Eliminar presentación</button>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<!-- Editor de texto enriquecido (Quill): mismo CDN que Empresa, Proformas y Documentos Legales (permitido en CSP). -->
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
