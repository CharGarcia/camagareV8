<?php
/**
 * Expediente de solo lectura de una tarea de la Red (fase 2, paso 3): la contabilidad del
 * periodo de la tarea, dentro del panel de la Red. Solo el seudónimo del cliente; nunca el
 * nombre ni el RUC de la empresa. Los datos los pide public/js/red_contadores_expediente.js a
 * /red-contadores/expediente-datos, que valida el acceso en cada llamada.
 *
 * @var array  $ctx       contexto de RedLecturaService
 * @var string $urlDatos
 * @var string $urlVolver
 */
use App\Helpers\RedContadores;

$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$b = rtrim(BASE_URL, '/');
$periodo = RedContadores::textoPeriodo($ctx['desde'], $ctx['hasta']);
$tituloPagina = 'Expediente · Tarea #' . (int) $ctx['id_tarea'];
$subtitulo    = RedContadores::etiquetaTrabajo($ctx['tipo']) . ' · Cliente ' . $ctx['seudonimo'] . ' · ' . $periodo;
$barraDerecha = '<a href="' . $e($urlVolver) . '"><i class="bi bi-arrow-left me-1"></i>Mi panel</a>';
$anchoPagina  = 1240;
$cabezaExtra  = '<style>
    .exp-tabla { font-size: .82rem; }
    .exp-tabla th { background: #f1f5f9; white-space: nowrap; font-weight: 600; }
    .exp-tabla td.num, .exp-tabla th.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .exp-scroll { overflow-x: auto; }
    .exp-kpi { border: 1px solid #e2e8f0; border-radius: .75rem; padding: .6rem .9rem; background: #fff; min-width: 150px; }
    .exp-kpi .v { font-size: 1.15rem; font-weight: 700; }
    .exp-kpi .l { font-size: .75rem; color: #64748b; }
    .exp-link { cursor: pointer; color: #0d6efd; }
    .exp-link:hover { text-decoration: underline; }
    .exp-nivel-1 td { font-weight: 700; } .exp-nivel-2 td { font-weight: 600; }
    .nav-tabs .nav-link { font-size: .88rem; }
</style>';
require MVC_APP . '/views/publica/red-contadores/_cabecera.php';
?>
    <div class="alert alert-light border rounded-3 small d-flex gap-2 align-items-start">
        <i class="bi bi-eye mt-1"></i>
        <div>
            Consulta de <strong>solo lectura</strong> de la contabilidad del cliente <strong><?= $e($ctx['seudonimo']) ?></strong>
            del periodo <strong><?= $e($periodo) ?></strong>. No puedes ver otras fechas ni modificar nada.
            Tu acceso vence el <?= $e(date('d-m-Y H:i', strtotime($ctx['acceso_hasta']))) ?>. Cada consulta queda registrada.
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom-0 pt-3 px-3">
            <ul class="nav nav-tabs card-header-tabs" id="exp-tabs" role="tablist">
                <?php foreach ($ctx['pestanas'] as $i => $p): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $i === 0 ? 'active' : '' ?>" type="button" data-pestana="<?= $e($p) ?>" role="tab">
                            <?= $e(RedContadores::PESTANAS_EXPEDIENTE_TITULO[$p] ?? $p) ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card-body p-3">
            <div id="exp-panel-resumen" class="exp-panel"></div>

            <div id="exp-panel-balance" class="exp-panel d-none"></div>

            <div id="exp-panel-sin_asiento" class="exp-panel d-none"></div>

            <div id="exp-panel-propuestas" class="exp-panel d-none"></div>

            <div id="exp-panel-hallazgos" class="exp-panel d-none"></div>

            <div id="exp-panel-observaciones" class="exp-panel d-none"></div>

            <div id="exp-panel-mayores" class="exp-panel d-none">
                <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
                    <div style="min-width:320px; flex:1; max-width:520px;">
                        <label class="form-label d-block" for="exp-cuenta">Cuenta</label>
                        <select class="form-select form-select-sm" id="exp-cuenta"><option value="">Cargando cuentas…</option></select>
                    </div>
                </div>
                <div id="exp-mayor"></div>
            </div>

            <div id="exp-panel-asientos" class="exp-panel d-none">
                <form class="d-flex flex-wrap gap-2 align-items-end mb-3" id="exp-form-asientos">
                    <div style="width:340px;">
                        <label class="form-label d-block" for="exp-buscar">Buscar</label>
                        <input type="search" class="form-control form-control-sm" id="exp-buscar" maxlength="200"
                               placeholder="Número, concepto u origen">
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Mostrar</button>
                </form>
                <div id="exp-asientos"></div>
            </div>
        </div>
    </div>

    <!-- Observar (solo quien hace una Revisión contable) -->
    <div class="modal fade" id="exp-modal-observacion" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold" id="exp-obs-titulo">Nueva observación</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="exp-obs-id">
                    <input type="hidden" id="exp-obs-ref-tipo" value="general">
                    <input type="hidden" id="exp-obs-ref-id" value="">
                    <div class="small mb-3"><span class="text-muted">Sobre:</span> <strong id="exp-obs-sobre">General</strong></div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label d-block small" for="exp-obs-tipo">Tipo</label>
                            <select class="form-select form-select-sm" id="exp-obs-tipo">
                                <?php foreach (RedContadores::OBS_TIPOS as $k => $v): ?><option value="<?= $e($k) ?>"><?= $e($v) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label d-block small" for="exp-obs-importancia">Importancia</label>
                            <select class="form-select form-select-sm" id="exp-obs-importancia">
                                <?php foreach (RedContadores::OBS_IMPORTANCIAS as $k => $v): ?><option value="<?= $e($k) ?>" <?= $k === 'media' ? 'selected' : '' ?>><?= $e($v) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label d-block small" for="exp-obs-hallazgo">Qué encontraste</label>
                        <textarea class="form-control form-control-sm" id="exp-obs-hallazgo" rows="4" maxlength="4000"></textarea>
                    </div>
                    <div>
                        <label class="form-label d-block small" for="exp-obs-recomendacion">Qué recomiendas (opcional)</label>
                        <textarea class="form-control form-control-sm" id="exp-obs-recomendacion" rows="3" maxlength="4000"></textarea>
                    </div>
                    <div class="small text-muted mt-2">La revisión solo observa: no cambia nada de la contabilidad de la empresa.</div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-primary" id="exp-obs-guardar"><i class="bi bi-check-lg me-1"></i>Guardar observación</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Proponer / corregir una cuenta (solo quien hace la tarea de Cuentas para asientos) -->
    <div class="modal fade" id="exp-modal-propuesta" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold">Proponer cuenta</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="exp-prop-id">
                    <input type="hidden" id="exp-prop-clave">
                    <div class="small mb-3" id="exp-prop-hueco"></div>
                    <div class="mb-3 d-none" id="exp-prop-wrap-nivel">
                        <label class="form-label d-block small fw-semibold">Dónde poner la cuenta</label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="exp-prop-nivel" id="exp-prop-nivel-fila" value="fila" checked>
                            <label class="form-check-label small" for="exp-prop-nivel-fila" id="exp-prop-nivel-fila-txt">Solo en esta fila</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="exp-prop-nivel" id="exp-prop-nivel-general" value="general">
                            <label class="form-check-label small" for="exp-prop-nivel-general">General (todos los documentos de este concepto)</label>
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="exp-prop-modo" id="exp-prop-modo-existe" value="existe" checked>
                            <label class="form-check-label small" for="exp-prop-modo-existe">Una cuenta que la empresa ya tiene</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="exp-prop-modo" id="exp-prop-modo-nueva" value="nueva">
                            <label class="form-check-label small" for="exp-prop-modo-nueva">Sugerir una cuenta nueva</label>
                        </div>
                    </div>
                    <div id="exp-prop-existe" class="mb-3 position-relative">
                        <label class="form-label d-block small" for="exp-prop-cuenta-txt">Cuenta de la empresa</label>
                        <input type="hidden" id="exp-prop-cuenta">
                        <input type="search" class="form-control form-control-sm" id="exp-prop-cuenta-txt" autocomplete="off" maxlength="60"
                               placeholder="Escribe código o nombre (mínimo 2 letras)">
                        <div class="form-check mt-1 d-none" id="exp-prop-wrap-tipo">
                            <input class="form-check-input" type="checkbox" id="exp-prop-solo-tipo" checked>
                            <label class="form-check-label small text-muted" for="exp-prop-solo-tipo" id="exp-prop-solo-tipo-txt"></label>
                        </div>
                        <div class="list-group position-absolute w-100 shadow-sm d-none" style="z-index:20; max-height:240px; overflow:auto" id="exp-prop-cuenta-lista"></div>
                    </div>
                    <div id="exp-prop-nueva" class="mb-3 d-none">
                        <div class="row g-2">
                            <div class="col-12 position-relative">
                                <label class="form-label d-block small" for="exp-prop-madre-txt">Cuenta madre (nivel 4)</label>
                                <input type="hidden" id="exp-prop-madre">
                                <input type="search" class="form-control form-control-sm" id="exp-prop-madre-txt" autocomplete="off" maxlength="60"
                                       placeholder="Escribe código o nombre del grupo (mínimo 2 letras)">
                                <div class="list-group position-absolute w-100 shadow-sm d-none" style="z-index:20; max-height:240px; overflow:auto" id="exp-prop-madre-lista"></div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label d-block small" for="exp-prop-nombre">Nombre de la cuenta nueva</label>
                                <input type="text" class="form-control form-control-sm" id="exp-prop-nombre" maxlength="200">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-block small" for="exp-prop-codigo">Código (opcional)</label>
                                <input type="text" class="form-control form-control-sm" id="exp-prop-codigo" maxlength="50" placeholder="Se asigna solo">
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Una cuenta nueva la aprueba la empresa o el supervisor de CMG, no el revisor de la Red.</div>
                    </div>
                    <div>
                        <label class="form-label d-block small" for="exp-prop-justificacion">Justificación</label>
                        <textarea class="form-control form-control-sm" id="exp-prop-justificacion" rows="3" maxlength="2000"
                                  placeholder="Por qué esta cuenta: es lo que lee quien aprueba"></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-primary" id="exp-prop-guardar"><i class="bi bi-check-lg me-1"></i>Guardar propuesta</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Asiento (solo lectura) -->
    <div class="modal fade" id="exp-modal-asiento" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold" id="exp-asiento-titulo">Asiento</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" id="exp-asiento-cuerpo"></div>
            </div>
        </div>
    </div>

    <script>
        window.EXP_CFG = <?= json_encode([
            'url'      => $urlDatos,
            'id'       => (int) $ctx['id_tarea'],
            'pestanas' => $ctx['pestanas'],
            'urlPropuesta' => $b . '/red-contadores/propuesta',
            'urlObservacion' => $b . '/red-contadores/observacion',
            // Quien hace una Revisión contable escribe observaciones; el revisor las decide en Observaciones.
            'observar' => $ctx['tipo'] === 'revision_contable' && $ctx['papel'] === 'trabajo'
                && in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true),
            // Quien hace una tarea de Cuentas para asientos propone; el revisor decide en la pestaña Propuestas.
            'proponer' => $ctx['tipo'] === 'cuentas_asientos' && $ctx['papel'] === 'trabajo'
                && in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= $e($b) ?>/js/red_contadores_expediente.js?v=<?= asset_ver('/js/red_contadores_expediente.js') ?>"></script>
<?php require MVC_APP . '/views/publica/red-contadores/_pie.php'; ?>
