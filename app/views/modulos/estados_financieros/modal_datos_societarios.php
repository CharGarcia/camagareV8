<?php
/**
 * Ventana «Datos societarios» de Estados Financieros (Presentación Supercias, Fase 1):
 * ficha de la compañía, socios o accionistas y administradores de la empresa activa.
 * JS: public/js/modulos/estados_financieros_societarios.js.
 *
 * @var string $rutaModulo
 * @var array  $perm
 */
use App\Helpers\PreferenciasHelper;
use App\Rules\modulos\DatosSocietariosRules as DSR;

$dsVista = PreferenciasHelper::getPreferenciasVista($rutaModulo);
$dsPestanas = [
    'ds-pane-compania' => 'Compañía',
    'ds-pane-socios'   => 'Socios / accionistas',
    'ds-pane-admin'    => 'Administradores',
];
$dsOpciones = static function (array $opciones, bool $vacia = true): string {
    $html = $vacia ? '<option value="">— Elegir —</option>' : '';
    foreach ($opciones as $valor => $texto) {
        $html .= '<option value="' . htmlspecialchars((string) $valor) . '">' . htmlspecialchars($texto) . '</option>';
    }
    return $html;
};
$dsLabel = 'form-label small fw-bold mb-1 d-block';
?>
<?= PreferenciasHelper::renderEstilosPestanasOcultas($dsVista, 'estiloVistaPestanasDs') ?>
<style>
    #modalDatosSocietarios .ds-tabla td, #modalDatosSocietarios .ds-tabla th { font-size: .78rem; white-space: nowrap; vertical-align: middle; }
    #modalDatosSocietarios .ds-tabla td.ds-nombre { white-space: normal; min-width: 200px; }
    #modalDatosSocietarios .ds-form-detalle { background: #f8f9fa; }
</style>

<div class="modal fade" id="modalDatosSocietarios" tabindex="-1" aria-hidden="true"
     data-url="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/' . ltrim($rutaModulo, '/')) ?>"
     data-crear="<?= !empty($perm['crear']) ? '1' : '0' ?>"
     data-actualizar="<?= !empty($perm['actualizar']) ? '1' : '0' ?>"
     data-eliminar="<?= !empty($perm['eliminar']) ? '1' : '0' ?>">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-people text-primary me-2"></i>Datos societarios</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="nav nav-tabs px-3 pt-2" role="tablist">
                    <li class="nav-item" role="presentation">
                        <a class="nav-link active" id="ds-tab-compania" data-bs-toggle="tab" href="#ds-pane-compania" data-bs-target="#ds-pane-compania" role="tab">
                            <i class="bi bi-building me-1"></i> Compañía
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link" id="ds-tab-socios" data-bs-toggle="tab" href="#ds-pane-socios" data-bs-target="#ds-pane-socios" role="tab">
                            <i class="bi bi-people me-1"></i> Socios / accionistas <span class="badge bg-secondary ms-1" id="ds-badge-socios">0</span>
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link" id="ds-tab-admin" data-bs-toggle="tab" href="#ds-pane-admin" data-bs-target="#ds-pane-admin" role="tab">
                            <i class="bi bi-person-badge me-1"></i> Administradores <span class="badge bg-secondary ms-1" id="ds-badge-admin">0</span>
                        </a>
                    </li>
                    <?= PreferenciasHelper::renderDropdownPestanas($dsPestanas, $dsVista, $rutaModulo, '__pestanas_ocultas__', 'estiloVistaPestanasDs') ?>
                </ul>

                <div class="px-3 pt-3" id="ds-avisos"></div>

                <div class="tab-content p-3 pt-2">
                    <!-- ── Compañía ─────────────────────────────────────────── -->
                    <div class="tab-pane fade show active" id="ds-pane-compania" role="tabpanel">
                        <p class="text-muted small mb-3"><i class="bi bi-info-circle me-1"></i>
                            Estos datos se usan en los documentos que se presentan a la Superintendencia de Compañías
                            (notas, informe de gerencia, acta de junta y nómina de socios). En la <strong>presentación
                            anual</strong> firma como representante legal el administrador marcado como tal; los demás
                            reportes, y el <strong>contador</strong> en todos, siguen tomándose de <em>Configuración › Empresas</em>.</p>
                        <form id="ds-form-compania" class="row g-2" autocomplete="off" onsubmit="event.preventDefault(); DS_guardarCompania();">
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-tipo_compania">Tipo de compañía</label>
                                <select class="form-select form-select-sm" id="ds-tipo_compania" name="tipo_compania"><?= $dsOpciones(DSR::TIPOS_COMPANIA) ?></select>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-expediente_supercias">Expediente Supercias</label>
                                <input type="text" class="form-control form-control-sm" id="ds-expediente_supercias" name="expediente_supercias" maxlength="20" inputmode="numeric">
                            </div>
                            <div class="col-md-3">
                                <label class="<?= $dsLabel ?>" for="ds-marco_contable">Marco contable</label>
                                <select class="form-select form-select-sm" id="ds-marco_contable" name="marco_contable"><?= $dsOpciones(DSR::MARCOS_CONTABLES) ?></select>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" id="ds-requiere_comisario" name="requiere_comisario" value="1">
                                    <label class="form-check-label small fw-bold" for="ds-requiere_comisario">Tiene comisario</label>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-capital_suscrito">Capital suscrito</label>
                                <input type="text" class="form-control form-control-sm text-end" id="ds-capital_suscrito" name="capital_suscrito" inputmode="decimal">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-capital_pagado">Capital pagado</label>
                                <input type="text" class="form-control form-control-sm text-end" id="ds-capital_pagado" name="capital_pagado" inputmode="decimal">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-valor_nominal" title="Valor de cada acción o participación">Valor nominal</label>
                                <input type="text" class="form-control form-control-sm text-end" id="ds-valor_nominal" name="valor_nominal" inputmode="decimal">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-fecha_constitucion">Fecha de constitución</label>
                                <input type="date" class="form-control form-control-sm" id="ds-fecha_constitucion" name="fecha_constitucion">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-fecha_inscripcion_rm" title="Inscripción en el Registro Mercantil">Inscripción R. Mercantil</label>
                                <input type="date" class="form-control form-control-sm" id="ds-fecha_inscripcion_rm" name="fecha_inscripcion_rm">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-plazo_duracion_anios">Plazo (años)</label>
                                <input type="number" class="form-control form-control-sm" id="ds-plazo_duracion_anios" name="plazo_duracion_anios" min="1" max="500">
                            </div>
                            <div class="col-12">
                                <label class="<?= $dsLabel ?>" for="ds-objeto_social">Objeto social</label>
                                <textarea class="form-control form-control-sm" id="ds-objeto_social" name="objeto_social" rows="2" maxlength="4000"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-correo_representante">Correo del representante legal</label>
                                <input type="email" class="form-control form-control-sm" id="ds-correo_representante" name="correo_representante" maxlength="150">
                            </div>
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-correo_contador">Correo del contador</label>
                                <input type="email" class="form-control form-control-sm" id="ds-correo_contador" name="correo_contador" maxlength="150">
                            </div>
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-observaciones">Observaciones</label>
                                <input type="text" class="form-control form-control-sm" id="ds-observaciones" name="observaciones" maxlength="2000">
                            </div>
                        </form>
                        <div class="small text-muted mt-2" id="ds-compania-auditoria"></div>
                    </div>

                    <!-- ── Socios / accionistas ─────────────────────────────── -->
                    <div class="tab-pane fade" id="ds-pane-socios" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                            <div class="small text-muted">El <strong>%</strong> se calcula sobre el capital de los socios activos (total: <strong id="ds-total-capital">0,00</strong>).</div>
                            <?php if (!empty($perm['crear'])): ?>
                            <button type="button" class="btn btn-sm btn-primary" onclick="DS_nuevoSocio()"><i class="bi bi-plus-lg me-1"></i>Nuevo socio</button>
                            <?php endif; ?>
                        </div>
                        <form id="ds-form-socio" class="ds-form-detalle border rounded-3 p-2 mb-2 row g-2 d-none" autocomplete="off" onsubmit="event.preventDefault(); DS_guardarSocio();">
                            <input type="hidden" name="id" id="ds-socio-id" value="0">
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-tipo_identificacion">Tipo identificación</label>
                                <select class="form-select form-select-sm" id="ds-socio-tipo_identificacion" name="tipo_identificacion"><?= $dsOpciones(DSR::TIPOS_IDENTIFICACION, false) ?></select>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-identificacion">Identificación</label>
                                <input type="text" class="form-control form-control-sm" id="ds-socio-identificacion" name="identificacion" maxlength="20" required>
                            </div>
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-socio-nombre">Nombre / razón social</label>
                                <input type="text" class="form-control form-control-sm" id="ds-socio-nombre" name="nombre" maxlength="250" required>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-tipo_persona">Tipo de persona</label>
                                <select class="form-select form-select-sm" id="ds-socio-tipo_persona" name="tipo_persona"><?= $dsOpciones(DSR::TIPOS_PERSONA, false) ?></select>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-nacionalidad">Nacionalidad</label>
                                <input type="text" class="form-control form-control-sm" id="ds-socio-nacionalidad" name="nacionalidad" maxlength="60" placeholder="ECUATORIANA">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-capital">Capital</label>
                                <input type="text" class="form-control form-control-sm text-end" id="ds-socio-capital" name="capital" inputmode="decimal" required>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-numero_acciones">N.º acciones / particip.</label>
                                <input type="text" class="form-control form-control-sm text-end" id="ds-socio-numero_acciones" name="numero_acciones" inputmode="decimal">
                            </div>
                            <div class="col-md-3">
                                <label class="<?= $dsLabel ?>" for="ds-socio-correo">Correo</label>
                                <input type="email" class="form-control form-control-sm" id="ds-socio-correo" name="correo" maxlength="150">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-telefono">Teléfono</label>
                                <input type="text" class="form-control form-control-sm" id="ds-socio-telefono" name="telefono" maxlength="30">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-socio-fecha_ingreso">Fecha de ingreso</label>
                                <input type="date" class="form-control form-control-sm" id="ds-socio-fecha_ingreso" name="fecha_ingreso">
                            </div>
                            <div class="col-md-1">
                                <label class="<?= $dsLabel ?>" for="ds-socio-estado">Estado</label>
                                <select class="form-select form-select-sm" id="ds-socio-estado" name="estado"><?= $dsOpciones(DSR::ESTADOS, false) ?></select>
                            </div>
                            <div class="col-12 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="DS_cerrarForm('socio')">Cancelar</button>
                                <button type="submit" class="btn btn-sm btn-primary" id="ds-btn-socio"><i class="bi bi-save me-1"></i>Guardar socio</button>
                            </div>
                        </form>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover table-bordered mb-0 ds-tabla">
                                <thead class="table-light"><tr>
                                    <th>Identificación</th><th>Nombre / razón social</th><th>Nacionalidad</th>
                                    <th class="text-end">Capital</th><th class="text-end">%</th><th class="text-end">Acciones</th>
                                    <th>Correo</th><th class="text-center">Estado</th><th style="width:70px"></th>
                                </tr></thead>
                                <tbody id="ds-tbody-socios"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- ── Administradores ──────────────────────────────────── -->
                    <div class="tab-pane fade" id="ds-pane-admin" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                            <div class="small text-muted">Gerente, presidente, comisario y demás cargos con su nombramiento. Marque a <strong>un</strong> representante legal.</div>
                            <?php if (!empty($perm['crear'])): ?>
                            <button type="button" class="btn btn-sm btn-primary" onclick="DS_nuevoAdmin()"><i class="bi bi-plus-lg me-1"></i>Nuevo administrador</button>
                            <?php endif; ?>
                        </div>
                        <form id="ds-form-admin" class="ds-form-detalle border rounded-3 p-2 mb-2 row g-2 d-none" autocomplete="off" onsubmit="event.preventDefault(); DS_guardarAdmin();">
                            <input type="hidden" name="id" id="ds-admin-id" value="0">
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-cargo">Cargo</label>
                                <select class="form-select form-select-sm" id="ds-admin-cargo" name="cargo" onchange="DS_cargoCambio()"><?= $dsOpciones(DSR::CARGOS) ?></select>
                            </div>
                            <div class="col-md-2 d-none" id="ds-admin-cargo-detalle-wrap">
                                <label class="<?= $dsLabel ?>" for="ds-admin-cargo_detalle">Nombre del cargo</label>
                                <input type="text" class="form-control form-control-sm" id="ds-admin-cargo_detalle" name="cargo_detalle" maxlength="100">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-tipo_identificacion">Tipo identificación</label>
                                <select class="form-select form-select-sm" id="ds-admin-tipo_identificacion" name="tipo_identificacion"><?= $dsOpciones(DSR::TIPOS_IDENTIFICACION, false) ?></select>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-identificacion">Identificación</label>
                                <input type="text" class="form-control form-control-sm" id="ds-admin-identificacion" name="identificacion" maxlength="20" required>
                            </div>
                            <div class="col-md-4">
                                <label class="<?= $dsLabel ?>" for="ds-admin-nombre">Nombre</label>
                                <input type="text" class="form-control form-control-sm" id="ds-admin-nombre" name="nombre" maxlength="250" required>
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-nacionalidad">Nacionalidad</label>
                                <input type="text" class="form-control form-control-sm" id="ds-admin-nacionalidad" name="nacionalidad" maxlength="60" placeholder="ECUATORIANA">
                            </div>
                            <div class="col-md-3">
                                <label class="<?= $dsLabel ?>" for="ds-admin-correo">Correo</label>
                                <input type="email" class="form-control form-control-sm" id="ds-admin-correo" name="correo" maxlength="150">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-fecha_nombramiento">Fecha de nombramiento</label>
                                <input type="date" class="form-control form-control-sm" id="ds-admin-fecha_nombramiento" name="fecha_nombramiento">
                            </div>
                            <div class="col-md-1">
                                <label class="<?= $dsLabel ?>" for="ds-admin-periodo_anios">Período (años)</label>
                                <input type="number" class="form-control form-control-sm" id="ds-admin-periodo_anios" name="periodo_anios" min="1" max="50">
                            </div>
                            <div class="col-md-2">
                                <label class="<?= $dsLabel ?>" for="ds-admin-fecha_inscripcion_rm" title="Inscripción del nombramiento en el Registro Mercantil">Inscripción R. Mercantil</label>
                                <input type="date" class="form-control form-control-sm" id="ds-admin-fecha_inscripcion_rm" name="fecha_inscripcion_rm">
                            </div>
                            <div class="col-md-1">
                                <label class="<?= $dsLabel ?>" for="ds-admin-estado">Estado</label>
                                <select class="form-select form-select-sm" id="ds-admin-estado" name="estado"><?= $dsOpciones(DSR::ESTADOS, false) ?></select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" id="ds-admin-es_representante_legal" name="es_representante_legal" value="1">
                                    <label class="form-check-label small fw-bold" for="ds-admin-es_representante_legal">Representante legal</label>
                                </div>
                            </div>
                            <div class="col-12 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="DS_cerrarForm('admin')">Cancelar</button>
                                <button type="submit" class="btn btn-sm btn-primary" id="ds-btn-admin"><i class="bi bi-save me-1"></i>Guardar administrador</button>
                            </div>
                        </form>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover table-bordered mb-0 ds-tabla">
                                <thead class="table-light"><tr>
                                    <th>Cargo</th><th>Identificación</th><th>Nombre</th><th>Correo</th>
                                    <th>Nombramiento</th><th class="text-center">Período</th><th>Inscripción R.M.</th>
                                    <th class="text-center">Estado</th><th style="width:70px"></th>
                                </tr></thead>
                                <tbody id="ds-tbody-admin"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                <?php if (!empty($perm['actualizar'])): ?>
                <button type="button" class="btn btn-sm btn-primary" id="ds-btn-compania" onclick="DS_guardarCompania()"><i class="bi bi-save me-1"></i>Guardar datos de la compañía</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script>
    window.DS_CATALOGOS = <?= json_encode([
        'cargos' => DSR::CARGOS,
        'estados' => DSR::ESTADOS,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
