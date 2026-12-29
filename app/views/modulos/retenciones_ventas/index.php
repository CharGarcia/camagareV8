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
/** @var array $vistaConfig */
/** @var array $puntos */

$base    = BASE_URL;
$urlBase = $base . '/' . $rutaModulo;

$rows       = $rows       ?? [];
$total      = $total      ?? 0;
$page       = $page       ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage    ?? 20;
$ordenCol   = $ordenCol   ?? 'fecha_emision';
$ordenDir   = $ordenDir   ?? 'DESC';
$buscar     = $buscar     ?? '';
$puntos     = $puntos     ?? [];
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>

<style>
    .retv-scroll { max-height: calc(100dvh - 240px); overflow-y: auto; }
    .retv-scroll thead th { position: sticky; top: 0; z-index: 10; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .retv-row { cursor: pointer; }
    .retv-row:hover { background-color: rgba(0,0,0,.04); }
    .modal-retv .modal-header { background-color: #f8f9fa; border-bottom: 1px solid #dee2e6; padding: 0.75rem 1rem; }
    .modal-retv .nav-tabs .nav-link { font-size: 0.875rem; }
    .modal-retv .modal-body { padding: 0 !important; }
    .modal-retv label { font-size: 0.85rem; font-weight: 600; color: #495057; margin-bottom: 3px !important; }
</style>

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold">
        <i class="fa-solid fa-file-invoice-dollar me-2 text-success"></i><?= htmlspecialchars($titulo) ?>
    </h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="window.RETV_abrirModalNuevo()">
            <i class="fa-solid fa-plus me-1"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // "Filtros" que abre un modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de RetencionVentaRepository::getListado().
            $opcionesSerie   = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesUsuario = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            // Dos pestañas: "Retención" (filtros por campo) y "Detalles" (solo la búsqueda
            // libre dentro de las líneas retenidas, ver `busquedaDetalle` abajo).
            $tR = 'Retención';
            // Orden pensado en filas de 12 columnas:
            //   Documento:          [Fecha de emisión 6][Origen 3][Serie 3]
            //                       [Nº retención 4][Secuencial 2][Período fiscal 3][Asiento 3]
            //                       [Clave de acceso 6][Usuario que registró 6]
            //   Documento sustento: [Nº documento 4][Fecha del documento 5][Código de retención 3]
            //   Valores:            [Total retenido 3][Renta 3][IVA 3][ISD 3]
            //   Cliente:            [Cliente 6][RUC 6]
            $filtrosRetencionesVentas = [
                // ── Documento ──
                ['tab' => $tR, 'key' => 'fecha',      'label' => 'Fecha de emisión', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tR, 'key' => 'origen',     'label' => 'Origen',           'icon' => 'bi-tag',            'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'manual',      'l' => 'Manual'],
                    ['v' => 'electronico', 'l' => 'Electrónico'],
                ]],
                ['tab' => $tR, 'key' => 'serie',      'label' => 'Serie',            'icon' => 'bi-upc-scan',       'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tR, 'key' => 'numero',     'label' => 'Nº retención',     'icon' => 'bi-hash',           'type' => 'text',       'grupo' => 'Documento', 'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tR, 'key' => 'secuencial', 'label' => 'Secuencial',       'icon' => 'bi-123',            'type' => 'text',       'grupo' => 'Documento', 'col' => 2, 'placeholder' => 'Sin ceros'],
                ['tab' => $tR, 'key' => 'periodo',    'label' => 'Período fiscal',   'icon' => 'bi-calendar3',      'type' => 'text',       'grupo' => 'Documento', 'col' => 3, 'placeholder' => 'MM/AAAA'],
                ['tab' => $tR, 'key' => 'asiento',    'label' => 'Asiento contable', 'icon' => 'bi-journal-check',  'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Con asiento'],
                    ['v' => 'no', 'l' => 'Sin asiento'],
                ]],
                ['tab' => $tR, 'key' => 'clave_acceso', 'label' => 'Clave de acceso',    'icon' => 'bi-key',         'type' => 'text',   'grupo' => 'Documento', 'col' => 6],
                ['tab' => $tR, 'key' => 'id_usuario',   'label' => 'Usuario que registró', 'icon' => 'bi-person-gear', 'type' => 'select', 'grupo' => 'Documento', 'col' => 6, 'options' => $opcionesUsuario],
                // ── Documento sustento (líneas de la retención) ──
                ['tab' => $tR, 'key' => 'doc_sustento',     'label' => 'Nº documento sustento', 'icon' => 'bi-receipt',   'type' => 'text',       'grupo' => 'Documento sustento', 'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tR, 'key' => 'fecha_sustento',   'label' => 'Fecha del documento',   'icon' => 'bi-calendar',  'type' => 'date_range', 'grupo' => 'Documento sustento', 'col' => 5],
                ['tab' => $tR, 'key' => 'codigo_retencion', 'label' => 'Código de retención',   'icon' => 'bi-upc',       'type' => 'text',       'grupo' => 'Documento sustento', 'col' => 3, 'placeholder' => '312'],
                // ── Valores ──
                ['tab' => $tR, 'key' => 'total', 'label' => 'Total retenido', 'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 3],
                ['tab' => $tR, 'key' => 'renta', 'label' => 'Total Renta',    'icon' => 'bi-percent',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 3],
                ['tab' => $tR, 'key' => 'iva',   'label' => 'Total IVA',      'icon' => 'bi-receipt',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 3],
                ['tab' => $tR, 'key' => 'isd',   'label' => 'Total ISD',      'icon' => 'bi-bank',            'type' => 'number_range', 'grupo' => 'Valores', 'col' => 3],
                // ── Cliente ──
                ['tab' => $tR, 'key' => 'cliente', 'label' => 'Cliente',      'icon' => 'bi-person',    'type' => 'text', 'grupo' => 'Cliente', 'col' => 6],
                ['tab' => $tR, 'key' => 'ruc',     'label' => 'RUC / Cédula', 'icon' => 'bi-card-text', 'type' => 'text', 'grupo' => 'Cliente', 'col' => 6],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorRetV"></div>
            <input type="hidden" id="buscarRetV" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/retenciones_ventas') ?>,
                        containerId: 'fmBuscadorRetV',
                        hiddenInputId: 'buscarRetV',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de retenciones en ventas',
                        inputWidth: 420,
                        extraId: 'fmExtraRetV',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las líneas retenidas (documento
                        // sustento, impuesto, código, base, porcentaje y valor).
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de las retenciones',
                            placeholder: 'Nº de factura sustento, código de retención, base, porcentaje, valor...',
                            columns: [
                                { key: 'impuesto',     label: 'Impuesto' },
                                { key: 'codigo',       label: 'Código', class: 'font-monospace' },
                                { key: 'doc_sustento', label: 'Doc. sustento', class: 'font-monospace' },
                                { key: 'base',         label: 'Base', align: 'end' },
                                { key: 'porcentaje',   label: '%', align: 'end' },
                                { key: 'valor',        label: 'Retenido', align: 'end' },
                                { key: 'numero',       label: 'Retención', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',        label: 'Fecha' },
                                { key: 'cliente',      label: 'Cliente' },
                                { key: 'origen',       label: 'Origen' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                            onOpen: (row, fm) => {
                                fm.hide();
                                setTimeout(() => window.RETV_abrirModal({ dataset: { row: JSON.stringify({ id: row.id_retencion }) } }), 350);
                            },
                        },
                        fields: <?= json_encode($filtrosRetencionesVentas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#retv-table-body',   // se atenúa mientras se busca
                        onApply: () => window.RETV_fetchSearch && window.RETV_fetchSearch(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraRetV" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero'         => 'Nº Retención',
                    'fecha_emision'  => 'Fecha',
                    'cliente_nombre' => 'Cliente',
                    'cliente_ruc'    => 'Identificación',
                    'periodo_fiscal' => 'Período',
                    'total_renta'    => 'Total Renta',
                    'total_iva'      => 'Total IVA',
                    'total_isd'      => 'Total ISD',
                    'total_retenido' => 'Total Ret.',
                    'origen'         => 'Origen',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-danger px-2" title="Exportar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-success px-2" title="Exportar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="retv-pagination-info" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="retv-pagination" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="window.RETV_cambiarPagina(<?= $page - 1 ?>)">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="window.RETV_cambiarPagina(<?= $page + 1 ?>)">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="retv-scroll w-100">
            <table class="table table-hover table-sm mb-0" style="table-layout:fixed;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" onclick="window.RETV_ordenar('secuencial')" data-col="numero" style="width:130px;">
                            Nº Retención <i class="bi <?= $ordenCol === 'secuencial' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="sortable-header" role="button" onclick="window.RETV_ordenar('fecha_emision')" data-col="fecha_emision" style="width:100px;">
                            Fecha <i class="bi <?= $ordenCol === 'fecha_emision' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="sortable-header" role="button" onclick="window.RETV_ordenar('cliente_nombre')" data-col="cliente_nombre">
                            Cliente <i class="bi <?= $ordenCol === 'cliente_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="sortable-header" role="button" onclick="window.RETV_ordenar('cliente_ruc')" data-col="cliente_ruc" style="width:120px;">
                            Identificación <i class="bi <?= $ordenCol === 'cliente_ruc' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="sortable-header" role="button" onclick="window.RETV_ordenar('periodo_fiscal')" data-col="periodo_fiscal" style="width:90px;">
                            Período <i class="bi <?= $ordenCol === 'periodo_fiscal' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="text-end sortable-header" role="button" onclick="window.RETV_ordenar('total_renta')" data-col="total_renta" style="width:100px;">
                            Total Renta <i class="bi <?= $ordenCol === 'total_renta' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="text-end sortable-header" role="button" onclick="window.RETV_ordenar('total_iva')" data-col="total_iva" style="width:100px;">
                            Total IVA <i class="bi <?= $ordenCol === 'total_iva' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="text-end sortable-header" role="button" onclick="window.RETV_ordenar('total_isd')" data-col="total_isd" style="width:100px;">
                            Total ISD <i class="bi <?= $ordenCol === 'total_isd' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="text-end sortable-header" role="button" onclick="window.RETV_ordenar('total_retenido')" data-col="total_retenido" style="width:100px;">
                            Total Ret. <i class="bi <?= $ordenCol === 'total_retenido' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                        <th class="text-center pe-3 sortable-header" role="button" onclick="window.RETV_ordenar('origen')" data-col="origen" style="width:110px;">
                            Origen <i class="bi <?= $ordenCol === 'origen' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up text-muted' ?> ms-1 small"></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="retv-table-body">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="fa-regular fa-file-lines fs-3 d-block mb-2"></i>No se encontraron retenciones.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $esElectronico = ($r['origen'] ?? 'manual') === 'electronico';
                            $origenBadge = $esElectronico
                                ? '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">Electrónico</span>'
                                : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Manual</span>';
                            ?>
                            <tr class="retv-row" role="button" tabindex="0"
                                data-row='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>'
                                onclick="window.RETV_abrirModal(this)">
                                <td class="ps-3" data-col="numero">
                                    <code class="text-secondary"><?= htmlspecialchars(($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '')) ?></code>
                                </td>
                                <td data-col="fecha_emision"><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td class="fw-medium text-truncate" data-col="cliente_nombre" style="max-width:200px;"><?= htmlspecialchars($r['cliente_nombre'] ?? '-') ?></td>
                                <td data-col="cliente_ruc"><small class="text-muted"><?= htmlspecialchars($r['cliente_ruc'] ?? '-') ?></small></td>
                                <td data-col="periodo_fiscal"><small><?= htmlspecialchars($r['periodo_fiscal'] ?? '-') ?></small></td>
                                <td class="text-end" data-col="total_renta">$<?= number_format((float)($r['total_renta'] ?? 0), 2) ?></td>
                                <td class="text-end" data-col="total_iva">$<?= number_format((float)($r['total_iva'] ?? 0), 2) ?></td>
                                <td class="text-end" data-col="total_isd">$<?= number_format((float)($r['total_isd'] ?? 0), 2) ?></td>
                                <td class="text-end fw-bold" data-col="total_retenido">$<?= number_format((float)($r['total_retenido'] ?? 0), 2) ?></td>
                                <td class="text-center pe-3" data-col="origen"><?= $origenBadge ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'modal_retencion.php'; ?>

<?php
// Modal compartido de clientes: el botón «nuevo cliente» lo abre y el cliente creado
// queda seleccionado en la retención (evento 'clienteGuardado'). Faltaba el partial:
// clientes_modal.js ya se cargaba, pero sin el modal el botón no hacía nada.
include_once dirname(__DIR__) . '/clientes/modal_cliente.php';
?>

<script>
    window.RETV_rutaBase = '<?= $urlBase ?>';
    window.RETV_perm = <?= json_encode($perm) ?>;
    // Establecimientos del mismo RUC (null si el RUC tiene uno solo): botón y aviso de
    // reasignación del modal (ver CMG_ReasignarEst en components/reasignar_establecimiento_doc.js).
    window.RETV_REASIGNAR_EST = <?= json_encode($reasignarEst ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    // Estado inicial de ordenamiento (desde la preferencia persistida en el servidor)
    window.RETV_ordenCol = '<?= $ordenCol ?>';
    window.RETV_ordenDir = '<?= $ordenDir ?>';
</script>
<script src="<?= rtrim($base, '/') ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>" defer></script>
<script src="<?= rtrim($base, "/") ?>/js/modulos/asiento_contable_tab.js?v=<?= asset_ver('/js/modulos/asiento_contable_tab.js') ?>"></script>
<script src="<?= rtrim($base, "/") ?>/js/components/reasignar_establecimiento_doc.js?v=<?= asset_ver('/js/components/reasignar_establecimiento_doc.js') ?>" defer></script>
<script src="<?= rtrim($base, "/") ?>/js/modulos/retenciones_ventas.js?v=<?= asset_ver('/js/modulos/retenciones_ventas.js') ?>" defer></script>
