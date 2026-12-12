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
/** @var array $empleados */
/** @var array $tipos */
/** @var array $motivos */
/** @var array $meses */

use App\models\CatalogoNovedades;

$base = BASE_URL;
$urlBaseNov = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>

<style>
    .nov-scroll {
        max-height: calc(100dvh - 250px);
        overflow-y: auto;
    }
    .nov-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #f8f9fa;
    }
    .nov-cargas-scroll {
        max-height: 240px;
        overflow-y: auto;
    }
    .nov-cargas-scroll table {
        margin-bottom: 0;
        font-size: .78rem;
    }
    .novedad-row { cursor: pointer; }
    .novedad-row:hover { background-color: rgba(0, 0, 0, .04); }
</style>

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-clipboard-plus me-2 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="abrirModalCrear()">
            <i class="bi bi-plus-lg me-1"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // embudo que abre el modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de NovedadRepository::getListado().
            // Novedades no tiene tablas hijas: una sola pestaña, sin "Detalles".
            $opcionesTipoNov = array_map(fn($t) => ['v' => (string) $t['codigo'], 'l' => $t['nombre']], CatalogoNovedades::tipos());
            $opcionesMesNov  = [];
            foreach ($meses as $n => $nom) {
                $opcionesMesNov[] = ['v' => (string) $n, 'l' => $nom];
            }
            $opcionesAnioNov = array_map(fn($a) => ['v' => (string) $a, 'l' => (string) $a], $aniosFiltro ?? []);
            $opcionesAplicaEnNov = [];
            foreach (CatalogoNovedades::aplicaEn() as $v => $l) {
                $opcionesAplicaEnNov[] = ['v' => (string) $v, 'l' => $l];
            }
            $opcionesMotivoNov  = array_map(fn($m) => ['v' => (string) $m['codigo'], 'l' => $m['nombre']], CatalogoNovedades::motivosSalida());
            $opcionesUsuarioNov = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $tN = 'Novedad';
            // Orden pensado en filas de 12 columnas:
            //   Novedad:  [Fecha 6][Mes 3][Año 3]
            //             [Tipo 4][Afecta a 4][Motivo de salida 4]
            //             [Estado 4][Pago 4][Origen 4]
            //   Valor y registro: [Valor 6][Usuario que registró 6]
            //   Empleado: [Empleado 4][Identificación 4][Observación 4]
            $filtrosNovedades = [
                // ── Novedad ──
                ['tab' => $tN, 'key' => 'fecha',     'label' => 'Fecha',            'icon' => 'bi-calendar-date',   'type' => 'date_range', 'grupo' => 'Novedad', 'col' => 6, 'atajos' => true],
                ['tab' => $tN, 'key' => 'mes',       'label' => 'Mes del período',  'icon' => 'bi-calendar-month',  'type' => 'select',     'grupo' => 'Novedad', 'col' => 3, 'options' => $opcionesMesNov],
                ['tab' => $tN, 'key' => 'anio',      'label' => 'Año del período',  'icon' => 'bi-calendar',        'type' => 'select',     'grupo' => 'Novedad', 'col' => 3, 'options' => $opcionesAnioNov],
                ['tab' => $tN, 'key' => 'codigo',    'label' => 'Tipo de novedad',  'icon' => 'bi-clipboard',       'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => $opcionesTipoNov],
                ['tab' => $tN, 'key' => 'aplica_en', 'label' => 'Afecta a',         'icon' => 'bi-diagram-2',       'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => $opcionesAplicaEnNov],
                ['tab' => $tN, 'key' => 'motivo',    'label' => 'Motivo de salida', 'icon' => 'bi-box-arrow-right', 'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => $opcionesMotivoNov],
                ['tab' => $tN, 'key' => 'estado',    'label' => 'Estado',           'icon' => 'bi-flag',            'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => [
                    ['v' => 'activo',  'l' => 'Activo'],
                    ['v' => 'anulado', 'l' => 'Anulado'],
                ]],
                ['tab' => $tN, 'key' => 'pago',      'label' => 'Pago',             'icon' => 'bi-cash-coin',       'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => [
                    ['v' => 'pagada',    'l' => 'Pagada'],
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                ]],
                ['tab' => $tN, 'key' => 'origen',    'label' => 'Origen',           'icon' => 'bi-upload',          'type' => 'select',     'grupo' => 'Novedad', 'col' => 4, 'options' => [
                    ['v' => 'manual', 'l' => 'Registro manual'],
                    ['v' => 'carga',  'l' => 'Importada desde Excel'],
                ]],
                // ── Valor y registro ──
                ['tab' => $tN, 'key' => 'valor',     'label' => 'Valor (monto, horas o días)', 'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valor y registro', 'col' => 6],
                ['tab' => $tN, 'key' => 'usuario',   'label' => 'Usuario que registró',        'icon' => 'bi-person-gear',     'type' => 'select',       'grupo' => 'Valor y registro', 'col' => 6, 'options' => $opcionesUsuarioNov],
                // ── Empleado ──
                ['tab' => $tN, 'key' => 'empleado',       'label' => 'Empleado',       'icon' => 'bi-person',         'type' => 'text', 'grupo' => 'Empleado', 'col' => 4],
                ['tab' => $tN, 'key' => 'identificacion', 'label' => 'Identificación', 'icon' => 'bi-card-text',      'type' => 'text', 'grupo' => 'Empleado', 'col' => 4],
                ['tab' => $tN, 'key' => 'observacion',    'label' => 'Observación',    'icon' => 'bi-chat-left-text', 'type' => 'text', 'grupo' => 'Empleado', 'col' => 4],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorNOV"></div>
            <input type="hidden" id="buscarNov" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/novedades') ?>,
                        containerId: 'fmBuscadorNOV',
                        hiddenInputId: 'buscarNov',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de novedades',
                        inputWidth: 420,
                        extraId: 'fmExtraNOV',   // columnas + PDF + Excel + Importar, pegados al final del grupo
                        fields: <?= json_encode($filtrosNovedades, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyNovedades',   // se atenúa mientras se busca
                        onApply: () => window.cambiarPaginaAjax && window.cambiarPaginaAjax(1),
                    }).init();
                });
            </script>
            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraNOV" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'empleado'       => 'Empleado',
                    'identificacion' => 'Identificación',
                    'tipo'           => 'Tipo',
                    'fecha'          => 'Fecha',
                    'periodo'        => 'Período',
                    'valor'          => 'Valor',
                    'iess'           => 'Aporta IESS',
                    'aplica_en'      => 'Afecta a',
                    'motivo'         => 'Motivo',
                    'estado'         => 'Estado',
                    'pago'           => 'Pago',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>
                <a id="btnExportPdf" href="<?= $urlBaseNov ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= $urlBaseNov ?>/export-excel?b=<?= urlencode($buscar) ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                <?php if ($perm['crear']): ?>
                    <button type="button" class="btn btn-outline-primary" title="Cargar novedades desde Excel" onclick="window.abrirImportNov()"><i class="bi bi-upload"></i> Importar</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?> / <?= $total ?></span>
            <div id="wrapper-pagination" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page + 1 ?>)" <?= $page >= $totalPages ? 'disabled' : '' ?>><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="nov-scroll">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light shadow-sm">
                    <tr>
                        <th class="ps-3 sortable-header" data-sort="empleado" role="button" data-col="empleado">Empleado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" data-sort="identificacion" role="button" data-col="identificacion">Identificación <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" data-sort="tipo_nombre" role="button" data-col="tipo">Tipo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" data-sort="fecha" role="button" data-col="fecha">Fecha <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th data-col="periodo">Período</th>
                        <th class="text-end sortable-header" data-sort="valor" role="button" data-col="valor">Valor <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center" data-col="iess" title="Aporta al IESS (Otros Ingresos y horas)">IESS</th>
                        <th data-col="aplica_en">Afecta a</th>
                        <th data-col="motivo">Motivo</th>
                        <th class="text-center sortable-header" data-sort="estado" role="button" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center" data-col="pago">Pago</th>
                        <th class="text-center" style="width: 40px;"></th>
                    </tr>
                </thead>
                <tbody id="tbodyNovedades">
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="12" class="text-center py-5 text-muted">No se encontraron novedades registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row):
                            $mes = $meses[(int) $row['periodo_mes']] ?? $row['periodo_mes'];
                            $estadoOk = ($row['estado'] ?? 'activo') === 'activo';
                            $pagada = !empty($row['pagada']);
                            $pagaIess = CatalogoNovedades::pagaIess((string) $row['tipo_codigo'], $row['aporta_iess'] ?? null, $row['empleado_aporta_iess'] ?? null);
                        ?>
                            <tr class="novedad-row" onclick="abrirModalEditar(this)" data-row='<?= htmlspecialchars(json_encode($row), ENT_QUOTES) ?>'>
                                <td class="ps-3 fw-medium" data-col="empleado"><?= htmlspecialchars((string) ($row['empleado_nombre'] ?? '')) ?></td>
                                <td data-col="identificacion"><code class="text-secondary"><?= htmlspecialchars((string) ($row['empleado_identificacion'] ?? '')) ?></code></td>
                                <td data-col="tipo"><?= htmlspecialchars((string) ($row['tipo_nombre'] ?? '')) ?></td>
                                <td data-col="fecha"><?= $row['fecha'] ? date('d-m-Y', strtotime((string) $row['fecha'])) : '—' ?></td>
                                <td data-col="periodo"><?= htmlspecialchars($mes . ' ' . $row['periodo_anio']) ?></td>
                                <td class="text-end fw-bold" data-col="valor"><?= htmlspecialchars(CatalogoNovedades::formatValor((string) $row['tipo_codigo'], $row['valor'])) ?></td>
                                <td class="text-center" data-col="iess">
                                    <?php if ($pagaIess === null): ?>
                                        <span class="text-muted">—</span>
                                    <?php elseif ($pagaIess): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Sí</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">No</span>
                                    <?php endif; ?>
                                </td>
                                <td data-col="aplica_en"><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><?= htmlspecialchars(CatalogoNovedades::nombreAplicaEn((string) ($row['aplica_en'] ?? 'rol'))) ?></span></td>
                                <td data-col="motivo" class="small text-muted"><?= htmlspecialchars((string) ($row['motivo_nombre'] ?? '—')) ?></td>
                                <td class="text-center" data-col="estado">
                                    <span class="badge bg-<?= $estadoOk ? 'success' : 'secondary' ?> bg-opacity-10 text-<?= $estadoOk ? 'success' : 'secondary' ?> border border-<?= $estadoOk ? 'success' : 'secondary' ?> border-opacity-25"><?= $estadoOk ? 'Activo' : 'Anulado' ?></span>
                                </td>
                                <td class="text-center" data-col="pago">
                                    <?php if ($pagada): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-circle me-1"></i>Pagada</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Pendiente</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center pe-3" onclick="event.stopPropagation()">
                                    <?php if (!empty($row['bloqueada'])): ?>
                                        <span class="text-muted" title="Bloqueada: el rol ya está pagado o ya fue desembolsada por egreso"><i class="bi bi-lock-fill"></i></span>
                                    <?php else: ?>
                                        <button class="btn btn-outline-danger btn-xs border-0 px-2" onclick="eliminarRegistro(<?= $row['id'] ?>)" title="Eliminar"><i class="bi bi-trash"></i></button>
                                    <?php endif; ?>
                                </td>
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
    window.NOVEDAD_CATALOGO = <?= json_encode(CatalogoNovedades::paraJs(), JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php include 'modal_novedad.php'; ?>
<script src="<?= $base ?>/js/modulos/novedades.js?v=<?= asset_ver('/js/modulos/novedades.js') ?>"></script>

<script>
    (function () {
        'use strict';
        const urlBase = '<?= $urlBaseNov ?>';
        const inputB = document.getElementById('buscarNov');
        let currentSort = '<?= $ordenCol ?>';
        let currentDir = '<?= $ordenDir ?>';

        window.cambiarPaginaAjax = (p) => cargarListado(p);

        async function cargarListado(page = 1) {
            const b = inputB ? inputB.value.trim() : '';
            const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(b)}&page=${page}&sort=${currentSort}&dir=${currentDir}`;
            // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
            // carga, también al paginar u ordenar (que llaman a esta función directo).
            const tbody = document.getElementById('tbodyNovedades');
            if (tbody) tbody.classList.add('fm-cargando-target');
            try {
                const resp = await fetch(uri);
                const data = await resp.json();
                if (data.ok) {
                    window.currentPage = page;
                    document.getElementById('tbodyNovedades').innerHTML = data.rows;
                    document.getElementById('wrapper-pagination').innerHTML = data.pagination;
                    document.getElementById('paginationInfo').textContent = data.info;
                    // Enlaces de exportación con la búsqueda y el orden vigentes.
                    const btnPdf = document.getElementById('btnExportPdf');
                    const btnXls = document.getElementById('btnExportExcel');
                    const qs = `b=${encodeURIComponent(b)}&sort=${encodeURIComponent(currentSort)}&dir=${encodeURIComponent(currentDir)}`;
                    if (btnPdf) btnPdf.href = `${urlBase}/export-pdf?${qs}`;
                    if (btnXls) btnXls.href = `${urlBase}/export-excel?${qs}`;
                    document.querySelectorAll('.sortable-header').forEach(th => {
                        const icon = th.querySelector('i');
                        if (!icon) return;
                        if (th.dataset.sort === currentSort) {
                            icon.className = (currentDir.toLowerCase() === 'asc') ? 'bi bi-sort-down-alt text-primary ms-1' : 'bi bi-sort-up text-primary ms-1';
                        } else icon.className = 'bi bi-arrow-down-up small text-muted ms-1';
                    });
                }
            } catch (e) {
                console.error(e);
            } finally {
                if (tbody) tbody.classList.remove('fm-cargando-target');
            }
        }

        if (window.CMG_initSort) {
            window.CMG_initSort('novedades', (col, dir) => {
                currentSort = col;
                currentDir = dir;
                cargarListado(1);
            }, { col: currentSort, dir: currentDir });
        }

        window.addEventListener('novedadGuardada', () => cargarListado(window.currentPage || 1));
    })();
</script>

<!-- Modal Importar Novedades -->
<div class="modal fade" id="modalImportNov" tabindex="-1" aria-hidden="true" style="z-index:1060;">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-upload me-2 text-primary"></i>Importar Novedades desde Excel</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <!-- Pestañas del modal -->
            <div class="d-flex align-items-center bg-light px-3 pt-2">
                <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsModalImportNov" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active py-2 small fw-bold" id="nov-imp-btn-importar" data-bs-toggle="tab"
                           href="#nov-imp-pane-importar" data-bs-target="#nov-imp-pane-importar" role="tab">
                            <i class="bi bi-upload me-1"></i> Importar
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link py-2 small fw-bold" id="nov-imp-btn-historial" data-bs-toggle="tab"
                           href="#nov-imp-pane-historial" data-bs-target="#nov-imp-pane-historial" role="tab">
                            <i class="bi bi-clock-history me-1"></i> Historial
                        </a>
                    </li>
                </ul>
                <div class="ms-auto pb-1">
                    <?= \App\Helpers\PreferenciasHelper::renderDropdownPestanas(['nov-imp-pane-historial' => 'Historial'], $vistaConfig ?? [], $rutaModulo) ?>
                </div>
            </div>

            <div class="modal-body tab-content">
                <!-- ── Pestaña: Importar ──────────────────────────────────── -->
                <div class="tab-pane fade show active" id="nov-imp-pane-importar" role="tabpanel">

                    <!-- Paso 1: los selectores SOLO arman la plantilla que se descarga -->
                    <div class="border rounded-3 p-3 mb-3 bg-light bg-opacity-50">
                        <h6 class="fw-bold mb-1"><span class="badge bg-secondary me-1">1</span> Descargar la plantilla</h6>
                        <p class="small text-muted mb-2">
                            El archivo trae <b>una fila por cada empleado activo</b> y <b>una columna por cada tipo de
                            novedad</b>. El mes, el año y a qué pago afecta son solo <b>sugerencias para crear la
                            plantilla con datos</b>: quedan escritos en cada fila para no llenarlos a mano. Puede
                            cambiarlos dentro del Excel —incluso fila por fila— y, al importar, manda lo que diga el
                            archivo, no lo que quedó seleccionado aquí.
                        </p>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label mb-1 small fw-bold text-muted d-block" for="nov_imp_mes">Mes</label>
                                <select id="nov_imp_mes" class="form-select form-select-sm shadow-none">
                                    <?php foreach ($meses as $n => $nom): ?>
                                        <option value="<?= (int) $n ?>" <?= (int) $n === (int) date('n') ? 'selected' : '' ?>><?= htmlspecialchars($nom) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1 small fw-bold text-muted d-block" for="nov_imp_anio">Año</label>
                                <input type="number" id="nov_imp_anio" class="form-control form-control-sm shadow-none"
                                       min="2000" max="2100" value="<?= (int) date('Y') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label mb-1 small fw-bold text-muted d-block" for="nov_imp_aplica">Afecta a</label>
                                <select id="nov_imp_aplica" class="form-select form-select-sm shadow-none">
                                    <?php foreach ($aplicaEn as $k => $lbl): ?>
                                        <option value="<?= htmlspecialchars((string) $k) ?>"><?= htmlspecialchars($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-auto">
                                <a href="<?= $urlBaseNov ?>/plantilla-excel" id="btnPlantillaNov" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-download me-1"></i>Descargar plantilla
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Paso 2: se importa lo que diga el archivo, nada más -->
                    <h6 class="fw-bold mb-1"><span class="badge bg-secondary me-1">2</span> Subir la plantilla completada</h6>
                    <p class="small text-muted mb-2">
                        Escriba el valor en la columna de cada novedad que le corresponda al empleado (monto, horas
                        o días). Las celdas vacías o en 0 no crean nada. El <i>Aviso de salida</i> se registra a mano.
                    </p>
                    <div class="alert alert-info py-2 px-3 small mb-2">
                        <i class="bi bi-info-circle me-1"></i>
                        <b>Anticipo</b> y <b>Préstamo Empresa</b> tienen dos columnas: <b>ya entregado</b> (el rol
                        los descuenta directo, sin egreso; ese pago no queda en contabilidad, regístrelo con un
                        asiento si aún no está) y <b>por pagar</b> (se pagan en <i>Egresos → Nómina</i> y luego el
                        rol los descuenta). La <b>Quincena</b> funciona igual (<b>ya pagada</b> / <b>por pagar</b>) y se
                        descuenta en el rol mensual; no se acepta si el empleado ya tiene la quincena de ese mes.
                        Con <b>N° de cuotas</b> se crean todas las cuotas mensuales del préstamo.
                        La hoja <b>Instrucciones</b> del archivo explica cada columna.
                    </div>
                    <input type="file" id="nov_import_file" class="form-control form-control-sm" accept=".xlsx,.xls">
                    <div id="nov_import_result" class="mt-3"></div>
                </div>
                <!-- ── Pestaña: Historial ─────────────────────────────────── -->
                <div class="tab-pane fade" id="nov-imp-pane-historial" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="small text-muted">
                            Últimas <b>10</b> cargas. Una carga se puede eliminar completa mientras <b>ninguna</b>
                            de sus novedades se haya usado (rol del período pagado, o en cargas anteriores,
                            anticipo/préstamo ya desembolsado por egreso).
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary border-0 px-2" onclick="window.cargarCargasNov()" title="Actualizar">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                    <div id="nov_cargas_lista" class="nov-cargas-scroll border rounded-2"></div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top p-2">
                <button type="button" class="btn btn-secondary btn-sm ms-auto" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button>
                <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm nov-imp-accion" id="btnImportarNov" onclick="window.importarNov()"><i class="bi bi-upload me-1"></i> Importar</button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        'use strict';
        const urlImport = '<?= $urlBaseNov ?>';
        let modalImp = null;
        const esc = (s) => (s == null ? '' : String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));

        // ── Plantilla: la URL lleva el período y el "afecta a" elegidos ──────
        function urlPlantillaNov() {
            const mes = document.getElementById('nov_imp_mes')?.value || '';
            const anio = document.getElementById('nov_imp_anio')?.value || '';
            const aplica = document.getElementById('nov_imp_aplica')?.value || 'rol';
            return `${urlImport}/plantilla-excel?mes=${encodeURIComponent(mes)}`
                + `&anio=${encodeURIComponent(anio)}&aplica_en=${encodeURIComponent(aplica)}`;
        }

        function refrescarUrlPlantillaNov() {
            const url = urlPlantillaNov();
            const btn = document.getElementById('btnPlantillaNov');
            if (btn) btn.href = url;
        }

        ['nov_imp_mes', 'nov_imp_anio', 'nov_imp_aplica'].forEach(id => {
            const el = document.getElementById(id);
            el?.addEventListener('change', refrescarUrlPlantillaNov);
            el?.addEventListener('input', refrescarUrlPlantillaNov);
        });

        // Los botones Plantilla/Importar solo aplican a la pestaña Importar.
        document.getElementById('nov-imp-btn-historial')?.addEventListener('shown.bs.tab', () => {
            document.querySelectorAll('.nov-imp-accion').forEach(el => el.classList.add('d-none'));
        });
        document.getElementById('nov-imp-btn-importar')?.addEventListener('shown.bs.tab', () => {
            document.querySelectorAll('.nov-imp-accion').forEach(el => el.classList.remove('d-none'));
        });

        window.abrirImportNov = function () {
            document.getElementById('nov_import_file').value = '';
            document.getElementById('nov_import_result').innerHTML = '';
            refrescarUrlPlantillaNov();
            // Siempre se abre en la pestaña Importar.
            if (typeof bootstrap !== 'undefined') {
                const btnTab = document.getElementById('nov-imp-btn-importar');
                if (btnTab && !btnTab.classList.contains('active')) bootstrap.Tab.getOrCreateInstance(btnTab).show();
            }
            document.querySelectorAll('.nov-imp-accion').forEach(el => el.classList.remove('d-none'));
            if (!modalImp && typeof bootstrap !== 'undefined') modalImp = new bootstrap.Modal(document.getElementById('modalImportNov'));
            modalImp?.show();
            window.cargarCargasNov();
        };

        // ── Cargas realizadas: listado y reversión ───────────────────────────
        function filaCarga(c, puedeEliminar) {
            const usadas = c.usadas > 0
                ? `<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">${c.usadas} usada(s)</span>`
                : '';
            let accion;
            if (!puedeEliminar) {
                accion = '<span class="text-muted" title="No tiene permiso para eliminar"><i class="bi bi-lock-fill"></i></span>';
            } else if (c.reversible) {
                accion = `<button type="button" class="btn btn-outline-danger btn-sm border-0 px-2"
                                  onclick="window.eliminarCargaNov(${c.id}, ${c.vigentes})" title="Eliminar toda la carga">
                              <i class="bi bi-trash"></i></button>`;
            } else {
                accion = `<span class="text-muted" title="${esc(c.motivo_bloqueo)}"><i class="bi bi-lock-fill"></i></span>`;
            }
            return `<tr>
                        <td class="ps-2">${esc(c.fecha)}</td>
                        <td class="text-truncate" style="max-width:180px;" title="${esc(c.archivo)}">${esc(c.archivo) || '—'}</td>
                        <td class="text-center">${c.vigentes} / ${c.creadas} ${usadas}</td>
                        <td class="text-truncate" style="max-width:130px;">${esc(c.usuario)}</td>
                        <td class="text-center pe-2">${accion}</td>
                    </tr>`;
        }

        window.cargarCargasNov = async function () {
            const cont = document.getElementById('nov_cargas_lista');
            if (!cont) return;
            cont.innerHTML = '<div class="text-center text-muted small py-3"><span class="spinner-border spinner-border-sm me-1"></span>Cargando…</div>';
            try {
                const resp = await fetch(`${urlImport}/cargas-ajax`);
                const json = await resp.json();
                if (!json.ok) {
                    cont.innerHTML = `<div class="text-center text-muted small py-3">${esc(json.error)}</div>`;
                    return;
                }
                if (!json.data.length) {
                    cont.innerHTML = '<div class="text-center text-muted small py-3">Todavía no hay cargas registradas.</div>';
                    return;
                }
                cont.innerHTML = `<table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-2">Fecha</th><th>Archivo</th>
                                <th class="text-center">Vigentes / Creadas</th><th>Usuario</th>
                                <th class="text-center pe-2" style="width:40px;"></th>
                            </tr>
                        </thead>
                        <tbody>${json.data.map(c => filaCarga(c, json.puede_eliminar)).join('')}</tbody>
                    </table>`;
            } catch (e) {
                cont.innerHTML = '<div class="text-center text-muted small py-3">No se pudo cargar el historial.</div>';
            }
        };

        window.eliminarCargaNov = async function (id, vigentes) {
            const result = await Swal.fire({
                title: '¿Eliminar toda la carga?',
                html: `Se eliminarán <b>${vigentes}</b> novedad(es) importadas en esa carga.<br>Esta acción no se puede revertir.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Sí, eliminar la carga',
                cancelButtonText: 'Cancelar'
            });
            if (!result.isConfirmed) return;

            try {
                const fd = new FormData();
                fd.append('id_carga', id);
                const resp = await fetch(`${urlImport}/eliminar-carga`, { method: 'POST', body: fd });
                const json = await resp.json();
                if (json.ok) {
                    Swal.fire({ icon: 'success', title: 'Carga eliminada', text: json.msg, timer: 2000, showConfirmButton: false });
                    window.cargarCargasNov();
                    window.dispatchEvent(new CustomEvent('novedadGuardada'));
                } else {
                    Swal.fire({ icon: 'error', title: 'No se pudo eliminar', text: json.error || 'Error al eliminar la carga.' });
                }
            } catch (e) {
                Swal.fire({ icon: 'error', title: 'Error de Red', text: 'No se pudo conectar con el servidor.' });
            }
        };

        window.importarNov = async function () {
            const fileInput = document.getElementById('nov_import_file');
            if (!fileInput.files.length) { Swal.fire({ icon: 'info', title: 'Seleccione un archivo', timer: 1500, showConfirmButton: false }); return; }
            const btn = document.getElementById('btnImportarNov');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Importando...';
            const cont = document.getElementById('nov_import_result');
            cont.innerHTML = '';
            try {
                const fd = new FormData(); fd.append('archivo', fileInput.files[0]);
                let resp = await fetch(`${urlImport}/importar-excel`, { method: 'POST', body: fd });
                let json = await resp.json();
                // Quincenas de empleados con valor quincena en la ficha: no es error, se confirma y
                // se vuelve a subir el mismo archivo con la confirmación.
                if (json.ok && json.requiere_confirmacion) {
                    const r = await Swal.fire({
                        icon: 'warning',
                        title: 'Empleados que ya tienen quincenas',
                        html: `<div class="small text-start" style="max-height:50vh;overflow-y:auto;">
                                   <p class="mb-2">La ficha de estos empleados tiene un valor quincena. Si continúa, su quincena queda en Novedades y el rol de QUINCENA de ese mes los omitirá:</p>
                                   <ul class="mb-0 ps-3">${(json.avisos || []).map(a => `<li>${esc(a)}</li>`).join('')}</ul>
                               </div>`,
                        showCancelButton: true,
                        confirmButtonText: 'Importar de todos modos',
                        cancelButtonText: 'Cancelar'
                    });
                    if (!r.isConfirmed) {
                        cont.innerHTML = '<div class="alert alert-secondary small py-2 mb-0">Importación cancelada: no se registró ninguna novedad.</div>';
                        btn.disabled = false; btn.innerHTML = '<i class="bi bi-upload me-1"></i> Importar';
                        return;
                    }
                    const fd2 = new FormData(); fd2.append('archivo', fileInput.files[0]); fd2.append('confirmar_avisos', '1');
                    resp = await fetch(`${urlImport}/importar-excel`, { method: 'POST', body: fd2 });
                    json = await resp.json();
                }
                if (!json.ok) {
                    cont.innerHTML = `<div class="alert alert-danger small py-2 mb-0">${esc(json.error)}</div>`;
                } else if (json.errores && json.errores.length) {
                    // Todo o nada: no se registró ninguna fila; hay que corregir y volver a subir.
                    let html = `<div class="alert alert-danger small py-2 mb-2">
                            <b>No se importó ninguna novedad.</b> Corrija ${json.errores.length} error(es) de la plantilla
                            y vuelva a subirla.
                        </div>
                        <div class="alert alert-warning small py-2 mb-0" style="max-height:220px;overflow:auto;">
                            <b>Filas con error:</b><ul class="mb-0 mt-1 ps-3">`;
                    // e.novedad: columna(s) de novedad de esa fila a las que aplica el error (null = toda la fila).
                    json.errores.forEach(e => {
                        html += `<li>Fila ${e.fila}${e.novedad ? ' · <b>' + esc(e.novedad) + '</b>' : ''}: ${esc(e.error)}</li>`;
                    });
                    html += '</ul></div>';
                    cont.innerHTML = html;
                } else {
                    const omit = json.omitidas > 0 ? ` <span class="text-muted">(${json.omitidas} empleado(s) sin novedades se omitieron)</span>` : "";
                    cont.innerHTML = `<div class="alert alert-success small py-2 mb-0"><b>${json.creadas}</b> novedad(es) importada(s).${omit}</div>`;
                    window.cargarCargasNov();
                    if (json.creadas > 0) window.dispatchEvent(new CustomEvent('novedadGuardada'));
                }
            } catch (e) {
                cont.innerHTML = '<div class="alert alert-danger small py-2 mb-0">Error de red al importar.</div>';
            }
            btn.disabled = false; btn.innerHTML = '<i class="bi bi-upload me-1"></i> Importar';
        };
    })();
</script>
