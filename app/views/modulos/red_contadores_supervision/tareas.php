<?php
/**
 * Red Contable — supervisión de CMG: solicitudes de trabajo de las empresas (paso 4).
 *
 * @var string $titulo
 * @var array  $perm
 * @var string $rutaModulo
 * @var string $vista       por_asignar | en_curso | por_revisar | cerradas | todas
 * @var array  $conteos     vista => cantidad
 * @var array  $rows
 * @var int    $total
 * @var int    $page
 * @var int    $perPage
 * @var int    $totalPages
 * @var string $buscar
 * @var string $ordenJson
 * @var array  $vistaConfig
 */

use App\controllers\modulos\RedContadoresSupervisionController as RCS;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;

$base    = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . $rutaModulo;
$from    = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$to      = $total > 0 ? min($page * $perPage, $total) : 0;
$ordenArr = json_decode($ordenJson, true) ?: [];

$columnasTabla = [
    'numero'    => 'N.º',
    'fecha'     => 'Fecha',
    'empresa'   => 'Empresa',
    'seudonimo' => 'Seudónimo',
    'tipo'      => 'Trabajo',
    'titulo'    => 'Título',
    'limite'    => 'Fecha límite',
    'estado'    => 'Estado',
    'miembro'   => 'Miembro',
    'revisor'   => 'Revisor',
    'adjuntos'  => 'Adjuntos',
    'avance'    => 'Avance',
];
$th = static function (string $col, string $txt, string $clase = ''): string {
    return '<th class="' . trim($clase . ' sortable-header') . '" role="button" data-sort="' . $col . '" data-col="' . $col . '">' . $txt
        . ' <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>';
};
?>
<style>
    .rct-header { flex-shrink: 0; }
    .red-tareas-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .red-sup-row { cursor: pointer; }
    #rct-vistas .nav-link { padding: .2rem .7rem; font-size: .8rem; }
    .rct-ficha dt { font-size: .72rem; color: #6c757d; font-weight: 500; margin-bottom: 0; }
    .rct-ficha dd { font-size: .85rem; margin-bottom: .6rem; }
    .rct-texto { white-space: pre-line; max-height: 160px; overflow-y: auto; }
    .rct-hilo { max-height: 240px; overflow-y: auto; background: #f8f9fa; }
    .rct-msg { font-size: .82rem; border-radius: .5rem; padding: .35rem .6rem; margin-bottom: .4rem; max-width: 92%; white-space: pre-line; }
    .rct-msg.sup { background: #e7f1ff; margin-left: auto; }
    .rct-msg.otro { background: #fff; border: 1px solid #e5e7eb; }
    .rct-msg small { display: block; color: #6c757d; font-size: .7rem; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="rct-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-briefcase"></i> <?= htmlspecialchars($titulo) ?></h5>
    <ul class="nav nav-pills" id="rct-vistas">
        <?php foreach (RCS::VISTAS_TAREAS as $clave => [$etq]): ?>
            <li class="nav-item">
                <a class="nav-link <?= $clave === $vista ? 'active' : '' ?>" href="#" data-vista="<?= $clave ?>">
                    <?= htmlspecialchars($etq) ?>
                    <span class="badge rounded-pill <?= $clave === $vista ? 'bg-white text-primary' : 'bg-secondary bg-opacity-10 text-secondary' ?> ms-1" data-conteo="<?= $clave ?>"><?= (int) ($conteos[$clave] ?? 0) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3" id="modulo-red-contadores-tareas">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Las claves deben existir en los mapas de RedSupervisionRepository::getListado().
            $tS = 'Solicitud';
            $opc = static fn (array $cat): array => array_map(static fn ($k, $v) => ['v' => (string) $k, 'l' => is_array($v) ? $v[0] : $v], array_keys($cat), $cat);
            $filtrosRct = [
                ['tab' => $tS, 'key' => 'numero',     'label' => 'N.º de solicitud', 'icon' => 'bi-hash',          'type' => 'number_range', 'grupo' => 'Solicitud', 'col' => 4],
                ['tab' => $tS, 'key' => 'tipo',       'label' => 'Trabajo',          'icon' => 'bi-briefcase',     'type' => 'select', 'grupo' => 'Solicitud', 'col' => 4, 'options' => $opc(RedContadores::TRABAJOS)],
                ['tab' => $tS, 'key' => 'estado',     'label' => 'Estado',           'icon' => 'bi-flag',          'type' => 'select', 'grupo' => 'Solicitud', 'col' => 4, 'options' => $opc(RedContadores::ESTADOS_TAREA)],
                ['tab' => $tS, 'key' => 'titulo',     'label' => 'Título',           'icon' => 'bi-card-heading',  'type' => 'text', 'grupo' => 'Solicitud', 'col' => 6],
                ['tab' => $tS, 'key' => 'descripcion', 'label' => 'Descripción',     'icon' => 'bi-text-paragraph', 'type' => 'text', 'grupo' => 'Solicitud', 'col' => 6],
                ['tab' => $tS, 'key' => 'empresa',    'label' => 'Empresa',          'icon' => 'bi-building',      'type' => 'text', 'grupo' => 'Empresa', 'col' => 4],
                ['tab' => $tS, 'key' => 'ruc',        'label' => 'RUC',              'icon' => 'bi-card-text',     'type' => 'text', 'grupo' => 'Empresa', 'col' => 4],
                ['tab' => $tS, 'key' => 'seudonimo',  'label' => 'Seudónimo',        'icon' => 'bi-incognito',     'type' => 'text', 'grupo' => 'Empresa', 'col' => 4],
                ['tab' => $tS, 'key' => 'solicitante', 'label' => 'Solicitó',        'icon' => 'bi-person',        'type' => 'text', 'grupo' => 'Empresa', 'col' => 4],
                ['tab' => $tS, 'key' => 'miembro',    'label' => 'Miembro',          'icon' => 'bi-person-badge',  'type' => 'text', 'grupo' => 'Red', 'col' => 4],
                ['tab' => $tS, 'key' => 'revisor',    'label' => 'Revisor',          'icon' => 'bi-person-check',  'type' => 'text', 'grupo' => 'Red', 'col' => 4],
                ['tab' => $tS, 'key' => 'fecha',      'label' => 'Fecha de solicitud', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
                ['tab' => $tS, 'key' => 'limite',     'label' => 'Fecha límite',     'icon' => 'bi-calendar-x',    'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorRCT"></div>
            <input type="hidden" id="rct-buscar" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/red_contadores_supervision_tareas') ?>,
                        containerId: 'fmBuscadorRCT',
                        hiddenInputId: 'rct-buscar',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de solicitudes',
                        inputWidth: 420,
                        extraId: 'fmExtraRCT',
                        fields: <?= json_encode($filtrosRct, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyRct',
                        onApply: () => window.RCT_buscar && window.RCT_buscar(1),
                    }).init();
                });
            </script>

            <div id="fmExtraRCT" class="btn-group btn-group-sm">
                <?= PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig, RCS::PREF_TAREAS) ?>
                <a id="btnExportPdf" href="<?= htmlspecialchars(RCS::urlExportTareas('export-tareas-pdf', $vista, $buscar, $ordenArr)) ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= htmlspecialchars(RCS::urlExportTareas('export-tareas-excel', $vista, $buscar, $ordenArr)) ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                <a href="<?= htmlspecialchars($urlBase) ?>" class="btn btn-outline-secondary" title="Postulaciones y miembros de la Red">
                    <i class="bi bi-person-badge"></i><span class="d-none d-md-inline"> Contadores</span>
                </a>
                <a href="<?= htmlspecialchars($urlBase) ?>/pagos" class="btn btn-outline-secondary" title="Lo aprobado de cada miembro en un periodo (base del pago)">
                    <i class="bi bi-cash-coin"></i><span class="d-none d-md-inline"> Conteo para pago</span>
                </a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm"><?= RCS::paginacionHtml($page, $totalPages, 'RCT_pagina') ?></div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="red-tareas-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <?= $th('numero', 'N.º', 'ps-3') ?>
                        <?= $th('fecha', 'Fecha') ?>
                        <?= $th('empresa', 'Empresa') ?>
                        <?= $th('seudonimo', 'Seudónimo') ?>
                        <?= $th('tipo', 'Trabajo') ?>
                        <?= $th('titulo', 'Título') ?>
                        <?= $th('limite', 'Fecha límite') ?>
                        <?= $th('estado', 'Estado') ?>
                        <?= $th('miembro', 'Miembro') ?>
                        <?= $th('revisor', 'Revisor') ?>
                        <?= $th('adjuntos', 'Adjuntos', 'text-center') ?>
                        <?= $th('avance', 'Avance', 'pe-3 text-center') ?>
                    </tr>
                </thead>
                <tbody id="tbodyRct">
                    <?php if ($rows === []): ?>
                        <?= RCS::filaTareaVacia($vista, $buscar !== '') ?>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?= RCS::filaTareaHtml($r) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ═══ Modal: solicitud ═══ -->
<div class="modal fade" id="modalRedTarea" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-briefcase text-primary"></i><span id="rct-titulo-modal">Solicitud</span><span id="rct-estado"></span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small py-2 d-none" id="rct-aviso-pausa">
                    <i class="bi bi-pause-circle me-1"></i>La empresa desactivó la Red Contable: la solicitud queda en pausa y no se puede asignar hasta que la reactive.
                </div>
                <div class="row g-3">
                    <!-- Datos de la solicitud -->
                    <div class="col-lg-6">
                        <dl class="row rct-ficha mb-0">
                            <div class="col-md-8"><dt>Empresa (solo la ve CMG)</dt><dd id="rct-empresa"></dd></div>
                            <div class="col-md-4"><dt>Seudónimo para la Red</dt><dd id="rct-seudonimo" class="fw-semibold"></dd></div>
                            <div class="col-md-4"><dt>Trabajo</dt><dd id="rct-tipo"></dd></div>
                            <div class="col-md-4"><dt>Nivel mínimo</dt><dd id="rct-minimo"></dd></div>
                            <div class="col-md-4"><dt>Fecha límite</dt><dd id="rct-limite"></dd></div>
                            <div class="col-12 d-none" id="rct-wrap-periodo"><dt>Periodo a trabajar</dt><dd id="rct-periodo"></dd></div>
                            <div class="col-12 d-none" id="rct-wrap-diagnostico"><dt>Documentos sin asiento del periodo</dt>
                                <dd class="d-flex flex-wrap align-items-center gap-2"><span id="rct-diagnostico" class="small"></span>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="rct-btn-diagnostico" title="Ensaya la generación de cada asiento sin grabar nada y guarda qué le falta a cada documento; la Red lo ve en «Sin asiento»"><i class="bi bi-search me-1"></i>Diagnosticar</button></dd></div>
                            <div class="col-12"><dt>Título</dt><dd id="rct-titulo"></dd></div>
                            <div class="col-12"><dt>Descripción de la empresa</dt><dd class="rct-texto border rounded-3 p-2 bg-light" id="rct-descripcion"></dd></div>
                            <div class="col-md-6"><dt>Solicitó</dt><dd id="rct-solicitante"></dd></div>
                            <div class="col-md-6"><dt>Fecha</dt><dd id="rct-fecha"></dd></div>
                            <div class="col-12"><dt>Archivos de la empresa</dt><dd id="rct-adjuntos"></dd></div>
                            <div class="col-12"><dt>Registros de la Red</dt><dd class="d-flex flex-wrap align-items-center gap-2"><span id="rct-registros"></span>
                                <a class="btn btn-sm btn-outline-primary d-none" id="rct-revisar" href="#"><i class="bi bi-clipboard-check me-1"></i>Revisar registros</a></dd></div>
                            <div class="col-12 d-none" id="rct-wrap-revision"><dt>Revisión contable</dt>
                                <dd><div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span id="rct-hallazgos" class="small"></span>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="rct-btn-hallazgos" title="Corre la detección de Auditoría Contable sobre el periodo (sin guardar incidencias) y deja la foto para la Red"><i class="bi bi-search me-1"></i>Actualizar hallazgos</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="rct-btn-observaciones"><i class="bi bi-chat-square-text me-1"></i>Observaciones e informe</button></div>
                                    <div id="rct-observaciones"></div></dd></div>
                            <div class="col-12 d-none" id="rct-wrap-propuestas"><dt>Propuestas de cuenta</dt>
                                <dd><button type="button" class="btn btn-sm btn-outline-primary mb-2" id="rct-btn-propuestas"><i class="bi bi-lightbulb me-1"></i>Ver propuestas</button>
                                    <div id="rct-propuestas"></div></dd></div>
                            <div class="col-12 d-none" id="rct-wrap-motivo"><dt>Motivo de la cancelación</dt><dd id="rct-motivo"></dd></div>
                        </dl>
                        <div class="small text-muted"><i class="bi bi-shield-lock me-1"></i>La Red ve solo el seudónimo y tus instrucciones; no ve el título, la descripción ni el nombre de la empresa.</div>
                    </div>

                    <!-- Asignación -->
                    <div class="col-lg-6">
                        <div class="border rounded-3 p-3 h-100">
                            <h6 class="fw-bold small mb-3"><i class="bi bi-person-gear me-1 text-primary"></i>Asignación</h6>
                            <div class="mb-2">
                                <label class="form-label small d-block mb-1" for="rct-miembro">Quién hace el trabajo</label>
                                <select class="form-select form-select-sm" id="rct-miembro"></select>
                                <div class="form-text" id="rct-miembro-ayuda"></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small d-block mb-1" for="rct-revisor">Quién lo revisa</label>
                                <select class="form-select form-select-sm" id="rct-revisor"></select>
                                <div class="form-text" id="rct-revisor-ayuda">Siempre alguien de un nivel más alto. Sin revisor de la Red, revisa el supervisor de CMG.</div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small d-block mb-1" for="rct-acceso">Acceso a la empresa hasta</label>
                                <input type="datetime-local" class="form-control form-control-sm" id="rct-acceso" style="max-width:220px;">
                                <div class="form-text">Vacío: la fecha límite o <?= RedContadores::ACCESO_DIAS_DEFECTO ?> días. Máximo <?= RedContadores::ACCESO_DIAS_MAXIMO ?> días.</div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small d-block mb-1" for="rct-valor">Valor acordado para el miembro <span class="text-muted">(opcional)</span></label>
                                <div class="input-group input-group-sm" style="max-width:180px;">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" id="rct-valor" min="0" step="0.01" inputmode="decimal">
                                </div>
                                <div class="form-text">Lo que CMG le pagará por esta tarea. El miembro no lo ve aquí.</div>
                            </div>
                            <div>
                                <label class="form-label small d-block mb-1" for="rct-instrucciones">Instrucciones para la Red <span class="text-muted">(opcional)</span></label>
                                <textarea class="form-control form-control-sm" id="rct-instrucciones" rows="3" maxlength="2000" placeholder="Qué registrar, de qué fechas, qué archivos usar… sin datos que identifiquen a la empresa."></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Mensajes -->
                    <?php foreach (['empresa' => ['Con la empresa', 'bi-building', 'La empresa ve tus mensajes como «Supervisor CMG».'], 'red' => ['Con la Red', 'bi-people', 'Solo los ve quien trabaja y quien revisa. No escribas el nombre de la empresa.']] as $canal => [$etq, $ico, $ayuda]): ?>
                        <div class="col-lg-6">
                            <div class="border rounded-3 h-100 d-flex flex-column">
                                <div class="px-3 py-2 border-bottom small fw-bold"><i class="bi <?= $ico ?> me-1 text-primary"></i><?= $etq ?></div>
                                <div class="rct-hilo flex-grow-1 p-2" id="rct-hilo-<?= $canal ?>"></div>
                                <div class="p-2 border-top">
                                    <div class="input-group input-group-sm">
                                        <textarea class="form-control" id="rct-msg-<?= $canal ?>" rows="1" maxlength="2000" placeholder="Escribe un mensaje..."></textarea>
                                        <button type="button" class="btn btn-outline-primary" data-enviar="<?= $canal ?>"><i class="bi bi-send"></i></button>
                                    </div>
                                    <div class="form-text"><?= $ayuda ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between">
                <div>
                    <button type="button" class="btn btn-sm btn-outline-danger d-none" id="rct-btn-cancelar"><i class="bi bi-x-circle me-1"></i>Cancelar solicitud</button>
                </div>
                <div class="d-flex gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-sm btn-primary d-none" id="rct-btn-asignar"><i class="bi bi-check2-circle me-1"></i>Guardar asignación</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    window.RCT_CFG = {
        url: <?= json_encode($urlBase) ?>,
        puedeDecidir: <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>,
        vista: <?= json_encode($vista) ?>,
        sorts: <?= $ordenJson ?: '[]' ?>,
        page: <?= (int) $page ?>,
        modulo: <?= json_encode(RCS::PREF_TAREAS) ?>
    };
</script>
<script src="<?= $base ?>/js/modulos/red_propuestas_decidir.js?v=<?= asset_ver('/js/modulos/red_propuestas_decidir.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/red_contadores_tareas.js?v=<?= asset_ver('/js/modulos/red_contadores_tareas.js') ?>"></script>
