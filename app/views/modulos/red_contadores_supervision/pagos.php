<?php
/**
 * Red Contable — supervisión de CMG: conteo para pago (fase 2, paso 7). Solo cuenta lo aprobado
 * de cada miembro en un periodo; la liquidación se hace por fuera.
 *
 * @var string $titulo
 * @var array  $perm
 * @var string $rutaModulo
 * @var string $desde
 * @var string $hasta
 * @var string $error
 * @var array  $rows
 * @var array  $totales
 * @var int    $total
 * @var int    $page
 * @var int    $perPage
 * @var int    $totalPages
 * @var string $buscar
 * @var array  $orden
 * @var string $ordenJson
 * @var array  $vistaConfig
 */

use App\controllers\modulos\RedContadoresSupervisionController as RCS;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;

$base    = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . $rutaModulo;
$e       = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$from    = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$to      = $total > 0 ? min($page * $perPage, $total) : 0;
$numericas = ['terminados', 'valor', 'propuestas', 'observaciones', 'revisados', 'transacciones'];
?>
<style>
    .rcp-header { flex-shrink: 0; }
    .red-pagos-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .red-pagos-scroll tfoot td { position: sticky; bottom: 0; background: #f8f9fa; box-shadow: 0 -1px 0 #dee2e6; }
    .red-sup-row { cursor: pointer; }
    #form-pagos-rcp .form-control, #form-pagos-rcp .btn { height: 28px; font-size: .75rem; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="rcp-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin"></i> <?= $e($titulo) ?></h5>
    <div class="btn-group btn-group-sm">
        <a href="<?= $e($urlBase) ?>" class="btn btn-outline-secondary"><i class="bi bi-person-badge me-1"></i>Contadores</a>
        <a href="<?= $e($urlBase . '/tareas') ?>" class="btn btn-outline-secondary"><i class="bi bi-briefcase me-1"></i>Solicitudes</a>
    </div>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3" id="modulo-red-contadores-pagos">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <form id="form-pagos-rcp" method="get" action="<?= $e($urlBase . '/pagos') ?>" class="d-flex align-items-center gap-2 flex-wrap mb-0">
            <label class="small text-muted mb-0" for="rcp-desde">Aprobado del</label>
            <input type="date" class="form-control form-control-sm" style="width:130px" id="rcp-desde" name="desde" value="<?= $e($desde) ?>">
            <label class="small text-muted mb-0" for="rcp-hasta">al</label>
            <input type="date" class="form-control form-control-sm" style="width:130px" id="rcp-hasta" name="hasta" value="<?= $e($hasta) ?>">
            <input type="search" class="form-control form-control-sm" style="width:240px" name="b" value="<?= $e($buscar) ?>" placeholder="Buscar miembro, cédula o correo…">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Mostrar</button>
            <div class="btn-group btn-group-sm">
                <?= PreferenciasHelper::renderDropdownColumnas(RCS::COLUMNAS_PAGOS, $vistaConfig, RCS::PREF_PAGOS) ?>
                <a href="<?= $e(RCS::urlExportPagos('export-pagos-pdf', $desde, $hasta, $buscar, $orden)) ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a href="<?= $e(RCS::urlExportPagos('export-pagos-excel', $desde, $hasta, $buscar, $orden)) ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
            </div>
        </form>
        <div class="d-flex align-items-center gap-3">
            <span class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div class="btn-group btn-group-sm"><?= RCS::paginacionHtml($page, $totalPages, 'RCP_pagina') ?></div>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if ($error !== ''): ?>
            <div class="alert alert-warning small m-2 py-2"><?= $e($error) ?> Se muestra el mes actual.</div>
        <?php endif; ?>
        <div class="red-pagos-scroll">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <?php foreach (RCS::COLUMNAS_PAGOS as $col => $txt): ?>
                            <th class="sortable-header text-nowrap <?= in_array($col, $numericas, true) ? 'text-end' : '' ?> <?= $col === 'nombres' ? 'ps-3' : '' ?>"
                                role="button" data-sort="<?= $col ?>" data-col="<?= $col ?>"><?= $e($txt) ?> <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows === []): ?>
                        <tr><td colspan="<?= count(RCS::COLUMNAS_PAGOS) ?>" class="text-center py-5 text-muted">
                            <i class="bi bi-cash-coin fs-3 d-block mb-2"></i>Nadie tiene trabajo aprobado en este periodo.
                        </td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="red-sup-row" role="button" tabindex="0" data-id="<?= (int) $r['id'] ?>" data-nombre="<?= $e($r['nombres']) ?>">
                            <?php foreach (RCS::filaPagoExport($r) as $col => $v): ?>
                                <td class="text-nowrap <?= in_array($col, $numericas, true) ? 'text-end' : '' ?> <?= $col === 'nombres' ? 'ps-3' : '' ?>" data-col="<?= $col ?>">
                                    <?= in_array($col, $numericas, true) && (float) $v === 0.0 ? '<span class="text-muted">—</span>' : $e($v) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if ($rows !== []): ?>
                    <tfoot>
                        <tr class="fw-bold">
                            <?php foreach (RCS::filaPagoExport(['nombres' => 'TOTAL'] + $totales) as $col => $v): ?>
                                <td class="text-nowrap <?= in_array($col, $numericas, true) ? 'text-end' : '' ?> <?= $col === 'nombres' ? 'ps-3' : '' ?>" data-col="<?= $col ?>"><?= $e($v) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- Detalle de un miembro -->
<div class="modal fade" id="modalRedPago" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="rcp-titulo">Detalle</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="rcp-detalle"></div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.RCP_CFG = {
        url: <?= json_encode($urlBase) ?>,
        desde: <?= json_encode($desde) ?>,
        hasta: <?= json_encode($hasta) ?>,
        buscar: <?= json_encode($buscar) ?>,
        sorts: <?= $ordenJson ?: '[]' ?>,
        modulo: <?= json_encode(RCS::PREF_PAGOS) ?>
    };
</script>
<script src="<?= $base ?>/js/modulos/red_contadores_pagos.js?v=<?= asset_ver('/js/modulos/red_contadores_pagos.js') ?>"></script>
