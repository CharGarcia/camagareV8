<?php

/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var int $perPage */
/** @var string $buscar */
/** @var string $ordenCol */
/** @var string $ordenDir */

$base = BASE_URL;
$urlBaseCat = $base . '/modulos/categorias';

$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>

<style>
    .categorias-scroll {
        max-height: calc(100dvh - 250px);
        overflow-y: auto;
    }

    .categorias-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #f8f9fa;
    }

    .categoria-row {
        cursor: pointer;
    }

    .categoria-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-tag-fill me-2 text-primary"></i>Categorías</h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="abrirModalCategoriaCrear()">
            <i class="bi bi-plus-lg me-1"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <?php
            // Buscador estándar (FiltrosModal): texto libre + embudo + filtros fijados por el usuario.
            // Las claves deben existir en el getListado() del repositorio del módulo.
            $filtrosCAT = [
                ['tab' => 'Categoría', 'key' => 'nombre',    'label' => 'Nombre',               'icon' => 'bi-tag',     'type' => 'text',         'grupo' => 'Categoría'],
                ['tab' => 'Categoría', 'key' => 'status',    'label' => 'Estado',               'icon' => 'bi-flag',      'type' => 'select',       'grupo' => 'Categoría', 'options' => [
                    ['v' => '1', 'l' => 'Activo'],
                    ['v' => '0', 'l' => 'Inactivo'],
                ]],
                ['tab' => 'Categoría', 'key' => 'productos', 'label' => 'N.º de productos activos', 'icon' => 'bi-box-seam', 'type' => 'number_range', 'grupo' => 'Categoría'],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorCAT"></div>
            <?php // fetchSearch() de esta vista lee el filtro serializado de este input oculto. ?>
            <input type="hidden" id="buscarCategoria" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados (filtros_modal.js).
                        estable: true,
                        secciones: 'catalogo',   // solo bloques, anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/categorias') ?>,
                        containerId: 'fmBuscadorCAT',
                        hiddenInputId: 'buscarCategoria',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de categorías',
                        inputWidth: 320,
                        extraId: 'fmExtraCAT',   // columnas + PDF + Excel, pegados al final del grupo
                        fields: <?= json_encode($filtrosCAT, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyCategorias',
                        onApply: () => window.fetchSearchCat && window.fetchSearchCat(1),
                    }).init();
                });
            </script>
            <div id="fmExtraCAT" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'nombre'           => 'Nombre',
                    'status'           => 'Estado',
                    'productos_count'  => 'Productos',
                ];
                echo \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo);
                ?>
                <a id="btnExportPdf" href="<?= $urlBaseCat ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>" class="btn btn-outline-danger" title="PDF"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                <a id="btnExportExcel" href="<?= $urlBaseCat ?>/export-excel?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>" class="btn btn-outline-success" title="Excel"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?> / <?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page + 1 ?>)" <?= $page >= $totalPages ? 'disabled' : '' ?>><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="categorias-scroll">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light shadow-sm">
                    <tr>
                        <th class="ps-3 sortable-header" data-sort="nombre" data-col="nombre" role="button">Nombre de la Categoría <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center sortable-header" data-sort="status" data-col="status" role="button">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-end pe-3" data-col="productos_count">Productos</th>
                    </tr>
                </thead>
                <tbody id="tbodyCategorias">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="3" class="text-center py-5 text-muted">No se encontraron categorías.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr class="categoria-row" onclick="abrirModalCategoriaEditar(this)" data-row='<?= htmlspecialchars(json_encode($row), ENT_QUOTES) ?>'>
                                <td class="ps-3 fw-bold"><?= htmlspecialchars((string)($row['nombre'] ?? '')) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= ($row['status'] ?? 1) == 1 ? 'success' : 'danger' ?> bg-opacity-10 text-<?= ($row['status'] ?? 1) == 1 ? 'success' : 'danger' ?> border border-<?= ($row['status'] ?? 1) == 1 ? 'success' : 'danger' ?> border-opacity-10">
                                        <?= ($row['status'] ?? 1) == 1 ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <td class="text-end pe-3 small text-muted"><?= $row['productos_count'] ?? 0 ?> art.</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    window.BASE_URL = '<?= $base ?>';
</script>
<?php include 'modal_categoria.php'; ?>

<script>
    (function() {
        'use strict';
        const urlBase = '<?= $urlBaseCat ?>';
        const inputB = document.getElementById('buscarCategoria');
        let currentSort = '<?= $ordenCol ?>';
        let currentDir = '<?= $ordenDir ?>';

        window.cambiarPaginaAjax = (p) => fetchSearch(p);

        async function fetchSearch(page = 1) {
            const b = inputB ? inputB.value.trim() : '';
            const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(b)}&page=${page}&sort=${currentSort}&dir=${currentDir}`;
            try {
                const resp = await fetch(uri);
                const data = await resp.json();
                if (data.ok) {
                    document.getElementById('tbodyCategorias').innerHTML = data.rows;
                    document.getElementById('paginationContainer').innerHTML = data.pagination;
                    document.getElementById('paginationInfo').textContent = data.info;
                    document.getElementById('btnExportPdf').href = data.pdf_url;
                    document.getElementById('btnExportExcel').href = data.excel_url;

                    document.querySelectorAll('.sortable-header').forEach(th => {
                        const icon = th.querySelector('i');
                        if (!icon) return;
                        if (th.dataset.sort === currentSort) {
                            icon.className = (currentDir.toLowerCase() === 'asc') ? 'bi bi-sort-alpha-down text-primary ms-1' : 'bi bi-sort-alpha-up text-primary ms-1';
                        } else icon.className = 'bi bi-arrow-down-up small text-muted ms-1';
                    });
                }
            } catch (e) {}
        }
        window.fetchSearchCat = fetchSearch;

        window.CMG_initSort('categorias', (col, dir) => {
            currentSort = col;
            currentDir = dir;
            fetchSearch(1);
        }, { col: currentSort, dir: currentDir });

        // El buscador (FiltrosModal) escribe el filtro en el input oculto y llama a window.fetchSearchCat(1).
    })();
</script>