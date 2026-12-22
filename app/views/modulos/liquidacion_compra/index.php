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
/** @var array $sustentos */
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

// La pestaña «Asiento contable» solo existe con acceso a Contabilidad → Asientos Contables.
$verAsientoLiq = \App\Helpers\AsientoPestana::puedeVer();

$pestanasConfigLiqDropdown = array_merge(
    $verAsientoLiq ? ['tab-liq-asiento' => 'Asiento contable'] : [],
    [
        'tab-liq-pagos'       => 'Pagos',
        'tab-liq-retenciones' => 'Retenciones',
        'tab-liq-sri'         => 'SRI',
    ]
);

$pestanasConfigLiq = array_merge(
    [['id' => 'tab-liq-compra-btn', 'target' => 'tab-liq-compra', 'label' => 'Liquidación', 'icon' => 'bi-receipt']],
    $verAsientoLiq
        ? [['id' => 'tab-liq-asiento-btn', 'target' => 'tab-liq-asiento', 'label' => 'Asiento contable', 'icon' => 'bi-calculator']]
        : [],
    [
        ['id' => 'tab-liq-pagos-btn',       'target' => 'tab-liq-pagos',       'label' => 'Pagos',       'icon' => 'bi-cash-coin'],
        ['id' => 'tab-liq-retenciones-btn', 'target' => 'tab-liq-retenciones', 'label' => 'Retenciones', 'icon' => 'bi-percent'],
        ['id' => 'tab-liq-sri-btn',         'target' => 'tab-liq-sri',         'label' => 'SRI',         'icon' => 'bi-cloud-check'],
    ]
);
?>

<style>
    /* Estilos para el listado */
    .liq-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .liq-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .liquidacion-row {
        cursor: pointer;
    }

    .liquidacion-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }

    /* ── Estilos del modal de liquidación ── */
    .modal-liquidacion .modal-header {
        background-color: #f8f9fa;
        border-bottom: 1px solid #dee2e6;
        padding: 0.75rem 1rem;
    }

    /* Tabla de detalle */
    .table-detalle th {
        font-size: 0.7rem !important;
        text-transform: uppercase;
        background-color: #f8f9fa;
        padding: 4px 8px !important;
    }

    .modal-liquidacion .table-detalle td {
        padding: 0 !important;
        vertical-align: middle;
    }

    .input-detalle {
        border: none;
        background: transparent;
        font-size: 0.82rem !important;
        padding: 2px 8px !important;
        width: 100%;
        height: 30px !important;
    }

    .input-detalle:focus {
        background: #fff;
        box-shadow: inset 0 0 0 1px #0d6efd;
        outline: none;
    }

    .row-detalle:hover {
        background-color: rgba(13, 110, 253, 0.03);
    }

    /* Detalle de ítems como en Factura de Venta: el código se ensancha a su contenido y la
       descripción y el adicional (textarea) se ven completos y crecen en alto con su texto
       (CMG_detalleColumnas). Si la tabla no cabe, scroll horizontal. */
    #liq-tabla-detalle .input-codigo {
        field-sizing: content;
        min-width: 100%;
        max-width: 320px;
    }

    #liq-tabla-detalle textarea.input-detalle {
        resize: none;
        line-height: 1.15;
    }

    /* Mínimos solo mientras el usuario no fije un ancho arrastrando el encabezado
       (CMG_detalleColumnas marca la tabla con .cmg-det-anchos-usuario). */
    #liq-tabla-detalle:not(.cmg-det-anchos-usuario) .input-descripcion {
        min-width: 260px;
    }

    #liq-tabla-detalle:not(.cmg-det-anchos-usuario) .input-adicional {
        min-width: 200px;
    }

    .dropdown-predictivo {
        z-index: 2050 !important;
    }

    .x-small {
        font-size: 0.75rem !important;
    }

    .modal-liquidacion hr {
        margin: 0.5rem 0;
    }

    /* Quitar barra lateral que genera Bootstrap en los tab-pane con border-top en el contenedor */
    .modal-liquidacion .tab-content {
        border-top: 1px solid #dee2e6;
        border-left: none !important;
        border-right: none !important;
        border-bottom: none !important;
    }
    .modal-liquidacion .tab-pane {
        border-left: none !important;
    }
</style>

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-receipt-cutoff me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="abrirModalLiquidacion()">
            <i class="bi bi-plus-lg"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            $opcionesSerie    = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesUsuario  = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $opcionesSustento = array_map(fn($s) => ['v' => (string) $s['id'], 'l' => $s['codigo'] . ' - ' . $s['nombre']], $sustentosFiltro ?? []);
            $siNo = fn(string $si, string $no) => [['v' => 'si', 'l' => $si], ['v' => 'no', 'l' => $no]];
            $tL = 'Liquidación';
            // Filas de 12 columnas:
            //   Documento: [Fecha de emisión 6][Serie 3][Secuencial 3]
            //              [Estado 4][Estado de pago 4][Estado de correo 4]
            //              [Nº liquidación 4][Nº autorización / clave 8]
            //              [Sustento 6][Asiento 3][Retención 3]
            //   Valores:   [Total 4][Subtotal 4][Descuento 4]
            //              [Saldo pendiente 6][Valor retenido 6]
            //   Proveedor: [Proveedor 4][Identificación 4][Usuario 4]
            //              [Observaciones 12]
            $filtrosLiquidacion = [
                ['tab' => $tL, 'key' => 'fecha',         'label' => 'Fecha de emisión',   'icon' => 'bi-calendar-event',  'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tL, 'key' => 'serie',         'label' => 'Serie',              'icon' => 'bi-upc-scan',        'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tL, 'key' => 'secuencial',    'label' => 'Secuencial',         'icon' => 'bi-123',             'type' => 'text',       'grupo' => 'Documento', 'col' => 3, 'placeholder' => 'Sin ceros'],
                ['tab' => $tL, 'key' => 'estado',        'label' => 'Estado SRI',             'icon' => 'bi-flag',            'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'autorizado', 'l' => 'Autorizado'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                // Aviso "Documentos con novedad del SRI" del navbar: último envío devuelto / no autorizado / con error.
                ['tab' => $tL, 'key' => 'sri',        'label' => 'Novedad SRI',      'icon' => 'bi-exclamation-octagon', 'type' => 'select', 'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'novedad', 'l' => 'Devuelto / no autorizado / con error'],
                ]],
                ['tab' => $tL, 'key' => 'pago',          'label' => 'Estado de pago',     'icon' => 'bi-wallet2',         'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                    ['v' => 'abonada',   'l' => 'Abonada'],
                    ['v' => 'pagada',    'l' => 'Pagada'],
                ]],
                ['tab' => $tL, 'key' => 'estado_correo', 'label' => 'Estado de correo',   'icon' => 'bi-envelope',        'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                    ['v' => 'enviado',   'l' => 'Enviado'],
                ]],
                ['tab' => $tL, 'key' => 'numero',        'label' => 'Nº liquidación',     'icon' => 'bi-hash',            'type' => 'text',       'grupo' => 'Documento', 'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tL, 'key' => 'autorizacion',  'label' => 'Nº autorización / clave de acceso', 'icon' => 'bi-shield-check', 'type' => 'text', 'grupo' => 'Documento', 'col' => 8],
                ['tab' => $tL, 'key' => 'id_sustento',   'label' => 'Sustento tributario','icon' => 'bi-file-earmark-text','type' => 'select',    'grupo' => 'Documento', 'col' => 6, 'options' => $opcionesSustento],
                ['tab' => $tL, 'key' => 'asiento',       'label' => 'Asiento contable',   'icon' => 'bi-journal-check',   'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $siNo('Con asiento', 'Sin asiento')],
                ['tab' => $tL, 'key' => 'retencion',     'label' => 'Retención',          'icon' => 'bi-percent',         'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $siNo('Con retención', 'Sin retención')],
                // Valores
                ['tab' => $tL, 'key' => 'monto',     'label' => 'Total',           'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tL, 'key' => 'subtotal',  'label' => 'Subtotal',        'icon' => 'bi-receipt',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tL, 'key' => 'descuento', 'label' => 'Descuento',       'icon' => 'bi-tag',             'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tL, 'key' => 'saldo',     'label' => 'Saldo pendiente', 'icon' => 'bi-wallet',          'type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                ['tab' => $tL, 'key' => 'retenido',  'label' => 'Valor retenido',  'icon' => 'bi-scissors',        'type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                // Proveedor
                ['tab' => $tL, 'key' => 'proveedor',  'label' => 'Proveedor',      'icon' => 'bi-building',       'type' => 'text',   'grupo' => 'Proveedor', 'col' => 4],
                ['tab' => $tL, 'key' => 'ruc',        'label' => 'Identificación', 'icon' => 'bi-card-text',      'type' => 'text',   'grupo' => 'Proveedor', 'col' => 4],
                ['tab' => $tL, 'key' => 'id_usuario', 'label' => 'Usuario',        'icon' => 'bi-person-gear',    'type' => 'select', 'grupo' => 'Proveedor', 'col' => 4, 'options' => $opcionesUsuario],
                ['tab' => $tL, 'key' => 'obs',        'label' => 'Observaciones',  'icon' => 'bi-chat-left-text', 'type' => 'text',   'grupo' => 'Proveedor', 'col' => 12],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorLC"></div>
            <input type="hidden" id="buscar" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    window.LC_filtros = new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/liquidacion_compra') ?>,
                        containerId: 'fmBuscadorLC',
                        hiddenInputId: 'buscar',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de liquidaciones de compra',
                        inputWidth: 420,
                        extraId: 'fmExtraLC',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las liquidaciones.
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de las liquidaciones',
                            placeholder: 'Producto o servicio, código, forma de pago, plazo, información adicional...',
                            columns: [
                                { key: 'origen',      label: 'Tipo' },
                                { key: 'tipo',        label: 'Código / Forma' },
                                { key: 'descripcion', label: 'Descripción' },
                                { key: 'cantidad',    label: 'Cant.', align: 'end' },
                                { key: 'monto',       label: 'Valor', align: 'end' },
                                { key: 'numero',      label: 'Liquidación', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',       label: 'Fecha' },
                                { key: 'proveedor',   label: 'Proveedor' },
                                { key: 'estado',      label: 'Estado SRI' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                            onOpen: (row, fm) => {
                                fm.hide();
                                // abrirModalLiquidacionVer lee el id del data-row de la fila.
                                setTimeout(() => window.abrirModalLiquidacionVer({ dataset: { row: JSON.stringify({ id: row.id }) } }), 350);
                            },
                        },
                        fields: <?= json_encode($filtrosLiquidacion, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyLiquidaciones',   // se atenúa mientras se busca
                        onApply: () => window.LC_fetchSearch && window.LC_fetchSearch(1),
                    });
                    window.LC_filtros.init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraLC" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'secuencial'          => 'Nº Liquidación',
                    'fecha_emision'       => 'Fecha',
                    'proveedor_nombre'    => 'Proveedor',
                    'proveedor_ruc'       => 'Identificación',
                    'total_sin_impuestos' => 'Subtotal',
                    'total_descuento'     => 'Descuento',
                    'importe_total'       => 'Total',
                    'saldo'               => 'Saldo',
                    'usuario_nombre'      => 'Usuario',
                    'estado_correo'       => 'Estado correo',
                    'estado'              => 'Estado SRI',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <button class="btn btn-outline-danger" onclick="exportarPdfListado()" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </button>
                <button class="btn btn-outline-success" onclick="exportarExcelListado()" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </button>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= ($page <= 1) ? 'disabled' : '' ?> onclick="window.LC_fetchSearch(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= ($page >= $totalPages) ? 'disabled' : '' ?> onclick="window.LC_fetchSearch(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="liq-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="secuencial" data-col="secuencial">
                            Nº Liquidación <i class="bi <?= $ordenCol === 'secuencial' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="fecha_emision" data-col="fecha_emision">
                            Fecha <i class="bi <?= $ordenCol === 'fecha_emision' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="proveedor_nombre" data-col="proveedor_nombre">
                            Proveedor <i class="bi <?= $ordenCol === 'proveedor_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="proveedor_ruc" data-col="proveedor_ruc">
                            Identificación <i class="bi <?= $ordenCol === 'proveedor_ruc' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="total_sin_impuestos" data-col="total_sin_impuestos">
                            Subtotal <i class="bi <?= $ordenCol === 'total_sin_impuestos' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="total_descuento" data-col="total_descuento">
                            Descuento <i class="bi <?= $ordenCol === 'total_descuento' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="importe_total" data-col="importe_total">
                            Total <i class="bi <?= $ordenCol === 'importe_total' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header text-end" role="button" data-sort="saldo" data-col="saldo">
                            Saldo <i class="bi <?= $ordenCol === 'saldo' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="usuario_nombre" data-col="usuario_nombre">
                            Usuario <i class="bi <?= $ordenCol === 'usuario_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="text-center sortable-header" role="button" data-sort="estado_correo" data-col="estado_correo">
                            Correo <i class="bi <?= $ordenCol === 'estado_correo' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="text-center pe-3 sortable-header" role="button" data-sort="estado" data-col="estado">
                            Estado SRI <i class="bi <?= $ordenCol === 'estado' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="tbodyLiquidaciones">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-receipt fs-3 d-block mb-2"></i>No se encontraron liquidaciones.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            // Filtro estado:eliminada (solo superadmin): clic para restaurar.
                            if (\App\Helpers\DocumentoEliminadoSri::esEliminado($r)) {
                                echo \App\Helpers\DocumentoEliminadoSri::fila($r, $urlBase . '/restaurarAjax', 11, (string) ($r['proveedor_nombre'] ?? ''), (float) ($r['importe_total'] ?? 0));
                                continue;
                            }
                            $estado = $r['estado'] ?? 'borrador';
                            $estadoClass  = match ($estado) {
                                'aprobado', 'autorizado' => 'bg-success bg-opacity-10 text-success border-success',
                                'anulado'                => 'bg-danger bg-opacity-10 text-danger border-danger',
                                'borrador'               => 'bg-secondary bg-opacity-10 text-secondary border-secondary',
                                default                  => 'bg-primary bg-opacity-10 text-primary border-primary',
                            };
                            $estadoBadge  = '<span class="badge ' . $estadoClass . ' border border-opacity-25">' . ucfirst($estado) . '</span>';
                            ?>
                            <tr class="liquidacion-row" role="button" tabindex="0" data-row='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>' onclick="abrirModalLiquidacionVer(this)">
                                <td class="ps-3" data-col="secuencial"><code class="text-secondary"><?= htmlspecialchars(($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '')) ?></code></td>
                                <td data-col="fecha_emision"><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td class="fw-medium text-truncate" style="max-width:250px" data-col="proveedor_nombre"><?= htmlspecialchars($r['proveedor_nombre'] ?? '-') ?></td>
                                <td data-col="proveedor_ruc"><small class="text-muted"><?= htmlspecialchars($r['proveedor_ruc'] ?? '-') ?></small></td>
                                <td class="text-end" data-col="total_sin_impuestos">$<?= number_format((float)($r['total_sin_impuestos'] ?? 0), 2) ?></td>
                                <td class="text-end text-danger" data-col="total_descuento">$<?= number_format((float)($r['total_descuento'] ?? 0), 2) ?></td>
                                <td class="text-end fw-bold" data-col="importe_total">$<?= number_format((float)($r['importe_total'] ?? 0), 2) ?></td>
                                <td class="text-end" data-col="saldo"><?= \App\controllers\modulos\LiquidacionCompraController::htmlSaldo($r) ?></td>
                                <td data-col="usuario_nombre"><?= htmlspecialchars($r['usuario_nombre'] ?? '-') ?></td>
                                <td class="text-center" data-col="estado_correo">-</td>
                                <td class="text-center pe-3" data-col="estado"><?= $estadoBadge ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal para Nueva Liquidación -->
<div class="modal fade modal-liquidacion" id="modalLiquidacion" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-receipt-cutoff text-primary me-2"></i>
                    <span id="tituloModalLiq">Liquidación de Compras y Servicios</span>
                    <span id="liq-badge-estado" class="badge ms-2 d-none" style="font-size:0.72rem;vertical-align:middle;"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <form id="formLiquidacion">
                    <input type="hidden" name="id" id="liq-id">

                    <!-- Acciones -->
                    <div class="px-3 py-2 bg-light border-bottom d-flex gap-2 align-items-center flex-wrap">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="btnEnviarSri" onclick="enviarSri()"><i class="bi bi-cloud-arrow-up me-1"></i>Enviar al SRI</button>
                        <?php if (\App\Helpers\Permisos::porRuta('modulos/liquidacion-compra')['actualizar']): ?>
                        <button type="button" class="btn btn-outline-warning btn-sm d-none" id="btnAnularLiq" onclick="window.LC_anularLiquidacion()"><i class="bi bi-slash-circle me-1"></i>Anular</button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnDuplicar" onclick="duplicar()"><i class="bi bi-copy me-1"></i>Duplicar</button>
                        
                        <div class="vr mx-1"></div>
                        <button type="button" id="btnPdfLiq" class="btn btn-outline-danger btn-sm px-2" onclick="window.LC_exportarPdf()" title="Exportar PDF"><i class="bi bi-file-earmark-pdf"></i></button>
                        <button type="button" id="btnXmlLiq" class="btn btn-outline-success btn-sm px-2" onclick="window.LC_exportarXml()" title="Exportar XML"><i class="bi bi-file-earmark-code"></i></button>
                        <button type="button" id="btnExcelLiq" class="btn btn-outline-success btn-sm px-2" onclick="window.LC_exportarExcel()" title="Exportar Excel"><i class="bi bi-file-earmark-excel"></i></button>
                        <button type="button" id="btnCorreoLiq" class="btn btn-outline-info btn-sm px-2" onclick="window.LC_enviarCorreo()" title="Enviar por correo"><i class="bi bi-envelope"></i></button>
                        <button type="button" id="btnWhatsappLiq" class="btn btn-outline-success btn-sm px-2" onclick="window.LC_enviarWhatsapp()" title="Enviar por WhatsApp"><i class="bi bi-whatsapp"></i></button>
                        <div class="vr mx-1"></div>
                        <?php if (\App\Helpers\Permisos::puedeCrear('modulos/proveedores')): ?>
                        <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="abrirModalProveedorCrear()" title="Nuevo Proveedor"><i class="bi bi-person-plus"></i></button>
                        <?php endif; ?>
                    </div>

                    <!-- Pestañas estilo Proveedores -->
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsLiquidacion" role="tablist">
                            <?php foreach ($pestanasConfigLiq as $p): 
                                $visible = !isset($vistaConfig['__pestanas_ocultas__']) || !in_array($p['target'], $vistaConfig['__pestanas_ocultas__']);
                            ?>
                                <li class="nav-item <?= $visible ? '' : 'd-none' ?>" role="presentation" id="li-<?= $p['id'] ?>">
                                    <a class="nav-link <?= $p['id'] === 'tab-liq-compra-btn' ? 'active' : '' ?> py-2 small" id="<?= $p['id'] ?>" data-bs-toggle="tab" data-bs-target="#<?= $p['target'] ?>" href="#<?= $p['target'] ?>" role="tab">
                                        <i class="bi <?= $p['icon'] ?> me-1"></i><?= $p['label'] ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                            <?= \App\Helpers\InformacionRegistro::boton('liq', 'py-2 small') ?>
                        </ul>
                        <div class="ms-auto pb-1">
                            <?= \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfigLiqDropdown + \App\Helpers\InformacionRegistro::pestanaConfigurable('liq'), $vistaConfig, 'liquidacion-compra') ?>
                        </div>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top px-3 py-3">
                        <!-- Pestaña Información (solo lectura) -->
                        <?= \App\Helpers\InformacionRegistro::panel('liq', 'modulos/liquidacion-compra', 'liq-id') ?>

                        <!-- Pestaña Liquidación -->
                        <div class="tab-pane fade show active" id="tab-liq-compra">
                            <div class="row g-3">
                                <!-- Cabecera Info -->
                                <div class="col-md-12">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-2">
                                            <label class="x-small fw-bold d-flex align-items-center">Fecha Emisión</label>
                                            <input type="date" class="form-control form-control-sm" name="fecha_emision" id="liq-fecha" value="<?= date('Y-m-d') ?>">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="x-small fw-bold d-flex align-items-center">Serie <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('liquidacion-compra', 'liq-punto', 'liq_punto') ?></label>
                                            <select class="form-select form-select-sm" name="id_punto_emision" id="liq-punto" onchange="window.LC_syncSecuencial(this.value)">
                                                <?php foreach ($puntos as $p): ?>
                                                    <option value="<?= $p['id'] ?>" 
                                                        data-id-est="<?= $p['id_establecimiento'] ?? $sucursal_principal['id'] ?? '' ?>" 
                                                        data-est="<?= $p['cod_establecimiento'] ?>" 
                                                        data-punto="<?= $p['codigo_punto'] ?>">
                                                        <?= $p['cod_establecimiento'] ?>-<?= $p['codigo_punto'] ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="x-small fw-bold d-flex align-items-center">Secuencial</label>
                                            <input type="text" class="form-control form-control-sm bg-light" name="secuencial" id="liq-secuencial" readonly placeholder="000000001">
                                        </div>
                                        <!-- Proveedor -->
                                        <div class="col-md-6">
                                            <label class="x-small fw-bold d-flex align-items-center">Proveedor (Cédula/Pasaporte)</label>
                                            <div class="position-relative">
                                                <div class="input-group input-group-sm rounded-pill overflow-hidden border">
                                                    <span class="input-group-text bg-white border-0 text-primary"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control border-0" id="search-proveedor" placeholder="Buscar por nombre o identificación..." autocomplete="off">
                                                    <input type="hidden" name="id_proveedor" id="liq-id-proveedor">
                                                </div>
                                                <div id="dropdown-proveedores" class="list-group shadow dropdown-predictive position-absolute d-none" style="width: 100%; max-height: 200px; overflow-y: auto;"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Detalle Items -->
                                <div class="col-md-12 mt-3">
                                    <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                                        <div class="table-responsive" style="max-height: 400px;">
                                            <table class="table table-sm table-detalle mb-0 text-nowrap" id="liq-tabla-detalle">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th class="ps-3 py-2 small fw-bold text-muted" data-det-col="codigo" style="width: 9%;">Código</th>
                                                        <th class="py-2 small fw-bold text-muted" data-det-col="descripcion" style="width: 28%;">Descripción</th>
                                                        <th class="py-2 small fw-bold text-muted" data-det-col="adicional" style="width: 15%;">Adicional</th>
                                                        <th class="py-2 small fw-bold text-muted text-center" style="width: 8%;">Cant.</th>
                                                        <th class="py-2 small fw-bold text-muted text-end" style="width: 10%;">P. Unitario</th>
                                                        <th class="py-2 small fw-bold text-muted text-end" style="width: 8%;">Desc.</th>
                                                        <th class="py-2 small fw-bold text-muted text-center" style="width: 10%;">IVA</th>
                                                        <th class="py-2 small fw-bold text-muted text-end pe-4" style="width: 10%;">Subtotal</th>
                                                        <th style="width: 2%;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbodyDetalles"></tbody>
                                            </table>
                                        </div>
                                        <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="window.LC_agregarFila()">
                                                <i class="bi bi-plus-circle me-1"></i> Agregar línea
                                            </button>
                                            <div class="small fw-bold text-muted pe-3">
                                                Items: <span id="liq-count-items">0</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sustento y Totales -->
                                <div class="col-md-12 mt-2">
                                    <div class="row g-3">
                                        <!-- Tabs Secundarias (Sustento, Info Adicional, Pagos) -->
                                        <div class="col-md-8">
                                            <ul class="nav nav-tabs nav-tabs-sm mb-2" role="tablist">
                                                <li class="nav-item"><button class="nav-link active py-1 px-3 small" data-bs-toggle="tab" data-bs-target="#subtab-info-extra" type="button">Info. Adicional</button></li>
                                                <li class="nav-item"><button class="nav-link py-1 px-3 small" data-bs-toggle="tab" data-bs-target="#subtab-pagos-sri" type="button">Pagos SRI</button></li>
                                                <li class="nav-item"><button class="nav-link py-1 px-3 small" data-bs-toggle="tab" data-bs-target="#subtab-sustento" type="button">Sustento Tributario</button></li>
                                                <li class="nav-item"><button class="nav-link py-1 px-3 small" data-bs-toggle="tab" data-bs-target="#subtab-pago-exterior" type="button" id="liq-tab-pago-exterior">Pago al exterior <span id="liq-badge-pago-exterior" class="badge bg-warning text-dark ms-1 d-none" title="Datos de pago al exterior incompletos">!</span></button></li>
                                            </ul>
                                            <div class="tab-content border rounded p-2 bg-light" style="min-height: 140px;">
                                                <!-- Info Extra -->
                                                <div class="tab-pane fade show active" id="subtab-info-extra">
                                                    <table class="table table-sm table-borderless mb-0">
                                                        <thead>
                                                            <tr class="border-bottom">
                                                                <th class="x-small text-muted py-1" style="width: 40%;">Concepto</th>
                                                                <th class="x-small text-muted py-1" style="width: 50%;">Detalle</th>
                                                                <th style="width: 10%;"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="container-info-adicional"></tbody>
                                                    </table>
                                                    <button type="button" class="btn btn-link btn-xs p-0 small mt-1 text-decoration-none fw-bold" onclick="window.LC_agregarInfoAdicional()"><i class="bi bi-plus-circle me-1"></i>Agregar línea</button>
                                                </div>
                                                <!-- Pagos SRI -->
                                                <div class="tab-pane fade" id="subtab-pagos-sri">
                                                    <div id="container-pagos"></div>
                                                    <button type="button" class="btn btn-link btn-xs p-0 small mt-1 text-decoration-none fw-bold" onclick="window.LC_agregarPago()"><i class="bi bi-plus-circle me-1"></i>Añadir pago</button>
                                                </div>
                                                <!-- Sustento -->
                                                <div class="tab-pane fade" id="subtab-sustento">
                                                    <label class="x-small text-muted mb-1 d-flex align-items-center">Código de Sustento Tributario <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('liquidacion-compra', 'liq-sustento', 'liq_sustento') ?></label>
                                                    <select class="form-select form-select-sm" name="id_sustento_tributario" id="liq-sustento">
                                                        <option value="">Seleccione el sustento...</option>
                                                        <?php foreach ($sustentos as $s):
                                                            // Filtrar por tipo_comprobante 03 (Liquidación de Compra)
                                                            if (isset($s['tipo_comprobante']) && !empty($s['tipo_comprobante'])) {
                                                                $tipos = explode(',', (string)$s['tipo_comprobante']);
                                                                if (!in_array('03', array_map('trim', $tipos))) continue;
                                                            }
                                                        ?>
                                                            <option value="<?= $s['id'] ?>"><?= $s['codigo'] ?> - <?= htmlspecialchars($s['nombre']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <!-- Pago al exterior: bloque <pagoExterior> del ATS. Se usa al
                                                     pagar servicios de un no residente (proveedor con
                                                     identificación del exterior); con pago local el anexo
                                                     reporta "NA" en los tres campos dependientes. -->
                                                <div class="tab-pane fade" id="subtab-pago-exterior">
                                                    <div class="row g-2">
                                                        <div class="col-md-5">
                                                            <label for="liq-pago-loc-ext" class="x-small text-muted d-block mb-1">Tipo de pago</label>
                                                            <select class="form-select form-select-sm" id="liq-pago-loc-ext">
                                                                <option value="01">01 - Pago local</option>
                                                                <option value="02">02 - Pago al exterior</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-7">
                                                            <label for="liq-cod-pais-pago" class="x-small text-muted d-block mb-1">País donde se efectuó el pago</label>
                                                            <select class="form-select form-select-sm" id="liq-cod-pais-pago" disabled>
                                                                <option value="">-- Seleccione --</option>
                                                                <?php foreach (($paisesSri ?? []) as $codPais => $nombrePais): ?>
                                                                    <option value="<?= htmlspecialchars((string) $codPais) ?>"><?= htmlspecialchars($codPais . ' - ' . $nombrePais) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label for="liq-aplic-conv-dob-trib" class="x-small text-muted d-block mb-1">Aplica convenio de doble tributación</label>
                                                            <select class="form-select form-select-sm" id="liq-aplic-conv-dob-trib" disabled>
                                                                <option value="">-- Seleccione --</option>
                                                                <option value="SI">SI</option>
                                                                <option value="NO">NO</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label for="liq-pag-ext-suj-ret" class="x-small text-muted d-block mb-1">Sujeto a retención según norma legal</label>
                                                            <select class="form-select form-select-sm" id="liq-pag-ext-suj-ret" disabled>
                                                                <option value="">-- Seleccione --</option>
                                                                <option value="SI">SI</option>
                                                                <option value="NO">NO</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label for="liq-cod-ret-air-ext" class="x-small text-muted d-block mb-1">Concepto de Renta si no hay retención</label>
                                                            <select class="form-select form-select-sm" id="liq-cod-ret-air-ext" disabled>
                                                                <?= \App\Helpers\ConceptosRentaExterior::opcionesHtml() ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="x-small text-muted mt-2">
                                                        Servicios de un no residente (proveedor con identificación del exterior):
                                                        el ATS los declara como pago al exterior.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Totales (Matching Factura Venta) -->
                                        <div class="col-md-4">
                                            <div class="bg-white border rounded p-2 shadow-sm" style="font-size:0.78rem;">
                                                <div class="d-flex justify-content-between align-items-center mb-1 fw-bold border-bottom pb-1">
                                                    <span class="text-muted">Subtotal</span>
                                                    <span id="liq-lbl-subtotal">0.00</span>
                                                </div>

                                                <!-- Subtotales agrupados por tarifa IVA -->
                                                <div id="liq-lbl-subtotales-iva" class="mb-1">
                                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                                        <span class="text-muted">Subtotal 0%</span>
                                                        <span class="fw-bold">0.00</span>
                                                    </div>
                                                </div>

                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="text-muted">(-) Descuento</span>
                                                    <span class="fw-bold text-dark" id="liq-lbl-descuento">0.00</span>
                                                </div>

                                                <!-- IVA agrupado por tarifa -->
                                                <div id="liq-lbl-ivas-grupo" class="mb-1"></div>

                                                <hr class="my-1 opacity-25">

                                                <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                                                    <span class="fw-bold text-dark" style="font-size:0.8rem;">TOTAL</span>
                                                    <span class="fw-bold text-dark" style="font-size:1rem;" id="liq-lbl-total">0.00</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Otras pestañas -->
                        <?php if ($verAsientoLiq): ?>
                        <div class="tab-pane fade p-3" id="tab-liq-asiento" role="tabpanel">
                            <?php $prefijo = 'liq'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>
                        <!-- TAB: PAGOS -->
                        <div class="tab-pane fade" id="tab-liq-pagos" role="tabpanel">
                            <div class="p-3">
                                <!-- Resumen de Deuda -->
                                <div class="row g-3 mb-3">
                                    <div class="col-md-3">
                                        <div class="border rounded-3 p-2 bg-white text-center shadow-sm border-secondary-subtle">
                                            <div class="text-muted mb-0 fw-semibold" style="font-size: 0.75rem;">Total Documento</div>
                                            <h4 class="fw-bold text-dark mb-0">$ <span id="pagoTotalCompra">0.00</span></h4>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded-3 p-2 bg-warning bg-opacity-10 border-warning border-opacity-25 text-center shadow-sm">
                                            <div class="text-warning mb-0 fw-semibold" style="font-size: 0.75rem;">Retenciones</div>
                                            <h4 class="fw-bold text-warning mb-0">$ <span id="pagoTotalRetencion">0.00</span></h4>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded-3 p-2 bg-success bg-opacity-10 border-success border-opacity-25 text-center shadow-sm">
                                            <div class="text-success mb-0 fw-semibold" style="font-size: 0.75rem;">Total Abonado</div>
                                            <h4 class="fw-bold text-success mb-0">$ <span id="pagoTotalAbonado">0.00</span></h4>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded-3 p-2 bg-danger bg-opacity-10 border-danger border-opacity-25 text-center shadow-sm">
                                            <div class="text-danger mb-0 fw-semibold" style="font-size: 0.75rem;">Saldo Pendiente</div>
                                            <h4 class="fw-bold text-danger mb-0">$ <span id="pagoSaldoPendiente">0.00</span></h4>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <!-- Izquierda: Historial de Pagos -->
                                    <div class="col-md-7">
                                        <div class="card border border-secondary-subtle shadow-sm rounded-3 overflow-hidden">
                                            <div class="card-header bg-light py-2 d-flex align-items-center border-bottom border-secondary-subtle">
                                                <h6 class="card-title mb-0 fw-bold text-secondary" style="font-size: 0.85rem;"><i class="bi bi-list-ul me-2"></i>Historial de Pagos (Egresos)</h6>
                                            </div>
                                            <div class="card-body p-0">
                                                <div class="table-responsive" style="max-height: 320px; min-height: 150px;">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light text-muted sticky-top border-bottom" style="font-size: 0.75rem;">
                                                            <tr>
                                                                <th class="ps-3">Fecha</th>
                                                                <th>Nº Egreso</th>
                                                                <th>Concepto / Forma</th>
                                                                <th class="text-end pe-3">Monto</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="pagoTbodyHistorial" class="small" style="font-size: 0.8rem;">
                                                            <tr>
                                                                <td colspan="4" class="text-center py-4 text-muted"><i class="spinner-border spinner-border-sm me-2"></i>Cargando historial...</td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Derecha: Formulario de Nuevo Pago -->
                                    <div class="col-md-5">
                                        <div class="card border border-primary border-opacity-25 bg-primary bg-opacity-10 shadow-sm rounded-3 overflow-hidden d-none" id="pagoCardRegistro">
                                            <div class="card-header bg-primary bg-opacity-25 border-0 py-2 d-flex align-items-center">
                                                <h6 class="card-title mb-0 fw-bold text-primary" style="font-size: 0.85rem;"><i class="bi bi-plus-circle me-2"></i>Registrar Nuevo Pago</h6>
                                            </div>
                                            <div class="card-body py-3 px-3 bg-white">
                                                <form id="pagoFormNuevo" onsubmit="window.LC_registrarPagoEgre(event)">
                                                    <div class="row g-2">
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Serie <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoPuntoEmision" required>
                                                                <option value="">- Seleccione -</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Fecha Emisión <span class="text-danger">*</span></label>
                                                            <input type="date" class="form-control form-control-sm shadow-none border-secondary-subtle" id="pagoFechaEmision" value="<?= date('Y-m-d') ?>" required>
                                                        </div>
                                                        
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Concepto de Egreso <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoConcepto" required>
                                                                <option value="">- Seleccione -</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label fw-bold mb-0 text-danger" style="font-size:0.7rem;">Monto a Pagar ($) <span class="text-danger">*</span></label>
                                                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm shadow-none fw-bold text-danger border-danger border-opacity-50" id="pagoMontoPagar" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Forma de Pago <span class="text-danger">*</span></label>
                                                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoFormaPago" onchange="window.LC_toggleEgresoBancoForm(this.value)" required>
                                                                <option value="">- Seleccione Forma -</option>
                                                            </select>
                                                        </div>
                                                        
                                                        <!-- Campos Condicionales de Banco -->
                                                        <div class="col-12 d-none" id="pagoDivDetalleBanco">
                                                            <div class="border border-warning border-opacity-25 rounded-2 p-2 bg-warning bg-opacity-10 mb-1 row g-2">
                                                                <div class="col-6">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Op. Bancaria</label>
                                                                    <select class="form-select form-select-sm" id="pagoTipoOp" onchange="LC_toggleChequeFecha(this.value)">
                                                                        <option value="TRANSFERENCIA">Transferencia</option>
                                                                        <option value="DEPOSITO">Depósito</option>
                                                                        <option value="DEBITO">Débito</option>
                                                                        <option value="CHEQUE">Cheque</option>
                                                                    </select>
                                                                </div>
                                                                <div class="col-6">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Nº Referencia</label>
                                                                    <input type="text" class="form-control form-control-sm" id="pagoNumOp" placeholder="Nº doc / Transf">
                                                                </div>
                                                                <!-- Solo para CHEQUE: fecha en que se podrá cobrar (posfechados) -->
                                                                <div class="col-6 d-none" id="pagoWrapFechaCobro">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;"><i class="bi bi-calendar-date me-1"></i>Fecha de cobro</label>
                                                                    <input type="date" class="form-control form-control-sm" id="pagoFechaCobro">
                                                                </div>
                                                                <div class="col-12">
                                                                    <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Banco</label>
                                                                    <select class="form-select form-select-sm" id="pagoBancoId">
                                                                        <option value="">- Opcional -</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="col-12">
                                                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Observaciones / Notas</label>
                                                            <input type="text" class="form-control form-control-sm shadow-none border-secondary-subtle" id="pagoObservaciones" placeholder="Comentario del pago">
                                                        </div>

                                                        <div class="col-12 mt-2">
                                                            <button type="submit" class="btn btn-success btn-sm w-100 py-2 fw-bold shadow-sm border-0" style="background: #198754;" id="pagoBtnRegistrar">
                                                                <i class="bi bi-check-circle me-2"></i>Registrar Pago y Generar Egreso
                                                            </button>
                                                        </div>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                        
                                        <!-- Alerta de Documento Completamente Pagado -->
                                        <div class="alert alert-success border-success border-opacity-25 text-center py-4 shadow-sm mb-0 d-none" id="pagoAlertaPagada">
                                            <i class="bi bi-check-circle-fill fs-2 mb-2 text-success d-block"></i>
                                            <h6 class="fw-bold mb-1 text-success">¡Documento Completamente Pagado!</h6>
                                            <p class="text-muted mb-0" style="font-size: 0.75rem;">El saldo pendiente de esta liquidación es de $0.00.</p>
                                        </div>
                                        
                                        <!-- Alerta para Nuevas Liquidaciones -->
                                        <div class="alert alert-secondary bg-light border-secondary-subtle text-center py-4 shadow-sm mb-0" id="pagoAlertaNueva">
                                            <i class="bi bi-credit-card-2-front fs-2 mb-2 text-muted d-block opacity-50"></i>
                                            <h6 class="fw-bold mb-1 text-secondary">Nuevo Registro</h6>
                                            <p class="text-muted mb-0" style="font-size: 0.75rem;">Guarda la liquidación primero para poder habilitar el registro de pagos internos.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB: RETENCIONES -->
                        <div class="tab-pane fade" id="tab-liq-retenciones" role="tabpanel">
                            <div class="card cmg-table-card border-0 shadow-none">
                                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                                    <div class="d-flex gap-2">
                                        <?php if (!empty($permRetencion['crear'])): ?>
                                        <button type="button" class="btn btn-primary btn-sm px-3" id="btnNuevaRetencionLiq" onclick="window.LC_nuevaRetencionDesdeLiq()" disabled>
                                            <i class="bi bi-plus-circle me-1"></i> Emitir Retención
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ms-auto" id="lc-retenciones-info"></div>
                                </div>

                                <div class="card-body p-0">
                                    <div class="table-responsive" style="max-height: 400px;">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th class="ps-3" style="width: 180px;">Nº Retención</th>
                                                    <th style="width: 120px;">Fecha</th>
                                                    <th class="text-end" style="width: 120px;">Monto</th>
                                                    <th class="text-center" style="width: 120px;">Estado</th>
                                                    <th style="width: 40px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="lc-tbody-retenciones">
                                                <tr>
                                                    <td colspan="5" class="text-center py-4 text-muted">
                                                        <i class="bi bi-file-earmark-text d-block fs-3 mb-2"></i>
                                                        No hay retenciones registradas para esta liquidación
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane fade py-3" id="tab-liq-sri" role="tabpanel">
                            <div class="row g-3">
                                <!-- Estado de autorización -->
                                <div class="col-12">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="fw-bold small text-muted">Estado de autorización:</span>
                                        <span id="liq-sri-badge-estado" class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2">Sin enviar</span>
                                    </div>
                                </div>
                                <!-- Reglas SRI para anulación -->
                                <div class="col-12">
                                    <div class="border rounded-2 bg-warning bg-opacity-10 border-warning border-opacity-25 p-2">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <i class="bi bi-info-circle-fill text-warning"></i>
                                            <span class="fw-bold small text-warning-emphasis">Plazos permitidos para anular una liquidación de compra</span>
                                        </div>
                                        <ul class="mb-0 ps-3 small text-muted" style="line-height:1.6;">
                                            <li><strong>Tiempo límite:</strong> Hasta el día <strong>7 del mes siguiente</strong> a la fecha de emisión del documento.</li>
                                            <li><strong>Excepciones:</strong> Si el día 7 cae en fin de semana o feriado, el plazo se extiende al siguiente día hábil.</li>
                                        </ul>
                                        <?php // Anulación en el SRI desde el botón Anular: lo llena public/js/anulacion-sri.js ?>
                                        <div id="liq-sri-aviso-anular-directo" class="small mt-2 pt-2 border-top border-warning border-opacity-25 d-none"></div>
                                    </div>
                                </div>
                                <!-- Columna izquierda -->
                                <div class="col-md-6">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-building me-1"></i>Tipo de Ambiente</label>
                                            <input type="text" id="liq-sri-ambiente" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-broadcast me-1"></i>Tipo de Emisión</label>
                                            <input type="text" id="liq-sri-tipo-emision" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-receipt me-1"></i>Número de Documento</label>
                                            <input type="text" id="liq-sri-numero-documento" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="000-000-000000000" value="">
                                        </div>
                                        <div class="col-12">
                                            <label class="small fw-bold text-muted mb-1"><i class="bi bi-hash me-1"></i>Número de Autorización</label>
                                            <input type="text" id="liq-sri-numero-autorizacion" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="- pendiente -" value="">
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
                                                <input type="text" id="liq-sri-tipo-documento" class="form-control form-control-sm bg-light" readonly value="Liquidación de Compra">
                                            </div>
                                            <div class="col-6">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-calendar-check me-1"></i>Fecha de Autorización</label>
                                                <input type="text" id="liq-sri-fecha-autorizacion" class="form-control form-control-sm bg-light" readonly placeholder="- pendiente -" value="">
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-key me-1"></i>Clave de Acceso</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="liq-sri-clave-acceso" class="form-control form-control-sm font-monospace bg-light" readonly placeholder="- sin clave de acceso -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="liqCopiarCampoSri('liq-sri-clave-acceso')" title="Copiar clave de acceso">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-person-vcard me-1"></i>Número de Identificación</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="liq-sri-identificacion-proveedor" class="form-control form-control-sm bg-light" readonly placeholder="- sin identificación -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="liqCopiarCampoSri('liq-sri-identificacion-proveedor')" title="Copiar identificación">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="small fw-bold text-muted mb-1"><i class="bi bi-envelope me-1"></i>Correo del Proveedor</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="liq-sri-correo-proveedor" class="form-control form-control-sm bg-light" readonly placeholder="- sin correo -" value="">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" onclick="liqCopiarCampoSri('liq-sri-correo-proveedor')" title="Copiar correo">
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
                                            <tbody id="liq-sri-tbody-historial">
                                                <tr>
                                                    <td colspan="4" class="text-center py-3 text-muted">Sin historial de envíos.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <!-- Solicitudes de anulación enviadas al SRI desde el botón Anular -->
                                <div class="col-12 d-none" id="liq-sri-anulaciones-wrap">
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
                                            <tbody id="liq-sri-tbody-anulaciones"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="modal-footer justify-content-between bg-light border-top p-2 px-3">
                        <div>
                            <?php if (!empty($perm['eliminar'])): ?>
                            <button type="button" id="btnEliminarLiq" class="btn btn-outline-danger btn-sm px-3 d-none" onclick="window.LC_eliminar()">
                                <i class="bi bi-trash3 me-1"></i> Eliminar
                            </button>
                            <?php endif; ?>
                        </div>
                        <div>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-x me-1"></i>Cerrar</button>
                            <button type="button" class="btn btn-primary px-4 btn-sm shadow-sm" id="btnGuardarLiq" onclick="window.LC_guardar()">
                                <i class="bi bi-check2-circle me-1"></i> Guardar
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Incluir el Modal de Proveedor Reutilizable -->
<?php include __DIR__ . '/../proveedores/modal_proveedor.php'; ?>

<?php
// Modal de Retención en Compras (pestaña Retenciones): el mismo del módulo de
// Retenciones, con SUS permisos, series y preferencias. Va en un scope propio para
// que sus variables ($perm, $puntos, $p…) no pisen las de esta vista.
if (!empty($permRetencion['ver'])) {
    (static function (array $perm, array $puntos, array $sustentos): void {
        $rutaModulo = 'modulos/retenciones_compras';
        include MVC_APP . '/views/modulos/retenciones_compras/modal_retencion.php';
    })($permRetencion, $puntosRetencion ?? [], $sustentos ?? []);
}
?>

<?php require MVC_APP . '/views/partials/iva_modos_punto.php'; ?>
<script>
    // Definir constantes del sistema ANTES de cargar los archivos JS
    window.BASE_URL  = '<?= $base ?>';
    window.B_URL     = window.BASE_URL;
    window.R_MODULO  = '<?= $rutaModulo ?>';
    // Anchos de Código / Descripción / Adicional del detalle elegidos por el usuario
    // (CMG_detalleColumnas, mismo componente que Factura de Venta).
    window.LC_DET_ANCHOS = <?= json_encode((object) \App\Helpers\PreferenciasHelper::getAnchosDetalle($vistaConfig ?? [])) ?>;
    window.ID_EMPRESA = <?= (int)($_SESSION['id_empresa'] ?? 0) ?>;
    window.ID_USUARIO = <?= (int)($_SESSION['id_usuario'] ?? 0) ?>;
    // Estado inicial de ordenamiento (desde la preferencia persistida en el servidor)
    window.LC_ordenCol = '<?= $ordenCol ?>';
    window.LC_ordenDir = '<?= $ordenDir ?>';
    // Solo el superadministrador restaura liquidaciones eliminadas (aviso de números omitidos).
    window.LC_ES_SUPERADMIN = <?= ((int) ($_SESSION['nivel'] ?? 1) === 3) ? 'true' : 'false' ?>;
    // El modal de retención (pestaña Retenciones) usa la misma bandera para su aviso de números omitidos.
    window.RET_ES_SUPERADMIN = window.LC_ES_SUPERADMIN;


    // Configuración de facturación de la empresa (empresa_establecimiento): los
    // mismos decimales y el mismo modo de cálculo del IVA que aplica el service al
    // guardar. Sin esto la pantalla calculaba con 2 decimales y siempre línea a
    // línea, así que en una empresa con otra configuración lo que se veía no era lo
    // que se guardaba.
    window.LC_EMPRESA_CONFIG = {
        decimales_precio:   <?= (int) ($empresa['decimales_precio']   ?? 2) ?>,
        decimales_cantidad: <?= (int) ($empresa['decimales_cantidad'] ?? 2) ?>,
        calculo_iva:        '<?= ($empresa['calculo_iva_facturacion'] ?? 'linea_linea') === 'subtotal' ? 'subtotal' : 'linea_linea' ?>'
    };

    // Campo normativo del SRI en la información adicional (Res. NAC-DGERCGC26-00000027):
    // el RUC del proveedor del sistema de facturación, global para toda la instalación
    // (/config/sri-proveedor). El servidor lo agrega y lo fuerza al guardar; la pantalla
    // solo lo muestra como una fila fija que no se edita ni se elimina. Vacío = sin
    // configurar, y entonces no se muestra nada.
    window.LC_RUC_PROVEEDOR_SRI       = <?= json_encode(\App\Helpers\SriProveedorHelper::rucProveedor()) ?>;
    window.LC_CAMPO_RUC_PROVEEDOR_SRI = <?= json_encode(\App\Helpers\SriProveedorHelper::CAMPO_NOMBRE) ?>;

    // Pasar catálogos a JS
    window.TARIFAS_IVA = <?= json_encode($tarifasIva ?? []) ?>;
    window.FORMAS_PAGO_SRI = <?= json_encode($formasPago ?? []) ?>;
    window.STAR_PAGO_HTML = `<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('liquidacion-compra', 'liq-pago-fav', 'liq_pago_fav') ?>`;

    console.log('Liquidación Compra - Configuración:', {
        B_URL,
        R_MODULO
    });
    console.log('Catálogos cargados:', {
        TARIFAS_IVA: window.TARIFAS_IVA.length,
        FORMAS_PAGO: window.FORMAS_PAGO_SRI.length
    });
</script>

<!-- Scripts -->
<script src="<?= $base ?>/js/modulos/asiento_contable_tab.js?v=<?= asset_ver('/js/modulos/asiento_contable_tab.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/proveedores_modal.js?v=<?= asset_ver('/js/modulos/proveedores_modal.js') ?>"></script>
<script src="<?= $base ?>/js/components/detalle_columnas.js?v=<?= asset_ver('/js/components/detalle_columnas.js') ?>"></script>
<script src="<?= $base ?>/js/anulacion-sri.js?v=<?= asset_ver('/js/anulacion-sri.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/liquidacion_compra.js?v=<?= asset_ver('/js/modulos/liquidacion_compra.js') ?>"></script>
<?php if (!empty($permRetencion['ver'])): ?>
<script src="<?= $base ?>/js/modulos/retenciones_compras.js?v=<?= asset_ver('/js/modulos/retenciones_compras.js') ?>"></script>
<?php endif; ?>