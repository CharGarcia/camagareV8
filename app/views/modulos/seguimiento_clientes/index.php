<?php
/**
 * Seguimiento a clientes: llamadas, pendientes y referidos (una sola pantalla con tres listados).
 *
 * @var string $titulo
 * @var array  $perm
 * @var bool   $esAdmin
 * @var bool   $puedeAsignar
 * @var string $rutaModulo
 * @var string $seccion     llamadas | pendientes | referidos
 * @var array  $def         SeguimientoClientesController::SECCIONES[$seccion]
 * @var array  $asesores
 * @var array  $vistaConfig
 * @var string $vista
 * @var string $buscar
 * @var int    $page
 * @var int    $totalPages
 * @var array  $orden
 * @var array  $rows
 * @var array  $conteos
 */

use App\controllers\modulos\SeguimientoClientesController as SEG;
use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\Helpers\Seguimiento;

$base    = rtrim(BASE_URL, '/');
$urlBase = $base . '/' . $rutaModulo;
$pref    = SEG::clavePref($seccion);
$h       = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$l       = ['vista' => $vista, 'buscar' => $buscar, 'orden' => $orden, 'page' => $page, 'perPage' => $perPage, 'total' => $total];
$marca   = $seccion === 'llamadas' && $puedeAsignar;
$sinOrden = SEG::SIN_ORDEN[$seccion] ?? [];

// Buscador estándar (FiltrosModal): las claves existen en los mapas del repositorio.
$opc = static fn (array $cat): array => array_map(static fn ($k, $v) => ['v' => (string) $k, 'l' => is_array($v) ? $v[0] : $v], array_keys($cat), $cat);
$f = static fn (string $key, string $label, string $icon, string $type, array $mas = []): array =>
    ['tab' => 'Filtros', 'key' => $key, 'label' => $label, 'icon' => $icon, 'type' => $type, 'grupo' => $type === 'date_range' ? 'Fechas' : 'Datos', 'col' => $type === 'date_range' ? 6 : 4]
    + ($type === 'date_range' ? ['atajos' => true] : []) + $mas;
$filtros = match ($seccion) {
    'pendientes' => [
        $f('empresa', 'Cliente', 'bi-building', 'text'), $f('modulo', 'Módulo', 'bi-grid', 'text'), $f('responsable', 'Responsable', 'bi-person', 'text'),
        $f('tipo', 'Tipo', 'bi-tag', 'select', ['options' => $opc(Seguimiento::TIPOS_PENDIENTE)]),
        $f('motivo', 'Motivo', 'bi-question-circle', 'select', ['options' => $opc(Seguimiento::MOTIVOS)]),
        $f('estado', 'Estado', 'bi-flag', 'select', ['options' => $opc(Seguimiento::ESTADOS_PENDIENTE)]),
        $f('grave', 'Grave', 'bi-exclamation-triangle', 'select', ['options' => $opc(['si' => 'Sí', 'no' => 'No'])]),
        $f('fecha', 'Fecha', 'bi-calendar-event', 'date_range'), $f('limite', 'Fecha límite', 'bi-calendar-x', 'date_range'),
    ],
    'referidos' => [
        $f('refiere', 'Recomienda', 'bi-person', 'text'), $f('nombre', 'Referido', 'bi-person-plus', 'text'), $f('ruc', 'RUC', 'bi-card-text', 'text'),
        $f('estado', 'Estado', 'bi-flag', 'select', ['options' => $opc(Seguimiento::ESTADOS_REFERIDO)]),
        $f('fecha', 'Fecha', 'bi-calendar-event', 'date_range'), $f('pagada', 'Fecha de pago', 'bi-cash-coin', 'date_range'),
    ],
    default => [
        $f('empresa', 'Cliente', 'bi-building', 'text'), $f('contacto', 'Contacto', 'bi-person', 'text'), $f('asesor', 'Asesor', 'bi-headset', 'text'),
        $f('etapa', 'Motivo', 'bi-tag', 'select', ['options' => $opc(Seguimiento::ETAPAS)]),
        $f('estado', 'Estado', 'bi-flag', 'select', ['options' => $opc(Seguimiento::ESTADOS)]),
        $f('calificacion', 'Calificación (%)', 'bi-star', 'number_range'),
        $f('fecha', 'Fecha', 'bi-calendar-event', 'date_range'), $f('completado', 'Completado', 'bi-calendar-check', 'date_range'),
    ],
};
?>
<link rel="stylesheet" href="<?= $base ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
<link rel="stylesheet" href="<?= $base ?>/css/components/seguimiento_formulario.css?v=<?= asset_ver('/css/components/seguimiento_formulario.css') ?>">
<style>
    .seg-header { flex-shrink: 0; }
    .seguimiento-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .seg-row { cursor: pointer; }
    .seg-marca { width: 34px; }
    #seg-vistas .nav-link { padding: .2rem .7rem; font-size: .8rem; }
    #modalSeguimiento .seg-caja { border: 1px solid #dee2e6; border-radius: .5rem; padding: .7rem .8rem; margin-bottom: .75rem; background: #fff; }
    #modalSeguimiento .seg-caja h6 { font-size: .8rem; font-weight: 600; margin-bottom: .5rem; }
    #modalSeguimiento .seg-guion { background: #f1f6ff; border-left: 3px solid #0d6efd; border-radius: .35rem; padding: .5rem .7rem; font-size: .84rem; white-space: pre-line; margin-bottom: .6rem; }
    .seg-lista { list-style: none; margin: 0; padding: 0; font-size: .8rem; }
    .seg-lista li { border-top: 1px solid #eef0f2; padding: .35rem 0; }
    .seg-lista li:first-child { border-top: 0; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="seg-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi <?= $def['icono'] ?>"></i> <?= $h($titulo . ': ' . $def['titulo']) ?>
        <small class="d-block fw-normal text-muted mt-1" style="font-size:.8rem"><?= $h($def['ayuda']) ?></small>
    </h5>
    <div class="btn-group btn-group-sm">
        <?php foreach (SEG::SECCIONES as $k => $s): ?>
            <a class="btn <?= $k === $seccion ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $h($urlBase . ($s['accion'] !== '' ? '/' . $s['accion'] : '')) ?>"><i class="bi <?= $s['icono'] ?> me-1"></i><?= $h($s['titulo']) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<ul class="nav nav-pills seg-header mb-2" id="seg-vistas">
    <?php foreach ($def['vistas'] as $clave => $etq): ?>
        <li class="nav-item">
            <a class="nav-link <?= $clave === $vista ? 'active' : '' ?>" href="#" data-vista="<?= $clave ?>"><?= $h($etq) ?>
                <span class="badge rounded-pill <?= $clave === $vista ? 'bg-white text-primary' : 'bg-secondary bg-opacity-10 text-secondary' ?> ms-1" data-conteo="<?= $clave ?>"><?= (int) ($conteos[$clave] ?? 0) ?></span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3" id="modulo-seguimiento-clientes">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($seccion === 'llamadas' && !empty($perm['crear'])): ?>
                <button type="button" class="btn btn-sm btn-primary" id="seg-btn-nuevo"><i class="bi bi-plus-lg me-1"></i>Nuevo</button>
            <?php endif; ?>
            <script src="<?= $base ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorSEG"></div>
            <input type="hidden" id="seg-buscar" value="<?= $h($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        estable: true, secciones: 'catalogo',
                        fijables: <?= PreferenciasHelper::fijablesFiltros($pref) ?>,
                        containerId: 'fmBuscadorSEG', hiddenInputId: 'seg-buscar', extraId: 'fmExtraSEG',
                        placeholder: 'Buscar...', titulo: 'Filtros', inputWidth: 380,
                        fields: <?= json_encode($filtros, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodySeg',
                        onApply: () => window.SEG_pagina && window.SEG_pagina(1),
                    }).init();
                });
            </script>
            <div id="fmExtraSEG" class="btn-group btn-group-sm">
                <?= PreferenciasHelper::renderDropdownColumnas($def['columnas'], $vistaConfig, $pref) ?>
                <a id="btnExportPdf" href="<?= $h(SEG::urlExport('export-pdf', $seccion, $l)) ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= $h(SEG::urlExport('export-excel', $seccion, $l)) ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                <?php if ($esAdmin): ?>
                    <a href="<?= $h($urlBase) ?>/configuracion" class="btn btn-outline-secondary" title="Configuración del seguimiento"><i class="bi bi-gear"></i><span class="d-none d-md-inline"> Configuración</span></a>
                <?php endif; ?>
                <?php if ($seccion === 'llamadas' && !empty($perm['actualizar'])): ?>
                    <button type="button" class="btn btn-outline-secondary" id="seg-btn-generar" title="Buscar clientes a los que ya les toca una llamada"><i class="bi bi-arrow-repeat"></i><span class="d-none d-md-inline"> Actualizar lista</span></button>
                <?php endif; ?>
                <?php if ($seccion === 'pendientes'): ?>
                    <button type="button" class="btn btn-outline-secondary" id="seg-btn-sinvideo" title="Módulos con problemas que todavía no tienen video de ayuda"><i class="bi bi-camera-video-off"></i><span class="d-none d-md-inline"> Módulos sin video</span></button>
                <?php endif; ?>
            </div>
            <?php if ($marca): ?>
                <div class="input-group input-group-sm d-none" id="seg-asignar" style="width:auto">
                    <select class="form-select form-select-sm" id="seg-asesor" style="width:190px" aria-label="Asesor">
                        <option value="">Asignar a…</option>
                        <?php foreach ($asesores as $a): ?><option value="<?= (int) $a['id'] ?>"><?= $h($a['nombre']) ?></option><?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-primary" id="seg-btn-asignar">Asignar <span id="seg-n"></span></button>
                </div>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= SEG::info($l) ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm"><?= SEG::paginacionHtml($page, $totalPages) ?></div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="seguimiento-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle text-nowrap">
                <thead class="table-light"><tr>
                    <?php if ($marca): ?><th class="ps-3 seg-marca"><input type="checkbox" class="form-check-input" id="seg-todos" aria-label="Marcar todos"></th><?php endif; ?>
                    <?php foreach ($def['columnas'] as $c => $t): $o = !in_array($c, $sinOrden, true); ?>
                        <th data-col="<?= $c ?>"<?= $o ? ' class="sortable-header" role="button" data-sort="' . $c . '"' : '' ?>><?= $h($t) ?><?= $o ? ' <i class="bi bi-arrow-down-up small text-muted ms-1"></i>' : '' ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody id="tbodySeg"><?= SEG::filasHtml($seccion, $rows, $puedeAsignar) ?></tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/modales.php'; ?>

<script>
    window.SEG_CFG = <?= json_encode([
        'url' => $urlBase, 'seccion' => $seccion, 'vista' => $vista, 'page' => $page, 'pref' => $pref, 'admin' => $esAdmin,
        'editar' => !empty($perm['actualizar']), 'eliminar' => !empty($perm['eliminar']),
    ], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.currentSorts = <?= OrdenListado::aJson($orden) ?>;
</script>
<script src="<?= $base ?>/js/components/seguimiento_formulario.js?v=<?= asset_ver('/js/components/seguimiento_formulario.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/seguimiento_clientes.js?v=<?= asset_ver('/js/modulos/seguimiento_clientes.js') ?>"></script>
