<?php
/**
 * Red Contable — pantalla de la empresa.
 *
 * @var string     $titulo
 * @var array      $perm
 * @var string     $rutaModulo
 * @var array|null $red        configuración de la Red (null = nunca activada)
 * @var bool       $esAdmin    nivel 2 o 3: puede activar/desactivar
 * @var array      $rows
 * @var int        $total
 * @var int        $page
 * @var int        $perPage
 * @var int        $totalPages
 * @var string     $buscar
 * @var string     $ordenJson
 * @var string     $ordenCadena
 * @var array      $vistaConfig
 */

use App\controllers\modulos\RedContadoresEmpresaController as RCE;
use App\Helpers\InformacionRegistro;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;

$base    = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . $rutaModulo;
$activa  = $red !== null && !empty($red['activo']);
$from    = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$to      = $total > 0 ? min($page * $perPage, $total) : 0;
$qsExp   = '?b=' . urlencode($buscar) . '&orden=' . urlencode($ordenCadena);

$columnasTabla = [
    'numero'       => 'N.º',
    'fecha'        => 'Fecha',
    'tipo'         => 'Trabajo',
    'titulo'       => 'Título',
    'fecha_limite' => 'Fecha límite',
    'estado'       => 'Estado',
    'avance'       => 'Avance',
    'solicitante'  => 'Solicitado por',
];
$pestanas = ['rce-tab-archivos' => 'Archivos', 'rce-tab-mensajes' => 'Mensajes'];
$pestanas += InformacionRegistro::pestanaConfigurable('rce');
?>
<style>
    .rce-header { flex-shrink: 0; }
    .red-contadores-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .red-sol-row { cursor: pointer; }
    .rce-msgs { max-height: 320px; overflow-y: auto; background: #f8f9fa; }
    .rce-msg { max-width: 80%; }
    .rce-msg-propio { margin-left: auto; background: #e7f1ff; }
    .rce-terminos li { margin-bottom: .35rem; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>
<?= PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig) ?>

<div class="rce-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold d-flex align-items-center gap-2 flex-wrap">
        <span><i class="bi bi-people"></i> <?= htmlspecialchars($titulo) ?></span>
        <span id="rce-estado-red">
            <?php if ($activa): ?>
                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 fw-medium">
                    Activa · <?= htmlspecialchars(implode(', ', array_map([RedContadores::class, 'etiquetaTrabajo'], $red['trabajos']))) ?>
                </span>
            <?php else: ?>
                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 fw-medium">No activada</span>
            <?php endif; ?>
        </span>
    </h5>
    <?php if (!empty($perm['crear'])): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" id="rce-btn-nueva" <?= $activa ? '' : 'disabled title="Primero hay que activar la Red"' ?>>
            <i class="bi bi-plus-lg"></i> Nueva solicitud
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3" id="modulo-red-contadores-empresa">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar (FiltrosModal). Las claves deben existir en los mapas de
            // RedTareaRepository::getListadoEmpresa().
            $tS = 'Solicitud';
            $filtrosRce = [
                ['tab' => $tS, 'key' => 'numero',      'label' => 'N.º',            'icon' => 'bi-hash',          'type' => 'number_range', 'grupo' => 'Solicitud', 'col' => 4],
                ['tab' => $tS, 'key' => 'tipo',        'label' => 'Trabajo',        'icon' => 'bi-briefcase',     'type' => 'select', 'grupo' => 'Solicitud', 'col' => 4,
                    'options' => array_map(fn($k, $l) => ['v' => $k, 'l' => $l], array_keys(RedContadores::TRABAJOS), RedContadores::TRABAJOS)],
                ['tab' => $tS, 'key' => 'estado',      'label' => 'Estado',         'icon' => 'bi-flag',          'type' => 'select', 'grupo' => 'Solicitud', 'col' => 4,
                    'options' => array_map(fn($k, $e) => ['v' => $k, 'l' => $e[0]], array_keys(RedContadores::ESTADOS_TAREA), RedContadores::ESTADOS_TAREA)],
                ['tab' => $tS, 'key' => 'titulo',      'label' => 'Título',         'icon' => 'bi-card-text',     'type' => 'text', 'grupo' => 'Detalle', 'col' => 6],
                ['tab' => $tS, 'key' => 'descripcion', 'label' => '¿Qué necesitas?', 'icon' => 'bi-chat-left-text', 'type' => 'text', 'grupo' => 'Detalle', 'col' => 6],
                ['tab' => $tS, 'key' => 'fecha',       'label' => 'Fecha',          'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
                ['tab' => $tS, 'key' => 'limite',      'label' => 'Fecha límite',   'icon' => 'bi-calendar-check', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
                ['tab' => $tS, 'key' => 'solicitante', 'label' => 'Solicitado por', 'icon' => 'bi-person',        'type' => 'text', 'grupo' => 'Registro', 'col' => 6],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorRCE"></div>
            <input type="hidden" id="rce-buscar" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/red_contadores_empresa') ?>,
                        containerId: 'fmBuscadorRCE',
                        hiddenInputId: 'rce-buscar',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de solicitudes',
                        inputWidth: 420,
                        extraId: 'fmExtraRCE',
                        fields: <?= json_encode($filtrosRce, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyRce',
                        onApply: () => window.RCE_buscar && window.RCE_buscar(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraRCE" class="btn-group btn-group-sm">
                <?= PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig, $rutaModulo) ?>
                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf<?= $qsExp ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel<?= $qsExp ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                <?php if ($esAdmin && !empty($perm['actualizar'])): ?>
                    <button type="button" class="btn btn-outline-secondary" id="rce-btn-config" title="<?= $activa ? 'Configurar la Red' : 'Activar la Red' ?>">
                        <i class="bi bi-gear"></i><span class="d-none d-md-inline"> <?= $activa ? 'Configurar la Red' : 'Activar la Red' ?></span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Paginación -->
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm"><?= RCE::paginacionHtml($page, $totalPages) ?></div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="red-contadores-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero" data-col="numero">N.º <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="fecha" data-col="fecha">Fecha <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="tipo" data-col="tipo">Trabajo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="titulo" data-col="titulo">Título <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="fecha_limite" data-col="fecha_limite">Fecha límite <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="avance" data-col="avance" title="Transacciones aprobadas / registradas">Avance <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="pe-3 sortable-header" role="button" data-sort="solicitante" data-col="solicitante">Solicitado por <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                    </tr>
                </thead>
                <tbody id="tbodyRce">
                    <?php if ($rows === []): ?>
                        <?php if (!$activa && $buscar === ''): ?>
                            <tr><td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-3 d-block mb-2"></i>
                                <div class="fw-medium">¿Quieres que la Red Contable de CaMaGaRe se encargue de tus transacciones?</div>
                                <div class="small mt-1">
                                    <?= $esAdmin
                                        ? 'Pulsa <strong>Activar la Red</strong>, elige qué trabajos delegas y acepta los términos.'
                                        : 'Pídele a un administrador de la empresa que active la Red.' ?>
                                </div>
                            </td></tr>
                        <?php else: ?>
                            <?= RCE::filaVacia($buscar !== '') ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?= RCE::filaHtml($r) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ═══ Modal: configurar / activar la Red ═══ -->
<div class="modal fade" id="modalRedConfig" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-people me-2 text-primary"></i><span id="rce-config-titulo">Red Contable</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-3">
                    Contadores y auditores inscritos en CaMaGaRe hacen por ti los trabajos que elijas, sin ver el nombre de
                    tu empresa. Otro miembro de la Red revisa su trabajo y el supervisor de CMG coordina todo.
                </p>

                <label class="form-label small fw-bold d-block mb-1">Trabajos que delegas <span class="text-danger">*</span></label>
                <div class="d-flex flex-column gap-2 mb-3" id="rce-config-trabajos">
                    <?php foreach (RedContadores::trabajosOfrecidos() as $clave => $etq): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="<?= $clave ?>" id="rce-trab-<?= $clave ?>">
                            <label class="form-check-label small" for="rce-trab-<?= $clave ?>">
                                <span class="fw-semibold"><?= htmlspecialchars($etq) ?></span>
                                <span class="d-block text-muted"><?= htmlspecialchars(RedContadores::TRABAJOS_DESCRIPCION[$clave] ?? '') ?></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="rce-config-terminos">
                    <label class="form-label small fw-bold d-block mb-1">Términos (versión <?= RedContadores::TERMINOS_VERSION ?>)</label>
                    <div class="border rounded-3 p-3 bg-light small mb-2" style="max-height:220px;overflow:auto;">
                        <ul class="mb-0 ps-3 rce-terminos">
                            <?php foreach (RedContadores::TERMINOS_EMPRESA as $t): ?>
                                <li><?= htmlspecialchars($t) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="rce-acepta">
                        <label class="form-check-label small" for="rce-acepta">Leí y acepto los términos a nombre de la empresa.</label>
                    </div>
                </div>

                <div class="text-muted small mt-3" id="rce-config-aceptado"></div>
            </div>
            <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-danger" id="rce-btn-desactivar"><i class="bi bi-power me-1"></i>Desactivar la Red</button>
                <div class="d-flex gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-sm btn-primary" id="rce-btn-activar"><i class="bi bi-check-lg me-1"></i><span>Activar</span></button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Modal: solicitud de trabajo ═══ -->
<div class="modal fade" id="modalRedSolicitud" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <span id="rce-sol-titulo">Nueva solicitud</span><span id="rce-sol-estado"></span>
                </h6>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <?= PreferenciasHelper::renderDropdownPestanas($pestanas, $vistaConfig, $rutaModulo) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <input type="hidden" id="rce-id" value="">
                <ul class="nav nav-tabs px-3 pt-2" role="tablist">
                    <li class="nav-item" role="presentation">
                        <a class="nav-link active" data-bs-toggle="tab" href="#rce-tab-datos" role="tab"><i class="bi bi-card-text me-1"></i>Solicitud</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link" id="rce-tab-archivos-btn" data-bs-toggle="tab" href="#rce-tab-archivos" role="tab"><i class="bi bi-paperclip me-1"></i>Archivos <span class="badge bg-secondary bg-opacity-10 text-secondary" id="rce-n-adjuntos"></span></a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link" id="rce-tab-mensajes-btn" data-bs-toggle="tab" href="#rce-tab-mensajes" role="tab"><i class="bi bi-chat-dots me-1"></i>Mensajes <span class="badge bg-secondary bg-opacity-10 text-secondary" id="rce-n-mensajes"></span></a>
                    </li>
                    <li class="nav-item d-none" role="presentation" id="rce-tab-informe-li">
                        <a class="nav-link" id="rce-tab-informe-btn" data-bs-toggle="tab" href="#rce-tab-informe" role="tab"><i class="bi bi-journal-check me-1"></i>Informe</a>
                    </li>
                    <li class="nav-item d-none" role="presentation" id="rce-tab-propuestas-li">
                        <a class="nav-link" id="rce-tab-propuestas-btn" data-bs-toggle="tab" href="#rce-tab-propuestas" role="tab"><i class="bi bi-lightbulb me-1"></i>Propuestas de cuenta</a>
                    </li>
                    <?= InformacionRegistro::boton('rce') ?>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active p-3" id="rce-tab-datos" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-tipo">Trabajo <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="rce-tipo"></select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-titulo">Título <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="rce-titulo" maxlength="200" placeholder="Ej.: Cobros de noviembre">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-limite">Fecha límite</label>
                                <input type="date" class="form-control form-control-sm" id="rce-limite">
                            </div>
                            <div class="col-12 d-none" id="rce-wrap-periodo">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-periodo-desde">Periodo a trabajar <span class="text-danger">*</span></label>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <input type="date" class="form-control form-control-sm" id="rce-periodo-desde" style="width:150px" aria-label="Desde">
                                    <span class="small text-muted">al</span>
                                    <input type="date" class="form-control form-control-sm" id="rce-periodo-hasta" style="width:150px" aria-label="Hasta">
                                    <span class="small text-muted">La Red solo ve la contabilidad de estas fechas (máximo un año).</span>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-descripcion">¿Qué necesitas?</label>
                                <textarea class="form-control form-control-sm" id="rce-descripcion" rows="5" maxlength="4000"
                                          placeholder="Describe el trabajo: periodo, documentos, cuentas, cualquier indicación. No escribas aquí contraseñas ni claves."></textarea>
                            </div>
                            <div class="col-12" id="rce-wrap-archivos-nuevos">
                                <label class="form-label small fw-bold d-block mb-1" for="rce-archivos-nuevos">Archivos de respaldo</label>
                                <input type="file" class="form-control form-control-sm" id="rce-archivos-nuevos" multiple
                                       accept="<?= htmlspecialchars('.' . implode(',.', RedContadores::ADJUNTOS_EXTENSIONES)) ?>">
                                <div class="text-muted mt-1" style="font-size:.72rem;">Hasta <?= RedContadores::ADJUNTOS_MAX_ARCHIVOS ?> archivos de <?= RedContadores::ADJUNTOS_MAX_BYTES / 1048576 ?> MB: estados de cuenta, Excel, XML, PDF…</div>
                            </div>
                        </div>
                        <div class="alert alert-light border small mt-3 mb-0 d-none" id="rce-motivo"></div>
                        <div class="text-muted mt-3 d-none" style="font-size:.72rem;" id="rce-pie"></div>
                    </div>

                    <div class="tab-pane fade p-3" id="rce-tab-archivos" role="tabpanel">
                        <div id="rce-lista-adjuntos"></div>
                        <div class="d-flex gap-2 align-items-center mt-3" id="rce-wrap-agregar">
                            <input type="file" class="form-control form-control-sm" id="rce-archivos-agregar" multiple
                                   accept="<?= htmlspecialchars('.' . implode(',.', RedContadores::ADJUNTOS_EXTENSIONES)) ?>">
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="rce-btn-agregar"><i class="bi bi-upload me-1"></i>Agregar</button>
                        </div>
                    </div>

                    <div class="tab-pane fade p-3" id="rce-tab-mensajes" role="tabpanel">
                        <div class="text-muted small mb-2">Conversación con el supervisor de CMG. El contador que hace el trabajo no ve estos mensajes ni los datos de la empresa.</div>
                        <div class="rce-msgs border rounded-3 p-2 mb-2" id="rce-lista-mensajes"></div>
                        <div class="d-flex gap-2" id="rce-wrap-mensaje">
                            <textarea class="form-control form-control-sm" id="rce-mensaje" rows="2" maxlength="2000" placeholder="Escribe un mensaje…"></textarea>
                            <button type="button" class="btn btn-sm btn-primary text-nowrap align-self-end" id="rce-btn-mensaje"><i class="bi bi-send me-1"></i>Enviar</button>
                        </div>
                    </div>

                    <div class="tab-pane fade p-3" id="rce-tab-informe" role="tabpanel">
                        <div id="rce-informe"></div>
                    </div>

                    <div class="tab-pane fade p-3" id="rce-tab-propuestas" role="tabpanel">
                        <div id="rce-propuestas"></div>
                    </div>

                    <?= InformacionRegistro::panel('rce', $rutaModulo, 'rce-id') ?>
                </div>
            </div>
            <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-danger" id="rce-btn-cancelar-sol"><i class="bi bi-x-circle me-1"></i>Cancelar solicitud</button>
                <div class="d-flex gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-sm btn-primary" id="rce-btn-guardar"><i class="bi bi-send me-1"></i><span>Enviar solicitud</span></button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    window.RCE_CFG = {
        url: <?= json_encode($urlBase) ?>,
        perm: {
            crear: <?= !empty($perm['crear']) ? 'true' : 'false' ?>,
            actualizar: <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>
        },
        esAdmin: <?= $esAdmin ? 'true' : 'false' ?>,
        red: <?= json_encode(RCE::redJs($red), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        trabajos: <?= json_encode(RedContadores::TRABAJOS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        ofrecidos: <?= json_encode(RedContadores::TRABAJOS_OFRECIDOS) ?>,
        conPeriodo: <?= json_encode(RedContadores::TRABAJOS_CON_PERIODO) ?>,
        terminosVersion: <?= json_encode(RedContadores::TERMINOS_VERSION) ?>,
        sorts: <?= $ordenJson ?>,
        page: <?= (int) $page ?>
    };
</script>
<script src="<?= $base ?>/js/modulos/red_propuestas_decidir.js?v=<?= asset_ver('/js/modulos/red_propuestas_decidir.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/red_contadores_empresa.js?v=<?= asset_ver('/js/modulos/red_contadores_empresa.js') ?>"></script>
