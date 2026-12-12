<?php

/** @var string $titulo */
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

use App\controllers\modulos\DecimoTerceroController;

$base = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');

$rows       = $rows ?? [];
$total      = $total ?? 0;
$page       = $page ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage ?? 25;
$ordenCol   = $ordenCol ?? 'anio';
$ordenDir   = $ordenDir ?? 'DESC';
$buscar     = $buscar ?? '';
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
$anioActual = (int) date('Y');
?>
<style>
    .dt-header {
        flex-shrink: 0;
    }

    .dt-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .dt-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .dt-row {
        cursor: pointer;
    }

    .dt-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<div class="dt-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirModalCalcular()"><i class="bi bi-calculator"></i> Calcular</button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y Exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar (FiltrosModal): texto libre sobre las columnas del listado +
            // botón embudo con todos los filtros + chips de los activos. Las claves (key)
            // deben existir en los mapas de DecimoTerceroRepository::getListado().
            $tD = 'Declaración';
            $opcionesAnio = array_map(fn($a) => ['v' => (string) $a, 'l' => (string) $a], $aniosFiltro ?? []);
            $filtrosDt = [
                // ── Declaración ──
                ['tab' => $tD, 'key' => 'anio',   'label' => 'Año',             'icon' => 'bi-calendar3',  'type' => 'select', 'grupo' => 'Declaración', 'col' => 4, 'options' => $opcionesAnio],
                ['tab' => $tD, 'key' => 'base',   'label' => 'Base de cálculo', 'icon' => 'bi-calculator', 'type' => 'select', 'grupo' => 'Declaración', 'col' => 4, 'options' => [
                    ['v' => 'solo_iess', 'l' => 'Solo IESS'],
                    ['v' => 'todos',     'l' => 'Todos los ingresos'],
                ]],
                ['tab' => $tD, 'key' => 'estado', 'label' => 'Estado',          'icon' => 'bi-flag',       'type' => 'select', 'grupo' => 'Declaración', 'col' => 4, 'options' => [
                    ['v' => 'calculado', 'l' => 'Calculado'],
                    ['v' => 'borrador',  'l' => 'Borrador'],
                ]],
                // ── Valores ──
                ['tab' => $tD, 'key' => 'empleados', 'label' => 'Empleados',     'icon' => 'bi-people',       'type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                ['tab' => $tD, 'key' => 'total',     'label' => 'Total a pagar', 'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                // ── Fechas ──
                ['tab' => $tD, 'key' => 'limite',   'label' => 'Fecha límite de pago', 'icon' => 'bi-calendar-x',     'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
                ['tab' => $tD, 'key' => 'registro', 'label' => 'Fecha de registro',    'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Fechas', 'col' => 6, 'atajos' => true],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorDT"></div>
            <input type="hidden" id="buscarDt" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/decimo_tercero') ?>,
                        containerId: 'fmBuscadorDT',
                        hiddenInputId: 'buscarDt',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de décimo tercero',
                        inputWidth: 420,
                        extraId: 'fmExtraDT',   // columnas + PDF + Excel, pegados al final del grupo
                        fields: <?= json_encode($filtrosDt, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyDecimoTercero',   // se atenúa mientras se busca
                        onApply: () => window.fetchSearch && window.fetchSearch(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraDT" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'anio'      => 'Año',
                    'base'      => 'Base de cálculo',
                    'periodo'   => 'Período',
                    'limite'    => 'Fecha límite',
                    'empleados' => 'Empleados',
                    'total'     => 'Total',
                    'estado'    => 'Estado',
                    'registro'  => 'Registrado',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
                    class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
                    class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <!-- Paginación -->
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <?php if ($page <= 1): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-left"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <?php endif; ?>

                <?php if ($page >= $totalPages): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-right"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Tabla -->
    <div class="card-body p-0">
        <div class="dt-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="anio" data-col="anio">Año <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="base" data-col="base">Base de cálculo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="periodo" data-col="periodo">Período <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="limite" data-col="limite">Fecha límite <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="empleados" data-col="empleados">Empleados <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="total" data-col="total">Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="registro" data-col="registro">Registrado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center pe-3" data-col="acciones" style="width: 40px;"></th>
                    </tr>
                </thead>
                <tbody id="tbodyDecimoTercero">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted"><i class="bi bi-cash-coin fs-3 d-block mb-2"></i>No se encontraron declaraciones.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row) echo DecimoTerceroController::renderFila($row); ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    window.BASE_URL = '<?= $base ?>';
    window.DT_ANIO_ACTUAL = <?= $anioActual ?>;
</script>
<?php include __DIR__ . '/modal_calcular.php'; ?>
<?php include __DIR__ . '/modal_detalle.php'; ?>
<script>window.DT_PUEDE_CALCULAR = <?= !empty($perm['crear']) ? 'true' : 'false' ?>;</script>
<script src="<?= $base ?>/js/modulos/decimo_tercero.js?v=<?= asset_ver('/js/modulos/decimo_tercero.js') ?>"></script>

<script>
    (function() {
        'use strict';
        const urlBase = '<?= $urlBase ?>';
        const inputBuscar = document.getElementById('buscarDt');
        window.currentSort = '<?= htmlspecialchars($ordenCol, ENT_QUOTES) ?>';
        window.currentDir = '<?= htmlspecialchars($ordenDir, ENT_QUOTES) ?>';
        // Orden múltiple (Shift+clic): lista completa de criterios, en el formato que lee
        // OrdenListado en PHP. currentSort/currentDir quedan como el principal.
        window.currentSorts = <?= $ordenJson ?? '[]' ?>;
        window.currentPage = <?= (int) $page ?>;
        let sorter = null;

        let timerId;

        function debounce(func, delay = 350) {
            return (...args) => {
                clearTimeout(timerId);
                timerId = setTimeout(() => func.apply(this, args), delay);
            };
        }

        window.cambiarPaginaAjax = (n) => window.fetchSearch(n);

        window.fetchSearch = async (page = 1) => {
            const term = inputBuscar ? inputBuscar.value.trim() : '';
            const orden = window.CMG_ordenParam(window.currentSorts || []);
            const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(term)}&page=${page}&orden=${encodeURIComponent(orden)}`;
            // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
            // carga, también al paginar u ordenar (que llaman a esta función directo).
            const tbody = document.getElementById('tbodyDecimoTercero');
            if (tbody) tbody.classList.add('fm-cargando-target');
            try {
                const resp = await fetch(uri);
                const data = await resp.json();
                if (data.ok) {
                    window.currentPage = page;
                    tbody.innerHTML = data.rows;
                    document.getElementById('paginationContainer').innerHTML = data.pagination;
                    document.getElementById('paginationInfo').textContent = data.info;
                    document.getElementById('btnExportPdf').href = data.pdf_url;
                    document.getElementById('btnExportExcel').href = data.excel_url;
                    if (sorter) sorter.refreshIcons();
                }
            } catch (e) {
                console.error('Error en búsqueda de décimo tercero:', e);
            } finally {
                if (tbody) tbody.classList.remove('fm-cargando-target');
            }
        };

        // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3.
        // reload:false porque fetchSearch repinta todo lo que depende del orden.
        sorter = window.CMG_initSort('decimo_tercero', (col, dir, sorts) => {
            window.currentSort  = col;
            window.currentDir   = dir;
            window.currentSorts = sorts;
            fetchSearch(1);
        }, { sorts: window.currentSorts, multi: true, container: '.dt-scroll', reload: false });

        if (inputBuscar) inputBuscar.addEventListener('input', debounce(() => fetchSearch(1), 400));

        // Calcular, anular o editar el detalle cambian totales: se repinta la página actual.
        window.addEventListener('decimoTerceroActualizado', () => fetchSearch(window.currentPage || 1));
    })();
</script>
