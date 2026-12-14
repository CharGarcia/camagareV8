<?php
/**
 * Red Contable — supervisión de CMG: postulaciones y miembros.
 *
 * @var string $titulo
 * @var array  $perm
 * @var string $rutaModulo
 * @var string $vista       postulaciones | miembros | rechazados | todos
 * @var array  $conteos     vista => cantidad
 * @var array  $rows
 * @var int    $total
 * @var int    $page
 * @var int    $perPage
 * @var int    $totalPages
 * @var string $buscar
 * @var string $ordenJson
 * @var string $ordenCadena
 * @var array  $vistaConfig
 */

use App\controllers\modulos\RedContadoresSupervisionController as RCS;
use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;

$base    = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . $rutaModulo;
$from    = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$to      = $total > 0 ? min($page * $perPage, $total) : 0;
$ordenArr = json_decode($ordenJson, true) ?: [];

$columnasTabla = [
    'fecha'          => 'Fecha',
    'cedula'         => 'Cédula',
    'nombres'        => 'Nombres',
    'correo'         => 'Correo',
    'telefono'       => 'Teléfono',
    'ciudad'         => 'Ciudad',
    'anios'          => 'Años exp.',
    'especialidades' => 'Especialidades',
    'origen'         => 'Origen',
    'estado'         => 'Estado',
    'solicitado'     => 'Aspira a',
    'nivel'          => 'Nivel',
    'aprobadas'      => 'Aprobadas',
];
$th = static function (string $col, string $txt, string $clase = '', bool $orden = true): string {
    $sort = $orden ? ' sortable-header" role="button" data-sort="' . $col : '';
    return '<th class="' . trim($clase . ' ') . $sort . '" data-col="' . $col . '">' . $txt
        . ($orden ? ' <i class="bi bi-arrow-down-up small text-muted ms-1"></i>' : '') . '</th>';
};
?>
<style>
    .rcs-header { flex-shrink: 0; }
    .red-supervision-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .red-sup-row { cursor: pointer; }
    #rcs-vistas .nav-link { padding: .2rem .7rem; font-size: .8rem; }
    .rcs-ficha dt { font-size: .72rem; color: #6c757d; font-weight: 500; margin-bottom: 0; }
    .rcs-ficha dd { font-size: .85rem; margin-bottom: .6rem; }
    .rcs-experiencia { white-space: pre-line; max-height: 200px; overflow-y: auto; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="rcs-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-person-badge"></i> <?= htmlspecialchars($titulo) ?></h5>
    <ul class="nav nav-pills" id="rcs-vistas">
        <?php foreach (RCS::VISTAS as $clave => [$etq]): ?>
            <li class="nav-item">
                <a class="nav-link <?= $clave === $vista ? 'active' : '' ?>" href="#" data-vista="<?= $clave ?>">
                    <?= htmlspecialchars($etq) ?>
                    <span class="badge rounded-pill <?= $clave === $vista ? 'bg-white text-primary' : 'bg-secondary bg-opacity-10 text-secondary' ?> ms-1" data-conteo="<?= $clave ?>"><?= (int) ($conteos[$clave] ?? 0) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3" id="modulo-red-contadores-supervision">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar (FiltrosModal). Las claves deben existir en los mapas de
            // RedContadorRepository::getListado().
            $tC = 'Contador';
            $opc = static fn (array $cat): array => array_map(static fn ($k, $v) => ['v' => (string) $k, 'l' => is_array($v) ? $v[0] : $v], array_keys($cat), $cat);
            $filtrosRcs = [
                ['tab' => $tC, 'key' => 'nombres',     'label' => 'Nombres',          'icon' => 'bi-person',        'type' => 'text', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'cedula',      'label' => 'Cédula',           'icon' => 'bi-card-text',     'type' => 'text', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'correo',      'label' => 'Correo',           'icon' => 'bi-envelope',      'type' => 'text', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'ciudad',      'label' => 'Ciudad',           'icon' => 'bi-geo-alt',       'type' => 'text', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'titulo',      'label' => 'Título profesional', 'icon' => 'bi-mortarboard', 'type' => 'text', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'anios',       'label' => 'Años de experiencia', 'icon' => 'bi-hourglass-split', 'type' => 'number_range', 'grupo' => 'Datos', 'col' => 4],
                ['tab' => $tC, 'key' => 'experiencia', 'label' => 'Experiencia (texto)', 'icon' => 'bi-chat-left-text', 'type' => 'text', 'grupo' => 'Perfil', 'col' => 12],
                ['tab' => $tC, 'key' => 'estado',      'label' => 'Estado',           'icon' => 'bi-flag',          'type' => 'select', 'grupo' => 'En la Red', 'col' => 4, 'options' => $opc(RedContadores::ESTADOS_MIEMBRO)],
                ['tab' => $tC, 'key' => 'nivel',       'label' => 'Nivel',            'icon' => 'bi-diagram-3',     'type' => 'select', 'grupo' => 'En la Red', 'col' => 4, 'options' => $opc(RedContadores::NIVELES)],
                ['tab' => $tC, 'key' => 'solicitado',  'label' => 'Aspira a',         'icon' => 'bi-bullseye',      'type' => 'select', 'grupo' => 'En la Red', 'col' => 4, 'options' => $opc(RedContadores::NIVELES)],
                ['tab' => $tC, 'key' => 'origen',      'label' => 'Origen',           'icon' => 'bi-box-arrow-in-right', 'type' => 'select', 'grupo' => 'En la Red', 'col' => 4, 'options' => $opc(RedContadores::ORIGENES)],
                ['tab' => $tC, 'key' => 'fecha',       'label' => 'Fecha de postulación', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
                ['tab' => $tC, 'key' => 'resuelto',    'label' => 'Fecha de decisión', 'icon' => 'bi-calendar-check', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorRCS"></div>
            <input type="hidden" id="rcs-buscar" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: 'catalogo',   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/red_contadores_supervision') ?>,
                        containerId: 'fmBuscadorRCS',
                        hiddenInputId: 'rcs-buscar',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de contadores',
                        inputWidth: 420,
                        extraId: 'fmExtraRCS',
                        fields: <?= json_encode($filtrosRcs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyRcs',
                        onApply: () => window.RCS_buscar && window.RCS_buscar(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraRCS" class="btn-group btn-group-sm">
                <?= PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig, $rutaModulo) ?>
                <a id="btnExportPdf" href="<?= htmlspecialchars(RCS::urlExport('export-pdf', $vista, $buscar, $ordenArr)) ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= htmlspecialchars(RCS::urlExport('export-excel', $vista, $buscar, $ordenArr)) ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                <a href="<?= htmlspecialchars($urlBase) ?>/tareas" class="btn btn-outline-secondary" title="Solicitudes de trabajo de las empresas">
                    <i class="bi bi-briefcase"></i><span class="d-none d-md-inline"> Solicitudes</span>
                </a>
                <a href="<?= htmlspecialchars($urlBase) ?>/pagos" class="btn btn-outline-secondary" title="Lo aprobado de cada miembro en un periodo (base del pago)">
                    <i class="bi bi-cash-coin"></i><span class="d-none d-md-inline"> Conteo para pago</span>
                </a>
                <a href="<?= rtrim($base, '/') ?>/red-contadores/registro" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="Abrir el formulario público de postulación (para compartir el enlace)">
                    <i class="bi bi-box-arrow-up-right"></i><span class="d-none d-md-inline"> Formulario público</span>
                </a>
            </div>
        </div>

        <!-- Paginación -->
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm"><?= RCS::paginacionHtml($page, $totalPages) ?></div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="red-supervision-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <?= $th('fecha', 'Fecha', 'ps-3') ?>
                        <?= $th('cedula', 'Cédula') ?>
                        <?= $th('nombres', 'Nombres') ?>
                        <?= $th('correo', 'Correo') ?>
                        <?= $th('telefono', 'Teléfono', '', false) ?>
                        <?= $th('ciudad', 'Ciudad') ?>
                        <?= $th('anios', 'Años exp.', 'text-center') ?>
                        <?= $th('especialidades', 'Especialidades', '', false) ?>
                        <?= $th('origen', 'Origen') ?>
                        <?= $th('estado', 'Estado') ?>
                        <?= $th('solicitado', 'Aspira a') ?>
                        <?= $th('nivel', 'Nivel') ?>
                        <?= $th('aprobadas', 'Aprobadas', 'pe-3 text-center') ?>
                    </tr>
                </thead>
                <tbody id="tbodyRcs">
                    <?php if ($rows === []): ?>
                        <?= RCS::filaVacia($vista, $buscar !== '') ?>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?= RCS::filaHtml($r) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ═══ Modal: ficha del postulante / miembro ═══ -->
<div class="modal fade" id="modalRedMiembro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-person-badge text-primary"></i><span id="rcs-nombre">Contador</span><span id="rcs-estado"></span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rcs-id" value="">
                <dl class="row rcs-ficha mb-0">
                    <div class="col-md-4"><dt>Cédula</dt><dd id="rcs-cedula"></dd></div>
                    <div class="col-md-4"><dt>RUC</dt><dd id="rcs-ruc"></dd></div>
                    <div class="col-md-4"><dt>Obligado a llevar contabilidad</dt><dd id="rcs-obligado"></dd></div>
                    <div class="col-md-8"><dt>Dirección (SRI)</dt><dd id="rcs-direccion"></dd></div>
                    <div class="col-md-4"><dt>Correo</dt><dd id="rcs-correo" class="text-break"></dd></div>
                    <div class="col-md-4"><dt>Teléfono</dt><dd id="rcs-telefono"></dd></div>
                    <div class="col-md-4"><dt>Ciudad</dt><dd id="rcs-ciudad"></dd></div>
                    <div class="col-md-4"><dt>Título profesional</dt><dd id="rcs-titulo"></dd></div>
                    <div class="col-md-4"><dt>Registro profesional</dt><dd id="rcs-registro"></dd></div>
                    <div class="col-md-4"><dt>Años de experiencia</dt><dd id="rcs-anios"></dd></div>
                    <div class="col-md-4"><dt>¿Conoce CaMaGaRe?</dt><dd id="rcs-conoce"></dd></div>
                    <div class="col-md-4"><dt>Origen</dt><dd id="rcs-origen"></dd></div>
                    <div class="col-md-4"><dt>Nivel al que aspira</dt><dd id="rcs-solicitado"></dd></div>
                    <div class="col-md-8 d-none" id="rcs-wrap-nivel-desc"><dt>Qué hace ese nivel</dt><dd id="rcs-nivel-desc" class="small text-muted"></dd></div>
                    <div class="col-12"><dt>Especialidades</dt><dd id="rcs-especialidades"></dd></div>
                    <div class="col-12"><dt>Experiencia</dt><dd class="rcs-experiencia border rounded-3 p-2 bg-light" id="rcs-experiencia"></dd></div>
                    <div class="col-md-4"><dt>Postuló</dt><dd id="rcs-fecha"></dd></div>
                    <div class="col-md-4"><dt>Correo verificado</dt><dd id="rcs-verificado"></dd></div>
                    <div class="col-md-4"><dt>Acuerdo de confidencialidad</dt><dd id="rcs-acuerdo" class="small"></dd></div>
                    <div class="col-md-4"><dt>Cuenta para entrar</dt><dd id="rcs-cuenta"></dd></div>
                    <div class="col-md-4"><dt>Transacciones aprobadas</dt><dd id="rcs-aprobadas" class="fw-semibold"></dd></div>
                    <div class="col-md-8 d-none" id="rcs-wrap-resuelto"><dt>Última decisión</dt><dd id="rcs-resuelto"></dd></div>
                </dl>
                <div class="alert alert-light border small mb-0 d-none" id="rcs-motivo"></div>
            </div>
            <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-danger d-none" id="rcs-btn-rechazar"><i class="bi bi-x-circle me-1"></i>Rechazar</button>
                    <button type="button" class="btn btn-sm btn-outline-danger d-none" id="rcs-btn-suspender"><i class="bi bi-slash-circle me-1"></i>Suspender</button>
                </div>
                <div class="d-flex gap-2 ms-auto align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <div class="input-group input-group-sm d-none" id="rcs-wrap-nivel" style="width:auto;">
                        <span class="input-group-text">Nivel</span>
                        <select class="form-select form-select-sm" id="rcs-nivel" style="width:150px;">
                            <?php foreach (RedContadores::NIVELES as $k => $v): ?>
                                <option value="<?= $k ?>"><?= htmlspecialchars($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="rcs-btn-nivel"><i class="bi bi-check-lg me-1"></i>Guardar nivel</button>
                    <button type="button" class="btn btn-sm btn-success d-none" id="rcs-btn-reactivar"><i class="bi bi-arrow-counterclockwise me-1"></i>Reactivar</button>
                    <button type="button" class="btn btn-sm btn-primary d-none" id="rcs-btn-aprobar"><i class="bi bi-check2-circle me-1"></i>Aprobar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    window.RCS_CFG = {
        url: <?= json_encode($urlBase) ?>,
        puedeDecidir: <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>,
        vista: <?= json_encode($vista) ?>,
        sorts: <?= $ordenJson ?: '[]' ?>,
        page: <?= (int) $page ?>,
        nivelesDesc: <?= json_encode(RedContadores::NIVELES_DESCRIPCION, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>
    };
</script>
<script src="<?= $base ?>/js/modulos/red_contadores_supervision.js?v=<?= asset_ver('/js/modulos/red_contadores_supervision.js') ?>"></script>
