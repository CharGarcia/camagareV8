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
/** @var array $empresa */
/** @var array $formasPago */
/** @var array $tarifasIva */
/** @var array $unidades */
/** @var array $vistaConfig */

$base = BASE_URL;
$urlBase = $base . '/' . $rutaModulo;

$rows       = $rows ?? [];
$total      = $total ?? 0;
$page       = $page ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage ?? 20;
$ordenCol   = $ordenCol ?? 'fecha_emision';
$ordenDir   = $ordenDir ?? 'DESC';
$buscar     = $buscar ?? '';
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>

<style>
    .x-small { font-size: 0.75rem; }
    /* Estilos para el listado */
    .fv-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .fv-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .factura-row {
        cursor: pointer;
    }

    .factura-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }

    /* Fix para modales anidados (Cliente/Producto sobre Factura) */
    .modal-submodal {
        z-index: 1080 !important;
    }

    .modal-submodal-backdrop {
        z-index: 1075 !important;
    }

    /* Estilos para el Formulario en Modal */
    .modal-factura .modal-header {
        background-color: #f8f9fa;
        border-bottom: 1px solid #dee2e6;
    }

    .table-detalle th {
        font-size: 0.75rem;
        text-transform: uppercase;
        background-color: #f8f9fa;
    }

    .input-detalle {
        border: none;
        background: transparent;
        font-size: 0.9rem;
        padding: 4px 8px;
    }

    .input-detalle:focus {
        background: #fff;
        box-shadow: inset 0 0 0 1px #0d6efd;
        outline: none;
    }

    .row-detalle:hover {
        background-color: rgba(13, 110, 253, 0.03);
    }

    .remove-row {
        color: #dc3545;
        opacity: 0;
        transition: opacity 0.2s;
    }

    .row-detalle:hover .remove-row {
        opacity: 1;
    }

    .total-label {
        font-size: 0.8rem;
        color: #6c757d;
        font-weight: 600;
    }

    .total-value {
        font-size: 1.1rem;
        font-weight: 700;
        color: #212529;
    }

    .dropdown-productos,
    .dropdown-predictivo {
        z-index: 2000 !important;
    }

    /* Eliminado el diseño "Slim" agresivo para estandarizar con Proveedores y el resto del sistema */
    /* .modal-factura .form-control-sm, ... lo que sigue era demasiado pequeño */

    .modal-factura .modal-header {
        padding: 0.75rem 1rem;
    }

    .modal-factura .modal-body {
        padding: 0 !important;
    }

    /* Estilos base para mantener la estructura pero con el tamaño estándar de Proveedores */
    .modal-factura .nav-tabs .nav-link {
        font-size: 0.875rem;
    }

    .modal-factura label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #495057;
        margin-bottom: 3px !important;
    }

    /* Comentado para estandarizar con otros módulos */
    /* .modal-factura .nav-tabs-sm .nav-link {
        padding: 4px 10px;
        font-size: 0.75rem;
    } */
    .modal-factura .table-detalle th {
        font-size: 0.7rem !important;
        padding: 4px 8px !important;
    }

    .modal-factura .table-detalle td {
        padding: 0 !important;
        vertical-align: middle;
    }

    .modal-factura .input-detalle {
        height: 30px !important;
        font-size: 0.82rem !important;
        padding: 2px 8px !important;
    }

    .modal-factura .table-detalle .fv-ro-oculto {
        display: none !important;
    }

    .modal-factura .table-detalle .fv-ro-txt {
        display: block;
        padding: 2px 8px;
        font-size: 0.82rem;
        user-select: text;
        cursor: text;
    }

    .modal-factura .table-detalle .input-detalle.d-none + .fv-ro-txt {
        display: none;
    }

    .modal-factura .table-detalle .input-codigo {
        field-sizing: content;
        min-width: 100%;
        max-width: 320px;
    }

    .modal-factura .card-header {
        padding: 0.4rem 1rem !important;
    }

    .modal-factura .bg-light.p-3,
    .modal-factura .p-3 {
        padding: 0.75rem !important;
    }

    .modal-factura .p-2 {
        padding: 0.5rem !important;
    }

    .modal-factura hr {
        margin: 0.5rem 0;
    }

    .modal-factura .gap-2 {
        gap: 0.4rem !important;
    }

    .modal-factura .gap-3 {
        gap: 0.6rem !important;
    }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="fv-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-receipt me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirModalFactura()">
            <i class="bi bi-plus-lg"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar: texto libre sobre TODAS las columnas (sin sugerencias),
            // botón embudo que abre el modal de filtros y chips dentro de la caja.
            // Las claves (key) deben existir en los mapas de FacturaVentaRepository::getListado().
            $opcionesSerie    = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesVendedor = array_map(fn($x) => ['v' => (string) $x['id'], 'l' => $x['nombre']], $vendedoresFiltro ?? []);
            $opcionesUsuario  = array_map(fn($x) => ['v' => (string) $x['id'], 'l' => $x['nombre']], $usuariosFiltro ?? []);
            // Filtros clasificados en secciones (una pestaña cada una) para no tenerlos todos
            // amontonados. Cada sección llena filas completas de 12 columnas:
            //   Fecha:     [Año / Mes / Día 6][Fecha de emisión 6]
            //              [Fecha de autorización 6][Días de crédito 6]
            //   Estados:   [Estado SRI 4][Novedad SRI 4][Estado de pago 4]
            //              [Correo 4][Asiento contable 4][Ambiente 4]
            //   Documento: [Serie 4][Nº factura 4][Secuencial 4]
            //              [Origen 4][Guía de remisión 4][Placa 4]
            //              [Clave de acceso 6][Observaciones 6]
            //   Valores:   [Total 6][Saldo pendiente 6]
            //              [Subtotal 6][Descuento 6]
            //              [IVA 4][ICE 4][Propina 4]
            //   Cliente:   [Cliente 6][RUC / Cédula 6]
            //              [Vendedor 6][Usuario que registró 6]
            // «Año / Mes / Día» (tipo periodo) escribe en el mismo filtro `fecha` que el rango
            // de emisión: en el modal se llenan uno al otro.
            $tFecha = 'Fecha'; $tEst = 'Estados'; $tDoc = 'Documento'; $tVal = 'Valores'; $tCli = 'Cliente';
            $filtrosFacturas = [
                // Fecha
                ['tab' => $tFecha, 'key' => 'periodo_fecha', 'label' => 'Año / Mes / Día de emisión', 'icon' => 'bi-calendar3', 'type' => 'periodo', 'campo' => 'fecha', 'col' => 6],
                ['tab' => $tFecha, 'key' => 'fecha',   'label' => 'Fecha de emisión', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'col' => 6, 'atajos' => true],
                ['tab' => $tFecha, 'key' => 'fecha_autorizacion', 'label' => 'Fecha de autorización', 'icon' => 'bi-patch-check', 'type' => 'date_range', 'col' => 6],
                ['tab' => $tFecha, 'key' => 'dias_credito', 'label' => 'Días de crédito', 'icon' => 'bi-hourglass-split', 'type' => 'number_range', 'col' => 6],
                // Estados
                ['tab' => $tEst, 'key' => 'estado',  'label' => 'Estado SRI',       'icon' => 'bi-flag',     'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'autorizado', 'l' => 'Autorizado'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                // Aviso "Documentos con novedad del SRI" del navbar: último envío devuelto / no autorizado / con error.
                ['tab' => $tEst, 'key' => 'sri',     'label' => 'Novedad SRI',      'icon' => 'bi-exclamation-octagon', 'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'novedad', 'l' => 'Devuelto / no autorizado / con error'],
                ]],
                ['tab' => $tEst, 'key' => 'pago',    'label' => 'Estado de pago',   'icon' => 'bi-wallet2',  'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                    ['v' => 'abonada',   'l' => 'Abonada'],
                    ['v' => 'pagada',    'l' => 'Pagada'],
                    ['v' => 'favor',     'l' => 'Saldo a favor'],
                ]],
                ['tab' => $tEst, 'key' => 'correo',  'label' => 'Correo',           'icon' => 'bi-envelope', 'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'enviado',   'l' => 'Enviado'],
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                ]],
                ['tab' => $tEst, 'key' => 'asiento', 'label' => 'Asiento contable', 'icon' => 'bi-journal-check', 'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'si', 'l' => 'Con asiento'],
                    ['v' => 'no', 'l' => 'Sin asiento'],
                ]],
                ['tab' => $tEst, 'key' => 'ambiente', 'label' => 'Ambiente',        'icon' => 'bi-cloud',    'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => '1', 'l' => 'Pruebas'],
                    ['v' => '2', 'l' => 'Producción'],
                ]],
                // Documento
                ['tab' => $tDoc, 'key' => 'serie',      'label' => 'Serie',        'icon' => 'bi-upc-scan', 'type' => 'select', 'col' => 4, 'options' => $opcionesSerie],
                ['tab' => $tDoc, 'key' => 'numero',     'label' => 'Nº factura',   'icon' => 'bi-hash',     'type' => 'text',   'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tDoc, 'key' => 'secuencial', 'label' => 'Secuencial',   'icon' => 'bi-123',      'type' => 'text',   'col' => 4, 'placeholder' => 'Sin ceros'],
                ['tab' => $tDoc, 'key' => 'origen',     'label' => 'Origen',       'icon' => 'bi-signpost', 'type' => 'select', 'col' => 4, 'options' => [
                    ['v' => 'directa',    'l' => 'Directa'],
                    ['v' => 'proforma',   'l' => 'Desde proforma'],
                    ['v' => 'pedido',     'l' => 'Desde pedido'],
                    ['v' => 'pos',        'l' => 'POS / caja'],
                    ['v' => 'publicidad', 'l' => 'Cotización de publicidad'],
                ]],
                ['tab' => $tDoc, 'key' => 'guia',  'label' => 'Guía de remisión', 'icon' => 'bi-box-seam', 'type' => 'text', 'col' => 4],
                ['tab' => $tDoc, 'key' => 'placa', 'label' => 'Placa',            'icon' => 'bi-truck',    'type' => 'text', 'col' => 4],
                ['tab' => $tDoc, 'key' => 'clave', 'label' => 'Clave de acceso',  'icon' => 'bi-key',      'type' => 'text', 'col' => 6],
                ['tab' => $tDoc, 'key' => 'obs',   'label' => 'Observaciones',    'icon' => 'bi-chat-left-text', 'type' => 'text', 'col' => 6],
                // Valores
                ['tab' => $tVal, 'key' => 'monto',     'label' => 'Total',           'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'col' => 6],
                ['tab' => $tVal, 'key' => 'saldo',     'label' => 'Saldo pendiente', 'icon' => 'bi-wallet',          'type' => 'number_range', 'col' => 6],
                ['tab' => $tVal, 'key' => 'subtotal',  'label' => 'Subtotal',        'icon' => 'bi-receipt',         'type' => 'number_range', 'col' => 6],
                ['tab' => $tVal, 'key' => 'descuento', 'label' => 'Descuento',       'icon' => 'bi-tag',             'type' => 'number_range', 'col' => 6],
                ['tab' => $tVal, 'key' => 'iva',       'label' => 'IVA',             'icon' => 'bi-percent',         'type' => 'number_range', 'col' => 4],
                ['tab' => $tVal, 'key' => 'ice',       'label' => 'ICE',             'icon' => 'bi-percent',         'type' => 'number_range', 'col' => 4],
                ['tab' => $tVal, 'key' => 'propina',   'label' => 'Propina',         'icon' => 'bi-cash-coin',       'type' => 'number_range', 'col' => 4],
                // Cliente
                ['tab' => $tCli, 'key' => 'cliente',     'label' => 'Cliente',      'icon' => 'bi-person',       'type' => 'text',   'col' => 6],
                ['tab' => $tCli, 'key' => 'ruc',         'label' => 'RUC / Cédula', 'icon' => 'bi-card-text',    'type' => 'text',   'col' => 6],
                ['tab' => $tCli, 'key' => 'id_vendedor', 'label' => 'Vendedor',     'icon' => 'bi-person-badge', 'type' => 'select', 'col' => 6, 'options' => $opcionesVendedor],
                ['tab' => $tCli, 'key' => 'id_usuario',  'label' => 'Usuario que registró', 'icon' => 'bi-person-gear', 'type' => 'select', 'col' => 6, 'options' => $opcionesUsuario],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorFV"></div>
            <input type="hidden" id="buscarFactura" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        containerId: 'fmBuscadorFV',
                        hiddenInputId: 'buscarFactura',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de facturas',
                        inputWidth: 420,
                        extraId: 'fmExtraFV',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las facturas
                        // (productos, formas de pago e información adicional). Cada coincidencia
                        // dice a qué factura pertenece.
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de las facturas',
                            placeholder: 'Producto, código, lote, forma de pago, plazo, información adicional...',
                            columns: [
                                { key: 'origen',      label: 'Tipo' },
                                { key: 'tipo',        label: 'Código / Forma' },
                                { key: 'descripcion', label: 'Descripción' },
                                { key: 'extra',       label: 'Lote / NUP', class: 'font-monospace' },
                                { key: 'cantidad',    label: 'Cant.', align: 'end' },
                                { key: 'monto',       label: 'Valor', align: 'end' },
                                { key: 'numero',      label: 'Factura', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',       label: 'Fecha' },
                                { key: 'cliente',     label: 'Cliente' },
                                { key: 'estado',      label: 'Estado SRI' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                            onOpen: (row, fm) => {
                                fm.hide();
                                setTimeout(() => window.abrirModalFacturaVer({ dataset: { row: JSON.stringify({ id: row.id_venta }) } }), 350);
                            },
                        },
                        fields: <?= json_encode($filtrosFacturas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyFacturas',   // se atenúa mientras se busca
                        onApply: () => window.FV_fetchSearch && window.FV_fetchSearch(1),
                        // Filtros fijados por el usuario junto al buscador (pin en el modal o
                        // menú «Barra del buscador»). Sin preferencia guardada: solo la caja de
                        // texto, como siempre. Se guarda en __vista__.__filtros_fijados__.
                        estable: true,   // el modal no salta al cambiar de sección
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/factura_venta') ?>,
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraFV" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero'              => 'Nº Factura',
                    'fecha_emision'       => 'Fecha',
                    'cliente_nombre'      => 'Cliente',
                    'cliente_ruc'         => 'Identificación',
                    'total_sin_impuestos' => 'Subtotal',
                    'total_descuento'     => 'Descuento',
                    'iva'                 => 'IVA',
                    'total_ice'           => 'ICE',
                    'propina'             => 'Propina',
                    'importe_total'       => 'Total',
                    'saldo_pendiente'     => 'Saldo',
                    'vendedor_nombre'     => 'Vendedor',
                    'observaciones'       => 'Observaciones',
                    'usuario_nombre'      => 'Usuario',
                    'estado_correo'       => 'Estado correo',
                    'estado_pago'         => 'Estado pago',
                    'estado'              => 'Estado SRI',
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

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div class="cmg-paginador-con-selector d-inline-flex align-items-stretch">
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <?php if ($page <= 1): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-left"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.FV_cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <?php endif; ?>
                <?php if ($page >= $totalPages): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-right"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.FV_cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
                <?php endif; ?>
            </div>
            <?= \App\Helpers\PreferenciasHelper::renderSelectorPorPagina((int) $perPage, 'fvPorPagina', 'window.FV_cambiarPorPagina(this.value)') ?>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="fv-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="secuencial" data-col="numero">
                            Nº Factura <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="fecha_emision" data-col="fecha_emision">
                            Fecha <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="cliente_nombre" data-col="cliente_nombre">
                            Cliente <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="cliente_ruc" data-col="cliente_ruc">
                            Identificación <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="total_sin_impuestos" data-col="total_sin_impuestos">
                            Subtotal <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="total_descuento" data-col="total_descuento">
                            Descuento <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="iva" data-col="iva">
                            IVA <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="total_ice" data-col="total_ice">
                            ICE <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="propina" data-col="propina">
                            Propina <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="importe_total" data-col="importe_total">
                            Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="text-end" data-col="saldo_pendiente">Saldo</th>
                        <th class="sortable-header" role="button" data-sort="vendedor_nombre" data-col="vendedor_nombre">
                            Vendedor <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="observaciones" data-col="observaciones">
                            Observaciones <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="usuario_nombre" data-col="usuario_nombre">
                            Usuario <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="text-center sortable-header" role="button" data-sort="estado_correo" data-col="estado_correo">
                            Correo <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="text-center sortable-header" role="button" data-sort="estado_pago" data-col="estado_pago">
                            Pago <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                        <th class="text-center pe-3 sortable-header" role="button" data-sort="estado" data-col="estado">
                            Estado SRI <i class="bi bi-arrow-down-up small text-muted ms-1"></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="tbodyFacturas">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="17" class="text-center py-5 text-muted"><i class="bi bi-receipt fs-3 d-block mb-2"></i>No se encontraron facturas.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            // Factura eliminada (estado:eliminada, solo superadmin): fila para restaurar.
                            if (\App\controllers\modulos\FacturaVentaController::esFilaEliminada($r)) {
                                echo \App\controllers\modulos\FacturaVentaController::filaEliminadaHtml($r);
                                continue;
                            }
                            $estado = $r['estado'] ?? 'borrador';
                            $estadoClass = match ($estado) {
                                'aprobado', 'autorizado' => 'bg-success bg-opacity-10 text-success border-success',
                                'anulado'                => 'bg-danger bg-opacity-10 text-danger border-danger',
                                'borrador'               => 'bg-secondary bg-opacity-10 text-secondary border-secondary',
                                default                  => 'bg-primary bg-opacity-10 text-primary border-primary',
                            };
                            $estadoCorreo = $r['estado_correo'] ?? 'pendiente';
                            $correoClass  = $estadoCorreo === 'enviado'
                                ? 'bg-success bg-opacity-10 text-success border-success'
                                : 'bg-warning bg-opacity-10 text-warning border-warning';
                            $ivaCalc = max(0, (float)($r['importe_total'] ?? 0) - (float)($r['total_sin_impuestos'] ?? 0) - (float)($r['total_ice'] ?? 0) - (float)($r['propina'] ?? 0));
                            
                            $importeTotal = (float)($r['importe_total'] ?? 0);
                            $cobrado      = (float)($r['total_cobrado'] ?? 0);
                            $nc           = (float)($r['total_nc'] ?? 0);
                            $retencion    = (float)($r['total_retencion'] ?? 0);
                            $saldo        = max(0, $importeTotal - $cobrado - $nc - $retencion);
                            // Cobrada de más (p. ej. retención + NC por el total): saldo a favor del cliente.
                            $aFavor       = \App\controllers\modulos\FacturaVentaController::saldoAFavorFila($r);

                            if ($estado === 'anulado') {
                                $estadoPagoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>';
                            } elseif ($aFavor > 0) {
                                $estadoPagoBadge = \App\controllers\modulos\FacturaVentaController::badgeSaldoAFavor($aFavor);
                            } elseif (round($saldo, 2) <= 0) {
                                $estadoPagoBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Pagada</span>';
                            } elseif (($cobrado + $nc + $retencion) > 0) {
                                $estadoPagoBadge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Abonada</span>';
                            } else {
                                $estadoPagoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Pendiente</span>';
                            }
                            if ($estado !== 'anulado' && in_array($r['cheque_posfechado_pendiente'] ?? false, [true, 't', 'true', 1, '1'], true)) {
                                $estadoPagoBadge .= \App\controllers\modulos\FacturaVentaController::ICONO_CHEQUE_POSFECHADO;
                            }
                            $estadoPagoBadge .= \App\controllers\modulos\FacturaVentaController::iconoNotasCredito($r);
                            ?>
                            <tr class="factura-row" role="button" tabindex="0" data-row='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>' onclick="abrirModalFacturaVer(this)">
                                <td class="ps-3" data-col="numero"><code class="text-secondary"><?= htmlspecialchars(($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '')) ?></code></td>
                                <td data-col="fecha_emision"><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td class="fw-medium text-truncate" data-col="cliente_nombre" style="max-width:200px"><?= htmlspecialchars($r['cliente_nombre'] ?? '-') ?></td>
                                <td data-col="cliente_ruc"><small class="text-muted"><?= htmlspecialchars($r['cliente_ruc'] ?? '-') ?></small></td>
                                <td class="text-end" data-col="total_sin_impuestos">$<?= number_format((float)($r['total_sin_impuestos'] ?? 0), 2) ?></td>
                                <td class="text-end text-danger" data-col="total_descuento">$<?= number_format((float)($r['total_descuento'] ?? 0), 2) ?></td>
                                <td class="text-end" data-col="iva">$<?= number_format($ivaCalc, 2) ?></td>
                                <td class="text-end" data-col="total_ice">$<?= number_format((float)($r['total_ice'] ?? 0), 2) ?></td>
                                <td class="text-end" data-col="propina">$<?= number_format((float)($r['propina'] ?? 0), 2) ?></td>
                                <td class="text-end fw-bold" data-col="importe_total">$<?= number_format((float)($r['importe_total'] ?? 0), 2) ?></td>
                                <?php $saldoMostrar = $estado === 'anulado' ? 0.0 : $saldo; ?>
                                <?php if ($aFavor > 0): ?>
                                <td class="text-end fw-bold text-primary" data-col="saldo_pendiente" title="Saldo a favor del cliente">-$<?= number_format($aFavor, 2) ?></td>
                                <?php else: ?>
                                <td class="text-end fw-bold <?= round($saldoMostrar, 2) > 0 ? 'text-danger' : 'text-success' ?>" data-col="saldo_pendiente">$<?= number_format($saldoMostrar, 2) ?></td>
                                <?php endif; ?>
                                <td data-col="vendedor_nombre"><?= htmlspecialchars($r['vendedor_nombre'] ?? '-') ?></td>
                                <td data-col="observaciones" class="text-truncate" style="max-width:180px"><?= htmlspecialchars($r['observaciones'] ?? '') ?></td>
                                <td data-col="usuario_nombre"><?= htmlspecialchars($r['usuario_nombre'] ?? '-') ?></td>
                                <td class="text-center" data-col="estado_correo">
                                    <span class="badge <?= $correoClass ?> border border-opacity-25"><?= ucfirst($estadoCorreo) ?></span>
                                </td>
                                <td class="text-center" data-col="estado_pago"><?= $estadoPagoBadge ?></td>
                                <td class="text-center pe-3" data-col="estado">
                                    <span class="badge <?= $estadoClass ?> border border-opacity-25"><?= ucfirst($estado) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal para nueva factura (XL) -->
<div class="modal fade modal-factura" id="modalNuevaFactura" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-receipt-cutoff me-2"></i>Nueva factura de venta</h5>
                <span id="fv-badge-estado-modal" class="badge d-none ms-2" style="font-size:0.72rem;vertical-align:middle;"></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-0 position-relative">
                <!-- Loader mientras carga la información completa de la factura vía AJAX -->
                <div id="fv-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Cargando información de la factura...</div>
                </div>
                <!-- Aviso: otro usuario está editando/eliminando esta factura ahora mismo -->
                <div id="aviso-bloqueo-factura" class="alert alert-warning d-flex align-items-center gap-2 mb-0 rounded-0 d-none" role="alert">
                    <i class="bi bi-lock-fill"></i>
                    <span id="aviso-bloqueo-factura-texto"></span>
                </div>
                <form id="formFacturaModal">
                    <!-- Barra de Acciones Superior -->
                    <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                        <button id="m-btn-sri" type="button" class="btn btn-outline-primary btn-sm" onclick="enviarAlSri()"><i class="bi bi-cloud-arrow-up me-1"></i>Enviar al SRI</button>
                        <button id="m-btn-duplicar" type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="duplicarFactura()" title="Duplicar"><i class="bi bi-copy"></i></button>
                        <?php if (!empty($permRecibo['ver'])): ?>
                        <button id="m-btn-recibo" type="button" class="btn btn-outline-secondary btn-sm" onclick="generarReciboVenta()" title="Generar recibo de venta"><i class="bi bi-receipt me-1"></i>Recibo</button>
                        <?php endif; ?>
                        <div class="vr mx-1"></div>
                        <button id="m-btn-pdf" type="button" class="btn btn-outline-danger btn-sm px-2" onclick="exportarPdf()" title="Exportar PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                        <button id="m-btn-xml" type="button" class="btn btn-outline-success btn-sm px-2" onclick="exportarXml()" title="Exportar XML"><i class="bi bi-file-earmark-code"></i></button>
                        <button id="m-btn-excel" type="button" class="btn btn-outline-success btn-sm px-2" onclick="exportarExcel()" title="Exportar Excel"><i class="bi bi-file-earmark-excel"></i></button>
                        <button id="m-btn-correo" type="button" class="btn btn-outline-info btn-sm px-2" onclick="enviarPorCorreo()" title="Enviar por correo"><i class="bi bi-envelope"></i></button>
                        <button id="m-btn-whatsapp" type="button" class="btn btn-outline-success btn-sm px-2" onclick="FV_abrirModalWhatsapp()" title="Enviar por WhatsApp"><i class="bi bi-whatsapp"></i></button>
                        <button id="m-btn-ticket" type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="imprimirTicket()" title="Imprimir ticket / tirilla"><i class="bi bi-receipt"></i></button>
                        <button id="btnAnularFacturaModal" type="button" class="btn btn-outline-warning btn-sm d-none" title="Anular Factura"><i class="bi bi-slash-circle me-1"></i>Anular</button>
                        <?php if (!empty($permClientes['crear']) || !empty($permProductos['crear'])): ?>
                        <div class="vr mx-1"></div>
                        <?php endif; ?>
                        <?php if (!empty($permClientes['crear'])): ?>
                        <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="abrirModalClienteCrear()" title="Registrar nuevo cliente"><i class="bi bi-person-plus fs-6"></i></button>
                        <?php endif; ?>
                        <?php if (!empty($permProductos['crear'])): ?>
                        <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="abrirModalProductoCrear()" title="Registrar nuevo producto"><i class="bi bi-box-seam fs-6"></i></button>
                        <?php endif; ?>
                    </div>

                    <!-- Pestañas -->
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsFacturaVenta" role="tablist">
                            <li class="nav-item"><a class="nav-link active py-2 small" id="tab-fv-venta-btn" data-bs-toggle="tab" href="#m-tab-detalle" role="tab" style="white-space: nowrap;"><i class="bi bi-receipt me-1"></i> Factura de venta</a></li>
                            <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-asiento-btn" data-bs-toggle="tab" href="#m-tab-contable" role="tab" style="white-space: nowrap;"><i class="bi bi-calculator me-1"></i> Asiento contable</a></li>
                            <?php endif; ?>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-pagos-btn" data-bs-toggle="tab" href="#m-tab-pagos-historial" role="tab" style="white-space: nowrap;"><i class="bi bi-cash-coin me-1"></i> Pagos</a></li>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-retenciones-btn" data-bs-toggle="tab" href="#m-tab-retenciones" role="tab" style="white-space: nowrap;"><i class="bi bi-percent me-1"></i> Retenciones</a></li>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-notas-btn" data-bs-toggle="tab" href="#m-tab-notas" role="tab" style="white-space: nowrap;"><i class="bi bi-file-earmark-minus me-1"></i> Notas de crédito</a></li>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-notas-debito-btn" data-bs-toggle="tab" href="#m-tab-notas-debito" role="tab" style="white-space: nowrap;"><i class="bi bi-file-earmark-plus me-1"></i> Notas de débito</a></li>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-guias-btn" data-bs-toggle="tab" href="#m-tab-guias" role="tab" style="white-space: nowrap;"><i class="bi bi-truck me-1"></i> Guías de remisión</a></li>
                            <li class="nav-item"><a class="nav-link py-2 small" id="tab-fv-sri-btn" data-bs-toggle="tab" href="#m-tab-respuestas-sri" role="tab" style="white-space: nowrap;"><i class="bi bi-cloud-check me-1"></i> SRI</a></li>
                            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                            <?= \App\Helpers\InformacionRegistro::boton('fv', 'py-2 small') ?>
                        </ul>
                        <div class="ms-auto pb-1">
                            <?php
                            $pestanasConfig = [
                                'tab-fv-pagos-btn' => 'Pagos',
                                'tab-fv-retenciones-btn' => 'Retenciones',
                                'tab-fv-notas-btn' => 'Notas de crédito',
                                'tab-fv-guias-btn' => 'Guías de remisión',
                                'tab-fv-sri-btn' => 'SRI'
                            ];
                            // La pestaña del asiento solo es configurable si el usuario la ve.
                            if (\App\Helpers\AsientoPestana::puedeVer()) {
                                $pestanasConfig = ['tab-fv-asiento-btn' => 'Asiento contable'] + $pestanasConfig;
                            }
                            $pestanasConfig += \App\Helpers\InformacionRegistro::pestanaConfigurable('fv');
                            echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfig, $vistaConfig ?? [], 'modulos/factura-venta');
                            ?>
                        </div>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top">
                        <div class="tab-pane fade show active" id="m-tab-detalle" role="tabpanel">
                            <!-- Cabecera de Facturación Optimizada -->
                            <div class="p-3 bg-white border-bottom">
                                <div class="row g-2">
                                    <div class="col-12">
                                        <div class="row g-2 align-items-end">
                                            <!-- 1. Fecha -->
                                            <div class="col-md-2">
                                                <label class="x-small fw-bold text-muted mb-1">Fecha</label>
                                                <input type="date" class="form-control form-control-sm border-primary border-opacity-10 py-0" style="height: 31px;" name="fecha_emision" value="<?= date('Y-m-d') ?>">
                                            </div>
                                            <!-- 2. Serie Unificada -->
                                            <div class="col-md-2">
                                                <label class="x-small fw-bold text-muted mb-1">
                                                    Serie <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'm-select-puntos', 'id_punto_emision') ?>
                                                </label>
                                                <select class="form-select form-select-sm border-primary border-opacity-25" name="id_punto_emision" id="m-select-puntos" onchange="syncSerie(this.value)" style="height: 31px;">
                                                    <?php foreach ($puntos as $p): ?>
                                                        <option value="<?= $p['id'] ?>"
                                                            data-est="<?= $p['id_establecimiento'] ?>"
                                                            data-cod-est="<?= htmlspecialchars($p['cod_establecimiento']) ?>"
                                                            data-cod-punto="<?= htmlspecialchars($p['codigo_punto']) ?>">
                                                            <?= $p['cod_establecimiento'] ?>-<?= $p['codigo_punto'] ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="id_establecimiento" id="m-id-establecimiento">
                                            </div>
                                            <!-- 3. Secuencial -->
                                            <div class="col-md-2">
                                                <label class="x-small fw-bold text-muted mb-1">Secuencial</label>
                                                <input type="text" class="form-control form-control-sm border-primary border-opacity-25 text-center text-dark py-0 bg-light" style="height: 31px;" name="secuencial" id="m-input-secuencial" placeholder="000000001" maxlength="9" readonly>
                                            </div>
                                            <?php
                                                // Anchos dinámicos de los últimos 6 de las 12 columnas (Fecha+Serie+Secuencial
                                                // ya ocuparon 6): se reparten entre Placa, Bodega y Vendedor según cuáles
                                                // estén visibles. Sin Placa, el reparto es idéntico al de siempre
                                                // (Bodega 3 / Vendedor 3, o Vendedor 6 si tampoco hay Bodega).
                                                $mostrarBodega = (($empresa['facturacion_inventario'] ?? 'true') === 'true' || ($empresa['facturacion_inventario'] ?? 'true') === true);
                                                $mostrarPlaca  = (($empresa['factura_operadora_transporte'] ?? 'false') === 'true' || ($empresa['factura_operadora_transporte'] ?? false) === true);
                                                $colPlaca      = $mostrarPlaca ? 2 : 0;
                                                $colBodega     = $mostrarBodega ? ($mostrarPlaca ? 2 : 3) : 0;
                                                $colVendedor   = 6 - $colPlaca - $colBodega;
                                            ?>
                                            <!-- 4. Placa del vehículo (operadoras de transporte — Ficha SRI v2.34, Anexo 25,
                                                 Tabla 33): máscara 3 letras + 3-4 números (ABC1234; motos ABC123, se rellena
                                                 con 0 al guardar). -->
                                            <?php if ($mostrarPlaca): ?>
                                            <div class="col-md-<?= $colPlaca ?>">
                                                <label class="x-small fw-bold text-muted mb-1">Placa <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm border-primary border-opacity-10 text-uppercase" name="placa" id="m-input-placa"
                                                       style="height: 31px;" maxlength="7" placeholder="ABC1234" autocomplete="off"
                                                       pattern="[A-Za-z]{3}[0-9]{3,4}" title="3 letras seguidas de 3 o 4 números (ej. ABC1234)"
                                                       oninput="fvMaskPlaca(this)" onblur="fvNormalizarPlaca(this)">
                                            </div>
                                            <?php endif; ?>
                                            <!-- 5. Bodega -->
                                            <?php if ($mostrarBodega): ?>
                                                <div class="col-md-<?= $colBodega ?>">
                                                    <label class="x-small fw-bold text-muted mb-1">
                                                        Bodega <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'm-select-bodega', 'id_bodega') ?>
                                                    </label>
                                                    <select class="form-select form-select-sm border-primary border-opacity-10" name="id_bodega" id="m-select-bodega" style="height: 31px;">
                                                        <?php foreach ($bodegas as $b): ?>
                                                            <option value="<?= $b['id'] ?>" <?= !empty($b['es_default']) ? 'selected' : '' ?>><?= htmlspecialchars($b['nombre']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            <?php endif; ?>
                                            <!-- 6. Vendedor -->
                                            <div class="col-md-<?= $colVendedor ?>">
                                                <label class="x-small fw-bold text-muted mb-1">
                                                    Vendedor <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'm-select-vendedor', 'id_vendedor') ?>
                                                </label>
                                                <select class="form-select form-select-sm border-primary border-opacity-10" name="id_vendedor" id="m-select-vendedor" style="height: 31px;" onchange="actualizarInfoVendedor(this)">
                                                    <option value="">Seleccione...</option>
                                                    <?php foreach ($vendedores as $v): ?>
                                                        <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['nombre']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Fila 2: Cliente con Diseño Compacto -->
                                    <div class="col-12 mt-2">
                                        <div class="p-2 border rounded-3 bg-light bg-opacity-10">
                                            <div class="row g-2 align-items-center">
                                                <div class="col-md-12 position-relative">
                                                    <div class="input-group input-group-sm flex-grow-1 elevation-1 rounded-pill overflow-hidden border">
                                                        <span class="input-group-text bg-white border-0 text-primary"><i class="bi bi-search"></i></span>
                                                        <input type="text" class="form-control border-0 px-1" id="m-search-cliente" placeholder="Buscar cliente por RUC o Razón Social..." autocomplete="off">
                                                        <input type="hidden" name="id_cliente" id="m-id-cliente">
                                                        <input type="hidden" id="m-tipo-id-cliente">
                                                        <input type="hidden" id="m-nombre-tipo-id-cliente">
                                                        <?php /* Cliente por defecto del usuario (favorito por usuario y empresa,
                                                                 campo id_cliente). No usa .btn-favorito: aplicarFavoritosModal()
                                                                 solo sabe poner el valor en un <select>; el cliente se coloca con
                                                                 seleccionarCliente() (ver fvAplicarClienteFavorito). */ ?>
                                                        <span class="input-group-text bg-white border-0 px-2">
                                                            <i id="fv-fav-cliente" class="bi bi-star text-muted cursor-pointer"
                                                               title="Cliente por defecto: márquelo con la estrella y aparecerá en cada factura nueva"></i>
                                                        </span>
                                                    </div>
                                                    <div id="m-dropdown-clientes" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index: 1050; width: 100%; max-height: 250px; overflow-y: auto; right: 0px; top: 35px;"></div>
                                                </div>

                                                <div class="col-12 px-3 mt-1 d-none" id="m-info-cliente">
                                                    <?php /* .cmg-info-tercero (app.css): un solo renglón; dirección y correo se
                                                             recortan con «…» y el texto completo sale al pasar el mouse (app.js).
                                                             Los <span> conservan el texto íntegro: otras funciones lo leen. */ ?>
                                                    <div class="cmg-info-tercero">
                                                        <span class="border-end pe-2 fw-bold text-dark" id="m-lbl-cliente-ruc"></span>
                                                        <span class="border-end pe-2 d-none" id="m-lbl-cliente-tipo-id" title="Tipo de identificación"></span>
                                                        <div class="cmg-info-tercero__dir">
                                                            <i class="bi bi-geo-alt me-1"></i><span id="m-lbl-cliente-direccion"></span>
                                                        </div>
                                                        <div class="border-start ps-2">
                                                            <i class="bi bi-telephone me-1"></i><span id="m-lbl-cliente-telefono"></span>
                                                        </div>
                                                        <div class="cmg-info-tercero__correo border-start ps-2">
                                                            <i class="bi bi-envelope me-1"></i><span id="m-lbl-cliente-correo"></span>
                                                        </div>
                                                        <?php if (!empty($permClientes['actualizar'])): ?>
                                                        <button type="button" id="m-btn-editar-cliente" class="btn btn-link btn-sm p-0 ms-auto d-none" style="font-size:0.72rem; text-decoration:none; text-transform:none;" onclick="editarDatosCliente()" title="Editar datos del cliente">
                                                            <i class="bi bi-pencil-square me-1"></i>Editar
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <!-- Observaciones Internas (Movido desde pestaña información) -->
                                                <div class="col-12 mt-2">
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text bg-white border-primary border-opacity-10 text-muted" style="font-size: 0.7rem;"><i class="bi bi-sticky me-1"></i>Observaciones</span>
                                                        <textarea class="form-control border-primary border-opacity-10" name="observaciones" id="m-input-observaciones" rows="1" placeholder="Ej: Notas internas para el equipo..." style="font-size: 0.75rem; min-height: 31px;"></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Contenedor del Detalle de Productos -->
                            <div class="p-3">
                                <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                                    <div class="table-responsive" style="max-height: 350px;">
                                        <table class="table table-sm table-detalle mb-0 text-nowrap" id="m-tabla-detalle">
                                            <thead>
                                                <tr class="table-light border-bottom">
                                                    <th class="ps-3 py-2 small fw-bold text-muted" data-det-col="codigo" style="width: 9%;">Código</th>
                                                    <th class="py-2 small fw-bold text-muted" data-det-col="descripcion" style="width: 26%;">Descripción</th>
                                                    <?php $fvColAdicional = (($empresa['mostrar_columna_adicional_factura'] ?? true) === 'true' || ($empresa['mostrar_columna_adicional_factura'] ?? true) === true); ?>
                                                    <th class="py-2 small fw-bold text-muted col-adicional<?= $fvColAdicional ? '' : ' d-none' ?>" data-det-col="adicional" style="width: 12%;">Adicional</th>
                                                    <th class="py-2 small fw-bold text-muted col-medida-header col-medida d-none" style="width: 8%;">Medida</th>
                                                    <th class="py-2 small fw-bold text-muted text-center" style="width: 6%;">Cant.</th>
                                                    <th class="py-2 small fw-bold text-muted col-lista-precios d-none" style="width: 12%;">Precios</th>
                                                    <th class="py-2 small fw-bold text-muted text-end" style="width: 8%;">P. Sin Imp.</th>
                                                    <th class="py-2 small fw-bold text-muted text-end" style="width: 8%;">P. Con Imp.</th>
                                                    <th class="py-2 small fw-bold text-muted text-center" style="width: 10%; min-width: 160px;">Desc.</th>
                                                    <?php if (!empty($empresa['obligatorio_lotes']) && ($empresa['obligatorio_lotes'] === 'true' || $empresa['obligatorio_lotes'] === true)): ?>
                                                        <th class="py-2 small fw-bold text-muted text-center" style="width:8%;">Lote</th>
                                                    <?php endif; ?>
                                                    <?php if (!empty($empresa['obligatorio_caducidad']) && ($empresa['obligatorio_caducidad'] === 'true' || $empresa['obligatorio_caducidad'] === true)): ?>
                                                        <th class="py-2 small fw-bold text-muted text-center" style="width:9%;">Caducidad</th>
                                                    <?php endif; ?>
                                                    <?php if (!empty($empresa['obligatorio_nup']) && ($empresa['obligatorio_nup'] === 'true' || $empresa['obligatorio_nup'] === true)): ?>
                                                        <th class="py-2 small fw-bold text-muted text-center" style="width:9%;">NUP / Serial</th>
                                                    <?php endif; ?>
                                                    <th class="py-2 small fw-bold text-muted text-center" style="width: 7%;">Iva</th>
                                                    <th class="py-2 small fw-bold text-muted text-end pe-4" style="width: 78px; min-width: 78px;">Subtotal</th>
                                                    <th style="width: 40px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="m-tbodyDetalle"></tbody>
                                        </table>
                                    </div>
                                    <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="agregarFila()">
                                            <i class="bi bi-plus-circle me-1"></i> Agregar línea
                                        </button>
                                        <div class="small fw-bold text-muted pe-3">
                                            Items: <span id="m-count-items">0</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Pie de Factura: Pestañas secundarias y Totales -->
                            <div class="p-3 border-top bg-light">
                                <div class="row g-3">
                                    <!-- Izquierda: Pestañas secundarias -->
                                    <div class="col-md-8">
                                        <ul class="nav nav-tabs nav-tabs-sm mb-2" id="m-subtabs-factura" role="tablist">
                                            <li class="nav-item">
                                                <button class="nav-link active py-1 small" data-bs-toggle="tab" data-bs-target="#m-subtab-info" type="button">Info. Adicional</button>
                                            </li>
                                            <li class="nav-item">
                                                <button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#m-subtab-pagos" type="button">Formas de pago SRI</button>
                                            </li>
                                            <li class="nav-item">
                                                <button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#m-subtab-sri" type="button">Crédito</button>
                                            </li>
                                        </ul>
                                        <div class="tab-content bg-white border p-2 rounded-bottom" style="min-height: 120px;">
                                            <!-- Info Adicional -->
                                            <div class="tab-pane fade show active" id="m-subtab-info" role="tabpanel">
                                                <div class="border rounded-2 overflow-hidden bg-white mt-1">
                                                    <div class="table-responsive" style="max-height: 200px;">
                                                        <table class="table table-sm mb-0">
                                                            <thead class="table-light">
                                                                <tr>
                                                                    <th class="ps-2 py-0 small fw-bold text-muted" style="width: 40%;">Concepto</th>
                                                                    <th class="py-0 small fw-bold text-muted" style="width: 50%;">Detalle</th>
                                                                    <th class="py-0" style="width: 10%;"></th>
                                                                </tr>
                                                            </thead>
                                                            <?php $rucProveedorSri = \App\Helpers\SriProveedorHelper::rucProveedor(); ?>
                                                            <?php if ($rucProveedorSri !== ''): ?>
                                                            <!-- Campo normativo fijo (Res. NAC-DGERCGC26-00000027 / Ficha v2.34 Anexo 26):
                                                                 lo agrega el sistema al CREAR el documento (FacturaVentaService::crear);
                                                                 esta fila es solo la vista previa para una factura NUEVA — se oculta al
                                                                 editar una factura ya existente porque esa, si es anterior a hoy, no lo tiene. -->
                                                            <tbody id="m-tbody-ruc-proveedor-preview">
                                                                <tr class="table-light">
                                                                    <td class="ps-2 p-0 align-middle">
                                                                        <span class="small text-muted fst-italic"><i class="bi bi-lock-fill me-1" style="font-size:0.65rem;"></i><?= htmlspecialchars(\App\Helpers\SriProveedorHelper::CAMPO_NOMBRE) ?></span>
                                                                    </td>
                                                                    <td class="p-0 align-middle">
                                                                        <span class="small text-muted fst-italic"><?= htmlspecialchars($rucProveedorSri) ?></span>
                                                                    </td>
                                                                    <td class="p-0 align-middle text-center">
                                                                        <i class="bi bi-shield-check text-success" style="font-size:0.75rem;" title="Campo obligatorio del SRI: lo agrega el sistema automáticamente en el XML y el PDF"></i>
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                            <?php endif; ?>
                                                            <tbody id="m-tbody-info-adicional"></tbody>
                                                        </table>
                                                    </div>
                                                    <div class="p-1 border-top bg-light">
                                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold ms-2" onclick="agregarInfoAdicional()">
                                                            <i class="bi bi-plus-circle me-1"></i> Agregar línea
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Formas de Pago -->
                                            <div class="tab-pane fade" id="m-subtab-pagos" role="tabpanel">
                                                <div id="m-container-pagos">
                                                    <div class="row g-2 align-items-center mb-1 row-pago">
                                                        <div class="col-7">
                                                            <div class="d-flex align-items-center gap-1">
                                                                <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'm-select-pago-sri', 'id_forma_pago_sri') ?>
                                                                <select class="form-select form-select-sm border-0 bg-light" name="f_pago_id[]" id="m-select-pago-sri">
                                                                    <option value="" data-id="">-- Seleccione forma de pago --</option>
                                                                    <?php foreach ($formasPago as $fp): ?>
                                                                        <option value="<?= $fp['codigo'] ?>" data-id="<?= $fp['id'] ?>"><?= htmlspecialchars($fp['nombre']) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="col-4">
                                                            <input type="number" class="form-control form-control-sm text-end border-0 bg-light fw-bold" name="f_pago_valor[]" step="0.01" value="0.00">
                                                        </div>
                                                        <div class="col-1 text-center">
                                                            <span></span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-link btn-xs p-0 text-decoration-none small mt-1" onclick="agregarFormaPago()"><i class="bi bi-plus-circle me-1"></i>Añadir pago</button>
                                            </div>
                                            <!-- Crédito SRI -->
                                            <div class="tab-pane fade" id="m-subtab-sri" role="tabpanel">
                                                <div class="p-2">
                                                    <div class="row g-2">
                                                        <div class="col-md-6">
                                                            <label class="x-small text-muted mb-1">Días de crédito</label>
                                                            <input type="number" class="form-control form-control-sm" name="sri_dias_credito" id="m-input-dias-credito" min="0" max="<?= \App\Helpers\PlazoCredito::MAX_DIAS ?>" title="Máximo <?= \App\Helpers\PlazoCredito::MAX_DIAS ?> días (10 años)" value="0">
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="x-small text-muted mb-1">Plazo</label>
                                                            <select class="form-select form-select-sm" name="sri_plazo">
                                                                <option value="dias">Días</option>
                                                                <option value="meses">Meses</option>
                                                                <option value="anios">Años</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Derecha: Totales Verticales -->
                                    <div class="col-md-4">
                                        <div class="bg-white border rounded p-2 shadow-sm" style="font-size:0.75rem;">

                                            <!-- Subtotal General (neto: suma de los subtotales de línea) -->
                                            <div class="d-flex justify-content-between align-items-center mb-1 fw-bold border-bottom pb-1">
                                                <span class="text-muted">Subtotal</span>
                                                <span id="m-lbl-subtotal">0.00</span>
                                            </div>

                                            <!-- Subtotales agrupados por tarifa IVA -->
                                            <div id="m-lbl-subtotales-iva" class="mb-1"></div>

                                            <!-- Total Descuento (informativo: ya está restado dentro del Subtotal de arriba).
                                                 En borrador, el enlace abre el descuento de toda la factura, que se reparte línea por línea. -->
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="text-muted">(-) <a href="#" id="m-link-descuento-global" class="text-decoration-none" onclick="abrirModalDescuentoGlobal(); return false;" title="Aplicar un descuento a toda la factura (se reparte en cada línea)">Descuento <i class="bi bi-pencil-square small"></i></a><span id="m-txt-descuento-global" class="d-none">Descuento</span></span>
                                                <span class="fw-bold text-dark"><small id="m-lbl-descuento-pct" class="text-muted fw-normal me-1 cmg-pct-desc" title="Porcentaje sobre el subtotal antes del descuento"></small><span id="m-lbl-descuento">0.00</span></span>
                                            </div>

                                            <!-- IVA agrupado por tarifa (solo los > 0) -->
                                            <div id="m-lbl-ivas-grupo" class="mb-1"></div>

                                            <!-- ICE (solo si hay) -->
                                            <div id="m-lbl-ice-row" class="d-flex justify-content-between align-items-center mb-1 d-none">
                                                <span class="text-muted">(+) ICE</span>
                                                <span class="fw-bold text-dark" id="m-lbl-ice">0.00</span>
                                            </div>

                                            <!-- Propina -->
                                            <div class="d-flex justify-content-between align-items-center mb-1 <?= (isset($empresa['mostrar_propina_factura']) && ($empresa['mostrar_propina_factura'] === 'true' || $empresa['mostrar_propina_factura'] === true)) ? '' : 'd-none' ?>">
                                                <span class="text-muted">(+) Propina</span>
                                                <div style="width:90px;">
                                                    <input type="number" id="m-input-propina" class="form-control form-control-sm text-end border-0 bg-light fw-bold p-1"
                                                        value="0.00" min="0" step="0.01" oninput="calcTotales()">
                                                </div>
                                            </div>

                                            <hr class="my-1 opacity-25">

                                            <!-- Total Factura -->
                                            <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                                                <span class="fw-bold text-dark" style="font-size:0.8rem;">TOTAL</span>
                                                <span class="fw-bold text-dark" style="font-size:1rem;" id="m-lbl-total">0.00</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pestaña: Información (solo lectura; el id sale de FV_ID_ACTIVO) -->
                        <?= \App\Helpers\InformacionRegistro::panel('fv', 'modulos/factura-venta', 'fn:FV_idRegistroInformacion') ?>

                        <!-- Pestaña: Asiento Contable -->
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                        <div class="tab-pane fade p-3" id="m-tab-contable" role="tabpanel">
                            <?php $prefijo = 'fv'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Pestaña: Pagos / Cobros -->
                        <div class="tab-pane fade" id="m-tab-pagos-historial" role="tabpanel">
                            <div class="p-3">
                                <!-- Resumen -->
                                <div class="row g-2 mb-3">
                                    <div class="col">
                                        <div class="border rounded-3 p-2 bg-white text-center shadow-sm border-secondary-subtle">
                                            <div class="text-muted mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;">Total Factura</div>
                                            <div class="fw-bold text-dark mb-0" style="font-size: 1.1rem;">$ <span id="fvPagoTotalFactura">0.00</span></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded-3 p-2 bg-success bg-opacity-10 border-success border-opacity-25 text-center shadow-sm">
                                            <div class="text-success mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;">Total Cobrado</div>
                                            <div class="fw-bold text-success mb-0" style="font-size: 1.1rem;">$ <span id="fvPagoTotalCobrado">0.00</span></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded-3 p-2 bg-warning bg-opacity-10 border-warning border-opacity-25 text-center shadow-sm">
                                            <div class="text-warning mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;">Retenciones</div>
                                            <div class="fw-bold text-warning mb-0" style="font-size: 1.1rem;">$ <span id="fvPagoTotalRetenciones">0.00</span></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded-3 p-2 bg-info bg-opacity-10 border-info border-opacity-25 text-center shadow-sm">
                                            <div class="text-info mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;">Notas de Crédito</div>
                                            <div class="fw-bold text-info mb-0" style="font-size: 1.1rem;">$ <span id="fvPagoTotalNC">0.00</span></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded-3 p-2 bg-dark bg-opacity-10 border-dark border-opacity-25 text-center shadow-sm">
                                            <div class="text-dark mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;">Notas de Débito</div>
                                            <div class="fw-bold text-dark mb-0" style="font-size: 1.1rem;">$ <span id="fvPagoTotalND">0.00</span></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <!-- Pasa a «Saldo a favor» (azul) cuando cobros + retenciones + NC superan el total: ver _fvSetTarjetas() -->
                                        <div class="border rounded-3 p-2 bg-danger bg-opacity-10 border-danger border-opacity-25 text-center shadow-sm" id="fvPagoSaldoCard">
                                            <div class="text-danger mb-0 fw-semibold text-nowrap" style="font-size: 0.72rem;" id="fvPagoSaldoLabel">Saldo Pendiente</div>
                                            <div class="fw-bold text-danger mb-0" style="font-size: 1.1rem;" id="fvPagoSaldoValor">$ <span id="fvPagoSaldoPendiente">0.00</span></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <!-- Izquierda: Historial -->
                                    <div class="col-md-7">
                                        <div class="card border border-secondary-subtle shadow-sm rounded-3 overflow-hidden mb-3">
                                            <div class="card-header bg-light py-2 d-flex align-items-center border-bottom border-secondary-subtle">
                                                <h6 class="card-title mb-0 fw-bold text-secondary" style="font-size: 0.85rem;"><i class="bi bi-list-ul me-2"></i>Historial de Cobros (Ingresos)</h6>
                                            </div>
                                            <div class="card-body p-0">
                                                <div class="table-responsive" style="max-height: 320px; min-height: 150px;">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light text-muted sticky-top border-bottom" style="font-size: 0.75rem;">
                                                            <tr>
                                                                <th class="ps-3">Fecha</th>
                                                                <th>Nº Ingreso</th>
                                                                <th>Concepto / Forma</th>
                                                                <th class="text-end">Monto</th>
                                                                <th class="text-center pe-3" style="width: 40px;"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="fvPagoTbodyHistorial" class="small" style="font-size: 0.8rem;">
                                                            <tr>
                                                                <td colspan="5" class="text-center py-4 text-muted"><i class="spinner-border spinner-border-sm me-2"></i>Cargando historial...</td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Pagos con tarjeta (Payphone) -->
                                        <div class="card border border-success border-opacity-25 shadow-sm rounded-3 overflow-hidden d-none" id="fvPagoTarjetaHistorialCard">
                                            <div class="card-header bg-success bg-opacity-10 py-2 border-bottom border-success border-opacity-25">
                                                <h6 class="card-title mb-0 fw-bold text-success" style="font-size: 0.85rem;"><i class="bi bi-credit-card me-2"></i>Pagos con tarjeta</h6>
                                            </div>
                                            <div class="card-body p-0">
                                                <table class="table table-hover align-middle mb-0" style="font-size:0.78rem;">
                                                    <thead class="table-light text-muted border-bottom">
                                                        <tr>
                                                            <th class="ps-3">Fecha</th>
                                                            <th>Estado</th>
                                                            <th>Autorización</th>
                                                            <th class="text-end">Monto</th>
                                                            <th class="text-center pe-3">Acción</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="fvPagoTarjetaTbody"></tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- Pagos con Nuvei -->
                                        <div class="card border border-primary border-opacity-25 shadow-sm rounded-3 overflow-hidden d-none mt-2" id="fvPagoNuveiHistorialCard">
                                            <div class="card-header bg-primary bg-opacity-10 py-2 border-bottom border-primary border-opacity-25">
                                                <h6 class="card-title mb-0 fw-bold text-primary" style="font-size: 0.85rem;"><i class="bi bi-credit-card-2-front me-2"></i>Pagos con Nuvei</h6>
                                            </div>
                                            <div class="card-body p-0">
                                                <table class="table table-hover align-middle mb-0" style="font-size:0.78rem;">
                                                    <thead class="table-light text-muted border-bottom">
                                                        <tr>
                                                            <th class="ps-3">Fecha</th>
                                                            <th>Estado</th>
                                                            <th>Autorización</th>
                                                            <th class="text-end">Monto</th>
                                                            <th class="text-center pe-3">Acción</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="fvPagoNuveiTbody"></tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Derecha: Formulario -->
                                    <div class="col-md-5">
                                        <!-- Card de registro -->
                                        <div class="card border border-primary border-opacity-25 bg-primary bg-opacity-10 shadow-sm rounded-3 overflow-hidden d-none" id="fvPagoCardRegistro">
                                            <div class="card-header bg-primary bg-opacity-25 border-0 py-2 d-flex align-items-center">
                                                <h6 class="card-title mb-0 fw-bold text-primary" style="font-size: 0.85rem;"><i class="bi bi-plus-circle me-2"></i>Registrar Cobro</h6>
                                            </div>
                                            <div class="card-body py-3 px-3 bg-white">
                                                <div id="fvPagoFormNuevo">
                                                    <div class="row g-2">
                                                        <div class="col-7">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Serie <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="fvPagoPuntoEmision" onchange="fvCargarSecuencialCobro(this.value)" required>
                                                                <option value="">— Seleccione —</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-5">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Nº Secuencial</label>
                                                            <input type="text" class="form-control form-control-sm shadow-none border-secondary-subtle bg-light text-center fw-bold font-monospace" id="fvPagoSecuencial" readonly placeholder="—" style="font-size:0.75rem;">
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Fecha <span class="text-danger">*</span></label>
                                                            <input type="date" class="form-control form-control-sm shadow-none border-secondary-subtle" id="fvPagoFecha" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Concepto <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle bg-light"
                                                                    id="fvPagoConcepto"
                                                                    style="pointer-events:none;cursor:default;"
                                                                    tabindex="-1"
                                                                    title="El concepto se define automáticamente para cobros de factura de venta.">
                                                                <option value="">Cargando…</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label fw-bold mb-0 text-danger" style="font-size:0.7rem;">Monto a Cobrar ($) <span class="text-danger">*</span></label>
                                                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm shadow-none fw-bold text-danger border-danger border-opacity-50" id="fvPagoMonto" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Forma de Cobro <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="fvPagoFormaCobro" onchange="fvToggleCobrosFormaForm(this.value)" required>
                                                                <option value="">— Seleccione —</option>
                                                            </select>
                                                        </div>
                                                        <!-- Campos banco condicionales (se muestran cuando la forma de cobro es tipo BANCO) -->
                                                        <div class="col-12 d-none" id="fvPagoDivBanco">
                                                            <div class="border border-warning border-opacity-25 rounded-2 p-2 bg-warning bg-opacity-10 mb-1 row g-2">
                                                                <div class="col-6">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Op. Bancaria</label>
                                                                    <select class="form-select form-select-sm shadow-none" id="fvPagoTipoOp" onchange="fvToggleChequeFecha(this.value)">
                                                                        <option value="TRANSFERENCIA">Transferencia</option>
                                                                        <option value="DEPOSITO">Depósito</option>
                                                                        <option value="DEBITO">Débito</option>
                                                                        <option value="CHEQUE">Cheque</option>
                                                                    </select>
                                                                </div>
                                                                <div class="col-6">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Nº Referencia / Cheque</label>
                                                                    <input type="text" class="form-control form-control-sm shadow-none" id="fvPagoNumOp" placeholder="Nº transf / cheque">
                                                                </div>
                                                                <!-- Solo para CHEQUE: fecha en que se podrá cobrar (cheques posfechados) -->
                                                                <div class="col-6 d-none" id="fvPagoWrapFechaCheque">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;"><i class="bi bi-calendar-date me-1"></i>Fecha de cobro</label>
                                                                    <input type="date" class="form-control form-control-sm shadow-none" id="fvPagoFechaCobro" max="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Observaciones</label>
                                                            <input type="text" class="form-control form-control-sm shadow-none border-secondary-subtle" id="fvPagoObs" placeholder="Nota del cobro">
                                                        </div>
                                                        <div class="col-12 mt-2">
                                                            <button type="button" class="btn btn-success btn-sm w-100 py-2 fw-bold shadow-sm border-0" id="fvPagoBtnRegistrar" onclick="fvAccionCobro()">
                                                                <i class="bi bi-check-circle me-2"></i>Registrar Cobro
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Factura completamente pagada -->
                                        <div class="alert alert-success border-success border-opacity-25 text-center py-4 shadow-sm mb-0 d-none" id="fvPagoAlertaPagada">
                                            <i class="bi bi-check-circle-fill fs-2 mb-2 text-success d-block"></i>
                                            <h6 class="fw-bold mb-1 text-success">¡Factura Completamente Cobrada!</h6>
                                            <p class="text-muted mb-0" style="font-size: 0.75rem;">El saldo pendiente de esta factura es de $0.00.</p>
                                        </div>

                                        <!-- Cobrada de más: saldo a favor del cliente -->
                                        <div class="alert alert-primary border-primary border-opacity-25 text-center py-4 shadow-sm mb-0 d-none" id="fvPagoAlertaFavor">
                                            <i class="bi bi-arrow-left-right fs-2 mb-2 text-primary d-block"></i>
                                            <h6 class="fw-bold mb-1 text-primary">Saldo a favor del cliente: $ <span id="fvPagoFavorMonto">0.00</span></h6>
                                            <p class="text-muted mb-2" style="font-size: 0.75rem;" id="fvPagoFavorDetalle"></p>
                                            <p class="text-muted mb-2" style="font-size: 0.75rem;">Ese valor debe devolverse al cliente o aplicarse a otra factura. Si el cliente anuló su comprobante de retención, elimine la retención y el saldo a favor desaparece.</p>
                                            <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm" id="fvPagoBtnFavorAnticipo" onclick="fvPasarSaldoFavorAnticipo()"
                                                    title="Registra un ingreso de anticipo del cliente por este valor, sin movimiento de dinero, para aplicarlo después a otra factura">
                                                <i class="bi bi-arrow-right-circle me-1"></i>Pasar a anticipo del cliente
                                            </button>
                                        </div>

                                        <!-- Factura anulada -->
                                        <div class="alert alert-danger border-danger border-opacity-25 text-center py-4 shadow-sm mb-0 d-none" id="fvPagoAlertaAnulada">
                                            <i class="bi bi-slash-circle-fill fs-2 mb-2 text-danger d-block"></i>
                                            <h6 class="fw-bold mb-1 text-danger">Factura Anulada</h6>
                                            <p class="text-muted mb-0" style="font-size: 0.75rem;">No se pueden registrar cobros. Los ingresos asociados fueron anulados y no hay saldo pendiente.</p>
                                        </div>

                                        <!-- Factura nueva (sin ID aún) -->
                                        <div class="alert alert-secondary bg-light border-secondary-subtle text-center py-4 shadow-sm mb-0" id="fvPagoAlertaNueva">
                                            <i class="bi bi-cash-coin fs-2 mb-2 text-muted d-block opacity-50"></i>
                                            <h6 class="fw-bold mb-1 text-secondary">Nuevo Registro</h6>
                                            <p class="text-muted mb-0" style="font-size: 0.75rem;">Guarda la factura primero para poder registrar cobros.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pestaña: Retenciones -->
                        <div class="tab-pane fade p-3" id="m-tab-retenciones" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-percent me-1"></i> Retenciones asociadas</h6>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm small mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3 py-2">Impuesto</th>
                                            <th class="py-2">Código</th>
                                            <th class="py-2">Concepto</th>
                                            <th class="py-2">Doc. sustento</th>
                                            <th class="text-end py-2">Base imponible</th>
                                            <th class="text-end py-2">%</th>
                                            <th class="text-end pe-3 py-2">Valor retenido</th>
                                        </tr>
                                    </thead>
                                    <tbody id="m-tbody-retenciones">
                                        <tr>
                                            <td colspan="7" class="text-center py-5 text-muted">
                                                <i class="bi bi-info-circle me-1"></i> No se han encontrado retenciones para esta factura.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pestaña: Notas de Crédito -->
                        <div class="tab-pane fade p-3" id="m-tab-notas" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-file-earmark-minus me-1"></i> Notas de crédito asociadas</h6>
                                <?php if ($permNC['crear']): ?>
                                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 shadow-none border-0" style="font-size: 0.75rem;" id="btnNuevaNCDesdeFactura" onclick="abrirModalNuevaNCDesdeFV()"><i class="bi bi-plus-lg me-1"></i> Crear nota de crédito</button>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm small mb-0 table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3 py-2">Fecha</th>
                                            <th>Nº Nota de Crédito</th>
                                            <th>Motivo</th>
                                            <th>Estado</th>
                                            <th class="text-end pe-3">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody id="m-tbody-notas-credito">
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">
                                                <i class="bi bi-info-circle me-1"></i> No se han encontrado notas de crédito para esta factura.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pestaña: Notas de Débito -->
                        <div class="tab-pane fade p-3" id="m-tab-notas-debito" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-file-earmark-plus me-1"></i> Notas de débito asociadas</h6>
                                <?php if ($permND['crear']): ?>
                                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 shadow-none border-0" style="font-size: 0.75rem;" id="btnNuevaNDDesdeFactura" onclick="abrirModalNuevaNDDesdeFV()"><i class="bi bi-plus-lg me-1"></i> Crear nota de débito</button>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm small mb-0 table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3 py-2">Fecha</th>
                                            <th>Nº Nota de Débito</th>
                                            <th>Estado</th>
                                            <th class="text-end pe-3">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody id="m-tbody-notas-debito">
                                        <tr>
                                            <td colspan="4" class="text-center py-5 text-muted">
                                                <i class="bi bi-info-circle me-1"></i> No se han encontrado notas de débito para esta factura.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pestaña: Guías de Remisión -->
                        <div class="tab-pane fade p-3" id="m-tab-guias" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-truck me-1"></i> Guías de remisión asociadas</h6>
                                <?php if ($permGR['crear']): ?>
                                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 shadow-none border-0" style="font-size: 0.75rem;" id="btnNuevaGRDesdeFactura" onclick="abrirModalNuevaGRDesdeFV()"><i class="bi bi-plus-lg me-1"></i> Crear guía de remisión</button>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm small mb-0 table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3 py-2">Fecha</th>
                                            <th>Nº Guía de Remisión</th>
                                            <th>Transportista</th>
                                            <th>Estado</th>
                                            <th class="pe-3">Placa</th>
                                        </tr>
                                    </thead>
                                    <tbody id="m-tbody-guias-remision">
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">
                                                <i class="bi bi-info-circle me-1"></i> No se han encontrado guías de remisión para esta factura.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pestaña: Respuestas SRI -->
                        <div class="tab-pane fade p-3" id="m-tab-respuestas-sri" role="tabpanel">
                            <div class="row g-3">
                                <!-- Estado de autorización -->
                                <div class="col-12">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="fw-bold small text-muted">Estado de autorización:</span>
                                        <span id="sri-badge-estado" class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2">Sin enviar</span>
                                    </div>
                                </div>
                                <!-- Reglas SRI para anulación -->
                                <div class="col-12">
                                    <div class="border rounded-2 bg-warning bg-opacity-10 border-warning border-opacity-25 p-2">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <i class="bi bi-info-circle-fill text-warning"></i>
                                            <span class="fw-bold small text-warning-emphasis">Plazos permitidos para anular una factura</span>
                                        </div>
                                        <ul class="mb-0 ps-3 small text-muted" style="line-height:1.6;">
                                            <li><strong>Tiempo límite:</strong> Hasta el día <strong>7 del mes siguiente</strong> a la fecha de emisión del documento.</li>
                                            <li><strong>Excepciones:</strong> Si el día 7 cae en fin de semana o feriado, el plazo se extiende al siguiente día hábil.</li>
                                            <li class="text-danger-emphasis"><strong>Facturas a Consumidor Final:</strong> Las facturas emitidas a Consumidor Final <strong>no se pueden anular</strong> ni tampoco se les puede emitir una nota de crédito una vez transmitidas.</li>
                                        </ul>
                                        <?php // Anulación en el SRI desde el botón Anular (docs/diseno/anulacion-sri-fase1.md).
                                              // El texto lo pone fvCargarAnulacionesSri() según haya o no clave SRI. ?>
                                        <div id="sri-aviso-anular-directo" class="small mt-2 pt-2 border-top border-warning border-opacity-25 d-none"></div>
                                        <style>
                                            /* Parpadeo suave del aviso «Anulación directa en el SRI» al abrir la pestaña (≈3,6 s). */
                                            @keyframes fvAvisoAnularParpadeo {
                                                0%, 100% { box-shadow: 0 0 0 0 rgba(25,135,84,0); transform: scale(1); }
                                                50%      { box-shadow: 0 0 0 .35rem rgba(25,135,84,.35); transform: scale(1.015); }
                                            }
                                            .fv-aviso-anular-llamativo.fv-parpadea { animation: fvAvisoAnularParpadeo 1.2s ease-in-out 3; }
                                            @media (prefers-reduced-motion: reduce) { .fv-aviso-anular-llamativo.fv-parpadea { animation: none; } }
                                        </style>
                                    </div>
                                </div>
                                <!-- Columna izquierda -->
                                <div class="col-md-6">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-building me-1"></i>Tipo de Ambiente</label>
                                            <input type="text" id="sri-ambiente" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-broadcast me-1"></i>Tipo de Emisión</label>
                                            <input type="text" id="sri-tipo-emision" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-receipt me-1"></i>Número de Documento</label>
                                            <input type="text" id="sri-numero-documento" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="000-000-000000000" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-hash me-1"></i>Número de Autorización</label>
                                            <input type="text" id="sri-numero-autorizacion" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="- pendiente -" value="">
                                        </div>
                                    </div>
                                </div>
                                <!-- Columna derecha -->
                                <div class="col-md-6">
                                    <fieldset class="border border-primary rounded-2 p-2 pt-1 h-100">
                                        <legend class="float-none w-auto px-2 mb-0 fw-bold text-primary" style="font-size:0.75rem;">
                                            <i class="bi bi-slash-circle me-1"></i>Datos para anular en el SRI
                                        </legend>
                                        <div class="row g-3">
                                            <div class="col-6">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-file-earmark-text me-1"></i>Tipo de Documento</label>
                                                <input type="text" id="sri-tipo-documento" class="form-control form-control-sm bg-light" readonly value="Factura">
                                            </div>
                                            <div class="col-6">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-calendar-check me-1"></i>Fecha de Autorización</label>
                                                <input type="text" id="sri-fecha-autorizacion" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-key me-1"></i>Clave de Acceso</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="sri-clave-acceso" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="- sin clave de acceso -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="copiarClaveAcceso()" title="Copiar clave de acceso">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-person-vcard me-1"></i>Número de Identificación</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="sri-identificacion-cliente" class="form-control form-control-sm bg-light" readonly placeholder="- sin identificación -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="copiarCampoSri('sri-identificacion-cliente')" title="Copiar identificación">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-envelope me-1"></i>Correo del Cliente</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="sri-correo-cliente" class="form-control form-control-sm bg-light" readonly placeholder="- sin correo -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="copiarCampoSri('sri-correo-cliente')" title="Copiar correo">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </fieldset>
                                </div>
                                <!-- Historial de envíos SRI -->
                                <div class="col-12">
                                    <label class="small fw-bold text-muted mb-1"><i class="bi bi-clock-history me-1"></i>Historial de Envíos</label>
                                    <div class="border rounded-2 overflow-hidden">
                                        <table class="table table-sm small mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="ps-2 py-1 text-muted" style="width:140px">Fecha / Hora</th>
                                                    <th class="py-1 text-muted" style="width:80px">Ambiente</th>
                                                    <th class="py-1 text-muted" style="width:110px">Acción / Estado</th>
                                                    <th class="py-1 text-muted">Mensaje / Detalle</th>
                                                </tr>
                                            </thead>
                                            <tbody id="sri-tbody-historial">
                                                <tr>
                                                    <td colspan="5" class="text-center py-3 text-muted">Sin historial de envíos.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <!-- Solicitudes de anulación enviadas al SRI desde el botón Anular -->
                                <div class="col-12 d-none" id="sri-anulaciones-wrap">
                                    <label class="small fw-bold text-muted mb-1"><i class="bi bi-slash-circle me-1"></i>Solicitudes de anulación en el SRI</label>
                                    <div class="border rounded-2 overflow-hidden">
                                        <table class="table table-sm small mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="ps-2 py-1 text-muted" style="width:140px">Fecha / Hora</th>
                                                    <th class="py-1 text-muted" style="width:130px">Usuario</th>
                                                    <th class="py-1 text-muted" style="width:170px">Estado</th>
                                                    <th class="py-1 text-muted">Respuesta del SRI / Detalle</th>
                                                </tr>
                                            </thead>
                                            <tbody id="sri-tbody-anulaciones"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>




                    </div>



                </form>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div>
                    <?php if ($perm['eliminar']): ?>
                        <button type="button" class="btn btn-outline-danger btn-sm px-3 d-none" id="btnEliminarFacturaModal"><i class="bi bi-trash3 me-1"></i> Eliminar borrador</button>
                    <?php endif; ?>
                </div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="fa-solid fa-xmark me-1"></i>Cerrar
                    </button>
                    <button type="button" class="btn btn-primary px-4 btn-sm" id="btnGuardarFacturaModal">
                        <i class="bi bi-check2-circle me-1"></i> Guardar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Elementos sombra para evitar errores en los scripts originales extraídos -->
<div id="shadow-elements" class="d-none">
    <input id="buscarCliente">
    <input id="buscarProducto">
    <div id="tbodyClientes"></div>
    <div id="tbodyProductos"></div>
</div>
<?php
// Copia de seguridad de la ruta original del módulo de facturación
$rutaModuloOriginal = $rutaModulo;
$permOriginal = $perm;
// También el estado de ordenamiento/paginación del listado (los modales lo pisan)
$ordenColOriginal   = $ordenCol;
$ordenDirOriginal   = $ordenDir;
$pageOriginal       = $page ?? 1;
$totalPagesOriginal = $totalPages ?? 1;

// Variables requeridas por los modales originales para evitar errores de PHP durante la inclusión
$urlBaseClientes = BASE_URL . '/modulos/clientes';
$perm = ['crear' => true, 'editar' => true, 'eliminar' => true];
$rutaModulo = 'modulos/productos';
$canCreateVend = true;
$ordenCol = 'nombre';
$ordenDir = 'ASC';
$page = 1;
$totalPages = 1;

// Incluir modales originales
include dirname(__DIR__) . '/clientes/modal_cliente.php';
include dirname(__DIR__) . '/productos/modal.php';

// RESTAURAR variables originales para la lógica de Facturación
$rutaModulo = $rutaModuloOriginal;
$perm = $permOriginal;
$ordenCol   = $ordenColOriginal;
$ordenDir   = $ordenDirOriginal;
$page       = $pageOriginal;
$totalPages = $totalPagesOriginal;
?>

<script src="<?= BASE_URL ?>/js/components/detalle_columnas.js?v=<?= asset_ver('/js/components/detalle_columnas.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/components/ficha_producto_fila.js?v=<?= asset_ver('/js/components/ficha_producto_fila.js') ?>"></script>
<?php require MVC_APP . '/views/partials/iva_modos_punto.php'; ?>
<script>
    // Ajustar z-index de los backdrops dinámicamente para modales anidados
    document.addEventListener('show.bs.modal', function(event) {
        if (event.target.classList.contains('modal-submodal')) {
            setTimeout(() => {
                const backdrop = document.querySelector('.modal-backdrop:not(.modal-submodal-backdrop)');
                if (backdrop) {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length > 1) {
                        backdrops[backdrops.length - 1].classList.add('modal-submodal-backdrop');
                    }
                }
            }, 0);
        }
    });

    // Fix: Restaurar scroll al cerrar modal secundario si hay otro abierto
    document.addEventListener('hidden.bs.modal', function(event) {
        if (document.querySelectorAll('.modal.show').length > 0) {
            document.body.classList.add('modal-open');
        }
    });

    const B_URL = '<?= $base ?>';
    const RUTA_MODULO = '<?= $rutaModulo ?>';
    // ID de la factura actualmente abierta en el modal (0 = nueva)
    let FV_ID_ACTIVO = 0;
    // La pestaña Información (informacion-registro.js) pide por aquí el id de la factura abierta.
    window.FV_idRegistroInformacion = () => FV_ID_ACTIVO;
    // ¿La serie activa tiene secuenciales configurados? (se actualiza en cargarSecuencial)
    window.FV_SECUENCIAL_CONFIGURADO = true;
    let FV_FECHA_EMISION = null; // 'YYYY-MM-DD' de la factura activa; null si es nueva
    let FV_CLIENTE_RUC  = '';   // RUC/cédula del cliente activo (9999999999999 = Consumidor Final)
    // Cuando es true, cargarSecuencial no sobreescribe el campo (modo edición de factura existente)
    let FV_BLOQUEAR_SECUENCIAL = false;
    // Refleja el último esBorrador aplicado por fvAplicarSoloLectura(): cargarLotesFila()
    // lo necesita para no volver a habilitar Lote/Caducidad en una factura autorizada
    // cuando su fetch asíncrono resuelve después del pase de solo-lectura.
    let FV_ES_BORRADOR = true;
    // true mientras se cargan en bloque las filas de una factura guardada (ver calcFila).
    let FV_CARGANDO_DETALLES = false;
    // Lotes de todas las líneas traídos en una sola petición al abrir un borrador
    // (ver fvCargarLotesEnBloque); cargarLotesFila() los usa en vez de pedir los suyos.
    let FV_LOTES_PRECARGADOS = null;
    const TARIFAS_IVA = <?= json_encode($tarifasIva) ?>;
    const UNIDADES = <?= json_encode($unidades) ?>;
    // Si solo hay una bodega, se usa esa fija como respaldo cuando el <select> no tiene valor
    // (mismo mecanismo que ya usa el POS — ver caja_sesion/venta.php, ID_BODEGA_FIJA).
    const BODEGA_UNICA_ID = <?= count($bodegas) === 1 ? (int) $bodegas[0]['id'] : 'null' ?>;
    function getIdBodegaCabecera() {
        const val = document.getElementById('m-select-bodega')?.value;
        return val ? val : (BODEGA_UNICA_ID !== null ? String(BODEGA_UNICA_ID) : '');
    }
    // Modo de IVA (al subtotal / línea a línea) del establecimiento de la serie elegida;
    // EMPRESA_CONFIG.calculo_iva queda solo como respaldo si el punto no está en el mapa.
    function fvModoIva() {
        return CMG_modoIvaPunto(document.getElementById('m-select-puntos')?.value, EMPRESA_CONFIG.calculo_iva);
    }

    // Porcentaje de descuento junto al valor en el modal (solo informativo y solo si es > 0):
    // descuento / subtotal bruto (neto + descuento). No viaja al servidor ni al PDF.
    function fvMostrarPctDescuento(descuento, subtotalNeto) {
        const el = document.getElementById('m-lbl-descuento-pct');
        if (!el) return;
        descuento = parseFloat(descuento) || 0;
        const bruto = descuento + (parseFloat(subtotalNeto) || 0);
        if (!(descuento > 0) || !(bruto > 0)) { el.textContent = ''; return; }
        const pct = descuento / bruto * 100;
        const txt = Math.abs(pct - Math.round(pct)) < 0.005 ? String(Math.round(pct)) : pct.toFixed(2).replace(/0$/, '');
        el.textContent = '(' + txt + '%)';
    }
    const EMPRESA_CONFIG = {
        facturacion_libre: <?= (($empresa['facturacion_libre'] ?? false) === 'true' || ($empresa['facturacion_libre'] ?? false) === true) ? 'true' : 'false' ?>,
        facturacion_inventario: <?= (($empresa['facturacion_inventario'] ?? true) === 'true'  || ($empresa['facturacion_inventario'] ?? true)  === true)  ? 'true' : 'false' ?>,
        // "¿Trabajar con stock positivo?" (Empresa → Facturación): si no hay nada que sugerir, avisa "Sin saldo".
        factura_solo_stock_positivo: <?= (($empresa['factura_solo_stock_positivo'] ?? false) === 'true' || ($empresa['factura_solo_stock_positivo'] ?? false) === true) ? 'true' : 'false' ?>,
        // Ventana de sugerencias al elegir un producto sin saldo (Empresa → Facturación). Sin la columna de BD: apagadas.
        sugerir_productos_similares: <?= (($empresa['sugerir_productos_similares'] ?? false) === 'true' || ($empresa['sugerir_productos_similares'] ?? false) === true) ? 'true' : 'false' ?>,
        sugerir_equivalencias: <?= (($empresa['sugerir_equivalencias'] ?? false) === 'true' || ($empresa['sugerir_equivalencias'] ?? false) === true) ? 'true' : 'false' ?>,
        obligatorio_lotes: <?= (($empresa['obligatorio_lotes'] ?? false) === 'true'    || ($empresa['obligatorio_lotes'] ?? false)    === true)    ? 'true' : 'false' ?>,
        obligatorio_caducidad: <?= (($empresa['obligatorio_caducidad'] ?? false) === 'true' || ($empresa['obligatorio_caducidad'] ?? false) === true) ? 'true' : 'false' ?>,
        obligatorio_nup: <?= (($empresa['obligatorio_nup'] ?? false) === 'true'       || ($empresa['obligatorio_nup'] ?? false)       === true)       ? 'true' : 'false' ?>,
        mostrar_cajero_factura: <?= (($empresa['mostrar_cajero_factura'] ?? false) === 'true' || ($empresa['mostrar_cajero_factura'] ?? false) === true) ? 'true' : 'false' ?>,
        mostrar_vendedor_factura: <?= (($empresa['mostrar_vendedor_factura'] ?? false) === 'true' || ($empresa['mostrar_vendedor_factura'] ?? false) === true) ? 'true' : 'false' ?>,
        // Columna "Adicional" de la tabla de ítems (Empresa → Facturación). Si la columna de BD aún no existe, se muestra.
        mostrar_columna_adicional_factura: <?= (($empresa['mostrar_columna_adicional_factura'] ?? true) === 'true' || ($empresa['mostrar_columna_adicional_factura'] ?? true) === true) ? 'true' : 'false' ?>,
        metodo_costeo: '<?= $empresa['metodo_costeo'] ?? 'promedio' ?>',
        decimales_precio: <?= (int) ($empresa['decimales_precio'] ?? 2) ?>,
        decimales_cantidad: <?= (int) ($empresa['decimales_cantidad'] ?? 2) ?>,
        mostrar_unidad_medida: <?= (($empresa['mostrar_unidad_medida'] ?? true) === 'true' || ($empresa['mostrar_unidad_medida'] ?? true) === true) ? 'true' : 'false' ?>,
        calculo_iva: '<?= $empresa['calculo_iva_facturacion'] ?? 'linea_linea' ?>',
        valor_limite_consumidor_final: <?= isset($empresa['valor_limite_consumidor_final']) && $empresa['valor_limite_consumidor_final'] !== null && $empresa['valor_limite_consumidor_final'] !== '' ? (float)$empresa['valor_limite_consumidor_final'] : 'null' ?>,
        id_forma_pago_sri_def: <?= isset($empresa['id_forma_pago_sri_def']) && $empresa['id_forma_pago_sri_def'] !== null ? (int)$empresa['id_forma_pago_sri_def'] : 'null' ?>,
        id_tarifa_iva_defecto_libre: <?= isset($empresa['id_tarifa_iva_defecto_libre']) && $empresa['id_tarifa_iva_defecto_libre'] !== null ? (int)$empresa['id_tarifa_iva_defecto_libre'] : 'null' ?>,
        factura_operadora_transporte: <?= (($empresa['factura_operadora_transporte'] ?? false) === 'true' || ($empresa['factura_operadora_transporte'] ?? false) === true) ? 'true' : 'false' ?>,
        editar_precio_factura: <?= (($empresa['editar_precio_factura'] ?? true) === 'true' || ($empresa['editar_precio_factura'] ?? true) === true) ? 'true' : 'false' ?>,
        // Apagado por defecto: la descripción de un producto del catálogo solo se
        // puede modificar en la factura si Empresa → Facturación lo permite.
        editar_descripcion_factura: <?= (($empresa['editar_descripcion_factura'] ?? false) === 'true' || ($empresa['editar_descripcion_factura'] ?? false) === true) ? 'true' : 'false' ?>,
        editar_iva_factura: <?= (($empresa['editar_iva_factura'] ?? true) === 'true' || ($empresa['editar_iva_factura'] ?? true) === true) ? 'true' : 'false' ?>,
        editar_descuento_factura: <?= (($empresa['editar_descuento_factura'] ?? true) === 'true' || ($empresa['editar_descuento_factura'] ?? true) === true) ? 'true' : 'false' ?>,
        mostrar_propina_factura: <?= (($empresa['mostrar_propina_factura'] ?? false) === 'true' || ($empresa['mostrar_propina_factura'] ?? false) === true) ? 'true' : 'false' ?>
    };
    const EMPRESA_INFO = {
        nombre: '<?= htmlspecialchars($empresa['nombre'] ?? '', ENT_QUOTES) ?>',
        nombre_comercial: '<?= htmlspecialchars($empresa['nombre_comercial'] ?? '', ENT_QUOTES) ?>',
        ruc: '<?= htmlspecialchars($empresa['ruc'] ?? '', ENT_QUOTES) ?>',
        direccion: '<?= htmlspecialchars($empresa['direccion'] ?? '', ENT_QUOTES) ?>',
        telefono: '<?= htmlspecialchars($empresa['telefono'] ?? '', ENT_QUOTES) ?>',
        correo: '<?= htmlspecialchars($empresa['mail'] ?? $empresa['correo'] ?? '', ENT_QUOTES) ?>',
        logo: '<?= htmlspecialchars($empresa['logo'] ?? '', ENT_QUOTES) ?>',
    };
    const USUARIO_NOMBRE = '<?= htmlspecialchars($_SESSION['nombre'] ?? '', ENT_QUOTES) ?>';
    // Alias cortos para uso frecuente
    const PERM_ACTUALIZAR = <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>;
    // Nivel 3 (superadmin) puede eliminar una factura fuera de borrador — ver
    // FacturaVentaService::eliminar(). El backend valida esto igual, esto es solo UI.
    const ES_SUPERADMIN = <?= ((int) ($_SESSION['nivel'] ?? 1) === 3) ? 'true' : 'false' ?>;
    const PERM_ELIMINAR = <?= !empty($perm['eliminar']) ? 'true' : 'false' ?>;
    // Código y Descripción del detalle: la descripción crece con su texto y las dos
    // columnas se ensanchan arrastrando el borde del encabezado (doble clic: ajustar
    // al texto). El ancho se guarda por usuario. Ver public/js/components/detalle_columnas.js.
    // Si el componente no cargó (archivo ausente tras un despliegue, caché), el
    // módulo sigue funcionando igual que antes: sin esta guarda, el error cortaría
    // todo este bloque de script y con él la factura entera.
    const FV_DET = typeof CMG_detalleColumnas !== 'function'
        ? { engancharDescripcion() {}, ajustarDescripciones() {}, pausarAjuste() {} }
        : CMG_detalleColumnas({
            tabla:   '#m-tabla-detalle',
            tbody:   '#m-tbodyDetalle',
            modal:   '#modalNuevaFactura',
            anchos:  <?= json_encode((object) \App\Helpers\PreferenciasHelper::getAnchosDetalle($vistaConfig ?? [])) ?>,
            modulo:  RUTA_MODULO,
            urlBase: B_URL,
        });
    // Decimales de precio y cantidad del establecimiento DE LA SERIE elegida (la config de
    // facturación es por establecimiento, igual que el modo de IVA): una serie de otro
    // establecimiento puede usar otros decimales. EMPRESA_CONFIG queda como respaldo si el
    // punto no está en el mapa. El PDF y el XML del servidor siguen la misma regla.
    const FV_DEC_PUNTO = <?= json_encode((object) (function () {
        try { return (new \App\repositories\modulos\EmpresaRepository())->getDecimalesPorPunto((int) ($_SESSION['id_empresa'] ?? 0)); }
        catch (\Throwable $e) { return []; }
    })()) ?>;
    function fvDecimalesSerie() {
        const idPunto = document.getElementById('m-select-puntos')?.value || '';
        return FV_DEC_PUNTO[idPunto] || null;
    }
    function fvDecPrecio() { return fvDecimalesSerie()?.precio   ?? EMPRESA_CONFIG.decimales_precio; }
    function fvDecCant()   { return fvDecimalesSerie()?.cantidad ?? EMPRESA_CONFIG.decimales_cantidad; }

    let modalMain = null;

    // Estado del listado AJAX (con fallbacks para asegurar ordenamiento)
    window.FV_currentSort = '<?= $ordenCol ?>' || 'fecha_emision';
    window.FV_currentDir = '<?= $ordenDir ?>' || 'DESC';
    // Orden múltiple (Shift+clic): lista completa de criterios, en el formato que lee
    // OrdenListado en PHP. FV_currentSort/FV_currentDir quedan como el principal.
    window.FV_currentSorts = <?= $ordenJson ?? '[]' ?>;
    window.FV_currentPage = <?= (int)($page ?? 1) ?>;
    // Filas por página (selector junto al paginador; se guarda como preferencia del usuario).
    window.FV_perPage = <?= (int)($perPage ?? 25) ?>;
    let FV_sorter = null;

    // ── AJAX: buscar / paginar / ordenar ─────────────────────────────────────

    window.FV_fetchSearch = async function(page = 1) {
        window.FV_currentPage = page;
        const buscar  = document.getElementById('buscarFactura')?.value || '';
        const orden   = window.CMG_ordenParam(window.FV_currentSorts || []);
        const url     = `${B_URL}/${RUTA_MODULO}/searchAjax?b=${encodeURIComponent(buscar)}&page=${page}&orden=${encodeURIComponent(orden)}&per_page=${window.FV_perPage || ''}`;
        // Solo vale la ÚLTIMA búsqueda: si llega otra (se sigue tecleando, se pagina)
        // se cancela la anterior, y una respuesta vieja nunca pinta sobre una nueva.
        if (window.FV_busquedaCtrl) window.FV_busquedaCtrl.abort();
        const ctrl = new AbortController();
        window.FV_busquedaCtrl = ctrl;
        try {
            const resp = await fetch(url, { signal: ctrl.signal });
            if (!resp.ok) return;
            const data = await resp.json();
            if (ctrl !== window.FV_busquedaCtrl || !data.ok) return;
            const tbody = document.getElementById('tbodyFacturas');
            if (tbody) tbody.innerHTML = data.rows ?? '';
            const pgCont = document.getElementById('paginationContainer');
            if (pgCont) pgCont.innerHTML = data.pagination ?? '';
            const pgInfo = document.getElementById('paginationInfo');
            if (pgInfo) pgInfo.textContent = data.info ?? '';
            const btnPdf   = document.getElementById('btnExportPdf');
            if (btnPdf   && data.pdf_url)   btnPdf.href   = data.pdf_url;
            const btnXlsx  = document.getElementById('btnExportExcel');
            if (btnXlsx  && data.excel_url) btnXlsx.href  = data.excel_url;
            // Los íconos (incluida la prioridad 1/2/3 del orden múltiple) los repinta
            // el motor global; aquí solo se le pide que se refresque.
            if (FV_sorter) FV_sorter.refreshIcons();
        } catch (e) {
            if (e.name !== 'AbortError') console.error('FV_fetchSearch error:', e);
        }
    };

    window.FV_cambiarPaginaAjax = function(page) {
        window.FV_fetchSearch(page);
    };

    // Selector "Filas por página": repinta desde la página 1 con el valor elegido y lo guarda
    // como preferencia del usuario (clave __por_pagina__ de la vista), sin recargar la página.
    window.FV_cambiarPorPagina = function(valor) {
        const n = parseInt(valor, 10) || 25;
        window.FV_perPage = n;
        if (typeof window.CMG_guardarVista === 'function') {
            window.CMG_guardarVista(RUTA_MODULO, { '__por_pagina__': n }, { reload: false });
        }
        window.FV_fetchSearch(1);
    };

    // Ordenamiento: motor global (window.CMG_initSort, en public/js/favoritos.js).
    // Antes esta vista tenía su propio binding (un onclick por encabezado + el repintado
    // de íconos a mano); se centralizó para que herede el orden múltiple y la
    // persistencia sin duplicar la lógica.
    // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3
    // (ASC → DESC → fuera del orden), con la prioridad numerada en cada encabezado.
    // reload:false porque FV_fetchSearch repinta todo lo que depende del orden (filas,
    // paginación, contador y los enlaces de PDF/Excel).
    window.FV_initSort = function() {
        if (typeof window.CMG_initSort !== 'function') return;
        FV_sorter = window.CMG_initSort('factura-venta', (col, dir, sorts) => {
            window.FV_currentSort  = col;
            window.FV_currentDir   = dir;
            window.FV_currentSorts = sorts;
            window.FV_fetchSearch(1);
        }, { sorts: window.FV_currentSorts, multi: true, container: '.fv-scroll', reload: false });
    };

    // ─────────────────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', function() {
        modalMain = new bootstrap.Modal(document.getElementById('modalNuevaFactura'));

        // Engancha los encabezados ordenables y pinta el ícono de la columna activa.
        window.FV_initSort();

        // Al mostrar el modal: cargar secuencial solo para facturas nuevas, y enfocar buscador
        document.getElementById('modalNuevaFactura').addEventListener('shown.bs.modal', function() {
            // Solo cargar el siguiente secuencial cuando es una factura NUEVA (FV_ID_ACTIVO === 0)
            // Para facturas existentes el secuencial ya fue seteado y no debe sobreescribirse
            if (FV_ID_ACTIVO === 0) {
                // Aplicar los FAVORITOS del usuario (serie, bodega, vendedor, forma de pago
                // SRI) ANTES de cargar el secuencial: si el favorito cambia la serie, el
                // secuencial debe cargarse para esa serie, no para la del select por defecto.
                // Va aquí (y no con un setTimeout al abrir) para cubrir TODOS los caminos de
                // factura nueva, incluido "Nueva factura" tras el aviso de borrador sin guardar.
                if (typeof aplicarFavoritosModal === 'function') {
                    aplicarFavoritosModal('#modalNuevaFactura');
                }
                const selectPto = document.getElementById('m-select-puntos');
                if (selectPto && selectPto.value) {
                    // syncSerie (no cargarSecuencial directo): también sincroniza el
                    // id_establecimiento con el punto que quedó seleccionado.
                    syncSerie(selectPto.value);
                }
                // Cliente por defecto del usuario (estrella junto al buscador de cliente).
                // Va después de los favoritos: si el cliente tiene vendedor propio, manda el
                // del cliente, igual que al elegirlo a mano.
                fvAplicarClienteFavorito();
            }
            fvMarcarEstrellaCliente();

            const searchCliente = document.getElementById('m-search-cliente');
            if (searchCliente) {
                searchCliente.focus();
                searchCliente.select();
            }
        });

        // Listener para guardar
        const btnSave = document.getElementById('btnGuardarFacturaModal');
        if (btnSave) btnSave.addEventListener('click', guardarFactura);

        // Listener para eliminar borrador
        const btnElim = document.getElementById('btnEliminarFacturaModal');
        if (btnElim) btnElim.addEventListener('click', () => {
            if (typeof window.eliminarFacturaBorrador === 'function') {
                window.eliminarFacturaBorrador();
            }
        });

        // Listener para anular factura
        const btnAnular = document.getElementById('btnAnularFacturaModal');
        if (btnAnular) btnAnular.addEventListener('click', () => {
            if (typeof window.anularFactura === 'function') {
                window.anularFactura();
            }
        });

        // Registrar auto-guardado en localStorage
        fvRegistrarAutoGuardado();
    });

    // --- Enlaces a modales originales ---
    window.abrirModalCrearCliente = () => {
        if (typeof abrirModalClienteCrear === 'function') {
            abrirModalClienteCrear();
        } else {
            console.error('La función abrirModalClienteCrear no se cargó correctamente.');
        }
    };

    window.abrirModalCrearProducto = () => {
        if (typeof abrirModalProductoCrear === 'function') {
            abrirModalProductoCrear();
        } else {
            // En productos el nombre es diferente en el script original (abrirModalProductoCrear no existe, es getModal)
            // Revisando productos/index.php: onclick="abrirModalProductoCrear()"
            if (typeof abrirModalProductoCrear === 'function') {
                abrirModalProductoCrear();
            }
        }
    };

    // --- Lo creado desde los atajos de la barra superior queda listo para usar ---
    // Solo con la factura abierta y en borrador (el buscador de cliente se deshabilita
    // fuera de borrador, ver actualizarBotonesEstado).
    function fvFacturaEditableAbierta() {
        const modal = document.getElementById('modalNuevaFactura');
        if (!modal || !modal.classList.contains('show')) return false;
        return !document.getElementById('m-search-cliente')?.disabled && !fvFacturaEstaAutorizada();
    }

    // clientes_modal.js emite 'clienteGuardado' al crear y al editar.
    //  - Cliente NUEVO: se selecciona en la factura (solo si está abierta y en borrador).
    //  - EDICIÓN del cliente ya elegido (enlace «Editar» de la línea de datos): solo se
    //    refrescan sus datos; no se vuelve a "seleccionar", para no pisar vendedor, plazo
    //    ni forma de pago de la factura. La edición de otro cliente no toca la factura.
    // Se vuelve a pedir por getClientesAjax para traer los mismos campos que usa
    // seleccionarCliente() (tipo de id, vendedor, plazo, forma SRI).
    document.addEventListener('clienteGuardado', async (e) => {
        const modalFv = document.getElementById('modalNuevaFactura');
        if (!modalFv || !modalFv.classList.contains('show')) return;
        // Factura AUTORIZADA: no recibe clientes nuevos; de una edición solo toma los datos
        // de contacto (ver fvRefrescarDatosCliente).
        const autorizada = fvFacturaEstaAutorizada();
        // Si encima de la factura está abierta una NC/ND (embebidas en esta página), el
        // cliente se creó para la nota: lo toma su propio listener, no la factura.
        if (['modalNC', 'modalND'].some(id => document.getElementById(id)?.classList.contains('show'))) return;
        const res = e.detail;
        if (!res || !res.ok || !res.data || !res.data.id) return;
        const idSel   = document.getElementById('m-id-cliente')?.value || '';
        const esNuevo = res.nuevo === true || /cread/i.test(res.msg || '');
        if (!esNuevo && String(idSel) !== String(res.data.id)) return;
        if (esNuevo && (autorizada || !fvFacturaEditableAbierta())) return;

        const termino = String(res.data.identificacion || res.data.nombre || '').trim();
        let c = null;
        try {
            if (termino) {
                const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getClientesAjax?q=${encodeURIComponent(termino)}`);
                const json = await resp.json();
                c = (json.data || []).find(x => String(x.id) === String(res.data.id)) || null;
            }
        } catch (err) {
            console.error('Error al recuperar el cliente guardado:', err);
        }
        if (esNuevo) {
            if (c) seleccionarCliente(c);
            return;
        }
        // Edición: si el buscador no lo devolvió, se pinta con lo que respondió el guardado.
        fvRefrescarDatosCliente(c || res.data, autorizada);
    });

    // productos_modal.js emite 'productoGuardado'; solo /store devuelve `id` (al editar no
    // llega), así que esto reacciona únicamente a productos nuevos. Se agrega en la primera
    // fila vacía del detalle (o en una nueva) con el mismo llenado que la búsqueda manual.
    document.addEventListener('productoGuardado', async (e) => {
        if (!fvFacturaEditableAbierta()) return;
        const res = e.detail;
        if (!res || !res.ok || !res.id || res.nuevo === false) return;
        if (['modalNC', 'modalND'].some(id => document.getElementById(id)?.classList.contains('show'))) return;

        const codigo  = res.codigo || document.getElementById('prod_codigo')?.value?.trim() || '';
        const nombre  = res.nombre || document.getElementById('prod_nombre')?.value?.trim() || '';
        const termino = codigo || nombre;
        if (!termino || typeof window.fvSeleccionarProductoEnFila !== 'function') return;

        let url = `${B_URL}/${RUTA_MODULO}/getProductosAjax?q=${encodeURIComponent(termino)}`;
        if (EMPRESA_CONFIG.facturacion_inventario) {
            const idBod = getIdBodegaCabecera();
            if (idBod) url += `&id_bodega=${encodeURIComponent(idBod)}`;
        }
        try {
            const resp = await fetch(url);
            const json = await resp.json();
            const prod = (json.data || []).find(p => String(p.id) === String(res.id));
            if (!prod) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'info', showConfirmButton: false, timer: 2500,
                    title: 'Producto creado. Búscalo en el detalle para agregarlo.' });
                return;
            }
            let fila = [...document.querySelectorAll('#m-tbodyDetalle .row-detalle')].find(tr =>
                !tr.querySelector('.input-id-producto')?.value &&
                !(tr.querySelector('.input-descripcion')?.value || '').trim());
            if (!fila) {
                agregarFila();
                const filas = document.querySelectorAll('#m-tbodyDetalle .row-detalle');
                fila = filas[filas.length - 1];
            }
            if (!fila) return;
            window.fvSeleccionarProductoEnFila(prod, fila);
            if (typeof calcTotales === 'function') calcTotales();
        } catch (err) {
            console.error('Error al recuperar el producto recién creado:', err);
        }
    });

    // fetchSearch está definido más abajo para el listado de facturas (AJAX).

    async function cargarPuntosEmision(idEst) {
        if (!idEst) return;
        const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getPuntosEmisionAjax?id_establecimiento=${idEst}`);
        const json = await resp.json();
        const select = document.getElementById('m-select-puntos');
        select.innerHTML = '';
        json.data.forEach(p => {
            select.innerHTML += `<option value="${p.id}">${p.codigo} - ${p.nombre}</option>`;
        });
    }

    function copiarCampoSri(inputId) {
        const input = document.getElementById(inputId);
        const val = input ? input.value.trim() : '';
        if (!val) return;
        navigator.clipboard.writeText(val).then(() => {
            const btn = input.nextElementSibling;
            if (btn) {
                const icon = btn.querySelector('i');
                icon.classList.replace('bi-clipboard', 'bi-clipboard-check');
                btn.classList.replace('btn-outline-secondary', 'btn-outline-success');
                setTimeout(() => {
                    icon.classList.replace('bi-clipboard-check', 'bi-clipboard');
                    btn.classList.replace('btn-outline-success', 'btn-outline-secondary');
                }, 2000);
            }
        }).catch(() => {
            input.select();
            document.execCommand('copy');
        });
    }

    function copiarClaveAcceso() { copiarCampoSri('sri-clave-acceso'); }

    /**
     * Pone el cursor en el campo que falta completar y lo marca en rojo hasta que
     * el usuario lo corrige. Si el campo está en otra pestaña (Formas de pago,
     * Datos SRI…) la abre primero. El placeholder de un campo vacío se confunde
     * con un dato ya escrito: por eso todo aviso de validación termina aquí.
     */
    function fvEnfocarCampo(el) {
        if (!el || el.disabled) return;
        let espera = 150; // deja terminar el cierre del aviso, que devuelve el foco al botón
        const paneles = [];
        for (let p = el.closest('.tab-pane'); p; p = p.parentElement?.closest('.tab-pane')) paneles.unshift(p);
        paneles.forEach(p => {
            if (p.classList.contains('active')) return;
            const tabBtn = document.querySelector(`[data-bs-target="#${p.id}"], [href="#${p.id}"]`);
            if (tabBtn && window.bootstrap?.Tab) { bootstrap.Tab.getOrCreateInstance(tabBtn).show(); espera = 350; }
        });
        setTimeout(() => {
            el.classList.add('is-invalid');
            const limpiar = () => {
                el.classList.remove('is-invalid');
                el.removeEventListener('input', limpiar);
                el.removeEventListener('change', limpiar);
            };
            el.addEventListener('input', limpiar);
            el.addEventListener('change', limpiar);
            el.scrollIntoView({ block: 'nearest' });
            el.focus();
            if (typeof el.select === 'function' && el.type !== 'date') el.select();
        }, espera);
    }

    /** Aviso de validación que, al cerrarse, deja el cursor en el campo indicado. */
    function fvAvisoCampo(title, text, el, icon = 'warning') {
        return Swal.fire({
            icon, title, text,
            ...(icon === 'error' ? { confirmButtonColor: '#d33' } : {}),
            returnFocus: !el,
            didClose: () => fvEnfocarCampo(el),
        });
    }

    /** Campo al que se refiere un mensaje de validación que devolvió el servidor. */
    function fvCampoPorMensaje(mensaje) {
        const msg = String(mensaje || '');
        const form = document.getElementById('formFacturaModal');
        const primerPago = () => document.querySelector('#m-container-pagos .row-pago input[name="f_pago_valor[]"]');
        const primeraDesc = () => document.querySelector('#m-tbodyDetalle .row-detalle .input-descripcion');

        if (msg.includes('fecha de emisión')) return form?.querySelector('[name="fecha_emision"]');
        if (msg.includes('seleccionar un cliente')) return document.getElementById('m-search-cliente');
        if (msg.includes('establecimiento') || msg.includes('punto de emisión') || msg.includes('secuencial es obligatorio'))
            return document.getElementById('m-select-puntos');
        if (msg.includes('días de crédito')) return document.getElementById('m-input-dias-credito');
        if (msg.includes('placa')) return document.getElementById('m-input-placa');
        if (msg.includes('al menos un producto')) return primeraDesc();
        if (msg.includes('forma de pago') || msg.includes('formas de pago')) return primerPago();
        if (msg.includes('Consumidor Final')) return document.getElementById('m-search-cliente');

        // "Línea #N: …" cuenta solo las líneas con contenido, como al recolectar.
        const filas = [...document.querySelectorAll('#m-tbodyDetalle .row-detalle')].filter(tr =>
            tr.querySelector('.input-id-producto')?.value || tr.querySelector('.input-descripcion')?.value.trim());
        let tr = null;
        const linea = msg.match(/^Línea #(\d+):/);
        if (linea) tr = filas[parseInt(linea[1], 10) - 1] || null;
        // "{descripción}: …" (lote, caducidad, NUP, descuento).
        if (!tr) tr = filas.find(f => {
            const d = f.querySelector('.input-descripcion')?.value.trim();
            return d && msg.startsWith(d + ':');
        }) || null;
        if (!tr) return null;
        if (msg.includes('lote')) return tr.querySelector('.input-lote');
        if (msg.includes('caducidad')) return tr.querySelector('.input-caducidad');
        if (msg.includes('NUP')) return tr.querySelector('.input-nup');
        if (msg.includes('descuento')) return tr.querySelector('.input-desc');
        return tr.querySelector('.input-descripcion');
    }

    async function guardarFactura() {
        const btn = document.getElementById('btnGuardarFacturaModal');
        const form = document.getElementById('formFacturaModal');

        // ”€”€ Leer valores de cabecera ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        const fecha = form.querySelector('[name="fecha_emision"]')?.value || '';
        const idCliente = document.getElementById('m-id-cliente').value;
        const diasCred = parseInt(document.getElementById('m-input-dias-credito')?.value || '0');
        const totalFactura = r2(parseFloat(document.getElementById('m-lbl-total').textContent) || 0);

        // ── Bloqueo: secuenciales no configurados (solo al CREAR una nueva) ──
        const _esNuevaFactura = (parseInt(FV_ID_ACTIVO) || 0) === 0;
        if (_esNuevaFactura && window.FV_SECUENCIAL_CONFIGURADO === false) {
            return Swal.fire({
                icon: 'warning',
                title: 'Secuenciales no configurados',
                html: 'No están configurados los secuenciales para esta serie.<br>Configúrelos en <strong>Empresa → Puntos de emisión</strong> antes de emitir la factura.',
                confirmButtonText: 'Entendido',
                confirmButtonColor: '#f39c12',
                target: document.getElementById('modalNuevaFactura'),
            });
        }

        // ”€”€ Validaciones de cabecera ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        if (!fecha) return fvAvisoCampo('Atención', 'La fecha de emisión es obligatoria.',
            form.querySelector('[name="fecha_emision"]'));
        if (!idCliente) return fvAvisoCampo('Atención', 'Debe seleccionar un cliente.',
            document.getElementById('m-search-cliente'));
        if (isNaN(diasCred) || diasCred < 0) return fvAvisoCampo('Atención', 'Los días de crédito no pueden ser menores a cero.',
            document.getElementById('m-input-dias-credito'));
        if (totalFactura < 0) return Swal.fire({
            icon: 'warning',
            title: 'Atención',
            text: 'El total de la factura no puede ser negativo.'
        });

        // Operadoras de transporte (Ficha SRI v2.34, Anexo 25/Tabla 33): placa
        // obligatoria con formato ecuatoriano (3 letras + 3 o 4 números).
        const inputPlacaVal = document.getElementById('m-input-placa');
        if (inputPlacaVal) fvNormalizarPlaca(inputPlacaVal);
        const _placa = (inputPlacaVal?.value || '').trim();
        if (EMPRESA_CONFIG.factura_operadora_transporte) {
            if (!_placa) return fvAvisoCampo('Atención',
                'Debe ingresar la placa del vehículo con el que se prestó el servicio de transporte (requisito del SRI para operadoras de transporte).',
                inputPlacaVal);
            if (!/^[A-Z]{3}[0-9]{4}$/.test(_placa)) return fvAvisoCampo('Atención',
                'La placa debe tener el formato de 3 letras seguidas de números (ej. ABC1234).',
                inputPlacaVal);
        }

        // ”€”€ Recolectar ítems ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        let totalSinImpuestos = 0;
        let totalDescuento = 0;
        let hayError = false;
        const detalles = [];
        const idBodega = getIdBodegaCabecera();

        document.querySelectorAll('#m-tbodyDetalle .row-detalle').forEach(tr => {
            if (hayError) return;
            const idProd = tr.querySelector('.input-id-producto').value;
            const esLibre = tr.querySelector('.input-es-libre')?.value === '1';
            const desc = tr.querySelector('.input-descripcion').value.trim();

            if (!idProd && !(esLibre && desc)) return; // fila vacía

            // Cantidad obligatoria y > 0: evita mandar '' a una columna numérica (error
            // "invalid input syntax for type numeric") y guardar líneas sin cantidad.
            const _cant = parseFloat(tr.querySelector('.input-cantidad')?.value);
            if (isNaN(_cant) || _cant <= 0) {
                fvAvisoCampo('Atención', `"${desc || 'Ítem'}": la cantidad debe ser un número mayor a cero.`,
                    tr.querySelector('.input-cantidad'));
                hayError = true;
                return;
            }
            // Precio y descuento nunca negativos (los inputs ya lo impiden; esto es la red).
            const _prec = parseFloat(tr.querySelector('.input-precio')?.value) || 0;
            const _dcto = parseFloat(tr.querySelector('.input-desc')?.value) || 0;
            if (_prec < 0 || _dcto < 0) {
                fvAvisoCampo('Atención', `"${desc || 'Ítem'}": el precio y el descuento no pueden ser negativos.`,
                    tr.querySelector(_prec < 0 ? '.input-precio' : '.input-desc'));
                hayError = true;
                return;
            }
            const _bruto = r2((parseFloat(tr.querySelector('.input-cantidad')?.value) || 0) * _prec);
            if (r2(_dcto) - _bruto > 0.001) {
                fvAvisoCampo('Atención',
                    `"${desc || 'Ítem'}": el descuento (${r2(_dcto).toFixed(2)}) no puede ser mayor que el subtotal de la línea (${_bruto.toFixed(2)}).`,
                    tr.querySelector('.input-desc'));
                hayError = true;
                return;
            }

            // Campos obligatorios por configuración (solo para productos inventariables, NO servicios Tipo 02)
            if (!esLibre && idProd) {
                const tipoProd = (tr.dataset.tipoProduccion || '01').trim();
                const esInv = (tr.dataset.inventariable == 'true' || tr.dataset.inventariable == '1' || tr.dataset.inventariable === true);

                if (tipoProd !== '02' && esInv) {
                    if (EMPRESA_CONFIG.obligatorio_lotes && !tr.querySelector('.input-lote')?.value.trim()) {
                        fvAvisoCampo('Atención', `"${desc}": debe ingresar el Número de Lote.`, tr.querySelector('.input-lote'));
                        hayError = true;
                        return;
                    }
                    if (EMPRESA_CONFIG.obligatorio_caducidad && !tr.querySelector('.input-caducidad')?.value.trim()) {
                        fvAvisoCampo('Atención', `"${desc}": debe ingresar la Fecha de Caducidad.`, tr.querySelector('.input-caducidad'));
                        hayError = true;
                        return;
                    }
                    if (EMPRESA_CONFIG.obligatorio_nup && !tr.querySelector('.input-nup')?.value.trim()) {
                        fvAvisoCampo('Atención', `"${desc}": debe ingresar el NUP / Serial.`, tr.querySelector('.input-nup'));
                        hayError = true;
                        return;
                    }
                }
            }

            const subtotalNeto = r2(parseFloat(tr.querySelector('.subtotal-line').textContent) || 0);
            const iceVal = r2(parseFloat(tr.querySelector('.input-ice-val').value) || 0);
            const descVal = r2(parseFloat(tr.querySelector('.input-desc').value) || 0);
            const ivaPct = parseFloat(tr.querySelector('.input-iva').value) || 0;
            const baseIvaFila = r2(subtotalNeto + iceVal);
            const ivaValFila = r2(baseIvaFila * ivaPct / 100);
            const selIva = tr.querySelector('.input-iva');
            const codPorcentaje = selIva?.selectedOptions[0]?.dataset.codigo || '0';

            totalSinImpuestos = r2(totalSinImpuestos + subtotalNeto);
            totalDescuento = r2(totalDescuento + descVal);

            const impuestos = [{
                codigo_impuesto: '2',
                codigo_porcentaje: codPorcentaje,
                tarifa: ivaPct,
                base_imponible: baseIvaFila.toFixed(2),
                valor: ivaValFila.toFixed(2)
            }];
            if (iceVal > 0) {
                impuestos.push({
                    codigo_impuesto: '3',
                    codigo_porcentaje: tr.querySelector('.input-ice-cod').value,
                    tarifa: tr.querySelector('.input-ice-pct').value,
                    base_imponible: subtotalNeto.toFixed(2),
                    valor: iceVal.toFixed(2)
                });
            }

            // Código del ítem libre: si el usuario no escribió uno, se manda la bandera
            // "__LIBRE__" para que el backend genere uno automático — el input se deja
            // vacío en pantalla (ver seleccionarItemLibre()), el sentinel se agrega solo
            // aquí, al armar lo que se envía al servidor.
            const codTecleadoFila = tr.querySelector('.input-codigo').value.trim();
            detalles.push({
                id_producto: idProd || '',
                es_libre: esLibre ? '1' : '0',
                codigo_principal: (esLibre && codTecleadoFila === '') ? '__LIBRE__' : codTecleadoFila,
                descripcion: desc,
                // Solo si el usuario editó la descripción de un producto del catálogo en esta
                // sesión (y Empresa → Facturación lo permite): el servidor actualiza el catálogo.
                descripcion_editada: (EMPRESA_CONFIG.editar_descripcion_factura && idProd && tr.dataset.descEditada === '1'
                    && desc !== (tr.dataset.nombreCatalogo || '')) ? '1' : '0',
                info_adicional: tr.querySelector('.input-adicional').value,
                id_producto_variante: tr.querySelector('.input-id-variante').value || '',
                id_unidad_medida: tr.querySelector('.input-medida').value || '',
                id_bodega: idBodega,
                cantidad: tr.querySelector('.input-cantidad').value,
                precio_unitario: tr.querySelector('.input-precio').value,
                descuento: descVal.toFixed(2),
                porcentaje_iva: ivaPct,
                // Tarifa exacta elegida en la fila: permite reabrir el documento con
                // su IVA real aunque esa tarifa se desactive más adelante.
                id_tarifa_iva: selIva?.selectedOptions[0]?.dataset.id || '',
                lista_precios: tr.querySelector('.input-lista-precios').value,
                precio_total_sin_impuesto: subtotalNeto.toFixed(2),
                casillero: tr.querySelector('.input-casillero').value,
                codigo_auxiliar: tr.querySelector('.input-codigo-auxiliar')?.value || '',
                lote: tr.querySelector('.input-lote')?.value.trim() || '',
                caducidad: tr.querySelector('.input-caducidad')?.value.trim() || '',
                nup: tr.querySelector('.input-nup')?.value.trim() || '',
                ice_valor: iceVal.toFixed(2),
                ice_porcentaje: tr.querySelector('.input-ice-pct').value,
                ice_codigo: tr.querySelector('.input-ice-cod').value,
                id_medida: tr.querySelector('.input-medida')?.value || null,
                id_pedido_detalle: tr.querySelector('.input-id-pedido-detalle')?.value || '',
                impuestos
            });
        });

        if (hayError) return;
        if (detalles.length === 0) return fvAvisoCampo('Atención', 'Debe agregar al menos un producto o servicio.',
            document.querySelector('#m-tbodyDetalle .row-detalle .input-descripcion'));
        // IVA al subtotal: cuadrar Σ IVA por línea con el IVA de la tarifa (public/js/app.js).
        CMG_repartirIvaSubtotal(detalles, fvModoIva());

        // ”€”€ Recolectar pagos ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        let sumPagos = 0;
        let pagoSinForma = null; // select de la fila con monto pero sin forma de pago
        const pagos = [];
        document.querySelectorAll('#m-container-pagos .row-pago').forEach(row => {
            const sel = row.querySelector('select[name="f_pago_id[]"]');
            const inp = row.querySelector('input[name="f_pago_valor[]"]');
            const val = r2(parseFloat(inp?.value) || 0);
            if (sel && val > 0) {
                // Con placeholder, un monto sin forma de pago seleccionada no es válido.
                if (!sel.value) { pagoSinForma = pagoSinForma || sel; return; }
                pagos.push({
                    forma_pago: sel.value,
                    total: val.toFixed(2),
                    plazo: diasCred,
                    unidad_tiempo: 'dias'
                });
                sumPagos = r2(sumPagos + val);
            }
        });

        const _primerPagoValor = document.querySelector('#m-container-pagos .row-pago input[name="f_pago_valor[]"]');
        if (pagoSinForma) return fvAvisoCampo('Forma de pago requerida',
            'Seleccione la forma de pago SRI para cada monto ingresado.', pagoSinForma);

        if (pagos.length === 0) return fvAvisoCampo('Atención', 'Debe especificar al menos una forma de pago.', _primerPagoValor);
        if (Math.abs(sumPagos - totalFactura) > 0.001) {
            return fvAvisoCampo('Descuadre en Pagos',
                `La suma de formas de pago ($${sumPagos.toFixed(2)}) no coincide con el total de la factura ($${totalFactura.toFixed(2)}).`,
                _primerPagoValor);
        }

        // ”€”€ Validar límite consumidor final ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        const nombreTipoCliente = (document.getElementById('m-nombre-tipo-id-cliente')?.value || '').toUpperCase();
        const esConsumidorFinal = nombreTipoCliente.includes('CONSUMIDOR');
        const limiteConsumidor = EMPRESA_CONFIG.valor_limite_consumidor_final;
        if (esConsumidorFinal && limiteConsumidor !== null && totalFactura > limiteConsumidor) {
            return Swal.fire({
                icon: 'warning',
                title: 'Límite Consumidor Final',
                text: `El total de la factura ($${totalFactura.toFixed(2)}) supera el límite permitido para Consumidor Final ($${limiteConsumidor.toFixed(2)}).\n\nPara montos mayores debe identificar al cliente con RUC o cédula.`
            });
        }

        // ”€”€ Recolectar info adicional ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        const infoAdicional = [];
        document.querySelectorAll('.row-info-adicional').forEach(tr => {
            const nombre = tr.querySelector('.input-info-concepto').value.trim();
            const valor = tr.querySelector('.input-info-detalle').value.trim();
            if (nombre && valor) infoAdicional.push({
                nombre,
                valor
            });
        });

        // ”€”€ Leer totales y códigos ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        const iceTotal = document.getElementById('m-lbl-ice-row')?.classList.contains('d-none') ?
            0 : r2(parseFloat(document.getElementById('m-lbl-ice')?.textContent) || 0);
        const propina = r2(parseFloat(document.getElementById('m-input-propina')?.value) || 0);
        const selPto = document.getElementById('m-select-puntos');
        const selOpt = selPto?.options[selPto.selectedIndex];
        const codEst = selOpt?.dataset.codEst || '';
        const codPunto = selOpt?.dataset.codPunto || '';

        // ”€”€ Construir payload ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        const payload = {
            ...(FV_ID_ACTIVO > 0 ? {
                id: FV_ID_ACTIVO
            } : {}),
            id_cliente: idCliente,
            id_establecimiento: document.getElementById('m-id-establecimiento').value,
            id_punto_emision: selPto.value,
            establecimiento: codEst,
            punto_emision: codPunto,
            secuencial: document.getElementById('m-input-secuencial').value,
            fecha_emision: fecha,
            id_vendedor: document.getElementById('m-select-vendedor')?.value || '',
            dias_credito: diasCred,
            plazo: diasCred,
            total_sin_impuestos: totalSinImpuestos.toFixed(2),
            total_descuento: totalDescuento.toFixed(2),
            total_ice: iceTotal.toFixed(2),
            importe_total: totalFactura.toFixed(2),
            propina: propina.toFixed(2),
            observaciones: document.getElementById('m-input-observaciones')?.value || '',
            placa: (document.getElementById('m-input-placa')?.value || '').trim(),
            detalles,
            pagos,
            info_adicional: infoAdicional,
        };
        // Nota: no se envía 'asiento_detalles'. El asiento lo regenera siempre el backend
        // desde la factura (procesarAsientoContable); el que se ve en la pestaña es de solo
        // lectura. Antes se enviaba y se descartaba en silencio.

        // “€”€ Enviar “€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€
        btn.disabled = true;
        let _guardadoOk = false;

        try {
            // La factura entera viaja en UN solo campo, no aplanada en un campo
            // por dato. Antes se enviaba `detalles[0][cantidad]`, `detalles[0][precio]`…
            // — 29 variables POST por línea — y PHP descarta en silencio todo lo
            // que pase de `max_input_vars` (1000 por defecto): una factura de 400
            // líneas perdía las formas de pago, o peor, se guardaba con menos
            // líneas sin dar error. guardarAjax ya acepta este formato.
            //
            // Sigue siendo FormData a propósito: así csrf.js adjunta el token
            // igual que en el resto del sistema.
            //
            // Ojo al tocar esto: por esta vía los valores conservan su tipo de
            // JavaScript (un número llega como número, no como cadena), a
            // diferencia del envío aplanado, donde todo llegaba como texto.
            const formData = new FormData();
            formData.append('data', JSON.stringify(payload));

            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/guardarAjax`, {
                method: 'POST',
                body: formData
            });
            const json = await resp.json();

            if (json.ok) {
                _guardadoOk = true;
                // Capturar antes de cualquier limpieza: distingue crear vs actualizar.
                const esActualizacion = FV_ID_ACTIVO > 0;
                const idGuardado      = parseInt(json.id) || (esActualizacion ? FV_ID_ACTIVO : 0);
                // Factura nueva ya creada: su borrador deja de tener sentido. Al actualizar
                // una existente no se toca, porque el borrador guardado (si lo hay) es de
                // otra factura nueva que el usuario dejó pendiente.
                if (!esActualizacion) fvLimpiarBorrador();
                // Desde aquí FV_ID_ACTIVO queda en el id guardado (abrirModalFacturaVer),
                // así que fvAutoGuardar ya no vuelve a escribir el borrador.
                FV_ID_ACTIVO = idGuardado || FV_ID_ACTIVO;

                // NO se cierra el modal automáticamente: el usuario lo cierra a mano.
                // Así, si el SRI pide corregir la fecha, se ajusta y se reenvía sin
                // tener que reabrir el modal.

                // Refrescar la tabla de fondo preservando el orden/página.
                if (typeof window.FV_fetchSearch === 'function') {
                    window.FV_fetchSearch(window.FV_currentPage || 1);
                }

                // Recargar la factura guardada DENTRO del modal ya abierto: queda en
                // modo edición existente (id, fecha, secuencial bloqueado y botones
                // SRI/duplicar/recibo listos). Reusa el flujo de abrir factura por id.
                if (idGuardado > 0 && typeof window.abrirModalFacturaVer === 'function') {
                    window.abrirModalFacturaVer({ dataset: { row: JSON.stringify({ id: idGuardado }) } });
                }

                // Aviso de asiento pendiente o confirmación breve (no bloqueante).
                // El asiento es un efecto automático del documento y no se le reporta al
                // usuario: si falla, queda en el log del servidor (json.asiento_warning) y la
                // pestaña Asiento contable lo muestra como "Sin asiento contable".
                if (json.secuencial_reasignado) {
                    // Otra persona usó el número que mostraba la pantalla: el servidor tomó el
                    // siguiente libre. Se avisa con un mensaje que hay que leer (no un toast).
                    Swal.fire({ icon: 'info', title: 'Factura guardada con otro número', text: json.mensaje });
                } else {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: esActualizacion ? 'Factura actualizada con éxito' : 'Factura guardada con éxito',
                        showConfirmButton: false,
                        timer: 2500,
                        timerProgressBar: true
                    });
                }

                // Mantener el botón habilitado para seguir editando/guardando.
                btn.disabled = false;
            } else {
                const titulo = (json.mensaje || '').includes('Stock insuficiente') ? 'Stock Insuficiente' : 'Oops...';
                // Si el servidor rechaza por un campo, el cursor queda en ese campo.
                fvAvisoCampo(titulo, json.mensaje, titulo === 'Oops...' ? fvCampoPorMensaje(json.mensaje) : null, 'error');
            }
        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Error de Conexión',
                text: 'No se pudo conectar con el servidor. Intente nuevamente.'
            });
        } finally {
            // En éxito el botón ya se re-habilita arriba (el modal queda abierto);
            // aquí cubrimos los casos de error/validación.
            if (!_guardadoOk) btn.disabled = false;
        }
    }

    // =====================================================================
    // LOCAL STORAGE - Auto-guardado de borrador de factura
    // =====================================================================
    const FV_STORAGE_KEY = 'fv_borrador_<?= (int)($_SESSION['id_empresa'] ?? 0) ?>_<?= (int)($_SESSION['id_usuario'] ?? 0) ?>';
    // Referencia al auto-guardado debounced (ver fvRegistrarAutoGuardado): fvLimpiarBorrador()
    // necesita poder cancelar un guardado ya programado, o un timer pendiente de la última
    // tecla ANTES de guardar reescribe el localStorage recién limpiado unos ms después.
    let FV_debouncedAutoGuardar = null;

    /** Serializa el estado actual del modal a un objeto plano (sin secuencial). */
    function fvCapturarEstado() {
        const estado = {};

        // Cliente
        estado.id_cliente = document.getElementById('m-id-cliente')?.value || '';
        estado.search_cliente = document.getElementById('m-search-cliente')?.value || '';
        const rucLbl = document.getElementById('m-lbl-cliente-ruc');
        const dirLbl = document.getElementById('m-lbl-cliente-direccion');
        const mailLbl = document.getElementById('m-lbl-cliente-correo');
        estado.cliente_ruc = rucLbl?.textContent || '';
        estado.cliente_tipo_id = document.getElementById('m-tipo-id-cliente')?.value || '';
        estado.cliente_nombre_tipo_id = document.getElementById('m-nombre-tipo-id-cliente')?.value || '';
        estado.cliente_direccion = dirLbl?.textContent || '';
        estado.cliente_correo = mailLbl?.textContent || '';

        // Cabecera
        estado.id_establecimiento = document.getElementById('m-id-establecimiento')?.value || '';
        estado.id_punto_emision = document.getElementById('m-select-puntos')?.value || '';
        estado.id_bodega = getIdBodegaCabecera();
        estado.fecha = document.querySelector('#formFacturaModal [name="fecha_emision"]')?.value || '';
        estado.id_vendedor = document.getElementById('m-select-vendedor')?.value || '';
        estado.dias_credito = document.getElementById('m-input-dias-credito')?.value || '';
        estado.propina = document.getElementById('m-input-propina')?.value || '0.00';
        estado.observacion = document.getElementById('m-input-observaciones')?.value || '';

        // Detalle de ítems
        estado.detalles = [];
        document.querySelectorAll('#m-tbodyDetalle tr').forEach(tr => {
            const fila = {
                id_producto: tr.querySelector('.input-id-producto')?.value || '',
                codigo: tr.querySelector('.input-codigo')?.value || '',
                nombre: tr.querySelector('.input-descripcion')?.value || '',
                cantidad: tr.querySelector('.input-cantidad')?.value || '',
                precio: tr.querySelector('.input-precio')?.value || '',
                descuento: tr.querySelector('.input-desc')?.value || '',
                iva: tr.querySelector('.input-iva')?.value || '',
                lista_precios: tr.querySelector('.input-lista-precios')?.value || '',
                casillero: tr.querySelector('.input-casillero')?.value || '',
                codigo_auxiliar: tr.querySelector('.input-codigo-auxiliar')?.value || '',
                lote: tr.querySelector('.input-lote')?.value || '',
                nup: tr.querySelector('.input-nup')?.value || '',
                ice_pct: tr.querySelector('.input-ice-pct')?.value || '',
                ice_cod: tr.querySelector('.input-ice-cod')?.value || '',
            };
            if (fila.id_producto || fila.nombre.trim()) estado.detalles.push(fila);
        });

        // Formas de pago
        estado.pagos = [];
        document.querySelectorAll('#m-container-pagos .row-pago').forEach(row => {
            const sel = row.querySelector('select[name="f_pago_id[]"]');
            const val = row.querySelector('input[name="f_pago_valor[]"]')?.value || '';
            if (sel) estado.pagos.push({
                pago_id: sel.value,
                valor: val
            });
        });

        // Info adicional (solo filas libres, no las fijas - esas se reconstruyen)
        estado.info_adicional = [];
        document.querySelectorAll('#m-tbody-info-adicional tr:not([data-tipo])').forEach(tr => {
            const concepto = tr.querySelector('.input-info-concepto')?.value || '';
            const detalle = tr.querySelector('.input-info-detalle')?.value || '';
            if (concepto || detalle) estado.info_adicional.push({
                concepto,
                detalle
            });
        });

        return estado;
    }

    /** Guarda el estado actual en localStorage. */
    function fvAutoGuardar() {
        // El borrador es solo para facturas NUEVAS. Con una factura ya guardada en el
        // modal (FV_ID_ACTIVO > 0: recién creada, o abierta desde el listado) no se
        // escribe nada: tras guardar, el modal recarga la factura y esa carga dispara
        // eventos change que volvían a dejar en localStorage una factura ya hecha,
        // mostrando luego el aviso "Factura sin guardar" sin motivo.
        if (FV_ID_ACTIVO > 0) return;
        try {
            const estado = fvCapturarEstado();
            // Solo guardar si hay algo significativo (cliente o al menos un ítem con producto)
            // El cliente por defecto puesto solo (sin que el usuario haya hecho nada más)
            // no cuenta: si no, cada factura abierta y cerrada dejaría el aviso de
            // "Factura sin guardar".
            const soloClienteFavorito = FV_CLIENTE_FAV_AUTO !== null
                && String(estado.id_cliente) === FV_CLIENTE_FAV_AUTO;
            if ((!estado.id_cliente || soloClienteFavorito) && !estado.detalles.length) {
                localStorage.removeItem(FV_STORAGE_KEY);
                return;
            }
            localStorage.setItem(FV_STORAGE_KEY, JSON.stringify(estado));
        } catch (e) {
            /* localStorage puede estar lleno o deshabilitado */
        }
    }

    /** Elimina el borrador guardado. */
    function fvLimpiarBorrador() {
        try {
            localStorage.removeItem(FV_STORAGE_KEY);
        } catch (e) {}
        // Cancelar cualquier auto-guardado ya programado (ej. de la última tecla
        // presionada justo antes de guardar): si no, dispara ~800ms después de este
        // limpiado y vuelve a escribir el borrador viejo en localStorage.
        if (FV_debouncedAutoGuardar && typeof FV_debouncedAutoGuardar.cancel === 'function') {
            FV_debouncedAutoGuardar.cancel();
        }
    }

    /** Restaura el estado guardado en el modal. */
    function fvRestaurar(estado) {
        // Cliente
        if (estado.id_cliente) {
            document.getElementById('m-id-cliente').value = estado.id_cliente;
            document.getElementById('m-search-cliente').value = estado.search_cliente || '';
            const rucLbl = document.getElementById('m-lbl-cliente-ruc');
            const dirLbl = document.getElementById('m-lbl-cliente-direccion');
            const mailLbl = document.getElementById('m-lbl-cliente-correo');
            if (rucLbl) rucLbl.textContent = estado.cliente_ruc || '';
            const _tIdR = document.getElementById('m-tipo-id-cliente');
            const _nTIdR = document.getElementById('m-nombre-tipo-id-cliente');
            if (_tIdR) _tIdR.value = estado.cliente_tipo_id || '';
            if (_nTIdR) _nTIdR.value = estado.cliente_nombre_tipo_id || '';
            fvMostrarTipoIdCliente(estado.cliente_nombre_tipo_id);
            if (dirLbl) dirLbl.textContent = estado.cliente_direccion || '';
            if (mailLbl) mailLbl.textContent = estado.cliente_correo || '';
            document.getElementById('m-info-cliente')?.classList.remove('d-none');
            // Restaurar correo en info adicional
            actualizarInfoCorreoCliente(estado.cliente_correo && estado.cliente_correo !== 'Sin correo registrado' ? estado.cliente_correo : '');
        }

        // Cabecera
        if (estado.fecha) {
            const el = document.querySelector('#formFacturaModal [name="fecha_emision"]');
            if (el) el.value = estado.fecha;
        }
        if (estado.id_vendedor) {
            const sel = document.getElementById('m-select-vendedor');
            if (sel) {
                sel.value = estado.id_vendedor;
                actualizarInfoVendedor(sel);
            }
        }
        if (estado.id_bodega) {
            const sel = document.getElementById('m-select-bodega');
            if (sel) sel.value = estado.id_bodega;
        }
        if (estado.dias_credito) {
            const el = document.getElementById('m-input-dias-credito');
            if (el) el.value = estado.dias_credito;
        }
        if (estado.propina) {
            const el = document.getElementById('m-input-propina');
            if (el) el.value = estado.propina;
        }
        if (estado.observacion) {
            const el = document.getElementById('m-input-observaciones');
            if (el) el.value = estado.observacion;
        }

        // Detalle
        const tbody = document.getElementById('m-tbodyDetalle');
        tbody.innerHTML = '';
        if (estado.detalles && estado.detalles.length > 0) {
            estado.detalles.forEach(fila => {
                agregarFila();
                const filas = tbody.querySelectorAll('tr.row-detalle');
                const tr = filas[filas.length - 1];
                if (!tr) return;
                const set = (sel, val) => {
                    const el = tr.querySelector(sel);
                    if (el && val !== undefined) el.value = val;
                };
                set('.input-id-producto', fila.id_producto);
                set('.input-codigo', fila.codigo);
                set('.input-descripcion', fila.nombre);
                set('.input-cantidad', fila.cantidad);
                set('.input-precio', fila.precio);
                set('.input-desc', fila.descuento);
                set('.input-iva', fila.iva);
                set('.input-lista-precios', fila.lista_precios);
                set('.input-casillero', fila.casillero);
                set('.input-codigo-auxiliar', fila.codigo_auxiliar);
                const selLote = tr.querySelector('.input-lote');
                const selCad = tr.querySelector('.input-caducidad');
                if (selLote) {
                    selLote.dataset.originalLote = fila.lote || '';
                    selLote.value = fila.lote || '';
                }
                if (selCad) {
                    selCad.dataset.originalCad = fila.caducidad || '';
                    selCad.value = fila.caducidad || '';
                }
                if (fila.id_producto && (selLote || selCad)) {
                    cargarLotesFila(tr);
                }

                set('.input-nup', fila.nup);
                set('.input-ice-pct', fila.ice_pct);
                set('.input-ice-cod', fila.ice_cod);

                // Recalcular el subtotal de la fila y el precio con impuestos.
                // syncPrecioIva y no calcFila: calcFila no toca "P. Con Imp." (la columna
                // se quedaba en 0.00) y syncPrecioIva termina llamando a calcFila igual.
                const inputPrecioFila = tr.querySelector('.input-precio');
                const inputCant = tr.querySelector('.input-cantidad');
                if (inputPrecioFila) syncPrecioIva(inputPrecioFila);
                else if (inputCant) calcFila(inputCant);
            });
        } else {
            agregarFila();
        }

        // Info adicional libre
        if (estado.info_adicional && estado.info_adicional.length > 0) {
            // Limpiar filas libres existentes antes de restaurar
            document.querySelectorAll('#m-tbody-info-adicional tr:not([data-tipo])').forEach(tr => tr.remove());
            estado.info_adicional.forEach(item => {
                agregarInfoAdicional();
                const filas = document.querySelectorAll('#m-tbody-info-adicional tr:not([data-tipo])');
                const ultima = filas[filas.length - 1];
                if (ultima) {
                    ultima.querySelector('.input-info-concepto').value = item.concepto;
                    ultima.querySelector('.input-info-detalle').value = item.detalle;
                }
            });
        }

        calcTotales();
    }

    /** Registra listeners de auto-guardado sobre los elementos del modal. */
    function fvRegistrarAutoGuardado() {
        const modal = document.getElementById('formFacturaModal');
        if (!modal) return;
        FV_debouncedAutoGuardar = debounce(fvAutoGuardar, 800);
        modal.addEventListener('input', FV_debouncedAutoGuardar);
        modal.addEventListener('change', FV_debouncedAutoGuardar);
    }

    function debounce(func, wait) {
        let timeout;
        const debounced = function(...args) {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), wait);
        };
        debounced.cancel = () => clearTimeout(timeout);
        return debounced;
    }

    function fvAvisarSecuencialNoConfigurado(tipo) {
        if (typeof Swal === 'undefined') return;
        const html = (tipo === 'serie')
            ? 'No hay una serie / punto de emisión disponible.<br>Configure los puntos de emisión y sus secuenciales en <strong>Empresa → Puntos de emisión</strong> antes de emitir la factura.'
            : 'No están configurados los secuenciales para esta serie.<br>Configúrelos en <strong>Empresa → Puntos de emisión</strong> antes de emitir la factura.';
        Swal.fire({
            icon: 'warning',
            title: 'Secuenciales no configurados',
            html: html,
            confirmButtonText: 'Entendido',
            confirmButtonColor: '#f39c12',
            target: document.getElementById('modalNuevaFactura'),
        });
    }

    // Clic en una fila del filtro estado:eliminada (solo superadmin; ver filaEliminadaHtml).
    window.fvRestaurarDesdeListado = function(row) {
        let d = {};
        try { d = JSON.parse(row.dataset.row || '{}'); } catch (e) { return; }
        const numero = `${String(d.establecimiento || '').padStart(3, '0')}-${String(d.punto_emision || '').padStart(3, '0')}-${String(d.secuencial || '').padStart(9, '0')}`;
        if (!ES_SUPERADMIN) return;
        if ((d.estado || '') !== 'borrador') {
            Swal.fire({ icon: 'info', title: 'No se puede restaurar',
                text: `La factura ${numero} no se eliminó en borrador (estaba ${d.estado || 'sin estado'}); solo se restauran las eliminadas en borrador.` });
            return;
        }
        fvRestaurarFacturaEliminada(parseInt(d.id) || 0, numero, true);
    };

    // Restaura una factura eliminada en borrador (con su número) y la abre para corregirla.
    let fvRestaurando = false;
    async function fvRestaurarFacturaEliminada(id, numero, desdeListado = false) {
        if (!id || fvRestaurando) return;
        fvRestaurando = true;
        // Desde el listado no hay modal abierto: los avisos van sobre la página.
        const destino = desdeListado ? undefined : document.getElementById('modalNuevaFactura');
        try {
            const conf = await Swal.fire({
                icon: 'question',
                title: '¿Restaurar la factura ' + numero + '?',
                html: '<div class="small text-start">Vuelve como <strong>borrador</strong>, con su mismo número, para corregirla y reenviarla al SRI.<br>'
                    + (desdeListado ? '' : 'La factura nueva que tiene abierta se descarta. ')
                    + 'Los cobros que se anularon al eliminarla no se recuperan.</div>',
                showCancelButton: true,
                confirmButtonText: 'Restaurar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#198754',
                target: destino,
            });
            if (!conf.isConfirmed) return;

            const fd = new FormData();
            fd.append('id', String(id));
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/restaurarAjax`, { method: 'POST', body: fd });
            const json = await resp.json();
            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'No se pudo restaurar', text: json.mensaje || 'Error desconocido.', target: destino });
                return;
            }
            await Swal.fire({ icon: 'success', title: 'Factura restaurada', text: json.mensaje || '', timer: 1800, showConfirmButton: false, target: destino });
            // La fila eliminada ya no corresponde al filtro estado:eliminada: repintar el listado.
            if (desdeListado && typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
            window.abrirModalFacturaVer({ dataset: { row: JSON.stringify({ id: json.id }) } });
        } catch (e) {
            console.error('Error restaurando factura', e);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo restaurar la factura.' });
        } finally {
            fvRestaurando = false;
        }
    }

    async function cargarSecuencial(idPunto) {
        // En edición de una factura existente no se recalcula ni se valida la serie.
        if (FV_BLOQUEAR_SECUENCIAL) return;

        const inputSec = document.getElementById('m-input-secuencial');

        // Sin serie / punto de emisión: no hay secuencial configurable.
        if (!idPunto) {
            window.FV_SECUENCIAL_CONFIGURADO = false;
            if (inputSec) { inputSec.value = ''; inputSec.placeholder = 'Sin serie'; }
            fvAvisarSecuencialNoConfigurado('serie');
            return;
        }

        if (inputSec) inputSec.placeholder = 'Cargando...';
        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getSecuencialAjax?id_punto_emision=${idPunto}&tipo=factura`);
            const json = await resp.json();
            if (json.ok) {
                inputSec.value = json.formateado || String(json.secuencial).padStart(9, '0');
                inputSec.placeholder = '000000001';

                // Indicador visual si es un gap (número faltante recuperado)
                if (json.es_gap) {
                    inputSec.classList.add('border-warning');
                    inputSec.title = json.detalle || 'Número faltante recuperado';
                } else {
                    inputSec.classList.remove('border-warning');
                    inputSec.title = json.detalle || 'Siguiente consecutivo';
                }

                // ¿Está configurado el secuencial para esta serie?
                window.FV_SECUENCIAL_CONFIGURADO = (json.configurado !== false);
                if (json.configurado === false) {
                    inputSec.classList.add('border-danger');
                    fvAvisarSecuencialNoConfigurado('secuencial');
                } else {
                    inputSec.classList.remove('border-danger');
                }
            } else {
                inputSec.value = '000000001';
                inputSec.placeholder = '000000001';
                window.FV_SECUENCIAL_CONFIGURADO = false;
                fvAvisarSecuencialNoConfigurado('secuencial');
                console.warn('getSecuencialAjax respondió ok=false:', json);
            }
        } catch (e) {
            if (inputSec) {
                inputSec.value = '000000001';
                inputSec.placeholder = '000000001';
            }
            console.error('Error cargando secuencial', e);
        }
    }

    async function cargarPuntosEmision(idEst) {
        if (!idEst) return;
        const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getPuntosEmisionAjax?id_establecimiento=${idEst}`);
        const json = await resp.json();
        const select = document.getElementById('m-select-puntos');
        select.innerHTML = '';
        json.data.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = p.codigo_punto;
            select.appendChild(opt);
        });
        if (json.data.length > 0) cargarSecuencial(json.data[0].id);
    }

    /**
     * Activa o desactiva los botones de acción según el estado de la factura.
     */
    function fvActualizarEstadoBotones(estado = 'nuevo') {
        const idActivo = parseInt(FV_ID_ACTIVO) || 0;

        // ── Badge de estado en el header del modal ─────────────────────────────
        const badgeModal = document.getElementById('fv-badge-estado-modal');
        if (badgeModal) {
            const st = (estado || '').toLowerCase().trim();
            const estadoMapModal = {
                'autorizado':       ['bg-success bg-opacity-10 text-success border border-success border-opacity-25',   'Autorizado'],
                'no_autorizado':    ['bg-danger  bg-opacity-10 text-danger  border border-danger  border-opacity-25',   'No autorizado'],
                'devuelta':         ['bg-danger  bg-opacity-10 text-danger  border border-danger  border-opacity-25',   'Devuelta'],
                'en_procesamiento': ['bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',  'En procesamiento'],
                'recibida':         ['bg-info    bg-opacity-10 text-info    border border-info    border-opacity-25',   'Recibida'],
                'borrador':         ['bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25', 'Borrador'],
                'anulado':          ['bg-danger  bg-opacity-10 text-danger  border border-danger  border-opacity-25',   'Anulado'],
            };
            if (st === 'nuevo' || idActivo === 0) {
                badgeModal.className = 'badge d-none ms-2';
                badgeModal.textContent = '';
            } else {
                const [cls, lbl] = estadoMapModal[st] ?? ['bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25', st];
                badgeModal.className = `badge ${cls} ms-2`;
                badgeModal.style.cssText = 'font-size:0.72rem;vertical-align:middle;';
                badgeModal.textContent = lbl;
            }
        }

        const btnSri = document.getElementById('m-btn-sri');
        const btnDuplicar  = document.getElementById('m-btn-duplicar');
        const btnRecibo    = document.getElementById('m-btn-recibo');
        const btnPdf       = document.getElementById('m-btn-pdf');
        const btnXml       = document.getElementById('m-btn-xml');
        const btnExcel     = document.getElementById('m-btn-excel');
        const btnCorreo    = document.getElementById('m-btn-correo');
        const btnWhatsapp  = document.getElementById('m-btn-whatsapp');
        const btnTicket    = document.getElementById('m-btn-ticket');
        const btnAnular    = document.getElementById('btnAnularFacturaModal');
        const vrs = document.querySelectorAll('.modal-body .vr'); // Separadores visuales

        // Si es nueva factura (ID 0), ocultar todo
        if (idActivo === 0) {
            if (btnSri) btnSri.classList.add('d-none');
            if (btnDuplicar) btnDuplicar.classList.add('d-none');
            if (btnRecibo) btnRecibo.classList.add('d-none');
            if (btnPdf) btnPdf.classList.add('d-none');
            if (btnXml) btnXml.classList.add('d-none');
            if (btnExcel) btnExcel.classList.add('d-none');
            if (btnCorreo) btnCorreo.classList.add('d-none');
            if (btnWhatsapp) btnWhatsapp.classList.add('d-none');
            if (btnTicket) btnTicket.classList.add('d-none');
            if (btnAnular) btnAnular.classList.add('d-none');
            vrs.forEach(v => v.classList.add('d-none'));
            // Factura NUEVA: garantizar el formulario editable. Si se venía de ver una
            // factura autorizada/anulada, sus controles quedaron deshabilitados y
            // form.reset() NO los rehabilita → el modal aparecía bloqueado "a veces".
            fvAplicarSoloLectura(true);
            return;
        }

        // Mostrar botones base (ID existente)
        if (btnSri) btnSri.classList.remove('d-none');
        if (btnDuplicar) btnDuplicar.classList.remove('d-none');
        if (btnRecibo) btnRecibo.classList.remove('d-none');
        if (btnPdf) btnPdf.classList.remove('d-none');
        if (btnXml) btnXml.classList.remove('d-none');
        if (btnExcel) btnExcel.classList.remove('d-none');
        if (btnCorreo) btnCorreo.classList.remove('d-none');
        if (btnWhatsapp) btnWhatsapp.classList.remove('d-none');
        if (btnTicket) btnTicket.classList.remove('d-none');
        vrs.forEach(v => v.classList.remove('d-none'));

        // Lógica de habilitación y visibilidad específica por Estado
        const st = (estado || '').toLowerCase().trim();
        const esAutorizado = st.includes('autorizado') || st.includes('autorizada');
        // Guardar el estado del documento activo para acciones (p. ej. generar recibo).
        window.FV_ESTADO_ACTIVO = st;

        if (btnDuplicar) btnDuplicar.disabled = false;
        // Recibo: disponible en cualquier factura guardada salvo anulada.
        if (btnRecibo) btnRecibo.disabled = st.includes('anulad');

        // Editar la ficha del cliente desde la factura: disponible en cualquier estado,
        // también autorizada (p. ej. corregir el correo para reenviarla). El XML ya
        // autorizado no cambia; en ese caso solo se refrescan los datos de contacto
        // (ver fvRefrescarDatosCliente). La barra que lo contiene se oculta sin cliente.
        const btnEditarClienteEstado = document.getElementById('m-btn-editar-cliente');
        if (btnEditarClienteEstado) btnEditarClienteEstado.classList.remove('d-none');
        if (btnPdf) btnPdf.disabled = false;
        if (btnCorreo) btnCorreo.disabled = !esAutorizado;
        if (btnWhatsapp) btnWhatsapp.disabled = !esAutorizado;

        // Botón SRI: oculto si ya está autorizado o si está ANULADO; visible en el resto.
        if (btnSri) {
            if (esAutorizado || st.includes('anulad')) {
                btnSri.classList.add('d-none');
                btnSri.disabled = true;
            } else {
                btnSri.classList.remove('d-none');
                btnSri.disabled = false;
                btnSri.title    = '';
            }
        }

        // Botón Anular: SOLO en estado autorizado y con permiso de actualizar (Centralizado)
        if (btnAnular) {
            // Permitimos 'autorizado' o 'autorizada' para cubrir variaciones locales
            if (esAutorizado && PERM_ACTUALIZAR) {
                btnAnular.classList.remove('d-none');
            } else {
                btnAnular.classList.add('d-none');
            }
        }

        // PDF: habilitado si hay cliente e ítems en la factura
        if (btnPdf) {
            const tieneCliente = !!(document.getElementById('m-id-cliente')?.value);
            const tieneItems = document.querySelectorAll('#m-tbodyDetalle tr.row-detalle').length > 0;
            btnPdf.disabled = !(tieneCliente && tieneItems);
            btnPdf.title = btnPdf.disabled ? 'Se requiere cliente e ítems para generar el PDF' : 'Exportar PDF';
        }
        if (btnXml) {
            const tieneCliente = !!(document.getElementById('m-id-cliente')?.value);
            const tieneItems = document.querySelectorAll('#m-tbodyDetalle tr.row-detalle').length > 0;
            btnXml.disabled = !(tieneCliente && tieneItems);
            btnXml.title = btnXml.disabled ? 'Se requiere cliente e ítems para exportar XML' : 'Exportar XML';
        }
        if (btnExcel) {
            const tieneCliente = !!(document.getElementById('m-id-cliente')?.value);
            const tieneItems = document.querySelectorAll('#m-tbodyDetalle tr.row-detalle').length > 0;
            btnExcel.disabled = !(tieneCliente && tieneItems);
            btnExcel.title = btnExcel.disabled ? 'Se requiere cliente e ítems para exportar Excel' : 'Exportar Excel';
        }

        // ”€”€ Lógica de Solo Lectura para la pestaña Factura de Venta ”€”€
        fvAplicarSoloLectura(st === 'borrador');
    }

    /**
     * Deja los botones del PIE del modal y el bloqueo de edición como quedarían si
     * se acabara de abrir una factura en ese estado, SIN cerrar el modal.
     *
     * Tras enviar al SRI el modal se queda abierto (antes se cerraba solo al
     * autorizar): el usuario sigue viendo el documento, la pestaña SRI y su
     * historial, pero el documento ya no es editable. fvActualizarEstadoBotones()
     * solo cubre la barra de acciones de arriba y los campos del formulario; el pie
     * (Guardar / Eliminar) y el lock de edición los monta abrirModalFacturaVer(),
     * que aquí no vuelve a pasar. Mismas reglas que allí.
     */
    function fvAplicarEstadoTrasSri(estadoDoc) {
        const st         = (estadoDoc || '').toLowerCase().trim();
        const esBorrador = st === 'borrador';
        const esAnulado  = st === 'anulado';
        const puedeEliminarForzado = ES_SUPERADMIN && !esBorrador && PERM_ELIMINAR;

        // Guardar: visible en borrador; ya emitido, solo con permiso de actualizar (el
        // vendedor y el asiento son lo único que admite). El texto (Guardar /
        // Actualizar) lo decide fvPintarBotonGuardar() según haya cambios sin guardar.
        const btnGuardar = document.getElementById('btnGuardarFacturaModal');
        if (btnGuardar) {
            if (esBorrador || (!esAnulado && PERM_ACTUALIZAR)) {
                btnGuardar.classList.remove('d-none');
            } else {
                btnGuardar.classList.add('d-none');
            }
        }
        fvPintarBotonGuardar(st);

        // Eliminar: solo borrador con permiso, o superadmin en cualquier estado.
        const btnElim = document.getElementById('btnEliminarFacturaModal');
        if (btnElim) {
            if ((esBorrador && PERM_ELIMINAR) || puedeEliminarForzado) {
                btnElim.classList.remove('d-none');
                btnElim.innerHTML = puedeEliminarForzado
                    ? '<i class="bi bi-trash3 me-1"></i> Eliminar (superadmin)'
                    : '<i class="bi bi-trash3 me-1"></i> Eliminar borrador';
                btnElim.title = puedeEliminarForzado
                    ? 'Elimina la factura aunque no esté en borrador. Solo superadmin.'
                    : '';
            } else {
                btnElim.classList.add('d-none');
            }
        }

        // Bloqueo de edición concurrente: una factura ya emitida no se edita, así que
        // se suelta el lock que se tomó cuando era borrador. Sin esto quedaría
        // retenido mientras el modal siga abierto y otro usuario vería la factura
        // "en uso" sin motivo (ver bloqueo-edicion.js).
        if (!esBorrador && typeof window.CMG_Bloqueo !== 'undefined') {
            window.CMG_Bloqueo.detener();
        }
    }

    // =====================================================================
    // Botón Guardar / Actualizar: "Actualizar" SOLO si la factura ya existe y el
    // usuario cambió algo respecto de lo que se cargó del servidor. Recién guardada
    // (o recién abierta) dice "Guardar".
    //
    // Antes el texto dependía del estado que traía el objeto con que se abría el
    // modal; tras guardar se reabre solo con {id} (sin estado) y caía en
    // "Actualizar" aunque no se hubiera tocado nada.
    // =====================================================================
    let FV_FIRMA_CARGADA = null;   // foto de lo editable al terminar de cargar la factura
    let FV_HAY_CAMBIOS   = false;
    let FV_TIMER_CAMBIOS = null;

    /** Lo editable de la factura, sin textos informativos (RUC, dirección, correo). */
    function fvFirmaEdicion() {
        const e = fvCapturarEstado();
        delete e.search_cliente;
        delete e.cliente_ruc;
        delete e.cliente_direccion;
        delete e.cliente_correo;
        delete e.cliente_tipo_id;
        delete e.cliente_nombre_tipo_id;
        e.placa = (document.getElementById('m-input-placa')?.value || '').trim();
        return JSON.stringify(e);
    }

    function fvPintarBotonGuardar(estado) {
        const btn = document.getElementById('btnGuardarFacturaModal');
        if (!btn) return;
        const existente  = (parseInt(FV_ID_ACTIVO) || 0) > 0;
        const actualizar = existente && FV_HAY_CAMBIOS;
        const st = (estado ?? window.FV_ESTADO_ACTIVO ?? '').toLowerCase().trim();
        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> ' + (actualizar ? 'Actualizar' : 'Guardar');
        btn.title = (existente && st && st !== 'borrador' && st !== 'nuevo')
            ? 'Guardar el vendedor de la factura y generar el asiento si no lo tiene'
            : (actualizar ? 'Guardar los cambios hechos en esta factura' : '');
    }

    /** Toma la foto de referencia: desde aquí, "sin cambios". */
    function fvMarcarSinCambios() {
        FV_FIRMA_CARGADA = (parseInt(FV_ID_ACTIVO) || 0) > 0 ? fvFirmaEdicion() : null;
        FV_HAY_CAMBIOS = false;
        fvPintarBotonGuardar();
    }

    function fvRevisarCambios() {
        if (FV_FIRMA_CARGADA === null || (parseInt(FV_ID_ACTIVO) || 0) === 0) return;
        const hay = fvFirmaEdicion() !== FV_FIRMA_CARGADA;
        if (hay !== FV_HAY_CAMBIOS) {
            FV_HAY_CAMBIOS = hay;
            fvPintarBotonGuardar();
        }
    }

    // Solo acciones del usuario (isTrusted): la carga de la factura dispara eventos
    // change por código y no debe contar como cambio. Se escucha en el documento
    // porque algunos desplegables (productos, clientes) se pintan fuera del modal.
    ['input', 'change', 'click'].forEach(tipo => {
        document.addEventListener(tipo, ev => {
            if (!ev.isTrusted || FV_FIRMA_CARGADA === null) return;
            if (!document.getElementById('modalNuevaFactura')?.classList.contains('show')) return;
            clearTimeout(FV_TIMER_CAMBIOS);
            FV_TIMER_CAMBIOS = setTimeout(fvRevisarCambios, 250);
        }, true);
    });

    /**
     * Aplica el modo lectura/edición a la pestaña de la factura.
     *   esBorrador = true  → formulario EDITABLE (borrador o factura nueva).
     *   esBorrador = false → formulario BLOQUEADO (autorizada/anulada).
     * Se llama también al abrir una factura nueva: si se venía de ver una factura no
     * editable, sus controles quedaron deshabilitados y form.reset() no los rehabilita.
     */
    function fvAplicarSoloLectura(esBorrador) {
        FV_ES_BORRADOR = esBorrador;
        // Factura emitida: el saldo de las líneas ya no aplica (ver fvMostrarSaldoFila).
        if (!esBorrador) document.querySelectorAll('#m-tbodyDetalle .span-saldo-info').forEach(el => el.classList.add('d-none'));
        const tabDetalle = document.getElementById('m-tab-detalle');
        if (!tabDetalle) return;

        // Habilitar/deshabilitar inputs, selects y textareas
        const controles = tabDetalle.querySelectorAll('input:not([type="hidden"]), select, textarea');
        controles.forEach(el => {
            if (el.id === 'm-select-vendedor') {
                el.disabled = false;
            } else if (el.closest('#m-tbodyDetalle') && el.tagName !== 'SELECT') {
                // Filas de ítems: readonly (no disabled) para poder seleccionar y copiar el texto.
                // Se respeta el readonly original (precio/descuento según la config de la empresa).
                if (el.dataset.roOrig === undefined) el.dataset.roOrig = el.readOnly ? '1' : '0';
                el.disabled = false;
                el.readOnly = !esBorrador || el.dataset.roOrig === '1';
            } else {
                el.disabled = !esBorrador;
            }
        });
        fvRefrescarTextoSelectsLectura();
        if (!esBorrador) {
            // Selects que se llenan de forma asíncrona (medida, lotes) terminan después.
            setTimeout(fvRefrescarTextoSelectsLectura, 500);
            setTimeout(fvRefrescarTextoSelectsLectura, 1500);
        }

        // Mostrar/ocultar botones de agregar (Productos, Info Adicional, Pagos)
        const btnAddProd = tabDetalle.querySelector('button[onclick="agregarFila()"]');
        if (btnAddProd) btnAddProd.classList.toggle('d-none', !esBorrador);

        const btnAddInfo = tabDetalle.querySelector('button[onclick="agregarInfoAdicional()"]');
        if (btnAddInfo) btnAddInfo.classList.toggle('d-none', !esBorrador);

        const btnAddPago = tabDetalle.querySelector('button[onclick="agregarFormaPago()"]');
        if (btnAddPago) btnAddPago.classList.toggle('d-none', !esBorrador);

        // Botón "+" de descuento rápido por línea: oculto si no es borrador, o si la
        // empresa ya tiene deshabilitada la edición manual de descuento.
        const btnsDescuento = tabDetalle.querySelectorAll('button[onclick="abrirModalDescuento(this)"]');
        btnsDescuento.forEach(btn => {
            btn.classList.toggle('d-none', !esBorrador || !EMPRESA_CONFIG.editar_descuento_factura);
        });
        // Enlace "(-) Descuento" de los totales (descuento de toda la factura): mismo criterio.
        const descGlobalEditable = esBorrador && !!EMPRESA_CONFIG.editar_descuento_factura;
        document.getElementById('m-link-descuento-global')?.classList.toggle('d-none', !descGlobalEditable);
        document.getElementById('m-txt-descuento-global')?.classList.toggle('d-none', descGlobalEditable);

        // Mostrar/ocultar botones de eliminación de filas (basureros)
        const trashBtns = tabDetalle.querySelectorAll('button.text-danger, button.btn-outline-danger');
        trashBtns.forEach(btn => {
            if (btn.id !== 'm-btn-pdf') {
                btn.classList.toggle('d-none', !esBorrador);
            }
        });

        // Botones de selección de métodos de pago (ej. "Transferencia")
        const paymentBtns = tabDetalle.querySelectorAll('#m-container-pagos button:not(.text-danger)');
        paymentBtns.forEach(btn => {
            btn.disabled = !esBorrador;
        });
    }

    /**
     * Un <select> (Lote, Caducidad, IVA, Medida...) nunca deja seleccionar su texto. Con la
     * factura en solo lectura se oculta y en su lugar se muestra el valor elegido como texto
     * seleccionable/copiable. En borrador se quita el texto y vuelve el select.
     */
    function fvRefrescarTextoSelectsLectura(ambito) {
        const raiz = ambito || document.getElementById('m-tbodyDetalle');
        if (!raiz) return;
        raiz.querySelectorAll('select').forEach(sel => {
            let span = sel.nextElementSibling;
            if (span && !span.classList.contains('fv-ro-txt')) span = null;
            if (FV_ES_BORRADOR) {
                if (span) span.remove();
                sel.classList.remove('fv-ro-oculto');
                return;
            }
            if (!span) {
                span = document.createElement('span');
                span.className = 'fv-ro-txt';
                sel.after(span);
            }
            span.textContent = sel.value !== '' ? (sel.selectedOptions[0]?.text || '') : '';
            sel.classList.add('fv-ro-oculto');
        });
    }

    /**
     * Limpia las pestañas de trazabilidad (Cobros, SRI, Auditoría).
     */
    function fvLimpiarTrazabilidad() {
        // Historial de Cobros
        const tbodyPagos = document.getElementById('fvPagoTbodyHistorial');
        if (tbodyPagos) tbodyPagos.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted"><i class="bi bi-info-circle me-1"></i> No se han registrado cobros para esta factura.</td></tr>';

        const elTotalFact = document.getElementById('fvPagoTotalFactura');
        if (elTotalFact) elTotalFact.textContent = '0.00';
        const elTotalCob = document.getElementById('fvPagoTotalCobrado');
        if (elTotalCob) elTotalCob.textContent = '0.00';
        const elTotalRet = document.getElementById('fvPagoTotalRetenciones');
        if (elTotalRet) elTotalRet.textContent = '0.00';
        const elTotalNC = document.getElementById('fvPagoTotalNC');
        if (elTotalNC) elTotalNC.textContent = '0.00';
        const elTotalND = document.getElementById('fvPagoTotalND');
        if (elTotalND) elTotalND.textContent = '0.00';
        const elSaldo = document.getElementById('fvPagoSaldoPendiente');
        if (elSaldo) elSaldo.textContent = '0.00';
        if (typeof _fvPintarSaldoFavor === 'function') _fvPintarSaldoFavor(0, 0, 0, 0, 0, 0);

        const cardReg = document.getElementById('fvPagoCardRegistro');
        if (cardReg) cardReg.classList.add('d-none');
        const alertPag = document.getElementById('fvPagoAlertaPagada');
        if (alertPag) alertPag.classList.add('d-none');
        const alertAnul = document.getElementById('fvPagoAlertaAnulada');
        if (alertAnul) alertAnul.classList.add('d-none');
        const alertNueva = document.getElementById('fvPagoAlertaNueva');
        if (alertNueva) alertNueva.classList.remove('d-none');
        const elSec = document.getElementById('fvPagoSecuencial');
        if (elSec) elSec.value = '';
        _fvSaldoPendiente    = 0;
        _fvIngresoDepsCargas = false; // Forzar recarga de catálogos al cambiar factura

        // Historial SRI
        const histSri = document.getElementById('sri-tbody-historial');
        if (histSri) histSri.innerHTML = '<tr><td colspan="5" class="text-center py-3 text-muted">Sin historial de envíos.</td></tr>';

        // Campos de anulación SRI
        const _nroDoc = document.getElementById('sri-numero-documento');
        if (_nroDoc) _nroDoc.value = '';
        const _identif = document.getElementById('sri-identificacion-cliente');
        if (_identif) _identif.value = '';
        const _correo = document.getElementById('sri-correo-cliente');
        if (_correo) _correo.value = '';
        // Anulación en el SRI: aviso y solicitudes son del documento anterior.
        document.getElementById('sri-aviso-anular-directo')?.classList.add('d-none');
        document.getElementById('sri-anulaciones-wrap')?.classList.add('d-none');
        window.FV_CAB_ACTIVA = null;

        // Timeline de Auditoría
        const containerAuditoria = document.getElementById('auditoriaTimelineVenta');
        if (containerAuditoria) containerAuditoria.innerHTML = '<div class="text-center py-4 text-muted small">No hay historial de cambios.</div>';

        // Etiquetas de Auditoría
        if (document.getElementById('m-lbl-creado-por')) document.getElementById('m-lbl-creado-por').textContent = '...';
        if (document.getElementById('m-lbl-actualizado-por')) document.getElementById('m-lbl-actualizado-por').textContent = '...';
    }

    function fvResetearModal() {
        FV_ocultarAvisoBloqueo();
        // Quitar pestañas de módulos relacionados de la factura anterior.
        fvLimpiarPestanhasRelacionadas();
        document.getElementById('formFacturaModal').reset();
        document.getElementById('m-tbodyDetalle').innerHTML = '';
        document.getElementById('m-id-cliente').value = '';
        const _tipoCl = document.getElementById('m-tipo-id-cliente');
        const _nomTipoCl = document.getElementById('m-nombre-tipo-id-cliente');
        if (_tipoCl) _tipoCl.value = '';
        if (_nomTipoCl) _nomTipoCl.value = '';
        fvMostrarTipoIdCliente('');
        document.getElementById('m-info-cliente').classList.add('d-none');
        document.getElementById('m-dropdown-clientes').classList.add('d-none');
        document.getElementById('m-search-cliente').value = '';
        FV_CLIENTE_FAV_AUTO = null;

        document.getElementById('m-tbody-info-adicional').innerHTML = '';
        agregarInfoAdicional();
        insertarInfoCajero();
        actualizarInfoVendedor(null);

        const triggerEl = document.querySelector('#tab-fv-venta-btn');
        if (triggerEl) {
            bootstrap.Tab.getInstance(triggerEl)?.show() || new bootstrap.Tab(triggerEl).show();
        }

        agregarFila();
        calcTotales();

        // Solo mostrar la pestaña de Venta en nueva factura
        document.querySelectorAll('#tabsFacturaVenta .nav-item').forEach((li, idx) => {
            if (idx === 0) li.classList.remove('d-none'); // Venta
            else li.classList.add('d-none'); // Otros
        });

        const selectPto = document.getElementById('m-select-puntos');
        if (selectPto && selectPto.value) {
            const opt = selectPto.options[selectPto.selectedIndex];
            if (opt) document.getElementById('m-id-establecimiento').value = opt.dataset.est || '';
        }
        const inputSec = document.getElementById('m-input-secuencial');
        if (inputSec) {
            inputSec.value = '';
            inputSec.placeholder = 'Cargando...';
        }

        // Limpiar badge de estado del header del modal
        const _badgeEstadoModal = document.getElementById('fv-badge-estado-modal');
        if (_badgeEstadoModal) { _badgeEstadoModal.className = 'badge d-none ms-2'; _badgeEstadoModal.textContent = ''; }

        // Limpiar estado de factura activa y controles del footer
        FV_ID_ACTIVO = 0;
        const _btnElim = document.getElementById('btnEliminarFacturaModal');
        const _btnGuardar = document.getElementById('btnGuardarFacturaModal');
        if (_btnElim) {
            _btnElim.classList.add('d-none');
            _btnElim.disabled = false;
            _btnElim.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar borrador';
        }
        if (_btnGuardar) {
            _btnGuardar.classList.remove('d-none');
            _btnGuardar.disabled = false;
        }
        // Sin factura cargada: no hay foto de referencia y el botón dice "Guardar"
        // (si se venía de una factura con cambios, el texto "Actualizar" no se arrastra).
        FV_FIRMA_CARGADA = null;
        FV_HAY_CAMBIOS = false;
        clearTimeout(FV_TIMER_CAMBIOS);
        fvPintarBotonGuardar('nuevo');

        // Resetear campos SRI
        const badgeSri = document.getElementById('sri-badge-estado');
        if (badgeSri) {
            badgeSri.className = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2';
            badgeSri.textContent = 'Sin enviar';
        }
        const fieldsSri = ['sri-clave-acceso', 'sri-ambiente', 'sri-tipo-emision', 'sri-numero-autorizacion', 'sri-fecha-autorizacion'];
        fieldsSri.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });

        // Limpiar trazabilidad (Cobros, Historial SRI, Auditoría)
        fvLimpiarTrazabilidad();

        // Restablecer título por defecto
        const tituloEl = document.querySelector('#modalNuevaFactura .modal-title');
        if (tituloEl) tituloEl.innerHTML = '<i class="bi bi-receipt-cutoff me-2"></i>Nueva factura de venta';

        // Actualizar estado de botones superiores
        fvActualizarEstadoBotones('nuevo');
    }

    function abrirModalFactura() {
        // Nueva factura: asegurar ID en cero y permitir carga normal del consecutivo
        FV_ID_ACTIVO = 0;
        document.getElementById('m-tbody-ruc-proveedor-preview')?.classList.remove('d-none');
        FV_FECHA_EMISION = null;
        FV_CLIENTE_RUC   = '';
        FV_BLOQUEAR_SECUENCIAL = false;

        // Verificar si hay un borrador guardado
        let borrador = null;
        try {
            const raw = localStorage.getItem(FV_STORAGE_KEY);
            if (raw) borrador = JSON.parse(raw);
        } catch (e) {}

        if (borrador && (borrador.id_cliente || borrador.detalles.length)) {
            const divAviso = document.createElement('div');
            divAviso.id = 'fv-borrador-aviso';
            divAviso.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;';
            const clienteName = borrador.search_cliente || 'desconocido';
            divAviso.innerHTML = `
                <div class="bg-white rounded-3 shadow-lg p-4" style="max-width:420px;width:90%;">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                        <h6 class="fw-bold mb-0">Factura sin guardar</h6>
                    </div>
                    <p class="small text-muted mb-4">Hay una factura en borrador del cliente <strong>${clienteName}</strong> que no fue guardada. ¿Qué desea hacer?</p>
                    <div class="d-flex gap-2 justify-content-end">
                        <button class="btn btn-sm btn-outline-secondary" id="fv-aviso-nueva">
                            <i class="bi bi-file-earmark-plus me-1"></i> Nueva factura
                        </button>
                        <button class="btn btn-sm btn-primary" id="fv-aviso-restaurar">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Cargar borrador
                        </button>
                    </div>
                </div>`;
            document.body.appendChild(divAviso);
            document.getElementById('fv-aviso-restaurar').onclick = () => {
                divAviso.remove();
                fvResetearModal();
                modalMain.show();
                document.getElementById('modalNuevaFactura').addEventListener('shown.bs.modal', function onShown() {
                    fvRestaurar(borrador);
                    this.removeEventListener('shown.bs.modal', onShown);
                });
            };
            document.getElementById('fv-aviso-nueva').onclick = () => {
                fvLimpiarBorrador();
                divAviso.remove();
                fvResetearModal();
                modalMain.show();
            };
            return;
        }

        // Sin borrador: apertura normal.
        // Los favoritos y el secuencial se aplican en shown.bs.modal (cubre todos los caminos).
        fvResetearModal();
        modalMain.show();
    }

    function syncSerie(idPunto) {
        if (!idPunto) return;
        const select = document.getElementById('m-select-puntos');
        const opt = select.options[select.selectedIndex];
        if (opt) {
            document.getElementById('m-id-establecimiento').value = opt.dataset.est || '';
        }
        cargarSecuencial(idPunto);
        // Otra serie puede ser de otro establecimiento, con otro modo de cálculo del IVA.
        calcTotales();
    }



    // --- ACCIONES BARRA ---
    async function enviarAlSri() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;
        // Números anteriores de la serie sin autorizar: se avisa antes de enviar (app.js).
        if (!(await CMG_confirmarSecuencialesAnteriores('modulos/factura-venta', id))) return;

        // Fecha de emisión distinta de hoy: el SRI solo recibe comprobantes del día, pero el
        // comprobante puede estar YA AUTORIZADO con esa fecha (enviado otro día, p. ej. desde
        // el sistema anterior). El servidor consulta primero la clave guardada y, si está
        // autorizada, la registra sin reenviar; si no, rechaza el envío por la fecha. Por eso
        // aquí no se bloquea: se avisa y se deja verificar.
        const hoy = CMG_fechaLocal();
        const fechaNoEsHoy = !!FV_FECHA_EMISION && FV_FECHA_EMISION !== hoy;
        if (fechaNoEsHoy) {
            const fechaFmt = FV_FECHA_EMISION.split('-').reverse().join('-');
            const hoyFmt   = hoy.split('-').reverse().join('-');
            const verificar = await Swal.fire({
                icon: 'warning',
                title: 'La fecha de emisión no es la de hoy',
                html: `<p>El SRI solo recibe comprobantes cuya fecha de emisión sea <strong>la fecha actual</strong>.</p>
                       <p class="mb-1">Fecha del documento: <code>${fechaFmt}</code></p>
                       <p class="mb-0">Fecha actual: <code>${hoyFmt}</code></p>
                       <hr class="my-2">
                       <small class="text-muted">Si este comprobante <strong>ya fue autorizado</strong> por el SRI con esa fecha,
                       pulse <strong>Verificar en el SRI</strong>: el sistema lo consultará con su clave de acceso y, si está
                       autorizado, lo registrará como autorizado sin volver a enviarlo. Si es un comprobante nuevo,
                       cancele, actualice la fecha de emisión a hoy y envíelo.</small>`,
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-search me-1"></i> Verificar en el SRI',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#f39c12',
            });
            if (!verificar.isConfirmed) return;
        }

        const confirmar = fechaNoEsHoy ? { isConfirmed: true } : await Swal.fire({
            icon: 'question',
            title: 'Enviar al SRI',
            html: 'Se firmará el comprobante con el certificado de la empresa y se enviará al SRI para su autorización.<br><small class="text-muted">Este proceso puede tardar unos segundos.</small>',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-cloud-arrow-up me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
        });
        if (!confirmar.isConfirmed) return;

        // Mostrar progreso
        CMG_sriEsperando(); // cuenta regresiva del tiempo máximo + "Seguir en segundo plano" (app.js)

        try {
            const fd = new FormData();
            fd.append('id', id);

            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/enviar-sri-ajax`, {
                method: 'POST',
                body: fd,
            });
            const json = await resp.json();

            // ── Actualizar estado inmediatamente ───────────────────────────────
            // estadoSri  = respuesta del SRI (devuelta, no_autorizado, en_procesamiento, autorizado, error…)
            //              SOLO se usa para la pestaña SRI (columna estado_sri del documento).
            // estadoDoc  = estado real del DOCUMENTO. El documento únicamente pasa a 'autorizado'
            //              cuando el SRI autoriza; en cualquier otra respuesta permanece en 'borrador'
            //              para que siga apareciendo en los avisos del navbar y conserve su estado.
            const estadoSri = (json.estado || (json.ok ? 'autorizado' : 'error')).toLowerCase();
            const estadoDoc = (json.ok && estadoSri === 'autorizado') ? 'autorizado' : 'borrador';

            // 1. Pestaña SRI: refleja la respuesta real del SRI (estado_sri)
            fvActualizarPestanhaSri({
                estado_sri:          estadoSri,
                numero_autorizacion: json.numero_autorizacion || '',
                fecha_autorizacion:  json.fecha_autorizacion  || '',
                mensajes_sri:        json.errores?.length ? JSON.stringify(json.errores) : null,
            });
            // Botones y badge del header: reflejan el estado del DOCUMENTO, no el del SRI
            fvActualizarEstadoBotones(estadoDoc);
            // Pie del modal (Guardar/Eliminar) y lock de edición: el modal ya no se
            // cierra al autorizar, así que hay que dejarlo coherente con el estado.
            fvAplicarEstadoTrasSri(estadoDoc);
            fvCargarHistorialSri(id);

            // 2. Actualizar la fila de la tabla de fondo de forma síncrona con el estado
            //    del DOCUMENTO (borrador/autorizado), para que data-row, el badge visible y
            //    el conteo de avisos del navbar permanezcan consistentes con la base de datos.
            (function fvActualizarFilaTabla(idVenta, estado) {
                const clsMap = {
                    'autorizado':       'bg-success bg-opacity-10 text-success border-success',
                    'no_autorizado':    'bg-danger  bg-opacity-10 text-danger  border-danger',
                    'devuelta':         'bg-danger  bg-opacity-10 text-danger  border-danger',
                    'en_procesamiento': 'bg-warning bg-opacity-10 text-warning border-warning',
                    'anulado':          'bg-danger  bg-opacity-10 text-danger  border-danger',
                    'borrador':         'bg-secondary bg-opacity-10 text-secondary border-secondary',
                };
                const cls   = clsMap[estado] || 'bg-primary bg-opacity-10 text-primary border-primary';
                const label = estado.charAt(0).toUpperCase() + estado.slice(1).replace('_', ' ');

                document.querySelectorAll('tr.factura-row').forEach(row => {
                    try {
                        const d = JSON.parse(row.dataset.row || '{}');
                        if (parseInt(d.id) !== idVenta) return;

                        // Actualizar data-row para que abrirModalFacturaVer reciba el estado correcto
                        d.estado = estado;

                        // Si el SRI autorizó y el correo salió, reflejar estado_correo = 'enviado'
                        if (json.estado_correo === 'enviado') {
                            d.estado_correo = 'enviado';
                            const tdCorreo = row.querySelector('td[data-col="estado_correo"]');
                            if (tdCorreo) {
                                tdCorreo.innerHTML =
                                    `<span class="badge bg-success bg-opacity-10 text-success border-success border border-opacity-25">Enviado</span>`;
                            }
                        }

                        row.dataset.row = JSON.stringify(d);

                        // Actualizar badge visible en la celda
                        const tdEstado = row.querySelector('td[data-col="estado"]');
                        if (tdEstado) {
                            tdEstado.innerHTML =
                                `<span class="badge ${cls} border border-opacity-25">${label}</span>`;
                        }
                    } catch (e) { /* fila sin data-row válido */ }
                });
            })(id, estadoDoc);

            // 3. Refrescar el contador de "facturas en borrador" del navbar, ya que
            //    el documento devuelto/no autorizado SIGUE en borrador y debe contarse.
            if (typeof window.updateFacturasBorradorBadge === 'function') {
                window.updateFacturasBorradorBadge();
            }

            // ── Preservar el ORDENAMIENTO al salir del mensaje / cerrar el modal ──
            // En CUALQUIER resultado del SRI (autorizado o rechazado), cuando el
            // usuario cierre el mensaje o el modal la tabla debe recargarse
            // MANTENIENDO el orden (sort), la dirección y la página vigentes según
            // sus preferencias. Capturamos el orden actual y lo re-aplicamos al
            // refrescar, y armamos el refresco en el evento de cierre del modal:
            // así cubre tanto el cierre automático tras autorizar como el cierre
            // manual tras un rechazo. Se arma una sola vez por intento (once + dedupe).
            const _fvSortPrev  = window.FV_currentSort || 'fecha_emision';
            const _fvDirPrev   = window.FV_currentDir  || 'DESC';
            // Copia de la lista completa de criterios: si el usuario tenía el listado
            // ordenado por varias columnas, restaurar solo la principal lo perdería.
            const _fvSortsPrev = (window.FV_currentSorts || []).slice();
            const _fvPagePrev  = window.FV_currentPage || 1;
            const _fvModalEl   = document.getElementById('modalNuevaFactura');
            const refrescarPreservandoOrden = () => {
                // Re-aplicar el orden capturado por si algún flujo lo hubiera alterado
                window.FV_currentSort  = _fvSortPrev;
                window.FV_currentDir   = _fvDirPrev;
                window.FV_currentSorts = _fvSortsPrev;
                if (typeof window.FV_fetchSearch === 'function') {
                    window.FV_fetchSearch(_fvPagePrev);
                }
            };
            if (_fvModalEl) {
                if (_fvModalEl._fvRefrescoOrden) {
                    _fvModalEl.removeEventListener('hidden.bs.modal', _fvModalEl._fvRefrescoOrden);
                }
                _fvModalEl._fvRefrescoOrden = refrescarPreservandoOrden;
                _fvModalEl.addEventListener('hidden.bs.modal', refrescarPreservandoOrden, { once: true });
            }

            if (json.ok) {
                // El modal NO se cierra: la factura queda a la vista con su número de
                // autorización y su pestaña SRI, solo que bloqueada para edición
                // (fvActualizarEstadoBotones → fvAplicarSoloLectura, más el pie que
                // ajusta fvAplicarEstadoTrasSri). La fila de la tabla de fondo ya se
                // actualizó arriba, y el refresco que preserva el orden queda armado
                // en hidden.bs.modal para cuando el usuario cierre el modal.
                Swal.fire({
                    icon: 'success',
                    title: 'Autorizado',
                    text: 'Comprobante autorizado por el SRI.',
                    confirmButtonColor: '#0d6efd',
                });
            } else {
                let errHtml = `<p class="text-danger">${json.mensaje || 'Error al enviar.'}</p>`;
                if (json.errores?.length) {
                    errHtml += '<ul class="text-start small mt-2">';
                    json.errores.forEach(e => {
                        errHtml += `<li><strong>[${e.tipo || 'ERROR'}]</strong> ${e.mensaje || ''}`;
                        if (e.info) errHtml += `<br><small class="text-muted">${e.info}</small>`;
                        errHtml += '</li>';
                    });
                    errHtml += '</ul>';
                }
                Swal.fire({
                    icon: 'error',
                    title: 'No autorizado',
                    html: errHtml,
                    confirmButtonColor: '#dc3545',
                });
            }
        } catch (err) {
            fvCargarHistorialSri(id);
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'No se pudo conectar con el servidor.'
            });
        }
    }

    /**
     * Actualiza los campos de la pestaña SRI con los datos del comprobante.
     * Llama también desde abrirModalFacturaVer para rellenar al abrir.
     */
    function fvActualizarPestanhaSri(data = {}) {
        // Badge de estado
        const badge = document.getElementById('sri-badge-estado');
        if (badge) {
            const estado = (data.estado_sri || data.estado || 'pendiente').toLowerCase();
            const map = {
                'autorizado': ['bg-success bg-opacity-10 text-success border-success', 'Autorizado'],
                'no_autorizado': ['bg-danger bg-opacity-10 text-danger border-danger', 'No autorizado'],
                'devuelta': ['bg-danger bg-opacity-10 text-danger border-danger', 'Devuelta'],
                'en_procesamiento': ['bg-warning bg-opacity-10 text-warning border-warning', 'En procesamiento'],
                'recibida': ['bg-info bg-opacity-10 text-info border-info', 'Recibida'],
                'enviando': ['bg-primary bg-opacity-10 text-primary border-primary', 'Enviando'],
                'error': ['bg-danger bg-opacity-10 text-danger border-danger', 'Error'],
                'pendiente': ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Sin enviar'],
            };
            const [cls, lbl] = map[estado] ?? map['pendiente'];
            badge.className = `badge ${cls} border border-opacity-25 px-2`;
            badge.textContent = lbl;
        }

        // Número de autorización
        const elAut = document.getElementById('sri-numero-autorizacion');
        if (elAut && data.numero_autorizacion != null) elAut.value = data.numero_autorizacion;

        // Fecha de autorización
        const elFecha = document.getElementById('sri-fecha-autorizacion');
        if (elFecha && data.fecha_autorizacion) {
            try {
                const d = new Date(data.fecha_autorizacion);
                elFecha.value = isNaN(d) ? data.fecha_autorizacion :
                    d.toLocaleDateString('es-EC', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    });
            } catch {
                elFecha.value = data.fecha_autorizacion;
            }
        }

    }

    // ”€”€ Historial SRI ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€

    // ── Anulación en el SRI desde el botón Anular (docs/diseno/anulacion-sri-fase1.md) ──

    function fvAnEsc(t) {
        return String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    /** Primer correo válido de un texto con varios (separados por espacio, coma o punto y coma). */
    function fvPrimerCorreo(texto) {
        return String(texto || '').split(/[\s,;]+/).find(c => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c)) || '';
    }

    /**
     * Pestaña SRI: aviso «puede anular directamente con el botón Anular» y la tabla de
     * solicitudes de anulación enviadas al SRI. El aviso solo aparece en facturas
     * autorizadas de producción.
     */
    async function fvCargarAnulacionesSri(id, cab) {
        const aviso = document.getElementById('sri-aviso-anular-directo');
        const wrap = document.getElementById('sri-anulaciones-wrap');
        const tbody = document.getElementById('sri-tbody-anulaciones');
        if (aviso) { aviso.classList.add('d-none'); aviso.innerHTML = ''; }
        if (wrap) wrap.classList.add('d-none');
        if (!id || !tbody) return;

        let json;
        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/historialAnulacionSriAjax?id=${encodeURIComponent(id)}`);
            json = await resp.json();
        } catch (e) { return; }
        if (!json || !json.ok || String(FV_ID_ACTIVO) !== String(id)) return;

        const filas = json.historial || [];
        if (filas.length) {
            const colores = {
                completada: 'success', enviada: 'success', anulada_sri: 'warning', procesando: 'primary',
                error_verificar: 'warning', rechazada_sri: 'danger', pendiente_receptor: 'info', sin_efecto: 'secondary',
            };
            tbody.innerHTML = filas.map(h => {
                const c = colores[h.estado] || 'secondary';
                const det = [h.mensaje_sri, h.mensaje_sistema].filter(Boolean).map(fvAnEsc).join('<br><span class="text-muted">') +
                    (h.mensaje_sri && h.mensaje_sistema ? '</span>' : '');
                return `<tr>
                    <td class="ps-2">${fvAnEsc(h.created_at)}</td>
                    <td>${fvAnEsc(h.usuario_nombre || '')}</td>
                    <td><span class="badge bg-${c} bg-opacity-10 text-${c} border border-${c} border-opacity-25">${fvAnEsc(h.estado_texto)}</span></td>
                    <td style="white-space:normal;">${det || '<span class="text-muted">—</span>'}
                        <div class="text-muted" style="font-size:.7rem;">Receptor: ${fvAnEsc(h.identificacion_receptor || '')} · ${fvAnEsc(h.correo_receptor || '')}</div></td>
                </tr>`;
            }).join('');
            if (wrap) wrap.classList.remove('d-none');
        }

        const esAutorizadaProd = String(cab?.estado || '').toLowerCase() === 'autorizado' && String(cab?.tipo_ambiente || '') === '2';
        if (!aviso || !esAutorizadaProd || !json.habilitada) return;

        let html;
        if (json.credenciales) {
            html = `<div class="fv-aviso-anular-llamativo d-flex align-items-center gap-2 p-2 rounded-3 bg-success bg-opacity-10 border border-success border-2 shadow-sm">
                        <div class="d-flex align-items-center justify-content-center rounded-circle bg-success text-white flex-shrink-0" style="width:34px;height:34px;">
                            <i class="bi bi-lightning-charge-fill fs-5"></i>
                        </div>
                        <div class="text-success-emphasis" style="font-size:.85rem;line-height:1.3;">
                            <div class="fw-bold text-uppercase" style="letter-spacing:.02em;">Anulación directa en el SRI</div>
                            Puede anular esta factura <strong>directamente con el botón
                            <span class="badge bg-white text-warning-emphasis border border-warning align-middle"><i class="bi bi-slash-circle me-1"></i>Anular</span></strong>:
                            el sistema la anula primero en el SRI y luego aquí, <strong>sin entrar al portal</strong>.
                        </div>
                    </div>`;
            const correos = String(cab?.cliente_email || '').split(/[\s,;]+/).filter(c => c.includes('@'));
            if (correos.length > 1) {
                html += `<div class="text-muted mt-1"><i class="bi bi-envelope me-1"></i>El cliente tiene varios correos: al SRI se envía solo el primero (${fvAnEsc(fvPrimerCorreo(cab.cliente_email))}).</div>`;
            }
        } else {
            html = '<i class="bi bi-key text-secondary me-1"></i>'
                + 'Para anular en el SRI desde el sistema, registre la clave del SRI en <strong>Descargas SRI → Contraseña SRI</strong>. Mientras tanto, anúlela en el portal del SRI y luego pulse Anular.';
        }
        aviso.innerHTML = html;
        aviso.classList.remove('d-none');
        // Si la pestaña SRI ya está a la vista (se cargó estando abierta), parpadea ahora.
        if (document.getElementById('m-tab-respuestas-sri')?.classList.contains('active')) fvParpadearAvisoAnular();
    }

    /** Hace parpadear unos segundos el aviso «Anulación directa en el SRI» (si está visible). */
    function fvParpadearAvisoAnular() {
        const caja = document.querySelector('#sri-aviso-anular-directo:not(.d-none) .fv-aviso-anular-llamativo');
        if (!caja) return;
        caja.classList.remove('fv-parpadea');
        void caja.offsetWidth; // reinicia la animación
        caja.classList.add('fv-parpadea');
    }

    // Cada vez que se abre la pestaña SRI del modal.
    document.addEventListener('shown.bs.tab', (ev) => {
        const destino = ev.target?.getAttribute('data-bs-target') || ev.target?.getAttribute('href') || '';
        if (destino === '#m-tab-respuestas-sri') fvParpadearAvisoAnular();
    });

    /**
     * Botón Anular con anulación en el SRI: confirma con los datos que se enviarán, muestra
     * el avance del portal y el resultado. Devuelve true si la factura quedó anulada.
     */
    async function fvAnularEnSri(prep) {
        const d = prep.datos || {};
        const completar = prep.modo === 'completar_sistema';
        const filas = [
            ['Tipo de comprobante', d.tipo_comprobante], ['Fecha autorización', d.fecha_autorizacion],
            ['Clave de acceso', d.clave_acceso], ['Identificación receptor', d.identificacion_receptor],
        ].map(([k, v]) => `<tr><td class="text-muted pe-2 text-nowrap">${k}</td><td class="font-monospace text-break">${fvAnEsc(v)}</td></tr>`).join('');
        const sinCorreo = !completar && !d.correo_receptor;

        const conf = await Swal.fire({
            title: completar ? '¿Anular en el sistema?' : '¿Anular en el SRI y en el sistema?',
            html: completar
                ? `${fvAnEsc(prep.mensaje)}<br>Se marcará como ANULADA y se reintegrará el stock al inventario.`
                : `<div class="text-start small">
                     <div class="alert alert-warning py-2 mb-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>
                       Se anulará <strong>primero en el SRI</strong> y luego en el sistema (stock, asiento y cobros). <strong>No se puede revertir.</strong></div>
                     <div class="fw-bold mb-1">Datos que se enviarán al SRI${d.numero ? ' — factura ' + fvAnEsc(d.numero) : ''}:</div>
                     <table class="table table-sm mb-1"><tbody>${filas}
                       <tr><td class="text-muted pe-2 text-nowrap">Correo receptor</td><td>${sinCorreo
                           ? '<input type="email" id="fv-anular-correo" class="form-control form-control-sm" placeholder="El cliente no tiene correo: escriba uno">'
                           : fvAnEsc(d.correo_receptor)}</td></tr>
                     </tbody></table>
                   </div>`,
            icon: 'warning',
            width: 620,
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            target: document.getElementById('modalNuevaFactura'),
            preConfirm: () => {
                if (!sinCorreo) return true;
                const v = (document.getElementById('fv-anular-correo')?.value || '').trim();
                if (!fvPrimerCorreo(v)) { Swal.showValidationMessage('Escriba un correo válido del receptor.'); return false; }
                return fvPrimerCorreo(v);
            }
        });
        if (!conf.isConfirmed) return false;

        const fd = new FormData();
        fd.append('id', FV_ID_ACTIVO);
        fd.append('token_guardado', window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : '');
        if (sinCorreo && typeof conf.value === 'string') fd.append('correo_receptor', conf.value);

        Swal.fire({
            title: completar ? 'Anulando en el sistema...' : 'Anulando en el SRI...',
            html: '<div id="fv-anular-progreso" class="small text-muted">Conectando con el SRI...</div>'
                + '<div class="progress mt-2" style="height:6px;"><div id="fv-anular-barra" class="progress-bar" style="width:5%"></div></div>'
                + '<div class="small text-muted mt-2">No cierre esta ventana; puede tardar hasta un par de minutos.</div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: () => Swal.showLoading()
        });

        let fin = null;
        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/anularEnSriAjax`, { method: 'POST', body: fd });
            const reader = resp.body.getReader();
            const dec = new TextDecoder();
            let buf = '';
            while (true) {
                const { value, done } = await reader.read();
                if (done) break;
                buf += dec.decode(value, { stream: true });
                let p;
                while ((p = buf.indexOf('\n')) >= 0) {
                    const linea = buf.slice(0, p).trim();
                    buf = buf.slice(p + 1);
                    if (!linea) continue;
                    let ev; try { ev = JSON.parse(linea); } catch (e) { continue; }
                    if (ev.type === 'progress') {
                        const t = document.getElementById('fv-anular-progreso'); if (t) t.textContent = ev.message || '';
                        const b = document.getElementById('fv-anular-barra'); if (b) b.style.width = Math.max(5, Math.min(100, ev.pct || 0)) + '%';
                    } else if (ev.type === 'finish') {
                        fin = ev;
                    }
                }
            }
            if (!fin && buf.trim()) { try { fin = JSON.parse(buf.trim()); } catch (e) {} }
        } catch (err) {
            console.error(err);
        }

        if (!fin) {
            await Swal.fire({
                icon: 'warning', title: 'Sin respuesta',
                text: 'Se perdió la conexión mientras se anulaba. No vuelva a pulsar Anular todavía: abra la factura en unos minutos y revise «Solicitudes de anulación en el SRI» en la pestaña SRI.',
                target: document.getElementById('modalNuevaFactura')
            });
            return false;
        }
        if (fin.ok && fin.estado === 'completada') {
            await Swal.fire({
                icon: 'success', title: 'Anulada', timer: 4000,
                html: 'Factura anulada <strong>en el SRI y en el sistema</strong>. Inventario reintegrado.'
                    + (fin.mensaje_sri ? `<div class="small text-muted mt-2">SRI: ${fvAnEsc(fin.mensaje_sri)}</div>` : ''),
                target: document.getElementById('modalNuevaFactura')
            });
            return true;
        }
        const avisoEstado = ['error_verificar', 'anulada_sri', 'procesando', 'enviada', 'pendiente_receptor'].includes(fin.estado);
        await Swal.fire({
            icon: avisoEstado ? 'warning' : 'error',
            title: avisoEstado ? 'Anulación pendiente' : 'No se anuló',
            text: fin.mensaje || 'No se pudo completar la anulación.',
            confirmButtonColor: '#d33',
            target: document.getElementById('modalNuevaFactura')
        });
        if (FV_ID_ACTIVO) fvCargarAnulacionesSri(FV_ID_ACTIVO, window.FV_CAB_ACTIVA || null);
        return false;
    }

    async function fvCargarHistorialSri(id) {
        const tbody = document.getElementById('sri-tbody-historial');
        if (!tbody || !id) return;

        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-2 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando...</td></tr>';

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getHistorialSriAjax?id=${id}&tipo=factura_venta`);
            const json = await resp.json();

            if (!json.ok || !json.data.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-3 text-muted small">Sin historial de envíos.</td></tr>';
                return;
            }

            const accionMap = {
                'enviando': ['bg-primary', 'bi-cloud-arrow-up', 'Enviando'],
                'recibida': ['bg-info', 'bi-check-circle', 'Recibida'],
                'devuelta': ['bg-danger', 'bi-x-circle', 'Devuelta'],
                'autorizado': ['bg-success', 'bi-patch-check-fill', 'Autorizado'],
                'no_autorizado': ['bg-danger', 'bi-patch-minus', 'No autorizado'],
                'en_procesamiento': ['bg-warning', 'bi-hourglass-split', 'En proceso'],
                'error': ['bg-danger', 'bi-exclamation-triangle', 'Error'],
            };

            tbody.innerHTML = json.data.map(row => {
                const [bgCls, icon, lbl] = accionMap[row.accion] ?? ['bg-secondary', 'bi-question', row.accion];
                const esPruebas = row.tipo_ambiente === '1';
                const ambienteLbl = esPruebas ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem;">PRUEBAS</span>' :
                    '<span class=”badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25” style=”font-size:0.65rem;”>PRODUCCIÓN</span>';

                // Detalle: mensaje + errores del json
                let detalle = row.mensaje || '';
                if (row.detalle_json) {
                    try {
                        const errs = JSON.parse(row.detalle_json);
                        if (Array.isArray(errs) && errs.length) {
                            detalle += '<ul class="mb-0 ps-3 mt-1" style="font-size:0.7rem;">';
                            errs.forEach(e => {
                                detalle += `<li><strong>[${e.tipo||e.id||''}]</strong> ${e.mensaje||''} ${e.info ? '<br><em class="text-muted">'+e.info+'</em>' : ''}</li>`;
                            });
                            detalle += '</ul>';
                        }
                    } catch (e) {}
                }
                if (row.numero_autorizacion && row.accion === 'autorizado') {
                    detalle += `<div class="font-monospace mt-1" style="font-size:0.65rem;word-break:break-all;">${row.numero_autorizacion}</div>`;
                }

                return `<tr>
                    <td class="ps-2 py-1 text-nowrap" style="font-size:0.72rem;">${row.created_at}</td>
                    <td class="py-1">${ambienteLbl}</td>
                    <td class="py-1"><span class="badge ${bgCls} bg-opacity-10 text-${bgCls.replace('bg-','')} border border-${bgCls.replace('bg-','')} border-opacity-25" style="font-size:0.65rem;"><i class="bi ${icon} me-1"></i>${lbl}</span></td>
                    <td class="py-1" style="font-size:0.72rem;">${detalle}</td>
                </tr>`;
            }).join('');

        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-2 text-danger small">Error al cargar historial.</td></tr>';
        }
    }

    async function fvEliminarLogSri(idLog) {
        const confirm = await Swal.fire({
            title: '��¿Eliminar registro?',
            text: 'Se eliminara este registro del historial de envios (solo disponible en ambiente de pruebas).',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-trash me-2"></i>Si, eliminar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#dc3545',
        });
        if (!confirm.isConfirmed) return;

        try {
            const fd = new FormData();
            fd.append('id', idLog);
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/eliminarLogSriAjax`, {
                method: 'POST',
                body: fd
            });
            const json = await resp.json();
            if (json.ok) {
                fvCargarHistorialSri(FV_ID_ACTIVO);
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: json.mensaje || 'No se pudo eliminar.'
                });
            }
        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Error de conexión.'
            });
        }
    }

    // ”€”€ fin Historial SRI ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€

    async function generarReciboVenta() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;

        const modalEl  = document.getElementById('modalNuevaFactura');
        const estado   = (window.FV_ESTADO_ACTIVO || '').toLowerCase();
        const esBorrador = estado.includes('borrador');
        let accion = 'dejar';

        if (esBorrador) {
            // Borrador: preguntar si eliminar la factura o dejarla en borrador.
            const r = await Swal.fire({
                icon: 'question',
                title: 'Generar recibo de venta',
                html: 'Esta factura está en <strong>borrador</strong>.<br>Al emitir el recibo, ¿qué deseas hacer con la factura?',
                showDenyButton: true,
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-trash me-1"></i> Eliminar factura',
                denyButtonText: 'Dejar en borrador',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc3545',
                denyButtonColor: '#6c757d',
                target: modalEl,
            });
            if (r.isDismissed) return;                 // Cancelar
            accion = r.isConfirmed ? 'eliminar' : 'dejar';
        } else {
            // Autorizada u otro estado: confirmar; la factura no se modifica.
            const r = await Swal.fire({
                icon: 'question',
                title: 'Generar recibo de venta',
                html: 'Se emitirá un <strong>recibo de venta</strong> a partir de esta factura.<br><small class="text-muted">La factura no se modifica.</small>',
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-receipt me-1"></i> Emitir recibo',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#0d6efd',
                target: modalEl,
            });
            if (!r.isConfirmed) return;
        }

        Swal.fire({
            title: 'Generando recibo...',
            allowOutsideClick: false,
            target: modalEl,
            didOpen: () => Swal.showLoading(),
        });

        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('accion', accion);
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/generarReciboAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.ok) {
                Swal.fire({
                    icon: 'success',
                    title: 'Recibo emitido',
                    text: json.mensaje,
                    confirmButtonColor: '#0d6efd',
                    target: modalEl,
                }).then(() => {
                    // Si se eliminó la factura, cerrar el modal y refrescar preservando el orden.
                    if (json.factura_eliminada) {
                        const modalInst = bootstrap.Modal.getInstance(modalEl);
                        const refrescar = () => { if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1); };
                        if (modalInst) {
                            modalEl.addEventListener('hidden.bs.modal', refrescar, { once: true });
                            modalInst.hide();
                        } else {
                            refrescar();
                        }
                    }
                });
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo generar', text: json.mensaje || 'Error al generar el recibo.', target: modalEl });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: modalEl });
        }
    }

    function duplicarFactura() {
        if (!FV_ID_ACTIVO) return;

        // Obtener el número de la factura actual antes de limpiar o resetear
        const inputSec = document.getElementById('m-input-secuencial');
        const secuencialActual = inputSec ? inputSec.value : '';
        const selPunto = document.getElementById('m-select-puntos');
        let serieActual = '';
        if (selPunto && selPunto.selectedIndex >= 0) {
            const opt = selPunto.options[selPunto.selectedIndex];
            if (opt) {
                const codEst = opt.dataset.codEst || '';
                const codPunto = opt.dataset.codPunto || '';
                if (codEst && codPunto) {
                    serieActual = `${codEst}-${codPunto}-`;
                } else {
                    serieActual = opt.textContent.trim() + '-';
                }
            }
        }
        const numeroFacturaCompleto = (serieActual + secuencialActual) || 'actual';

        const ejecutarDuplicacion = () => {
            // 1. Resetear ID para que sea una nueva factura
            FV_ID_ACTIVO = 0;

            // 2. Permitir carga de secuencial para la nueva factura
            FV_BLOQUEAR_SECUENCIAL = false;

            // 3. Cambiar fecha a hoy
            const fechaInput = document.querySelector('#formFacturaModal [name="fecha_emision"]');
            if (fechaInput) {
                const hoy = CMG_fechaLocal();
                fechaInput.value = hoy;
            }

            // 4. Cambiar título del modal para reflejar duplicación
            const tituloEl = document.querySelector('#modalNuevaFactura .modal-title');
            if (tituloEl) {
                tituloEl.innerHTML = `<i class="bi bi-copy me-2 text-warning"></i>Nueva factura <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 ms-2">Duplicada de ${numeroFacturaCompleto}</span>`;
            }

            // 5. Cargar nuevo secuencial para el punto de emisión seleccionado
            if (selPunto && selPunto.value) {
                cargarSecuencial(selPunto.value);
            }

            // 6. Ocultar botón eliminar y mostrar botón guardar
            const _btnElim = document.getElementById('btnEliminarFacturaModal');
            const _btnGuardar = document.getElementById('btnGuardarFacturaModal');
            if (_btnElim) _btnElim.classList.add('d-none');
            if (_btnGuardar) _btnGuardar.classList.remove('d-none');
            FV_FIRMA_CARGADA = null;
            FV_HAY_CAMBIOS = false;
            fvPintarBotonGuardar('nuevo');

            // 7. Resetear campos SRI y Trazabilidad Completa
            const fieldsSri = ['sri-clave-acceso', 'sri-numero-autorizacion', 'sri-fecha-autorizacion'];
            fieldsSri.forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            const badgeSri = document.getElementById('sri-badge-estado');
            if (badgeSri) {
                badgeSri.className = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2';
                badgeSri.textContent = 'Sin enviar';
            }

            fvLimpiarTrazabilidad();

            // 8. Forzar cambio a pestaña de detalle
            const triggerEl = document.querySelector('#tab-fv-venta-btn');
            if (triggerEl) {
                bootstrap.Tab.getInstance(triggerEl)?.show() || new bootstrap.Tab(triggerEl).show();
            }

            // 9. Habilitar todos los campos del formulario como una nueva factura normal
            const tabDetalle = document.getElementById('m-tab-detalle');
            if (tabDetalle) {
                const controles = tabDetalle.querySelectorAll('input:not([type="hidden"]), select, textarea');
                controles.forEach(el => {
                    el.disabled = false;
                });

                // Mostrar botones de agregar y eliminar filas (Productos, Info Adicional, Pagos)
                const btnAddProd = tabDetalle.querySelector('button[onclick="agregarFila()"]');
                if (btnAddProd) btnAddProd.classList.remove('d-none');

                const btnAddInfo = tabDetalle.querySelector('button[onclick="agregarInfoAdicional()"]');
                if (btnAddInfo) btnAddInfo.classList.remove('d-none');

                const btnAddPago = tabDetalle.querySelector('button[onclick="agregarFormaPago()"]');
                if (btnAddPago) btnAddPago.classList.remove('d-none');

                const trashBtns = tabDetalle.querySelectorAll('button.text-danger, button.btn-outline-danger');
                trashBtns.forEach(btn => {
                    if (btn.id !== 'm-btn-pdf') {
                        btn.classList.remove('d-none');
                    }
                });

                const paymentBtns = tabDetalle.querySelectorAll('#m-container-pagos button:not(.text-danger)');
                paymentBtns.forEach(btn => {
                    btn.disabled = false;
                });
            }

            // 10. Actualizar estado de botones superiores
            fvActualizarEstadoBotones('nuevo');

            if (window.Swal) {
                const Toast = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true
                });
                Toast.fire({
                    icon: 'success',
                    title: 'Factura lista como nueva duplicación.'
                });
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: '¿Duplicar Factura?',
                text: `Se va a duplicar la información de la factura ${numeroFacturaCompleto} en una nueva factura normal. Los campos se habilitarán para su edición.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Sí, duplicar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    ejecutarDuplicacion();
                }
            });
        } else {
            if (confirm(`¿Desea duplicar la información de la factura ${numeroFacturaCompleto} en una nueva factura?`)) {
                ejecutarDuplicacion();
            }
        }
    }

    function exportarPdf() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;
        const url = `${B_URL}/${RUTA_MODULO}/exportar-pdf-ajax?id=${id}`;
        CMG_pdfDocumento(url);
    }

    function exportarXml() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;
        const url = `${B_URL}/${RUTA_MODULO}/exportar-xml-ajax?id=${id}`;
        CMG_descargar(url);
    }

    function exportarExcel() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;
        const url = `${B_URL}/${RUTA_MODULO}/exportar-excel-ajax?id=${id}`;
        CMG_descargar(url);
    }

    async function imprimirTicket() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getFacturaAjax?id=${id}&presentacion=1`);
            const json = await resp.json();
            if (!json.ok) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: json.error || 'No se pudo cargar la factura.'
                });
                return;
            }

            const cab = json.cabecera;
            const detalles = json.detalles || [];
            const pagos = json.pagos || [];

            const num = `${cab.establecimiento || '000'}-${cab.punto_emision || '000'}-${String(cab.secuencial || '').padStart(9, '0')}`;
            const fecha = cab.fecha_emision ? (() => {
                const d = new Date(cab.fecha_emision);
                return isNaN(d) ? cab.fecha_emision : d.toLocaleDateString('es-EC', {
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric'
                });
            })() : '';

            const fmt = (n) => parseFloat(n || 0).toFixed(2);
            const esc = (s) => String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');

            // Totales: se usan los valores PERSISTIDOS de la cabecera (misma fuente
            // de verdad que el PDF y el modal para un documento ya guardado), no una
            // suma en vivo de las líneas. Sumar el IVA línea por línea puede diferir
            // 1-5 centavos del total real cuando la empresa calcula el IVA sobre el
            // subtotal (ver FacturaVentaPdfService) — así la tirilla nunca muestra un
            // total distinto al que ve el usuario en el modal o en el PDF.
            const subtotal = parseFloat(cab.total_sin_impuestos) || 0;
            const totalDescuento = parseFloat(cab.total_descuento) || 0;
            const totalIce = parseFloat(cab.total_ice) || 0;
            const propinaVal = parseFloat(cab.propina) || 0;
            const total = parseFloat(cab.importe_total) || 0;

            // Desglose de IVA por tarifa: se reconstruye desde los impuestos
            // REALMENTE guardados por línea y se absorbe en el grupo de mayor IVA el
            // desfase de redondeo (1-5 centavos) contra el total real — mismo
            // criterio que ya usan el modal y el PDF.
            const impMap = {};
            detalles.forEach(d => {
                (d.impuestos || []).forEach(imp => {
                    if (String(imp.codigo_impuesto) !== '2') return; // solo IVA
                    const lbl = `IVA ${parseFloat(imp.tarifa||0).toFixed(0)}%`;
                    impMap[lbl] = r2((impMap[lbl] || 0) + parseFloat(imp.valor || 0));
                });
            });
            const ivaObjetivo = r2(total - subtotal - totalIce - propinaVal);
            const sumaIvaActual = r2(Object.values(impMap).reduce((s, v) => s + v, 0));
            const desfaseIva = r2(ivaObjetivo - sumaIvaActual);
            if (Math.abs(desfaseIva) >= 0.01 && Math.abs(desfaseIva) <= 0.05) {
                let lblMax = null, ivaMax = -Infinity;
                Object.entries(impMap).forEach(([k, v]) => { if (v > ivaMax) { ivaMax = v; lblMax = k; } });
                if (lblMax !== null) impMap[lblMax] = r2(impMap[lblMax] + desfaseIva);
            }

            const logoHtml = EMPRESA_INFO.logo ?
                `<img src="${B_URL}/${EMPRESA_INFO.logo}" style="max-width:120px;max-height:60px;margin-bottom:4px;">` :
                '';

            // Datos de autorización SRI: solo si la factura ya está autorizada
            // (misma fuente que la pestaña SRI del modal: clave_acceso/numero_autorizacion,
            // con fallback a clave_acceso igual que en el resto del módulo).
            const claveAcceso = cab.numero_autorizacion || cab.clave_acceso || '';
            const fechaAutorizacion = cab.fecha_autorizacion ? (() => {
                const d = new Date(cab.fecha_autorizacion);
                return isNaN(d) ? cab.fecha_autorizacion : d.toLocaleString('es-EC', {
                    day: '2-digit', month: '2-digit', year: 'numeric',
                    hour: '2-digit', minute: '2-digit'
                });
            })() : '';
            const ambienteAut = parseInt(cab.tipo_ambiente) === 2 ? 'PRODUCCIÓN' : 'PRUEBAS';
            const autorizacionHtml = claveAcceso ? `
                <hr class="sep">
                <div class="center" style="font-size:10px;">NÚMERO DE AUTORIZACIÓN</div>
                <div class="center" style="font-size:9px;word-break:break-all;">${esc(claveAcceso)}</div>
                ${fechaAutorizacion ? `<div class="center" style="font-size:10px;">Fecha Aut.: ${esc(fechaAutorizacion)}</div>` : ''}
                <div class="center" style="font-size:10px;">Ambiente: ${ambienteAut}</div>
            ` : '';

            const lineas = detalles.map(d => {
                const cant = parseFloat(d.cantidad || 1);
                const pu = parseFloat(d.precio_unitario || 0);
                const desc = parseFloat(d.descuento || 0);
                const tot = parseFloat(d.precio_total_sin_impuesto || 0);
                const ivaPct = (d.impuestos && d.impuestos[0]) ? parseFloat(d.impuestos[0].tarifa || 0).toFixed(0) : '0';
                return `<tr>
                    <td colspan="2">${esc(d.descripcion)}</td>
                </tr>
                <tr>
                    <td class="sub">${fmt(cant)} x $${fmt(pu)}${desc > 0 ? ` desc.$${fmt(desc)}` : ''} (IVA ${ivaPct}%)</td>
                    <td class="num bold">$${fmt(tot)}</td>
                </tr>`;
            }).join('<tr><td colspan="2"><hr></td></tr>');

            const ivaLineas = Object.entries(impMap).map(([lbl, val]) =>
                `<tr><td>${lbl}</td><td class="num">$${fmt(val)}</td></tr>`
            ).join('');

            const html = `<!DOCTYPE html><html lang="es"><head>
                <meta charset="UTF-8">
                <title>Ticket - ${esc(num)}</title>
<?php require MVC_APP . "/views/partials/tirilla_estilos.php"; ?>
            </head><body>
                <div class="center">
                    ${logoHtml}
                    <h2>${esc(EMPRESA_INFO.nombre_comercial || EMPRESA_INFO.nombre)}</h2>
                    <h3>RUC: ${esc(EMPRESA_INFO.ruc)}</h3>
                    ${EMPRESA_INFO.direccion ? `<h3>${esc(EMPRESA_INFO.direccion)}</h3>` : ''}
                    ${EMPRESA_INFO.telefono  ? `<h3>Tel: ${esc(EMPRESA_INFO.telefono)}</h3>` : ''}
                </div>
                <hr class="sep">
                <div class="center bold" style="font-size:12px;">FACTURA DE VENTA</div>
                <div class="center">No. ${esc(num)}</div>
                <div class="center">Fecha: ${esc(fecha)}</div>
                ${autorizacionHtml}
                <hr class="sep">
                <table class="t-datos"><colgroup><col class="col-etq"><col></colgroup>
                    <tr><td class="bold">Cliente:</td><td>${esc(cab.cliente_nombre)}</td></tr>
                    <tr><td class="bold">RUC/CI:</td><td>${esc(cab.cliente_ruc)}</td></tr>
                    ${cab.cliente_direccion ? `<tr><td class="bold">Dir:</td><td>${esc(cab.cliente_direccion)}</td></tr>` : ''}
                </table>
                <hr class="sep">
                <table class="t-detalle"><colgroup><col><col class="col-num"></colgroup><tbody>${lineas}</tbody></table>
                <hr class="sep">
                <table class="t-totales"><colgroup><col><col class="col-num"></colgroup>
                    <tr><td>Subtotal sin imp.</td><td class="num">$${fmt(subtotal)}</td></tr>
                    ${totalDescuento > 0 ? `<tr><td>Descuento</td><td class="num">-$${fmt(totalDescuento)}</td></tr>` : ''}
                    ${ivaLineas}
                    ${totalIce > 0 ? `<tr><td>ICE</td><td class="num">$${fmt(totalIce)}</td></tr>` : ''}
                    ${parseFloat(cab.propina||0) > 0 ? `<tr><td>Servicio</td><td class="num">$${fmt(cab.propina)}</td></tr>` : ''}
                    <tr><td>TOTAL</td><td class="num">$${fmt(total)}</td></tr>
                </table>
                ${cab.observaciones ? `<hr class="sep"><div style="font-size:10px;">${esc(cab.observaciones)}</div>` : ''}
                <hr class="sep">
                <div class="center" style="font-size:10px;">¡Gracias por su compra!</div>
                <div class="feed"></div>
                <script>
<?php require MVC_APP . '/views/partials/tirilla_script.php'; ?>
<\/script>
            </body></html>`;

            const win = window.open('', '_blank', 'width=320,height=600,scrollbars=yes');
            if (!win) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Bloqueado',
                    text: 'Permite ventanas emergentes para imprimir el ticket.'
                });
                return;
            }
            win.document.write(html);
            win.document.close();
        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'No se pudo generar el ticket.'
            });
        }
    }

    async function enviarPorCorreo() {
        const id = parseInt(FV_ID_ACTIVO) || 0;
        if (!id) return;

        // Obtener el correo actual del cliente de la interfaz
        const mailLbl = document.getElementById('m-lbl-cliente-correo');
        const correoActual = mailLbl && mailLbl.textContent !== 'Sin correo registrado' ? mailLbl.textContent : '';

        const { value: correos, isConfirmed } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correos electrónicos (separados por coma o espacio)',
            inputValue: correoActual,
            target: document.getElementById('modalNuevaFactura'),
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-send me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            inputValidator: (value) => {
                if (!value.trim()) {
                    return 'Debes ingresar al menos un correo válido!';
                }
            }
        });

        if (!isConfirmed) return;

        // Mostrar Swal de carga
        Swal.fire({
            title: 'Enviando correo...',
            text: 'Por favor espera',
            allowOutsideClick: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: () => {
                Swal.showLoading();
            }
        });

        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correos', correos);

            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/reenviarCorreoAjax`, {
                method: 'POST',
                body: fd
            });
            const textResponse = await resp.text();
            
            let json;
            try {
                json = JSON.parse(textResponse);
            } catch(err) {
                console.error("RAW RESPONSE:", textResponse);
                Swal.fire({
                    icon: 'error',
                    title: 'Respuesta inválida',
                    html: '<pre style="text-align:left; max-height:200px; overflow:auto;">' + textResponse.substring(0, 500) + '</pre>',
                    target: document.getElementById('modalNuevaFactura')
                });
                return;
            }

            if (json.ok) {
                Swal.fire({
                    icon: 'success',
                    title: '¡Enviado!',
                    text: json.mensaje,
                    timer: 2500,
                    showConfirmButton: false
                });
                // Refrescar la tabla (preservando el orden) para que el badge
                // "Correo" refleje el nuevo estado 'enviado' al cerrar el modal.
                if (typeof window.FV_fetchSearch === 'function') {
                    window.FV_fetchSearch(window.FV_currentPage || 1);
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: json.mensaje || 'No se pudo enviar el correo.'
                });
            }
        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Error de conexión al enviar el correo.'
            });
        }
    }

    // --- CLIENTE SEARCH INLINE ---
    const inputSearchCliente = document.getElementById('m-search-cliente');
    const dropdownClientes = document.getElementById('m-dropdown-clientes');

    if (inputSearchCliente) {
        // Backspace / Delete limpia el cliente seleccionado
        inputSearchCliente.addEventListener('keydown', (e) => {
            const idInput = document.getElementById('m-id-cliente');
            if ((e.key === 'Backspace' || e.key === 'Delete') && idInput && idInput.value) {
                idInput.value = '';
                inputSearchCliente.value = '';
                const _tId = document.getElementById('m-tipo-id-cliente');
                const _nTId = document.getElementById('m-nombre-tipo-id-cliente');
                if (_tId) _tId.value = '';
                if (_nTId) _nTId.value = '';
                fvMostrarTipoIdCliente('');
                document.getElementById('m-info-cliente').classList.add('d-none');


                dropdownClientes.classList.add('d-none');
                actualizarInfoCorreoCliente('');
                FV_CLIENTE_FAV_AUTO = null;
                fvMarcarEstrellaCliente();
                e.preventDefault();
            }
        });
    }

    // --- CLIENTE POR DEFECTO (favorito del usuario) ---
    // Se guarda como cualquier favorito (usuarios_preferencias, por usuario y empresa,
    // campo id_cliente) y llega en APP_FAVORITOS. En una factura NUEVA sin cliente se
    // trae por el mismo buscador (getClientesAjax, solo clientes activos) y se coloca con
    // seleccionarCliente(), igual que si el usuario lo hubiera elegido.
    const FV_MODULO_FAV = <?= json_encode(str_replace('-', '_', basename($rutaModulo))) ?>;
    // id del cliente que se puso SOLO por ser el favorito: con nada más en la factura, el
    // auto-guardado no lo toma como "factura sin guardar" (ver fvAutoGuardar).
    let FV_CLIENTE_FAV_AUTO = null;

    function fvIdClienteFavorito() {
        if (typeof APP_FAVORITOS === 'undefined') return '';
        const v = APP_FAVORITOS['id_cliente'];
        return (v == null) ? '' : String(v).trim();
    }

    function fvMarcarEstrellaCliente() {
        const estrella = document.getElementById('fv-fav-cliente');
        if (!estrella) return;
        const fav = fvIdClienteFavorito();
        const actual = document.getElementById('m-id-cliente')?.value || '';
        const activa = fav !== '' && String(actual) === fav;
        estrella.classList.toggle('bi-star-fill', activa);
        estrella.classList.toggle('text-warning', activa);
        estrella.classList.toggle('bi-star', !activa);
        estrella.classList.toggle('text-muted', !activa);
        estrella.title = activa
            ? 'Este es su cliente por defecto (clic para quitarlo)'
            : 'Cliente por defecto: márquelo con la estrella y aparecerá en cada factura nueva';
    }

    document.getElementById('fv-fav-cliente')?.addEventListener('click', async () => {
        const fav = fvIdClienteFavorito();
        const actual = String(document.getElementById('m-id-cliente')?.value || '');
        if (!actual && !fav) {
            Swal.fire({ toast: true, position: 'top-end', icon: 'info', showConfirmButton: false, timer: 2500,
                title: 'Seleccione primero el cliente que quiere dejar por defecto.' });
            return;
        }
        // Clic sobre el favorito (o sin cliente elegido) = quitarlo.
        const quitar = !actual || actual === fav;
        const fd = new FormData();
        fd.append('modulo', FV_MODULO_FAV);
        fd.append('campo', 'id_cliente');
        fd.append('valor', quitar ? '' : actual);
        try {
            const resp = await fetch(typeof APP_FAVORITOS_URL !== 'undefined' ? APP_FAVORITOS_URL : `${B_URL}/Preferencias/guardarAjax`, {
                method: 'POST', body: fd
            });
            const res = await resp.json();
            if (!res.ok) throw new Error(res.error || 'No se pudo guardar.');
            if (typeof APP_FAVORITOS !== 'undefined') {
                if (quitar) delete APP_FAVORITOS['id_cliente'];
                else APP_FAVORITOS['id_cliente'] = actual;
            }
            fvMarcarEstrellaCliente();
            Swal.fire({ toast: true, position: 'top-end', icon: quitar ? 'info' : 'success', showConfirmButton: false, timer: 2000,
                title: quitar ? 'Cliente por defecto quitado' : 'Cliente por defecto guardado' });
        } catch (err) {
            console.error('Cliente por defecto:', err);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar el cliente por defecto.' });
        }
    });

    /**
     * Factura NUEVA: pone el cliente favorito si la factura aún no tiene cliente. Se
     * revisa de nuevo al volver la respuesta, porque mientras tanto pudo llenarse por otro
     * camino (borrador restaurado, "Facturar desde pedido") o el usuario pudo empezar a
     * escribir otro cliente: en esos casos no se toca nada.
     */
    async function fvAplicarClienteFavorito() {
        const fav = fvIdClienteFavorito();
        if (!fav || !/^\d+$/.test(fav)) return;
        const sigueLibre = () => (parseInt(FV_ID_ACTIVO) || 0) === 0
            && document.getElementById('modalNuevaFactura')?.classList.contains('show')
            && !document.getElementById('m-id-cliente')?.value
            && !(document.getElementById('m-search-cliente')?.value || '').trim();
        if (!sigueLibre()) return;
        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getClientesAjax?q=${encodeURIComponent('id:' + fav)}`);
            const json = await resp.json();
            const c = (json.data || []).find(x => String(x.id) === fav);
            // Cliente eliminado o inactivo: la factura queda sin cliente, como siempre.
            if (!c || !sigueLibre()) return;
            seleccionarCliente(c);
            FV_CLIENTE_FAV_AUTO = String(c.id);
        } catch (err) {
            console.error('No se pudo cargar el cliente por defecto:', err);
        }
    }

    if (inputSearchCliente) {

        inputSearchCliente.addEventListener('input', debounce(async (e) => {
            const q = e.target.value.trim();
            if (q.length < 2) {
                dropdownClientes.classList.add('d-none');
                return;
            }

            try {
                const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getClientesAjax?q=${encodeURIComponent(q)}`);
                const json = await resp.json();

                dropdownClientes.innerHTML = '';
                if (json.data && json.data.length > 0) {
                    json.data.forEach(c => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action py-2 border-start-0 border-end-0';
                        btn.innerHTML = `
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold small text-primary">${c.nombre}</span>
                                <span class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <span class="badge bg-light text-dark border x-small">${c.identificacion}</span>
                                    ${c.nombre_tipo_id ? `<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 x-small">${c.nombre_tipo_id}</span>` : ''}
                                </span>
                            </div>
                            <div class="x-small text-muted text-truncate"><i class="bi bi-geo-alt me-1"></i>${c.direccion || 'Sin dirección'}</div>
                        `;
                        // Usamos mousedown para que se ejecute antes del click global que cierra el dropdown
                        btn.onmousedown = (evt) => {
                            evt.preventDefault();
                            seleccionarCliente(c);
                        };
                        dropdownClientes.appendChild(btn);
                    });
                    dropdownClientes.classList.remove('d-none');
                } else {
                    dropdownClientes.innerHTML = '<div class="list-group-item small text-muted">No se encontraron resultados</div>';
                    dropdownClientes.classList.remove('d-none');
                }
            } catch (err) {
                console.error('Error al buscar clientes', err);
            }
        }, 300));
    }

    /** Solo bloquea si hay una factura realmente cargada (id>0) y autorizada; una
     *  factura nueva sin guardar nunca cuenta como autorizada aunque queden
     *  restos de FV_ESTADO_ACTIVO de la última factura que se vio. */
    function fvFacturaEstaAutorizada() {
        return (parseInt(FV_ID_ACTIVO) || 0) > 0
            && !!window.FV_ESTADO_ACTIVO
            && window.FV_ESTADO_ACTIVO.includes('autorizad');
    }

    /**
     * «Editar» de la línea de datos del cliente: abre la ficha del cliente (el mismo
     * modal de Clientes) encima de la factura. Al guardar, clientes_modal.js queda abierto
     * (se cierra con su botón Cerrar) y emite 'clienteGuardado'; el listener de arriba refresca la línea con
     * fvRefrescarDatosCliente(). Solo aparece con permiso de actualizar en Clientes; está
     * disponible en cualquier estado de la factura, también autorizada.
     */
    let fvAbriendoCliente = false;
    async function editarDatosCliente() {
        if (fvAbriendoCliente) return;

        const idCliente = document.getElementById('m-id-cliente')?.value;
        if (!idCliente || typeof window.abrirModalClienteEditar !== 'function') return;

        fvAbriendoCliente = true;
        try {
            const resp = await fetch(`${B_URL}/modulos/clientes/getAjax?id=${encodeURIComponent(idCliente)}`);
            const json = await resp.json();
            if (!json.ok || !json.data) {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'No se pudo cargar el cliente.' });
                return;
            }
            // La ficha no se cierra sola al guardar: se cierra con su botón Cerrar.
            await window.abrirModalClienteEditar(json.data);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo abrir la ficha del cliente.' });
        } finally {
            fvAbriendoCliente = false;
        }
    }

    /**
     * Refresca en la factura los DATOS del cliente ya elegido después de editar su ficha
     * (nombre, identificación, tipo, dirección, teléfono y correo). A diferencia de
     * seleccionarCliente(), no toca vendedor, días de crédito ni forma de pago SRI: eso
     * ya pudo ajustarlo el usuario en esta factura y corregir un teléfono no debe pisarlo.
     */
    function fvRefrescarDatosCliente(c, soloContacto = false) {
        if (!c) return;
        const set = (id, txt) => { const el = document.getElementById(id); if (el) el.textContent = txt; };
        const val = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };

        // Factura autorizada: el comprobante ya salió con su nombre, identificación e
        // información adicional, y eso no se toca. Solo se refrescan dirección, teléfono y
        // correo (el correo es el que se usa al reenviar la factura).
        if (soloContacto) {
            set('m-lbl-cliente-direccion', c.direccion || 'No especificada');
            set('m-lbl-cliente-telefono', c.telefono || 'Sin teléfono registrado');
            set('m-lbl-cliente-correo', c.email || 'Sin correo registrado');
            val('sri-correo-cliente', c.email || '');
            return;
        }

        if (c.nombre) val('m-search-cliente', c.nombre);
        if (c.identificacion) {
            set('m-lbl-cliente-ruc', c.identificacion);
            val('sri-identificacion-cliente', c.identificacion);
        }
        if (c.tipo_id !== undefined) val('m-tipo-id-cliente', c.tipo_id || '');
        if (c.nombre_tipo_id !== undefined) {
            val('m-nombre-tipo-id-cliente', c.nombre_tipo_id || '');
            fvMostrarTipoIdCliente(c.nombre_tipo_id);
        }
        set('m-lbl-cliente-direccion', c.direccion || 'No especificada');
        set('m-lbl-cliente-telefono', c.telefono || 'Sin teléfono registrado');
        set('m-lbl-cliente-correo', c.email || 'Sin correo registrado');
        val('sri-correo-cliente', c.email || '');
        actualizarInfoCorreoCliente(c.email || '');
    }

    /**
     * Muestra (o esconde, si el cliente no tiene tipo) el tipo de identificación
     * justo después de la identificación en la barra de datos del cliente.
     */
    function fvMostrarTipoIdCliente(nombreTipo) {
        const el = document.getElementById('m-lbl-cliente-tipo-id');
        if (!el) return;
        const txt = (nombreTipo || '').trim();
        el.textContent = txt;
        el.classList.toggle('d-none', txt === '');
    }

    function seleccionarCliente(c) {
        const idInput = document.getElementById('m-id-cliente');
        const searchInput = document.getElementById('m-search-cliente');
        const infoBar = document.getElementById('m-info-cliente');
        const rucLbl = document.getElementById('m-lbl-cliente-ruc');
        const dirLbl = document.getElementById('m-lbl-cliente-direccion');
        const telLbl = document.getElementById('m-lbl-cliente-telefono');
        const mailLbl = document.getElementById('m-lbl-cliente-correo');

        if (idInput) idInput.value = c.id || '';
        if (searchInput) searchInput.value = c.nombre || '';

        // Guardar tipo_id para validar límite consumidor final al facturar
        const tipoIdInput = document.getElementById('m-tipo-id-cliente');
        const nombreTipoIdInput = document.getElementById('m-nombre-tipo-id-cliente');
        if (tipoIdInput) tipoIdInput.value = c.tipo_id || '';
        if (nombreTipoIdInput) nombreTipoIdInput.value = c.nombre_tipo_id || '';

        if (rucLbl) rucLbl.textContent = c.identificacion || '';
        fvMostrarTipoIdCliente(c.nombre_tipo_id);
        if (dirLbl) dirLbl.textContent = c.direccion || 'No especificada';
        if (telLbl) telLbl.textContent = c.telefono || 'Sin teléfono registrado';
        if (mailLbl) mailLbl.textContent = c.email || 'Sin correo registrado';
        if (infoBar) infoBar.classList.remove('d-none');
        const btnEditarCliente = document.getElementById('m-btn-editar-cliente');
        if (btnEditarCliente) btnEditarCliente.classList.toggle('d-none', !(c && c.id));

        // Insertar o actualizar fila de correo en info adicional
        actualizarInfoCorreoCliente(c.email || '');

        // Campos de la pestaña SRI (usados como default al "Enviar por correo" y en la
        // consulta de comprobantes): solo se llenaban al cargar el documento; si se
        // cambiaba el cliente en la misma edición quedaban con los datos del anterior.
        const elCorreoSri = document.getElementById('sri-correo-cliente');
        if (elCorreoSri) elCorreoSri.value = c.email || '';
        const elIdentifSri = document.getElementById('sri-identificacion-cliente');
        if (elIdentifSri) elIdentifSri.value = c.identificacion || '';

        // Autocompletar datos del cliente
        const selVendedor = document.getElementById('m-select-vendedor');
        const inDiasCredito = document.getElementById('m-input-dias-credito');

        if (selVendedor && c.id_vendedor) {
            selVendedor.value = c.id_vendedor;
            actualizarInfoVendedor(selVendedor);
        }
        if (inDiasCredito) inDiasCredito.value = c.plazo || 0;


        if (dropdownClientes) dropdownClientes.classList.add('d-none');

        // Seleccionar la forma de pago SRI predeterminada.
        // Precedencia: forma del CLIENTE → FAVORITO del usuario → default de EMPRESA.
        // (El favorito manda sobre el default de empresa.)
        const favPagoSri = (typeof APP_FAVORITOS !== 'undefined'
            && APP_FAVORITOS['id_forma_pago_sri'] != null
            && APP_FAVORITOS['id_forma_pago_sri'] !== '')
            ? APP_FAVORITOS['id_forma_pago_sri'] : null;
        // El cliente y la empresa guardan el ID de formas_pago_sri (data-id de la opción);
        // el favorito guarda el CÓDIGO SRI (value del select). Se cruza cada uno SOLO por
        // su campo: varios ids coinciden con el código de OTRA forma (id 20 "Sin utilización"
        // vs. código 20 "Otros con utilización", id 17 "Tarjeta de crédito" vs. código 17
        // "Dinero electrónico"…) y mezclar ambos elegía la forma equivocada.
        const selectPagoSri = document.getElementById('m-select-pago-sri');
        if (selectPagoSri) {
            const candidatos = [
                ['data-id', c.id_forma_pago_sri],
                ['value',   favPagoSri],
                ['data-id', EMPRESA_CONFIG.id_forma_pago_sri_def],
            ];
            for (const [campo, valor] of candidatos) {
                if (valor == null || valor === '') continue;
                const objetivo = String(valor);
                const opt = Array.from(selectPagoSri.options).find(o =>
                    o.value !== '' && (campo === 'value' ? o.value : o.getAttribute('data-id')) === objetivo);
                if (opt) {
                    selectPagoSri.value = opt.value;
                    selectPagoSri.dispatchEvent(new Event('change'));
                    break;
                }
            }
        }

        // Elegido a mano (o por otro camino): ya no es "solo el favorito puesto solo".
        // fvAplicarClienteFavorito() lo vuelve a marcar justo después de llamar aquí.
        FV_CLIENTE_FAV_AUTO = null;
        fvMarcarEstrellaCliente();

        // Pasar el cursor al buscador de productos en la primera fila
        setTimeout(() => {
            const firstProductInput = document.querySelector('#m-tbodyDetalle tr:first-child .input-descripcion');
            if (firstProductInput) {
                firstProductInput.focus();
            }
        }, 100);
    }

    function editarClienteActual() {
        const id = document.getElementById('m-id-cliente').value;
        if (!id) return;
        Swal.fire({
            icon: 'info',
            title: 'Editar Cliente',
            text: 'Redirigiendo a edición de cliente ID: ' + id,
            confirmButtonColor: '#0d6efd'
        });
    }

    document.addEventListener('click', (e) => {
        if (inputSearchCliente && !inputSearchCliente.contains(e.target) && !dropdownClientes.contains(e.target)) {
            dropdownClientes.classList.add('d-none');
        }
    });

    function abrirModalCrearCliente() {
        Swal.fire({
            icon: 'info',
            title: 'Nuevo Cliente',
            text: 'Funcionalidad para crear cliente rápido estará disponible pronto.',
            confirmButtonColor: '#0d6efd'
        });
    }

    // --- FICHA DEL PRODUCTO EN CADA FILA (ícono ⓘ) ---
    // La tarjeta vive en public/js/components/ficha_producto_fila.js (compartida con Recibos).
    function fvPintarInfoProducto(row, info) {
        if (typeof window.CMG_pintarInfoProducto === 'function') window.CMG_pintarInfoProducto(row, info);
    }

    // --- SALDO DE LA LÍNEA (debajo de la descripción) ---
    // Con lector de códigos de barras el Enter elige el producto al instante y la lista
    // del buscador (donde también sale el saldo) se cierra sin verse: por eso el saldo
    // queda en la propia línea. Solo productos inventariables, con "La facturación afecta
    // al inventario" y en borrador; valor null = esconderlo (servicio, libre, sin producto).
    function fvLineaMuestraSaldo(row) {
        const inv = row.dataset.inventariable;
        return !!EMPRESA_CONFIG.facturacion_inventario && FV_ES_BORRADOR
            && !!row.querySelector('.input-id-producto')?.value
            && (inv === true || inv === 'true' || inv === '1' || inv === 't')
            && (row.dataset.tipoProduccion || '01') !== '02';
    }
    function fvMostrarSaldoFila(row, valor) {
        const cont = row.querySelector('.span-saldo-info');
        const lbl  = row.querySelector('.lbl-saldo-valor');
        if (!cont || !lbl) return;
        if (valor === null || valor === undefined || !fvLineaMuestraSaldo(row)) {
            cont.classList.add('d-none');
            return;
        }
        if (valor === '...') {
            lbl.textContent = '...';
            lbl.classList.remove('text-success', 'text-danger');
        } else {
            const v = parseFloat(valor) || 0;
            lbl.textContent = v.toFixed(2);
            lbl.classList.toggle('text-success', v > 0);
            lbl.classList.toggle('text-danger', v <= 0);
        }
        cont.classList.remove('d-none');
    }

    // --- ÍTEMS ---
    function agregarFila() {
        const tbody = document.getElementById('m-tbodyDetalle');
        const tr = document.createElement('tr');
        tr.className = 'row-detalle';
        tr.innerHTML = `
            <td class="ps-3">
                <input type="text" class="form-control form-control-sm input-detalle input-codigo" placeholder="C\u00f3digo"
                    title="${EMPRESA_CONFIG.facturacion_libre ? 'Si el c\u00f3digo ya existe en el cat\u00e1logo, se autocompleta la descripci\u00f3n' : 'Buscar por c\u00f3digo'}">
            </td>
            <td class="position-relative">
                <textarea rows="2" class="form-control form-control-sm input-detalle input-descripcion" style="resize:none; overflow:auto; line-height:1.15;" placeholder="${EMPRESA_CONFIG.facturacion_libre ? 'Escribe o busca un producto/servicio...' : 'Buscar producto o escanee c\u00f3digo...'}"
                    title="${EMPRESA_CONFIG.facturacion_libre ? 'Modo libre: puedes escribir directamente o seleccionar del cat\u00e1logo' : ''}"></textarea>
                <input type="hidden" class="input-id-producto">
                <input type="hidden" class="input-casillero">
                <input type="hidden" class="input-codigo-auxiliar">
                <input type="hidden" class="input-id-variante">
                <input type="hidden" class="input-es-libre" value="0">
                <input type="hidden" class="input-ice-pct" value="0">
                <input type="hidden" class="input-ice-cod" value="">
                <input type="hidden" class="input-ice-val" value="0">
                <input type="hidden" class="input-precio-base-original" value="0">
                <input type="hidden" class="input-factor-original" value="1">
                <input type="hidden" class="input-id-pedido-detalle" value="">

                <div class="mt-1 container-variante d-none">
                    <select class="form-select form-select-sm input-detalle input-variante" style="font-size:0.7rem; height: 24px; padding: 0 5px;">
                        <option value="">Variantes...</option>
                    </select>
                </div>
                <div class="mt-1 small fw-bold text-muted span-saldo-info d-none" style="font-size:0.68rem;">
                    <i class="bi bi-box-seam me-1 text-primary"></i>Saldo: <span class="lbl-saldo-valor">0.00</span>
                </div>
                <span class="span-info-producto d-none" role="button" tabindex="-1" aria-label="Información del producto"
                    style="position:absolute; top:4px; right:6px; cursor:pointer; z-index:2; line-height:1;">
                    <i class="bi bi-info-circle-fill text-secondary"></i>
                </span>
            </td>
            <td class="col-adicional${EMPRESA_CONFIG.mostrar_columna_adicional_factura ? '' : ' d-none'}">
                <textarea rows="2" class="form-control form-control-sm input-detalle input-adicional" style="resize:none; overflow:auto; line-height:1.15;" placeholder="Info adicional"></textarea>
            </td>
            <td class="col-medida d-none">
                <select class="form-select form-select-sm input-detalle input-medida d-none">
                    <option value="">Medida</option>
                </select>
            </td>
            <td><input type="number" class="form-control form-control-sm input-detalle text-center input-cantidad" value="1" step="any" min="0" oninput="calcFila(this)"></td>
            <td class="col-lista-precios d-none">
                <select class="form-select form-select-sm input-detalle input-lista-precios d-none">
                    <option value="1">Precio 1</option>
                    <option value="2">Precio 2</option>
                    <option value="3">Precio 3</option>
                </select>
            </td>
            <td><input type="number" class="form-control form-control-sm input-detalle text-end input-precio" value="${(0).toFixed(fvDecPrecio())}" step="any" min="0" oninput="calcSinImp(this)" onblur="this.value=parseFloat(this.value||0).toFixed(fvDecPrecio())" ${EMPRESA_CONFIG.editar_precio_factura ? '' : 'readonly'}></td>
            <td><input type="number" class="form-control form-control-sm input-detalle text-end input-precio-iva" value="${(0).toFixed(fvDecPrecio())}" step="any" min="0" oninput="calcConImp(this)" onblur="this.value=parseFloat(this.value||0).toFixed(fvDecPrecio())" ${EMPRESA_CONFIG.editar_precio_factura ? '' : 'readonly'}></td>
            <td>
                <div class="d-flex align-items-center">
                    <input type="number" class="form-control form-control-sm input-detalle text-end text-danger input-desc" value="0.00" step="any" min="0" style="min-width:85px;" oninput="calcFila(this)" ${EMPRESA_CONFIG.editar_descuento_factura ? '' : 'readonly'}>
                    <small class="desc-pct text-muted ms-1 cmg-pct-desc" style="font-size:.7rem;white-space:nowrap" title="Porcentaje de descuento de la línea"></small>
                    <button type="button" class="btn btn-link btn-sm p-1 text-primary shadow-none border-0 ${EMPRESA_CONFIG.editar_descuento_factura ? '' : 'd-none'}" onclick="abrirModalDescuento(this)" title="Aplicar descuento rápido">
                        <i class="bi bi-plus-circle"></i>
                    </button>
                </div>
            </td>
            ${EMPRESA_CONFIG.obligatorio_lotes ? `
            <td class="align-middle" style="min-width:120px;">
                    <select class="form-select form-select-sm input-detalle input-lote d-none" style="font-size:0.75rem;">
                        <option value="">Seleccionar Lote</option>
                    </select>
                </td>` : ''}
                ${EMPRESA_CONFIG.obligatorio_caducidad ? `
                <td class="align-middle" style="min-width:120px;">
                    <select class="form-select form-select-sm input-detalle input-caducidad d-none" style="font-size:0.75rem;">
                        <option value="">Seleccionar Vencimiento</option>
                    </select>
                </td>` : ''}
                ${EMPRESA_CONFIG.obligatorio_nup ? `
                <td class="align-middle" style="min-width:100px;">
                    <input type="text" class="form-control form-control-sm input-detalle input-nup d-none" placeholder="NUP/Serial" style="font-size:0.75rem;">
                </td>` : ''}
            <td>
                <select class="form-select form-select-sm input-detalle text-center input-iva" onchange="syncPrecioIva(this)" ${EMPRESA_CONFIG.editar_iva_factura ? '' : 'disabled'}>
                    ${TARIFAS_IVA.map(t => `<option value="${t.porcentaje_iva}" data-codigo="${t.codigo}" data-id="${t.id}">${t.tarifa}</option>`).join('')}
                </select>
            </td>
            <td class="text-end pe-4 align-middle" style="width: 78px; min-width: 78px;">
                <span class="subtotal-line">0.00</span>
            </td>
            <td class="text-center p-0 align-middle" style="width: 40px;">
                <button type="button" class="btn btn-link btn-sm text-danger p-0 shadow-none border-0" onclick="this.closest('tr').remove(); calcTotales();" title="Eliminar ítem">
                    <i class="bi bi-trash3 fs-6"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);

        const inputDesc = tr.querySelector('.input-descripcion');
        FV_DET.engancharDescripcion(inputDesc);
        const inputCodigoVisible = tr.querySelector('.input-codigo');
        // Concepto libre: no permitir Enter (evita saltos de línea) y, al salir del campo,
        // colapsar espacios dobles y recortar los extremos.
        inputDesc.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
        });
        inputDesc.addEventListener('blur', () => {
            inputDesc.value = inputDesc.value.replace(/\s+/g, ' ').trim();
        });
        // Adicional: mismo diseño que la descripción (crece en alto, columna
        // redimensionable) y también en una sola línea, porque va al XML del SRI.
        const inputAdicional = tr.querySelector('.input-adicional');
        FV_DET.engancharDescripcion(inputAdicional);
        inputAdicional.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') e.preventDefault();
        });
        inputAdicional.addEventListener('blur', () => {
            inputAdicional.value = inputAdicional.value.replace(/\s+/g, ' ').trim();
        });
        // Solo al agregar una fila a mano. Al abrir un documento se crean todas de
        // golpe: enfocar cada una (500 focus seguidos, cada uno recalculando el
        // diseño, desplazando la tabla y disparando el blur de la anterior) era gran
        // parte de lo que tardaba en abrir una factura grande.
        if (!FV_CARGANDO_DETALLES) {
            setTimeout(() => {
                inputDesc.focus();
            }, 50);
        }
        const dropdownGlobal = document.getElementById('m-dropdown-productos-global');

        // Pega la lista de productos al input que la abrió. El cálculo (abrir hacia
        // arriba si el teclado del iPad/celular no deja sitio abajo, subir el campo a
        // la vista, reanclar al scrollear) vive en js/components/dropdown_flotante.js,
        // el mismo que usan Pedidos, Órdenes de Compra y Consignaciones. Antes se
        // dibujaba siempre debajo del campo y en el iPad quedaba detrás del teclado.
        const fvPosicionarDropdownProductos = (inputEl) => {
            if (typeof window.CMG_anclarDropdown === 'function') {
                window.CMG_anclarDropdown(dropdownGlobal, inputEl, { anchoMinimo: 350, altoMaximo: 250 });
                return;
            }
            // Respaldo si el componente no cargó (comportamiento anterior).
            const rect = inputEl.getBoundingClientRect();
            dropdownGlobal.style.top = `${rect.bottom + 2}px`;
            dropdownGlobal.style.left = `${rect.left}px`;
            dropdownGlobal.style.width = `${Math.max(rect.width, 350)}px`;
            dropdownGlobal.classList.remove('d-none');
        };

        const seleccionarProductoEnFila = (p, row) => {
            row.querySelector('.input-codigo').value = p.codigo;
            row.querySelector('.input-descripcion').value = p.nombre;
            // Nombre del catálogo: se repone si el usuario deja vacía la descripción
            // editada (editar_descripcion_factura).
            row.dataset.nombreCatalogo = p.nombre || '';
            row.dataset.descElegida = p.nombre || '';
            delete row.dataset.descTocada;
            delete row.dataset.descEditada;
            if (row._descLibrePrevia) {
                row.dataset.descEditada = '1';
                row.querySelector('.input-descripcion').value = row._descLibrePrevia;
                row.dataset.descElegida = row._descLibrePrevia;
            }
            row._descLibrePrevia = '';
            // Ya es un producto del catálogo, no un ítem libre.
            const inpLibreSel = row.querySelector('.input-es-libre');
            if (inpLibreSel) inpLibreSel.value = '0';
            row.querySelector('.input-precio').value = parseFloat(p.precio_base).toFixed(fvDecPrecio());
            row.querySelector('.input-id-producto').value = p.id;
            row.dataset.idProducto = p.id;
            row.dataset.tipoProduccion = p.tipo_produccion || '01';
            row.dataset.inventariable = p.inventariable;
            // El saldo de este producto lo pinta cargarLotesFila(); mientras, no queda
            // a la vista el del producto que tenía antes la línea.
            fvMostrarSaldoFila(row, null);
            row.querySelector('.input-precio-base-original').value = p.precio_base;
            row.querySelector('.input-casillero').value = p.id_casillero_venta || '';
            row.querySelector('.input-codigo-auxiliar').value = p.codigo_auxiliar || '';

            // Ficha del producto (ícono ⓘ): categoría, marca, códigos, ubicación, saldo.
            fvPintarInfoProducto(row, {
                nombre: p.nombre,
                codigo: p.codigo,
                codigo_auxiliar: p.codigo_auxiliar,
                codigo_barras: p.codigo_barras,
                categoria: p.nombre_categoria,
                marca: p.nombre_marca,
                unidad: p.nombre_medida,
                ubicacion: p.ubicacion,
                tipo_produccion: p.tipo_produccion,
                precio_base: p.precio_base != null ? parseFloat(p.precio_base).toFixed(fvDecPrecio()) : ''
            });

            // Datos de ICE
            row.querySelector('.input-ice-pct').value = p.valor_ice || 0;
            row.querySelector('.input-ice-cod').value = p.codigo_ice || '';
            row.querySelector('.input-ice-val').value = 0;

            // Manejo de Variantes
            const selVar = row.querySelector('.input-variante');
            const contVar = row.querySelector('.container-variante');
            if (p.variantes && p.variantes.length > 0) {
                if (contVar) contVar.classList.remove('d-none');
                selVar.innerHTML = '<option value="">Variantes...</option>';
                p.variantes.forEach(v => {
                    const opt = document.createElement('option');
                    opt.value = v.precio_adicional || 0;
                    opt.textContent = `${v.nombre}: ${v.valor} (+${parseFloat(v.precio_adicional || 0).toFixed(2)})`;
                    opt.dataset.nombre = v.nombre;
                    opt.dataset.valor = v.valor;
                    opt.dataset.id = v.id;
                    selVar.appendChild(opt);
                });
                selVar.onchange = () => {
                    row.querySelector('.input-id-variante').value = selVar.selectedIndex > 0 ? (selVar.options[selVar.selectedIndex].dataset.id || '') : '';
                    const base = parseFloat(row.querySelector('.input-precio-base-original').value) || 0;
                    const add = parseFloat(selVar.value) || 0;
                    const total = base + add;
                    row.querySelector('.input-precio').value = total.toFixed(fvDecPrecio());

                    const opt = selVar.options[selVar.selectedIndex];
                    const inputAdi = row.querySelector('.input-adicional');
                    if (opt.value) {
                        inputAdi.value = `${opt.dataset.nombre}: ${opt.dataset.valor}`;
                    } else {
                        inputAdi.value = '';
                    }

                    syncPrecioIva(row.querySelector('.input-precio'));
                };
            } else {
                if (contVar) contVar.classList.add('d-none');
                selVar.innerHTML = '<option value="">Variantes...</option>';
            }

            // Mostrar campos obligatorios si aplica (solo para productos de catÃ¡logo, no libres)
            const esInventariable = (p.inventariable == true || p.inventariable == 'true' || p.inventariable == 1) && (p.tipo_produccion !== '02');

            if (EMPRESA_CONFIG.obligatorio_lotes) {
                const fLote = row.querySelector('.input-lote');
                if (fLote) {
                    if (esInventariable) {
                        fLote.classList.remove('d-none');
                        fLote.required = true;
                    } else {
                        fLote.classList.add('d-none');
                        fLote.required = false;
                        fLote.value = '';
                    }
                }
            }
            if (EMPRESA_CONFIG.obligatorio_caducidad) {
                const fCad = row.querySelector('.input-caducidad');
                if (fCad) {
                    if (esInventariable) {
                        fCad.classList.remove('d-none');
                        fCad.required = true;
                    } else {
                        fCad.classList.add('d-none');
                        fCad.required = false;
                        fCad.value = '';
                    }
                }
            }
            if (EMPRESA_CONFIG.obligatorio_nup) {
                const fNup = row.querySelector('.input-nup');
                if (fNup) {
                    if (esInventariable) {
                        fNup.classList.remove('d-none');
                        fNup.required = true;
                    } else {
                        fNup.classList.add('d-none');
                        fNup.required = false;
                        fNup.value = '';
                    }
                }
            }

            if (esInventariable && EMPRESA_CONFIG.facturacion_inventario) {
                cargarLotesFila(row);
            }

            // Tarifa IVA del producto. Se respeta SIEMPRE la que tenga guardada,
            // aunque hoy esté inactiva en el catálogo (p. ej. el 12% histórico):
            // el select solo se llena con tarifas activas, así que en ese caso la
            // opción se inyecta en esta fila.
            const selIva = row.querySelector('.input-iva');
            if (selIva) {
                const opts = Array.from(selIva.options);

                const pctProd = [p.porcentaje_iva_final, p.porcentaje_iva, p.porcentaje]
                    .map(v => (v === undefined || v === null || v === '' ? null : parseFloat(v)))
                    .find(v => v !== null && !isNaN(v));
                const codProd = (p.codigo_iva_final !== undefined && p.codigo_iva_final !== null && p.codigo_iva_final !== '')
                    ? p.codigo_iva_final : null;

                // 1) Por id de tarifa: es exactamente lo guardado en el producto.
                let opt = p.tarifa_iva ? opts.find(o => o.dataset.id == p.tarifa_iva) : null;
                // 2) Por codigoPorcentaje del SRI: 0%, "No objeto" y "Exento" comparten
                //    tarifa 0 y no se distinguen por el porcentaje.
                if (!opt && codProd !== null) opt = opts.find(o => o.dataset.codigo == codProd);
                // 3) Por porcentaje: último recurso, ambiguo si hay tarifas repetidas.
                if (!opt && pctProd != null) opt = opts.find(o => Math.abs(parseFloat(o.value) - pctProd) < 0.001);

                // 4) Tarifa inactiva: no está en el catálogo. Se agrega solo en esta
                //    fila para no cambiarle el IVA al producto por la espalda; el
                //    resto de filas sigue ofreciendo únicamente tarifas activas.
                if (!opt && pctProd != null) {
                    opt = document.createElement('option');
                    opt.value = pctProd;
                    if (codProd !== null) opt.dataset.codigo = codProd;
                    if (p.tarifa_iva) opt.dataset.id = p.tarifa_iva;
                    opt.textContent = p.nombre_tarifa_iva || (pctProd + '%');
                    selIva.appendChild(opt);
                }

                if (opt) opt.selected = true;
            }

            // Manejo de Medidas
            const selMedida = row.querySelector('.input-medida');
            if (p.inventariable == true || p.inventariable == 'true' || p.id_tipo_medida || p.id_medida) {
                selMedida.classList.remove('d-none');
                selMedida.innerHTML = '';

                let compatibles = [];
                if (p.id_tipo_medida) {
                    compatibles = UNIDADES.filter(u => u.id_tipo == p.id_tipo_medida); // Usar id_tipo (no id_tipo_medida según el repo)
                }

                if (compatibles.length === 0 && p.id_medida) {
                    const unitBase = UNIDADES.find(u => u.id == p.id_medida);
                    if (unitBase) compatibles = [unitBase];
                }

                if (compatibles.length > 0) {
                    compatibles.forEach(u => {
                        const opt = document.createElement('option');
                        opt.value = u.id;
                        opt.textContent = u.nombre;
                        opt.dataset.factor = u.factor_base || 1;
                        if (u.id == p.id_medida) {
                            opt.selected = true;
                            row.querySelector('.input-factor-original').value = u.factor_base || 1;
                        }
                        selMedida.appendChild(opt);
                    });

                    // Asegurar que si el producto no tiene id_medida asignado pero hay compatibles, el factor original sea del primero
                    if (!p.id_medida && selMedida.options.length > 0) {
                        row.querySelector('.input-factor-original').value = selMedida.options[0].dataset.factor || 1;
                    }

                    // Listener para conversiÃ³n de precio
                    selMedida.onchange = () => {
                        const basePrice = parseFloat(row.querySelector('.input-precio-base-original').value) || 0;
                        const factorOri = parseFloat(row.querySelector('.input-factor-original').value) || 1;
                        const optSel = selMedida.options[selMedida.selectedIndex];
                        const factorNew = parseFloat(optSel ? optSel.dataset.factor : 1) || 1;

                        // New Price = BasePrice * (NewFactor / OriginalFactor)
                        const convertedPrice = basePrice * (factorNew / factorOri);
                        row.querySelector('.input-precio').value = convertedPrice.toFixed(fvDecPrecio());

                        syncPrecioIva(row.querySelector('.input-precio'));
                        calcFila(row.querySelector('.input-cantidad'));

                        // Actualizar saldos segÃºn la nueva unidad
                        if (typeof cargarLotesFila === 'function') {
                            cargarLotesFila(row);
                        }
                    };
                } else {
                    selMedida.classList.add('d-none');
                }
            } else {
                selMedida.classList.add('d-none');
                selMedida.innerHTML = '<option value="">...</option>';
            }

            // Manejo de Precios (Lista de Precios)
            const selPrecios = row.querySelector('.input-lista-precios');
            selPrecios.innerHTML = '';

            // Siempre agregamos el precio base
            const optBase = document.createElement('option');
            optBase.value = p.precio_base;
            optBase.textContent = `P. Base ($${parseFloat(p.precio_base).toFixed(fvDecPrecio())})`;
            selPrecios.appendChild(optBase);

            // Agregar precios adicionales si existen
            if (p.precios_lista && p.precios_lista.length > 0) {
                p.precios_lista.forEach(pl => {
                    const opt = document.createElement('option');
                    opt.value = pl.precio;
                    opt.textContent = `${pl.nombre_precio} ($${parseFloat(pl.precio).toFixed(fvDecPrecio())})`;
                    selPrecios.appendChild(opt);
                });
            }
            // El selector solo se muestra si el producto tiene precios ADICIONALES:
            // con solo el precio base no hay nada que elegir.
            selPrecios.classList.toggle('d-none', !(p.precios_lista && p.precios_lista.length > 0));

            // Cambiar precio al seleccionar de la lista
            selPrecios.onchange = () => {
                row.querySelector('.input-precio').value = parseFloat(selPrecios.value).toFixed(fvDecPrecio());
                syncPrecioIva(row.querySelector('.input-precio'));
            };

            // Sincronizar Precio con IVA
            syncPrecioIva(row.querySelector('.input-precio'));

            calcFila(row.querySelector('.input-cantidad'));
            const inCant = row.querySelector('.input-cantidad');
            inCant.focus();
            inCant.select();
        };
        // Expuesta globalmente: permite pre-llenar una fila desde fuera de este modal
        // (p. ej. "Facturar desde Pedido") reusando exactamente la misma lógica de
        // autocompletado (precio, IVA, ICE, variantes, inventariable) que usa la
        // búsqueda manual de productos, en vez de duplicarla.
        window.fvSeleccionarProductoEnFila = seleccionarProductoEnFila;

        // ¿El producto elegido no tiene saldo en la bodega de la cabecera? Solo aplica
        // cuando la facturación afecta al inventario y la empresa activó al menos una de
        // las sugerencias (Empresa → Facturación: "Mostrar sugerencias de productos
        // similares" / "Mostrar equivalencias"). El buscador ya pidió stock_bodega (null
        // en servicios y productos no inventariables).
        const fvProductoSinSaldo = (p) => EMPRESA_CONFIG.facturacion_inventario
            && (EMPRESA_CONFIG.sugerir_productos_similares || EMPRESA_CONFIG.sugerir_equivalencias)
            && getIdBodegaCabecera()
            && p.stock_bodega !== undefined && p.stock_bodega !== null
            && (parseFloat(p.stock_bodega) || 0) <= 0;

        // Producto sin saldo: muestra productos similares (misma categoría primero, luego
        // misma marca o nombre parecido) que sí tienen saldo, para reemplazarlo con un clic.
        const fvMostrarSimilares = async (p, tr) => {
            const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            const fmt = (n, d) => (parseFloat(n) || 0).toFixed(d);
            const modalEl = document.getElementById('modalNuevaFactura');
            const idBod = getIdBodegaCabecera();
            const selBodega = document.getElementById('m-select-bodega');
            const nomBodega = selBodega && selBodega.selectedIndex >= 0 ? selBodega.options[selBodega.selectedIndex].text : '';
            let similares = [];
            try {
                let url = `${B_URL}/${RUTA_MODULO}/productosSimilaresAjax?id_producto=${encodeURIComponent(p.id)}&id_bodega=${encodeURIComponent(idBod)}`;
                if (FV_ID_ACTIVO) url += `&id_venta=${FV_ID_ACTIVO}`;
                url += `&equivalentes=${EMPRESA_CONFIG.sugerir_equivalencias ? 1 : 0}&similares=${EMPRESA_CONFIG.sugerir_productos_similares ? 1 : 0}`;
                const res = await fetch(url);
                const data = await res.json();
                similares = data.ok ? (data.data || []) : [];
            } catch (e) { similares = []; }

            if (!similares.length) {
                // Nada que sugerir: con stock negativo permitido se factura igual, no se interrumpe.
                if (!EMPRESA_CONFIG.factura_solo_stock_positivo) return;
                Swal.fire({ icon: 'warning', title: 'Sin saldo', target: modalEl,
                    html: `<b>${esc(p.nombre)}</b> no tiene saldo en la bodega <b>${esc(nomBodega)}</b> y no hay otros productos con saldo para sugerir.` });
                return;
            }
            const filas = similares.map((s, i) => `
                <tr>
                    <td class="text-start"><div class="fw-semibold">${esc(s.nombre)}${s.equivalente ? ' <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Equivalente</span>' : ''}</div><div class="text-muted" style="font-size:.72rem">${esc(s.codigo || '')}${s.coincide && !s.equivalente ? ' · coincide en ' + esc(s.coincide) : ''}</div></td>
                    <td class="text-end"><span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">${fmt(s.stock_actual, fvDecCant())}</span></td>
                    <td class="text-end">$${fmt(s.precio_base, 2)}</td>
                    <td class="text-center"><button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 fv-usar-similar" data-i="${i}">Usar este</button></td>
                </tr>`).join('');
            await Swal.fire({
                icon: 'info', title: similares.some(s => s.equivalente) ? 'Sin saldo — productos equivalentes' : 'Sin saldo — productos similares', width: 720, target: modalEl,
                showConfirmButton: false, showCancelButton: true, cancelButtonText: 'Mantener el producto',
                html: `<div class="text-start small mb-2"><b>${esc(p.nombre)}</b> no tiene saldo en la bodega <b>${esc(nomBodega)}</b>. Estos productos sí tienen:</div>
                       <div style="max-height:320px;overflow:auto"><table class="table table-sm table-hover align-middle mb-0" style="font-size:.8rem">
                       <thead class="table-light"><tr><th class="text-start">Producto</th><th class="text-end">Saldo</th><th class="text-end">Precio</th><th></th></tr></thead>
                       <tbody>${filas}</tbody></table></div>`,
                didOpen: (popup) => {
                    popup.querySelectorAll('.fv-usar-similar').forEach(btn => btn.addEventListener('click', () => {
                        seleccionarProductoEnFila(similares[parseInt(btn.dataset.i, 10)], tr);
                        Swal.close();
                    }));
                }
            });
        };

        // Lector de código de barras: escribe el código en milisegundos y manda Enter
        // enseguida, antes de que termine la espera de 400 ms o llegue la respuesta
        // (internet lento). Cada búsqueda lleva un número para descartar respuestas
        // atrasadas, y el Enter espera la búsqueda del texto actual (enterEnBuscador).
        let busqSeq = 0;
        let busqPendiente = null;
        let busqMostrada = '';

        const buscarProducto = (q, sourceInput) => {
            q = (q || '').trim();
            if (q.length < 2) {
                busqSeq++; busqPendiente = null; busqMostrada = '';
                dropdownGlobal.classList.add('d-none');
                return Promise.resolve(null);
            }
            if (busqPendiente && busqPendiente.q === q && busqPendiente.fuente === sourceInput) return busqPendiente.promesa;
            const promesa = buscarProductoAhora(q, sourceInput, ++busqSeq);
            busqPendiente = { q, fuente: sourceInput, promesa };
            promesa.finally(() => { if (busqPendiente && busqPendiente.promesa === promesa) busqPendiente = null; });
            return promesa;
        };

        const buscarProductoAhora = async (q, sourceInput, miSeq) => {
            // «¿Se puede editar la descripción…?» encendido: si la fila es un concepto
            // escrito a mano (ítem libre, sin producto) y ahora se busca por la columna
            // Código, esa descripción se conserva al elegir el producto: queda el código
            // existente con la descripción nueva, solo en este documento.
            tr._descLibrePrevia = (EMPRESA_CONFIG.editar_descripcion_factura
                && sourceInput === tr.querySelector('.input-codigo')
                && tr.querySelector('.input-es-libre')?.value === '1'
                && !tr.querySelector('.input-id-producto').value)
                ? (tr.querySelector('.input-descripcion').value || '').replace(/\s+/g, ' ').trim() : '';
            fvPosicionarDropdownProductos(sourceInput);
            dropdownGlobal.innerHTML = '<div class="list-group-item small text-muted">Buscando...</div>';
            dropdownGlobal._cmgFuente = null; // la lista es compartida entre filas
            busqMostrada = '';

            // Saldo en el buscador: solo se pide cuando la facturación afecta al inventario
            // y hay bodega en la cabecera. El backend devuelve stock_bodega solo para los
            // bienes inventariables (los servicios vienen en null y no muestran saldo).
            let urlBusqueda = `${B_URL}/${RUTA_MODULO}/getProductosAjax?q=${encodeURIComponent(q)}`;
            if (EMPRESA_CONFIG.facturacion_inventario) {
                const idBodBusqueda = getIdBodegaCabecera();
                if (idBodBusqueda) {
                    urlBusqueda += `&id_bodega=${encodeURIComponent(idBodBusqueda)}`;
                    if (FV_ID_ACTIVO) urlBusqueda += `&id_venta=${FV_ID_ACTIVO}`;
                }
            }

            try {
                const resp = await fetch(urlBusqueda);
                const json = await resp.json();
                // Llegó tarde: ya se escribió/escaneó otra cosa. No pisar la lista.
                if (miSeq !== busqSeq) return null;
                busqMostrada = q;
                dropdownGlobal._cmgFuente = sourceInput;
                dropdownGlobal.innerHTML = '';

                if (json.data && json.data.length > 0) {
                    if (json.data.length === 1) {
                        const p = json.data[0];
                        if (p.codigo === q || p.codigo_barras === q || p.codigo_auxiliar === q) {
                            busqMostrada = '';
                            seleccionarProductoEnFila(p, tr);
                            dropdownGlobal.classList.add('d-none');
                            if (fvProductoSinSaldo(p)) fvMostrarSimilares(p, tr);
                            return { data: json.data, auto: true };
                        }
                    }

                    json.data.forEach(p => {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'list-group-item list-group-item-action small py-1 border-bottom';
                        // Saldo del producto en la bodega de la cabecera (solo bienes
                        // inventariables con inventario activo): verde si hay stock, rojo si no.
                        let saldoHtml = '';
                        if (p.stock_bodega !== undefined && p.stock_bodega !== null) {
                            const saldo = parseFloat(p.stock_bodega) || 0;
                            const cls = saldo > 0 ? 'success' : 'danger';
                            saldoHtml = `<span class="badge bg-${cls} bg-opacity-10 text-${cls} border border-${cls} border-opacity-10" title="Saldo disponible en la bodega seleccionada">
                                            <i class="bi bi-box-seam me-1"></i>${saldo.toFixed(fvDecCant())}
                                         </span>`;
                        }
                        b.innerHTML = `
                            <div class="d-flex justify-content-between align-items-center text-start">
                                <div class="pe-3">
                                    <div class="fw-bold text-dark">${p.nombre}</div>
                                    <div class="x-small text-muted">${p.codigo} ${p.codigo_barras ? '| ' + p.codigo_barras : ''}</div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    ${saldoHtml}
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-10">$${parseFloat(p.precio_base).toFixed(2)}</span>
                                </div>
                            </div>
                        `;
                        b.onmousedown = (evt) => {
                            evt.preventDefault();
                            seleccionarProductoEnFila(p, tr);
                            dropdownGlobal.classList.add('d-none');
                            // Sin saldo en la bodega: se ofrecen productos de la misma
                            // categoría (o marca / nombre parecido) que sí tienen saldo.
                            if (fvProductoSinSaldo(p)) fvMostrarSimilares(p, tr);
                        };
                        dropdownGlobal.appendChild(b);
                    });

                    // Si facturaciÃ³n libre, mostrar opciÃ³n adicional al final
                    if (EMPRESA_CONFIG.facturacion_libre) {
                        agregarOpcionServicioLibre(q, tr, dropdownGlobal);
                    }
                } else {
                    if (EMPRESA_CONFIG.facturacion_libre) {
                        agregarOpcionServicioLibre(q, tr, dropdownGlobal);
                    } else {
                        dropdownGlobal.innerHTML = '<div class="list-group-item small text-muted">Sin coincidencias en el catálogo</div>';
                    }
                }
                // Entre la búsqueda y la respuesta el teclado pudo abrirse o el modal
                // pudo scrollear: se vuelve a anclar al input con el alto ya definitivo.
                if (!dropdownGlobal.classList.contains('d-none')) fvPosicionarDropdownProductos(sourceInput);
                return { data: json.data || [], auto: false };
            } catch (err) {
                console.error('Error productos', err);
                if (miSeq === busqSeq) dropdownGlobal.innerHTML = '<div class="list-group-item small text-danger">No se pudo buscar (conexión). Presione Enter para reintentar.</div>';
                return null;
            }
        };

        // Espera de 400 ms que el Enter puede cancelar para buscar de inmediato.
        const debounceBusqueda = (inp) => {
            let t = null;
            const fn = () => { clearTimeout(t); t = setTimeout(() => { t = null; buscarProducto(inp.value, inp); }, 400); };
            fn.cancelar = () => { clearTimeout(t); t = null; };
            return fn;
        };

        // Enter en Código o Descripción. Si la lista ya muestra lo escrito, toma el
        // primero (como siempre). Si no (lector de barras / internet lento), espera
        // la búsqueda y elige el producto cuyo código, código de barras o auxiliar
        // coincide exactamente; si no hay coincidencia exacta deja la lista abierta.
        const enterEnBuscador = async (inp, deb, alNoHaber) => {
            deb.cancelar();
            const q = (inp.value || '').trim();
            const vigente = busqMostrada === q && dropdownGlobal._cmgFuente === inp
                         && !dropdownGlobal.classList.contains('d-none');
            if (vigente || q.length < 2) {
                const b = vigente ? dropdownGlobal.querySelector('button') : null;
                if (b && b.onmousedown) b.onmousedown(new MouseEvent('mousedown'));
                else if (alNoHaber) alNoHaber();
                return;
            }
            inp.dataset.enterPendiente = '1';
            const r = await buscarProducto(q, inp);
            delete inp.dataset.enterPendiente;
            if (!r || r.auto || (inp.value || '').trim() !== q || !tr.isConnected) return;
            const qn = q.toLowerCase();
            const idx = r.data.findIndex(p => [p.codigo, p.codigo_barras, p.codigo_auxiliar]
                .some(c => String(c || '').toLowerCase() === qn));
            const botones = [...dropdownGlobal.querySelectorAll('button')];
            if (idx >= 0 && botones[idx] && botones[idx].onmousedown) { botones[idx].onmousedown(new MouseEvent('mousedown')); return; }
            if (!r.data.length && alNoHaber) alNoHaber();
        };

        // Celular/tablet: el detalle está en la parte baja del modal y el teclado en
        // pantalla lo tapa al tocar el campo. Se sube el campo a la vista dejando
        // sitio para la lista debajo (mismo criterio que Pedidos).
        [inputDesc, inputCodigoVisible].forEach(inp => inp.addEventListener('focus', () => {
            const tactil = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
            if (window.innerWidth > 767 && !tactil) return;
            setTimeout(() => {
                if (document.activeElement !== inp) return;
                if (typeof window.CMG_asegurarInputVisible === 'function') {
                    window.CMG_asegurarInputVisible(inp, 250);
                }
            }, 300);
        }));

        // Empresa → Facturación «¿Se puede editar la descripción…?»: con un producto
        // ya elegido en la fila, la descripción deja de ser buscador y pasa a ser
        // texto editable (el código no cambia). Al guardar, la descripción nueva queda en
        // la factura y también en el catálogo de Productos (descripcion_editada). Para cambiar de producto se usa la
        // columna Código o se elimina la fila.
        const descEditable = () => !!EMPRESA_CONFIG.editar_descripcion_factura
                                && !!tr.querySelector('.input-id-producto').value;

        const debDesc = debounceBusqueda(inputDesc);
        inputDesc.addEventListener('input', () => {
            if (descEditable()) {
                // El usuario cambió la descripción: al guardar, el mismo código queda
                // con esta descripción también en el catálogo de Productos.
                tr.dataset.descEditada = '1';
                debDesc.cancelar();
                busqSeq++; busqMostrada = '';
                dropdownGlobal.classList.add('d-none');
                return;
            }
            // Sin el permiso (y sin modo libre), lo que se escribe sobre un producto ya
            // elegido es solo una búsqueda: se marca para reponer la descripción si el
            // usuario sale del campo sin elegir otro producto.
            if (!EMPRESA_CONFIG.facturacion_libre && tr.querySelector('.input-id-producto').value) {
                tr.dataset.descTocada = '1';
            }
            debDesc();
        });
        inputDesc.addEventListener('blur', () => {
            // Descripción editada y dejada en blanco: vuelve el nombre del catálogo.
            if (descEditable() && !inputDesc.value.trim() && tr.dataset.nombreCatalogo) {
                inputDesc.value = tr.dataset.nombreCatalogo;
                return;
            }
            // Sin permiso: se buscó sobre un producto elegido y no se eligió otro →
            // la descripción vuelve a la del producto (no se guarda un texto a medias).
            if (!descEditable() && tr.dataset.descTocada && !inputDesc.dataset.enterPendiente
                && tr.querySelector('.input-id-producto').value && tr.dataset.descElegida) {
                inputDesc.value = tr.dataset.descElegida;
            }
            delete tr.dataset.descTocada;
        });

        inputDesc.addEventListener('keydown', (e) => {
            if (descEditable()) {
                // Texto editable: las teclas borran carácter a carácter y Enter no busca.
                if (e.key === 'Enter') e.preventDefault();
                return;
            }
            // En modo estricto la descripción es un buscador de catálogo: Delete/Retroceso
            // limpian toda la selección de un golpe (regla de "chip"). En modo libre el
            // usuario escribe el texto a mano, así que esas teclas deben borrar carácter a
            // carácter como en cualquier campo — no vaciar la celda ni la fila.
            if ((e.key === 'Delete' || e.key === 'Backspace') && !EMPRESA_CONFIG.facturacion_libre) {
                e.target.value = '';
                inputCodigoVisible.value = '';
                busqSeq++; busqMostrada = '';
                dropdownGlobal.classList.add('d-none');
                tr.querySelector('.input-id-producto').value = '';
                fvPintarInfoProducto(tr, null);
                fvMostrarSaldoFila(tr, null);
            }
            if (e.key === 'Enter') {
                // Es un textarea: evitar salto de línea (la descripción va en una sola
                // línea al SRI). El texto igual se ve envuelto en 2 filas.
                e.preventDefault();
                enterEnBuscador(inputDesc, debDesc, null);
            }
        });
        inputDesc.addEventListener('blur', () => setTimeout(() => { if (!inputDesc.dataset.enterPendiente) dropdownGlobal.classList.add('d-none'); }, 200));

        inputDesc.addEventListener('blur', () => {
            if (!EMPRESA_CONFIG.facturacion_libre) return;
            const idProd = tr.querySelector('.input-id-producto').value;
            const desc = inputDesc.value.trim();
            if (!idProd && desc.length > 0) {
                seleccionarItemLibre(desc, tr);
            }
        });

        // Columna "Código": mismo buscador de catálogo que la descripción. Si el
        // código escrito ya existe en el catálogo, buscarProducto() lo detecta como
        // coincidencia única y llama a seleccionarProductoEnFila(), autocompletando
        // la descripción y demás datos del producto — aplica también en modo libre,
        // que es justo el caso pedido: no crear un ítem libre si el código ya existe.
        const debCod = debounceBusqueda(inputCodigoVisible);
        inputCodigoVisible.addEventListener('input', debCod);

        inputCodigoVisible.addEventListener('keydown', (e) => {
            if ((e.key === 'Delete' || e.key === 'Backspace') && !EMPRESA_CONFIG.facturacion_libre) {
                e.target.value = '';
                inputDesc.value = '';
                busqSeq++; busqMostrada = '';
                dropdownGlobal.classList.add('d-none');
                tr.querySelector('.input-id-producto').value = '';
                fvPintarInfoProducto(tr, null);
                fvMostrarSaldoFila(tr, null);
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                enterEnBuscador(inputCodigoVisible, debCod, () => inputDesc.focus());
            }
        });
        inputCodigoVisible.addEventListener('blur', () => setTimeout(() => { if (!inputCodigoVisible.dataset.enterPendiente) dropdownGlobal.classList.add('d-none'); }, 200));
    }

    // Etiqueta visible de una fecha de caducidad (§9: formato d-m-Y). El value del
    // <option> se mantiene en ISO porque es lo que se envía al backend.
    function fvFechaCadTexto(iso) {
        if (!iso) return 'Sin Fecha';
        if (typeof formatDate === 'function') return formatDate(iso);
        const p = String(iso).substring(0, 10).split('-');
        return (p.length === 3) ? `${p[2]}-${p[1]}-${p[0]}` : iso;
    }

    /**
     * Al abrir un borrador: trae los lotes y el stock de TODAS las líneas en una sola
     * petición (getLotesVariosAjax) y luego arma cada fila con cargarLotesFila(), que
     * los toma de FV_LOTES_PRECARGADOS en vez de pedir los suyos. Antes era una
     * petición por línea: cientos en una factura grande.
     * Si la petición en bloque falla, cada fila vuelve a consultar por su cuenta.
     *
     * @param {Array<{tr: HTMLElement, alTerminar: Function}>} pendientes
     */
    async function fvCargarLotesEnBloque(pendientes) {
        if (!pendientes.length) return;
        const pares = [];
        const vistos = new Set();
        pendientes.forEach(({ tr }) => {
            // Misma bodega que usará cargarLotesFila() para esa fila.
            const idProd = tr.dataset.idProducto;
            const idBod = tr.querySelector('.select-bodega')?.value || getIdBodegaCabecera();
            const clave = `${idProd}_${idBod}`;
            if (idProd && idBod && !vistos.has(clave)) {
                vistos.add(clave);
                pares.push([parseInt(idProd, 10), parseInt(idBod, 10)]);
            }
        });

        if (pares.length) {
            try {
                const fd = new FormData();
                fd.append('pares', JSON.stringify(pares));
                fd.append('id_venta', FV_ID_ACTIVO || 0);
                const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getLotesVariosAjax`, { method: 'POST', body: fd });
                const json = await resp.json();
                if (json.ok) FV_LOTES_PRECARGADOS = json.data || {};
            } catch (e) {
                console.error('Lotes en bloque: se consultan fila por fila.', e);
            }
        }

        // cargarLotesFila() lee el caché antes de su primer await, así que se puede
        // limpiar en cuanto se lanzaron todas las filas.
        try {
            pendientes.forEach(({ tr, alTerminar }) => {
                Promise.resolve(cargarLotesFila(tr)).then(alTerminar);
            });
        } finally {
            FV_LOTES_PRECARGADOS = null;
        }
    }

    async function cargarLotesFila(row) {
        const idProd = row.dataset.idProducto;
        const idBod = row.querySelector('.select-bodega')?.value || getIdBodegaCabecera();
        const selLote = row.querySelector('.input-lote');
        const selCad = row.querySelector('.input-caducidad');
        const idVenta = FV_ID_ACTIVO || 0;

        if (!idProd || !idBod) { fvMostrarSaldoFila(row, null); return; }

        try {
            // Saldo de la línea a la vista (ver fvMostrarSaldoFila): mientras se consulta, "...".
            fvMostrarSaldoFila(row, '...');

            if (selLote) {
                selLote.innerHTML = '<option value="">Cargando...</option>';
                selLote.disabled = true;
            }
            if (selCad) {
                selCad.innerHTML = '<option value="">Cargando...</option>';
                selCad.disabled = true;
            }

            const currentLote = selLote ? selLote.dataset.originalLote || '' : '';
            const currentCad = selCad ? selCad.dataset.originalCad || '' : '';

            // Al abrir un borrador los lotes ya vienen precargados en bloque; si no están
            // (fila agregada a mano, cambio de bodega o falló la precarga), se piden aquí.
            // La lectura del caché va ANTES de cualquier await: así el llamador puede
            // limpiarlo apenas termina de lanzar todas las filas.
            const pre = FV_LOTES_PRECARGADOS?.[`${idProd}_${idBod}`];
            const json = pre
                ? { ok: true, data: pre.data, stock_total: pre.stock_total }
                : await (await fetch(`${B_URL}/${RUTA_MODULO}/getLotesAjax?id_producto=${idProd}&id_bodega=${idBod}&id_venta=${idVenta}`)).json();

            // No rehabilitar Lote/Caducidad si la factura es de solo lectura (autorizada/
            // anulada): este fetch es async y puede resolver DESPUÉS del pase de
            // fvAplicarSoloLectura(), reabriendo campos que debían quedar bloqueados.
            if (selLote) {
                selLote.innerHTML = '<option value="">Lote...</option>';
                selLote.disabled = !FV_ES_BORRADOR;
            }
            if (selCad) {
                selCad.innerHTML = '<option value="">Vencimiento...</option>';
                selCad.disabled = !FV_ES_BORRADOR;
            }

            if (json.ok) {
                const selMedida = row.querySelector('.input-medida');
                // El stock viene en la unidad del producto; se muestra en la unidad elegida
                // en la línea (1 CAJA X100 = 100 UNIDAD), igual que lo descuenta el inventario.
                const factorLinea = parseFloat(selMedida?.options[selMedida.selectedIndex]?.dataset.factor || 1) || 1;
                const factorProd  = parseFloat(row.querySelector('.input-factor-original')?.value || 1) || 1;
                const factor = factorLinea / factorProd;

                row.dataset.stockTotalBase = json.stock_total || 0;
                const totalConvertido = parseFloat(json.stock_total || 0) / factor;
                row.dataset.stockTotal = totalConvertido.toFixed(2);

                // Mostrar saldo general inicialmente
                fvMostrarSaldoFila(row, row.dataset.stockTotal);

                if (json.data && json.data.length > 0) {
                    const lotes = json.data;
                    lotes.forEach(l => {
                        const loteVal = l.numero_lote || '';
                        const cadVal = l.fecha_caducidad || '';
                        const stockConvertido = parseFloat(l.stock_lote || 0) / factor;

                        if (selLote) {
                            const optL = document.createElement('option');
                            optL.value = loteVal;
                            optL.textContent = loteVal || 'Sin Lote';
                            optL.dataset.stock = stockConvertido;
                            selLote.appendChild(optL);
                        }

                        if (selCad) {
                            const optC = document.createElement('option');
                            optC.value = cadVal;
                            optC.textContent = fvFechaCadTexto(cadVal);
                            optC.dataset.stock = stockConvertido;
                            selCad.appendChild(optC);
                        }
                    });

                    // Sincronización Lote <-> Caducidad y Actualización de Saldo Dinámico
                    const actualizarSaldoLote = (sel) => {
                        const opt = sel.options[sel.selectedIndex];
                        if (opt && opt.value !== '') {
                            fvMostrarSaldoFila(row, opt.dataset.stock || 0);
                        } else {
                            fvMostrarSaldoFila(row, row.dataset.stockTotal || 0);
                        }
                    };

                    // El vencimiento se lista SEGÚN el lote elegido: la relación lote -> fecha
                    // es 1:1, así que al elegir un lote el select de caducidad queda con una
                    // sola opción (la suya) y no puede guardarse una combinación inexistente.
                    // Se guarda una copia de las opciones completas —clonadas, para no perder
                    // dataset.stock, del que depende el saldo por línea— y se restauran al
                    // volver a "Lote...".
                    const cadOptionsCompletas = selCad ? Array.from(selCad.options).map(o => o.cloneNode(true)) : [];

                    // idx: 0 = sin lote (lista completa); 1..n = lote de lotes[idx-1]. Con
                    // `isoGuardado` se fuerza la fecha con la que se guardó la línea, aunque
                    // hoy el catálogo diga otra: en edición manda el documento.
                    const acotarCadAlLote = (idx, isoGuardado) => {
                        if (!selCad) return;
                        selCad.innerHTML = '';
                        if (idx <= 0) {
                            cadOptionsCompletas.forEach(o => selCad.appendChild(o.cloneNode(true)));
                            selCad.selectedIndex = 0;
                            return;
                        }
                        const base = cadOptionsCompletas[idx];
                        if (isoGuardado && (!base || base.value !== isoGuardado)) {
                            selCad.appendChild(new Option(fvFechaCadTexto(isoGuardado), isoGuardado));
                        } else if (base) {
                            selCad.appendChild(base.cloneNode(true));
                        }
                        selCad.selectedIndex = 0;
                    };

                    if (selLote) {
                        selLote.onchange = () => {
                            acotarCadAlLote(selLote.selectedIndex);
                            actualizarSaldoLote(selLote);
                        };
                    }
                    if (selCad) {
                        // Inverso: elegir la fecha selecciona su lote y acota la lista. Solo
                        // aplica con la lista completa; ya acotada hay una opción (índice 0).
                        selCad.onchange = () => {
                            const idx = selCad.selectedIndex;
                            if (idx <= 0) return;
                            if (selLote) selLote.selectedIndex = idx;
                            acotarCadAlLote(idx);
                            actualizarSaldoLote(selLote || selCad);
                        };
                    }

                    // Mostrar SIEMPRE el lote y la caducidad GUARDADOS en el detalle, aunque el
                    // lote ya no esté en stock, o su caducidad en el stock actual DIFIERA de la
                    // guardada (facturas migradas/históricas). Se inyecta como opción lo que falte
                    // en cada select y se fuerza el valor guardado. stock=0 en lo inyectado: es
                    // histórico, no altera validaciones de stock.
                    if (selLote && currentLote && currentLote !== 'sin_lote') {
                        if (!Array.from(selLote.options).some(o => o.value === currentLote)) {
                            const optHist = new Option(currentLote, currentLote);
                            optHist.dataset.stock = 0;
                            selLote.appendChild(optHist);
                        }
                        selLote.value = currentLote;
                        acotarCadAlLote(selLote.selectedIndex, currentCad || '');
                        actualizarSaldoLote(selLote);
                        // Garantía de la caducidad: forzar el valor guardado, inyectándolo si el
                        // stock no lo tiene o su fecha difiere de la guardada.
                        if (selCad && currentCad) {
                            if (!Array.from(selCad.options).some(o => o.value === currentCad)) {
                                const optCad = new Option(fvFechaCadTexto(currentCad), currentCad);
                                optCad.dataset.stock = 0;
                                selCad.appendChild(optCad);
                            }
                            selCad.value = currentCad;
                        }
                    } else if (selCad && currentCad && Array.from(selCad.options).some(o => o.value === currentCad)) {
                        selCad.value = currentCad;
                        selCad.dispatchEvent(new Event('change'));
                    }
                }
            } else {
                fvMostrarSaldoFila(row, 0);
                if (selLote) selLote.innerHTML = '<option value="">Sin Stock</option>';
                if (selCad) selCad.innerHTML = '<option value="">Sin Stock</option>';
                // Sin stock actual pero con lote guardado (factura migrada/histórica):
                // inyectar el lote y su caducidad guardados para poder mostrarlos.
                if (selLote && currentLote && currentLote !== 'sin_lote') {
                    const optHist = new Option(currentLote, currentLote);
                    optHist.dataset.stock = 0;
                    selLote.appendChild(optHist);
                    selLote.value = currentLote;
                    if (selCad && currentCad) {
                        const optCad = new Option(fvFechaCadTexto(currentCad), currentCad);
                        optCad.dataset.stock = 0;
                        selCad.appendChild(optCad);
                        selCad.value = currentCad;
                    }
                }
            }
        } catch (e) {
            console.error('Error cargando lotes', e);
            fvMostrarSaldoFila(row, null); // no dejar "..." a la vista
        } finally {
            if (selLote) selLote.disabled = !FV_ES_BORRADOR;
            if (!FV_ES_BORRADOR) fvRefrescarTextoSelectsLectura(row);
        }
    }

    // Listener para cambio de bodega global
    const selectBodegaGlobal = document.getElementById('m-select-bodega');
    if (selectBodegaGlobal) {
        selectBodegaGlobal.addEventListener('change', () => {
            document.querySelectorAll('#m-tbodyDetalle tr').forEach(row => {
                const idProd = row.querySelector('.input-id-producto').value;
                if (idProd) cargarLotesFila(row);
            });
        });
    }

    /**
     * Agrega al dropdown un botón para "usar como servicio libre"
     */
    // Largo máximo del nombre de un servicio libre: el mismo del catálogo de Productos
    // (ProductoRules::MAX_NOMBRE = 300, «descripcion» de la Ficha Técnica del SRI).
    // Se cuenta por caracteres (no unidades UTF-16), igual que mb_strlen del servidor.
    const FV_MAX_NOMBRE_LIBRE = <?= (int) \App\Rules\modulos\ProductoRules::MAX_NOMBRE ?>;
    const fvLargoTexto = (s) => [...String(s || '').trim()].length;

    function agregarOpcionServicioLibre(texto, tr, dropdown) {
        const sep = document.createElement('div');
        sep.className = 'list-group-item py-1 text-muted x-small border-top bg-light';
        sep.textContent = 'ó facturar como servicio libre:';
        dropdown.appendChild(sep);

        const largo = fvLargoTexto(texto);
        const excede = largo > FV_MAX_NOMBRE_LIBRE;
        const textoSeguro = String(texto).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const bLibre = document.createElement('button');
        bLibre.type = 'button';
        bLibre.className = 'list-group-item list-group-item-action py-2 border-0 '
            + (excede ? 'bg-danger bg-opacity-10' : 'bg-warning bg-opacity-10');
        bLibre.innerHTML = `
            <div class="d-flex align-items-center gap-2 text-start">
                <i class="bi ${excede ? 'bi-exclamation-triangle-fill text-danger' : 'bi-lightning-charge-fill text-warning'} fs-6"></i>
                <div class="text-break">
                    <div class="fw-bold small text-dark">"${textoSeguro}"</div>
                    ${excede
                        ? `<div class="x-small text-danger fw-semibold">Tiene ${largo} caracteres: el máximo es ${FV_MAX_NOMBRE_LIBRE}. Acórtelo para registrarlo.</div>`
                        : `<div class="x-small text-muted">Registrar como servicio libre (se creará automáticamente al guardar)</div>`}
                </div>
            </div>
        `;
        bLibre.onmousedown = (evt) => {
            evt.preventDefault();
            seleccionarItemLibre(texto, tr);
            dropdown.classList.add('d-none');
        };
        dropdown.appendChild(bLibre);
    }

    /**
     * Configura una fila como ítem libre (servicio ad-hoc)
     */
    function seleccionarItemLibre(descripcion, row) {
        // El servicio libre se crea en el catálogo de Productos al guardar, y su nombre
        // admite hasta FV_MAX_NOMBRE_LIBRE caracteres: se avisa ahora, al crearlo, en
        // vez de dejar que la factura falle al guardar. La fila no se convierte hasta
        // que el texto quepa.
        const largo = fvLargoTexto(descripcion);
        if (largo > FV_MAX_NOMBRE_LIBRE) {
            // El aviso quita el foco al campo y su blur volvería a llamar aquí.
            if (typeof Swal !== 'undefined' && Swal.isVisible()) return false;
            const inputDesc = row.querySelector('.input-descripcion');
            const aviso = `El concepto tiene ${largo} caracteres y el máximo permitido por el SRI es ${FV_MAX_NOMBRE_LIBRE}. `
                        + `Sobran ${largo - FV_MAX_NOMBRE_LIBRE}. Acórtelo para poder registrarlo como servicio libre.`;
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Concepto demasiado largo',
                    text: aviso,
                    confirmButtonText: 'Entendido',
                    returnFocus: false,
                    didClose: () => { if (inputDesc && inputDesc.isConnected) inputDesc.focus(); }
                });
            } else {
                alert(aviso);
            }
            return false;
        }

        // La fila tenía un producto del catálogo: el código que muestra es de ESE
        // producto, no uno tecleado para el ítem libre. Se limpia para que el servicio
        // nuevo reciba un código automático; si se conservara, el guardado se rechaza
        // con «El código … ya existe en el catálogo de productos».
        const teniaProducto = !!row.querySelector('.input-id-producto').value;
        row.querySelector('.input-descripcion').value = descripcion;
        row.querySelector('.input-id-producto').value = ''; // Sin ID de producto
        fvPintarInfoProducto(row, null);
        fvMostrarSaldoFila(row, null);
        // Si el usuario ya escribió un código propio en la columna "Código" (que no
        // coincidió con ningún producto existente, o si coincidiera ya se habría
        // autoseleccionado), se respeta y se usa como código del nuevo producto al
        // guardar. El campo se deja VACÍO cuando no hay código tecleado — la bandera
        // "__LIBRE__" que el backend necesita para generar uno automático (S001,
        // S002...) se agrega recién al armar el payload de guardado (ver más abajo,
        // "codigo_principal"), nunca se escribe en el input visible: mostrarle al
        // usuario el texto "__LIBRE__" en la columna Código es confuso.
        const inputCod = row.querySelector('.input-codigo');
        const codTecleado = teniaProducto ? '' : (inputCod.value || '').trim();
        inputCod.value = (codTecleado !== '' && codTecleado.toUpperCase() !== '__LIBRE__') ? codTecleado : '';
        row.querySelector('.input-es-libre').value = '1';
        row.dataset.tipoProduccion = '02'; // Los ítems libres se tratan como servicios ad-hoc
        row.dataset.inventariable = 'false';
        row.querySelector('.input-casillero').value = '';
        row.querySelector('.input-codigo-auxiliar').value = '';

        // Precio en 0 para que el usuario lo ingrese
        row.querySelector('.input-precio').value = '0.00';
        row.querySelector('.input-precio-iva').value = '0.00';
        row.querySelector('.input-cantidad').value = '1';

        // Seleccionar por defecto la tarifa IVA configurada para ítems libres
        // (Empresa → Facturación → "Tipo de IVA por defecto para ítems libres");
        // si no hay ninguna configurada, se usa la primera tarifa de la lista.
        const selIva = row.querySelector('.input-iva');
        if (selIva && selIva.options.length > 0) {
            let idx = 0;
            if (EMPRESA_CONFIG.id_tarifa_iva_defecto_libre) {
                const opciones = Array.from(selIva.options);
                const encontrado = opciones.findIndex(o => parseInt(o.dataset.id) === EMPRESA_CONFIG.id_tarifa_iva_defecto_libre);
                if (encontrado >= 0) idx = encontrado;
            }
            selIva.selectedIndex = idx;
        }

        // Ocultar selector de medidas (servicios libres no tienen unidad fija)
        const selMedida = row.querySelector('.input-medida');
        if (selMedida) selMedida.classList.add('d-none');

        // Resaltar la fila visualmente como "libre"
        row.classList.add('table-warning');
        row.title = 'Servicio libre - se creará en el catálogo al guardar la factura';

        // Mover foco al precio
        const inputPrecio = row.querySelector('.input-precio');
        if (inputPrecio) {
            setTimeout(() => {
                inputPrecio.focus();
                inputPrecio.select();
            }, 50);
        }

        calcFila(row.querySelector('.input-cantidad'));
    }

    window.syncPrecioIva = function(el) {
        const tr = el.closest('tr');
        const pSin = parseFloat(tr.querySelector('.input-precio').value) || 0;
        const ivaPct = parseFloat(tr.querySelector('.input-iva').value) || 0;
        const pCon = pSin * (1 + (ivaPct / 100));
        tr.querySelector('.input-precio-iva').value = pCon.toFixed(fvDecPrecio());
        calcFila(tr.querySelector('.input-cantidad'));
    }

    // Cantidad, precios y descuento no admiten negativos: min="0" cubre los spinners,
    // esto corrige lo tecleado a mano (p. ej. "-5" pasa a 0 al instante).
    function fvNoNegativo(el) {
        if (el && el.value !== '' && parseFloat(el.value) < 0) el.value = 0;
    }

    /**
     * Máscara de placa vehicular ecuatoriana (Ficha SRI v2.34, Tabla 33): exactamente
     * 3 letras seguidas de hasta 4 números; cualquier otro carácter se descarta al
     * teclear. No se rellena aquí (el relleno de motos con 3 dígitos se hace al
     * salir del campo, en fvNormalizarPlaca) para no interrumpir mientras se escribe.
     */
    function fvMaskPlaca(el) {
        const cursorAlFinal = el.selectionStart === el.value.length;
        let letras = '', numeros = '';
        for (const ch of el.value.toUpperCase()) {
            if (letras.length < 3 && /[A-Z]/.test(ch)) letras += ch;
            else if (letras.length === 3 && numeros.length < 4 && /[0-9]/.test(ch)) numeros += ch;
        }
        el.value = letras + numeros;
        if (cursorAlFinal) el.setSelectionRange(el.value.length, el.value.length);
    }

    /** Motos (3 letras + 3 dígitos): al salir del campo se rellena con un cero a la
     *  izquierda del bloque numérico, como exige la Tabla 33 (caso 2) para el XML. */
    function fvNormalizarPlaca(el) {
        const m = el.value.match(/^([A-Z]{3})([0-9]{3})$/);
        if (m) el.value = m[1] + '0' + m[2];
    }

    window.calcSinImp = function(el) {
        fvNoNegativo(el);
        const tr = el.closest('tr');
        const pSin = parseFloat(el.value) || 0;
        const ivaPct = parseFloat(tr.querySelector('.input-iva').value) || 0;
        tr.querySelector('.input-precio-iva').value = (pSin * (1 + (ivaPct / 100))).toFixed(fvDecPrecio());
        calcFila(el);
    }

    window.calcConImp = function(el) {
        fvNoNegativo(el);
        const tr = el.closest('tr');
        const pCon = parseFloat(el.value) || 0;
        const ivaPct = parseFloat(tr.querySelector('.input-iva').value) || 0;
        const pSin = pCon / (1 + (ivaPct / 100));
        tr.querySelector('.input-precio').value = pSin.toFixed(fvDecPrecio());
        calcFila(el);
    }

    /** Redondea a 2 decimales evitando errores de punto flotante. */
    const r2 = v => window.CMG_r2(v); // redondeo común (public/js/app.js): 98,10 × 15% = 14,72, no 14,71

    // El input de Cantidad crece con lo escrito: la columna mide 6% y una cantidad
    // grande (1250000.00) quedaba cortada. Se fija un ancho mínimo por número de
    // caracteres (unidad `ch` = ancho de un dígito) + padding y flechas del input;
    // la tabla es text-nowrap dentro de .table-responsive, así que si no cabe
    // aparece scroll horizontal en vez de recortar el valor.
    function fvAjustarAnchoCantidad(input) {
        if (!input) return;
        const largo = String(input.value || '').length;
        input.style.minWidth = `max(60px, calc(${Math.max(largo, 3)}ch + 34px))`;
    }

    function calcFila(el) {
        fvNoNegativo(el);
        const tr = el.closest('tr');
        fvAjustarAnchoCantidad(tr.querySelector('.input-cantidad'));
        const cant = parseFloat(tr.querySelector('.input-cantidad').value) || 0;
        const prec = parseFloat(tr.querySelector('.input-precio').value) || 0;
        const desc = parseFloat(tr.querySelector('.input-desc').value) || 0;

        const subtotalBruto = r2(cant * prec);
        const subtotalNeto = r2(subtotalBruto - desc);
        CMG_pctDescuentoLinea(tr, desc, subtotalBruto); // % de la línea, solo en pantalla

        // Descuento mayor que el subtotal de la línea: se marca aquí y el guardado lo
        // rechaza (también lo valida FacturaVentaRules). Se revisa al cambiar cantidad o
        // precio, no solo el descuento.
        const inputDesc = tr.querySelector('.input-desc');
        const descExcede = r2(desc) - subtotalBruto > 0.001;
        inputDesc.classList.toggle('is-invalid', descExcede);
        inputDesc.title = descExcede ? `El descuento no puede ser mayor que el subtotal de la línea (${subtotalBruto.toFixed(2)})` : '';

        // ICE: tarifa < 1 †’ específico ($ por unidad); tarifa >= 1 †’ ad-valorem (% sobre neto)
        const iceTarifa = parseFloat(tr.querySelector('.input-ice-pct').value) || 0;
        let iceVal = 0;
        if (iceTarifa > 0) {
            iceVal = iceTarifa < 1 ? r2(cant * iceTarifa) : r2(subtotalNeto * (iceTarifa / 100));
        }
        tr.querySelector('.input-ice-val').value = iceVal.toFixed(2);

        // El subtotal de la línea muestra el neto (después de descuento)
        tr.querySelector('.subtotal-line').textContent = subtotalNeto.toFixed(2);
        // Al abrir una factura se cargan todas las filas de golpe: calcTotales() recorre
        // TODAS las filas, así que llamarlo por cada una era O(n²) y congelaba el modal
        // en facturas de cientos de ítems. La carga lo llama una sola vez al terminar.
        if (!FV_CARGANDO_DETALLES) calcTotales();
    }

    /**
     * Columnas dinámicas del detalle: "Precios" y "Medida" solo se muestran si algún
     * ítem de la factura las usa (su select por fila quedó visible). Si ningún producto
     * las necesita, la columna entera (encabezado + celdas) se oculta para no confundir.
     * Medida además respeta la configuración de empresa (mostrar_unidad_medida).
     */
    function fvActualizarColumnasDinamicas() {
        const hayPrecios = !!document.querySelector('#m-tbodyDetalle .input-lista-precios:not(.d-none)');
        document.querySelectorAll('#modalNuevaFactura .col-lista-precios').forEach(el => {
            el.classList.toggle('d-none', !hayPrecios);
        });

        const hayMedida = !!EMPRESA_CONFIG.mostrar_unidad_medida
            && !!document.querySelector('#m-tbodyDetalle .input-medida:not(.d-none)');
        document.querySelectorAll('#modalNuevaFactura .col-medida').forEach(el => {
            el.classList.toggle('d-none', !hayMedida);
        });
    }

    function calcTotales() {
        fvActualizarColumnasDinamicas();
        // También aquí: hay caminos (abrir una factura guardada) que llenan la
        // cantidad por código sin pasar por calcFila.
        document.querySelectorAll('#m-tbodyDetalle .input-cantidad').forEach(fvAjustarAnchoCantidad);
        const modoIva = fvModoIva();

        // Suma de los subtotales de LÍNEA (neto, ya con el descuento de cada línea
        // restado) — debe coincidir exactamente con sumar a mano la columna
        // "Subtotal" que se ve en cada ítem de la tabla, y con total_sin_impuestos
        // (mismo criterio que el listado y el PDF).
        let subtotalGeneral = 0;
        let descuentoTotal = 0;
        let iceTotal = 0;

        /**
         * Por tarifa IVA:
         *   base    †’ suma de subtotales netos (cant-prec ˆ’ desc) para display "Subtotal X%"
         *   baseIva †’ base + ICE, base imponible real del IVA
         *   iva     †’ IVA acumulado (en modo linea_linea se va sumando línea a línea redondeada)
         */
        const grupos = {};

        document.querySelectorAll('#m-tbodyDetalle .row-detalle').forEach(tr => {
            const cant = parseFloat(tr.querySelector('.input-cantidad').value) || 0;
            const prec = parseFloat(tr.querySelector('.input-precio').value) || 0;
            const desc = parseFloat(tr.querySelector('.input-desc').value) || 0;

            const selectIva = tr.querySelector('.input-iva');
            const optIva = selectIva.options[selectIva.selectedIndex];
            const ivaPct = parseFloat(optIva.value) || 0;
            const idTarifa = optIva.dataset.id; // Agrupar por ID de tarifa, no por porcentaje
            const labelTarifa = optIva.text;

            const iceVal = parseFloat(tr.querySelector('.input-ice-val').value) || 0;
            const key = idTarifa;

            const subtotalBruto = r2(cant * prec);
            const subtotalNeto = r2(subtotalBruto - desc);
            const baseIvaFila = r2(subtotalNeto + iceVal); // base imponible IVA (incluye ICE)

            subtotalGeneral = r2(subtotalGeneral + subtotalNeto);
            descuentoTotal = r2(descuentoTotal + desc);
            iceTotal = r2(iceTotal + iceVal);

            if (!grupos[key]) {
                grupos[key] = {
                    pct: ivaPct,
                    label: labelTarifa,
                    base: 0,
                    baseIva: 0,
                    iva: 0
                };
            }
            grupos[key].base = r2(grupos[key].base + subtotalNeto);
            grupos[key].baseIva = r2(grupos[key].baseIva + baseIvaFila);

            // Modo línea a línea: acumular IVA redondeado por línea
            if (modoIva === 'linea_linea') {
                grupos[key].iva = r2(grupos[key].iva + r2(baseIvaFila * ivaPct / 100));
            }
        });

        // Modo subtotal: calcular IVA sobre la base acumulada de cada tarifa
        if (modoIva === 'subtotal') {
            Object.values(grupos).forEach(g => {
                g.iva = r2(g.baseIva * g.pct / 100);
            });
        }

        let ivaTotal = 0;
        Object.values(grupos).forEach(g => {
            ivaTotal = r2(ivaTotal + g.iva);
        });

        const propina = r2(parseFloat(document.getElementById('m-input-propina')?.value) || 0);
        // subtotalGeneral ya es neto (el descuento de línea ya está restado en cada
        // subtotalNeto sumado arriba) — NO volver a restar descuentoTotal aquí, o el
        // descuento se aplicaría dos veces.
        const totalFactura = r2(subtotalGeneral + ivaTotal + iceTotal + propina);

        // ”€”€ Actualizar DOM ”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€”€

        // Subtotal general (neto: suma de los subtotales de línea, ya con descuento restado)
        const lblSubTotal = document.getElementById('m-lbl-subtotal');
        if (lblSubTotal) lblSubTotal.textContent = subtotalGeneral.toFixed(2);

        // Subtotales netos por tarifa IVA
        const contSubIva = document.getElementById('m-lbl-subtotales-iva');
        if (contSubIva) {
            contSubIva.innerHTML = '';
            Object.values(grupos).forEach(g => {
                const div = document.createElement('div');
                div.className = 'd-flex justify-content-between align-items-center mb-1 text-muted';
                div.innerHTML = `<span>Subtotal ${g.label}</span><span>${g.base.toFixed(2)}</span>`;
                contSubIva.appendChild(div);
            });
        }

        // Descuento total
        const lblDesc = document.getElementById('m-lbl-descuento');
        if (lblDesc) lblDesc.textContent = descuentoTotal.toFixed(2);
        fvMostrarPctDescuento(descuentoTotal, subtotalGeneral);

        // IVA por tarifa (solo tarifas > 0 con valor > 0)
        const contIvas = document.getElementById('m-lbl-ivas-grupo');
        if (contIvas) {
            contIvas.innerHTML = '';
            Object.values(grupos).forEach(g => {
                if (g.pct > 0 && g.iva > 0) {
                    const div = document.createElement('div');
                    div.className = 'd-flex justify-content-between align-items-center mb-1';
                    div.innerHTML = `<span class="text-muted">(+) IVA ${g.pct}%</span><span>${g.iva.toFixed(2)}</span>`;
                    contIvas.appendChild(div);
                }
            });
        }

        // ICE (solo si hay)
        const iceRow = document.getElementById('m-lbl-ice-row');
        const lblIce = document.getElementById('m-lbl-ice');
        if (iceTotal > 0) {
            iceRow?.classList.remove('d-none');
            if (lblIce) lblIce.textContent = iceTotal.toFixed(2);
        } else {
            iceRow?.classList.add('d-none');
        }

        // Total
        const lblTotal = document.getElementById('m-lbl-total');
        if (lblTotal) lblTotal.textContent = totalFactura.toFixed(2);

        // Contador de ítems
        const countItems = document.getElementById('m-count-items');
        if (countItems) countItems.textContent = document.querySelectorAll('#m-tbodyDetalle .row-detalle').length;

        // Sincronizar monto si hay un solo pago registrado — SOLO en borrador/nueva.
        // En una factura autorizada/anulada esto pisaba el monto REAL ya guardado
        // (cargado desde json.pagos[].total al reabrir) con el total recién
        // recalculado en vivo, que puede diferir en centavos si el modo de cálculo
        // de IVA de la empresa cambió después de emitida — corrompiendo en pantalla
        // el monto de un pago que ya es historia y no debería tocarse.
        if (FV_ES_BORRADOR) {
            const pagosValores = document.querySelectorAll('input[name="f_pago_valor[]"]');
            if (pagosValores.length === 1) pagosValores[0].value = totalFactura.toFixed(2);
        }

        // Regenerar asiento contable con los valores actuales de la factura (siempre, con debounce)
        if (typeof window.fvDebouncedRecalcularAsiento === 'function') {
            window.fvDebouncedRecalcularAsiento();
        }
    }

    // --- FORMAS DE PAGO SRI ---
    window.agregarFormaPago = function() {
        const container = document.getElementById('m-container-pagos');
        const opcionesHTML = Array.from(
            container.querySelector('select[name="f_pago_id[]"]').options
        ).map(o => `<option value="${o.value}" data-id="${o.dataset.id || ''}">${o.text}</option>`).join('');

        const div = document.createElement('div');
        div.className = 'row g-2 align-items-center mb-1 row-pago';
        div.innerHTML = `
            <div class="col-7">
                <select class="form-select form-select-sm border-0 bg-light" name="f_pago_id[]">
                    ${opcionesHTML}
                </select>
            </div>
            <div class="col-4">
                <input type="number" class="form-control form-control-sm text-end border-0 bg-light fw-bold" name="f_pago_valor[]" step="0.01" value="0.00">
            </div>
            <div class="col-1 text-center">
                <button type="button" class="btn btn-link btn-sm p-0 text-danger shadow-none" onclick="this.closest('.row-pago').remove(); calcTotales();" title="Eliminar">
                    <i class="bi bi-x-circle-fill"></i>
                </button>
            </div>
        `;
        container.appendChild(div);
        div.querySelector('input[name="f_pago_valor[]"]').focus();
    };

    // --- INFO ADICIONAL ---

    /**
     * Inserta la fila fija del cajero en info adicional si la config de empresa lo indica.
     * Se identifica con data-tipo="cajero". No tiene botón eliminar.
     */
    function insertarInfoCajero() {
        if (!EMPRESA_CONFIG.mostrar_cajero_factura || !USUARIO_NOMBRE) return;
        const tbody = document.getElementById('m-tbody-info-adicional');
        if (tbody.querySelector('tr[data-tipo="cajero"]')) return; // ya existe
        const tr = document.createElement('tr');
        tr.className = 'row-info-adicional';
        tr.dataset.tipo = 'cajero';
                tr.innerHTML = `
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" value="Cajero" readonly></td>
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:20px;font-size:0.78rem;" value="${USUARIO_NOMBRE}" readonly></td>
            <td class="p-0 text-center pe-1">
                <span class="text-muted small" title="Generado automáticamente"><i class="bi bi-lock-fill"></i></span>
            </td>
        `;
        tbody.appendChild(tr);
    }

    /**
     * Inserta o actualiza la fila del vendedor en info adicional.
     * Se identifica con data-tipo="vendedor". No tiene botón eliminar.
     * Se llama al abrir el modal y al cambiar el select de vendedor.
     */
    window.actualizarInfoVendedor = function(selectEl) {
        if (!EMPRESA_CONFIG.mostrar_vendedor_factura) return;
        const select = selectEl || document.getElementById('m-select-vendedor');
        const nombre = select?.options[select.selectedIndex]?.text || '';
        const tbody = document.getElementById('m-tbody-info-adicional');
        let fila = tbody.querySelector('tr[data-tipo="vendedor"]');

        if (!select?.value || !nombre || nombre === 'Seleccione...') {
            if (fila) fila.remove();
            return;
        }

        if (fila) {
            fila.querySelector('.input-info-detalle').value = nombre;
        } else {
            const tr = document.createElement('tr');
            tr.className = 'row-info-adicional';
            tr.dataset.tipo = 'vendedor';
                    tr.innerHTML = `
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" value="Vendedor" readonly></td>
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:20px;font-size:0.78rem;" value="${nombre}" readonly></td>
                <td class="p-0 text-center pe-1">
                    <span class="text-muted small" title="Se actualiza al cambiar el vendedor"><i class="bi bi-lock-fill"></i></span>
                </td>
            `;
            tbody.appendChild(tr);
        }
    };

    /**
     * Inserta o actualiza la fila fija de correo del cliente en info adicional.
     * Esta fila no tiene botón de eliminar y se identifica con data-tipo="correo-cliente".
     * Si el cliente no tiene correo registrado, elimina la fila (si existía).
     */
    function actualizarInfoCorreoCliente(email) {
        const tbody = document.getElementById('m-tbody-info-adicional');
        let filaCorreo = tbody.querySelector('tr[data-tipo="correo-cliente"]');

        if (!email) {
            if (filaCorreo) filaCorreo.remove();
            return;
        }

        if (filaCorreo) {
            // Solo actualiza el detalle si ya existe
            filaCorreo.querySelector('.input-info-detalle').value = email;
        } else {
            // Crea la fila fija (sin botÃ³n eliminar) y la agrega al final
            const tr = document.createElement('tr');
            tr.className = 'row-info-adicional';
            tr.dataset.tipo = 'correo-cliente';
            tr.innerHTML = `
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" value="Correo del cliente" readonly></td>
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:20px;font-size:0.78rem;" maxlength="300" value="${email}"></td>
                <td class="p-0 text-center pe-1">
                    <span class="text-muted small" title="Se actualiza al cambiar el cliente"><i class="bi bi-lock-fill"></i></span>
                </td>
            `;
            tbody.appendChild(tr);
        }
    }

    /**
     * Inserta o actualiza la fila fija del RUC del proveedor del sistema en info adicional
     * (Res. NAC-DGERCGC26-00000027 — App\Helpers\SriProveedorHelper). No editable ni eliminable:
     * el valor lo fuerza el servidor desde la configuración global en cada guardado, así que
     * editarlo en el modal no tendría efecto. Se identifica con data-tipo="ruc-proveedor".
     */
    function actualizarInfoRucProveedor(valor) {
        const tbody = document.getElementById('m-tbody-info-adicional');
        let fila = tbody.querySelector('tr[data-tipo="ruc-proveedor"]');

        if (!valor) {
            if (fila) fila.remove();
            return;
        }

        if (fila) {
            fila.querySelector('.input-info-detalle').value = valor;
        } else {
            const tr = document.createElement('tr');
            tr.className = 'row-info-adicional';
            tr.dataset.tipo = 'ruc-proveedor';
            tr.innerHTML = `
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" value="RUC Proveedor" readonly></td>
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:20px;font-size:0.78rem;" value="${valor}" readonly></td>
                <td class="p-0 text-center pe-1">
                    <span class="text-muted small" title="Requisito SRI (Res. NAC-DGERCGC26-00000027) — no editable"><i class="bi bi-lock-fill"></i></span>
                </td>
            `;
            tbody.appendChild(tr);
        }
    }

    window.agregarInfoAdicional = function() {
        const tbody = document.getElementById('m-tbody-info-adicional');
        const tr = document.createElement('tr');
        tr.className = 'row-info-adicional';
        // maxlength 300: concepto y detalle van a ventas_adicional (VARCHAR(300) en las dos columnas).
        tr.innerHTML = `
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" maxlength="300" placeholder="Concepto..."></td>
            <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle" style="padding:0 4px;height:20px;font-size:0.78rem;" maxlength="300" placeholder="Detalle..."></td>
            <td class="p-0 text-center pe-1">
                <button type="button" class="btn btn-link btn-sm p-0 m-0 text-danger shadow-none" onclick="this.closest('tr').remove();">
                    <i class="bi bi-x-circle-fill"></i>
                </button>
            </td>
        `;
        // Siempre insertar antes de la primera fila fija (data-tipo)
        const primeraFija = tbody.querySelector('tr[data-tipo]');
        if (primeraFija) {
            tbody.insertBefore(tr, primeraFija);
        } else {
            tbody.appendChild(tr);
        }
        tr.querySelector('.input-info-concepto').focus();
    };

    // ── Pestañas dinámicas de módulos relacionados (antes de la pestaña SRI) ──
    function fvLimpiarPestanhasRelacionadas() {
        document.querySelectorAll('#modalNuevaFactura .fv-rel-tab, #modalNuevaFactura .fv-rel-pane')
            .forEach(el => el.remove());
    }

    async function fvCargarPestanhasRelacionadas(idFactura) {
        fvLimpiarPestanhasRelacionadas();
        idFactura = parseInt(idFactura) || 0;
        if (!idFactura) return;

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getRelacionesAjax?id=${idFactura}`);
            const json = await resp.json();
            if (!json.ok || !Array.isArray(json.relaciones) || json.relaciones.length === 0) return;

            const nav     = document.getElementById('tabsFacturaVenta');
            const sriLi    = document.getElementById('tab-fv-sri-btn')?.closest('.nav-item');
            const content = document.querySelector('#modalNuevaFactura .tab-content.border-top');
            const sriPane = document.getElementById('m-tab-respuestas-sri');
            if (!nav || !sriLi || !content || !sriPane) return;

            json.relaciones.forEach(rel => {
                const paneId = 'm-tab-rel-' + rel.key;
                const icono  = rel.icono || 'bi-link-45deg';

                // Pestaña (nav), insertada ANTES de la de SRI
                const li = document.createElement('li');
                li.className = 'nav-item fv-rel-tab';
                li.innerHTML = `<a class="nav-link py-2 small" id="tab-fv-rel-${rel.key}-btn" data-bs-toggle="tab" href="#${paneId}" role="tab" style="white-space:nowrap;"><i class="bi ${icono} me-1"></i> ${rel.label}</a>`;
                nav.insertBefore(li, sriLi);

                // Contenido: resumen (campos) + botón para abrir el documento
                const r = rel.resumen || {};
                const campos = (r.campos || []).map(c =>
                    `<div class="col-6 col-md-4 mb-2"><div class="small text-muted">${c.label}</div><div class="fw-semibold">${(c.valor ?? '')}</div></div>`
                ).join('');
                const pane = document.createElement('div');
                pane.className = 'tab-pane fade p-3 fv-rel-pane';
                pane.id = paneId;
                pane.setAttribute('role', 'tabpanel');
                pane.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h6 class="fw-bold mb-0"><i class="bi ${icono} me-2 text-primary"></i>${rel.label}${r.numero ? ' · ' + r.numero : ''}</h6>
                        ${r.url_abrir ? `<a href="${r.url_abrir}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir ${rel.label}</a>` : ''}
                    </div>
                    <div class="row">${campos || '<div class="col-12 text-muted small">Sin datos.</div>'}</div>`;
                content.insertBefore(pane, sriPane);
            });
        } catch (e) { /* silencioso: las pestañas relacionadas son informativas */ }
    }

    /**
     * Bloqueo de edición (CMG_Bloqueo): evita que una factura en borrador se
     * guarde/elimine mientras otro usuario ya la tiene abierta. Solo aplica a
     * borradores: una factura autorizada solo permite "Actualizar Vendedor" y
     * no se puede eliminar, así que el riesgo de choque no aplica ahí.
     */
    function FV_mostrarAvisoBloqueo(info) {
        const aviso = document.getElementById('aviso-bloqueo-factura');
        const texto = document.getElementById('aviso-bloqueo-factura-texto');
        if (!aviso || !texto) return;
        const contexto = info.modulo_contexto ? ` (${info.modulo_contexto})` : '';
        texto.textContent = `Esta factura la está usando ahora mismo ${info.usuario || 'otro usuario'}${contexto}. Puedes verla, pero no editarla ni eliminarla hasta que termine.`;
        aviso.classList.remove('d-none');
        document.getElementById('btnGuardarFacturaModal')?.classList.add('d-none');
        document.getElementById('btnEliminarFacturaModal')?.classList.add('d-none');
    }

    function FV_ocultarAvisoBloqueo() {
        document.getElementById('aviso-bloqueo-factura')?.classList.add('d-none');
    }

    document.getElementById('modalNuevaFactura')?.addEventListener('hidden.bs.modal', function(event) {
        if (event.target.id !== 'modalNuevaFactura') return; // ignora sub-modales anidados (NC, ND, GR)
        if (typeof window.CMG_Bloqueo !== 'undefined') window.CMG_Bloqueo.detener();
    });

    /** Toma el bloqueo de edición de una factura en borrador (ver bloqueo-edicion.js). */
    function fvIniciarBloqueoFactura(id) {
        if (typeof window.CMG_Bloqueo === 'undefined') return;
        window.CMG_Bloqueo.iniciar({
            urlBase: `${B_URL}/${RUTA_MODULO}`,
            idRegistro: id,
            moduloContexto: 'Factura de Venta',
            onBloqueado: FV_mostrarAvisoBloqueo,
            onPerdido: () => {
                Swal.fire({ icon: 'warning', title: 'Perdiste el control de esta factura', text: 'Otro usuario la tomó. Guarda tus cambios pendientes con cuidado o recarga.' });
                document.getElementById('btnGuardarFacturaModal')?.classList.add('d-none');
                document.getElementById('btnEliminarFacturaModal')?.classList.add('d-none');
            }
        });
    }

    window.abrirModalFacturaVer = async function(row) {
        const data = JSON.parse(row.dataset.row);
        const id = parseInt(data.id) || 0;

        // Bloquear cargarSecuencial ANTES del reset para que ninguna llamada asÃ­ncrona lo sobreescriba
        FV_BLOQUEAR_SECUENCIAL = true;
        fvResetearModal();
        FV_ID_ACTIVO = id;
        // Factura existente: se oculta la vista previa del RUC Proveedor — ese campo
        // solo se guarda en documentos nuevos (ver comentario junto al <tbody>).
        document.getElementById('m-tbody-ruc-proveedor-preview')?.classList.add('d-none');
        // Pestañas de módulos relacionados (proforma, etc.) — solo las que tengan datos.
        fvCargarPestanhasRelacionadas(id);
        FV_FECHA_EMISION = (data.fecha_emision || '').split(' ')[0].split('T')[0] || null;
        FV_CLIENTE_RUC   = (data.cliente_ruc || '').trim();

        // TÃ­tulo con nÃºmero de factura
        const tituloEl = document.querySelector('#modalNuevaFactura .modal-title');
        
        // Si data tiene los campos, los usamos para el tÃ­tulo inicial, sino mantenemos lo que hay o usamos vacÃ­os
        const padEst = (data.establecimiento || '').toString().padStart(3, '0');
        const padPunto = (data.punto_emision || '').toString().padStart(3, '0');
        const padSec = (data.secuencial || '').toString().padStart(9, '0');
        
        // Solo actualizar el tÃ­tulo si tenemos datos reales o si no hay tÃ­tulo puesto
        if (data.establecimiento || data.secuencial || (tituloEl && tituloEl.textContent.includes('Nueva factura'))) {
            const num = padEst + '-' + padPunto + '-' + padSec;
            const nombreCliente = data.cliente_nombre ? ' - ' + data.cliente_nombre : '';
            if (tituloEl) tituloEl.innerHTML = '<i class="bi bi-receipt-cutoff me-2"></i>Factura: ' + num + nombreCliente;
        }



        // Fecha de emisiÃ³n (sÃ³lo parte de fecha YYYY-MM-DD)
        const form = document.getElementById('formFacturaModal');
        const fechaInput = form?.querySelector('[name="fecha_emision"]');
        if (fechaInput && data.fecha_emision) {
            fechaInput.value = (data.fecha_emision || '').split(' ')[0].split('T')[0];
        }

        // Punto de emisiÃ³n: solo setear valor, NO llamar syncSerie para no pisar el secuencial
        const selPunto = document.getElementById('m-select-puntos');
        if (selPunto && data.id_punto_emision) {
            selPunto.value = data.id_punto_emision;
            // Sincronizar solo el id_establecimiento, sin recargar el secuencial
            const opt = selPunto.options[selPunto.selectedIndex];
            if (opt) {
                const estInput = document.getElementById('m-id-establecimiento');
                if (estInput) estInput.value = opt.dataset.est || '';
            }
        }

        // Secuencial: mostrar el de la factura cargada, no el siguiente consecutivo
        const inputSec = document.getElementById('m-input-secuencial');
        if (inputSec) {
            inputSec.value = data.secuencial || '';
            inputSec.classList.remove('border-warning');
            inputSec.title = 'Secuencial original de la factura';
        }

        // Cliente bÃ¡sico (datos del listado para mostrar mientras carga el AJAX)
        const idClienteInput = document.getElementById('m-id-cliente');
        const searchClienteInput = document.getElementById('m-search-cliente');
        const infoBarCliente = document.getElementById('m-info-cliente');
        if (idClienteInput) idClienteInput.value = data.id_cliente || '';
        if (searchClienteInput) searchClienteInput.value = data.cliente_nombre || '';
        const rucLbl = document.getElementById('m-lbl-cliente-ruc');
        if (rucLbl) rucLbl.textContent = data.cliente_ruc || '';
        fvMostrarTipoIdCliente('');   // lo llena la cabecera completa que llega por AJAX
        if (infoBarCliente) infoBarCliente.classList.remove('d-none');
        fvMarcarEstrellaCliente();

        // Botón eliminar: visible para borradores con permiso, y además para el
        // superadmin (nivel 3) en cualquier otro estado — caso: una factura cargada
        // por error (p. ej. saldos iniciales) que no se quiere conservar.
        const btnElim = document.getElementById('btnEliminarFacturaModal');
        const btnAnular = document.getElementById('btnAnularFacturaModal');
        const esBorrador = (data.estado || '') === 'borrador';
        const esAnulado = (data.estado || '') === 'anulado';
        const puedeEliminarForzado = ES_SUPERADMIN && !esBorrador && <?= !empty($perm['eliminar']) ? 'true' : 'false' ?>;

        if (btnElim) {
            if ((esBorrador && <?= !empty($perm['eliminar']) ? 'true' : 'false' ?>) || puedeEliminarForzado) {
                btnElim.classList.remove('d-none');
                btnElim.innerHTML = puedeEliminarForzado
                    ? '<i class="bi bi-trash3 me-1"></i> Eliminar (superadmin)'
                    : '<i class="bi bi-trash3 me-1"></i> Eliminar borrador';
                btnElim.title = puedeEliminarForzado
                    ? 'Elimina la factura aunque no esté en borrador. Solo superadmin.'
                    : '';
            } else {
                btnElim.classList.add('d-none');
            }
        }

        if (btnAnular) {
            // Se puede anular solo si el estado es autorizado (insensible a mayÃºsculas y flexible)
            const stTrim = (data.estado || '').toLowerCase().trim();
            const esAutorizado = stTrim.includes('autorizado') || stTrim.includes('autorizada');

            if (esAutorizado && PERM_ACTUALIZAR) {
                btnAnular.classList.remove('d-none');
            } else {
                btnAnular.classList.add('d-none');
            }
        }
        // Botón guardar: visible en borrador; ya emitida, solo con permiso de actualizar.
        // El texto lo pone fvPintarBotonGuardar(): "Guardar" hasta que el usuario cambie
        // algo (se recalcula con el estado real cuando llega la cabecera del servidor).
        const btnGuardar = document.getElementById('btnGuardarFacturaModal');
        if (btnGuardar) {
            if (esBorrador || (!esAnulado && PERM_ACTUALIZAR)) {
                btnGuardar.classList.remove('d-none');
            } else {
                btnGuardar.classList.add('d-none');
            }
        }
        fvPintarBotonGuardar(data.estado || '');

        // Limpiar campos de trazabilidad inicial
        if (document.getElementById('m-lbl-creado-por')) document.getElementById('m-lbl-creado-por').textContent = '...';
        if (document.getElementById('m-lbl-responsable-por')) document.getElementById('m-lbl-responsable-por').textContent = data.usuario_nombre || '...';
        if (document.getElementById('m-lbl-actualizado-por')) document.getElementById('m-lbl-actualizado-por').textContent = '...';

        // Mostrar todas las pestaÃ±as configuradas en ediciÃ³n/vista
        document.querySelectorAll('#tabsFacturaVenta .nav-item').forEach(li => {
            li.classList.remove('d-none');
        });

        // Asegurar que fvActualizarEstadoBotones se llame para los botones superiores
        fvActualizarEstadoBotones(data.estado || 'borrador');

        if (typeof window.CMG_Bloqueo !== 'undefined') {
            // Esperado: si no, esta liberación puede llegar al servidor DESPUÉS del "tomar" de
            // abajo y borrar el lock recién tomado (ver comentario en bloqueo-edicion.js).
            await window.CMG_Bloqueo.detener(); // libera el lock de la factura anterior, si había uno
            if (esBorrador) fvIniciarBloqueoFactura(id);
        }

        modalMain.show();

        // Mostrar loader: la carga completa vía AJAX puede tardar y sin esto el
        // usuario ve el modal "vacío" y piensa que la factura no tiene datos.
        document.getElementById('fv-modal-loader')?.classList.remove('d-none');

        // Cargar cobros en background para mostrar el botón de pago con tarjeta
        fvCargarCobrosTab();

        // Solo pinta la ÚLTIMA factura pedida: si se abren dos seguidas, la respuesta
        // tardía de la primera no debe sobrescribir el modal de la segunda.
        const token = (window.FV_aperturaToken = (window.FV_aperturaToken || 0) + 1);
        let _cargaCompleta = false;

        // Cargar datos completos vÃ­a AJAX
        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getFacturaAjax?id=${id}`, { cache: 'no-store' });
            const json = await resp.json();
            if (token !== window.FV_aperturaToken) return;
            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'No se pudo cargar la factura', text: json.mensaje || json.error || 'Intenta cerrar y volver a abrir esta factura.' });
                return;
            }

            const cab = json.cabecera;

            // Sincronizar los globales con la cabecera autoritativa del servidor
            // (importante cuando se recarga por id, p. ej. tras guardar: así el
            // chequeo de fecha del SRI usa la fecha realmente guardada).
            FV_FECHA_EMISION = (cab.fecha_emision || '').split(' ')[0].split('T')[0] || null;
            FV_CLIENTE_RUC   = (cab.cliente_ruc || '').trim();

            // Actualizar tÃ­tulo con datos reales completos (aplicando padding)
            const rEst = (cab.establecimiento || '').toString().padStart(3, '0');
            const rPunto = (cab.punto_emision || '').toString().padStart(3, '0');
            const rSec = (cab.secuencial || '').toString().padStart(9, '0');
            const numReal = rEst + '-' + rPunto + '-' + rSec;
            if (tituloEl) tituloEl.innerHTML = '<i class="bi bi-receipt-cutoff me-2"></i>Factura: ' + numReal + ' - ' + (cab.cliente_nombre || '');


            // â”€â”€ Datos completos del cliente â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            if (idClienteInput) idClienteInput.value = cab.id_cliente || '';
            if (searchClienteInput) searchClienteInput.value = cab.cliente_nombre || '';
            const tipoIdInput = document.getElementById('m-tipo-id-cliente');
            const nomTipoIdInput = document.getElementById('m-nombre-tipo-id-cliente');
            if (tipoIdInput) tipoIdInput.value = cab.cliente_tipo_id || '';
            if (nomTipoIdInput) nomTipoIdInput.value = cab.cliente_nombre_tipo_id || '';
            if (rucLbl) rucLbl.textContent = cab.cliente_ruc || '';
            fvMostrarTipoIdCliente(cab.cliente_nombre_tipo_id);
            const dirLbl = document.getElementById('m-lbl-cliente-direccion');
            const telLbl = document.getElementById('m-lbl-cliente-telefono');
            const mailLbl = document.getElementById('m-lbl-cliente-correo');
            if (dirLbl) dirLbl.textContent = cab.cliente_direccion || 'No especificada';
            if (telLbl) telLbl.textContent = cab.cliente_telefono || 'Sin teléfono registrado';
            if (mailLbl) mailLbl.textContent = cab.cliente_email || 'Sin correo registrado';
            if (infoBarCliente) infoBarCliente.classList.remove('d-none');

            // â”€â”€ Secuencial: confirmar el valor guardado desde la cabecera completa â”€â”€
            if (inputSec && cab.secuencial) {
                inputSec.value = cab.secuencial;
                inputSec.classList.remove('border-warning');
                inputSec.title = 'Secuencial original de la factura';
            }

            // â”€â”€ Vendedor â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            const selVendedor = document.getElementById('m-select-vendedor');
            if (selVendedor) {
                selVendedor.value = cab.id_vendedor || '';
                // La fila fija "vendedor" de info adicional se excluye a propósito
                // de la reconstrucción genérica de abajo (ver NOMBRES_FIJOS); sin
                // esta llamada, reabrir una factura que ya tenía vendedor la deja
                // sin esa fila y el próximo guardado la borra de la BD.
                actualizarInfoVendedor(selVendedor);
            }

            // â”€â”€ SRI: Clave de acceso, Ambiente y EmisiÃ³n â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            const elClaveAcceso = document.getElementById('sri-clave-acceso');
            const elAmbiente = document.getElementById('sri-ambiente');
            const elEmision = document.getElementById('sri-tipo-emision');

            if (elClaveAcceso) elClaveAcceso.value = cab.clave_acceso || '';

            const elNumAut = document.getElementById('sri-numero-autorizacion');
            if (elNumAut) elNumAut.value = cab.numero_autorizacion || cab.clave_acceso || '';

            if (elAmbiente) {
                const amb = parseInt(cab.tipo_ambiente);
                elAmbiente.value = (amb === 1) ? '1 - PRUEBAS' : (amb === 2 ? '2 - PRODUCCIÓN' : (cab.tipo_ambiente || '—'));
            }
            if (elEmision) {
                const emi = parseInt(cab.tipo_emision);
                elEmision.value = (emi === 1) ? '1 - NORMAL' : (cab.tipo_emision || '—');
            }

            // Actualizar badge estado SRI, fecha autorización y mensajes
            fvActualizarPestanhaSri({
                estado_sri: cab.estado_sri || cab.estado || 'pendiente',
                numero_autorizacion: cab.numero_autorizacion || cab.clave_acceso || '',
                fecha_autorizacion: cab.fecha_autorizacion || '',
                mensajes_sri: cab.mensajes_sri || null,
            });

            // Campos de anulación SRI
            const elNroDoc = document.getElementById('sri-numero-documento');
            if (elNroDoc) {
                const est  = (cab.establecimiento  || '').toString().padStart(3, '0');
                const pto  = (cab.punto_emision    || '').toString().padStart(3, '0');
                const sec  = (cab.secuencial       || '').toString().padStart(9, '0');
                elNroDoc.value = `${est}-${pto}-${sec}`;
            }
            const elIdentif = document.getElementById('sri-identificacion-cliente');
            if (elIdentif) elIdentif.value = cab.cliente_ruc || '';
            const elCorreo = document.getElementById('sri-correo-cliente');
            if (elCorreo) elCorreo.value = cab.cliente_email || '';

            // Cargar historiales
            fetchHistorialVenta(id);
            fvCargarHistorialSri(id);
            window.FV_CAB_ACTIVA = { estado: cab.estado, tipo_ambiente: cab.tipo_ambiente, cliente_email: cab.cliente_email };
            fvCargarAnulacionesSri(id, window.FV_CAB_ACTIVA);

            // â”€â”€ CrÃ©dito / observaciones â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            const inputObs = document.getElementById('m-input-observaciones');
            const inputDias = document.getElementById('m-input-dias-credito');
            if (inputObs) inputObs.value = cab.observaciones || '';
            if (inputDias) inputDias.value = cab.dias_credito || 0;
            // Placa del vehículo (operadoras de transporte)
            const inputPlaca = document.getElementById('m-input-placa');
            if (inputPlaca) inputPlaca.value = cab.placa || '';
            // Plazo SRI: tomar del primer pago guardado
            const selPlazoCred = form?.querySelector('[name="sri_plazo"]');
            if (selPlazoCred && json.pagos && json.pagos.length > 0 && json.pagos[0].unidad_tiempo) {
                selPlazoCred.value = json.pagos[0].unidad_tiempo;
            }

            // â”€â”€ Detalles (limpiar fila vacÃ­a inicial y cargar) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            document.querySelectorAll('#m-tbodyDetalle tr.row-detalle').forEach(tr => tr.remove());

            // Si hay detalles, establecer la bodega del primer Ã­tem en el selector cabecera
            if (json.detalles.length > 0) {
                const selBodegaHeader = document.getElementById('m-select-bodega');
                if (selBodegaHeader) {
                    selBodegaHeader.value = json.detalles[0].id_bodega || '';
                }
            }

            // En una factura autorizada/anulada el lote y la caducidad son de solo lectura:
            // basta mostrar lo guardado, sin consultar a getLotesAjax los lotes con stock
            // (una petición por línea: cientos en una factura grande, y en fila por el
            // candado de sesión).
            const fvCargaEsBorrador = (cab.estado || '').toLowerCase().trim() === 'borrador';
            const fvLotesPendientes = [];
            FV_CARGANDO_DETALLES = true;
            // Sin medir la altura de cada descripción mientras se cargan (ver
            // detalle_columnas.js): se ajustan todas juntas al reanudar, en el finally.
            FV_DET.pausarAjuste(true);
            try {
            json.detalles.forEach(d => {
                agregarFila();
                // agregarFila() hace appendChild: la fila nueva es la última del tbody.
                const tr = document.getElementById('m-tbodyDetalle').lastElementChild;
                if (!tr || !tr.classList.contains('row-detalle')) return;

                tr.querySelector('.input-id-producto').value = d.id_producto || '';
                tr.dataset.idProducto = d.id_producto || '';
                tr.dataset.tipoProduccion = d.tipo_produccion || '01';
                tr.dataset.inventariable = d.inventariable;
                tr.querySelector('.input-descripcion').value = d.descripcion || '';
                tr.dataset.nombreCatalogo = d.producto_nombre || d.descripcion || '';
                tr.dataset.descElegida = d.descripcion || '';
                tr.querySelector('.input-codigo').value = d.codigo_principal || '';
                tr.querySelector('.input-casillero').value = d.casillero || '';
                tr.querySelector('.input-codigo-auxiliar').value = d.codigo_auxiliar || '';
                tr.querySelector('.input-cantidad').value = parseFloat(d.cantidad || 1).toFixed(fvDecCant());
                tr.querySelector('.input-precio').value = parseFloat(d.precio_unitario || 0).toFixed(fvDecPrecio());
                tr.querySelector('.input-desc').value = parseFloat(d.descuento || 0).toFixed(2);
                const inputAdi = tr.querySelector('.input-adicional');
                if (inputAdi) inputAdi.value = d.info_adicional || '';

                // Ficha del producto (ícono ⓘ): datos en vivo del catálogo, no del detalle.
                // Solo líneas con producto de catálogo; un ítem libre no tiene ficha.
                fvPintarInfoProducto(tr, d.id_producto ? {
                    nombre: d.producto_nombre,
                    codigo: d.producto_codigo,
                    codigo_auxiliar: d.codigo_auxiliar,
                    codigo_barras: d.producto_codigo_barras,
                    categoria: d.producto_categoria,
                    marca: d.producto_marca,
                    unidad: d.producto_unidad_base,
                    ubicacion: d.producto_ubicacion,
                    tipo_produccion: d.tipo_produccion,
                    // Precio del catálogo HOY (no el de la línea guardada).
                    precio_base: d.producto_precio_base != null ? parseFloat(d.producto_precio_base).toFixed(fvDecPrecio()) : ''
                } : null);

                // Control de visibilidad de Lotes, Caducidad y NUP según configuración y tipo de producto.
                // OJO: d.inventariable/d.tipo_produccion vienen del producto ACTUAL (JOIN en vivo,
                // no una foto de cuando se guardó la factura). Si el producto cambió de tipo o se
                // eliminó después, esInventariable puede dar false aunque el detalle sí tenga
                // lote/caducidad/nup guardados. 'sin_lote' y la fecha de hoy son valores centinela
                // que se guardan siempre en líneas inventariables cuando el lote NO es obligatorio
                // (ver FacturaVentaService), así que no cuentan como "dato real" para este fallback.
                const esInventariable = (d.inventariable == true || d.inventariable == 'true' || d.inventariable == 1) && (d.tipo_produccion !== '02');
                const tieneLoteReal = !!d.numero_lote && d.numero_lote !== 'sin_lote';
                const tieneDatoGuardado = tieneLoteReal || !!d.nup;

                if (EMPRESA_CONFIG.obligatorio_lotes) {
                    const fLote = tr.querySelector('.input-lote');
                    if (fLote) fLote.classList.toggle('d-none', !(esInventariable || tieneDatoGuardado));
                }
                if (EMPRESA_CONFIG.obligatorio_caducidad) {
                    const fCad = tr.querySelector('.input-caducidad');
                    if (fCad) fCad.classList.toggle('d-none', !(esInventariable || tieneDatoGuardado));
                }
                if (EMPRESA_CONFIG.obligatorio_nup) {
                    const fNup = tr.querySelector('.input-nup');
                    if (fNup) {
                        fNup.classList.toggle('d-none', !(esInventariable || tieneDatoGuardado));
                        // A diferencia de Lote/Caducidad, el NUP no se restaura vía
                        // cargarLotesFila() (esa consulta no lo trae) — hay que setearlo
                        // directo desde el detalle guardado.
                        fNup.value = d.nup || '';
                    }
                }

                // Carga de Lotes y Caducidad
                const selLote = tr.querySelector('.input-lote');
                const selCad = tr.querySelector('.input-caducidad');
                if (selLote) {
                    selLote.dataset.originalLote = d.numero_lote || '';
                }
                if (selCad) {
                    selCad.dataset.originalCad = d.fecha_caducidad || '';
                }

                if ((esInventariable || tieneDatoGuardado) && (selLote || selCad)) {
                    // Garantía final: tras cargarLotesFila (async: trae lotes de stock y arma
                    // los selects), forzar SIEMPRE el lote y la caducidad GUARDADOS en la BD.
                    // Es inmune a cualquier corte interno de cargarLotesFila (excepción, caso
                    // borde de "lote en stock con caducidad distinta", etc.): lo que está en
                    // ventas_detalle se muestra, inyectando la opción si no está en el select.
                    const savedLote = d.numero_lote || '';
                    const savedCad  = d.fecha_caducidad || '';
                    const fvRestaurarLoteGuardado = () => {
                        const sl = tr.querySelector('.input-lote');
                        const sc = tr.querySelector('.input-caducidad');
                        if (sl && savedLote && savedLote !== 'sin_lote') {
                            if (!Array.from(sl.options).some(o => o.value === savedLote)) {
                                const o = new Option(savedLote, savedLote);
                                o.dataset.stock = 0;
                                sl.appendChild(o);
                            }
                            sl.value = savedLote;
                        }
                        if (sc && savedCad) {
                            if (!Array.from(sc.options).some(o => o.value === savedCad)) {
                                const o = new Option(fvFechaCadTexto(savedCad), savedCad);
                                o.dataset.stock = 0;
                                sc.appendChild(o);
                            }
                            sc.value = savedCad;
                        }
                        if (!FV_ES_BORRADOR) fvRefrescarTextoSelectsLectura(tr);
                    };
                    // Borrador: los lotes de todas las líneas se piden juntos al terminar
                    // el bucle (fvCargarLotesEnBloque). Solo lectura: basta lo guardado.
                    if (fvCargaEsBorrador) fvLotesPendientes.push({ tr, alTerminar: fvRestaurarLoteGuardado });
                    else Promise.resolve().then(fvRestaurarLoteGuardado);
                }

                // Carga de Medidas y Factores
                const selMedida = tr.querySelector('.input-medida');
                if (selMedida && d.id_tipo_medida) {
                    const compatibles = (typeof UNIDADES !== 'undefined') ? UNIDADES.filter(u => u.id_tipo == d.id_tipo_medida) : [];
                    if (compatibles.length > 0) {
                        selMedida.innerHTML = '';
                        compatibles.forEach(u => {
                            const opt = document.createElement('option');
                            opt.value = u.id;
                            opt.textContent = u.nombre;
                            opt.dataset.factor = u.factor_base || 1;
                            if (u.id == (d.id_unidad_medida || d.id_medida_base)) opt.selected = true;
                            selMedida.appendChild(opt);
                        });

                        // Mostrar solo si la configuraciÃ³n lo permite
                        if (EMPRESA_CONFIG.mostrar_unidad_medida) {
                            selMedida.classList.remove('d-none');
                        }

                        // Establecer factor original para futuras conversiones
                        const baseUnit = compatibles.find(u => u.id == (d.id_medida_base || d.id_unidad_medida));
                        if (baseUnit) {
                            tr.querySelector('.input-factor-original').value = baseUnit.factor_base || 1;
                        }
                    }
                }

                // Tarifa IVA: se prioriza el codigoPorcentaje del SRI porque 0%, "No
                // objeto" (6) y "Exento" (7) comparten tarifa 0 y no se distinguen por
                // el porcentaje. Respaldos: id_tarifa_iva y, por último, el porcentaje.
                // Se selecciona la OPCIÓN exacta (opt.selected), no por .value: ante
                // varias opciones con el mismo valor, .value elegiría siempre la primera.
                const selIva = tr.querySelector('.input-iva');
                if (selIva) {
                    const opts = Array.from(selIva.options);
                    const ivaTarifa = (d.impuestos || []).find(i => i.codigo_impuesto == '2');
                    let opt = null;
                    if (ivaTarifa && ivaTarifa.codigo_porcentaje != null && ivaTarifa.codigo_porcentaje !== '') {
                        opt = opts.find(o => o.dataset.codigo == ivaTarifa.codigo_porcentaje);
                    }
                    if (!opt && d.id_tarifa_iva) {
                        opt = opts.find(o => o.dataset.id == d.id_tarifa_iva);
                    }
                    if (!opt) {
                        const pct = ivaTarifa ? parseFloat(ivaTarifa.tarifa)
                                  : (d.porcentaje_iva != null && d.porcentaje_iva !== '' ? parseFloat(d.porcentaje_iva) : null);
                        if (pct != null) opt = opts.find(o => Math.abs(parseFloat(o.value) - pct) < 0.001);
                    }
                    if (!opt) {
                        // Tarifa histórica que ya no está activa en el catálogo (p.ej. IVA 12% de
                        // años anteriores, hoy inactivo): se agrega la opción SOLO para este
                        // documento, para mostrar el IVA real con que se emitió. No afecta a
                        // documentos nuevos (el catálogo sigue ofreciendo solo tarifas activas).
                        const codH = (ivaTarifa && ivaTarifa.codigo_porcentaje != null && ivaTarifa.codigo_porcentaje !== '') ? ivaTarifa.codigo_porcentaje : null;
                        const pctH = ivaTarifa ? parseFloat(ivaTarifa.tarifa)
                                   : (d.porcentaje_iva != null && d.porcentaje_iva !== '' ? parseFloat(d.porcentaje_iva) : null);
                        if (pctH != null && !isNaN(pctH)) {
                            opt = document.createElement('option');
                            opt.value = pctH;
                            if (codH != null) opt.dataset.codigo = codH;
                            opt.textContent = pctH + '%';
                            selIva.appendChild(opt);
                        }
                    }
                    if (opt) opt.selected = true;
                }

                // Carga de Precios y Variantes
                const selPrecios = tr.querySelector('.input-lista-precios');
                const selVar = tr.querySelector('.input-variante');

                // Establecer precio base original (importante para conversiones y variantes)
                // Si no viene en d, usamos el precio unitario actual como base
                const pBase = parseFloat(d.precio_base || d.precio_unitario || 0);
                tr.querySelector('.input-precio-base-original').value = pBase;

                if (selPrecios) {
                    selPrecios.innerHTML = '';
                    // OpciÃ³n base
                    const optBase = document.createElement('option');
                    optBase.value = pBase;
                    optBase.textContent = `P. Base ($${pBase.toFixed(fvDecPrecio())})`;
                    selPrecios.appendChild(optBase);

                    // Otras opciones de la lista
                    if (d.precios_lista && d.precios_lista.length > 0) {
                        d.precios_lista.forEach(pl => {
                            const opt = document.createElement('option');
                            opt.value = pl.precio;
                            opt.textContent = `${pl.nombre_precio} ($${parseFloat(pl.precio).toFixed(fvDecPrecio())})`;
                            selPrecios.appendChild(opt);
                        });
                    }

                    // El selector solo se muestra si el producto tiene precios adicionales.
                    selPrecios.classList.toggle('d-none', !(d.precios_lista && d.precios_lista.length > 0));

                    // Intentar seleccionar el precio que coincida con el guardado
                    const precioActual = parseFloat(d.precio_unitario || 0);
                    const optMatch = Array.from(selPrecios.options).find(o => Math.abs(parseFloat(o.value) - precioActual) < 0.001);
                    if (optMatch) selPrecios.value = optMatch.value;

                    selPrecios.onchange = () => {
                        tr.querySelector('.input-precio').value = parseFloat(selPrecios.value).toFixed(fvDecPrecio());
                        syncPrecioIva(tr.querySelector('.input-precio'));
                    };
                }

                if (selVar && d.variantes && d.variantes.length > 0) {
                    const contVarRow = tr.querySelector('.container-variante');
                    if (contVarRow) contVarRow.classList.remove('d-none');
                    selVar.innerHTML = '<option value="">Variantes...</option>';
                    d.variantes.forEach(v => {
                        const opt = document.createElement('option');
                        opt.value = v.precio_adicional || 0;
                        opt.textContent = `${v.nombre}: ${v.valor} (+${parseFloat(v.precio_adicional || 0).toFixed(2)})`;
                        opt.dataset.nombre = v.nombre;
                        opt.dataset.valor = v.valor;
                        opt.dataset.id = v.id;
                        selVar.appendChild(opt);
                    });

                    // Preseleccionar la variante guardada: primero por id (dato estructurado,
                    // confiable); si la línea es de antes de esta columna, cae al fuzzy-match
                    // viejo sobre el texto libre de "info adicional".
                    let optMatch = null;
                    if (d.id_producto_variante) {
                        optMatch = Array.from(selVar.options).find(o => String(o.dataset.id) === String(d.id_producto_variante));
                    }
                    if (!optMatch && d.info_adicional) {
                        optMatch = Array.from(selVar.options).find(o => d.info_adicional.includes(`${o.dataset.nombre}: ${o.dataset.valor}`));
                    }
                    if (optMatch) {
                        selVar.value = optMatch.value;
                        tr.querySelector('.input-id-variante').value = optMatch.dataset.id || '';
                    }

                    selVar.onchange = () => {
                        tr.querySelector('.input-id-variante').value = selVar.selectedIndex > 0 ? (selVar.options[selVar.selectedIndex].dataset.id || '') : '';
                        const base = parseFloat(tr.querySelector('.input-precio-base-original').value) || 0;
                        const add = parseFloat(selVar.value) || 0;
                        tr.querySelector('.input-precio').value = (base + add).toFixed(fvDecPrecio());

                        const opt = selVar.options[selVar.selectedIndex];
                        const inputAdi = tr.querySelector('.input-adicional');
                        if (opt.value && opt.dataset.nombre) {
                            inputAdi.value = `${opt.dataset.nombre}: ${opt.dataset.valor}`;
                        }
                        syncPrecioIva(tr.querySelector('.input-precio'));
                    };
                }

                // syncPrecioIva y no calcFila: calcFila no toca "P. Con Imp.", así que
                // la columna se quedaba en el 0.00 con el que nace la fila. syncPrecioIva
                // la calcula desde el precio y el IVA ya cargados, y termina en calcFila.
                syncPrecioIva(tr.querySelector('.input-precio'));
            });
            } finally {
                FV_CARGANDO_DETALLES = false;
                FV_DET.pausarAjuste(false);
            }
            fvCargarLotesEnBloque(fvLotesPendientes);   // sin await: el modal no espera los lotes

            // â”€â”€ Formas de pago SRI â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            const contPagos = document.getElementById('m-container-pagos');
            if (contPagos && json.pagos && json.pagos.length > 0) {
                // Eliminar filas extra pero CONSERVAR la primera (tiene las opciones del select generadas por PHP)
                contPagos.querySelectorAll('.row-pago:not(:first-child)').forEach(r => r.remove());
                json.pagos.forEach((p, idx) => {
                    let lastRow;
                    if (idx === 0) {
                        lastRow = contPagos.querySelector('.row-pago');
                    } else {
                        agregarFormaPago();
                        const rows = contPagos.querySelectorAll('.row-pago');
                        lastRow = rows[rows.length - 1];
                    }
                    if (!lastRow) return;
                    const sel = lastRow.querySelector('select[name="f_pago_id[]"]');
                    if (sel) {
                        const yaExiste = Array.from(sel.options).some(o => o.value === String(p.forma_pago));
                        if (!yaExiste && p.forma_pago) {
                            // Forma de pago histórica que ya no está activa en el catálogo:
                            // se agrega la opción SOLO para este documento, para poder mostrar
                            // y seleccionar la que realmente se usó al emitirlo. getPagos() ya
                            // trae el nombre real vía JOIN sin filtrar por status, así que no
                            // hace falta adivinarlo. No afecta a documentos nuevos (el <select>
                            // sigue ofreciendo solo formas de pago activas).
                            const optHist = document.createElement('option');
                            optHist.value = p.forma_pago;
                            optHist.textContent = (p.nombre_forma_pago || p.forma_pago) + ' (inactiva)';
                            sel.appendChild(optHist);
                        }
                        sel.value = p.forma_pago;
                    }
                    const val = lastRow.querySelector('input[name="f_pago_valor[]"]');
                    if (val) val.value = parseFloat(p.total || 0).toFixed(2);
                });
            }

            // â”€â”€ Info adicional (limpiar libres, mantener fijas; actualizar fijas desde DB) â”€â”€
            const tbodyInfo = document.getElementById('m-tbody-info-adicional');
            if (tbodyInfo) {
                // Nombres de las filas fijas gestionadas automÃ¡ticamente (no se insertan como libres)
                // 'correo' se mantiene por compatibilidad con registros anteriores
                const NOMBRES_FIJOS = ['cajero', 'vendedor', 'correo del cliente', 'correo', 'ruc proveedor'];
                tbodyInfo.querySelectorAll('tr:not([data-tipo])').forEach(tr => tr.remove());
                json.info_adicional.forEach(ia => {
                    // Saltar entradas que corresponden a filas fijas para evitar duplicados
                    if (NOMBRES_FIJOS.includes((ia.nombre || '').toLowerCase().trim())) return;
                    const tr = document.createElement('tr');
                    tr.className = 'row-info-adicional';
                    const nombre = (ia.nombre || '').replace(/"/g, '&quot;');
                    const valor = (ia.valor || '').replace(/"/g, '&quot;');
                    tr.innerHTML = `
                        <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-concepto" style="padding:0 4px;height:20px;font-size:0.78rem;" value="${nombre}"></td>
                        <td class="p-0"><input type="text" class="form-control form-control-sm border-0 bg-transparent input-info-detalle"  style="padding:0 4px;height:20px;font-size:0.78rem;" value="${valor}"></td>
                        <td class="p-0 text-center pe-1">
                            <button type="button" class="btn btn-link btn-sm p-0 m-0 text-danger shadow-none" onclick="this.closest('tr').remove();">
                                <i class="bi bi-x-circle-fill"></i>
                            </button>
                        </td>`;
                    const primeraFija = tbodyInfo.querySelector('tr[data-tipo]');
                    if (primeraFija) tbodyInfo.insertBefore(tr, primeraFija);
                    else tbodyInfo.appendChild(tr);
                });
                // Actualizar el valor de la fila fija de correo si viene en la info adicional
                const correoGuardado = json.info_adicional.find(ia => {
                    const n = (ia.nombre || '').toLowerCase().trim();
                    return n === 'correo del cliente' || n === 'correo';
                });
                if (correoGuardado) actualizarInfoCorreoCliente(correoGuardado.valor || '');

                // Actualizar el valor de la fila fija del RUC del proveedor si viene guardado
                const rucProveedorGuardado = json.info_adicional.find(ia => (ia.nombre || '').toLowerCase().trim() === 'ruc proveedor');
                if (rucProveedorGuardado) actualizarInfoRucProveedor(rucProveedorGuardado.valor || '');
            }

            // â”€â”€ Propina â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            const inputPropina = document.getElementById('m-input-propina');
            if (inputPropina) inputPropina.value = parseFloat(cab.propina || 0).toFixed(2);

            // â”€â”€ Recalcular totales con todos los datos cargados â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            // calcTotales() hace falta igual (deja consistentes los subtotales por
            // línea, dispara la vista previa del asiento contable, etc.), pero su
            // recálculo puede diferir en 1-2 centavos de lo realmente guardado si
            // el modo de cálculo de IVA de la empresa (línea a línea / por subtotal)
            // cambió después de que esta factura se guardó — el mismo desfase que ya
            // reconcilia el PDF (ver FacturaVentaPdfService).
            //
            // Esto SOLO debe forzarse en facturas autorizadas/anuladas: ahí el total
            // ya es inmutable (fue lo firmado/enviado al SRI) y el modal nunca debe
            // mostrar un número distinto al del PDF. Un borrador, en cambio, no está
            // "congelado" — si la configuración de cálculo de IVA cambió después de la
            // última vez que se guardó, reabrirlo debe recalcular con la configuración
            // ACTUAL (lo que calcTotales() ya hace arriba), no repetir un total viejo
            // calculado con una configuración que ya no rige. Al guardar el borrador,
            // ese nuevo total pasa a la vista general con normalidad.
            calcTotales();
            const fvEsInmutable = (cab.estado || '').toLowerCase().trim() !== 'borrador';
            if (fvEsInmutable && cab.importe_total !== undefined && cab.importe_total !== null && cab.importe_total !== '') {
                const totSinImp  = parseFloat(cab.total_sin_impuestos) || 0;
                const totDesc    = parseFloat(cab.total_descuento) || 0;
                const totIce     = parseFloat(cab.total_ice) || 0;
                const totFinal   = parseFloat(cab.importe_total) || 0;
                const propinaVal = parseFloat(cab.propina) || 0;

                // Desglose de IVA por tarifa: se reconstruye desde los impuestos
                // REALMENTE guardados por línea (json.detalles[].impuestos), no desde
                // lo que calcTotales() acaba de recalcular en modo actual — así el
                // desglose (Subtotal X% + IVA X%) siempre suma EXACTO con el total de
                // arriba, sea cual sea el modo de cálculo de IVA vigente ahora.
                const tarifaPorCodigo = {};
                (typeof TARIFAS_IVA !== 'undefined' ? TARIFAS_IVA : []).forEach(t => {
                    tarifaPorCodigo[String(t.codigo)] = t;
                });
                const gruposPersistidos = {};
                (json.detalles || []).forEach(d => {
                    // base_imponible del IVA incluye el ICE de la línea (así lo exige el
                    // SRI: el IVA se calcula sobre subtotal+ICE). Para que "Subtotal X%"
                    // siga significando lo mismo que en la edición en vivo (neto, SIN
                    // ICE) y que la suma de estas filas cuadre con "Subtotal" - "Descuento"
                    // de arriba, se resta aquí el ICE de esa misma línea, si tiene.
                    const iceLinea = (d.impuestos || []).find(i => String(i.codigo_impuesto) === '3');
                    const iceValLinea = iceLinea ? (parseFloat(iceLinea.valor) || 0) : 0;

                    (d.impuestos || []).forEach(imp => {
                        if (String(imp.codigo_impuesto) !== '2') return; // solo IVA
                        const key = String(imp.codigo_porcentaje ?? imp.tarifa ?? '0');
                        if (!gruposPersistidos[key]) {
                            gruposPersistidos[key] = {
                                pct: parseFloat(imp.tarifa) || 0,
                                label: tarifaPorCodigo[key]?.tarifa || ((parseFloat(imp.tarifa) || 0) + '%'),
                                base: 0,
                                iva: 0,
                            };
                        }
                        const baseNetaLinea = (parseFloat(imp.base_imponible) || 0) - iceValLinea;
                        gruposPersistidos[key].base = r2(gruposPersistidos[key].base + baseNetaLinea);
                        gruposPersistidos[key].iva  = r2(gruposPersistidos[key].iva  + (parseFloat(imp.valor) || 0));
                    });
                });

                // Igual que FacturaVentaPdfService: absorber en el grupo de mayor IVA
                // el desfase de redondeo (1-5 centavos) entre el IVA sumado por línea
                // y el que realmente exige el total guardado.
                const ivaObjetivo   = r2(totFinal - totSinImp - totIce - propinaVal);
                const sumaIvaActual = r2(Object.values(gruposPersistidos).reduce((s, g) => s + g.iva, 0));
                const desfaseIva    = r2(ivaObjetivo - sumaIvaActual);
                if (Math.abs(desfaseIva) >= 0.01 && Math.abs(desfaseIva) <= 0.05) {
                    let keyMax = null, ivaMax = -Infinity;
                    Object.entries(gruposPersistidos).forEach(([k, g]) => { if (g.iva > ivaMax) { ivaMax = g.iva; keyMax = k; } });
                    if (keyMax !== null) gruposPersistidos[keyMax].iva = r2(gruposPersistidos[keyMax].iva + desfaseIva);
                }

                const contSubIva = document.getElementById('m-lbl-subtotales-iva');
                if (contSubIva) {
                    contSubIva.innerHTML = '';
                    Object.values(gruposPersistidos).forEach(g => {
                        const div = document.createElement('div');
                        div.className = 'd-flex justify-content-between align-items-center mb-1 text-muted';
                        div.innerHTML = `<span>Subtotal ${g.label}</span><span>${g.base.toFixed(2)}</span>`;
                        contSubIva.appendChild(div);
                    });
                }
                const contIvas = document.getElementById('m-lbl-ivas-grupo');
                if (contIvas) {
                    contIvas.innerHTML = '';
                    Object.values(gruposPersistidos).forEach(g => {
                        if (g.pct > 0 && g.iva > 0) {
                            const div = document.createElement('div');
                            div.className = 'd-flex justify-content-between align-items-center mb-1';
                            div.innerHTML = `<span class="text-muted">(+) IVA ${g.pct}%</span><span>${g.iva.toFixed(2)}</span>`;
                            contIvas.appendChild(div);
                        }
                    });
                }

                // totSinImp (cab.total_sin_impuestos) ya es neto — es exactamente lo que
                // debe mostrar "Subtotal" (igual criterio que calcTotales() en vivo).
                const lblSub = document.getElementById('m-lbl-subtotal');
                if (lblSub) lblSub.textContent = totSinImp.toFixed(2);

                const lblDescElem = document.getElementById('m-lbl-descuento');
                if (lblDescElem) lblDescElem.textContent = totDesc.toFixed(2);
                fvMostrarPctDescuento(totDesc, totSinImp);

                const iceRowElem = document.getElementById('m-lbl-ice-row');
                const lblIceElem = document.getElementById('m-lbl-ice');
                if (totIce > 0) {
                    iceRowElem?.classList.remove('d-none');
                    if (lblIceElem) lblIceElem.textContent = totIce.toFixed(2);
                } else {
                    iceRowElem?.classList.add('d-none');
                }

                const lblTotalElem = document.getElementById('m-lbl-total');
                if (lblTotalElem) lblTotalElem.textContent = totFinal.toFixed(2);
            }

            // â”€â”€ Cargar Asiento Contable â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            if (typeof window.fvCargarAsiento === 'function') {
                window.fvCargarAsiento(id);
            }

            // â”€â”€ Cargar Notas de CrÃ©dito relacionadas (con datos reales de la cabecera y padding) â”€â”€
            const nEst = (cab.establecimiento || '').toString().padStart(3, '0');
            const nPunto = (cab.punto_emision || '').toString().padStart(3, '0');
            const nSec = (cab.secuencial || '').toString().padStart(9, '0');
            const numCompleto = nEst + '-' + nPunto + '-' + nSec;
            fvCargarNotasCredito(numCompleto);
            fvCargarNotasDebito(numCompleto);
            fvCargarGuiasRemision(numCompleto);

            // â”€â”€ Actualizar estado de botones segÃºn el estado de la factura â”€â”€
            // OJO: usar cab.estado (el real, recién llegado del servidor), NO
            // data.estado — data es el objeto con el que se llamó a esta función
            // y a veces es un mock incompleto sin 'estado' (p. ej. al refrescar
            // tras cerrar el modal de NC/ND/GR: fvRefrescarDatosModal solo pasa
            // {id}), lo que hacía caer en el estado por defecto 'nuevo' y
            // reactivaba el botón de SRI y el modo edición en una factura que
            // en realidad ya estaba autorizada.
            fvActualizarEstadoBotones(cab.estado);

            // Mismo problema en el PIE (Guardar / Eliminar) y el bloqueo de edición: si se
            // abrió con un objeto sin estado (tras guardar se reabre solo con {id}) o con un
            // estado viejo del listado, se montaron como "no borrador". Se rehacen con el
            // estado real; si es borrador y no se tomó el bloqueo, se toma ahora.
            const _estadoAbierto = (data.estado || '').toLowerCase().trim();
            const _estadoReal    = (cab.estado || '').toLowerCase().trim();
            if (_estadoAbierto !== _estadoReal) {
                fvAplicarEstadoTrasSri(_estadoReal);
                if (_estadoReal === 'borrador' && _estadoAbierto !== 'borrador') {
                    fvIniciarBloqueoFactura(id);
                }
            }
            _cargaCompleta = true;

        } catch (err) {
            console.error('Error cargando factura:', err);
            Swal.fire({ icon: 'error', title: 'No se pudo cargar la factura', text: 'Ocurrió un error de conexión. Intenta cerrar y volver a abrir esta factura.' });
        } finally {
            // Una carga reemplazada por otra más nueva no toca nada: la nueva decide.
            if (token === window.FV_aperturaToken) {
                // Liberar el bloqueo: a partir de aquÃ­ cualquier cambio manual de punto de emisiÃ³n
                // podrÃ¡ volver a cargar el siguiente consecutivo normalmente
                FV_BLOQUEAR_SECUENCIAL = false;
                document.getElementById('fv-modal-loader')?.classList.add('d-none');
                // Foto de lo cargado: desde aquí, solo un cambio del usuario pasa el
                // botón a "Actualizar". Se toma al final del ciclo para que lo que la
                // carga pinta por código (eventos change) ya esté asentado.
                if (_cargaCompleta) setTimeout(() => {
                    if (token === window.FV_aperturaToken) fvMarcarSinCambios();
                }, 0);
            }
        }
    };

    async function fetchHistorialVenta(id) {
        const container = document.getElementById('auditoriaTimelineVenta');
        if (!container || !id) return;

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getHistorialAjax?id=${id}&tabla=ventas_cabecera`);
            const json = await resp.json();

            if (json.ok && json.data.length > 0) {
                let html = '<div class="timeline-border position-absolute h-100 border-start border-2 border-primary border-opacity-10" style="left: 10px; top: 0;"></div>';

                json.data.forEach(log => {
                    const icon = log.accion.includes('Crear') ? 'bi-plus-circle-fill text-success' :
                        log.accion.includes('Actualizar') ? 'bi-pencil-fill text-primary' :
                        log.accion.includes('Anular') ? 'bi-slash-circle-fill text-warning' :
                        log.accion.includes('Eliminar') ? 'bi-trash-fill text-danger' :
                        'bi-clock-history text-secondary';

                    html += `
                        <div class="timeline-item position-relative mb-3 ps-4">
                            <div class="timeline-icon position-absolute rounded-circle bg-white d-flex align-items-center justify-content-center shadow-sm border" 
                                 style="left: 0; top: 0; width: 22px; height: 22px; z-index: 2;">
                                 <i class="bi ${icon}" style="font-size: 0.7rem;"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="d-flex justify-content-between align-items-center mb-0">
                                    <span class="fw-bold" style="font-size: 0.75rem;">${log.accion}</span>
                                    <span class="text-muted" style="font-size: 0.65rem;">${log.created_at}</span>
                                </div>
                                <div class="text-muted mb-1" style="font-size: 0.7rem;">
                                    <i class="bi bi-person me-1"></i> ${log.usuario_nombre || 'SISTEMA'}
                                </div>
                                <div class="bg-light rounded p-1 border border-light-subtle shadow-sm" style="font-size: 0.65rem;">
                                    ${renderDetalleHistorialVenta(log.detalles)}
                                </div>
                            </div>
                        </div>
                    `;
                });
                container.innerHTML = html;
            } else {
                container.innerHTML = `<div class="text-center py-4 text-muted small">No hay historial de cambios.</div>`;
            }
        } catch (e) {
            container.innerHTML = `<div class="text-center py-3 text-danger small">Error de carga.</div>`;
        }
    }

    async function fvCargarNotasCredito(numeroFactura) {
        const tbody = document.getElementById('m-tbody-notas-credito');
        if (!tbody) return;

        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span> Cargando notas de crédito...</td></tr>';

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getNotasCreditoAjax?numero=${numeroFactura}`);
            const json = await resp.json();

            if (json.ok && json.data && json.data.length > 0) {
                let html = '';
                json.data.forEach(nc => {
                    const estado = (nc.estado || 'borrador').toLowerCase();
                    const estadoClass = (estado === 'autorizado' || estado === 'aprobado') ? 'bg-success' :
                        (estado === 'anulado') ? 'bg-danger' : 'bg-secondary';

                    html += `
                        <tr class="nc-row-fv" role="button" 
                            data-nc='${JSON.stringify(nc).replace(/'/g, "&apos;")}' 
                            onclick='abrirModalEditarNCDesdeFV(JSON.parse(this.dataset.nc))'>
                            <td class="ps-3">${nc.fecha_emision ? nc.fecha_emision.split(' ')[0] : '—'}</td>
                            <td><code class="text-primary">${nc.establecimiento}-${nc.punto_emision}-${nc.secuencial}</code></td>
                            <td>${nc.motivo || '—'}</td>
                            <td><span class="badge ${estadoClass} bg-opacity-10 text-${estadoClass.replace('bg-', '')} border border-${estadoClass.replace('bg-', '')} border-opacity-25">${estado.toUpperCase()}</span></td>
                            <td class="text-end pe-3 fw-bold">$${parseFloat(nc.importe_total || 0).toFixed(2)}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> No se han encontrado notas de crédito para esta factura.</td></tr>';
            }
        } catch (e) {
            console.error('Error al cargar notas de crédito:', e);
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Error al cargar datos.</td></tr>';
        }
    }

    async function fvCargarNotasDebito(numeroFactura) {
        const tbody = document.getElementById('m-tbody-notas-debito');
        if (!tbody) return;

        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span> Cargando notas de débito...</td></tr>';

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getNotasDebitoAjax?numero=${numeroFactura}`);
            const json = await resp.json();

            if (json.ok && json.data && json.data.length > 0) {
                let html = '';
                json.data.forEach(nd => {
                    const estado = (nd.estado || 'borrador').toLowerCase();
                    const estadoClass = (estado === 'autorizado' || estado === 'aprobado') ? 'bg-success' :
                        (estado === 'anulado') ? 'bg-danger' : 'bg-secondary';

                    html += `
                        <tr class="nd-row-fv" role="button"
                            data-nd='${JSON.stringify(nd).replace(/'/g, "&apos;")}'
                            onclick='abrirModalEditarNDDesdeFV(JSON.parse(this.dataset.nd))'>
                            <td class="ps-3">${nd.fecha_emision ? nd.fecha_emision.split(' ')[0] : '—'}</td>
                            <td><code class="text-primary">${nd.establecimiento}-${nd.punto_emision}-${nd.secuencial}</code></td>
                            <td><span class="badge ${estadoClass} bg-opacity-10 text-${estadoClass.replace('bg-', '')} border border-${estadoClass.replace('bg-', '')} border-opacity-25">${estado.toUpperCase()}</span></td>
                            <td class="text-end pe-3 fw-bold">$${parseFloat(nd.importe_total || 0).toFixed(2)}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> No se han encontrado notas de débito para esta factura.</td></tr>';
            }
        } catch (e) {
            console.error('Error al cargar notas de débito:', e);
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Error al cargar datos.</td></tr>';
        }
    }

    function renderDetalleHistorialVenta(detalle) {
        if (!detalle || detalle.length === 0) return '<span class="text-muted">Sin detalles específicos</span>';
        if (typeof detalle === 'string') return detalle;
        if (Array.isArray(detalle)) {
            return `<ul class="list-unstyled mb-0">
                ${detalle.map(d => {
                    if (typeof d === 'object') {
                        const antes = d.antes !== null ? `<span class="text-decoration-line-through text-muted">${d.antes}</span> ` : '';
                        return `<li><i class="bi bi-dot"></i> <span class="fw-bold">${d.campo}:</span> ${antes}<i class="bi bi-arrow-right mx-1"></i> ${d.despues}</li>`;
                    }
                    return ` < li > < i class = "bi bi-dot" > < /i> ${d}</li > `;
                }).join('')}
            </ul>`;
        }
        return '<span class="text-muted">Acción registrada</span>';
    }

    window.eliminarFacturaBorrador = async function() {
        if (!FV_ID_ACTIVO) return;

        const estadoActual = (document.getElementById('sri-badge-estado')?.textContent || '').toLowerCase().trim();
        const esForzado = ES_SUPERADMIN && estadoActual !== 'borrador' && estadoActual !== '';

        const result = await Swal.fire({
            title: '¿Estas seguro?',
            text: esForzado
                ? `Esta factura está "${estadoActual}", no en borrador. Como superadmin puedes eliminarla igual: se revertirán inventario, asiento contable, cobros asociados y consignación (si aplica), y el registro se elimina permanentemente. No se puede deshacer.`
                : "Esta accion eliminara el borrador permanentemente y no se puede deshacer.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-trash me-2"></i>Si, eliminar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            focusCancel: true
        });

        if (!result.isConfirmed) return;

        const btn = document.getElementById('btnEliminarFacturaModal');
        const btnOriginalHtml = btn?.innerHTML;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Eliminando...';
        }

        try {
            const fd = new FormData();
            fd.append('id', FV_ID_ACTIVO);
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/eliminarAjax`, {
                method: 'POST',
                body: fd
            });
            const json = await resp.json();

            if (json.ok) {
                FV_ID_ACTIVO = 0; // Limpiar ID activo
                modalMain.hide();

                const Toast = Swal.mixin({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true
                });
                Toast.fire({
                    icon: 'success',
                    title: json.mensaje || 'Factura eliminada correctamente.'
                });

                if (typeof window.FV_fetchSearch === 'function') {
                    window.FV_fetchSearch(window.FV_currentPage || 1);
                } else {
                    location.reload();
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al eliminar',
                    text: json.mensaje || 'No se pudo completar la operación.',
                    confirmButtonColor: '#d33'
                });
            }
        } catch (err) {
            console.error(err);
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                text: 'No se pudo conectar con el servidor. Intente nuevamente.',
                confirmButtonColor: '#d33'
            });
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = btnOriginalHtml;
            }
        }
    };

    /**
     * Calcula el último día hábil permitido para anular según las reglas del SRI:
     * Día 7 del mes siguiente a la emisión. Si cae en sábado/domingo, se extiende
     * al siguiente lunes (no se consideran feriados nacionales aquí).
     */
    function fvFechaLimiteAnulacion(fechaEmision) {
        const [y, m] = fechaEmision.split('-').map(Number);
        // Mes siguiente (0-indexed)
        const mesLimite = m === 12 ? 0 : m;         // 0 = enero si emisión fue en diciembre
        const anioLimite = m === 12 ? y + 1 : y;
        let limite = new Date(anioLimite, mesLimite, 7); // día 7 del mes siguiente
        // Si cae en sábado (6) → lunes; si cae en domingo (0) → lunes
        if (limite.getDay() === 6) limite.setDate(9);   // sábado → lunes
        if (limite.getDay() === 0) limite.setDate(8);   // domingo → lunes
        return limite;
    }

    // Bandera «anulación en curso» (§8): se pone antes del primer await para que un doble
    // clic no abra dos confirmaciones ni mande dos solicitudes.
    let fvAnulandoFactura = false;

    window.anularFactura = async function() {
        if (!FV_ID_ACTIVO || fvAnulandoFactura) return;
        fvAnulandoFactura = true;
        try {
            await fvAnularFacturaFlujo();
        } finally {
            fvAnulandoFactura = false;
        }
    };

    async function fvAnularFacturaFlujo() {

        // Estas dos reglas son normativa SRI, no configuración del sistema — por
        // eso solo el superadmin (nivel 3) puede saltárselas, y se le avisa
        // explícitamente qué está omitiendo en la confirmación final. Para
        // cualquier otro usuario siguen bloqueando por completo, igual que antes.
        const infraccionesNormativa = [];

        // ── Regla 1: Consumidor Final ────────────────────────────────────────
        const esConsumidorFinal = FV_CLIENTE_RUC === '9999999999999'
            || document.getElementById('sri-identificacion-cliente')?.value?.trim() === '9999999999999';

        if (esConsumidorFinal) {
            if (!ES_SUPERADMIN) {
                await Swal.fire({
                    icon: 'error',
                    title: 'Fuera de las reglas de anulación',
                    html: `Las facturas emitidas a <strong>Consumidor Final</strong> no se pueden anular<br>
                           ni tampoco se les puede emitir una nota de crédito una vez transmitidas.<br>
                           <small class="text-muted">(Normativa SRI)</small>
                           <div class="mt-2">Fuera de las reglas solo un <strong>superadministrador</strong> puede anularla.</div>`,
                    confirmButtonText: 'Entendido',
                    confirmButtonColor: '#dc3545'
                });
                return;
            }
            infraccionesNormativa.push('Está facturada a <strong>Consumidor Final</strong>: el SRI no permite anular ni emitir NC sobre este tipo de documento una vez transmitido.');
        }

        // ── Regla 2: Plazo del día 7 del mes siguiente ───────────────────────
        if (FV_FECHA_EMISION) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const limiteAnulacion = fvFechaLimiteAnulacion(FV_FECHA_EMISION);
            limiteAnulacion.setHours(23, 59, 59, 999);

            if (hoy > limiteAnulacion) {
                const fmtLimite = limiteAnulacion.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
                if (!ES_SUPERADMIN) {
                    await Swal.fire({
                        icon: 'error',
                        title: 'Fuera de las reglas de anulación',
                        html: `El plazo para anular esta factura venció el <strong>${fmtLimite}</strong>.<br>
                               <small class="text-muted">El SRI permite anular hasta el día 7 del mes siguiente a la emisión<br>
                               (o el siguiente día hábil si cae en fin de semana).</small>
                               <div class="mt-2">Fuera de las reglas solo un <strong>superadministrador</strong> puede anularla.</div>`,
                        confirmButtonText: 'Entendido',
                        confirmButtonColor: '#dc3545'
                    });
                    return;
                }
                infraccionesNormativa.push(`El plazo del SRI para anular venció el <strong>${fmtLimite}</strong> (día 7 del mes siguiente a la emisión).`);
            }
        }

        const avisoNormativa = infraccionesNormativa.length
            ? `<div class="alert alert-danger text-start small mb-3">
                   <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Como superadmin estás omitiendo estas restricciones de normativa SRI:</strong>
                   <ul class="mb-0 mt-1">${infraccionesNormativa.map(t => `<li>${t}</li>`).join('')}</ul>
               </div>`
            : '';

        const fueraDeReglas = infraccionesNormativa.length > 0;

        // ── ¿Se anula también en el SRI? (docs/diseno/anulacion-sri-fase1.md) ──
        // Fuera de las reglas (excepción del superadmin) el SRI la rechazaría: flujo de siempre.
        if (!fueraDeReglas) {
            Swal.fire({
                title: 'Revisando la factura...',
                html: 'Consultando su estado en el SRI.',
                allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
                target: document.getElementById('modalNuevaFactura'),
                didOpen: () => Swal.showLoading()
            });
            let prep = null;
            try {
                const fdp = new FormData();
                fdp.append('id', FV_ID_ACTIVO);
                const rp = await fetch(`${B_URL}/${RUTA_MODULO}/prepararAnulacionAjax`, { method: 'POST', body: fdp });
                prep = await rp.json();
            } catch (e) {
                prep = null;
            }
            Swal.close();

            if (!prep || !prep.ok) {
                await Swal.fire({
                    icon: 'error', title: 'No se pudo revisar la factura',
                    text: (prep && prep.mensaje) || 'Error de conexión. Intente nuevamente.',
                    target: document.getElementById('modalNuevaFactura')
                });
                return;
            }
            if (prep.modo === 'sri_y_sistema' || prep.modo === 'completar_sistema') {
                const btnA = document.getElementById('btnAnularFacturaModal');
                const htmlA = btnA?.innerHTML;
                if (btnA) { btnA.disabled = true; btnA.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }
                try {
                    if (await fvAnularEnSri(prep)) {
                        modalMain.hide();
                        if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
                        else location.reload();
                    }
                } finally {
                    if (btnA) { btnA.disabled = false; btnA.innerHTML = htmlA; }
                }
                return;
            }
            if (prep.modo !== 'solo_sistema') {
                const titulos = {
                    sin_permiso_sri: 'Anulación en el SRI', sin_credenciales: 'Falta la clave del SRI',
                    en_curso: 'Anulación en curso', bloqueado: 'No se puede anular',
                };
                await Swal.fire({
                    icon: prep.modo === 'bloqueado' ? 'error' : 'info',
                    title: titulos[prep.modo] || 'Anular',
                    text: prep.mensaje || '',
                    target: document.getElementById('modalNuevaFactura')
                });
                return;
            }
            // solo_sistema: borrador, pruebas o ya anulada en el portal → como siempre.
        }

        const swalAnularOpts = {
            title: fueraDeReglas ? 'Anulación fuera de las reglas del SRI' : '¿Anular Factura?',
            html: avisoNormativa + (fueraDeReglas
                ? 'Está anulando esta factura <strong>fuera de las reglas de anulación permitidas</strong>. Se marcará como ANULADA y se reintegrará todo el stock al inventario. No se puede revertir.'
                : "Esta acción marcará la factura como ANULADA y reintegrará todo el stock al inventario. No se puede revertir."),
            icon: fueraDeReglas ? 'error' : 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: fueraDeReglas
                ? '<i class="bi bi-slash-circle me-2"></i>Sí, anular fuera de las reglas'
                : '<i class="bi bi-slash-circle me-2"></i>Sí, anular factura',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            target: document.getElementById('modalNuevaFactura')
        };
        // Al omitir una regla de normativa (solo superadmin), se exige dejar el
        // motivo — queda escrito en Observaciones de la factura para que quede
        // constancia de por qué se anuló fuera de lo que el sistema permite
        // normalmente (p. ej. "Solicitado por el contribuyente").
        if (infraccionesNormativa.length) {
            swalAnularOpts.input = 'text';
            swalAnularOpts.inputLabel = 'Motivo de la excepción (se guarda en Observaciones)';
            swalAnularOpts.inputPlaceholder = 'Ej: Solicitado por el contribuyente';
            swalAnularOpts.inputValidator = (v) => (!v || !v.trim()) ? 'Debes indicar el motivo de la excepción.' : undefined;
        }

        const result = await Swal.fire(swalAnularOpts);

        if (!result.isConfirmed) return;
        const motivoExcepcionAnulacion = infraccionesNormativa.length ? (result.value || '').trim() : '';

        const btn = document.getElementById('btnAnularFacturaModal');
        const btnOriginalHtml = btn?.innerHTML;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...';
        }

        // Mensaje de progreso mientras se procesa la anulación (verificación SRI + cascada)
        Swal.fire({
            title: 'Procesando anulación...',
            html: 'Estamos <strong>verificando el estado en el SRI</strong> y anulando el documento.<br>Esto puede tardar unos segundos, por favor espere.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => { Swal.showLoading(); }
        });

        try {
            const fd = new FormData();
            fd.append('id', FV_ID_ACTIVO);
            if (motivoExcepcionAnulacion) fd.append('observacion_excepcion', motivoExcepcionAnulacion);
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/anularAjax`, {
                method: 'POST',
                body: fd
            });
            const json = await resp.json();

            if (json.ok) {
                modalMain.hide();

                Swal.fire((fueraDeReglas || json.fuera_de_reglas)
                    ? {
                        icon: 'warning',
                        title: 'Factura anulada fuera de las reglas',
                        text: json.mensaje || 'La factura fue anulada como excepción del superadministrador.',
                        confirmButtonText: 'Entendido'
                    }
                    : {
                        icon: 'success',
                        title: 'Anulada',
                        text: json.mensaje || 'Factura anulada e inventario actualizado.',
                        timer: 3000
                    });

                if (typeof window.FV_fetchSearch === 'function') {
                    window.FV_fetchSearch(window.FV_currentPage || 1);
                } else {
                    location.reload();
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al anular',
                    text: json.mensaje || 'No se pudo completar la operación.',
                    confirmButtonColor: '#d33'
                });
            }
        } catch (err) {
            console.error(err);
            Swal.fire({
                icon: 'error',
                title: 'Error de conexión',
                text: 'Intente nuevamente.',
                confirmButtonColor: '#d33'
            });
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = btnOriginalHtml;
            }
        }
    };
</script>

<!-- Dropdown Global para Productos (evita recortes por overflow) -->
<div id="m-dropdown-productos-global" class="list-group shadow position-fixed d-none" style="z-index: 9999; min-width: 400px; max-height: 250px; overflow-y: auto; background-color: white;"></div>

<!-- Modal Descuento Rápido -->
<div class="modal fade" id="modalDescuentoRapido" tabindex="-1" aria-hidden="true" style="z-index: 2050;">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="max-width: 320px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light py-1 px-3 border-bottom-0">
                <h6 class="modal-title small text-primary" style="font-size: 0.85rem;"><i class="bi bi-percent me-1"></i> <span id="tituloDescModal">Aplicar Descuento</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="font-size: 0.5rem; padding: 0.8rem;"></button>
            </div>
            <div class="modal-body py-2 px-3">
                <div class="mb-2 text-center">
                    <label class="small text-muted mb-1 d-block text-start" style="font-size: 0.75rem;">Modo</label>
                    <div class="btn-group w-100 btn-group-sm" role="group">
                        <input type="radio" class="btn-check" name="tipoDesc" id="descPorc" value="P" checked onchange="validarCalculoModal()">
                        <label class="btn btn-outline-primary py-1" for="descPorc" style="font-size: 0.75rem;">Porcentaje (%)</label>
                        <input type="radio" class="btn-check" name="tipoDesc" id="descVal" value="V" onchange="validarCalculoModal()">
                        <label class="btn btn-outline-primary py-1" for="descVal" style="font-size: 0.75rem;">Valor ($)</label>
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.75rem;">Ingreso</label>
                        <input type="number" id="inputValDescModal" class="form-control form-control-sm text-center shadow-none border-secondary-subtle" value="0" step="any" oninput="validarCalculoModal()" style="font-size: 0.9rem;">
                    </div>
                    <div class="col-6">
                        <label class="small text-muted mb-1 d-block" style="font-size: 0.75rem;">Calculado ($)</label>
                        <input type="number" id="inputCalcDescModal" class="form-control form-control-sm text-center shadow-none border-0 bg-light text-primary" value="0" readonly style="font-size: 0.9rem;">
                    </div>
                </div>

                <div id="ayudaDescGlobal" class="text-muted mb-1 d-none" style="font-size: 0.7rem;">
                    Reemplaza el descuento de todas las líneas. En Valor ($) se reparte en proporción al subtotal de cada línea.
                </div>

                <div class="form-check form-switch mb-1" id="wrapAplicarTodo" style="min-height: auto;">
                    <input class="form-check-input" type="checkbox" id="checkAplicarTodo" onchange="validarCalculoModal()" style="height: 1rem; width: 1.8rem; margin-top: 0.2rem;">
                    <label class="form-check-label text-muted ms-1" for="checkAplicarTodo" style="font-size: 0.7rem; vertical-align: middle;">Aplicar a todos los ítems</label>
                </div>
            </div>
            <div class="modal-footer bg-light p-2 border-top-0 justify-content-center">
                <button type="button" class="btn btn-primary btn-sm w-100 py-1" onclick="confirmarDescuento()" style="font-size: 0.8rem;">Confirmar</button>
            </div>
        </div>
    </div>
</div>

<script>
    let trDescuentoTarget = null;
    let modalDescInst = null;
    // true cuando el modal se abrió desde "(-) Descuento" de los totales (toda la factura).
    let descModoGlobal = false;

    // Subtotal bruto de la línea (cantidad × precio), con el mismo redondeo de calcFila().
    function fvBrutoFila(tr) {
        const c = parseFloat(tr.querySelector('.input-cantidad').value) || 0;
        const p = parseFloat(tr.querySelector('.input-precio').value) || 0;
        return r2(c * p);
    }

    /**
     * Descuento de cada fila, siempre a 2 decimales (lo mismo que se guarda y va al XML).
     *   P → el mismo % sobre el bruto de cada línea.
     *   V → el valor se reparte en proporción al bruto de cada línea; los centavos de
     *       redondeo los absorbe la línea de mayor bruto, así la suma da exactamente V.
     * Devuelve null si el valor supera lo que se puede descontar.
     */
    function fvRepartirDescuento(filas, tipo, valor) {
        const brutos = filas.map(fvBrutoFila);
        const totalBruto = r2(brutos.reduce((a, b) => a + b, 0));

        if (tipo === 'P') {
            if (valor > 100) return null;
            return brutos.map(b => b > 0 ? r2(b * valor / 100) : 0);
        }

        if (valor > totalBruto) return null;
        if (!(totalBruto > 0)) return brutos.map(() => 0);

        const descs = brutos.map(b => b > 0 ? r2(valor * b / totalBruto) : 0);
        const diferencia = r2(valor - descs.reduce((a, b) => a + b, 0));
        if (diferencia !== 0) {
            const iMayor = brutos.indexOf(Math.max(...brutos));
            descs[iMayor] = Math.min(brutos[iMayor], Math.max(0, r2(descs[iMayor] + diferencia)));
        }
        return descs;
    }

    function fvFilasDescuento() {
        const aplicarTodo = descModoGlobal || document.getElementById('checkAplicarTodo').checked;
        return aplicarTodo ?
            Array.from(document.querySelectorAll('#m-tbodyDetalle tr.row-detalle')) :
            (trDescuentoTarget ? [trDescuentoTarget] : []);
    }

    function fvMostrarModalDescuento(valorInicial) {
        if (!modalDescInst) {
            modalDescInst = new bootstrap.Modal(document.getElementById('modalDescuentoRapido'));
        }
        document.getElementById('tituloDescModal').textContent = descModoGlobal ? 'Descuento de la factura' : 'Aplicar Descuento';
        document.getElementById('ayudaDescGlobal').classList.toggle('d-none', !descModoGlobal);
        document.getElementById('wrapAplicarTodo').classList.toggle('d-none', descModoGlobal);

        const inputModal = document.getElementById('inputValDescModal');
        inputModal.value = valorInicial;
        document.getElementById(valorInicial > 0 ? 'descVal' : 'descPorc').checked = true;

        document.getElementById('checkAplicarTodo').checked = false;
        validarCalculoModal();
        modalDescInst.show();

        setTimeout(() => {
            inputModal.focus();
            inputModal.select();
        }, 400);
    }

    function abrirModalDescuento(btn) {
        descModoGlobal = false;
        trDescuentoTarget = btn.closest('tr');
        fvMostrarModalDescuento(parseFloat(trDescuentoTarget.querySelector('.input-desc').value) || 0);
    }

    // "(-) Descuento" de los totales: descuento de toda la factura, repartido por línea.
    function abrirModalDescuentoGlobal() {
        if (!FV_ES_BORRADOR || !EMPRESA_CONFIG.editar_descuento_factura) return;
        if (!document.querySelector('#m-tbodyDetalle tr.row-detalle')) {
            return Swal.fire({ icon: 'info', title: 'Sin ítems', text: 'Agregue productos antes de aplicar un descuento.' });
        }
        descModoGlobal = true;
        trDescuentoTarget = null;
        fvMostrarModalDescuento(parseFloat(document.getElementById('m-lbl-descuento')?.textContent) || 0);
    }

    function validarCalculoModal() {
        const filas = fvFilasDescuento();
        const inputCalculado = document.getElementById('inputCalcDescModal');
        if (!filas.length) { inputCalculado.value = '0.00'; return; }

        const tipo = document.querySelector('input[name="tipoDesc"]:checked').value;
        const valorIngresado = parseFloat(document.getElementById('inputValDescModal').value) || 0;
        const descs = fvRepartirDescuento(filas, tipo, Math.max(0, valorIngresado));

        inputCalculado.value = descs ? r2(descs.reduce((a, b) => a + b, 0)).toFixed(2) : '';
    }

    function confirmarDescuento() {
        const tipo = document.querySelector('input[name="tipoDesc"]:checked').value;
        const valorIngresado = parseFloat(document.getElementById('inputValDescModal').value) || 0;

        if (valorIngresado < 0) {
            return Swal.fire({
                icon: 'warning',
                title: 'Valor inválido',
                text: 'El valor no puede ser negativo.',
                confirmButtonColor: '#ffc107',
                target: document.getElementById('modalDescuentoRapido')
            });
        }

        const filas = fvFilasDescuento();
        const descs = fvRepartirDescuento(filas, tipo, valorIngresado);
        if (!descs) {
            return Swal.fire({
                icon: 'warning',
                title: 'Valor inválido',
                text: tipo === 'P' ? 'El porcentaje no puede ser mayor a 100.' : 'El descuento no puede ser mayor que el subtotal de los ítems.',
                confirmButtonColor: '#ffc107',
                target: document.getElementById('modalDescuentoRapido')
            });
        }

        // calcFila() recalcula los totales por cada fila; con la bandera de carga lo omite
        // y se recalculan una sola vez al final (mismo criterio que al abrir la factura).
        FV_CARGANDO_DETALLES = true;
        try {
            filas.forEach((tr, i) => {
                const inputDesc = tr.querySelector('.input-desc');
                inputDesc.value = descs[i].toFixed(2);
                inputDesc.dispatchEvent(new Event('input', {
                    bubbles: true
                }));
            });
        } finally {
            FV_CARGANDO_DETALLES = false;
        }
        calcTotales();

        modalDescInst?.hide();
    }


    // Actualizar saldos de todos los Ã­tems al cambiar la bodega de la cabecera
    document.getElementById('m-select-bodega')?.addEventListener('change', function() {
        document.querySelectorAll('#m-tbodyDetalle .row-detalle').forEach(row => {
            if (row.dataset.idProducto) {
                cargarLotesFila(row);
            }
        });
    });

    /**
     * Puente entre Factura de Venta y Notas de Crédito
     */
    async function abrirModalNuevaNCDesdeFV() {
        if (!FV_ID_ACTIVO) return;

        // Obtener datos de la factura actual desde el formulario
        const idCliente = document.getElementById('m-id-cliente').value;
        const nombreCliente = document.getElementById('m-search-cliente').value;
        const rucCliente = document.getElementById('m-lbl-cliente-ruc').textContent;
        const emailCliente = document.getElementById('sri-correo-cliente')?.value || '';
        const establecimiento = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codEst || '').toString().padStart(3, '0');
        const puntoEmision = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codPunto || '').toString().padStart(3, '0');
        const secuencial = (document.getElementById('m-input-secuencial').value || '').toString().padStart(9, '0');
        const fechaEmision = document.getElementsByName('fecha_emision')[0].value;
        const importeTotal = parseFloat(document.getElementById('m-lbl-total').textContent.replace(/[^0-9.]/g, '')) || 0;
        const estadoFactura = document.getElementById('sri-badge-estado').textContent.toLowerCase();

        // Solo permitir si la factura estÃ¡ autorizada
        if (estadoFactura !== 'autorizado') {
            return Swal.fire('Atención', 'Solo se pueden generar notas de crédito para facturas en estado "autorizado".', 'warning');
        }

        // Validar suma de NC existentes
        const tbody = document.getElementById('m-tbody-notas-credito');
        let sumaNC = 0;
        tbody.querySelectorAll('.nc-row-fv').forEach(row => {
            const rowDataStr = row.getAttribute('onclick').match(/abrirModalEditarNCDesdeFV\((.*)\)/)[1];
            try {
                const rowData = JSON.parse(rowDataStr.replace(/&quot;/g, '"'));
                if (rowData.estado !== 'anulado') {
                    sumaNC += parseFloat(rowData.importe_total || 0);
                }
            } catch (e) {}
        });

        if (sumaNC >= importeTotal) {
            return Swal.fire('Atención', 'La suma de las notas de crédito ya cubre el total de la factura.', 'warning');
        }

        // Abrir modal de NC
        if (typeof window.NC_abrirModalNuevo === 'function') {
            window.NC_abrirModalNuevo();
            
            // Pre-seleccionar factura y cliente en el modal de NC
            setTimeout(() => {
                // Vendedor de la factura (no el que tenga hoy el cliente).
                window.NC_seleccionarCliente({ id: idCliente, nombre: nombreCliente, identificacion: rucCliente, email: emailCliente, id_vendedor: document.getElementById('m-select-vendedor')?.value || '' });
                window.NC_seleccionarFactura({
                    id: FV_ID_ACTIVO,
                    establecimiento: establecimiento,
                    punto_emision: puntoEmision,
                    secuencial: secuencial,
                    fecha_emision: fechaEmision,
                    importe_total: importeTotal,
                    cliente_nombre: nombreCliente,
                    cliente_ruc: rucCliente,
                    estado: estadoFactura
                });
            }, 500);
        }
    }

    function abrirModalEditarNCDesdeFV(nc) {
        if (typeof window.NC_abrirModalNC === 'function') {
            // Mock de un objeto row para NC_abrirModalNC
            const rowMock = { dataset: { row: JSON.stringify(nc) } };
            window.NC_abrirModalNC(rowMock);
        }
    }

    // Sobrescribir el cierre del modal de NC para refrescar la pestaÃ±a de NC en la factura
    const modalNCEl = document.getElementById('modalNC');
    window.fvRefrescarDatosModal = function() {
        if (FV_ID_ACTIVO) {
            // Refrescar los datos de la factura en el modal (totales, saldos, notas de crÃ©dito, etc.)
            // Enviamos un objeto que mantenga el ID actual
            const mockRow = { dataset: { row: JSON.stringify({ id: FV_ID_ACTIVO }) } };
            window.abrirModalFacturaVer(mockRow);

            // Refrescar tambiÃ©n el listado de facturas en el fondo
            if (typeof window.FV_fetchSearch === 'function') {
                window.FV_fetchSearch(window.FV_currentPage || 1);
            }
        }
    }

    // Sobrescribir el cierre del modal de NC para refrescar la factura
    if (modalNCEl) {
        modalNCEl.addEventListener('hidden.bs.modal', function () {
            window.fvRefrescarDatosModal();
        });
    }

    async function abrirModalNuevaNDDesdeFV() {
        if (!FV_ID_ACTIVO) return;

        const idCliente = document.getElementById('m-id-cliente').value;
        const nombreCliente = document.getElementById('m-search-cliente').value;
        const rucCliente = document.getElementById('m-lbl-cliente-ruc').textContent;
        const establecimiento = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codEst || '').toString().padStart(3, '0');
        const puntoEmision = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codPunto || '').toString().padStart(3, '0');
        const secuencial = (document.getElementById('m-input-secuencial').value || '').toString().padStart(9, '0');
        const fechaEmision = document.getElementsByName('fecha_emision')[0].value;
        const importeTotal = parseFloat(document.getElementById('m-lbl-total').textContent.replace(/[^0-9.]/g, '')) || 0;
        const estadoFactura = document.getElementById('sri-badge-estado').textContent.toLowerCase();

        // Solo permitir si la factura está autorizada. A diferencia de la NC, la
        // ND no tiene tope contra el total de la factura (es un cargo adicional).
        if (estadoFactura !== 'autorizado') {
            return Swal.fire('Atención', 'Solo se pueden generar notas de débito para facturas en estado "autorizado".', 'warning');
        }

        if (typeof window.ND_abrirModalNuevo === 'function') {
            window.ND_abrirModalNuevo();

            setTimeout(() => {
                window.ND_seleccionarCliente({ id: idCliente, nombre: nombreCliente, identificacion: rucCliente });
                window.ND_seleccionarFactura({
                    id: FV_ID_ACTIVO,
                    establecimiento: establecimiento,
                    punto_emision: puntoEmision,
                    secuencial: secuencial,
                    fecha_emision: fechaEmision,
                    importe_total: importeTotal,
                    cliente_nombre: nombreCliente,
                    cliente_ruc: rucCliente,
                    estado: estadoFactura
                });
            }, 500);
        }
    }

    function abrirModalEditarNDDesdeFV(nd) {
        if (typeof window.ND_abrirModalND === 'function') {
            const rowMock = { dataset: { row: JSON.stringify(nd) } };
            window.ND_abrirModalND(rowMock);
        }
    }

    // Sobrescribir el cierre del modal de ND para refrescar la pestaña de ND en la factura
    const modalNDEl = document.getElementById('modalND');
    if (modalNDEl) {
        modalNDEl.addEventListener('hidden.bs.modal', function () {
            window.fvRefrescarDatosModal();
        });
    }

    async function fvCargarGuiasRemision(numeroFactura) {
        const tbody = document.getElementById('m-tbody-guias-remision');
        if (!tbody) return;

        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span> Cargando guías...</td></tr>';

        try {
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/getGuiasAjax?numero=${numeroFactura}`);
            const json = await resp.json();

            if (json.ok && json.data && json.data.length > 0) {
                let html = '';
                json.data.forEach(gr => {
                    const estado = (gr.estado || 'borrador').toLowerCase();
                    const estadoClass = (estado === 'autorizado' || estado === 'aprobado') ? 'bg-success' :
                        (estado === 'anulado') ? 'bg-danger' : 'bg-secondary';

                    html += `
                        <tr class="gr-row-fv" role="button" 
                            data-gr='${JSON.stringify(gr).replace(/'/g, "&apos;")}' 
                            onclick='abrirModalEditarGRDesdeFV(JSON.parse(this.dataset.gr))'>
                            <td class="ps-3">${gr.fecha_emision ? gr.fecha_emision.split(' ')[0] : '—'}</td>
                            <td><code class="text-primary">${gr.establecimiento}-${gr.punto_emision}-${gr.secuencial}</code></td>
                            <td>${gr.transportista_nombre || '—'}</td>
                            <td><span class="badge ${estadoClass} bg-opacity-10 text-${estadoClass.replace('bg-', '')} border border-${estadoClass.replace('bg-', '')} border-opacity-25">${estado.toUpperCase()}</span></td>
                            <td class="pe-3">${gr.placa || '—'}</td>
                        </tr>
                    `;
                });
                tbody.innerHTML = html;
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> No se han encontrado guías de remisión para esta factura.</td></tr>';
            }
        } catch (e) {
            console.error('Error al cargar guías:', e);
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Error al cargar datos.</td></tr>';
        }
    }

    async function abrirModalNuevaGRDesdeFV() {
        if (!FV_ID_ACTIVO) return;
        
        const idCliente = document.getElementById('m-id-cliente').value;
        const nombreCliente = document.getElementById('m-search-cliente').value;
        const rucCliente = document.getElementById('m-lbl-cliente-ruc').textContent;
        const establecimiento = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codEst || '').toString().padStart(3, '0');
        const puntoEmision = (document.getElementById('m-select-puntos').options[document.getElementById('m-select-puntos').selectedIndex].dataset.codPunto || '').toString().padStart(3, '0');
        const secuencial = (document.getElementById('m-input-secuencial').value || '').toString().padStart(9, '0');
        const fechaEmision = document.getElementsByName('fecha_emision')[0].value;
        const numAutorizacion = document.getElementById('sri-numero-autorizacion').value;
        const estadoFactura = document.getElementById('sri-badge-estado').textContent.toLowerCase();

        // Solo permitir si la factura estÃ¡ autorizada (aunque las guÃ­as a veces se pueden emitir antes, seguimos el concepto de NC si el usuario lo pidiÃ³ asÃ­)
        if (estadoFactura !== 'autorizado') {
            return Swal.fire('Atención', 'Solo se pueden generar guías de remisión para facturas en estado "autorizado".', 'warning');
        }

        if (typeof window.GR_abrirCrear === 'function') {
            window.GR_abrirCrear();
            
            setTimeout(() => {
                // Pre-seleccionar factura y cliente en el modal de GR
                if (typeof window.GR_seleccionarCliente === 'function') {
                    const dirCliente    = document.getElementById('m-lbl-cliente-direccion')?.textContent?.trim() || '';
                    const correoLbl     = document.getElementById('m-lbl-cliente-correo')?.textContent?.trim() || '';
                    const correoCliente = /@/.test(correoLbl) ? correoLbl : '';
                    window.GR_seleccionarCliente(idCliente, nombreCliente, rucCliente, dirCliente, correoCliente);
                }

                // Llenar datos de sustento
                const inpNumDoc = document.getElementById('gr-num-doc-sustento');
                if (inpNumDoc) inpNumDoc.value = `${establecimiento}-${puntoEmision}-${secuencial}`;

                const inpAutDoc = document.getElementById('gr-num-aut-doc-sustento');
                if (inpAutDoc) inpAutDoc.value = numAutorizacion;

                // Fecha del documento de sustento = fecha de emisión de la factura.
                // (El id del input de la guía es gr-fecha-doc-sustento; antes se
                // apuntaba a un id inexistente y la fecha quedaba vacía.)
                const inpFechaDoc = document.getElementById('gr-fecha-doc-sustento');
                if (inpFechaDoc) inpFechaDoc.value = (fechaEmision || '').substring(0, 10);

                // Seleccionar tipo 01 (Factura)
                const selTipo = document.getElementById('gr-cod-doc-sustento');
                if (selTipo) selTipo.value = '01';

                // Cargar detalles si es posible
                if (typeof window.GR_cargarDetallesDesdeFactura === 'function') {
                    window.GR_cargarDetallesDesdeFactura(FV_ID_ACTIVO);
                }
            }, 500);
        }
    }

    function abrirModalEditarGRDesdeFV(gr) {
        if (typeof window.GR_abrirEditar === 'function') {
            window.GR_abrirEditar(gr);
        }
    }

    // Sobrescribir el cierre del modal de GR para refrescar la factura
    const modalGREl = document.getElementById('modalGuiaRemision');
    if (modalGREl) {
        modalGREl.addEventListener('hidden.bs.modal', function () {
            window.fvRefrescarDatosModal();
        });
    }

    // ── ASIENTO CONTABLE (componente compartido) ──────────────────────────────
    // La pestaña usa public/js/modulos/asiento_contable_tab.js: muestra el asiento registrado
    // de la factura y —con permiso de actualizar en Asientos Contables— permite corregirlo y
    // guardarlo, comprobando que siga cuadrando con el total de la factura (el cuadre se mide
    // sobre la línea de cuenta por cobrar, no sobre el Debe total, que además lleva el costo de
    // ventas y el descuento). Mientras la factura no tenga asiento se muestra la vista previa
    // que arman las reglas contables con los valores que hay en el formulario.
    function debounce(func, wait) {
        let timeout;
        return function(...args) {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), wait);
        };
    }

    let _fvAsientoTab = null;
    function fvAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!document.getElementById('fv-asiento-tbody')) return null;
        if (!_fvAsientoTab && typeof window.crearAsientoTab === 'function') {
            _fvAsientoTab = window.crearAsientoTab({
                prefijo: 'fv',
                moduloOrigen: 'factura_venta',
                previewUrl: `${B_URL}/${RUTA_MODULO}/getAsientoSugeridoAjax`,
                // Factura autorizada sin asiento: se registra a mano (la vista previa responde
                // con permite_manual; ver FacturaVentaService::getAsientoSugeridoManual()).
                manualUrl: `${B_URL}/${RUTA_MODULO}/registrarAsientoManualAjax`,
                // Ícono ⓘ por línea: qué líneas de la factura forman cada valor.
                desgloseUrl: `${B_URL}/${RUTA_MODULO}/getDesgloseAsientoAjax`,
                cuentasUrl: `${B_URL}/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `${B_URL}/modulos/asientos-contables`,
                // La vista previa de la factura se calcula con los importes que hay en pantalla,
                // no solo con el id: así refleja lo que se está editando antes de guardar.
                previewParams: (forzada) => {
                    const ivas = [];
                    document.querySelectorAll('#m-lbl-ivas-grupo div').forEach(div => {
                        const text = div.querySelector('span:first-child')?.textContent || '';
                        const val = parseFloat(div.querySelector('span:last-child')?.textContent) || 0;
                        const m = text.match(/(\d+)%/);
                        if (m) ivas.push({ porcentaje: parseInt(m[1]), valor: val });
                    });
                    return {
                        // Al forzar el recálculo se pide la sugerencia con id_venta=0 para que el
                        // servidor la arme desde los valores del formulario y no devuelva el asiento guardado.
                        // FV_ID_ACTIVO es un `let` global (no vive en window): con window.FV_ID_ACTIVO
                        // siempre salía 0 y una factura guardada se previsualizaba con los importes de
                        // pantalla en vez de sus datos reales.
                        id_venta: forzada ? 0 : (FV_ID_ACTIVO || 0),
                        id_cliente: document.getElementById('m-id-cliente')?.value || '',
                        subtotal: parseFloat(document.getElementById('m-lbl-subtotal')?.textContent) || 0,
                        descuento: parseFloat(document.getElementById('m-lbl-descuento')?.textContent) || 0,
                        total: parseFloat(document.getElementById('m-lbl-total')?.textContent) || 0,
                        propina: parseFloat(document.getElementById('m-input-propina')?.value) || 0,
                        ivas: JSON.stringify(ivas),
                        sugerir: 'false'
                    };
                }
            });
        }
        return _fvAsientoTab;
    }

    // Refresca el asiento con los valores actuales de la factura (debounced para no spamear).
    // Se llama desde calcTotales() cada vez que cambian productos, precios o cantidades: como
    // aún se está editando la factura, siempre se pide la VISTA PREVIA.
    // Una factura autorizada o anulada no se edita: su total es el del comprobante y la pestaña
    // ya cargó su asiento real (fvCargarAsiento). Abrirla también pasa por calcTotales(), y sin
    // este corte la vista previa con los importes de pantalla tapaba el asiento registrado (o el
    // registro manual de una factura sin asiento) 600 ms después.
    window.fvDebouncedRecalcularAsiento = debounce(function() {
        const estadoFv = (window.FV_ESTADO_ACTIVO || '').toLowerCase();
        if ((parseInt(FV_ID_ACTIVO) || 0) > 0 && (estadoFv.includes('autorizad') || estadoFv.includes('anulad'))) return;
        const tab = fvAsientoTab();
        // Factura migrada en borrador: su asiento es el histórico enlazado y guardar la factura no
        // lo regenera; la vista previa lo tapaba y dejaba de poder corregirse.
        if (tab && (parseInt(FV_ID_ACTIVO) || 0) > 0 && tab.esAsientoDeOtroOrigen()) return;
        if (tab) tab.cargar(window.FV_ID_ACTIVO || 0, { vistaPrevia: true });
    }, 600);

    window.fvCargarAsiento = function(idVenta = 0) {
        const tab = fvAsientoTab();
        if (tab) tab.cargar(idVenta);
    };



    // ─── Pestaña Pagos / Cobros ────────────────────────────────────────────────
    let _fvIngresoDeps        = null;
    let _fvIngresoDepsCargas  = false;
    let _fvSaldoPendiente     = 0;          // saldo disponible de la factura activa
    const _fvAjaxHeaders = { 'X-Requested-With': 'XMLHttpRequest' };

    function _fvSetTarjetas(totalFact, totalCob, totalRet, totalNC, totalND, saldo, aFavor) {
        document.getElementById('fvPagoTotalFactura').textContent      = totalFact.toFixed(2);
        document.getElementById('fvPagoTotalCobrado').textContent      = totalCob.toFixed(2);
        document.getElementById('fvPagoTotalRetenciones').textContent  = totalRet.toFixed(2);
        document.getElementById('fvPagoTotalNC').textContent           = totalNC.toFixed(2);
        document.getElementById('fvPagoTotalND').textContent           = totalND.toFixed(2);
        document.getElementById('fvPagoSaldoPendiente').textContent    = saldo.toFixed(2);
        _fvPintarSaldoFavor(aFavor || 0, totalFact, totalCob, totalRet, totalNC, totalND);
    }

    // Cobros + retenciones + notas de crédito por encima del total (más notas de débito):
    // la tarjeta deja de decir «Saldo Pendiente $0.00» y muestra el saldo a favor del cliente.
    // aFavor = 0 la devuelve a su estado normal.
    function _fvPintarSaldoFavor(aFavor, totalFact, totalCob, totalRet, totalNC, totalND) {
        const hayFavor = aFavor > 0;
        const card  = document.getElementById('fvPagoSaldoCard');
        const label = document.getElementById('fvPagoSaldoLabel');
        const valor = document.getElementById('fvPagoSaldoValor');
        if (card && label && valor) {
            ['bg-danger', 'border-danger'].forEach(c => card.classList.toggle(c, !hayFavor));
            ['bg-primary', 'border-primary'].forEach(c => card.classList.toggle(c, hayFavor));
            [label, valor].forEach(el => {
                el.classList.toggle('text-danger', !hayFavor);
                el.classList.toggle('text-primary', hayFavor);
            });
            label.textContent = hayFavor ? 'Saldo a favor' : 'Saldo Pendiente';
            if (hayFavor) document.getElementById('fvPagoSaldoPendiente').textContent = aFavor.toFixed(2);
        }
        const alerta = document.getElementById('fvPagoAlertaFavor');
        if (!alerta) return;
        alerta.classList.toggle('d-none', !hayFavor);
        if (!hayFavor) return;
        document.getElementById('fvPagoFavorMonto').textContent = aFavor.toFixed(2);
        const partes = [];
        if (totalCob > 0) partes.push('cobros $' + totalCob.toFixed(2));
        if (totalRet > 0) partes.push('retenciones $' + totalRet.toFixed(2));
        if (totalNC  > 0) partes.push('notas de crédito $' + totalNC.toFixed(2));
        document.getElementById('fvPagoFavorDetalle').textContent =
            partes.join(' + ') + ' superan el total de la factura'
            + (totalND > 0 ? ' más notas de débito' : '') + ' ($' + (totalFact + totalND).toFixed(2) + ').';
    }

    // opts.sinMonto: tras registrar un cobro el monto queda VACÍO (no se precarga el saldo
    // restante), para que un segundo clic en «Registrar Cobro» no cobre todo el saldo
    // con la misma forma de cobro sin que el usuario lo escriba a propósito.
    async function fvCargarCobrosTab(opts = {}) {
        const idFact = parseInt(FV_ID_ACTIVO) || 0;

        const alertaNueva  = document.getElementById('fvPagoAlertaNueva');
        const alertaPagada = document.getElementById('fvPagoAlertaPagada');
        const cardReg      = document.getElementById('fvPagoCardRegistro');
        const tbody        = document.getElementById('fvPagoTbodyHistorial');
        if (!alertaNueva || !alertaPagada || !cardReg || !tbody) return;

        // Estado visual inicial — ocultar todo excepto alertaNueva
        alertaNueva.classList.remove('d-none');
        alertaPagada.classList.add('d-none');
        cardReg.classList.add('d-none');
        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">'
            + '<span class="spinner-border spinner-border-sm me-2"></span>Cargando...</td></tr>';

        if (!idFact) {
            _fvSetTarjetas(0, 0, 0, 0, 0, 0);
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">'
                + 'Guarda la factura primero para registrar cobros.</td></tr>';
            return;
        }

        // Factura existente → ocultar alerta "nueva"
        alertaNueva.classList.add('d-none');

        // ── 1. Catálogos (independiente — no aborta la carga de cobros si falla) ─
        if (!_fvIngresoDepsCargas) {
            try {
                const rDeps = await fetch(
                    `${B_URL}/${RUTA_MODULO}/getIngresosCatalogosAjax`,
                    { headers: _fvAjaxHeaders }
                );
                const jDeps = await rDeps.json();
                if (!jDeps.ok) {
                    console.warn('[Pagos] getIngresosCatalogosAjax devolvió ok=false:', jDeps.mensaje || jDeps);
                } else {
                    _fvIngresoDeps       = jDeps.data;
                    _fvIngresoDepsCargas = true;

                    const pts = _fvIngresoDeps.puntos       || [];
                    const con = _fvIngresoDeps.conceptos    || [];
                    const fps = _fvIngresoDeps.formas_cobro || [];
                    const ban = _fvIngresoDeps.bancos       || [];

                    // Serie (punto de emisión)
                    const comboPto = document.getElementById('fvPagoPuntoEmision');
                    if (comboPto) {
                        comboPto.innerHTML = '<option value="">— Seleccione —</option>'
                            + pts.map(p =>
                                `<option value="${p.id_punto}" data-est="${p.id_establecimiento}" data-cod-est="${p.cod_establecimiento}" data-cod-punto="${p.codigo_punto}">${p.cod_establecimiento}-${p.codigo_punto}</option>`
                            ).join('');
                        if (pts.length > 0) {
                            comboPto.selectedIndex = 1;
                            fvCargarSecuencialCobro(comboPto.value);
                        }
                    }

                    // Concepto — solo lectura, auto-seleccionado según comportamiento FACTURA_VENTA.
                    // Si no se encuentra en el catálogo se habilita para selección manual.
                    {
                        const selConc = document.getElementById('fvPagoConcepto');
                        if (selConc) {
                            selConc.innerHTML = con.length
                                ? con.map(c => `<option value="${c.id}">${c.nombre}</option>`).join('')
                                : '<option value="">— Sin conceptos configurados —</option>';

                            // 1) Buscar por comportamiento exacto
                            let cDef = con.find(c =>
                                c.comportamiento === 'FACTURA_VENTA' || c.comportamiento === 'COBRO_FACTURA'
                            );
                            // 2) Fallback por palabras clave en el nombre
                            if (!cDef) cDef = con.find(c => {
                                const n = (c.nombre || '').toLowerCase();
                                return n.includes('cobro') || n.includes('factura') || n.includes('venta');
                            });

                            if (cDef) {
                                // Concepto encontrado → auto-seleccionar y bloquear
                                selConc.value = cDef.id;
                                selConc.style.pointerEvents = 'none';
                                selConc.style.cursor        = 'default';
                                selConc.tabIndex            = -1;
                            } else {
                                // No encontrado → habilitar para selección manual
                                selConc.style.pointerEvents = '';
                                selConc.style.cursor        = '';
                                selConc.tabIndex            = 0;
                                selConc.classList.remove('bg-light');
                            }
                        }
                    }

                    // Forma de cobro
                    const comboFP = document.getElementById('fvPagoFormaCobro');
                    if (comboFP) {
                        comboFP.innerHTML = '<option value="">— Seleccione —</option>'
                            + fps.map(fp => `<option value="${fp.id}" data-tipo="${(fp.tipo || '').toUpperCase()}">${fp.nombre}</option>`).join('');
                        if (fps.length === 1) comboFP.selectedIndex = 1;
                    }

                    // Bancos (opcional)
                    const comboBanco = document.getElementById('fvPagoBanco');
                    if (comboBanco) {
                        comboBanco.innerHTML = '<option value="">— Opcional —</option>'
                            + ban.map(b => `<option value="${b.id}">${b.nombre_banco}</option>`).join('');
                    }
                }
            } catch (errDeps) { console.warn('[Pagos] Error cargando catálogos:', errDeps); }
        }

        // ── 2. Cobros vinculados ──────────────────────────────────────────────────
        try {
            const rCob = await fetch(
                `${B_URL}/${RUTA_MODULO}/getCobrosVinculadosAjax?id=${idFact}`,
                { headers: _fvAjaxHeaders }
            );
            const jCob = await rCob.json();
            if (!jCob.ok) throw new Error(jCob.mensaje || 'Error al cargar cobros.');

            const totalFactura     = parseFloat(jCob.factura?.importe_total || 0);
            const totalRetenciones = parseFloat(jCob.total_retenciones      || 0);
            const totalNC          = parseFloat(jCob.total_nc               || 0);
            const totalND          = parseFloat(jCob.total_nd               || 0);

            // Poblar historial
            let totalCobrado = 0;
            tbody.innerHTML = '';

            if (jCob.cobros && jCob.cobros.length > 0) {
                jCob.cobros.forEach(cob => {
                    const esAnulado = (cob.estado || '').toLowerCase() === 'anulado';
                    const monto     = parseFloat(cob.monto_cobrado || cob.monto_total || 0);
                    if (!esAnulado) totalCobrado += monto;

                    const tr = document.createElement('tr');
                    if (esAnulado) tr.classList.add('table-danger', 'text-decoration-line-through', 'opacity-50');

                    const fEmis = cob.fecha_emision
                        ? cob.fecha_emision.slice(0, 10).split('-').reverse().join('/')
                        : '—';
                    tr.innerHTML = `
                        <td class="ps-3">${fEmis}</td>
                        <td><code class="text-secondary fw-bold">${cob.numero_ingreso || ''}</code></td>
                        <td><div class="fw-medium">${cob.usuario_nombre || '—'}</div>
                            <small class="text-muted" style="font-size:0.65rem;">${cob.formas_cobro || '—'}</small></td>
                        <td class="text-end fw-bold">$ ${monto.toFixed(2)}</td>
                        <td class="text-center pe-3">
                            <a href="${B_URL}/modulos/ingresos/pdf?id=${cob.id}" data-pdf-documento class="btn btn-link btn-sm p-0 text-danger" title="Ver PDF del ingreso" onclick="event.stopPropagation()">
                                <i class="bi bi-file-earmark-pdf"></i>
                            </a>
                        </td>`;
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">'
                    + 'No hay cobros registrados aún.</td></tr>';
            }

            // Pagos con tarjeta (Payphone)
            let totalPagadoTarjeta = 0;
            const cardTarjeta = document.getElementById('fvPagoTarjetaHistorialCard');
            const tbodyTarjeta = document.getElementById('fvPagoTarjetaTbody');
            if (cardTarjeta && tbodyTarjeta && jCob.pagos_tarjeta && jCob.pagos_tarjeta.length > 0) {
                cardTarjeta.classList.remove('d-none');
                tbodyTarjeta.innerHTML = '';
                const badgePP = {
                    'aprobado' : ['bg-success bg-opacity-10 text-success border-success', 'Aprobado'],
                    'pendiente': ['bg-warning bg-opacity-10 text-warning border-warning', 'Pendiente'],
                    'cancelado': ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Cancelado'],
                    'rechazado': ['bg-danger bg-opacity-10 text-danger border-danger', 'Rechazado'],
                    'reverso'  : ['bg-dark bg-opacity-10 text-dark border-dark', 'Reversado'],
                    'error'    : ['bg-danger bg-opacity-10 text-danger border-danger', 'Error'],
                };
                const puedeAnular = PERM_ACTUALIZAR;
                jCob.pagos_tarjeta.forEach(function(pp) {
                    const fecha = (pp.updated_at || pp.created_at || '').slice(0, 10).split('-').reverse().join('/');
                    const [bClass, bLabel] = badgePP[pp.estado] || badgePP['error'];
                    const montoNum = parseInt(pp.monto) / 100;
                    const monto = montoNum.toFixed(2);
                    // Solo sumar aprobados que aún NO generaron ingreso (los que sí ya cuentan en cobros)
                    if (pp.estado === 'aprobado' && !pp.id_ingreso) totalPagadoTarjeta += montoNum;
                    const auth  = pp.authorization_code ? '<code class="text-muted" style="font-size:.7rem;">' + pp.authorization_code + '</code>' : '—';
                    let accion = '—';
                    if (pp.estado === 'aprobado' && puedeAnular) {
                        accion = '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:.7rem;" '
                               + 'onclick="fvReversarPagoTarjeta(\'' + pp.client_transaction_id + '\')" title="Reversar pago en Payphone y anular el cobro">'
                               + '<i class="bi bi-arrow-counterclockwise"></i> Reversar</button>';
                    } else if (pp.estado === 'pendiente' && puedeAnular) {
                        accion = '<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-fv-cancelar-pago" style="font-size:.7rem;" '
                               + 'data-ctid="' + (pp.client_transaction_id || '').replace(/"/g, '&quot;') + '" title="Cancelar la solicitud de pago enviada al cliente">'
                               + '<i class="bi bi-x-circle"></i> Cancelar</button>';
                    }
                    const tr = document.createElement('tr');
                    tr.innerHTML = '<td class="ps-3">' + fecha + '</td>'
                        + '<td><span class="badge ' + bClass + ' border border-opacity-25" style="font-size:.7rem;">' + bLabel + '</span></td>'
                        + '<td>' + auth + '</td>'
                        + '<td class="text-end fw-bold">$ ' + monto + '</td>'
                        + '<td class="text-center pe-3">' + accion + '</td>';
                    tbodyTarjeta.appendChild(tr);
                });

                // Delegación: clic en botón "Cancelar" de solicitud pendiente
                tbodyTarjeta.querySelectorAll('.btn-fv-cancelar-pago').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        fvCancelarPagoTarjeta(this.dataset.ctid);
                    });
                });

            } else if (cardTarjeta) {
                cardTarjeta.classList.add('d-none');
            }

            // Pagos con Nuvei
            let totalPagadoNuvei = 0;
            const cardNuvei = document.getElementById('fvPagoNuveiHistorialCard');
            const tbodyNuvei = document.getElementById('fvPagoNuveiTbody');
            if (cardNuvei && tbodyNuvei && jCob.pagos_nuvei && jCob.pagos_nuvei.length > 0) {
                cardNuvei.classList.remove('d-none');
                tbodyNuvei.innerHTML = '';
                const badgeNV = {
                    'aprobado' : ['bg-success bg-opacity-10 text-success border-success', 'Aprobado'],
                    'pendiente': ['bg-warning bg-opacity-10 text-warning border-warning', 'Pendiente'],
                    'cancelado': ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Cancelado'],
                    'rechazado': ['bg-danger bg-opacity-10 text-danger border-danger', 'Rechazado'],
                    'reverso'  : ['bg-dark bg-opacity-10 text-dark border-dark', 'Reembolsado'],
                    'error'    : ['bg-danger bg-opacity-10 text-danger border-danger', 'Error'],
                };
                const puedeAnularNv = PERM_ACTUALIZAR;
                jCob.pagos_nuvei.forEach(function(nv) {
                    const fecha = (nv.updated_at || nv.created_at || '').slice(0, 10).split('-').reverse().join('/');
                    const [bClass, bLabel] = badgeNV[nv.estado] || badgeNV['error'];
                    const montoNum = parseFloat(nv.monto);
                    const monto = montoNum.toFixed(2);
                    // Solo sumar aprobados que aún NO generaron ingreso (los que sí ya cuentan en cobros)
                    if (nv.estado === 'aprobado' && !nv.id_ingreso) totalPagadoNuvei += montoNum;
                    const auth  = nv.authorization_code ? '<code class="text-muted" style="font-size:.7rem;">' + nv.authorization_code + '</code>' : '—';
                    let accion = '—';
                    if (nv.estado === 'aprobado' && puedeAnularNv) {
                        accion = '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:.7rem;" '
                               + 'onclick="fvReversarPagoNuvei(\'' + nv.dev_reference + '\')" title="Reembolsar pago en Nuvei y anular el cobro">'
                               + '<i class="bi bi-arrow-counterclockwise"></i> Reembolsar</button>';
                    } else if (nv.estado === 'pendiente' && puedeAnularNv) {
                        accion = '<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-fv-cancelar-pago-nuvei" style="font-size:.7rem;" '
                               + 'data-devref="' + (nv.dev_reference || '').replace(/"/g, '&quot;') + '" title="Cancelar la solicitud de pago enviada al cliente">'
                               + '<i class="bi bi-x-circle"></i> Cancelar</button>';
                    }
                    const tr = document.createElement('tr');
                    tr.innerHTML = '<td class="ps-3">' + fecha + '</td>'
                        + '<td><span class="badge ' + bClass + ' border border-opacity-25" style="font-size:.7rem;">' + bLabel + '</span></td>'
                        + '<td>' + auth + '</td>'
                        + '<td class="text-end fw-bold">$ ' + monto + '</td>'
                        + '<td class="text-center pe-3">' + accion + '</td>';
                    tbodyNuvei.appendChild(tr);
                });

                // Delegación: clic en botón "Cancelar" de solicitud pendiente
                tbodyNuvei.querySelectorAll('.btn-fv-cancelar-pago-nuvei').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        fvCancelarPagoNuvei(this.dataset.devref);
                    });
                });

            } else if (cardNuvei) {
                cardNuvei.classList.add('d-none');
            }

            // Retenciones: cada comprobante con su detalle línea por línea.
            const tbodyRet = document.getElementById('m-tbody-retenciones');
            if (tbodyRet) {
                tbodyRet.innerHTML = '';
                const rets = jCob.retenciones || [];

                if (rets.length > 0) {
                    // codigo_impuesto del SRI (ver create_retenciones_ventas.sql).
                    const IMPUESTO_NOMBRE = { '1': 'Renta', '2': 'IVA', '6': 'ISD' };
                    const celda = (texto, clases) => {
                        const td = document.createElement('td');
                        td.className = clases || '';
                        td.textContent = texto;           // textContent: los datos vienen del cliente emisor
                        return td;
                    };

                    rets.forEach(ret => {
                        const fEmis = ret.fecha_emision
                            ? ret.fecha_emision.slice(0, 10).split('-').reverse().join('/')
                            : '—';
                        const num = (ret.establecimiento || '000') + '-' + (ret.punto_emision || '000') + '-' + (ret.secuencial || '000000000');
                        const total = parseFloat(ret.total_retenido || 0);

                        // ── Cabecera del comprobante de retención ──
                        const trCab = document.createElement('tr');
                        trCab.className = 'table-light';

                        const tdCab = document.createElement('td');
                        tdCab.colSpan = 6;
                        tdCab.className = 'ps-3 py-2';
                        const cod = document.createElement('code');
                        cod.className = 'text-secondary fw-bold';
                        cod.textContent = num;
                        tdCab.appendChild(cod);
                        const meta = document.createElement('span');
                        meta.className = 'text-muted ms-2';
                        meta.style.fontSize = '0.72rem';
                        let metaTxt = fEmis + ' · ' + (ret.origen || 'manual').toUpperCase();
                        if (ret.periodo_fiscal) metaTxt += ' · Período ' + ret.periodo_fiscal;
                        if (ret.cliente_nombre) metaTxt += ' · ' + ret.cliente_nombre;
                        meta.textContent = metaTxt;
                        tdCab.appendChild(meta);
                        trCab.appendChild(tdCab);
                        trCab.appendChild(celda('$ ' + total.toFixed(2), 'text-end fw-bold pe-3 py-2'));
                        tbodyRet.appendChild(trCab);

                        // ── Líneas del comprobante ──
                        const dets = ret.detalles || [];
                        if (dets.length === 0) {
                            const trVacio = document.createElement('tr');
                            trVacio.appendChild(celda('Sin detalle registrado en este comprobante.',
                                                      'ps-4 py-1 text-muted fst-italic'));
                            trVacio.lastChild.colSpan = 7;
                            tbodyRet.appendChild(trVacio);
                            return;
                        }

                        dets.forEach(d => {
                            const tr = document.createElement('tr');
                            // Una retención puede sustentar varios documentos: las líneas de otro
                            // documento se muestran atenuadas para no confundirlas con esta factura.
                            const ajena = d.es_de_esta_factura === false;
                            if (ajena) {
                                tr.className = 'text-muted';
                                tr.title = 'Esta línea sustenta otro documento del mismo comprobante de retención';
                            }

                            const imp = IMPUESTO_NOMBRE[String(d.codigo_impuesto)] || ('Cód. ' + (d.codigo_impuesto || '—'));
                            const base = parseFloat(d.base_imponible || 0);
                            const pct  = parseFloat(d.porcentaje_retencion || 0);
                            const val  = parseFloat(d.valor_retenido || 0);

                            tr.appendChild(celda(imp, 'ps-4 py-1'));
                            tr.appendChild(celda(d.codigo_retencion || '—', 'py-1'));
                            tr.appendChild(celda(d.sri_concepto || '—', 'py-1'));
                            tr.appendChild(celda(d.num_doc_sustento || '—', 'py-1'));
                            tr.appendChild(celda(base.toFixed(2), 'text-end py-1'));
                            tr.appendChild(celda(pct.toFixed(2) + ' %', 'text-end py-1'));
                            tr.appendChild(celda('$ ' + val.toFixed(2),
                                                 'text-end pe-3 py-1' + (ajena ? '' : ' fw-bold')));
                            tbodyRet.appendChild(tr);
                        });
                    });
                } else {
                    tbodyRet.innerHTML = '<tr><td colspan="7" class="text-center py-5 text-muted">'
                        + '<i class="bi bi-info-circle me-1"></i> No se han encontrado retenciones para esta factura.</td></tr>';
                }
            }

            // Factura anulada: sin saldo pendiente y sin registro de cobros
            // (los ingresos asociados ya fueron anulados por el backend).
            const esAnuladaFV = (window.FV_ESTADO_ACTIVO || (jCob.factura && jCob.factura.estado) || '')
                                    .toString().toLowerCase().includes('anulad');

            // Saldo = Factura + Notas de Débito − Cobrado − Retenciones − Notas de Crédito − Pagos tarjeta aprobados
            totalCobrado += totalPagadoTarjeta + totalPagadoNuvei;
            // Saldo a favor que ya se pasó al anticipo del cliente: aparece en el historial y
            // vuelve a sumar al saldo (la factura queda en cero en vez de seguir «a favor»).
            const totalTrasladado = parseFloat(jCob.total_trasladado || 0);
            const traslados = jCob.traslados || [];
            if (traslados.length) {
                if (!(jCob.cobros && jCob.cobros.length)) tbody.innerHTML = '';
                traslados.forEach(t => {
                    const anulado = (t.estado || '').toLowerCase() === 'anulado';
                    const tr = document.createElement('tr');
                    if (anulado) tr.classList.add('table-danger', 'text-decoration-line-through', 'opacity-50');
                    const f = t.fecha_emision ? String(t.fecha_emision).slice(0, 10).split('-').reverse().join('/') : '—';
                    const celda = (txt, cls) => { const td = document.createElement('td'); if (cls) td.className = cls; td.textContent = txt; return td; };
                    tr.appendChild(celda(f, 'ps-3'));
                    const tdNum = document.createElement('td');
                    const code = document.createElement('code');
                    code.className = 'text-primary fw-bold';
                    code.textContent = t.numero_ingreso || '';
                    tdNum.appendChild(code);
                    tr.appendChild(tdNum);
                    const tdUsr = document.createElement('td');
                    const dU = document.createElement('div'); dU.className = 'fw-medium'; dU.textContent = t.usuario_nombre || '—';
                    const sU = document.createElement('small'); sU.className = 'text-primary'; sU.style.fontSize = '0.65rem'; sU.textContent = 'Saldo a favor pasado a anticipo del cliente';
                    tdUsr.append(dU, sU);
                    tr.appendChild(tdUsr);
                    // En positivo, como se registró: la leyenda dice que es un traslado, no un cobro.
                    tr.appendChild(celda('$ ' + parseFloat(t.monto || 0).toFixed(2), 'text-end fw-bold text-primary'));
                    const tdPdf = document.createElement('td');
                    tdPdf.className = 'text-center pe-3';
                    const a = document.createElement('a');
                    a.href = `${B_URL}/modulos/ingresos/pdf?id=${parseInt(t.id) || 0}`;
                    a.setAttribute('data-pdf-documento', '');
                    a.className = 'btn btn-link btn-sm p-0 text-danger';
                    a.title = 'Ver PDF del ingreso de anticipo';
                    a.innerHTML = '<i class="bi bi-file-earmark-pdf"></i>';
                    a.addEventListener('click', e => e.stopPropagation());
                    tdPdf.appendChild(a);
                    tr.appendChild(tdPdf);
                    tbody.appendChild(tr);
                });
            }

            const saldoReal = CMG_r2(totalFactura + totalND - totalCobrado - totalRetenciones - totalNC + totalTrasladado);
            const saldo = esAnuladaFV ? 0 : Math.max(0, saldoReal);
            // Saldo a favor del cliente: lo abonado supera el total (p. ej. retención + NC por
            // el total, o factura cobrada a la que luego llega una NC). Antes se veía como $0.00.
            const aFavor = (!esAnuladaFV && saldoReal <= -0.01) ? -saldoReal : 0;
            _fvSaldoPendiente = saldo;                       // guardar para validación
            _fvSetTarjetas(totalFactura, totalCobrado, totalRetenciones, totalNC, totalND, saldo, aFavor);

            const alertaAnulada = document.getElementById('fvPagoAlertaAnulada');

            // Panel derecho
            if (esAnuladaFV) {
                // No se permite registrar cobros en una factura anulada.
                if (alertaAnulada) alertaAnulada.classList.remove('d-none');
                if (alertaPagada)  alertaPagada.classList.add('d-none');
                cardReg.classList.add('d-none');
            } else if (Math.round(saldo * 100) <= 0) {
                if (alertaAnulada) alertaAnulada.classList.add('d-none');
                // Con saldo a favor se muestra su propia alerta (fvPagoAlertaFavor), no «Completamente Cobrada».
                alertaPagada.classList.toggle('d-none', aFavor > 0);
                cardReg.classList.add('d-none');
            } else {
                if (alertaAnulada) alertaAnulada.classList.add('d-none');
                alertaPagada.classList.add('d-none');
                cardReg.classList.remove('d-none');
                const elMonto = document.getElementById('fvPagoMonto');
                if (elMonto) {
                    elMonto.value = opts.sinMonto ? '' : saldo.toFixed(2);
                    elMonto.max   = saldo.toFixed(2);        // límite máximo en el input
                }
                const elObs = document.getElementById('fvPagoObs');
                if (elObs && jCob.factura) {
                    const n = (jCob.factura.establecimiento || '') + '-'
                            + (jCob.factura.punto_emision   || '') + '-'
                            + (jCob.factura.secuencial      || '');
                    // Mismo texto que el modal de Ingresos ("Cobro factura de venta 14644;
                    // Cobrado con … $…"), y se actualiza solo al cambiar monto o forma.
                    const obsAuto = fvObsAuto();
                    if (obsAuto) obsAuto.reset(n);
                    else elObs.value = `Cobro factura de venta ${n}`;
                }
            }
        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">`
                + `<i class="bi bi-exclamation-triangle me-1"></i>${err.message}</td></tr>`;
            // Mostrar alerta de "nuevo" con mensaje de error para que el panel derecho no quede vacío
            alertaNueva.classList.remove('d-none');
        }
    }

    function fvToggleCobrosFormaForm(formaCobradId) {
        const divBanco = document.getElementById('fvPagoDivBanco');
        const fp = (_fvIngresoDeps?.formas_cobro || []).find(x => x.id == formaCobradId);
        const tipo = fp ? (fp.tipo || '').toUpperCase() : '';

        if (divBanco) {
            if (tipo === 'BANCO') divBanco.classList.remove('d-none');
            else divBanco.classList.add('d-none');
        }

        // Si es PAYPHONE o NUVEI, el botón cambia a "Enviar cobro con ..."
        const btn = document.getElementById('fvPagoBtnRegistrar');
        if (btn) {
            if (tipo === 'PAYPHONE') {
                btn.innerHTML = '<i class="bi bi-credit-card me-2"></i>Enviar cobro con Payphone';
                btn.classList.remove('btn-success');
                btn.classList.add('btn-primary');
            } else if (tipo === 'NUVEI') {
                btn.innerHTML = '<i class="bi bi-credit-card-2-front me-2"></i>Enviar cobro con Nuvei';
                btn.classList.remove('btn-success');
                btn.classList.add('btn-primary');
            } else {
                btn.innerHTML = '<i class="bi bi-check-circle me-2"></i>Registrar Cobro';
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-success');
            }
        }
    }

    // Decide el flujo del botón según el tipo de forma de cobro seleccionada
    window.fvAccionCobro = function() {
        const sel = document.getElementById('fvPagoFormaCobro');
        const fp = (_fvIngresoDeps?.formas_cobro || []).find(x => x.id == (sel ? sel.value : ''));
        const tipo = fp ? (fp.tipo || '').toUpperCase() : '';
        if (tipo === 'PAYPHONE') {
            fvEnviarCobroTarjeta();
        } else if (tipo === 'NUVEI') {
            fvEnviarCobroNuvei();
        } else {
            fvRegistrarCobro();
        }
    };

    async function fvCargarSecuencialCobro(idPunto) {
        const elSec = document.getElementById('fvPagoSecuencial');
        if (!elSec) return;
        if (!idPunto) { elSec.value = ''; return; }
        elSec.value = '…';
        // La fecha viaja siempre: si Ingresos está configurado para numerar por fecha de
        // emisión (Empresa → Secuenciales), el número depende del periodo de esa fecha.
        const fechaCobro = document.getElementById('fvPagoFecha')?.value || '';
        try {
            const resp = await fetch(
                `${B_URL}/${RUTA_MODULO}/getSecuencialAjax?id_punto_emision=${idPunto}&tipo=ingresos&fecha=${encodeURIComponent(fechaCobro)}`,
                { headers: _fvAjaxHeaders }
            );
            const json = await resp.json();
            if (json.ok) {
                elSec.value = json.formateado || String(json.secuencial).padStart(9, '0');
                if (json.es_gap) {
                    elSec.classList.add('border-warning', 'text-warning');
                    elSec.title = json.detalle || 'Número faltante recuperado';
                } else {
                    elSec.classList.remove('border-warning', 'text-warning');
                    elSec.title = json.detalle || 'Siguiente consecutivo';
                }
            } else {
                elSec.value = '—';
            }
        } catch (_) {
            elSec.value = '—';
        }
    }

    // Muestra la fecha de cobro solo cuando la operación bancaria es CHEQUE (posfechados).
    function fvToggleChequeFecha(val) {
        const wrap = document.getElementById('fvPagoWrapFechaCheque');
        if (!wrap) return;
        const esCheque = (val === 'CHEQUE');
        wrap.classList.toggle('d-none', !esCheque);
        if (!esCheque) document.getElementById('fvPagoFechaCobro').value = '';
    }

    // Bandera "en curso" (CLAUDE.md §8): se activa antes del primer await y se libera
    // solo cuando el panel ya se recargó con el cobro nuevo.
    let _fvCobrando = false;

    // Observaciones automáticas del cobro (CMG_obsAutoDocumento, app.js). Se crea la
    // primera vez que se usa: app.js puede cargarse después de este script.
    let _fvObsAuto = null;
    function fvObsAuto() {
        if (!_fvObsAuto && typeof window.CMG_obsAutoDocumento === 'function') {
            _fvObsAuto = window.CMG_obsAutoDocumento({
                tipo: 'cobro', documento: 'factura de venta',
                obs: 'fvPagoObs', monto: 'fvPagoMonto', forma: 'fvPagoFormaCobro',
                operacion: 'fvPagoTipoOp', referencia: 'fvPagoNumOp', banco: 'fvPagoDivBanco',
            });
        }
        return _fvObsAuto;
    }

    async function fvRegistrarCobro() {
        const idFact = parseInt(FV_ID_ACTIVO) || 0;
        if (!idFact) return;
        if (_fvCobrando) return;
        fvObsAuto()?.actualizar();

        const btn = document.getElementById('fvPagoBtnRegistrar');
        const payload = {
            id_factura             : idFact,
            id_punto_emision    : document.getElementById('fvPagoPuntoEmision').value,
            fecha_emision       : document.getElementById('fvPagoFecha').value,
            id_ingreso_concepto : document.getElementById('fvPagoConcepto').value,
            monto_cobrar        : parseFloat(document.getElementById('fvPagoMonto').value),
            id_forma_cobro      : document.getElementById('fvPagoFormaCobro').value,
            observaciones       : document.getElementById('fvPagoObs').value,
        };

        // Solo agregar datos bancarios si el div está visible (forma de cobro tipo BANCO)
        const divBanco = document.getElementById('fvPagoDivBanco');
        if (divBanco && !divBanco.classList.contains('d-none')) {
            payload.tipo_operacion_bancaria = document.getElementById('fvPagoTipoOp').value || null;
            payload.numero_operacion        = document.getElementById('fvPagoNumOp').value  || null;
            payload.referencia              = document.getElementById('fvPagoNumOp').value  || null;
            // Cheque: fecha en que se podrá cobrar (insumo para el control de posfechados)
            if (payload.tipo_operacion_bancaria === 'CHEQUE') {
                const fc = document.getElementById('fvPagoFechaCobro').value;
                if (!fc) {
                    return Swal.fire('Cheque', 'Indique la fecha de cobro del cheque.', 'warning');
                }
                payload.fecha_cobro = fc;
            }
        }

        if (!payload.id_punto_emision) {
            return Swal.fire('Campos requeridos', 'Seleccione la serie (punto de emisión).', 'warning');
        }
        if (payload.fecha_emision > CMG_fechaLocal()) {
            return Swal.fire('Fecha Inválida', 'La fecha de emisión no puede ser posterior a la fecha actual.', 'warning');
        }
        if (payload.fecha_cobro) {
            const maxFechaCobroFv = new Date(); maxFechaCobroFv.setFullYear(maxFechaCobroFv.getFullYear() + 1);
            if (new Date(payload.fecha_cobro + 'T00:00:00') > maxFechaCobroFv) {
                return Swal.fire('Fecha Inválida', 'La fecha de cobro del cheque no puede ser mayor a 1 año desde hoy.', 'warning');
            }
        }
        if (!payload.id_forma_cobro) {
            return Swal.fire('Campos requeridos', 'Seleccione la forma de cobro.', 'warning');
        }
        if (!payload.monto_cobrar || payload.monto_cobrar <= 0) {
            return Swal.fire('Campos requeridos', 'El monto a cobrar debe ser mayor a cero.', 'warning');
        }
        if (_fvSaldoPendiente > 0 && payload.monto_cobrar > _fvSaldoPendiente + 0.001) {
            return Swal.fire(
                'Monto excedido',
                `El monto a cobrar ($${payload.monto_cobrar.toFixed(2)}) no puede superar el saldo pendiente ($${_fvSaldoPendiente.toFixed(2)}).`,
                'warning'
            );
        }

        _fvCobrando  = true;
        btn.disabled = true;

        try {
            // Confirmación explícita: muestra monto y forma de cobro, para que ningún cobro
            // (en especial el del saldo restante) se registre por un clic o Enter de más.
            const selForma   = document.getElementById('fvPagoFormaCobro');
            const nombreForma = selForma && selForma.selectedIndex >= 0
                ? (selForma.options[selForma.selectedIndex].text || '').trim() : '';
            const esTodoSaldo = _fvSaldoPendiente > 0 && Math.abs(payload.monto_cobrar - _fvSaldoPendiente) < 0.005;
            const ok = await Swal.fire({
                icon: 'question',
                title: 'Registrar cobro',
                html: `¿Registrar un cobro de <strong>$${payload.monto_cobrar.toFixed(2)}</strong>`
                    + (nombreForma ? ` con <strong>${nombreForma.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</strong>` : '')
                    + `?<br><small class="text-muted">Saldo pendiente: $${_fvSaldoPendiente.toFixed(2)}`
                    + (esTodoSaldo ? ' — este cobro deja la factura totalmente pagada.' : '') + '</small>',
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-check-circle me-1"></i> Registrar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#198754',
                focusCancel: true,
                target: document.getElementById('modalNuevaFactura') || 'body',
            });
            if (!ok.isConfirmed) return;

            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Registrando...';

            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/registrarCobroRapidoAjax`, {
                method : 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body   : JSON.stringify(payload)
            });
            const res = await resp.json();
            if (res.ok) {
                Swal.fire({ icon: 'success', title: 'Éxito', text: res.msg, timer: 2000, showConfirmButton: false });
                // El botón no se reactiva hasta que el panel ya muestra el cobro nuevo
                // y el monto quedó vacío (§8, «un guardado = un registro»).
                await fvCargarCobrosTab({ sinMonto: true });
                if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
            } else {
                throw new Error(res.mensaje || res.error || 'Error desconocido.');
            }
        } catch (err) {
            Swal.fire('Error', err.message, 'error');
        } finally {
            _fvCobrando  = false;
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-circle me-2"></i>Registrar Cobro';
        }
    }

    // Pasa el saldo a favor de la factura (cobrada de más) al anticipo del cliente. El monto
    // lo calcula el servidor bajo candado; aquí solo se confirma. Bandera «en curso» antes del
    // primer await y el botón no se reactiva hasta que el panel ya muestra el traslado (§8).
    let _fvPasandoFavor = false;
    window.fvPasarSaldoFavorAnticipo = async function () {
        if (_fvPasandoFavor) return;
        const btn = document.getElementById('fvPagoBtnFavorAnticipo');
        const idFact = parseInt(FV_ID_ACTIVO) || 0;
        if (!idFact || !btn) return;
        _fvPasandoFavor = true;
        btn.disabled = true;
        const htmlBtn = btn.innerHTML;
        const modalEl = document.getElementById('modalNuevaFactura') || 'body';
        try {
            const selPto = document.getElementById('fvPagoPuntoEmision');
            const idPunto = selPto ? selPto.value : '';
            if (!idPunto) {
                throw new Error('No hay una serie (punto de emisión) con el secuencial de Ingresos configurado. Configúrelo en Empresa → Secuenciales.');
            }
            const serie = selPto.options[selPto.selectedIndex]?.textContent || '';
            const monto = document.getElementById('fvPagoFavorMonto')?.textContent || '0.00';
            const ok = await Swal.fire({
                icon: 'question',
                title: 'Pasar a anticipo del cliente',
                html: `Se registrará un <b>ingreso de anticipo</b> por <b>$${monto}</b> a nombre del cliente, con la serie <b>${serie}</b>.`
                    + '<br><small class="text-muted">No ingresa dinero: la factura queda en saldo $0.00 y el cliente con ese anticipo disponible para otra factura. Para deshacerlo, anule ese ingreso.</small>',
                showCancelButton: true,
                confirmButtonText: '<i class="bi bi-arrow-right-circle me-1"></i> Pasar a anticipo',
                cancelButtonText: 'Cancelar',
                focusCancel: true,
                target: modalEl,
            });
            if (!ok.isConfirmed) return;

            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Registrando...';
            const resp = await fetch(`${B_URL}/${RUTA_MODULO}/pasarSaldoFavorAnticipoAjax`, {
                method : 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body   : JSON.stringify({ id_factura: idFact, id_punto_emision: idPunto })
            });
            const res = await resp.json();
            if (!res.ok) throw new Error(res.mensaje || 'No se pudo pasar el saldo a favor a anticipo.');
            Swal.fire({ icon: 'success', title: 'Anticipo registrado', text: res.mensaje, target: modalEl });
            await fvCargarCobrosTab();
            if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error', text: err.message, target: modalEl });
        } finally {
            _fvPasandoFavor = false;
            btn.disabled = false;
            btn.innerHTML = htmlBtn;
        }
    };

    document.getElementById('tab-fv-pagos-btn')?.addEventListener('shown.bs.tab', function() {
        fvCargarCobrosTab();
    });

    document.getElementById('tab-fv-asiento-btn')?.addEventListener('shown.bs.tab', function() {
        fvCargarAsiento(FV_ID_ACTIVO);
    });

    // Cada vez que se alza el modal arranca en la pestaña «Factura de venta» (y, abajo,
    // en «Info. Adicional»). Si quedaba activa otra pestaña (Pagos, Retenciones, Notas…)
    // de la factura vista antes, esa pestaña no volvía a dispararse y mostraba datos viejos.
    (function () {
        const modalFvEl = document.getElementById('modalNuevaFactura');
        if (!modalFvEl) return;
        modalFvEl.addEventListener('show.bs.modal', function (e) {
            if (e.target !== modalFvEl) return;
            const tabVenta = document.getElementById('tab-fv-venta-btn');
            if (tabVenta) bootstrap.Tab.getOrCreateInstance(tabVenta).show();
            const subTab = modalFvEl.querySelector('[data-bs-target="#m-subtab-info"]');
            if (subTab) bootstrap.Tab.getOrCreateInstance(subTab).show();
        });
    })();

</script>
<?php 
$permNCRespaldo = $perm;
$perm = $permNC;
include_once MVC_APP . '/views/modulos/notas_credito/modal_nc.php';

$perm = $permND;
$puntosRespaldoFV = $puntos;
$puntos = $puntosND;
include_once MVC_APP . '/views/modulos/nota_debito/modal_nd.php';
$puntos = $puntosRespaldoFV;

$perm = $permGR;
include_once MVC_APP . '/views/modulos/guias_remision/modal_gr.php';
// Re-incluir modal de transportistas ya que GR lo necesita
include_once MVC_APP . '/views/modulos/transportistas/modal_transportista.php';

$perm = $permNCRespaldo;
?>
<script src="<?= BASE_URL ?>/js/components/dropdown_flotante.js?v=<?= asset_ver('/js/components/dropdown_flotante.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/transportistas_modal.js?v=<?= asset_ver('/js/modulos/transportistas_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/guias_remision_modal.js?v=<?= asset_ver('/js/modulos/guias_remision_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/notas_credito.js?v=<?= asset_ver('/js/modulos/notas_credito.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/asiento_contable_tab.js?v=<?= asset_ver('/js/modulos/asiento_contable_tab.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/nota_debito.js?v=<?= asset_ver('/js/modulos/nota_debito.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/productos_modal.js?v=<?= asset_ver('/js/modulos/productos_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/categorias_modal.js?v=<?= asset_ver('/js/modulos/categorias_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/marcas_modal.js?v=<?= asset_ver('/js/modulos/marcas_modal.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/unidades_medida_modal.js?v=<?= asset_ver('/js/modulos/unidades_medida_modal.js') ?>"></script>
<script>
// ── Descargar XML Original de Factura de Venta (detalle_xml de ventas_cabecera) ──
</script>

<!-- Modal Enviar WhatsApp -->
<div class="modal fade" id="modalEnviarWhatsappFactura" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-whatsapp text-success me-2"></i>Enviar Factura por WhatsApp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formEnviarWhatsappFactura">
                <div class="modal-body pt-3">
                    <input type="hidden" name="id_factura" id="waIdFactura">
                    
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-bold mb-0">Plantilla de WhatsApp <span class="text-danger">*</span></label>
                            <i class="bi bi-star text-muted btn-favorito" role="button" title="Guardar favorito" data-modulo="factura_venta" data-campo="plantilla_whatsapp" data-target="#waSelectPlantilla"></i>
                        </div>
                        <select name="id_plantilla" id="waSelectPlantilla" class="form-select form-select-sm" required>
                            <option value="">Cargando plantillas...</option>
                        </select>
                        <div class="form-text">Solo se muestran plantillas aprobadas por Meta.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Teléfono del Cliente <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                            <input type="text" name="telefono" id="waTelefonoCliente" class="form-control" placeholder="Ej: 59398000000" required>
                        </div>
                        <div class="form-text">Código de país + número (sin +). Si está vacío, ingresa el número.</div>
                    </div>

                    <div class="mb-3 d-none" id="waDivMontoPago">
                        <label class="form-label small fw-bold">Saldo Pendiente a Cobrar</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">$</span>
                            <input type="text" id="waMontoPago" class="form-control bg-light" readonly>
                        </div>
                        <div class="form-text">Se enviará un enlace de pago con tarjeta (Payphone) por el total del saldo pendiente de la factura. No admite cobro parcial por este medio.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top-0 rounded-bottom-3">
                    <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm px-4" id="btnEnviarWhatsappFactura">
                        <i class="bi bi-send me-1"></i> Enviar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const WA_PLANTILLAS_LINK_PAGO = ['link_pago_payphone', 'link_pago_nuvei'];

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('waSelectPlantilla')?.addEventListener('change', FV_toggleWaMontoPago);

    // Manejador del formulario
    const formWa = document.getElementById('formEnviarWhatsappFactura');
    if (formWa) {
        formWa.addEventListener('submit', (e) => {
            e.preventDefault();

            const select = document.getElementById('waSelectPlantilla');
            const opt = select.options[select.selectedIndex];
            if (opt && WA_PLANTILLAS_LINK_PAGO.includes(opt.dataset.nombre) && _waSaldoPendiente <= 0) {
                Swal.fire('Atención', 'Esta factura no tiene saldo pendiente de pago; no se puede enviar el enlace.', 'warning');
                return;
            }

            const btn = document.getElementById('btnEnviarWhatsappFactura');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enviando...';
            btn.disabled = true;

            fetch(`${B_URL}/${RUTA_MODULO}/enviarWhatsappAjax`, {
                method: 'POST',
                body: new FormData(formWa),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.ok) {
                    Swal.fire('¡Enviado!', data.mensaje, 'success');
                    bootstrap.Modal.getInstance(document.getElementById('modalEnviarWhatsappFactura')).hide();
                } else {
                    Swal.fire('Error', data.error || 'Ocurrió un error al enviar por WhatsApp.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                Swal.fire('Error', 'Error de red al enviar el mensaje.', 'error');
            })
            .finally(() => {
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            });
        });
    }
});

let _waSaldoPendiente = 0;

function FV_toggleWaMontoPago() {
    const select   = document.getElementById('waSelectPlantilla');
    const divMonto = document.getElementById('waDivMontoPago');
    const opt      = select.options[select.selectedIndex];
    const esLinkPago = opt && WA_PLANTILLAS_LINK_PAGO.includes(opt.dataset.nombre);

    if (divMonto) divMonto.classList.toggle('d-none', !esLinkPago);

    if (esLinkPago) {
        document.getElementById('waMontoPago').value = _waSaldoPendiente.toFixed(2);
    }
}

function FV_abrirModalWhatsapp() {
    const idFactura = parseInt(FV_ID_ACTIVO) || 0;
    if (!idFactura) {
        Swal.fire('Atención', 'No hay una factura seleccionada.', 'warning');
        return;
    }

    const select = document.getElementById('waSelectPlantilla');
    select.innerHTML = '<option value="">Cargando plantillas...</option>';
    document.getElementById('waDivMontoPago')?.classList.add('d-none');
    document.getElementById('waMontoPago').value = '';

    fetch(`${B_URL}/${RUTA_MODULO}/getPlantillasWhatsappAjax?id_factura=${idFactura}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            if (data.configurado === false) {
                Swal.fire({
                    title: '<i class="bi bi-whatsapp text-success fs-1"></i><br>Activa WhatsApp API',
                    html: `Parece que aún no tienes configurado el servicio oficial de <b>WhatsApp Business API</b> en tu cuenta.<br><br>
                           Al activarlo podrás enviar facturas en PDF y notificaciones automáticas a tus clientes con un solo clic.<br><br>
                           <b>¿Te gustaría activar este servicio?</b>`,
                    showCancelButton: true,
                    confirmButtonText: 'Sí, quiero activarlo',
                    cancelButtonText: 'Más tarde',
                    confirmButtonColor: '#25D366'
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.fire('¡Excelente decisión!', 'Por favor comunícate con nuestro equipo de soporte técnico para iniciar el proceso de activación de WhatsApp Oficial para tu empresa.', 'info');
                    }
                });
                return;
            }

            _waSaldoPendiente = parseFloat(data.saldo_pendiente || 0);
            const sinSaldoPendiente = _waSaldoPendiente <= 0;

            const ETIQUETAS_LINK_PAGO = { 'link_pago_payphone': 'Enviar Link de Pago (Payphone)', 'link_pago_nuvei': 'Enviar Link de Pago (Nuvei)' };

            select.innerHTML = '<option value="">-- Seleccione una plantilla --</option>';
            data.plantillas.forEach(p => {
                const esLinkPago = WA_PLANTILLAS_LINK_PAGO.includes(p.nombre);
                const etiqueta = esLinkPago ? ETIQUETAS_LINK_PAGO[p.nombre] : `${p.nombre} (${p.idioma})`;
                const disabled = (esLinkPago && sinSaldoPendiente) ? 'disabled title="La factura no tiene saldo pendiente de pago"' : '';
                select.innerHTML += `<option value="${p.id}" data-nombre="${p.nombre}" ${disabled}>${etiqueta}${esLinkPago && sinSaldoPendiente ? ' (sin saldo pendiente)' : ''}</option>`;
            });

            // Seleccionar favorito si existe, o el default (nunca la plantilla de link de pago si no hay saldo pendiente)
            if (typeof APP_FAVORITOS !== 'undefined' && APP_FAVORITOS['plantilla_whatsapp']
                && !(sinSaldoPendiente && WA_PLANTILLAS_LINK_PAGO.includes(select.querySelector(`option[value="${APP_FAVORITOS['plantilla_whatsapp']}"]`)?.dataset.nombre))) {
                select.value = APP_FAVORITOS['plantilla_whatsapp'];
            } else if (data.id_plantilla_default) {
                select.value = data.id_plantilla_default;
            }

            // Actualizar estado visual de la estrella si existe
            const estrella = document.querySelector('.btn-favorito[data-campo="plantilla_whatsapp"]');
            if (estrella && typeof marcarEstrella === 'function') {
                marcarEstrella(estrella, select.value == (APP_FAVORITOS?.plantilla_whatsapp || ''));
            }

            document.getElementById('waTelefonoCliente').value = data.telefono_cliente || '593';

            document.getElementById('waIdFactura').value = idFactura;
            FV_toggleWaMontoPago();
            const modal = new bootstrap.Modal(document.getElementById('modalEnviarWhatsappFactura'));
            modal.show();

        } else {
            select.innerHTML = `<option value="">Error: ${data.error}</option>`;
            Swal.fire('Error', data.error, 'error');
        }
    })
    .catch(err => {
        console.error(err);
        select.innerHTML = `<option value="">Error de red</option>`;
        Swal.fire('Error de Red', 'Hubo un problema de conexión al cargar las plantillas.', 'error');
    });
}

// ─── PAGO CON PAYPHONE (envío por correo al cliente) ─────────────────────────

window.fvEnviarCobroTarjeta = async function() {
    var idFactura = parseInt(FV_ID_ACTIVO) || 0;
    if (idFactura <= 0) return;

    // Forma de cobro (tipo PAYPHONE) y monto a cobrar
    var idFormaCobro = document.getElementById('fvPagoFormaCobro').value;
    if (!idFormaCobro) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Selecciona la forma de cobro (Payphone).', target: document.getElementById('modalNuevaFactura') });
        return;
    }
    var monto = parseFloat(document.getElementById('fvPagoMonto').value);
    if (!monto || monto <= 0) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Ingresa un monto a cobrar mayor a cero.', target: document.getElementById('modalNuevaFactura') });
        return;
    }
    if (_fvSaldoPendiente > 0 && monto > _fvSaldoPendiente + 0.001) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'El monto a cobrar ($' + monto.toFixed(2) + ') no puede superar el saldo pendiente ($' + _fvSaldoPendiente.toFixed(2) + ').', target: document.getElementById('modalNuevaFactura') });
        return;
    }

    // Obtener correo actual del cliente — si hay varios, conservar solo el primero
    var mailLbl      = document.getElementById('m-lbl-cliente-correo');
    var correoActual = (mailLbl && mailLbl.textContent !== 'Sin correo registrado') ? mailLbl.textContent.trim() : '';
    if (correoActual) {
        correoActual = correoActual.split(/[,;]+/)[0].trim();
    }

    // Modal de confirmación con correo editable
    var result = await Swal.fire({
        title: '<i class="bi bi-credit-card text-primary me-2"></i>Enviar cobro con Payphone',
        html: '<p class="text-muted small mb-3">Se enviará al cliente un enlace para pagar <strong>$' + monto.toFixed(2) + '</strong> con Payphone de forma segura, junto con el PDF de la factura.</p>'
            + '<label class="form-label small fw-bold d-block text-start mb-1">Correo del cliente</label>'
            + '<input id="swal-correo-tarjeta" type="email" class="swal2-input mx-0 w-100" style="max-width:100%;font-size:.9rem;" placeholder="correo@cliente.com" value="' + correoActual + '">',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-send me-1"></i>Enviar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#0d6efd',
        target: document.getElementById('modalNuevaFactura'),
        width: '420px',
        focusConfirm: false,
        preConfirm: function() {
            var correo = document.getElementById('swal-correo-tarjeta').value.trim();
            if (!correo) {
                Swal.showValidationMessage('Ingresa un correo electrónico.');
                return false;
            }
            var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!re.test(correo)) {
                Swal.showValidationMessage('El formato del correo no es válido.');
                return false;
            }
            return correo;
        }
    });

    if (!result.isConfirmed) return;

    var correo = result.value;

    Swal.fire({
        title: 'Enviando enlace...',
        text: 'Por favor espera',
        allowOutsideClick: false,
        target: document.getElementById('modalNuevaFactura'),
        didOpen: function() { Swal.showLoading(); }
    });

    var fd = new FormData();
    fd.append('id_factura', idFactura);
    fd.append('correo_destino', correo);
    fd.append('monto', monto.toFixed(2));
    fd.append('id_forma_cobro', idFormaCobro);

    fetch(B_URL + '/' + RUTA_MODULO + '/prepararPagoTarjetaAjax', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                Swal.fire({ icon: 'warning', title: 'No se puede procesar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                return;
            }
            Swal.fire({
                icon: 'success',
                title: 'Enlace enviado',
                html: 'El enlace de pago fue enviado a<br><strong>' + data.correo + '</strong>',
                timer: 4000,
                showConfirmButton: false,
                target: document.getElementById('modalNuevaFactura')
            });
            fvCargarCobrosTab();
        })
        .catch(function() {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
        });
};

window.fvReversarPagoTarjeta = function(ctid) {
    if (!ctid) return;
    Swal.fire({
        icon: 'warning',
        title: '¿Reversar pago con tarjeta?',
        html: 'Se solicitará a <strong>Payphone</strong> la devolución del dinero al cliente y se <strong>anulará el cobro</strong>. La factura quedará pendiente de pago.<br><br>'
            + '<span class="text-muted small">Recuerda: Payphone solo permite reversos el mismo día antes de las 20:00.</span>',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-arrow-counterclockwise me-1"></i>Sí, reversar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
        target: document.getElementById('modalNuevaFactura'),
    }).then(function(res) {
        if (!res.isConfirmed) return;

        Swal.fire({
            title: 'Reversando pago...',
            allowOutsideClick: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: function() { Swal.showLoading(); }
        });

        var fd = new FormData();
        fd.append('client_transaction_id', ctid);

        fetch(B_URL + '/' + RUTA_MODULO + '/anularPagoTarjetaAjax', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) {
                    Swal.fire({ icon: 'error', title: 'No se pudo reversar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Pago reversado',
                    text: data.aviso || data.mensaje,
                    target: document.getElementById('modalNuevaFactura')
                });
                fvCargarCobrosTab();
                if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
            });
    });
};

window.fvCancelarPagoTarjeta = function(ctid) {
    if (!ctid) return;
    Swal.fire({
        icon: 'question',
        title: '¿Cancelar solicitud de pago?',
        html: 'El enlace de pago enviado al cliente quedará <strong>inválido</strong> y no podrá usarse.<br>'
            + '<span class="text-muted small">No se ha cobrado ningún monto; esta acción solo anula la solicitud.</span>',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-x-circle me-1"></i>Sí, cancelar solicitud',
        cancelButtonText: 'Cerrar',
        confirmButtonColor: '#6c757d',
        target: document.getElementById('modalNuevaFactura'),
    }).then(function(res) {
        if (!res.isConfirmed) return;

        Swal.fire({
            title: 'Cancelando solicitud...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: function() { Swal.showLoading(); }
        });

        var fd = new FormData();
        fd.append('client_transaction_id', ctid);

        fetch(B_URL + '/' + RUTA_MODULO + '/cancelarPagoTarjetaAjax', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) {
                    Swal.fire({ icon: 'error', title: 'No se pudo cancelar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Solicitud cancelada',
                    text: data.mensaje,
                    target: document.getElementById('modalNuevaFactura')
                });
                fvCargarCobrosTab();
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
            });
    });
};

// ─── PAGO CON NUVEI (envío por correo al cliente) ────────────────────────────

window.fvEnviarCobroNuvei = async function() {
    var idFactura = parseInt(FV_ID_ACTIVO) || 0;
    if (idFactura <= 0) return;

    var idFormaCobro = document.getElementById('fvPagoFormaCobro').value;
    if (!idFormaCobro) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Selecciona la forma de cobro (Nuvei).', target: document.getElementById('modalNuevaFactura') });
        return;
    }
    var monto = parseFloat(document.getElementById('fvPagoMonto').value);
    if (!monto || monto <= 0) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Ingresa un monto a cobrar mayor a cero.', target: document.getElementById('modalNuevaFactura') });
        return;
    }
    if (_fvSaldoPendiente > 0 && monto > _fvSaldoPendiente + 0.001) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'El monto a cobrar ($' + monto.toFixed(2) + ') no puede superar el saldo pendiente ($' + _fvSaldoPendiente.toFixed(2) + ').', target: document.getElementById('modalNuevaFactura') });
        return;
    }

    var mailLbl      = document.getElementById('m-lbl-cliente-correo');
    var correoActual = (mailLbl && mailLbl.textContent !== 'Sin correo registrado') ? mailLbl.textContent.trim() : '';
    if (correoActual) {
        correoActual = correoActual.split(/[,;]+/)[0].trim();
    }

    var result = await Swal.fire({
        title: '<i class="bi bi-credit-card-2-front text-primary me-2"></i>Enviar cobro con Nuvei',
        html: '<p class="text-muted small mb-3">Se enviará al cliente un enlace para pagar <strong>$' + monto.toFixed(2) + '</strong> con Nuvei de forma segura, junto con el PDF de la factura.</p>'
            + '<label class="form-label small fw-bold d-block text-start mb-1">Correo del cliente</label>'
            + '<input id="swal-correo-nuvei" type="email" class="swal2-input mx-0 w-100" style="max-width:100%;font-size:.9rem;" placeholder="correo@cliente.com" value="' + correoActual + '">',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-send me-1"></i>Enviar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#0d6efd',
        target: document.getElementById('modalNuevaFactura'),
        width: '420px',
        focusConfirm: false,
        preConfirm: function() {
            var correo = document.getElementById('swal-correo-nuvei').value.trim();
            if (!correo) {
                Swal.showValidationMessage('Ingresa un correo electrónico.');
                return false;
            }
            var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!re.test(correo)) {
                Swal.showValidationMessage('El formato del correo no es válido.');
                return false;
            }
            return correo;
        }
    });

    if (!result.isConfirmed) return;

    var correo = result.value;

    Swal.fire({
        title: 'Enviando enlace...',
        text: 'Por favor espera',
        allowOutsideClick: false,
        target: document.getElementById('modalNuevaFactura'),
        didOpen: function() { Swal.showLoading(); }
    });

    var fd = new FormData();
    fd.append('id_factura', idFactura);
    fd.append('correo_destino', correo);
    fd.append('monto', monto.toFixed(2));
    fd.append('id_forma_cobro', idFormaCobro);

    fetch(B_URL + '/' + RUTA_MODULO + '/prepararPagoNuveiAjax', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                Swal.fire({ icon: 'warning', title: 'No se puede procesar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                return;
            }
            Swal.fire({
                icon: 'success',
                title: 'Enlace enviado',
                html: 'El enlace de pago fue enviado a<br><strong>' + data.correo + '</strong>',
                timer: 4000,
                showConfirmButton: false,
                target: document.getElementById('modalNuevaFactura')
            });
            fvCargarCobrosTab();
        })
        .catch(function() {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
        });
};

window.fvReversarPagoNuvei = function(devRef) {
    if (!devRef) return;
    Swal.fire({
        icon: 'warning',
        title: '¿Reembolsar pago con tarjeta?',
        html: 'Se solicitará a <strong>Nuvei</strong> la devolución del dinero al cliente y se <strong>anulará el cobro</strong>. La factura quedará pendiente de pago.',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-arrow-counterclockwise me-1"></i>Sí, reembolsar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
        target: document.getElementById('modalNuevaFactura'),
    }).then(function(res) {
        if (!res.isConfirmed) return;

        Swal.fire({
            title: 'Reembolsando pago...',
            allowOutsideClick: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: function() { Swal.showLoading(); }
        });

        var fd = new FormData();
        fd.append('dev_reference', devRef);

        fetch(B_URL + '/' + RUTA_MODULO + '/anularPagoNuveiAjax', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) {
                    Swal.fire({ icon: 'error', title: 'No se pudo reembolsar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Pago reembolsado',
                    text: data.aviso || data.mensaje,
                    target: document.getElementById('modalNuevaFactura')
                });
                fvCargarCobrosTab();
                if (typeof window.FV_fetchSearch === 'function') window.FV_fetchSearch(window.FV_currentPage || 1);
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
            });
    });
};

window.fvCancelarPagoNuvei = function(devRef) {
    if (!devRef) return;
    Swal.fire({
        icon: 'question',
        title: '¿Cancelar solicitud de pago?',
        html: 'El enlace de pago enviado al cliente quedará <strong>inválido</strong> y no podrá usarse.<br>'
            + '<span class="text-muted small">No se ha cobrado ningún monto; esta acción solo anula la solicitud.</span>',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-x-circle me-1"></i>Sí, cancelar solicitud',
        cancelButtonText: 'Cerrar',
        confirmButtonColor: '#6c757d',
        target: document.getElementById('modalNuevaFactura'),
    }).then(function(res) {
        if (!res.isConfirmed) return;

        Swal.fire({
            title: 'Cancelando solicitud...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            target: document.getElementById('modalNuevaFactura'),
            didOpen: function() { Swal.showLoading(); }
        });

        var fd = new FormData();
        fd.append('dev_reference', devRef);

        fetch(B_URL + '/' + RUTA_MODULO + '/cancelarPagoNuveiAjax', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.ok) {
                    Swal.fire({ icon: 'error', title: 'No se pudo cancelar', text: data.mensaje, target: document.getElementById('modalNuevaFactura') });
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Solicitud cancelada',
                    text: data.mensaje,
                    target: document.getElementById('modalNuevaFactura')
                });
                fvCargarCobrosTab();
            })
            .catch(function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalNuevaFactura') });
            });
    });
};
</script>

<!-- "Facturar desde Pedido": si Pedidos dejó datos en sessionStorage, pre-carga el
     modal "Nueva Factura" reusando seleccionarCliente()/agregarFila()/
     fvSeleccionarProductoEnFila() de arriba — mismo camino que el llenado manual,
     así las reglas de facturación libre / afecta inventario se validan igual. -->
<script>
(function () {
    document.addEventListener('DOMContentLoaded', function () {
        var payload = null;
        try {
            var raw = sessionStorage.getItem('cmg_facturar_desde_pedido');
            if (!raw) return;
            sessionStorage.removeItem('cmg_facturar_desde_pedido');
            payload = JSON.parse(raw);
        } catch (e) {
            console.error('Error al leer los datos de "Facturar desde Pedido"', e);
            return;
        }
        if (!payload || !payload.cliente || !Array.isArray(payload.lineas)) return;

        try {
            var borrador = (typeof FV_STORAGE_KEY !== 'undefined') ? localStorage.getItem(FV_STORAGE_KEY) : null;
            if (borrador) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Tienes una factura sin guardar',
                    html: 'No se pudo pre-cargar la factura del pedido <strong>' + (payload.numero_pedido || '') + '</strong> porque hay un borrador de factura pendiente.<br>Guarde o descarte ese borrador y vuelva a intentarlo desde el pedido.',
                    confirmButtonText: 'Entendido'
                });
                return;
            }

            fvResetearModal();
            document.getElementById('m-tbodyDetalle').innerHTML = '';
            modalMain.show();

            document.getElementById('modalNuevaFactura').addEventListener('shown.bs.modal', function onShown() {
                this.removeEventListener('shown.bs.modal', onShown);
                try {
                    seleccionarCliente(payload.cliente);

                    payload.lineas.forEach(function (linea) {
                        agregarFila();
                        var filas = document.querySelectorAll('#m-tbodyDetalle .row-detalle');
                        var fila = filas[filas.length - 1];
                        if (!fila || typeof window.fvSeleccionarProductoEnFila !== 'function') return;
                        window.fvSeleccionarProductoEnFila(linea.producto, fila);
                        var inputPedidoDetalle = fila.querySelector('.input-id-pedido-detalle');
                        if (inputPedidoDetalle) inputPedidoDetalle.value = linea.id_pedido_detalle || '';
                        // La cantidad del pedido está en la unidad de su línea (CAJA X100…): la
                        // factura la abre en esa unidad y su onchange convierte el precio.
                        var selMedida = fila.querySelector('.input-medida');
                        if (selMedida && linea.id_unidad_medida
                            && Array.from(selMedida.options).some(function (o) { return String(o.value) === String(linea.id_unidad_medida); })) {
                            selMedida.value = String(linea.id_unidad_medida);
                            if (typeof selMedida.onchange === 'function') selMedida.onchange();
                        }
                        var inputCantidad = fila.querySelector('.input-cantidad');
                        if (inputCantidad) {
                            inputCantidad.value = linea.cantidad;
                            calcFila(inputCantidad);
                        }
                    });

                    calcTotales();

                    var inputObs = document.getElementById('m-input-observaciones');
                    if (inputObs && !inputObs.value.trim()) {
                        inputObs.value = 'Generada desde pedido ' + (payload.numero_pedido || '');
                    }

                    var mensajeExtra = 'Revise precios e IVA antes de guardar.';
                    if (payload.advertencias && payload.advertencias.length) {
                        mensajeExtra += '<br><br><strong>Atención:</strong><ul class="text-start small mb-0">' +
                            payload.advertencias.map(function (a) { return '<li>' + a + '</li>'; }).join('') + '</ul>';
                    }
                    Swal.fire({
                        icon: 'info',
                        title: 'Factura pre-cargada desde el pedido',
                        html: mensajeExtra,
                        confirmButtonText: 'Entendido',
                        target: document.getElementById('modalNuevaFactura')
                    });
                } catch (e) {
                    console.error('Error al pre-cargar la factura desde el pedido', e);
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Ocurrió un error al pre-cargar los datos del pedido. Verifique la factura antes de guardar.', target: document.getElementById('modalNuevaFactura') });
                }
            }, { once: true });
        } catch (e) {
            console.error('Error al pre-cargar la factura desde el pedido', e);
        }
    });
})();
    // Cambiar la fecha del documento puede cambiar su número: con numeración por fecha
    // de emisión (Empresa → Secuenciales), cada periodo lleva su propio correlativo.
    // Se vuelve a pedir la vista previa disparando el 'change' del selector de serie.
    (function _fvCobroRecalcularSecuencialPorFecha() {
        const enganchar = () => {
            const inputFecha = document.getElementById('fvPagoFecha');
            const selSerie   = document.getElementById('fvPagoPuntoEmision');
            if (!inputFecha || !selSerie) return;
            inputFecha.addEventListener('change', () => {
                if (selSerie.value) selSerie.dispatchEvent(new Event('change'));
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', enganchar);
        } else {
            enganchar();
        }
    })();
</script>

<?php // Fin de index.php ?>