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
/** @var array $meses */

use App\controllers\modulos\VacacionesController;

$base = BASE_URL;
$urlBaseVac = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');

$rows       = $rows ?? [];
$total      = $total ?? 0;
$page       = $page ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage ?? 25;
$ordenCol   = $ordenCol ?? 'desde';
$ordenDir   = $ordenDir ?? 'DESC';
$buscar     = $buscar ?? '';
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>
<style>
    .vac-header {
        flex-shrink: 0;
    }

    .vac-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .vac-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .vac-row {
        cursor: pointer;
    }

    .vac-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<div class="vac-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-umbrella"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirModalCrear()"><i class="bi bi-plus-lg"></i> Nueva</button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y Exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // embudo que abre el modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de VacacionRepository::getListado().
            // Vacaciones no tiene tablas hijas: una sola pestaña, sin "Detalles".
            $opcionesMesVac = [];
            foreach ($meses as $n => $nom) {
                $opcionesMesVac[] = ['v' => (string) $n, 'l' => $nom];
            }
            $opcionesAnioVac    = array_map(fn($a) => ['v' => (string) $a, 'l' => (string) $a], $aniosFiltro ?? []);
            $opcionesUsuarioVac = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $tV = 'Vacación';
            // Orden pensado en filas de 12 columnas:
            //   Vacación: [Desde 6][Hasta 6]
            //             [Mes del rol 3][Año 3][Estado 3][Afecta al rol 3]
            //   Valores:  [Días gozados 4][Días de derecho 4][Valor 4]
            //   Empleado: [Empleado 3][Identificación 3][Observación 3][Usuario 3]
            //   Registro: [Fecha de registro 6]
            $filtrosVacaciones = [
                // ── Vacación ──
                ['tab' => $tV, 'key' => 'desde',      'label' => 'Desde',          'icon' => 'bi-calendar-date',  'type' => 'date_range', 'grupo' => 'Vacación', 'col' => 6, 'atajos' => true],
                ['tab' => $tV, 'key' => 'hasta',      'label' => 'Hasta',          'icon' => 'bi-calendar-date',  'type' => 'date_range', 'grupo' => 'Vacación', 'col' => 6],
                ['tab' => $tV, 'key' => 'mes',        'label' => 'Mes del rol',    'icon' => 'bi-calendar-month', 'type' => 'select',     'grupo' => 'Vacación', 'col' => 3, 'options' => $opcionesMesVac],
                ['tab' => $tV, 'key' => 'anio',       'label' => 'Año del rol',    'icon' => 'bi-calendar',       'type' => 'select',     'grupo' => 'Vacación', 'col' => 3, 'options' => $opcionesAnioVac],
                ['tab' => $tV, 'key' => 'estado',     'label' => 'Estado',         'icon' => 'bi-flag',           'type' => 'select',     'grupo' => 'Vacación', 'col' => 3, 'options' => [
                    ['v' => 'registrado', 'l' => 'Registrado'],
                    ['v' => 'pagado',     'l' => 'Pagado'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                ['tab' => $tV, 'key' => 'afecta_rol', 'label' => 'Afecta al rol',  'icon' => 'bi-cash-stack',     'type' => 'select',     'grupo' => 'Vacación', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Sí, se incluye en el rol'],
                    ['v' => 'no', 'l' => 'No'],
                ]],
                // ── Valores ──
                ['tab' => $tV, 'key' => 'dias',         'label' => 'Días gozados',    'icon' => 'bi-123',             'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tV, 'key' => 'dias_derecho', 'label' => 'Días de derecho', 'icon' => 'bi-calendar-check',  'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tV, 'key' => 'valor',        'label' => 'Valor',           'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                // ── Empleado ──
                ['tab' => $tV, 'key' => 'empleado',       'label' => 'Empleado',             'icon' => 'bi-person',         'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tV, 'key' => 'identificacion', 'label' => 'Identificación',       'icon' => 'bi-card-text',      'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tV, 'key' => 'observacion',    'label' => 'Observación',          'icon' => 'bi-chat-left-text', 'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tV, 'key' => 'usuario',        'label' => 'Usuario que registró', 'icon' => 'bi-person-gear',    'type' => 'select', 'grupo' => 'Empleado', 'col' => 3, 'options' => $opcionesUsuarioVac],
                // ── Registro ──
                ['tab' => $tV, 'key' => 'registro',       'label' => 'Fecha de registro',    'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Registro', 'col' => 6, 'atajos' => true],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorVAC"></div>
            <input type="hidden" id="buscarVac" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/vacaciones') ?>,
                        containerId: 'fmBuscadorVAC',
                        hiddenInputId: 'buscarVac',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de vacaciones',
                        inputWidth: 420,
                        extraId: 'fmExtraVAC',   // columnas + PDF + Excel, pegados al final del grupo
                        fields: <?= json_encode($filtrosVacaciones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyVacaciones',   // se atenúa mientras se busca
                        onApply: () => window.fetchSearch && window.fetchSearch(1),
                    }).init();
                });
            </script>
            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraVAC" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'empleado'       => 'Empleado',
                    'identificacion' => 'Identificación',
                    'desde'          => 'Desde',
                    'hasta'          => 'Hasta',
                    'dias'           => 'Días',
                    'valor'          => 'Valor',
                    'mes_rol'        => 'Mes del rol',
                    'estado'         => 'Estado',
                    'usuario'        => 'Usuario',
                    'registro'       => 'Registrado',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBaseVac ?>/export-pdf?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
                    class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBaseVac ?>/export-excel?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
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
        <div class="vac-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="empleado" data-col="empleado">Empleado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="identificacion" data-col="identificacion">Identificación <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="desde" data-col="desde">Desde <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="hasta" data-col="hasta">Hasta <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="dias" data-col="dias">Días <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="valor" data-col="valor">Valor <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="mes_rol" data-col="mes_rol">Mes del rol <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="usuario" data-col="usuario">Usuario <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="registro" data-col="registro">Registrado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center pe-3" data-col="acciones" style="width: 40px;"></th>
                    </tr>
                </thead>
                <tbody id="tbodyVacaciones">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-umbrella fs-3 d-block mb-2"></i>No se encontraron vacaciones.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row) echo VacacionesController::renderFila($row); ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    window.BASE_URL = '<?= $base ?>';
</script>
<?php include __DIR__ . '/modal_vacacion.php'; ?>
<script src="<?= $base ?>/js/modulos/vacaciones.js?v=<?= asset_ver('/js/modulos/vacaciones.js') ?>"></script>

<script>
    (function() {
        'use strict';
        const urlBase = '<?= $urlBaseVac ?>';
        const inputBuscar = document.getElementById('buscarVac');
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
            const tbody = document.getElementById('tbodyVacaciones');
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
                console.error('Error en búsqueda de vacaciones:', e);
            } finally {
                if (tbody) tbody.classList.remove('fm-cargando-target');
            }
        };

        // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3.
        // reload:false porque fetchSearch repinta todo lo que depende del orden.
        sorter = window.CMG_initSort('vacaciones', (col, dir, sorts) => {
            window.currentSort  = col;
            window.currentDir   = dir;
            window.currentSorts = sorts;
            fetchSearch(1);
        }, { sorts: window.currentSorts, multi: true, container: '.vac-scroll', reload: false });

        if (inputBuscar) inputBuscar.addEventListener('input', debounce(() => fetchSearch(1), 400));

        // Guardar, eliminar o cambiar de estado una vacación: se repinta la página actual.
        window.addEventListener('vacacionGuardada', () => fetchSearch(window.currentPage || 1));
    })();
</script>
