<?php

/** @var string $titulo */
// Columna y filtro Proyecto: solo si la empresa tiene proyectos activos (también lo usa _fila.php).
$conProyecto = !empty($proyectos);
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
/** @var array $establecimientos */
/** @var array $puntos */
/** @var array $formasCobro */
/** @var array $conceptos */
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

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<style>
    .ing-header {
        flex-shrink: 0;
    }

    .ingreso-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .ingreso-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .ingreso-row {
        cursor: pointer;
    }

    .ingreso-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }

    /* Fila del ingreso recién guardado (nuevo o editado): se resalta un momento para que
       se vea en el listado qué registro cambió. */
    @keyframes ing-fila-guardada {
        from { background-color: rgba(25, 135, 84, .22); }
        to   { background-color: transparent; }
    }

    .ingreso-row.fila-guardada > td {
        animation: ing-fila-guardada 3s ease-out;
    }

    .table-detalle th {
        font-size: 0.75rem;
        text-transform: uppercase;
        background-color: #f8f9fa;
        padding: 6px 8px !important;
    }

    .table-detalle td {
        padding: 4px 8px !important;
        vertical-align: middle;
    }

    .input-numeric {
        text-align: right;
        font-family: monospace;
    }

    .total-big {
        font-size: 1.05rem;
        font-weight: 800;
        color: var(--bs-primary);
    }

    .dropdown-predictivo {
        z-index: 2000 !important;
    }
    .input-detalle {
        border: none;
        background: transparent;
        font-size: 0.85rem;
        padding: 4px 8px;
        box-shadow: none !important;
    }
    .input-detalle:focus {
        background: #fff;
        box-shadow: inset 0 0 0 1px #0d6efd !important;
        outline: none;
    }
    .row-detalle:hover {
        background-color: rgba(13, 110, 253, 0.03);
    }
    .remove-row {
        color: #dc3545;
        cursor: pointer;
        opacity: 0.6;
        transition: opacity 0.2s;
    }
    .row-detalle:hover .remove-row {
        opacity: 1;
    }
</style>

<div class="ing-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-1 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="abrirModalIngreso()">
            <i class="bi bi-plus-lg me-1"></i> Nuevo
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre TODAS las columnas (sin sugerencias) + botón
            // "Filtros" que abre un modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de IngresoRepository::getListado().
            $opcionesSerie = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesConcepto = array_map(fn($c) => ['v' => (string) $c['id'], 'l' => $c['nombre']], $conceptos ?? []);
            $opcionesFormaCobro = array_map(fn($f) => ['v' => (string) $f['id'], 'l' => $f['nombre']], $formasCobro ?? []);
            $opcionesUsuario = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            // Dos pestañas: "Ingreso" (filtros por campo de la cabecera) y "Detalles"
            // (solo la búsqueda libre dentro de los ingresos, ver `busquedaDetalle` abajo;
            // sin filtros por campo).
            $tI = 'Ingreso';
            // Orden pensado en filas de 12 columnas:
            //   Documento: [Fecha de emisión 6][Estado 3][Tipo 3]
            //              [Serie 3][Nº ingreso 3][Secuencial 2][Monto 4]
            //              [Concepto 4][Asiento 4][Usuario 4]
            //   Tercero:   [Recibo de 3][Cliente 3][RUC 3][Observaciones 3]
            $filtrosIngresos = [
                // ── Pestaña Ingreso · Documento ──
                ['tab' => $tI, 'key' => 'fecha',       'label' => 'Fecha de emisión',   'icon' => 'bi-calendar-event',  'type' => 'date_range',   'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tI, 'key' => 'estado',      'label' => 'Estado',             'icon' => 'bi-flag',            'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'registrado', 'l' => 'Registrado'],
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                ['tab' => $tI, 'key' => 'tipo',        'label' => 'Tipo de ingreso',    'icon' => 'bi-tag',             'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'FACTURA_VENTA',     'l' => 'Factura de venta'],
                    ['v' => 'RECIBO_VENTA',      'l' => 'Recibo de venta'],
                    ['v' => 'FACTURA_REEMBOLSO', 'l' => 'Factura de reembolso'],
                    ['v' => 'ANTICIPO_CLIENTE',  'l' => 'Anticipo de cliente'],
                    ['v' => 'GENERAL',           'l' => 'General / otros conceptos'],
                ]],
                ['tab' => $tI, 'key' => 'serie',       'label' => 'Serie',              'icon' => 'bi-upc-scan',        'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tI, 'key' => 'numero',      'label' => 'Nº ingreso',         'icon' => 'bi-hash',            'type' => 'text',         'grupo' => 'Documento', 'col' => 3, 'placeholder' => '001-001-000000123'],
                ['tab' => $tI, 'key' => 'secuencial',  'label' => 'Secuencial',         'icon' => 'bi-123',             'type' => 'text',         'grupo' => 'Documento', 'col' => 2, 'placeholder' => 'Sin ceros'],
                ['tab' => $tI, 'key' => 'monto',       'label' => 'Monto',              'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Documento', 'col' => 4],
                ['tab' => $tI, 'key' => 'id_concepto', 'label' => 'Concepto de ingreso','icon' => 'bi-bookmark',        'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesConcepto],
                ['tab' => $tI, 'key' => 'asiento',     'label' => 'Asiento contable',   'icon' => 'bi-journal-check',   'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'si', 'l' => 'Con asiento'],
                    ['v' => 'no', 'l' => 'Sin asiento'],
                ]],
                ['tab' => $tI, 'key' => 'usuario',     'label' => 'Usuario que registró','icon' => 'bi-person-gear',    'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesUsuario],
                // ── Pestaña Ingreso · Tercero ──
                ['tab' => $tI, 'key' => 'recibo_de',   'label' => 'Recibo de',          'icon' => 'bi-person-badge',    'type' => 'text',         'grupo' => 'Tercero', 'col' => 3],
                ['tab' => $tI, 'key' => 'cliente',     'label' => 'Cliente',            'icon' => 'bi-person',          'type' => 'text',         'grupo' => 'Tercero', 'col' => 3],
                ['tab' => $tI, 'key' => 'ruc',         'label' => 'RUC / Cédula',       'icon' => 'bi-card-text',       'type' => 'text',         'grupo' => 'Tercero', 'col' => 3],
                ['tab' => $tI, 'key' => 'observaciones','label' => 'Observaciones',     'icon' => 'bi-chat-left-text',  'type' => 'text',         'grupo' => 'Tercero', 'col' => 3],
                // Cheque (columna "Cheque" del listado)
                ['tab' => $tI, 'key' => 'cheque',      'label' => 'Nº de cheque',       'icon' => 'bi-credit-card-2-front', 'type' => 'text',     'grupo' => 'Cheque', 'col' => 3, 'placeholder' => '001234'],
                ['tab' => $tI, 'key' => 'banco',       'label' => 'Banco donde se deposita', 'icon' => 'bi-bank',       'type' => 'text',         'grupo' => 'Cheque', 'col' => 3, 'placeholder' => 'Pichincha'],
            ];
            if ($conProyecto) {
                // Todos los proyectos de la empresa (también cerrados): un ingreso viejo puede ser de uno ya terminado.
                $filtrosIngresos[] = ['tab' => $tI, 'key' => 'id_proyecto', 'label' => 'Proyecto', 'icon' => 'bi-kanban', 'type' => 'select', 'grupo' => 'Proyecto', 'col' => 6,
                    'options' => array_map(fn($p) => ['v' => (string) $p['id'], 'l' => $p['nombre'] . ($p['estado'] !== 'activo' ? ' (cerrado)' : '')], $proyectosFiltro ?? [])];
            }
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorING"></div>
            <input type="hidden" id="buscarIngreso" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/ingresos') ?>,
                        containerId: 'fmBuscadorING',
                        hiddenInputId: 'buscarIngreso',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de ingresos',
                        inputWidth: 420,
                        extraId: 'fmExtraING',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de los ingresos (líneas cobradas y
                        // formas de cobro). Cada coincidencia dice a qué ingreso pertenece.
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de los ingresos',
                            placeholder: 'Nº de factura o recibo, descripción, cuenta, forma de cobro, referencia, cheque, monto...',
                            columns: [
                                { key: 'origen',         label: 'Tipo' },
                                { key: 'tipo',           label: 'Detalle' },
                                { key: 'referencia',     label: 'Nº / Referencia', class: 'font-monospace' },
                                { key: 'descripcion',    label: 'Descripción' },
                                { key: 'monto',          label: 'Monto', align: 'end' },
                                { key: 'numero_ingreso', label: 'Ingreso', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',          label: 'Fecha' },
                                { key: 'tercero',        label: 'Recibo de' },
                                { key: 'estado',         label: 'Estado' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero_ingreso }),
                            onOpen: (row, fm) => { fm.hide(); setTimeout(() => abrirModalIngresoVer(row.id_ingreso), 350); },
                        },
                        fields: <?= json_encode($filtrosIngresos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyIngresos',   // se atenúa mientras se busca
                        onApply: () => window.ING_fetchSearch && window.ING_fetchSearch(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraING" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero_ingreso' => 'Nº Ingreso',
                    'fecha_emision'  => 'Fecha',
                    'tipo_ingreso'   => 'Tipo',
                    'recibo_de'      => 'Recibo de',
                    'cheques'        => 'Cheque',
                    'observaciones'  => 'Observaciones',
                    ...($conProyecto ? ['proyecto' => 'Proyecto'] : []),
                    'monto_total'    => 'Monto',
                    'estado'         => 'Estado',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>" class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>" class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="window.ING_cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="window.ING_cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="ingreso-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero_ingreso" data-col="numero_ingreso">
                            Nº Ingreso <i class="bi <?= $ordenCol === 'numero_ingreso' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="fecha_emision" data-col="fecha_emision">
                            Fecha <i class="bi <?= $ordenCol === 'fecha_emision' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="tipo_ingreso" data-col="tipo_ingreso">
                            Tipo <i class="bi <?= $ordenCol === 'tipo_ingreso' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="recibo_de" data-col="recibo_de">
                            Recibo de <i class="bi <?= $ordenCol === 'recibo_de' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <?php // Sin orden: un ingreso puede tener varios cheques. Se busca con cheque: / banco: o con el número en el buscador. ?>
                        <th data-col="cheques" title="Número de los cheques recibidos y banco donde se depositan (el de la forma de cobro)">Cheque</th>
                        <th class="sortable-header" role="button" data-sort="observaciones" data-col="observaciones">
                            Observaciones <i class="bi <?= $ordenCol === 'observaciones' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <?php if ($conProyecto): ?>
                        <th class="sortable-header" role="button" data-sort="proyecto" data-col="proyecto">
                            Proyecto <i class="bi <?= $ordenCol === 'proyecto' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <?php endif; ?>
                        <th class="sortable-header text-end" role="button" data-sort="monto_total" data-col="monto_total">
                            Monto <i class="bi <?= $ordenCol === 'monto_total' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="text-center pe-3 sortable-header" role="button" data-sort="estado" data-col="estado">
                            Estado <i class="bi <?= $ordenCol === 'estado' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="tbodyIngresos">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $conProyecto ? 9 : 8 ?>" class="text-center py-5 text-muted"><i class="bi bi-wallet2 fs-3 d-block mb-2"></i>No se encontraron registros.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php include __DIR__ . '/_fila.php'; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Principal Nuevo / Ver Ingreso -->
<div class="modal fade" id="modalNuevoIngreso" data-bs-backdrop="static" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 cmg-favoritos-card" data-modulo="ingresos">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold">
                    <i id="modalIngresoIcono" class="bi bi-wallet2 text-primary me-2"></i>
                    <span id="modalIngresoTitulo">Registrar Nuevo Ingreso</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Barra de Acciones Superior -->
                <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                    <?php
                        // Atajos "crear X": solo si el usuario puede crear en ese módulo (ver IngresosController::index).
                        $atajos = $permAtajos ?? [];
                        $atajoCatalogos = !empty($atajos['forma_pago']) || !empty($atajos['opcion']);
                    ?>
                    <?php if (!empty($atajos['forma_pago'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearFormaPago()" title="Crear Forma de Pago">
                        <i class="bi bi-credit-card fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <?php if (!empty($atajos['opcion'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearOpcionIngreso()" title="Crear Opción de Ingreso">
                        <i class="bi bi-tags fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <?php if ($atajoCatalogos && !empty($atajos['cliente'])): ?>
                    <div class="vr mx-1"></div>
                    <?php endif; ?>
                    <?php if (!empty($atajos['cliente'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.abrirModalClienteCrear()" title="Registrar nuevo cliente">
                        <i class="bi bi-person-plus fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-danger btn-sm px-2 d-none" id="btnPdfIngreso" onclick="abrirPdfIngreso()" title="Generar PDF del comprobante">
                        <i class="bi bi-file-earmark-pdf fs-6"></i>
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm px-2 d-none" id="btnExcelIngreso" onclick="exportarExcelIngreso()" title="Exportar Excel">
                        <i class="bi bi-file-earmark-excel fs-6"></i>
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm px-2 d-none" id="btnCorreoIngreso" onclick="enviarCorreoIngreso()" title="Enviar comprobante por correo">
                        <i class="bi bi-envelope fs-6"></i>
                    </button>
                    <!-- Conceptos de ingreso (derecha): los relacionados con un módulo van como botón; el resto en un selector -->
                    <?php
                        // Botones ligados a un tipo de documento (Factura de venta/Recibo de venta/Factura
                        // reembolso): solo se muestran si hay algún documento pendiente de ese tipo en la
                        // empresa. Se dibujan igual, ocultos (d-none), para que el modal los muestre o los
                        // esconda al abrir un ingreso nuevo (ingActualizarBotonesPendientes). Los demás
                        // botones (p. ej. Anticipo Cliente, sin búsqueda de documentos) siempre se muestran.
                        $comportamientosDocDriven = ['FACTURA_VENTA', 'RECIBO_VENTA', 'FACTURA_REEMBOLSO'];
                        $conPendientes = $comportamientosConPendientes ?? [];
                        $conceptosBoton  = array_values(array_filter($conceptos, fn($c) => ($c['comportamiento'] ?? 'GENERAL') !== 'GENERAL'));
                        $conceptosSelect = array_values(array_filter($conceptos, fn($c) => ($c['comportamiento'] ?? 'GENERAL') === 'GENERAL'));
                    ?>
                    <div id="concepto-btns-group" class="ms-auto d-flex gap-1 align-items-center flex-wrap">
                        <div class="vr mx-1"></div>
<?php foreach ($conceptosBoton as $c): ?>
                        <button type="button"
                                class="btn btn-sm btn-outline-secondary concepto-ingreso-btn<?= in_array($c['comportamiento'] ?? '', $comportamientosDocDriven, true) && !in_array($c['comportamiento'], $conPendientes, true) ? ' d-none' : '' ?>"
                                data-id="<?= $c['id'] ?>"
                                data-comportamiento="<?= htmlspecialchars($c['comportamiento'] ?? 'GENERAL') ?>">
                            <?= htmlspecialchars($c['nombre']) ?>
                        </button>
                        <?php endforeach; ?>
                        <select id="m-select-concepto-general" class="form-select form-select-sm" style="width:auto;max-width:220px;"
                                onchange="seleccionarConceptoGeneralIngreso(this.value)"
                                title="Otros conceptos (sin relación con módulos)">
                            <option value="">Otro concepto…</option>
                            <?php foreach ($conceptosSelect as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Aviso de solo lectura (periodo contable cerrado): lo muestra abrirModalIngresoVer() -->
                <div id="ing-bloqueo-aviso" class="alert alert-warning small rounded-0 border-0 border-bottom mb-0 py-2 px-3 d-none" role="alert">
                    <i class="bi bi-lock-fill me-1"></i><span id="ing-bloqueo-aviso-texto"></span>
                </div>

                <!-- Pestañas Principales del Modal -->
                <div class="d-flex align-items-center bg-light px-3 pt-2">
                    <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsModalIngreso" role="tablist">
                        <li class="nav-item"><a class="nav-link active py-2 small fw-bold" id="tab-ingreso-gen-btn" data-bs-toggle="tab" href="#m-tab-general" data-bs-target="#m-tab-general" role="tab"><i class="bi bi-card-text me-1"></i> General</a></li>
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                        <li class="nav-item" id="tab-ingreso-cnt-li"><a class="nav-link py-2 small fw-bold" id="tab-ingreso-cnt-btn" data-bs-toggle="tab" href="#m-tab-contable" data-bs-target="#m-tab-contable" role="tab"><i class="bi bi-calculator me-1"></i> Asiento contable</a></li>
                        <?php endif; ?>
                        <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                        <?= \App\Helpers\InformacionRegistro::boton('ing', 'py-2 small fw-bold') ?>
                    </ul>
                    <div class="ms-auto pb-1">
                        <?php
                        // La pestaña del asiento solo es configurable si el usuario la ve.
                        $pestanasConfig = \App\Helpers\AsientoPestana::puedeVer()
                            ? ['m-tab-contable' => 'Asiento contable']
                            : [];
                        $pestanasConfig += \App\Helpers\InformacionRegistro::pestanaConfigurable('ing');
                        echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfig, $vistaConfig ?? [], 'ingresos');
                        ?>
                    </div>
                </div>
                <div class="border-bottom bg-light mb-0"></div>

                <form id="formIngresoModal">
                    <input type="hidden" name="id" id="m-input-id" value="">

                    <div class="tab-content border-top">
                        <!-- PESTAÑA 1: GENERAL -->
                        <div class="tab-pane fade show active" id="m-tab-general" role="tabpanel">

                            <!-- Cabecera Principal -->
                            <?php if (!empty($proyectos)): ?>
                            <style>
                                /* Con proyectos activos, el selector Proyecto entra en la misma fila: los
                                   campos cortos pasan a ancho fijo y el buscador y Proyecto se reparten el resto. */
                                @media (min-width: 768px) {
                                    .cab-con-proyecto > .cab-fijo { flex: 0 0 auto; width: var(--w); }
                                    .cab-con-proyecto > .cab-flex { flex: var(--g, 1) 1 0; width: auto; min-width: 0; }
                                }
                            </style>
                            <?php endif; ?>
                            <div class="p-3 bg-white border-bottom">
                                <div class="row g-3<?= !empty($proyectos) ? ' cab-con-proyecto' : '' ?>">

                                    <!-- Fila: Fecha, Serie, Secuencial, Recibo de y Proyecto -->
                                    <div class="col-md-2 cab-fijo" style="--w:135px">
                                        <label class="form-label small fw-bold">Fecha de Emisión</label>
                                        <input type="date" name="fecha_emision" id="m-input-fecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-md-2 cab-fijo" style="--w:120px">
                                        <label class="form-label small fw-bold d-flex align-items-center">Serie <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('ingresos', 'm-select-punto', 'id_punto_emision') ?></label>
                                        <select name="id_punto_emision" id="m-select-punto" class="form-select form-select-sm" onchange="syncIngresoSecuencial(this.value)" required>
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
                                        <input type="hidden" name="establecimiento" id="m-txt-establecimiento">
                                        <input type="hidden" name="punto_emision" id="m-txt-punto">
                                    </div>
                                    <div class="col-md-2 cab-fijo" style="--w:120px">
                                        <label class="form-label small fw-bold">Secuencial</label>
                                        <input type="text" name="secuencial" id="m-input-secuencial" class="form-control form-control-sm bg-light" readonly>
                                    </div>
                                    <!-- Recibo de -->
                                    <div class="col-md-6 cab-flex" style="--g:3">
                                        <label class="form-label small fw-bold">
                                            <i class="bi bi-person-badge text-primary me-1"></i> Recibo de <span class="text-danger">*</span>
                                        </label>
                                        <div class="position-relative">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-white"><i class="bi bi-person"></i></span>
                                                <input type="text" id="m-recibo-de-input" class="form-control fw-medium" maxlength="300"
                                                       placeholder="Nombre del cliente o de quien se ha recibido el ingreso..." autocomplete="off" required>
                                                <input type="hidden" name="recibo_de" id="m-input-recibo-de">
                                                <input type="hidden" name="id_recibo_cliente" id="m-input-id-recibo-cliente">
                                            </div>
                                            <div id="m-dropdown-recibo-de" class="list-group shadow dropdown-predictivo position-absolute d-none w-100" style="max-height:200px; overflow-y:auto; z-index:2100;"></div>
                                        </div>
                                    </div>

                                    <?php if (!empty($proyectos)): // solo si la empresa tiene proyectos activos ?>
                                    <!-- Proyecto del ingreso: al generar el asiento se copia a todas sus líneas -->
                                    <div class="col-md-4 cab-flex" style="--g:2">
                                        <label class="form-label small fw-bold d-flex align-items-center" for="m-select-proyecto">Proyecto <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('ingresos', 'm-select-proyecto', 'id_proyecto_default') ?></label>
                                        <select name="id_proyecto" id="m-select-proyecto" class="form-select form-select-sm">
                                            <option value="">— Sin proyecto —</option>
                                            <?php foreach ($proyectos as $pr): ?>
                                                <option value="<?= (int) $pr['id'] ?>"><?= htmlspecialchars($pr['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php endif; ?>
                                    <!-- Select oculto: fuente de verdad del concepto seleccionado -->
                                    <select name="id_ingreso_concepto" id="m-select-concepto" class="d-none" onchange="manejarCambioConceptoIngreso(this)">
                                        <option value="" data-comportamiento="GENERAL"></option>
                                        <?php foreach ($conceptos as $c): ?>
                                            <option value="<?= $c['id'] ?>" data-comportamiento="<?= htmlspecialchars($c['comportamiento'] ?? 'GENERAL') ?>"
                                                    data-cuenta-id="<?= (int)($c['cuenta_id'] ?? 0) ?>"
                                                    data-cuenta-codigo="<?= htmlspecialchars($c['cuenta_codigo'] ?? '') ?>"
                                                    data-cuenta-nombre="<?= htmlspecialchars($c['cuenta_nombre'] ?? '') ?>">
                                                <?= htmlspecialchars($c['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="hidden" name="tipo_ingreso" id="m-input-tipo-ingreso" value="GENERAL">

                                    <input type="hidden" name="id_cliente" id="m-input-id-cliente">
                                </div>
                            </div>

                            <!-- Sub-Tabs Internos (Mantener Estructura de Detalle vs Cobros) -->
                            <div class="d-flex align-items-center bg-light px-3 pt-2 border-bottom">
                                <ul class="nav nav-tabs nav-tabs-sm border-bottom-0 flex-grow-1" role="tablist" style="font-size: 0.8rem;">
                                    <li class="nav-item">
                                        <a class="nav-link active py-1 px-3 fw-bold" data-bs-toggle="tab" href="#subtab-detalles" role="tab"><i class="bi bi-list-ul me-1"></i> Detalle / Documentos</a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link py-1 px-3 fw-bold" data-bs-toggle="tab" href="#subtab-cobros" role="tab"><i class="bi bi-cash-coin me-1"></i> Formas de Cobro</a>
                                    </li>
                                </ul>
                            </div>

                            <div class="tab-content bg-white">
                                <!-- SUB-TAB DETALLES -->
                                <div class="tab-pane fade show active pt-1 px-3 pb-3" id="subtab-detalles" role="tabpanel">

                                    <!-- Tabla para FACTURAS PENDIENTES -->
                                    <div id="m-block-facturas">
                                        <span id="m-lbl-status-pend" class="badge bg-light text-muted border d-none mb-1">Cargando...</span>
                                        <div class="table-responsive border rounded mb-3" style="max-height: 220px;">
                                            <table class="table table-sm table-detalle mb-0">
                                                <thead class="table-light sticky-top">
                                                    <tr>
                                                        <th style="width: 40px;"></th>
                                                        <th>Documento</th>
                                                        <th style="min-width:120px;">Cliente</th>
                                                        <th>Fecha</th>
                                                        <th class="text-end">Total</th>
                                                        <th class="text-end text-nowrap" style="width: 130px;">Monto cobrado</th>
                                                        <th style="width: 36px;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="m-tbody-docs-pendientes">
                                                    <tr>
                                                        <td colspan="6" class="text-center text-muted py-3 small">Use el buscador para añadir documentos pendientes de uno o más clientes.</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- Tabla para OTROS CONCEPTOS (Manual) -->
                                    <div id="m-block-otros" class="mt-2">
                                        <h6 class="small fw-bold mb-2 text-secondary"><i class="bi bi-plus-circle-dotted me-1"></i>Otros conceptos <span class="fw-normal text-muted">(sin documento — pueden combinarse con los de arriba)</span></h6>
                                        <div class="border rounded-3 overflow-hidden bg-white shadow-sm mt-2">
                                            <div class="table-responsive" style="max-height: 220px;">
                                                <table class="table table-sm table-detalle mb-0 text-nowrap align-middle">
                                                    <thead class="table-light border-bottom">
                                                        <tr>
                                                            <th class="ps-3 py-2 small fw-bold text-muted" style="width: 45%;">Descripción / Concepto</th>
                                                            <th class="py-2 small fw-bold text-muted" style="width: 35%;">Cuenta contable</th>
                                                            <th class="py-2 small fw-bold text-muted text-end pe-4" style="width: 15%;">Monto</th>
                                                            <th style="width: 40px;"></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="m-tbody-otros-manual">
                                                        <!-- Filas editables dinámicas -->
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="agregarFilaManualIngreso()">
                                                    <i class="bi bi-plus-circle me-1"></i> Agregar línea
                                                </button>
                                                <div class="small fw-bold text-muted pe-3">
                                                    Items: <span id="m-man-count-items">0</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Dropdown compartido del buscador de cuentas por línea -->
                                    <div id="m-cuenta-drop" class="list-group shadow position-fixed d-none" style="z-index:2200; max-height:200px; overflow-y:auto; width:320px;"></div>

                                    <!-- Sección Observaciones Generales -->
                                    <div class="mt-3 d-flex align-items-center gap-2">
                                        <label class="form-label small fw-bold mb-0 text-nowrap" for="m-input-observaciones">Observaciones Generales</label>
                                        <input type="text" name="observaciones" id="m-input-observaciones" class="form-control form-control-sm" placeholder="Escriba anotaciones adicionales aquí...">
                                    </div>
                                </div>

                                <!-- SUB-TAB COBROS -->
                                <div class="tab-pane fade pt-1 px-3 pb-3" id="subtab-cobros" role="tabpanel">
                                    <div class="alert alert-light border p-2 small mb-3 d-flex align-items-center justify-content-between">
                                        <span>Total a liquidar:</span>
                                        <span class="fw-bold fs-5 text-dark" id="m-sumary-total-doc">$0.00</span>
                                    </div>

                                    <div class="mb-2 bg-light p-2 rounded border">
                                        <div class="d-flex flex-wrap align-items-start gap-2">
                                            <div style="width:210px;">
                                                <label class="form-label small fw-bold d-flex align-items-center">Forma de Cobro <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('ingresos', 'm-add-cobro-forma', 'id_forma_cobro_default') ?></label>
                                                <select id="m-add-cobro-forma" class="form-select form-select-sm">
                                                    <option value="">-- Seleccione --</option>
                                                    <?php foreach ($formasCobro as $fc):
                                                        $esAnt = !empty($fc['es_anticipo']);
                                                        // "Mostrar saldo" de Formas de Cobro y Pago: desmarcado, el saldo no viaja ni en la etiqueta ni en data-saldo.
                                                        $muestraSaldo = !empty($fc['mostrar_saldo']);
                                                        $conSaldo = $muestraSaldo && !$esAnt;
                                                        $lblSaldo = $conSaldo ? ' — $' . number_format((float)($fc['saldo'] ?? 0), 2) : '';
                                                    ?>
                                                        <option value="<?= $fc['id'] ?>"
                                                                data-tipo="<?= htmlspecialchars($fc['tipo'] ?? '') ?>"
                                                                data-anticipo="<?= $esAnt ? '1' : '0' ?>"
                                                                data-nombre="<?= htmlspecialchars($fc['nombre']) ?>"
                                                                data-mostrar-saldo="<?= $muestraSaldo ? '1' : '0' ?>"
                                                                data-saldo="<?= $conSaldo ? number_format((float)($fc['saldo'] ?? 0), 2, '.', '') : '' ?>"><?= htmlspecialchars($fc['nombre']) . $lblSaldo ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div id="wrapper-banco-extra" class="d-none" style="width:150px;">
                                                <label class="form-label small fw-bold d-flex align-items-center">Operación Bancaria <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('ingresos', 'm-add-cobro-tipo-banco', 'tipo_operacion_bancaria_default') ?></label>
                                                <select id="m-add-cobro-tipo-banco" class="form-select form-select-sm bg-warning bg-opacity-10">
                                                    <option value="DEPOSITO">Depósito</option>
                                                    <option value="TRANSFERENCIA" selected>Transferencia</option>
                                                    <option value="CHEQUE">Cheque</option>
                                                </select>
                                            </div>
                                            <div class="div-cheque-fields d-none" style="width:130px;">
                                                <label class="form-label small fw-bold text-primary"><i class="bi bi-card-checklist me-1"></i>N° Cheque</label>
                                                <input type="text" id="m-add-cobro-num-cheque" class="form-control form-control-sm border-primary" maxlength="50" placeholder="000123">
                                            </div>
                                            <div class="div-cheque-fields d-none" style="width:140px;">
                                                <label class="form-label small fw-bold text-primary"><i class="bi bi-calendar-date me-1"></i>Fecha Cobro</label>
                                                <input type="date" id="m-add-cobro-fecha-cheque" class="form-control form-control-sm border-primary" max="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                                            </div>
                                            <div style="width:110px;">
                                                <label class="form-label small fw-bold">Monto</label>
                                                <input type="number" id="m-add-cobro-monto" class="form-control form-control-sm input-numeric fw-bold" step="0.01" min="0" value="0.00">
                                            </div>
                                            <div style="flex:1 1 auto; min-width:160px;">
                                                <label class="form-label small fw-bold">Referencia / Glosa General</label>
                                                <!-- maxlength = largo de ingresos_pagos.referencia (255 desde
                                                     database/20260921_pagos_referencia_255.sql): el tope se ve al escribir
                                                     en vez de que el guardado falle (o recorte por detrás) con un texto largo. -->
                                                <input type="text" id="m-add-cobro-ref" class="form-control form-control-sm" maxlength="255" placeholder="Ej: Comprobante #5522 o detalle extra...">
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold d-block">&nbsp;</label>
                                                <button type="button" class="btn btn-primary btn-sm px-2" onclick="agregarLineaCobro()" title="Agregar forma de cobro">
                                                    <i class="bi bi-plus-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div id="ing-saldo-forma" class="small mt-1 d-none"></div>
                                    </div>

                                    <div class="table-responsive border rounded" style="min-height: 120px;">
                                        <table class="table table-sm table-detalle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Método</th>
                                                    <th>Referencia</th>
                                                    <th class="text-end" style="width: 120px;">Monto</th>
                                                    <th style="width: 40px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="m-tbody-pagos">
                                                <tr>
                                                    <td colspan="4" class="text-center text-muted py-3 small">Agregue las formas en que se recibió el dinero.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- FOOTER DENTRO DE MODAL BODY PARA MANTENER TOTALES VISIBLES -->
                            <div class="py-1 px-3 bg-light border-top d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="text-muted" style="font-size:0.68rem;">Suma Formas de Cobro:</div>
                                    <div id="m-footer-cobro-tot" class="fw-bold text-muted" style="font-size:0.9rem;">$0.00</div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-muted" style="font-size:0.68rem;">MONTO TOTAL INGRESO</div>
                                    <div class="total-big" id="m-final-total">$ 0.00</div>
                                </div>
                            </div>
                        </div>

                        <!-- PESTAÑA 2: ASIENTO CONTABLE -->
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                        <div class="tab-pane fade p-3" id="m-tab-contable" role="tabpanel">
                            <?php $prefijo = 'ing'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>

                        <!-- PESTAÑA INFORMACIÓN (solo lectura; sin controles, por eso puede ir dentro del form) -->
                        <?= \App\Helpers\InformacionRegistro::panel('ing', $rutaModulo, 'm-input-id') ?>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div id="m-container-footer-ver" class="d-none">
                    <button type="button" class="btn btn-outline-danger btn-sm" id="btnAnularIngreso" onclick="anularIngreso()">
                        <i class="bi bi-slash-circle me-1"></i> Anular
                    </button>
                </div>
                <div class="ms-auto">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">
                        <i class="fa-solid fa-xmark me-1"></i> Cerrar
                    </button>
                    <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm" id="btnGuardarIngreso" onclick="guardarIngreso()">
                        <i class="bi bi-check2-circle me-1"></i> Guardar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Variables y Estados locales
    let docPendientes = [];
    let detalleManual = [];
    let formasPagoData = [];
    let esIngresoModoLectura = false;
    let clientesCargados = {}; // { id_cliente: nombre } – tracking de clientes ya cargados

    const RUTA_MODULO_JS = '<?= $rutaModulo ?>';

    // Conceptos cuyo botón busca documentos pendientes (mismos que deciden si el botón se
    // muestra, arriba en la barra de conceptos). Ver ingConceptoCuentaActual().
    const ING_COMP_CON_DOCUMENTOS = <?= json_encode($comportamientosDocDriven) ?>;

    // ── Observaciones automáticas ─────────────────────────────────────────────
    // "Observaciones Generales" se arma sola con lo que se va cargando: "Cobro factura de venta
    // 1; recibo de venta 4" más la descripción de cada línea de
    // "Otros conceptos". En cuanto el usuario escribe su propio texto el campo ya no se toca; si
    // lo vacía por completo, vuelve a completarse solo con el siguiente cambio.
    let ingObsAuto = true;

    const ING_OBS_TIPOS = {
        FACTURA:           ['factura de venta', 'facturas de venta'],
        RECIBO:            ['recibo de venta', 'recibos de venta'],
        FACTURA_REEMBOLSO: ['factura de reembolso', 'facturas de reembolso'],
        SALDO_INICIAL:     ['saldo inicial', 'saldos iniciales']
    };

    // Facturas y recibos de venta: solo el secuencial, sin establecimiento/punto ni ceros a la
    // izquierda ("001-001-000000123" → "123"). Los demás tipos conservan su número completo.
    const ING_OBS_SECUENCIAL_CORTO = ['FACTURA', 'RECIBO'];

    function ingSecuencialCorto(numero) {
        const partes = String(numero || '').trim().split('-');
        const ultimo = partes[partes.length - 1].replace(/^0+(?=\d)/, '');
        return ultimo !== '' ? ultimo : String(numero || '');
    }

    function ingGenerarObservaciones() {
        // Mismo filtro que guardarIngreso(): un documento desmarcado o en $0 no se guarda.
        const grupos = {};
        docPendientes.filter(f => f.seleccionado && f.cobrado > 0).forEach(f => {
            const tipo = f.tipo_documento || 'FACTURA';
            (grupos[tipo] = grupos[tipo] || []).push(ING_OBS_SECUENCIAL_CORTO.includes(tipo) ? ingSecuencialCorto(f.numero) : f.numero);
        });
        const partes = Object.keys(grupos).map(tipo => {
            const nums = grupos[tipo];
            const [singular, plural] = ING_OBS_TIPOS[tipo] || ['documento', 'documentos'];
            return `${nums.length > 1 ? plural : singular} ${nums.join(', ')}`;
        });
        const textos = partes.length ? ['Cobro ' + partes.join('; ')] : [];
        detalleManual.forEach(d => {
            const desc = String(d.descripcion || '').trim();
            if (desc) textos.push(desc);
        });
        // Formas de cobro: "Cobrado con EFECTIVO $50.00, BANCO PICHINCHA $100.00 (transferencia
        // ref. 4455), BANCO GUAYAQUIL $30.00 (cheque #123)".
        const formas = formasPagoData.map(ingTextoFormaCobro).filter(Boolean);
        if (formas.length) textos.push('Cobrado con ' + formas.join(', '));
        return textos.join('; ');
    }

    const ING_OBS_OPERACION = { TRANSFERENCIA: 'transferencia', DEPOSITO: 'depósito', DEBITO: 'débito' };

    function ingTextoFormaCobro(p) {
        const nombre = String(p.formaNombre || '').trim();
        if (!nombre) return '';
        const detalles = [];
        const op = String(p.tipo_operacion_bancaria || '').toUpperCase();
        if (op === 'CHEQUE') detalles.push('cheque #' + (p.numero_cheque || '?'));
        else if (op) detalles.push(ING_OBS_OPERACION[op] || op.toLowerCase());
        const ref = String(p.referencia || '').trim();
        if (ref) detalles.push('ref. ' + ref);
        const monto = Number(p.monto) || 0;
        return `${nombre} $${monto.toFixed(2)}` + (detalles.length ? ` (${detalles.join(' ')})` : '');
    }

    function ingActualizarObservacionesAuto() {
        const el = document.getElementById('m-input-observaciones');
        if (!el || el.disabled || !ingObsAuto) return;
        el.value = ingGenerarObservaciones();
    }

    document.addEventListener('DOMContentLoaded', () => {
        const puntoSel = document.getElementById('m-select-punto');
        if (puntoSel) {
            syncIngresoSecuencial(puntoSel.value);
        }

        // Si el usuario escribe en Observaciones, su texto manda; si lo vacía, vuelve el automático.
        document.getElementById('m-input-observaciones')?.addEventListener('input', (e) => {
            ingObsAuto = e.target.value.trim() === '';
        });

        // Autocomplete para "Recibo de"
        const inputReciboDe = document.getElementById('m-recibo-de-input');
        const dropdownReciboDe = document.getElementById('m-dropdown-recibo-de');
        let timerReciboDe = null;
        if (inputReciboDe) {
            inputReciboDe.addEventListener('input', (e) => {
                // Sincronizar texto al hidden
                document.getElementById('m-input-recibo-de').value = e.target.value;
                document.getElementById('m-input-id-recibo-cliente').value = '';

                clearTimeout(timerReciboDe);
                const val = e.target.value.trim();
                if (val.length < 2) {
                    dropdownReciboDe.classList.add('d-none');
                    return;
                }
                timerReciboDe = setTimeout(() => fetchClientesReciboDe(val), 300);
            });
        }

        // Clic fuera cierra dropdowns
        document.addEventListener('click', (e) => {
            if (dropdownReciboDe && !dropdownReciboDe.contains(e.target) && e.target !== inputReciboDe) {
                dropdownReciboDe.classList.add('d-none');
            }
        });
    });

    // Deja el combo de serie apuntando a la serie con la que se GUARDÓ el documento y sincroniza
    // los hidden (id_establecimiento / establecimiento / punto_emision) con ella, sin pedir al
    // servidor un secuencial nuevo. El combo solo trae las series con las que se puede emitir hoy
    // (puntos activos del primer establecimiento con secuencial de Ingresos configurado); si el
    // documento nació con otra —migrados con 001-001 cuando la empresa ya emite con 001-101, punto
    // desactivado, otro establecimiento— se agrega una opción temporal (data-temporal) con su serie
    // real, que abrirModalIngreso() descarta. Sin esto el combo quedaba en blanco y los hidden
    // seguían apuntando a la primera serie del combo.
    function seleccionarSerieDocumentoIngreso(ing) {
        const sel = document.getElementById('m-select-punto');
        if (!sel) return;
        sel.querySelectorAll('option[data-temporal]').forEach(o => o.remove());

        const idPunto  = String(ing.id_punto_emision || '');
        const codEst   = String(ing.establecimiento || '');
        const codPunto = String(ing.punto_emision || '');
        let opt = idPunto ? Array.from(sel.options).find(o => o.value === idPunto) : null;
        if (!opt && codEst && codPunto) {
            opt = new Option(`${codEst}-${codPunto}`, idPunto);
            opt.dataset.temporal = '1';
            opt.dataset.est      = String(ing.id_establecimiento || '');
            opt.dataset.codEst   = codEst;
            opt.dataset.codPunto = codPunto;
            sel.add(opt);
        }
        if (!opt) return;
        sel.value = opt.value;
        document.getElementById('m-id-establecimiento').value  = opt.dataset.est || '';
        document.getElementById('m-txt-establecimiento').value = opt.dataset.codEst || '';
        document.getElementById('m-txt-punto').value           = opt.dataset.codPunto || '';
    }

    function syncIngresoSecuencial(idPunto) {
        const sel = document.getElementById('m-select-punto');
        if (!sel) return;
        const opt = sel.options[sel.selectedIndex];
        if (!opt) return;

        document.getElementById('m-id-establecimiento').value = opt.dataset.est || '';
        document.getElementById('m-txt-establecimiento').value = opt.dataset.codEst || '';
        document.getElementById('m-txt-punto').value = opt.dataset.codPunto || '';

        if (!idPunto) {
            document.getElementById('m-input-secuencial').value = '';
            return;
        }

        // La fecha viaja siempre: si este tipo está configurado para numerar por fecha de
        // emisión (Empresa → Secuenciales), el número depende del periodo al que pertenece.
        // En modo consecutivo el servidor la ignora y devuelve el mismo número de siempre.
        const fecha = document.getElementById('m-input-fecha')?.value || '';

        fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/getSecuencialAjax?id_punto_emision=${idPunto}&fecha=${encodeURIComponent(fecha)}`)
            .then(r => r.json())
            .then(res => {
                // En modo edición (ya existe un ID) NO se recalcula el secuencial:
                // debe conservarse el secuencial original del documento que se está editando.
                if (document.getElementById('m-input-id')?.value) return;
                if (res.ok) {
                    document.getElementById('m-input-secuencial').value = String(res.secuencial).padStart(9, '0');
                }
            })
            .catch(e => console.error(e));
    }

    // Cambiar la fecha del documento puede cambiar su número: con numeración por fecha de
    // emisión, cada periodo (año o mes) lleva su propio correlativo. Solo en documentos
    // nuevos — al editar, el número ya está asignado y no se toca.
    (function _engancharRecalculoPorFecha() {
        const enganchar = () => {
            const inputFecha = document.getElementById('m-input-fecha');
            if (!inputFecha) return;
            inputFecha.addEventListener('change', () => {
                if (document.getElementById('m-input-id')?.value) return;
                const sel = document.getElementById('m-select-punto');
                if (sel && sel.value) syncIngresoSecuencial(sel.value);
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', enganchar);
        } else {
            enganchar();
        }
    })();

    /**
     * Concepto de un ingreso ya guardado que NO está en el combo (el combo solo trae los activos;
     * típico: el concepto de la migración, desactivado después). Se agrega como opción temporal
     * —con su cuenta contable— para que el modal lo muestre y preste la cuenta a las líneas de
     * «otros conceptos». Con null (documento nuevo u otro documento) solo limpia la anterior.
     */
    function ingMostrarConceptoDocumento(c) {
        const sel    = document.getElementById('m-select-concepto');
        const selGen = document.getElementById('m-select-concepto-general');
        [sel, selGen].forEach(s => s && s.querySelectorAll('option[data-temporal]').forEach(o => o.remove()));
        if (!c || !sel || [...sel.options].some(o => o.value == c.id)) return;
        const inactivo = String(c.estado || '').toUpperCase() !== 'ACTIVO';
        const opt = new Option(c.nombre || '', c.id);
        opt.dataset.temporal      = '1';
        opt.dataset.comportamiento = c.comportamiento || 'GENERAL';
        opt.dataset.cuentaId      = c.cuenta_id || 0;
        opt.dataset.cuentaCodigo  = c.cuenta_codigo || '';
        opt.dataset.cuentaNombre  = c.cuenta_nombre || '';
        sel.add(opt);
        if (selGen) {
            const optGen = new Option((c.nombre || '') + (inactivo ? ' (inactivo)' : ''), c.id);
            optGen.dataset.temporal = '1';
            selGen.add(optGen);
        }
    }

    function sincronizarBotonesConcepto(id) {
        document.querySelectorAll('.concepto-ingreso-btn').forEach(btn => {
            const activo = btn.dataset.id == id;
            btn.classList.toggle('btn-secondary', activo);
            btn.classList.toggle('btn-outline-secondary', !activo);
            btn.classList.toggle('active', activo);
        });
        // Sincronizar el selector de conceptos generales (sin relación con módulos)
        const selGen = document.getElementById('m-select-concepto-general');
        if (selGen) {
            const existe = [...selGen.options].some(o => o.value !== '' && o.value == id);
            selGen.value = existe ? id : '';
        }
    }

    /**
     * Modo edición de un ingreso guardado: el concepto de cabecera no cambia (define el
     * tipo del documento y su asiento), pero el botón del concepto ACTIVO queda habilitado
     * para poder agregar más documentos pendientes del mismo tipo — un nuevo clic sobre el
     * concepto ya seleccionado reabre el buscador (ver ingOnClickConceptoBtn). El resto de
     * botones y el selector de conceptos generales quedan bloqueados.
     */
    function setConceptoBotonesModoEdicion() {
        const idActual = document.getElementById('m-select-concepto').value;
        document.querySelectorAll('.concepto-ingreso-btn').forEach(btn => {
            const comp = btn.dataset.comportamiento || 'GENERAL';
            const activoConDocs = btn.dataset.id == idActual && ['FACTURA_VENTA', 'RECIBO_VENTA', 'FACTURA_REEMBOLSO'].includes(comp);
            btn.disabled = !activoConDocs;
        });
        const selGen = document.getElementById('m-select-concepto-general');
        if (selGen) selGen.disabled = true;
    }

    function setConceptoBotonesDisabled(disabled) {
        document.querySelectorAll('.concepto-ingreso-btn').forEach(btn => {
            btn.disabled = disabled;
        });
        const selGen = document.getElementById('m-select-concepto-general');
        if (selGen) selGen.disabled = disabled;
    }

    function seleccionarConceptoGeneralIngreso(id) {
        const sel = document.getElementById('m-select-concepto');
        if (!sel || sel.value == id || !id) return;
        sel.value = id;
        manejarCambioConceptoIngreso(sel);
        // Concepto general (sin relación con módulos): dejar una línea manual lista con su cuenta.
        if (detalleManual.length === 0) agregarFilaManualIngreso();
    }

    /**
     * Sincroniza el concepto "tocado" y re-renderiza. Los conceptos (Factura de venta,
     * Recibo de venta, Otros conceptos, etc.) YA NO son excluyentes entre sí: un mismo
     * ingreso puede combinar, p. ej., el cobro de una factura con un "Otro concepto" sin
     * documento — lo cargado se conserva siempre, nunca se borra al tocar otro concepto.
     */
    function manejarCambioConceptoIngreso(sel) {
        const opt = sel.options[sel.selectedIndex];
        const comp = opt ? (opt.dataset.comportamiento || 'GENERAL') : 'GENERAL';

        sincronizarBotonesConcepto(sel.value);
        document.getElementById('m-input-tipo-ingreso').value = comp;

        // Llevar la cuenta contable del concepto a las líneas manuales: la fila en blanco que
        // crea renderDetalles() al abrir el modal se genera ANTES de elegir concepto
        // (ingConceptoCuentaActual() no tiene nada que copiar en ese momento), y como ya existe
        // una fila, no se vuelve a crear otra al seleccionar el concepto — sin esto, esa fila se
        // quedaba sin cuenta para siempre. Ya no se corta cuando hay documentos cargados: un
        // Anticipo tocado después de cargar una factura presta su cuenta igual (ver
        // ingConceptoCuentaActual()).
        ingAplicarCuentaConceptoALineas();

        renderDetalles();
        renderPagos();
        recalcularTotales();
    }

    // Click en botones de concepto
    document.querySelectorAll('.concepto-ingreso-btn').forEach(btn => {
        btn.addEventListener('click', function () { ingOnClickConceptoBtn(this); });
    });

    /**
     * Click de un botón de concepto (Factura de venta/Recibo de venta/etc.), tanto los
     * que ya existen al cargar la página como los creados al vuelo desde "+ Crear Opción
     * de Ingreso" (ver window.onOpcionCreada). Compartido para que se comporten igual.
     */
    function ingOnClickConceptoBtn(btn) {
        const sel  = document.getElementById('m-select-concepto');
        const comp = btn.dataset.comportamiento || 'GENERAL';

        // Ya es el ÚLTIMO concepto tocado → re-abrir el modal de docs pendientes
        // (no hace falta "seleccionarlo" de nuevo, los conceptos ya no son excluyentes).
        if (sel.value == btn.dataset.id) {
            if (['FACTURA_VENTA', 'RECIBO_VENTA', 'FACTURA_REEMBOLSO'].includes(comp)) {
                abrirModalDocsPendientes();
            }
            return;
        }

        sel.value = btn.dataset.id;
        manejarCambioConceptoIngreso(sel);
        if (['FACTURA_VENTA', 'RECIBO_VENTA', 'FACTURA_REEMBOLSO'].includes(comp)) {
            setTimeout(abrirModalDocsPendientes, 150);
        } else if (detalleManual.length === 0) {
            // Concepto sin documentos (Anticipo Cliente…): dejar una línea manual lista con su
            // cuenta, igual que el selector de "Otro concepto…". Con documentos ya cargados puede
            // no quedar ninguna línea, y entonces no había dónde ver la cuenta del anticipo.
            agregarFilaManualIngreso();
        }
    }

    // ── Autocomplete "Recibo de" ────────────────────────────────────────────
    function fetchClientesReciboDe(q) {
        const dropdown = document.getElementById('m-dropdown-recibo-de');
        fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/getClientesAjax?q=${encodeURIComponent(q)}`)
            .then(r => r.json())
            .then(res => {
                dropdown.innerHTML = '';
                if (!res.data || res.data.length === 0) {
                    dropdown.innerHTML = '<div class="list-group-item small text-muted">Sin resultados</div>';
                } else {
                    res.data.forEach(cli => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action py-2 border-bottom';
                        btn.innerHTML = `<div class="d-flex justify-content-between">
                            <strong>${cli.nombre}</strong>
                            <small class="text-muted">${cli.identificacion}</small>
                        </div>`;
                        btn.onclick = () => seleccionarClienteReciboDe(cli);
                        dropdown.appendChild(btn);
                    });
                }
                dropdown.classList.remove('d-none');
            });
    }

    function seleccionarClienteReciboDe(cli) {
        document.getElementById('m-recibo-de-input').value    = cli.nombre;
        document.getElementById('m-input-recibo-de').value    = cli.nombre;
        document.getElementById('m-input-id-recibo-cliente').value = cli.id;
        document.getElementById('m-dropdown-recibo-de').classList.add('d-none');
        if (typeof ING_renderSaldoForma === 'function') ING_renderSaldoForma();
    }

    // ── Modal secundario: selección de documentos pendientes ─────────────────
    let _docsModal = [];
    let _selModal  = {};
    let _modoItems = false; // switch "Cobrar por ítems" del modal selector
    let _itemsModal = [];   // ítems aplanados (modo por ítems)
    let _selItems   = {};   // { iuid: monto } selección por ítem
    let _docsHasMore = false;

    document.addEventListener('DOMContentLoaded', () => {
        const modalDocsPend = document.getElementById('modalSelDocPendientes');
        if (modalDocsPend) {
            modalDocsPend.addEventListener('show.bs.modal', () => {
                modalDocsPend.style.zIndex = '1080';
                requestAnimationFrame(() => {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length) {
                        backdrops[backdrops.length - 1].style.zIndex = '1072';
                    }
                });
            });
        }
    });

    // Clave única de un documento pendiente: combina tipo + id para evitar
    // colisiones entre el id de una factura y el de un saldo inicial CXC.
    function docUid(d) {
        return (d.tipo_documento || 'FACTURA') + ':' + d.id;
    }

    // Copia el nombre del cliente de una fila del modal y lo usa como filtro de búsqueda.
    function copiarClienteABuscador(nombre) {
        const inp = document.getElementById('inp-docs-buscar');
        if (!inp || !nombre) return;
        inp.value = nombre;
        inp.focus();
        clearTimeout(window._timerDocsBuscar);
        buscarEnModalDocsPendientes(nombre.trim());
    }

    function abrirModalDocsPendientes() {
        _selModal = {};
        const modalEl = document.getElementById('modalSelDocPendientes');
        document.body.appendChild(modalEl);
        modalEl.style.zIndex = '1080';
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        document.getElementById('inp-docs-buscar').value = '';
        const inpFDesde = document.getElementById('inp-docs-fecha-desde');
        const inpFHasta = document.getElementById('inp-docs-fecha-hasta');
        if (inpFDesde) inpFDesde.value = '';
        if (inpFHasta) inpFHasta.value = '';
        _modoItems = false;
        _selItems = {};
        _itemsModal = [];
        const swItems = document.getElementById('sdp-modo-items');
        if (swItems) swItems.checked = false;
        buscarEnModalDocsPendientes('');
    }

    function buscarEnModalDocsPendientes(q) {
        const tbody    = document.getElementById('sdp-tbody');
        const excluirId = document.getElementById('m-input-id')?.value || '';
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Buscando...</td></tr>';

        const tipoIng = document.getElementById('m-input-tipo-ingreso').value;
        const tipoDoc = (tipoIng === 'RECIBO_VENTA') ? 'RECIBO' : (tipoIng === 'FACTURA_REEMBOLSO') ? 'FACTURA_REEMBOLSO' : 'FACTURA';
        const fDesde = document.getElementById('inp-docs-fecha-desde')?.value || '';
        const fHasta = document.getElementById('inp-docs-fecha-hasta')?.value || '';

        let uri = `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDocumentosPendientesAjax?q=${encodeURIComponent(q)}&tipo=${tipoDoc}`;
        if (excluirId) uri += `&excluir_ingreso_id=${excluirId}`;
        if (fDesde) uri += `&fecha_desde=${encodeURIComponent(fDesde)}`;
        if (fHasta) uri += `&fecha_hasta=${encodeURIComponent(fHasta)}`;

        fetch(uri)
            .then(r => r.json())
            .then(res => {
                _docsModal = res.data || [];
                _docsHasMore = !!res.has_more;
                if (_modoItems) cargarItemsYRender();
                else renderTablaDocsPendientesModal(_docsModal, _docsHasMore);
            })
            .catch(() => {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">Error al buscar documentos.</td></tr>';
            });
    }

    function renderTablaDocsPendientesModal(docs, hasMore) {
        const tbody = document.getElementById('sdp-tbody');
        setHeadersModo('doc');
        tbody.innerHTML = '';
        const chkTodos = document.getElementById('sdp-chk-todos');
        if (chkTodos) chkTodos.checked = false;

        if (docs.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><i class="bi bi-inbox fs-4 d-block mb-1"></i>No hay documentos pendientes.</td></tr>';
            actualizarResumenModal();
            return;
        }

        docs.forEach(doc => {
            const uid        = docUid(doc);
            const yaAgregado = docPendientes.some(d => docUid(d) === uid);
            const montoPrev  = _selModal[uid] !== undefined
                ? _selModal[uid]
                : parseFloat(doc.saldo_pendiente);
            const checked    = _selModal[uid] !== undefined;
            const saldo      = parseFloat(doc.saldo_pendiente);
            const esSaldoIni = (doc.tipo_documento === 'SALDO_INICIAL');
            const badgeTipo  = esSaldoIni
                ? ' <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.62rem;">Saldo inicial</span>'
                : '';

            const tr = document.createElement('tr');
            tr.className = yaAgregado ? 'table-success' : '';
            if (!yaAgregado) {
                tr.style.cursor = 'pointer';
                tr.addEventListener('click', function (e) {
                    if (e.target.closest('input[type="checkbox"]') || e.target.closest('input[type="number"]')) return;
                    const chk = this.querySelector('.sdp-chk');
                    if (!chk) return;
                    chk.checked = !chk.checked;
                    toggleDocModal(uid, chk.checked, saldo);
                });
            }
            tr.innerHTML = `
                <td class="text-center ps-2">
                    ${yaAgregado
                        ? '<i class="bi bi-check-circle-fill text-success" title="Ya agregado"></i>'
                        : `<input type="checkbox" class="form-check-input sdp-chk" data-id="${uid}" data-saldo="${saldo}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleDocModal('${uid}', this.checked, ${saldo})">`
                    }
                </td>
                <td><code class="text-primary small">${doc.numero_documento}</code>${badgeTipo}</td>
                <td class="small">${doc.cliente_nombre} <button type="button" class="btn btn-link btn-sm p-0 sdp-btn-copiar-cliente align-baseline" title="Buscar solo por este cliente"><i class="bi bi-search-heart"></i></button></td>
                <td class="small">${doc.fecha_emision ? doc.fecha_emision.split('-').reverse().join('/') : ''}</td>
                <td class="small">${(() => {
                    if (!doc.fecha_emision) return '<span class="text-muted">-</span>';
                    const hoy = new Date(); hoy.setHours(0,0,0,0);
                    const fEmision = new Date(doc.fecha_emision + 'T00:00:00');
                    const diasPasados = Math.floor((hoy - fEmision) / 86400000);
                    const diasCredito = parseInt(doc.dias_credito) || 0;
                    const dentroRango = diasCredito > 0 && diasPasados <= diasCredito;
                    if (dentroRango) {
                        return `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">${diasPasados} días</span>`;
                    } else {
                        const diasVencido = diasCredito > 0 ? diasPasados - diasCredito : diasPasados;
                        return `<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Vencido ${diasVencido} días</span>`;
                    }
                })()}</td>
                <td class="text-end small">$${parseFloat(doc.importe_total).toFixed(2)}</td>
                <td class="text-end">
                    ${yaAgregado
                        ? `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small">Agregado</span>`
                        : `<input type="number" class="form-control form-control-sm text-end sdp-monto px-1" data-id="${uid}" data-saldo="${saldo}"
                               style="height:26px;font-size:0.8rem;width:90px;"
                               step="0.01" min="0.01" max="${saldo}"
                               value="${checked ? montoPrev.toFixed(2) : saldo.toFixed(2)}"
                               ${checked ? '' : 'disabled'}
                               oninput="actualizarMontoModal('${uid}', this)">`
                    }
                </td>`;
            const btnCopiar = tr.querySelector('.sdp-btn-copiar-cliente');
            if (btnCopiar) {
                btnCopiar.addEventListener('click', function (e) {
                    e.stopPropagation();
                    copiarClienteABuscador(doc.cliente_nombre);
                });
            }
            tbody.appendChild(tr);
        });

        if (hasMore) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td colspan="7" class="text-center small text-muted py-2 bg-light border-top">
                <i class="bi bi-info-circle me-1"></i>Hay más de 300 documentos. Refine la búsqueda para ver más.
            </td>`;
            tbody.appendChild(tr);
        }

        actualizarResumenModal();
    }

    function toggleDocModal(uid, checked, saldo) {
        const inputMonto = document.querySelector(`.sdp-monto[data-id="${uid}"]`);
        if (checked) {
            const monto = inputMonto ? parseFloat(inputMonto.value) || saldo : saldo;
            _selModal[uid] = monto;
            if (inputMonto) inputMonto.disabled = false;
        } else {
            delete _selModal[uid];
            if (inputMonto) { inputMonto.disabled = true; }
        }
        actualizarResumenModal();
    }

    // Checkbox "Seleccionar todos" del encabezado: marca/desmarca todas las filas visibles.
    function toggleSeleccionarTodosModal(checked) {
        if (_modoItems) {
            document.querySelectorAll('#sdp-tbody .sdp-item-chk').forEach(chk => {
                chk.checked = checked;
                toggleItemModal(chk.dataset.iuid, checked);
            });
        } else {
            document.querySelectorAll('#sdp-tbody .sdp-chk').forEach(chk => {
                chk.checked = checked;
                toggleDocModal(chk.dataset.id, checked, parseFloat(chk.dataset.saldo));
            });
        }
    }

    function actualizarMontoModal(uid, input) {
        const saldo = parseFloat(input.dataset.saldo);
        let val = parseFloat(input.value);
        if (isNaN(val) || val <= 0) val = 0;
        if (val > saldo) { val = saldo; input.value = saldo.toFixed(2); }
        _selModal[uid] = CMG_r2(val);
        actualizarResumenModal();
    }

    // ── Cobro por ítems: switch global (arriba, junto al buscador) ────────────
    function toggleModoItems(on) {
        _modoItems = !!on;
        if (_modoItems) {
            _selModal = {};              // al pasar a ítems, se ignora la selección por documento
            cargarItemsYRender();
        } else {
            _selItems = {};              // al volver a documentos, se ignora la selección por ítem
            renderTablaDocsPendientesModal(_docsModal, _docsHasMore);
        }
    }

    // Cambia los encabezados de la tabla según el modo.
    function setHeadersModo(modo) {
        const hDoc = document.getElementById('sdp-th-doc');
        const hCre = document.getElementById('sdp-th-credito');
        const hTot = document.getElementById('sdp-th-total');
        if (!hDoc) return;
        if (modo === 'items') {
            hDoc.textContent = 'Ítem';
            hCre.textContent = 'Documento';
            hTot.textContent = 'Total ítem';
        } else {
            hDoc.textContent = 'Nº Documento';
            hCre.textContent = 'Crédito';
            hTot.textContent = 'Total Doc.';
        }
    }

    // Trae los ítems de todos los documentos y los aplana en _itemsModal.
    async function cargarItemsYRender() {
        const tbody = document.getElementById('sdp-tbody');
        setHeadersModo('items');
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando ítems…</td></tr>';
        _itemsModal = [];

        await Promise.all((_docsModal || []).map(async doc => {
            const uid   = docUid(doc);
            const saldo = parseFloat(doc.saldo_pendiente);
            // Saldos iniciales no tienen ítems: se representan como un único "ítem" = todo el saldo.
            if (doc.tipo_documento === 'SALDO_INICIAL') {
                _itemsModal.push({ iuid: uid + '#0', docUid: uid, docId: doc.id, tipo_documento: doc.tipo_documento,
                    numero_documento: doc.numero_documento, cliente_nombre: doc.cliente_nombre, id_cliente: doc.id_cliente,
                    fecha: doc.fecha_emision, saldo_doc: saldo, desc: 'Saldo inicial', cant: 1, total_item: saldo });
                return;
            }
            const ep = (doc.tipo_documento === 'RECIBO') ? 'recibo-venta' : 'factura-venta';
            try {
                const res  = await (await fetch(`<?= BASE_URL ?>/modulos/${ep}/getFacturaAjax?id=${doc.id}`)).json();
                (res.detalles || []).forEach((d, idx) => {
                    const cant  = parseFloat(d.cantidad || 0);
                    const base  = parseFloat(d.precio_total_sin_impuesto || d.subtotal || (cant * parseFloat(d.precio_unitario || 0)) || 0);
                    // Valor del ítem CON su impuesto (IVA/ICE de la línea), para que la suma cuadre con el saldo.
                    const imp   = (d.impuestos || []).reduce((a, x) => a + parseFloat(x.valor || 0), 0);
                    const tItem = Math.round((base + imp) * 100) / 100;
                    _itemsModal.push({ iuid: uid + '#' + idx, docUid: uid, docId: doc.id, tipo_documento: doc.tipo_documento,
                        numero_documento: doc.numero_documento, cliente_nombre: doc.cliente_nombre, id_cliente: doc.id_cliente,
                        fecha: doc.fecha_emision, saldo_doc: saldo, desc: (d.descripcion || d.producto_nombre || 'Ítem'), cant, total_item: tItem });
                });
            } catch (e) { /* documento sin ítems accesibles */ }
        }));

        renderItemsModal();
    }

    function renderItemsModal() {
        const tbody = document.getElementById('sdp-tbody');
        tbody.innerHTML = '';
        const chkTodosIt = document.getElementById('sdp-chk-todos');
        if (chkTodosIt) chkTodosIt.checked = false;
        if (_itemsModal.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><i class="bi bi-inbox fs-4 d-block mb-1"></i>No hay ítems pendientes.</td></tr>';
            actualizarResumenModal();
            return;
        }

        _itemsModal.forEach(it => {
            const iuid     = it.iuid;
            const yaDoc    = docPendientes.some(d => docUid(d) === it.docUid);
            const checked  = _selItems[iuid] !== undefined;
            const montoPrev = _selItems[iuid] !== undefined ? _selItems[iuid] : it.total_item;

            const tr = document.createElement('tr');
            tr.className = yaDoc ? 'table-success' : '';
            if (!yaDoc) {
                tr.style.cursor = 'pointer';
                tr.addEventListener('click', function (e) {
                    if (e.target.closest('input')) return;
                    const chk = this.querySelector('.sdp-item-chk');
                    if (!chk) return;
                    chk.checked = !chk.checked;
                    toggleItemModal(iuid, chk.checked);
                });
            }
            const desc = String(it.desc).replace(/</g, '&lt;');
            tr.innerHTML = `
                <td class="text-center ps-2">
                    ${yaDoc
                        ? '<i class="bi bi-check-circle-fill text-success" title="Documento ya agregado"></i>'
                        : `<input type="checkbox" class="form-check-input sdp-item-chk" data-iuid="${iuid}" ${checked ? 'checked' : ''} onchange="toggleItemModal('${iuid}', this.checked)">`
                    }
                </td>
                <td class="small"><strong>${desc}</strong>${it.cant ? ` <span class="text-muted">(x${it.cant})</span>` : ''}</td>
                <td class="small">${it.cliente_nombre || ''} ${it.cliente_nombre ? `<button type="button" class="btn btn-link btn-sm p-0 sdp-btn-copiar-cliente align-baseline" title="Buscar solo por este cliente"><i class="bi bi-search-heart"></i></button>` : ''}</td>
                <td class="small">${it.fecha ? it.fecha.split('-').reverse().join('/') : ''}</td>
                <td class="small"><code class="text-primary">${it.numero_documento}</code></td>
                <td class="text-end small">$${it.total_item.toFixed(2)}</td>
                <td class="text-end">
                    ${yaDoc
                        ? `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small">Agregado</span>`
                        : `<input type="number" class="form-control form-control-sm text-end sdp-item-monto2 px-1" data-iuid="${iuid}"
                               style="height:26px;font-size:0.8rem;width:90px;" step="0.01" min="0.01" max="${it.total_item.toFixed(2)}"
                               value="${checked ? montoPrev.toFixed(2) : it.total_item.toFixed(2)}"
                               ${checked ? '' : 'disabled'} oninput="actualizarItemMonto('${iuid}', this)">`
                    }
                </td>`;
            const btnCopiarItem = tr.querySelector('.sdp-btn-copiar-cliente');
            if (btnCopiarItem) {
                btnCopiarItem.addEventListener('click', function (e) {
                    e.stopPropagation();
                    copiarClienteABuscador(it.cliente_nombre);
                });
            }
            tbody.appendChild(tr);
        });

        if (_docsHasMore) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td colspan="7" class="text-center small text-muted py-2 bg-light border-top"><i class="bi bi-info-circle me-1"></i>Hay más de 300 documentos. Refine la búsqueda para ver más.</td>`;
            tbody.appendChild(tr);
        }
        actualizarResumenModal();
    }

    // Saldo aún disponible del documento (saldo − ítems ya seleccionados del mismo doc, excepto el indicado).
    function docSaldoRestante(docUid_, exceptIuid) {
        const doc = _docsModal.find(d => docUid(d) === docUid_);
        const saldo = doc ? parseFloat(doc.saldo_pendiente) : Infinity;
        let usado = 0;
        Object.keys(_selItems).forEach(k => {
            if (k === exceptIuid) return;
            const it = _itemsModal.find(x => x.iuid === k);
            if (it && it.docUid === docUid_) usado += _selItems[k];
        });
        return Math.max(0, saldo - usado);
    }

    function toggleItemModal(iuid, checked) {
        const it = _itemsModal.find(x => x.iuid === iuid);
        if (!it) return;
        const input = document.querySelector(`.sdp-item-monto2[data-iuid="${iuid}"]`);
        if (checked) {
            const monto = CMG_r2(Math.min(it.total_item, docSaldoRestante(it.docUid, iuid)));
            _selItems[iuid] = monto;
            if (input) { input.disabled = false; input.value = monto.toFixed(2); }
        } else {
            delete _selItems[iuid];
            if (input) input.disabled = true;
        }
        actualizarResumenModal();
    }

    function actualizarItemMonto(iuid, input) {
        const it = _itemsModal.find(x => x.iuid === iuid);
        if (!it) return;
        let v = parseFloat(input.value);
        if (isNaN(v) || v < 0) v = 0;
        if (v > it.total_item) v = it.total_item;                 // no más que el total del ítem
        const tope = docSaldoRestante(it.docUid, iuid);           // ni más que el saldo restante del documento
        if (v > tope) v = tope;
        v = CMG_r2(v);                                            // centavos: lo que se ve es lo que se guarda
        input.value = v > 0 ? v.toFixed(2) : '';
        _selItems[iuid] = v;
        actualizarResumenModal();
    }

    function actualizarResumenModal() {
        let n, total;
        if (_modoItems) {
            const ids = Object.keys(_selItems);
            n = ids.length;
            total = ids.reduce((s, k) => s + (_selItems[k] || 0), 0);
        } else {
            const ids = Object.keys(_selModal);
            n = ids.length;
            total = ids.reduce((s, id) => s + (_selModal[id] || 0), 0);
        }
        document.getElementById('sdp-lbl-sel').textContent   = n;
        document.getElementById('sdp-lbl-total').textContent = `$${total.toFixed(2)}`;
    }

    function confirmarSeleccionDocsPendientes() {
        // Arma un mapa docUid → monto a cobrar (desde documentos o desde ítems).
        const montosPorDoc = {};
        if (_modoItems) {
            Object.keys(_selItems).forEach(iuid => {
                const it = _itemsModal.find(x => x.iuid === iuid);
                if (!it) return;
                montosPorDoc[it.docUid] = (montosPorDoc[it.docUid] || 0) + (_selItems[iuid] || 0);
            });
        } else {
            Object.keys(_selModal).forEach(uid => { montosPorDoc[uid] = _selModal[uid]; });
        }

        // Desglose de ítems por documento (solo en modo ítems), para detallarlos en el ingreso.
        const itemsPorDoc = {};
        if (_modoItems) {
            Object.keys(_selItems).forEach(iuid => {
                const it = _itemsModal.find(x => x.iuid === iuid);
                if (!it || (_selItems[iuid] || 0) <= 0.0001) return;
                (itemsPorDoc[it.docUid] = itemsPorDoc[it.docUid] || []).push({ desc: it.desc, cobrado: _selItems[iuid] || 0, total: it.total_item });
            });
        }

        const uids = Object.keys(montosPorDoc).filter(u => (montosPorDoc[u] || 0) > 0.0001);
        if (uids.length === 0) {
            if (typeof showToast === 'function') showToast('Seleccione al menos un documento o ítem.', 'warning');
            return;
        }

        let agregados = 0;
        uids.forEach(uid => {
            const doc = _docsModal.find(d => docUid(d) === uid);
            if (!doc) return;
            if (docPendientes.some(d => docUid(d) === uid)) return; // ya existe

            const saldo = parseFloat(doc.saldo_pendiente);
            const monto = Math.min(montosPorDoc[uid] || saldo, saldo);
            docPendientes.push({
                id:             doc.id,
                tipo_documento: doc.tipo_documento || 'FACTURA',
                numero:         doc.numero_documento,
                fecha:          doc.fecha_emision,
                cliente_nombre: doc.cliente_nombre,
                monto_doc:      parseFloat(doc.importe_total),
                saldo_ant:      saldo,
                cobrado:        monto,
                items:          itemsPorDoc[uid] || null,
                seleccionado:   true
            });
            clientesCargados[doc.id_cliente] = doc.cliente_nombre;

            // Auto-rellenar "Recibo de" si está vacío
            const inputReciboDe = document.getElementById('m-recibo-de-input');
            if (!inputReciboDe.value.trim()) {
                inputReciboDe.value = doc.cliente_nombre;
                document.getElementById('m-input-recibo-de').value         = doc.cliente_nombre;
                document.getElementById('m-input-id-recibo-cliente').value = doc.id_cliente;
            }
            agregados++;
        });

        actualizarInfoClientesCargados();
        renderDetalles();
        recalcularTotales();

        const modal = bootstrap.Modal.getInstance(document.getElementById('modalSelDocPendientes'));
        if (modal) modal.hide();

        if (typeof showToast === 'function') {
            showToast(`Se agregaron ${agregados} documento(s) al ingreso.`, 'success');
        }
    }

    function agregarDocumentoPendiente(doc) {
        // Si "Recibo de" está vacío, auto-rellenar con el cliente del documento
        const inputReciboDe = document.getElementById('m-recibo-de-input');
        if (!inputReciboDe.value.trim()) {
            inputReciboDe.value = doc.cliente_nombre;
            document.getElementById('m-input-recibo-de').value       = doc.cliente_nombre;
            document.getElementById('m-input-id-recibo-cliente').value = doc.id_cliente;
        }

        // Evitar duplicados
        if (docPendientes.some(d => docUid(d) === docUid(doc))) {
            if (typeof showToast === 'function') showToast(`El documento ${doc.numero_documento} ya está en la lista.`, 'info');
            return;
        }

        docPendientes.push({
            id:             doc.id,
            tipo_documento: doc.tipo_documento || 'FACTURA',
            numero:         doc.numero_documento,
            fecha:          doc.fecha_emision,
            cliente_nombre: doc.cliente_nombre,
            monto_doc:      parseFloat(doc.importe_total),
            saldo_ant:      parseFloat(doc.saldo_pendiente),
            cobrado:        parseFloat(doc.saldo_pendiente),
            seleccionado:   true
        });

        clientesCargados[doc.id_cliente] = doc.cliente_nombre;
        actualizarInfoClientesCargados();
        renderDetalles();
        recalcularTotales();
    }

    function limpiarDocumentosPendientes() {
        docPendientes = [];
        clientesCargados = {};
        renderDetalles();
        recalcularTotales();
        actualizarInfoClientesCargados();
    }

    function actualizarInfoClientesCargados() { /* eliminado - ya no se muestra */ }

    function eliminarDocPendiente(idx) {
        docPendientes.splice(idx, 1);
        renderDetalles();
        recalcularTotales();
    }

    // Documentos (Factura/Recibo/Factura reembolso) y "Otros conceptos" (líneas manuales)
    // ya NO son excluyentes: un mismo ingreso puede combinarlos (p. ej. el cobro de una
    // factura + un ingreso sin documento). Se renderizan siempre los dos bloques.
    function renderDetalles() {
        renderDocsPendientesIngreso();
        renderManualIngreso();
        ingActualizarObservacionesAuto();
    }

    function renderDocsPendientesIngreso() {
        // Solo lectura únicamente si el ingreso está anulado o su periodo contable está
        // cerrado (esIngresoModoLectura). Al EDITAR un ingreso guardado sí se pueden quitar
        // documentos, cambiar los montos cobrados y agregar otros: el servidor reescribe el
        // detalle completo y revalida el saldo real de cada documento excluyendo este ingreso.
        const esHistorico = esIngresoModoLectura;
        const tbody = document.getElementById('m-tbody-docs-pendientes');
        tbody.innerHTML = '';

        if (docPendientes.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3 small">Use el buscador para añadir documentos pendientes de uno o más clientes — puede combinarlos con "Otros conceptos".</td></tr>';
            return;
        }

        docPendientes.forEach((f, idx) => {
                const tr = document.createElement('tr');
                const tieneItems = Array.isArray(f.items) && f.items.length > 0;
                const disInput = (!f.seleccionado || esHistorico || tieneItems) ? 'disabled' : '';
                const disChk   = esHistorico ? 'disabled' : '';
                const cliLabel = f.cliente_nombre ? `<span class="badge bg-light text-dark border" style="font-size:0.7rem;">${f.cliente_nombre}</span>` : '';
                const esSaldoIni = (f.tipo_documento === 'SALDO_INICIAL');
                const previewTipo = (f.tipo_documento === 'RECIBO') ? 'RECIBO_VENTA'
                                  : (f.tipo_documento === 'FACTURA_REEMBOLSO') ? 'FACTURA_REEMBOLSO'
                                  : 'FACTURA_VENTA';
                const numeroCell = esSaldoIni
                    ? `<code class="text-secondary fw-bold">${f.numero}</code> <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.62rem;">Saldo inicial</span>`
                    : (f.id
                        ? `<code class="text-primary fw-bold pointer text-decoration-underline" onclick="abrirPrevisualizadorDoc(${f.id}, '${previewTipo}')">${f.numero}</code>`
                        : `<code class="text-secondary fw-bold">${f.numero}</code>`);

                tr.innerHTML = `
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input chk-sel-doc" ${f.seleccionado ? 'checked' : ''} ${disChk} onchange="toggleDoc(${idx}, this.checked)">
                    </td>
                    <td>${numeroCell}</td>
                    <td class="small">${cliLabel}</td>
                    <td class="small">${f.fecha ? f.fecha.split('-').reverse().join('/') : ''}</td>
                    <td class="text-end">$${f.monto_doc.toFixed(2)}</td>
                    <td class="text-end">
                        <input type="number" class="form-control form-control-sm input-numeric text-end px-1 input-monto-cobrar"
                               style="height:26px;" step="0.01" min="0"
                               value="${f.cobrado > 0 ? f.cobrado.toFixed(2) : ''}"
                               ${disInput}
                               oninput="actualizarMontoDoc(${idx}, this)">
                    </td>
                    <td class="text-center">
                        ${!esHistorico ? `<button type="button" class="btn btn-link p-0 text-danger" title="Eliminar" onclick="eliminarDocPendiente(${idx})"><i class="bi bi-trash3" style="font-size:0.85rem;"></i></button>` : ''}
                    </td>
                `;
                tbody.appendChild(tr);

                // Sub-detalle de ítems cobrados (si el documento se cobró por ítems)
                if (tieneItems) {
                    const filas = f.items.map(it => `
                        <div class="d-flex justify-content-between align-items-center px-2 py-1 border-top border-light" style="font-size:0.74rem;">
                            <span class="text-truncate text-secondary" style="max-width:75%"><i class="bi bi-dot"></i>${String(it.desc).replace(/</g, '&lt;')}</span>
                            <span class="fw-bold text-secondary">$${(it.cobrado || 0).toFixed(2)}</span>
                        </div>`).join('');
                    const trItems = document.createElement('tr');
                    trItems.className = 'ing-items-detalle';
                    trItems.innerHTML = `<td class="border-0"></td>
                        <td colspan="6" class="p-0 border-0">
                            <div class="bg-light bg-opacity-50 rounded-bottom mb-1">
                                <div class="small text-muted px-2 pt-1 fw-bold"><i class="bi bi-list-check me-1"></i>Ítems cobrados</div>
                                ${filas}
                            </div>
                        </td>`;
                    tbody.appendChild(trItems);
                }
            });
    }

    function renderManualIngreso() {
        const isObsReadOnly = document.getElementById('m-input-observaciones').disabled;
        const tbody = document.getElementById('m-tbody-otros-manual');
        tbody.innerHTML = '';

        // Primera fila vacía automática solo en un ingreso recién abierto y aún sin ningún
        // documento ni línea manual (arranque rápido); si ya hay documentos cargados,
        // agregar una línea manual es una acción explícita del botón "+ Agregar línea".
        if (detalleManual.length === 0 && docPendientes.length === 0 && !isObsReadOnly) {
            detalleManual.push({ descripcion: '', monto: 0, ...ingConceptoCuentaActual() });
        }

        if (detalleManual.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 small text-muted">Sin registros asignados.</td></tr>';
            } else {
                detalleManual.forEach((d, idx) => {
                    const tr = document.createElement('tr');
                    tr.className = 'row-detalle';
                    const ctaTxt = d.cuenta_codigo ? `${d.cuenta_codigo} - ${d.cuenta_nombre}` : '';

                    tr.innerHTML = `
                        <td class="ps-3">
                            <input type="text" class="form-control form-control-sm input-detalle"
                                value="${d.descripcion}"
                                placeholder="Escriba la descripción o referencia del ingreso..."
                                ${isObsReadOnly ? 'disabled' : ''}
                                oninput="actualizarManualIngresoDesc(${idx}, this.value)">
                        </td>
                        <td class="px-1">
                            <input type="text" class="form-control form-control-sm input-detalle ing-cuenta-input"
                                value="${ctaTxt.replace(/"/g, '&quot;')}"
                                placeholder="Buscar cuenta contable..."
                                autocomplete="off"
                                data-idx="${idx}"
                                ${isObsReadOnly ? 'disabled' : ''}
                                oninput="ingCuentaInput(this)"
                                onfocus="this.select()"
                                onblur="ingCuentaBlur(this)">
                        </td>
                        <td class="pe-4">
                            <input type="number" class="form-control form-control-sm input-detalle text-end fw-bold"
                                value="${d.monto > 0 ? d.monto.toFixed(2) : ''}"
                                placeholder="0.00"
                                step="0.01"
                                min="0"
                                ${isObsReadOnly ? 'disabled' : ''}
                                oninput="actualizarManualIngresoMonto(${idx}, this.value)">
                        </td>
                        <td class="text-center align-middle">
                            ${!isObsReadOnly ? `<i class="bi bi-trash text-danger pointer remove-row" title="Eliminar fila" onclick="eliminarFilaManualIngreso(${idx})"></i>` : ''}
                        </td>
                    `;
                    tbody.appendChild(tr);
                });
        }

        const btnAddLine = document.querySelector('#m-block-otros button.btn-link');
        if (btnAddLine) btnAddLine.style.display = isObsReadOnly ? 'none' : '';

        const itemsCounter = document.getElementById('m-man-count-items');
        if (itemsCounter) itemsCounter.innerText = detalleManual.length;
    }

    function toggleDoc(idx, state) {
        docPendientes[idx].seleccionado = state;
        if (state) {
            // Autocomplete con saldo pendiente si está vacío
            if (!docPendientes[idx].cobrado) docPendientes[idx].cobrado = docPendientes[idx].saldo_ant;
        } else {
            docPendientes[idx].cobrado = 0;
        }
        renderDetalles();
        recalcularTotales();
    }

    function actualizarMontoDoc(idx, el) {
        const crudo = parseFloat(el.value) || 0;
        let v = Math.max(0, crudo);
        const max = docPendientes[idx].saldo_ant;

        if (v > max) {
            v = max;
            el.value = max.toFixed(2);
            // Pequeño toast de aviso para mejor UX
            if (typeof showToast === 'function') {
                showToast(`El monto no puede exceder el saldo ($${max.toFixed(2)})`, 'warning');
            }
        } else if (v !== crudo) {
            el.value = v > 0 ? v.toFixed(2) : ''; // se ingresó un valor negativo
        }

        docPendientes[idx].cobrado = CMG_r2(v); // centavos: lo que se ve es lo que se guarda
        recalcularTotales();
        ingActualizarObservacionesAuto(); // un documento en $0 sale del texto (no se guarda)
    }

    function agregarFilaManualIngreso() {
        detalleManual.push({ descripcion: '', monto: 0, ...ingConceptoCuentaActual() });
        renderDetalles();
        recalcularTotales();
    }

    // ── Cuenta contable por línea ─────────────────────────────────────────────
    // Cuenta por defecto = la del último concepto tocado (puede cambiarse por línea): la que
    // tiene en Configuración Contable → Ingresos y Egresos, la misma que usa el asiento.
    // - Los conceptos de cartera (Factura/Recibo de venta) no traen ninguna desde el servidor:
    //   su cuenta es la de Cuentas por Cobrar, nunca la de un renglón sin documento (ver
    //   IngresoService::getConceptosIngreso()).
    // - Con documentos ya cargados, un concepto que busca documentos (Factura de reembolso) no
    //   presta la suya: ese "último concepto tocado" es el del documento, y su cuenta sería la
    //   incorrecta para un renglón de "otros conceptos" — mejor forzar la elección explícita.
    // - Un concepto libre (Anticipo Cliente, "Otro concepto…") la presta siempre, haya o no
    //   documentos: es justo la cuenta de ese renglón (p. ej. cobrar una factura y dejar el
    //   excedente como anticipo). Antes se cortaba con cualquier documento cargado, así que el
    //   Anticipo quedaba sin cuenta y el guardado la exigía.
    function ingConceptoCuentaActual() {
        const sel = document.getElementById('m-select-concepto');
        const opt = sel ? sel.options[sel.selectedIndex] : null;
        if (!opt) return {};
        const comp = opt.dataset.comportamiento || 'GENERAL';
        if (docPendientes.length > 0 && ING_COMP_CON_DOCUMENTOS.includes(comp)) return {};
        const id = parseInt(opt.dataset.cuentaId || '0') || 0;
        if (!id) return {};
        // cuenta_auto: la puso el concepto, no el usuario (ver ingAplicarCuentaConceptoALineas).
        return { id_cuenta: id, cuenta_codigo: opt.dataset.cuentaCodigo || '', cuenta_nombre: opt.dataset.cuentaNombre || '', cuenta_auto: true };
    }

    /**
     * Lleva la cuenta del concepto recién tocado a las líneas de "Otros conceptos" sin cuenta, y
     * a las que siguen en blanco (sin descripción ni monto) con la que les dejó el concepto
     * anterior. Nunca pisa una cuenta elegida en el buscador ni la de una línea ya escrita: los
     * conceptos se combinan, así que esa línea puede ser del concepto anterior.
     */
    function ingAplicarCuentaConceptoALineas() {
        const cuenta = ingConceptoCuentaActual();
        if (!cuenta.id_cuenta) return;
        detalleManual.forEach(d => {
            const enBlanco = !String(d.descripcion || '').trim() && !(d.monto > 0);
            if (!d.id_cuenta || (d.cuenta_auto && enBlanco)) Object.assign(d, cuenta);
        });
    }

    let _ingCuentaTimer = null;
    function ingCuentaInput(input) {
        const drop = document.getElementById('m-cuenta-drop');
        const idx  = parseInt(input.dataset.idx);
        const q    = input.value.trim();
        clearTimeout(_ingCuentaTimer);
        if (q.length < 2) { drop.classList.add('d-none'); return; }
        _ingCuentaTimer = setTimeout(() => {
            fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/searchCuentasAjax?q=${encodeURIComponent(q)}`)
                .then(r => r.json())
                .then(res => {
                    drop.innerHTML = '';
                    if (!res.ok || !res.data || res.data.length === 0) {
                        drop.innerHTML = '<div class="list-group-item small text-muted">Sin resultados.</div>';
                    } else {
                        res.data.forEach(item => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'list-group-item list-group-item-action py-1 small';
                            b.innerHTML = `<strong>${item.codigo}</strong> - ${item.nombre}`;
                            // mousedown + preventDefault: selecciona antes de que el input pierda foco.
                            b.onmousedown = (e) => { e.preventDefault(); ingCuentaSelect(idx, item); };
                            drop.appendChild(b);
                        });
                    }
                    const r = input.getBoundingClientRect();
                    drop.style.left  = r.left + 'px';
                    drop.style.top   = r.bottom + 'px';
                    drop.style.width = Math.max(r.width, 280) + 'px';
                    drop.classList.remove('d-none');
                })
                .catch(() => drop.classList.add('d-none'));
        }, 250);
    }

    function ingCuentaSelect(idx, item) {
        if (detalleManual[idx]) {
            detalleManual[idx].id_cuenta     = item.id;
            detalleManual[idx].cuenta_codigo = item.codigo;
            detalleManual[idx].cuenta_nombre = item.nombre;
            detalleManual[idx].cuenta_auto   = false; // elegida a mano: ningún concepto la pisa
        }
        document.getElementById('m-cuenta-drop').classList.add('d-none');
        renderDetalles();
    }

    function ingCuentaBlur(input) {
        setTimeout(() => {
            document.getElementById('m-cuenta-drop').classList.add('d-none');
            const idx = parseInt(input.dataset.idx);
            const d = detalleManual[idx];
            if (d) input.value = d.cuenta_codigo ? `${d.cuenta_codigo} - ${d.cuenta_nombre}` : '';
        }, 150);
    }

    function eliminarFilaManualIngreso(idx) {
        detalleManual.splice(idx, 1);
        renderDetalles();
        recalcularTotales();
    }

    function actualizarManualIngresoDesc(idx, val) {
        if (detalleManual[idx]) detalleManual[idx].descripcion = val;
        ingActualizarObservacionesAuto();
    }

    function actualizarManualIngresoMonto(idx, val) {
        if (detalleManual[idx]) {
            detalleManual[idx].monto = CMG_r2(Math.max(0, parseFloat(val) || 0));
            recalcularTotales();
        }
    }

    // Formas de cobro
    function renderPagos() {
        const tbody = document.getElementById('m-tbody-pagos');
        tbody.innerHTML = '';

        if (formasPagoData.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3 small">Con una sola forma de cobro basta elegirla arriba: se agrega sola al guardar. Use <i class="bi bi-plus-lg"></i> solo si son varias.</td></tr>';
        } else {
            formasPagoData.forEach((p, idx) => {
                // Formatear referencia textual
                let textRef = p.referencia || '';
                if (p.tipo_operacion_bancaria) {
                    let prefix = p.tipo_operacion_bancaria;
                    if (p.tipo_operacion_bancaria === 'CHEQUE') {
                        prefix = `CHEQUE #${p.numero_cheque || '?'} [Fec: ${p.fecha_cobro || '?'}]`;
                    } else if (p.fecha_cobro) {
                        // Transferencia/depósito: cobrado el día del ingreso (fecha que pone el servidor al guardar).
                        prefix += ` · cobro ${p.fecha_cobro}`;
                    }
                    textRef = `[${prefix}] ` + textRef;
                }
                if (!textRef.trim()) textRef = '-';

                const tr = document.createElement('tr');
                const deleteBtn = esIngresoModoLectura 
                    ? '<i class="bi bi-lock text-muted"></i>' 
                    : `<button type="button" class="btn btn-link btn-sm text-danger p-0" onclick="eliminarFormaPago(${idx})" title="Quitar"><i class="bi bi-trash"></i></button>`;

                tr.innerHTML = `
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 me-1">${p.formaNombre}</span></td>
                    <td class="small">${textRef}</td>
                    <td class="text-end fw-bold text-success">$${p.monto.toFixed(2)}</td>
                    <td class="text-center">${deleteBtn}</td>
                `;
                tbody.appendChild(tr);
            });
        }
        recalcularSumariaCobros();
        ingActualizarObservacionesAuto(); // las formas de cobro también van en el texto
    }

    function agregarLineaCobro() {
        const combo = document.getElementById('m-add-cobro-forma');
        const formaId = combo.value;
        const selectedOpt = combo.options[combo.selectedIndex];
        const formaNombre = selectedOpt.dataset.nombre || selectedOpt.text; // sin el " — $saldo" de la etiqueta
        const tipoPadre = selectedOpt.dataset.tipo || '';

        const monto = parseFloat(document.getElementById('m-add-cobro-monto').value) || 0;
        const ref = document.getElementById('m-add-cobro-ref').value;

        if (!formaId) {
            Swal.fire('Forma de Cobro', 'Seleccione una forma de cobro.', 'warning');
            return false;
        }
        if (monto <= 0) {
            Swal.fire('Monto Inválido', 'El monto debe ser mayor a 0.00.', 'warning');
            return false;
        }

        let tipoOpBanco = null;
        let numChq = null;
        let fecChq = null;

        if (tipoPadre === 'BANCO') {
            tipoOpBanco = document.getElementById('m-add-cobro-tipo-banco').value;
            if (tipoOpBanco === 'CHEQUE') {
                numChq = document.getElementById('m-add-cobro-num-cheque').value.trim();
                fecChq = document.getElementById('m-add-cobro-fecha-cheque').value;
                if (!numChq) {
                    Swal.fire('Cheque', 'Por favor ingrese el número de cheque.', 'warning');
                    return false;
                }
                if (!fecChq) {
                    Swal.fire('Cheque', 'Por favor seleccione la fecha de cobro del cheque.', 'warning');
                    return false;
                }
                const maxFecChq = new Date(); maxFecChq.setFullYear(maxFecChq.getFullYear() + 1);
                if (new Date(fecChq + 'T00:00:00') > maxFecChq) {
                    Swal.fire('Fecha Inválida', 'La fecha de cobro del cheque no puede ser mayor a 1 año desde hoy.', 'warning');
                    return false;
                }
            }
        }

        formasPagoData.push({
            id_forma_cobro: parseInt(formaId),
            formaNombre: formaNombre,
            monto: monto,
            referencia: ref,
            tipo_operacion_bancaria: tipoOpBanco,
            numero_cheque: numChq,
            fecha_cobro: fecChq
        });

        // Reset inputs standard
        document.getElementById('m-add-cobro-monto').value = '0.00';
        document.getElementById('m-add-cobro-ref').value = '';
        // Reset bank fields
        document.getElementById('m-add-cobro-num-cheque').value = '';
        document.getElementById('m-add-cobro-fecha-cheque').value = '';

        renderPagos();
        return true;
    }

    // ── Fila de captura tomada al guardar ─────────────────────────────────────
    // Con una sola forma de cobro el usuario no necesita pulsar "+": la fila de captura ya
    // trae el monto pendiente (recalcularSumariaCobros) y, si hay favorito, la forma. Al
    // guardar, si esa fila tiene forma y monto y aún falta cubrir el total, se agrega como si
    // se hubiera pulsado "+" (misma función, mismas validaciones de cheque/banco).
    // Devuelve false solo si la fila tenía datos inválidos (el aviso ya se mostró).
    function ingTomarFilaCobroPendiente(total) {
        if (esIngresoModoLectura) return true;
        const combo = document.getElementById('m-add-cobro-forma');
        const monto = parseFloat(document.getElementById('m-add-cobro-monto').value) || 0;
        if (!combo || combo.disabled || !combo.value || monto <= 0) return true;
        const sum = formasPagoData.reduce((a, b) => a + b.monto, 0);
        if (total - sum <= 0.009) return true; // ya cuadra: no hay nada que tomar
        if (agregarLineaCobro()) return true;
        ingMostrarPestanaCobros();
        return false;
    }

    function ingMostrarPestanaCobros() {
        if (!window.bootstrap) return;
        const gen = document.getElementById('tab-ingreso-gen-btn');
        if (gen) bootstrap.Tab.getOrCreateInstance(gen).show();
        const sub = document.querySelector('a[href="#subtab-cobros"]');
        if (sub) bootstrap.Tab.getOrCreateInstance(sub).show();
    }

    function eliminarFormaPago(idx) {
        formasPagoData.splice(idx, 1);
        renderPagos();
    }

    function recalcularTotales() {
        // Documentos y "Otros conceptos" se suman juntos: ya no son excluyentes.
        let total = 0;
        docPendientes.filter(f => f.seleccionado).forEach(f => total += f.cobrado);
        detalleManual.forEach(d => total += d.monto);

        document.getElementById('m-final-total').innerText = '$ ' + total.toFixed(2);
        document.getElementById('m-sumary-total-doc').innerText = '$ ' + total.toFixed(2);

        // Propagar al sumario para actualizar el saldo restante en el input de cobro
        recalcularSumariaCobros();
    }

    function recalcularSumariaCobros() {
        let sum = 0;
        formasPagoData.forEach(p => sum += p.monto);
        const lbl = document.getElementById('m-footer-cobro-tot');
        lbl.innerText = '$ ' + sum.toFixed(2);

        // Cambiar color si iguala o difiere
        const totalDocStr = document.getElementById('m-final-total').innerText.replace('$ ', '');
        const totalDoc = parseFloat(totalDocStr) || 0;

        if (Math.abs(sum - totalDoc) < 0.009) {
            lbl.classList.remove('text-muted', 'text-danger');
            lbl.classList.add('text-success');
        } else {
            lbl.classList.remove('text-muted', 'text-success');
            lbl.classList.add('text-danger');
        }
        
        // Sugerir siempre el saldo residual que falta por liquidar
        const diff = totalDoc - sum;
        document.getElementById('m-add-cobro-monto').value = (diff > 0.009) ? diff.toFixed(2) : '0.00';
    }

    // ── Proyecto del ingreso ───────────────────────────────────────────────────
    // Un solo proyecto por ingreso; el servidor lo copia a todas las líneas del asiento. El
    // selector solo existe si la empresa tiene proyectos activos: sin él no se manda la clave y
    // el servidor conserva el proyecto que ya tenía el ingreso.
    function ingProyectoPayload() {
        const sel = document.getElementById('m-select-proyecto');
        return sel ? { id_proyecto: sel.value } : {};
    }

    /** Fija el proyecto guardado; si ya no está activo (no viene en el combo) lo agrega temporalmente. */
    function ingSeleccionarProyecto(ing) {
        const sel = document.getElementById('m-select-proyecto');
        if (!sel) return;
        const id = ing.id_proyecto ? String(ing.id_proyecto) : '';
        if (id && !sel.querySelector(`option[value="${id}"]`)) {
            const opt = new Option(ing.proyecto_nombre || ('Proyecto #' + id), id);
            opt.dataset.temporal = '1';
            sel.appendChild(opt);
        }
        sel.value = id;
    }

    // Comportamientos cuyo botón depende de que haya documentos pendientes de cobro, y los que
    // hoy los tienen (lo calcula el servidor; se refresca al abrir un ingreso nuevo).
    const ING_COMP_DOC = ['FACTURA_VENTA', 'RECIBO_VENTA', 'FACTURA_REEMBOLSO'];
    let ingCompConPendientes = <?= json_encode(array_values($comportamientosConPendientes ?? [])) ?>;

    function ingActualizarBotonesPendientes() {
        const idElegido = document.getElementById('m-select-concepto')?.value || '';
        document.querySelectorAll('.concepto-ingreso-btn').forEach(btn => {
            const comp = btn.dataset.comportamiento || 'GENERAL';
            if (!ING_COMP_DOC.includes(comp)) return;
            // El concepto de un ingreso ya guardado que se está viendo no se esconde.
            const elegido = idElegido !== '' && btn.dataset.id == idElegido;
            btn.classList.toggle('d-none', !ingCompConPendientes.includes(comp) && !elegido);
        });
    }

    function ingRefrescarConceptosConPendientes() {
        return fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/conceptosConPendientesAjax`)
            .then(r => r.json())
            .then(res => {
                if (res && res.ok && Array.isArray(res.comportamientos)) {
                    ingCompConPendientes = res.comportamientos;
                    ingActualizarBotonesPendientes();
                }
            })
            .catch(() => {}); // sin respuesta se queda lo que calculó la página
    }

    function abrirModalIngreso(desdeVer = false) {
        // Ingreso nuevo: volver a preguntar qué conceptos tienen documentos pendientes (al ver uno
        // guardado no, para no esconder el botón de su propio concepto mientras se carga).
        if (!desdeVer) ingRefrescarConceptosConPendientes();
        if (!desdeVer) ingMostrarConceptoDocumento(null); // quita el concepto inactivo del documento anterior
        // Reset form UI
        document.getElementById('modalIngresoTitulo').textContent = 'Registrar Nuevo Ingreso';
        const iconEl = document.getElementById('modalIngresoIcono');
        if (iconEl) iconEl.className = 'bi bi-wallet2 text-primary me-2';
        
        const btnGuardar = document.getElementById('btnGuardarIngreso');
        if (btnGuardar) {
            btnGuardar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar';
            btnGuardar.classList.remove('d-none');
        }
        document.getElementById('ing-bloqueo-aviso')?.classList.add('d-none');
        document.getElementById('formIngresoModal').reset();
        // Quitar la serie "prestada" que pudo inyectar seleccionarSerieDocumentoIngreso() al abrir
        // un documento cuyo punto ya no está en el combo: un ingreso NUEVO solo puede emitirse
        // con las series activas que renderizó el servidor.
        document.querySelectorAll('#m-select-punto option[data-temporal]').forEach(o => o.remove());
        document.querySelectorAll('#m-select-proyecto option[data-temporal]').forEach(o => o.remove());
        document.getElementById('m-input-id').value = '';
        document.getElementById('m-input-id-cliente').value = '';
        document.getElementById('m-recibo-de-input').value = '';
        document.getElementById('m-input-recibo-de').value = '';
        document.getElementById('m-input-id-recibo-cliente').value = '';

        const boxSaldoIng = document.getElementById('ing-saldo-forma');
        if (boxSaldoIng) { boxSaldoIng.classList.add('d-none'); boxSaldoIng.innerHTML = ''; }

        // Reset pestaña Asiento contable (placeholder para registros nuevos)
        if (_ingAsientoTab) _ingAsientoTab.limpiar();

        // Un ingreso nuevo aún no tiene asiento contable: ocultar la pestaña hasta que se guarde.
        const tabCntLiIng = document.getElementById('tab-ingreso-cnt-li');
        if (tabCntLiIng) tabCntLiIng.classList.add('d-none');
        document.getElementById('tab-ingreso-gen-btn')?.click();

        // DESBLOQUEAR TODOS LOS CONTROLES (Limpia estado previo de anulado)
        const fieldsToUnlock = [
            'm-input-fecha', 'm-select-concepto',
            'm-recibo-de-input',
            'm-input-observaciones', 'm-select-proyecto',
            'm-manual-desc', 'm-manual-monto',
            'm-add-cobro-forma', 'm-add-cobro-monto', 'm-add-cobro-ref',
            'm-add-cobro-tipo-banco', 'm-add-cobro-num-cheque', 'm-add-cobro-fecha-cheque'
        ];
        fieldsToUnlock.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = false;
        });

        // Habilitar todos los botones de agregar/eliminar que se ocultaron
        document.querySelectorAll('#modalNuevoIngreso button').forEach(b => b.classList.remove('d-none'));

        document.getElementById('btnGuardarIngreso').classList.remove('d-none');
        document.getElementById('m-container-footer-ver').classList.add('d-none');
        document.getElementById('btnPdfIngreso').classList.add('d-none');
        document.getElementById('btnExcelIngreso').classList.add('d-none');
        document.getElementById('btnCorreoIngreso').classList.add('d-none');

        document.getElementById('m-input-fecha').value = CMG_fechaLocal();

        docPendientes = [];
        detalleManual = [];
        formasPagoData = [];
        clientesCargados = {};
        esIngresoModoLectura = false;
        ingObsAuto = true; // ingreso nuevo: Observaciones se completa sola (ver ingGenerarObservaciones)
        actualizarInfoClientesCargados();

        // Aplicar preferencias/favoritos del usuario
        if (typeof window.aplicarFavoritosModal === 'function') {
            window.aplicarFavoritosModal('#modalNuevoIngreso');
        }

        const comboPunto = document.getElementById('m-select-punto');
        if (comboPunto) {
            syncIngresoSecuencial(comboPunto.value);
        }

        document.getElementById('m-select-concepto').value = '';
        sincronizarBotonesConcepto('');
        setConceptoBotonesDisabled(false);
        manejarCambioConceptoIngreso(document.getElementById('m-select-concepto'));
        renderPagos();

        // Reset Tab activa a 'General'
        const tabTrigger = document.querySelector('#tabsModalIngreso a[href="#m-tab-general"]');
        if (tabTrigger) {
            const tab = new bootstrap.Tab(tabTrigger);
            tab.show();
        }
        // Reset sub-tab activa a 'Detalles'
        const subTabTrigger = document.querySelector('a[href="#subtab-detalles"]');
        if (subTabTrigger) {
            const stab = new bootstrap.Tab(subTabTrigger);
            stab.show();
        }

        // getOrCreateInstance (no `new`): si el modal ya está abierto —al recargarlo tras guardar—
        // reutiliza la instancia y show() no hace nada, en vez de crear otra con su propio fondo.
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNuevoIngreso'));
        modal.show();
    }

    // Un solo guardado a la vez: sin este candado, un doble clic durante la verificación del
    // periodo (await) mandaba dos guardados y, con un cobro parcial, se registraban dos ingresos
    // (el botón se deshabilitaba recién después de esa espera).
    let ingGuardando = false;
    async function guardarIngreso() {
        if (ingGuardando) return;
        ingGuardando = true;
        const btnG = document.getElementById('btnGuardarIngreso');
        if (btnG) btnG.disabled = true;
        try {
            await guardarIngresoInterno();
        } finally {
            // Si algo terminó sin mostrar otro mensaje, no dejar colgado el aviso "Guardando…".
            if (Swal.isLoading()) Swal.close();
            ingGuardando = false;
            if (btnG) btnG.disabled = false;
        }
    }

    async function guardarIngresoInterno() {
        const tipo   = document.getElementById('m-input-tipo-ingreso').value;
        const idConc = document.getElementById('m-select-concepto').value;
        const reciboDe = document.getElementById('m-recibo-de-input').value.trim();

        const data = {
            id:                 document.getElementById('m-input-id').value,
            fecha_emision:      document.getElementById('m-input-fecha').value,
            id_establecimiento: document.getElementById('m-id-establecimiento').value,
            establecimiento:    document.getElementById('m-txt-establecimiento').value,
            punto_emision:      document.getElementById('m-txt-punto').value,
            id_punto_emision:   document.getElementById('m-select-punto').value,
            secuencial:         document.getElementById('m-input-secuencial').value,
            tipo_ingreso:       tipo,
            observaciones:      document.getElementById('m-input-observaciones').value,
            ...ingProyectoPayload(),
            id_cliente:         null, // se llena abajo solo cuando hay un único cliente de referencia
            id_ingreso_concepto: idConc,
            recibo_de:          reciboDe,
            id_recibo_cliente:  document.getElementById('m-input-id-recibo-cliente').value || null,
            detalles:           [],
            pagos:              formasPagoData
        };

        if (data.fecha_emision > CMG_fechaLocal()) {
            Swal.fire('Fecha Inválida', 'La fecha de emisión no puede ser posterior a la fecha actual.', 'warning');
            return;
        }

        if (!reciboDe) {
            Swal.fire('Campo Obligatorio', 'El campo "Recibo de" es obligatorio.', 'warning');
            return;
        }

        if (!data.secuencial) {
            Swal.fire('Campo Obligatorio', 'Falta secuencial.', 'warning');
            return;
        }

        if (!data.id_ingreso_concepto) {
            Swal.fire('Concepto Requerido', 'Seleccione un concepto.', 'warning');
            return;
        }

        // Documentos pendientes (Factura/Recibo/Factura reembolso) y "Otros conceptos"
        // (líneas manuales) se combinan en el mismo ingreso: ya no son excluyentes.
        const docsSel = docPendientes.filter(f => f.seleccionado && f.cobrado > 0);
        const manualCon = detalleManual.filter(d => d.descripcion.trim() !== '' || d.monto > 0);

        if (docsSel.length === 0 && manualCon.length === 0) {
            Swal.fire('Atención', 'Agregue al menos un documento pendiente o un concepto/ítem manual.', 'warning');
            return;
        }

        if (manualCon.some(d => d.monto <= 0)) {
            Swal.fire('Atención', 'Todos los montos en la cuadrícula de "Otros conceptos" deben ser superiores a cero.', 'warning');
            return;
        }

        // Si se mezcla un documento de módulo con líneas manuales, cada línea manual debe
        // traer SU PROPIA cuenta contable: si no, heredaría por defecto la cuenta "oficial"
        // del último concepto tocado (p. ej. Cuentas por Cobrar de la factura), clasificando
        // mal un ingreso que no tiene nada que ver con esa cartera.
        if (docsSel.length > 0 && manualCon.length > 0) {
            const sinCuenta = manualCon.find(d => !d.id_cuenta);
            if (sinCuenta) {
                Swal.fire('Falta cuenta contable', `Indique la cuenta contable de la línea "${sinCuenta.descripcion || 'Otros conceptos'}": al combinarla con un documento (factura, recibo, etc.) no se puede asumir una cuenta por defecto.`, 'warning');
                return;
            }
        }

        manualCon.forEach(d => {
            data.detalles.push({
                tipo_documento: 'OTRO',
                descripcion: d.descripcion,
                monto_documento: d.monto,
                saldo_anterior: d.monto,
                monto_cobrado: d.monto,
                saldo_actual: 0,
                id_cuenta_contable: d.id_cuenta || null
            });
        });

        docsSel.forEach(s => {
            if (Array.isArray(s.items) && s.items.length > 0) {
                // Un renglón por ítem cobrado (mismo documento de referencia; el saldo se calcula por SUMA)
                s.items.forEach(it => {
                    if ((it.cobrado || 0) <= 0) return;
                    const tItem = it.total || it.cobrado;
                    data.detalles.push({
                        tipo_documento:          s.tipo_documento || 'FACTURA',
                        id_referencia_documento: s.id,
                        numero_documento:        s.numero,
                        fecha_documento:         s.fecha || '',
                        descripcion:             `${s.numero} · ${it.desc}`,
                        monto_documento:         tItem,
                        saldo_anterior:          tItem,
                        monto_cobrado:           it.cobrado,
                        saldo_actual:            Math.max(0, tItem - it.cobrado)
                    });
                });
            } else {
                data.detalles.push({
                    tipo_documento:          s.tipo_documento || 'FACTURA',
                    id_referencia_documento: s.id,
                    numero_documento:        s.numero,
                    fecha_documento:         s.fecha || '',
                    monto_documento:         s.monto_doc,
                    saldo_anterior:          s.saldo_ant,
                    monto_cobrado:           s.cobrado,
                    saldo_actual:            s.saldo_ant - s.cobrado
                });
            }
        });

        // Cada línea viaja en 2 decimales —lo mismo que se ve en pantalla y lo que guarda la
        // BD— y el total es la suma de esas líneas ya redondeadas. Si viajaban con más
        // decimales, la BD redondeaba cada una por su lado y lo cobrado a la factura (que
        // Cuentas por Cobrar suma línea a línea) quedaba un centavo distinto del total.
        data.detalles.forEach(d => {
            ['monto_documento', 'saldo_anterior', 'monto_cobrado', 'saldo_actual'].forEach(k => {
                d[k] = CMG_r2(parseFloat(d[k]) || 0);
            });
        });
        data.monto_total = CMG_r2(data.detalles.reduce((a, b) => a + b.monto_cobrado, 0));

        // Formas de cobro: la fila de captura (forma + monto) se toma sola si el usuario no
        // pulsó "+"; solo con varias formas hace falta agregarlas a la lista.
        if (!ingTomarFilaCobroPendiente(data.monto_total)) return;
        data.pagos = formasPagoData;
        // renderPagos() pudo actualizar el texto automático de observaciones con la forma tomada.
        data.observaciones = document.getElementById('m-input-observaciones').value;

        const sumPagos = formasPagoData.reduce((a, b) => a + b.monto, 0);
        const faltaCobro = +(data.monto_total - sumPagos).toFixed(2);
        if (Math.abs(faltaCobro) > 0.01) {
            ingMostrarPestanaCobros();
            let msg;
            if (faltaCobro > 0 && formasPagoData.length === 0) {
                msg = `Elija la forma de cobro del ingreso ($${data.monto_total.toFixed(2)}) en la pestaña "Formas de Cobro".`;
            } else if (faltaCobro > 0) {
                msg = `Faltan $${faltaCobro.toFixed(2)} por asignar a una forma de cobro (cobros $${sumPagos.toFixed(2)} de $${data.monto_total.toFixed(2)}).`;
            } else {
                msg = `Las formas de cobro ($${sumPagos.toFixed(2)}) superan el total del ingreso ($${data.monto_total.toFixed(2)}) en $${(-faltaCobro).toFixed(2)}.`;
            }
            Swal.fire('Formas de cobro', msg, 'warning');
            return;
        }

        // ── Validar fecha de emisión vs fechas de documentos ──────────────────
        for (const d of docsSel) {
            if (d.fecha && data.fecha_emision < d.fecha) {
                const fEmision  = data.fecha_emision.split('-').reverse().join('/');
                const fDoc      = d.fecha.split('-').reverse().join('/');
                Swal.fire({
                    icon: 'warning',
                    title: 'Fecha inválida',
                    html: `La fecha de emisión <strong>${fEmision}</strong> no puede ser anterior a la fecha del documento <strong>${d.numero}</strong> (${fDoc}).`
                });
                return;
            }
        }

        // Desde aquí todo va al servidor (periodo, guardado, asiento y recarga del ingreso): se avisa
        // para que el usuario no quede sin respuesta hasta el mensaje final. Cualquier Swal posterior
        // (error, pregunta "Registrar nuevo", toast) reemplaza este aviso.
        ingMostrarGuardando(!data.id);

        // ── Validar periodo contable ───────────────────────────────────────────
        try {
            const periodoRes = await fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/verificarPeriodoAjax?fecha=${encodeURIComponent(data.fecha_emision)}`);
            const periodoJson = await periodoRes.json();
            if (!periodoJson.ok) {
                Swal.fire({ icon: 'error', title: 'Periodo Contable Cerrado', text: periodoJson.mensaje });
                return;
            }
        } catch (e) {
            Swal.fire('Error', 'No se pudo verificar el periodo contable. Intente nuevamente.', 'error');
            return;
        }

        const btn = document.getElementById('btnGuardarIngreso');
        const oldHtml = btn.innerHTML;
        const eraNuevo = !data.id; // "Registrar nuevo" se ofrece solo al crear, no al actualizar
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Procesando...';

        return fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/guardarAjax`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'data=' + encodeURIComponent(JSON.stringify(data))
            })
            .then(r => r.json())
            .then(res => {
                if (res.ok) {
                    // Actualizar el registro en el listado (misma página, orden y filtros)
                    ING_mostrarRegistroGuardado(res.id, res.fila);

                    // El modal NO se cierra: se recarga en el mismo lugar con el ingreso ya guardado
                    // (número asignado, botones de PDF/correo, pestaña Asiento), para seguir
                    // trabajando sobre él. abrirModalIngreso() usa getOrCreateInstance, así que el
                    // show() sobre el modal ya abierto no duplica el fondo.
                    // Se ESPERA la recarga: hasta que m-input-id tiene el id del ingreso creado, otro
                    // clic en Guardar crearía un segundo ingreso (ingGuardando lo impide mientras tanto).
                    return Promise.resolve(abrirModalIngresoVer(res.id)).then(() => {
                        btn.disabled = false;
                        btn.innerHTML = oldHtml;
                        // Ingreso nuevo ya recargado (m-input-id con el id creado): ofrecer seguir
                        // con otro en el mismo modal sin cerrar y volver a pulsar "Nuevo".
                        // Al actualizar, el aviso es el toast (va después de la recarga para no
                        // cerrar antes de tiempo el "Guardando…").
                        if (eraNuevo) ingPreguntarRegistrarOtro(res.mensaje);
                        else Toast.fire({ icon: 'success', title: res.mensaje });
                    }, () => {
                        // Guardado pero sin poder recargarlo: se oculta Guardar para no crear otro.
                        btn.classList.add('d-none');
                        btn.innerHTML = oldHtml;
                        Swal.fire('Ingreso guardado', 'El ingreso se registró, pero no se pudo volver a abrir. Ábralo desde el listado para seguir trabajando en él.', 'warning');
                    });
                }
                btn.disabled = false;
                btn.innerHTML = oldHtml;
                Swal.fire('Error', res.mensaje, 'error');
            })
            .catch(e => {
                btn.disabled = false;
                btn.innerHTML = oldHtml;
                Swal.fire('Error de Red', e.message, 'error');
            });
    }

    // Aviso bloqueante mientras el guardado va al servidor (el spinner del botón solo no se nota).
    function ingMostrarGuardando(nuevo) {
        Swal.fire({
            title: nuevo ? 'Guardando ingreso…' : 'Actualizando ingreso…',
            text: 'Por favor espere.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });
    }

    // Tras crear un ingreso: "Registrar nuevo" limpia el modal (abrirModalIngreso) para empezar
    // uno nuevo en el acto; "Seguir en este" deja abierto el recién guardado (PDF, correo, asiento);
    // "Cerrar" cierra el modal del ingreso y vuelve al listado.
    function ingPreguntarRegistrarOtro(mensaje) {
        Swal.fire({
            icon: 'success',
            title: mensaje || 'Ingreso guardado',
            text: '¿Desea registrar un nuevo ingreso o seguir en este?',
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonText: '<i class="bi bi-plus-circle me-1"></i> Registrar nuevo',
            cancelButtonText: 'Seguir en este',
            denyButtonText: '<i class="bi bi-x-lg me-1"></i> Cerrar',
            denyButtonColor: '#6c757d',
            reverseButtons: true,
            allowOutsideClick: false
        }).then(r => {
            if (r.isConfirmed) abrirModalIngreso();
            else if (r.isDenied) bootstrap.Modal.getInstance(document.getElementById('modalNuevoIngreso'))?.hide();
        });
    }

    function abrirPdfIngreso() {
        const id = document.getElementById('m-input-id').value;
        if (!id) return;
        CMG_pdfDocumento(`<?= BASE_URL ?>/<?= $rutaModulo ?>/pdf?id=${id}&_=${Date.now()}`);
    }

    function exportarExcelIngreso() {
        const id = document.getElementById('m-input-id').value;
        if (!id) return;
        const url = `<?= BASE_URL ?>/<?= $rutaModulo ?>/exportarExcelAjax?id=${id}`;
        CMG_descargar(url);
    }

    async function enviarCorreoIngreso() {
        const id = document.getElementById('m-input-id').value;
        if (!id) return;
        const emailPrecargado = document.getElementById('btnCorreoIngreso').dataset.email || '';
        const { value: correo } = await Swal.fire({
            title: 'Enviar comprobante',
            input: 'email',
            inputLabel: 'Correo del destinatario',
            inputPlaceholder: 'cliente@correo.com',
            inputValue: emailPrecargado,
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-envelope me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            target: document.getElementById('modalNuevoIngreso'),
            inputValidator: (v) => {
                if (!v || !v.trim()) return 'Ingrese un correo.';
                if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v.trim())) return 'Correo no válido.';
            }
        });
        if (correo === undefined) return; // cancelado

        Swal.fire({ title: 'Enviando…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correo', correo || '');
            const res = await fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/enviarCorreoAjax`, { method: 'POST', body: fd });
            const json = await res.json();
            Swal.fire({ icon: json.ok ? 'success' : 'error', title: json.ok ? 'Enviado' : 'Atención', text: json.mensaje });
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo enviar el correo.' });
        }
    }

    function abrirModalIngresoVer(id) {
        return fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/getIngresoAjax?id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    Swal.fire('Error', res.mensaje, 'error');
                    return;
                }
                const ing = res.data;
                const esAnulado = (ing.estado === 'anulado');
                // Periodo contable cerrado (lo calcula el servidor con la misma regla que
                // aplica al guardar/anular): el modal abre en solo lectura y avisa el motivo,
                // en vez de dejar editar y rechazar recién al pulsar Actualizar.
                const periodoCerrado = (ing.periodo_cerrado === true || ing.periodo_cerrado === 't' || ing.periodo_cerrado === 1 || ing.periodo_cerrado === '1');
                const soloLectura = esAnulado || periodoCerrado;
                esIngresoModoLectura = soloLectura; // Propagar estado globalmente

                abrirModalIngreso(true); // Resets all, variables and resets fields to enabled
                esIngresoModoLectura = soloLectura; // abrirModalIngreso() lo reinicia a false
                ingObsAuto = false; // no pisar las observaciones guardadas; se decide tras hidratar
                document.getElementById('tab-ingreso-cnt-li')?.classList.remove('d-none'); // Registro guardado: sí mostrar Asiento contable

                // Cambiar estética según estado
                document.getElementById('modalIngresoTitulo').textContent = soloLectura ? `Ver Ingreso #${ing.numero_ingreso}` : `Editar Ingreso #${ing.numero_ingreso}`;
                const iconEl = document.getElementById('modalIngresoIcono');
                if (iconEl) iconEl.className = soloLectura ? 'bi bi-eye text-primary me-2' : 'bi bi-pencil-square text-primary me-2';
                
                document.getElementById('m-input-id').value = ing.id;
                document.getElementById('btnPdfIngreso').classList.remove('d-none');
                document.getElementById('btnExcelIngreso').classList.remove('d-none');
                const _btnCorreo = document.getElementById('btnCorreoIngreso');
                _btnCorreo.classList.remove('d-none');
                _btnCorreo.dataset.email = ing.cliente_email || ing.recibo_cliente_email || '';
                document.getElementById('m-input-fecha').value = ing.fecha_emision;
                // Mostrar la serie (punto) original del documento, sin disparar el cálculo del siguiente
                // secuencial (inyecta una opción temporal si esa serie ya no está en el combo).
                seleccionarSerieDocumentoIngreso(ing);
                document.getElementById('m-input-secuencial').value = String(ing.secuencial ?? '').padStart(9, '0');

                // Poblar "Recibo de"
                const reciboDe = ing.recibo_de || ing.cliente_nombre || '';
                document.getElementById('m-recibo-de-input').value       = reciboDe;
                document.getElementById('m-input-recibo-de').value       = reciboDe;
                document.getElementById('m-input-id-recibo-cliente').value = ing.id_recibo_cliente || '';

                const comp = ing.tipo_ingreso || 'GENERAL';
                document.getElementById('m-input-tipo-ingreso').value = comp;
                ingMostrarConceptoDocumento(ing.concepto_documento); // concepto inactivo: igual se muestra
                document.getElementById('m-select-concepto').value = ing.id_ingreso_concepto;
                sincronizarBotonesConcepto(ing.id_ingreso_concepto);
                document.getElementById('m-input-observaciones').value = ing.observaciones || '';
                ingSeleccionarProyecto(ing);

                if (soloLectura) {
                    // Modo estrictamente solo lectura: anulado o periodo contable cerrado
                    document.getElementById('m-select-concepto').disabled = true;
                    setConceptoBotonesDisabled(true);
                    document.getElementById('m-recibo-de-input').disabled = true;
                    document.getElementById('m-input-observaciones').disabled = true;
                    const selProy = document.getElementById('m-select-proyecto');
                    if (selProy) selProy.disabled = true;
                    document.getElementById('m-input-fecha').disabled = true;
                    document.getElementById('m-select-punto').disabled = true;

                    document.getElementById('btnGuardarIngreso').classList.add('d-none');
                    document.getElementById('m-container-footer-ver').classList.add('d-none'); // sin Anular
                    if (esAnulado) {
                        document.getElementById('modalIngresoTitulo').innerHTML += ' <span class="badge bg-danger ms-2">ANULADO</span>';
                    }
                    if (periodoCerrado) {
                        document.getElementById('modalIngresoTitulo').innerHTML += ' <span class="badge bg-warning text-dark ms-2">PERIODO CERRADO</span>';
                        const aviso = document.getElementById('ing-bloqueo-aviso');
                        const avisoTxt = document.getElementById('ing-bloqueo-aviso-texto');
                        if (avisoTxt) avisoTxt.textContent = esAnulado
                            ? 'Este ingreso está anulado y su periodo contable está cerrado: es de solo lectura.'
                            : 'El periodo contable de este ingreso está cerrado: es de solo lectura, no puede editarse ni anularse. Para corregirlo, reabra el periodo en Contabilidad → Periodos Contables o registre el ajuste en un periodo abierto.';
                        aviso?.classList.remove('d-none');
                    }
                } else {
                    // EDITABLE (periodo abierto y no anulado): todo se puede corregir —fecha,
                    // "Recibo de", observaciones, documentos cobrados y sus montos, otros
                    // conceptos y formas de cobro— salvo la identidad del documento: serie,
                    // secuencial y concepto de cabecera. El servidor vuelve a validar el
                    // periodo (original y nuevo) y el saldo real de cada documento al guardar.
                    const btnGuardar = document.getElementById('btnGuardarIngreso');
                    btnGuardar.classList.remove('d-none');
                    btnGuardar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Actualizar';
                    document.getElementById('m-container-footer-ver').classList.remove('d-none');

                    document.getElementById('m-select-punto').disabled = true;
                    document.getElementById('m-select-concepto').disabled = true;
                    setConceptoBotonesModoEdicion(); // solo el concepto activo, para agregar más documentos del mismo tipo
                    document.getElementById('m-input-secuencial').disabled = true;

                    document.getElementById('m-input-fecha').disabled = false;
                    document.getElementById('m-input-observaciones').disabled = false;
                    document.getElementById('m-recibo-de-input').disabled = false;
                }

                // Hidratar Pagos para render dinámico
                formasPagoData = (ing.pagos || []).map(p => ({
                    id_forma_cobro: p.id_forma_cobro,
                    formaNombre: p.forma_cobro_nombre,
                    monto: parseFloat(p.monto),
                    referencia: p.referencia,
                    tipo_operacion_bancaria: p.tipo_operacion_bancaria,
                    numero_cheque: p.numero_cheque,
                    fecha_cobro: p.fecha_cobro
                }));

                // Documentos (Factura/Recibo/Factura reembolso) y "Otros conceptos" ya no son
                // excluyentes: un ingreso guardado puede traer ambos a la vez. Se separan por
                // tipo_documento y se hidratan los dos bloques juntos.
                document.getElementById('m-input-id-cliente').value = ing.id_cliente || '';

                detalleManual = (ing.detalles || [])
                    .filter(d => (d.tipo_documento || 'OTRO') === 'OTRO')
                    .map(d => ({
                        descripcion: d.descripcion || 'Detalle',
                        monto: parseFloat(d.monto_cobrado),
                        id_cuenta: d.id_cuenta_contable ? parseInt(d.id_cuenta_contable) : 0,
                        cuenta_codigo: d.cuenta_codigo || '',
                        cuenta_nombre: d.cuenta_nombre || ''
                    }));
                // Línea guardada sin cuenta (migrada): se muestra la del concepto, que es la que
                // usa el asiento para ella.
                ingAplicarCuentaConceptoALineas();

                // Reconstruir docPendientes agrupando por documento (varias filas = cobro por ítems)
                docPendientes = [];
                const _grupos = {};
                (ing.detalles || []).filter(d => (d.tipo_documento || 'OTRO') !== 'OTRO').forEach(d => {
                    const tipoDoc = d.tipo_documento || 'FACTURA';
                    const key = tipoDoc + ':' + d.id_referencia_documento;
                    const prefItem = (d.numero_documento || '') + ' · ';
                    const esItem = (d.descripcion || '').startsWith(prefItem);
                    if (!_grupos[key]) {
                        _grupos[key] = {
                            id:             d.id_referencia_documento,
                            tipo_documento: tipoDoc,
                            numero:         d.numero_documento,
                            fecha:          d.fecha_documento || '',
                            cliente_nombre: d.cliente_nombre || '',
                            monto_doc:      0,
                            saldo_ant:      0,
                            cobrado:        0,
                            items:          [],
                            _hasItems:      false,
                            seleccionado:   true
                        };
                        docPendientes.push(_grupos[key]);
                    }
                    const g = _grupos[key];
                    g.monto_doc += parseFloat(d.monto_documento || 0);
                    g.saldo_ant += parseFloat(d.saldo_anterior || 0);
                    g.cobrado   += parseFloat(d.monto_cobrado || 0);
                    if (esItem) {
                        g._hasItems = true;
                        g.items.push({ desc: (d.descripcion || '').slice(prefItem.length) || d.numero_documento, cobrado: parseFloat(d.monto_cobrado || 0), total: parseFloat(d.monto_documento || 0) });
                    }
                    if (d.id_cliente) clientesCargados[d.id_cliente] = d.cliente_nombre || '';
                });
                // Los documentos sin renglones de ítem se muestran como documento simple
                docPendientes.forEach(g => { if (!g._hasItems) g.items = null; delete g._hasItems; });

                // Rellenar la cuenta contable del concepto en líneas manuales sin cuenta propia
                // (mismo fix que manejarCambioConceptoIngreso): al ABRIR un ingreso ya guardado,
                // el concepto se fija por código y el select queda deshabilitado — nunca dispara
                // ese handler, así que las líneas OTRO que nunca tuvieron cuenta persistida
                // (registros de antes de esta corrección, o sin match en la inferencia por
                // descripción) se quedaban sin cuenta al editar.
                if (docPendientes.length === 0) {
                    const cuentaEd = ingConceptoCuentaActual();
                    if (cuentaEd.id_cuenta) {
                        detalleManual.forEach(d => {
                            if (!d.id_cuenta) {
                                d.id_cuenta = cuentaEd.id_cuenta;
                                d.cuenta_codigo = cuentaEd.cuenta_codigo;
                                d.cuenta_nombre = cuentaEd.cuenta_nombre;
                            }
                        });
                    }
                }

                // Observaciones automáticas al editar: siguen completándose solas únicamente si lo
                // guardado es justo el texto automático (nadie lo reescribió); un texto propio —o
                // vacío, como los ingresos anteriores a esta función— no se toca.
                const obsGuardada = (ing.observaciones || '').trim();
                ingObsAuto = !soloLectura && obsGuardada !== '' && obsGuardada === ingGenerarObservaciones();

                actualizarInfoClientesCargados();
                renderDetalles();
                renderPagos();
                recalcularTotales();

                // Solo lectura (anulado o periodo cerrado): forzar desactivación de inputs tras renderizado dinámico
                if (soloLectura) {
                    document.querySelectorAll('.chk-sel-doc, .input-monto-cobrar').forEach(el => el.disabled = true);
                }

                // Bloquear adición de cobros en solo lectura
                if (soloLectura) {
                    document.getElementById('m-add-cobro-forma').disabled = true;
                    document.getElementById('m-add-cobro-monto').disabled = true;
                    document.getElementById('m-add-cobro-ref').disabled = true;
                    document.querySelectorAll('#subtab-cobros button').forEach(b => b.classList.add('d-none'));
                }

                // Cargar el asiento contable generado para este ingreso
                cargarAsientoContableIngreso(ing.id);
            });
    }

    // ── Pestaña Asiento contable ──────────────────────────────────────────────
    // Componente compartido (public/js/modulos/asiento_contable_tab.js): muestra el asiento del
    // ingreso y —con permiso de actualizar en Asientos Contables— permite corregirlo y guardarlo,
    // validando que siga cuadrando contra el monto del ingreso.
    let _ingAsientoTab = null;

    function ingAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!document.getElementById('ing-asiento-tbody')) return null;
        if (!_ingAsientoTab && typeof window.crearAsientoTab === 'function') {
            _ingAsientoTab = window.crearAsientoTab({
                prefijo: 'ing',
                moduloOrigen: 'ingreso',
                // Sin asiento: propone las líneas de las reglas contables y deja registrarlo a
                // mano (ver AsientoManualDocumentoService).
                previewUrl: `<?= BASE_URL ?>/<?= $rutaModulo ?>/getAsientoSugeridoAjax`,
                manualUrl: `<?= BASE_URL ?>/<?= $rutaModulo ?>/registrarAsientoManualAjax`,
                cuentasUrl: `<?= BASE_URL ?>/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `<?= BASE_URL ?>/modulos/asientos-contables`
            });
        }
        return _ingAsientoTab;
    }

    function cargarAsientoContableIngreso(id) {
        const tab = ingAsientoTab();
        if (tab) tab.cargar(id);
    }

    function anularIngreso() {
        const id = document.getElementById('m-input-id').value;
        if (!id) return;

        Swal.fire({
            title: '¿Está seguro?',
            text: '¿Confirma que desea ANULAR este ingreso? Esta acción revertirá los cobros aplicados.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/anularAjax`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'id=' + id
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.ok) {
                            Swal.fire('Anulado', res.mensaje, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Error', res.mensaje, 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', err.message, 'error'));
            }
        });
    }

    // Global para uso en el header/pagination
    // Global para uso en el header/pagination
    window.currentSort = '<?= $ordenCol ?>';
    window.currentDir = '<?= $ordenDir ?>';
    // Orden múltiple (Shift+clic): lista completa de criterios, en el formato que lee
    // OrdenListado en PHP. currentSort/currentDir quedan como el principal.
    window.currentSorts = <?= $ordenJson ?? '[]' ?>;
    let ING_sorter = null;
    // Página que se está viendo: al guardar, el listado se repinta en ESTA página.
    window.ING_currentPage = <?= (int) $page ?>;

    window.ING_cambiarPaginaAjax = function(pag) {
        window.ING_fetchSearch(pag);
    }

    /**
     * Tras guardar un ingreso (nuevo o editado): repinta el listado en la misma página, con
     * el mismo buscador/filtros y orden, y resalta la fila del ingreso guardado. Esa fila se
     * pone con el HTML que devolvió el servidor al guardar (el mismo partial del listado):
     * así se ve actualizada aunque el refresco fallara, y aparece arriba de todo aunque no
     * caiga en la página actual (un ingreso nuevo viendo la página 3, o uno que el filtro
     * vigente ya no incluye). En la siguiente búsqueda o cambio de página vuelve a su sitio.
     */
    async function ING_mostrarRegistroGuardado(id, filaHtml) {
        await window.ING_fetchSearch(window.ING_currentPage || 1);

        const tbody = document.getElementById('tbodyIngresos');
        if (!tbody || !id || !filaHtml) return;
        const tmp = document.createElement('tbody');
        tmp.innerHTML = filaHtml.trim();
        const fila = tmp.querySelector('tr');
        if (!fila) return;

        const actual = tbody.querySelector(`tr[data-id="${id}"]`);
        if (actual) {
            actual.replaceWith(fila);
        } else {
            // Quitar el aviso "No se encontraron ingresos" si el listado quedó vacío
            tbody.querySelector('td[colspan]')?.closest('tr')?.remove();
            tbody.prepend(fila);
        }
        fila.classList.add('fila-guardada');
        setTimeout(() => fila.classList.remove('fila-guardada'), 3000);

        // Que se vea: si quedó fuera del área visible, desplazar solo lo necesario,
        // descontando el encabezado fijo (sticky) de la tabla, que si no la taparía.
        const cont = fila.closest('.ingreso-scroll');
        if (cont) {
            const rc = cont.getBoundingClientRect();
            const rf = fila.getBoundingClientRect();
            const arriba = rc.top + cont.clientTop + (cont.querySelector('thead')?.offsetHeight || 0);
            const abajo  = rc.top + cont.clientTop + cont.clientHeight;
            if (rf.top < arriba) cont.scrollBy({ top: rf.top - arriba, behavior: 'smooth' });
            else if (rf.bottom > abajo) cont.scrollBy({ top: rf.bottom - abajo, behavior: 'smooth' });
        }
    }

    window.ING_fetchSearch = async function(page = 1) {
        const b = document.getElementById('buscarIngreso').value.trim();
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa en vez de
        // vaciarse, así no salta de alto. Se aplica aquí también para que paginar y
        // ordenar (que llaman a esta función directo) muestren que se está cargando.
        const tbody = document.getElementById('tbodyIngresos');
        if (tbody) tbody.classList.add('fm-cargando-target');

        const orden = window.CMG_ordenParam(window.currentSorts || []);
        const uri = `<?= BASE_URL ?>/<?= $rutaModulo ?>/searchAjax?b=${encodeURIComponent(b)}&page=${page}&orden=${encodeURIComponent(orden)}`;
        // Solo vale la ÚLTIMA búsqueda: la anterior se cancela y nunca pinta encima.
        if (window.ING_busquedaCtrl) window.ING_busquedaCtrl.abort();
        const ctrl = new AbortController();
        window.ING_busquedaCtrl = ctrl;
        try {
            const resp = await fetch(uri, { signal: ctrl.signal });
            const data = await resp.json();
            if (ctrl !== window.ING_busquedaCtrl) return;
            document.getElementById('tbodyIngresos').innerHTML = data.rows;
            document.getElementById('paginationContainer').innerHTML = data.pagination;
            document.getElementById('paginationInfo').innerText = data.info;
            window.ING_currentPage = page;

            // Actualizar enlaces de exportación
            const btnPdf = document.getElementById('btnExportPdf');
            const btnXls = document.getElementById('btnExportExcel');
            if (btnPdf) btnPdf.href = `<?= BASE_URL ?>/<?= $rutaModulo ?>/export-pdf?b=${encodeURIComponent(b)}&orden=${encodeURIComponent(orden)}`;
            if (btnXls) btnXls.href = `<?= BASE_URL ?>/<?= $rutaModulo ?>/export-excel?b=${encodeURIComponent(b)}&orden=${encodeURIComponent(orden)}`;

            // Los íconos (incluida la prioridad 1/2/3 del orden múltiple) los repinta
            // el motor global; aquí solo se le pide que se refresque.
            if (ING_sorter) ING_sorter.refreshIcons();
        } catch (e) {
            if (e.name !== 'AbortError') console.error(e);
        } finally {
            if (tbody && ctrl === window.ING_busquedaCtrl) tbody.classList.remove('fm-cargando-target');
        }
    }

    // Listener para Ordenamiento y Buscador con Debounce
    document.addEventListener('DOMContentLoaded', () => {
        // Ordenamiento: motor global (window.CMG_initSort, en public/js/favoritos.js).
        // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3
        // (ASC → DESC → fuera del orden), con la prioridad numerada en cada encabezado.
        // reload:false porque ING_fetchSearch repinta todo lo que depende del orden.
        ING_sorter = window.CMG_initSort('ingresos', (col, dir, sorts) => {
            window.currentSort  = col;
            window.currentDir   = dir;
            window.currentSorts = sorts;
            window.ING_fetchSearch(1);
        }, { sorts: window.currentSorts, multi: true, container: '.ingreso-scroll', reload: false });

        const inputB = document.getElementById('buscarIngreso');
        let tSearch;
        if (inputB) {
            inputB.addEventListener('input', () => {
                clearTimeout(tSearch);
                tSearch = setTimeout(() => window.ING_fetchSearch(1), 400);
            });
        }

        // Comportamiento dinámico Formas de Cobro
        const comboFormaCobro = document.getElementById('m-add-cobro-forma');
        const divBancoExtra = document.getElementById('wrapper-banco-extra');
        const comboTipoBanco = document.getElementById('m-add-cobro-tipo-banco');
        const divChequeFields = document.querySelectorAll('.div-cheque-fields');

        if (comboFormaCobro) {
            comboFormaCobro.addEventListener('change', function() {
                const opt = this.options[this.selectedIndex];
                const tipo = opt ? opt.dataset.tipo : '';
                if (tipo === 'BANCO') {
                    divBancoExtra.classList.remove('d-none');
                    if (comboTipoBanco) {
                        const opciones = ['DEPOSITO', 'TRANSFERENCIA', 'CHEQUE'];
                        const fav = (typeof APP_FAVORITOS !== 'undefined') ? APP_FAVORITOS['tipo_operacion_bancaria_default'] : null;
                        comboTipoBanco.value = opciones.includes(fav) ? fav : 'TRANSFERENCIA';
                        // Dispara 'change' para que el listener de abajo muestre/oculte los
                        // campos de cheque y favoritos.js sincronice la estrella.
                        comboTipoBanco.dispatchEvent(new Event('change'));
                    }
                } else {
                    divBancoExtra.classList.add('d-none');
                    // Operación bancaria y N° cheque/fecha ya no están anidados dentro de
                    // "divBancoExtra" (fila única): hay que ocultarlos explícitamente aquí.
                    if (comboTipoBanco) comboTipoBanco.value = 'TRANSFERENCIA';
                    divChequeFields.forEach(el => el.classList.add('d-none'));
                }
                ING_renderSaldoForma();
            });
        }

        if (comboTipoBanco) {
            comboTipoBanco.addEventListener('change', function() {
                if (this.value === 'CHEQUE') {
                    divChequeFields.forEach(el => el.classList.remove('d-none'));
                } else {
                    divChequeFields.forEach(el => el.classList.add('d-none'));
                }
            });
        }
    });

    function ING_fmtMoney(n) {
        return '$' + (parseFloat(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function ING_renderSaldoForma() {
        const combo = document.getElementById('m-add-cobro-forma');
        const box   = document.getElementById('ing-saldo-forma');
        if (!combo || !box) return;
        const opt = combo.options[combo.selectedIndex];
        // Forma sin "Mostrar saldo" (Formas de Cobro y Pago): ni se muestra ni se consulta.
        if (!opt || !opt.value || opt.dataset.mostrarSaldo === '0') { box.classList.add('d-none'); box.innerHTML = ''; return; }

        const esAnt = opt.dataset.anticipo === '1';
        if (!esAnt) {
            const saldo = parseFloat(opt.dataset.saldo || '0');
            box.className = 'small mt-1 fw-bold ' + (saldo < 0 ? 'text-danger' : 'text-success');
            box.innerHTML = '<i class="bi bi-wallet2 me-1"></i>Saldo disponible: ' + ING_fmtMoney(saldo);
            box.classList.remove('d-none');
            return;
        }

        // Anticipo: el saldo depende del cliente seleccionado
        const idCli = document.getElementById('m-input-id-recibo-cliente').value
                   || document.getElementById('m-input-id-cliente').value || '';
        if (!idCli) {
            box.className = 'small mt-1 fw-bold text-warning';
            box.innerHTML = '<i class="bi bi-info-circle me-1"></i>Selecciona el cliente para ver su saldo de anticipo.';
            box.classList.remove('d-none');
            return;
        }
        box.className = 'small mt-1 text-muted';
        box.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Consultando saldo...';
        box.classList.remove('d-none');
        fetch(`<?= BASE_URL ?>/modulos/ingresos/getSaldoAnticipoAjax?id_forma=${opt.value}&id_tercero=${idCli}`)
            .then(r => r.json())
            .then(res => {
                if (combo.value !== opt.value) return; // se eligió otra forma mientras se consultaba
                if (!res.ok) { box.className = 'small mt-1 text-danger'; box.innerHTML = res.mensaje || 'No se pudo obtener el saldo.'; return; }
                const saldo = parseFloat(res.saldo) || 0;
                box.className = 'small mt-1 fw-bold ' + (saldo < 0 ? 'text-danger' : 'text-success');
                box.innerHTML = '<i class="bi bi-person-badge me-1"></i>Saldo de anticipo del cliente: ' + ING_fmtMoney(saldo);
            })
            .catch(() => { box.className = 'small mt-1 text-danger'; box.innerHTML = 'Error al consultar el saldo.'; });
    }

    /** Escapa texto del documento (descripción, código) antes de pintarlo en el panel lateral. */
    function escPrevIng(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function abrirPrevisualizadorDoc(id, tipo) {
        const offcanvasEl = document.getElementById('offcanvasDocPreview');
        
        // Mover al Body dinámicamente si no está en la raíz, para saltar el apilamiento de modales
        if (offcanvasEl && offcanvasEl.parentNode !== document.body) {
            document.body.appendChild(offcanvasEl);
        }

        const bsOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl);
        
        const loading = document.getElementById('preview-doc-loading');
        const content = document.getElementById('preview-doc-content');
        const itemsContainer = document.getElementById('p-container-items');
        
        loading.classList.remove('d-none');
        content.classList.add('d-none');
        
        bsOffcanvas.show();
        
        let url = '';
        if (tipo === 'RECIBO_VENTA') {
            url = `<?= BASE_URL ?>/modulos/recibo-venta/getFacturaAjax?id=${id}`;
        } else if (tipo === 'FACTURA_VENTA' || tipo === 'VENTA') {
            url = `<?= BASE_URL ?>/modulos/factura-venta/getFacturaAjax?id=${id}`;
        } else if (tipo === 'FACTURA_REEMBOLSO') {
            url = `<?= BASE_URL ?>/modulos/factura-reembolso/getFacturaReembolsoAjax?id=${id}`;
        } else if (tipo === 'COMPRA') {
            url = `<?= BASE_URL ?>/modulos/compras/getCompraAjax?id=${id}`;
        } else if (tipo === 'LIQUIDACION') {
            url = `<?= BASE_URL ?>/modulos/liquidacion-compra/getLiquidacionAjax?id=${id}`;
        }
        
        fetch(url)
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    alert(res.mensaje || 'Error al obtener detalle');
                    bsOffcanvas.hide();
                    return;
                }
                
                loading.classList.add('d-none');
                content.classList.remove('d-none');
                
                let cab = null;
                let dets = [];
                let lblSujeto = '';
                let valSujeto = '';
                let badgeTipo = '';
                
                if (tipo === 'FACTURA_VENTA' || tipo === 'VENTA' || tipo === 'RECIBO_VENTA') {
                    cab = res.cabecera;
                    dets = res.detalles || [];
                    lblSujeto = 'Cliente';
                    valSujeto = cab.cliente_nombre || 'CONSUMIDOR FINAL';
                    badgeTipo = 'FACTURA DE VENTA';
                } else if (tipo === 'FACTURA_REEMBOLSO') {
                    cab = res; // getFacturaReembolsoAjax devuelve la cabecera en el nivel raíz
                    dets = res.detalles || [];
                    lblSujeto = 'Cliente';
                    valSujeto = cab.cliente_nombre || '';
                    badgeTipo = 'FACTURA DE REEMBOLSO';
                } else if (tipo === 'COMPRA') {
                    cab = res.data;
                    dets = cab.detalles || [];
                    lblSujeto = 'Proveedor';
                    valSujeto = cab.proveedor_nombre || '';
                    badgeTipo = 'FACTURA DE COMPRA';
                } else if (tipo === 'LIQUIDACION') {
                    cab = res.cabecera;
                    dets = res.detalles || [];
                    lblSujeto = 'Proveedor';
                    valSujeto = cab.proveedor_nombre || '';
                    badgeTipo = 'LIQUIDACIÓN';
                }
                
                // Asignar Encabezado
                const num = (cab.establecimiento || cab.establecimiento_prov || '') + '-' +
                            (cab.punto_emision || cab.punto_emision_prov || '') + '-' +
                            (cab.secuencial || cab.secuencial_prov || '');
                
                document.getElementById('p-txt-numero').innerText = num;
                document.getElementById('p-txt-fecha').innerText = cab.fecha_emision ? cab.fecha_emision.split('-').reverse().join('/') : '';
                document.getElementById('p-lbl-sujeto').innerText = lblSujeto;
                document.getElementById('p-txt-sujeto').innerText = valSujeto;
                document.getElementById('p-badge-tipo').innerText = badgeTipo;
                
                // Asignar Totales
                const subtotal = parseFloat(cab.total_sin_impuestos || 0);
                const total = parseFloat(cab.importe_total || 0);
                const iva = parseFloat(cab.monto_iva || 0) || (total - subtotal); // Fallback simple
                
                document.getElementById('p-txt-subtotal').innerText = `$${subtotal.toFixed(2)}`;
                document.getElementById('p-txt-iva').innerText = `$${iva.toFixed(2)}`;
                document.getElementById('p-txt-total').innerText = `$${total.toFixed(2)}`;
                
                // Renderizar Ítems
                itemsContainer.innerHTML = '';
                if (dets.length === 0) {
                    itemsContainer.innerHTML = '<div class="text-center py-3 text-muted small">Sin ítems registrados.</div>';
                } else {
                    dets.forEach(d => {
                        const cant = parseFloat(d.cantidad || 0);
                        const pUni = parseFloat(d.precio_unitario || d.costo_unitario || 0);
                        const dTotal = parseFloat(d.precio_total_sin_impuesto || d.subtotal || (cant * pUni));
                        const desc = d.descripcion || d.producto_nombre || 'Ítem';
                        const cod = d.codigo_principal || d.codigo || '';
                        
                        const card = document.createElement('div');
                        card.className = 'bg-white border rounded-3 p-2 shadow-sm';
                        card.innerHTML = `
                            <div class="d-flex justify-content-between align-items-start">
                                <div style="max-width:70%">
                                    <small class="d-block text-muted" style="font-size: 0.7rem;">${cod ? `Cod: ${escPrevIng(cod)}` : ''}</small>
                                    <strong class="d-block text-dark small text-break" style="white-space:normal;">${escPrevIng(desc)}</strong>
                                </div>
                                <div class="text-end">
                                    <span class="fw-bold text-secondary small">$${dTotal.toFixed(2)}</span>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-1 pt-1 border-top border-light" style="font-size: 0.75rem;">
                                <span class="text-muted">Cant: <strong>${cant}</strong></span>
                                <span class="text-muted">P.U: <strong>$${pUni.toFixed(4)}</strong></span>
                            </div>
                        `;
                        itemsContainer.appendChild(card);
                    });
                }
            })
            .catch(e => {
                console.error(e);
                alert('No se pudo conectar con el servidor');
                bsOffcanvas.hide();
            });
    }
</script>

<style>
    #offcanvasDocPreview {
        z-index: 6000 !important;
    }
    /* Solo el fondo del panel de detalle (va detrás del panel abierto, ambos en el body).
       Sin acotar, también subía el fondo del menú del celular por encima del menú y no se
       podía elegir nada (ver partials/offcanvas_doc_preview.php). */
    #offcanvasDocPreview.showing ~ .offcanvas-backdrop,
    #offcanvasDocPreview.show ~ .offcanvas-backdrop,
    #offcanvasDocPreview.hiding ~ .offcanvas-backdrop {
        z-index: 5990 !important;
    }
</style>

<!-- ══════════════════════════════════════════════════════════════════
     Modal Secundario: Seleccionar Documentos Pendientes
     ══════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalSelDocPendientes" tabindex="-1" aria-labelledby="modalSelDocPendientesLabel">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="modalSelDocPendientesLabel">
                    <i class="bi bi-receipt-cutoff text-primary me-2"></i> Seleccionar Documentos Pendientes de Cobro
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-0 d-flex flex-column" style="min-height: 280px; max-height: 60vh;">
                <!-- Barra de búsqueda -->
                <div class="px-3 pt-3 pb-2 border-bottom bg-light bg-opacity-50 d-flex align-items-center gap-2 flex-nowrap flex-shrink-0">
                    <div class="input-group input-group-sm flex-grow-1" style="min-width:160px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="text" id="inp-docs-buscar" class="form-control"
                               placeholder="Buscar por Nº documento, nombre de cliente o RUC..."
                               oninput="clearTimeout(window._timerDocsBuscar); window._timerDocsBuscar = setTimeout(() => buscarEnModalDocsPendientes(this.value.trim()), 350)">
                        <button type="button" class="btn btn-outline-secondary" onclick="buscarEnModalDocsPendientes(document.getElementById('inp-docs-buscar').value.trim())">
                            <i class="bi bi-search"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('inp-docs-buscar').value=''; buscarEnModalDocsPendientes('')" title="Limpiar">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                        <input type="date" id="inp-docs-fecha-desde" class="form-control form-control-sm" style="width:135px;" title="Fecha desde"
                               onchange="buscarEnModalDocsPendientes(document.getElementById('inp-docs-buscar').value.trim())">
                        <span class="text-muted small">a</span>
                        <input type="date" id="inp-docs-fecha-hasta" class="form-control form-control-sm" style="width:135px;" title="Fecha hasta"
                               onchange="buscarEnModalDocsPendientes(document.getElementById('inp-docs-buscar').value.trim())">
                    </div>
                    <div class="form-check form-switch mb-0 text-nowrap flex-shrink-0" title="Desglosa los ítems de cada documento para cobrar por ítem">
                        <input class="form-check-input" type="checkbox" role="switch" id="sdp-modo-items" onchange="toggleModoItems(this.checked)">
                        <label class="form-check-label small fw-bold text-secondary" for="sdp-modo-items"><i class="bi bi-list-check me-1"></i>Cobrar por ítems</label>
                    </div>
                </div>

                <!-- Tabla -->
                <div class="flex-grow-1 overflow-auto px-0">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.82rem;">
                        <thead class="table-light sticky-top" style="top:0; z-index:1;">
                            <tr>
                                <th class="text-center ps-2" style="width:42px;">
                                    <input type="checkbox" class="form-check-input" id="sdp-chk-todos" title="Seleccionar todos" onchange="toggleSeleccionarTodosModal(this.checked)">
                                </th>
                                <th id="sdp-th-doc" style="min-width:130px;">Nº Documento</th>
                                <th style="min-width:150px;">Cliente</th>
                                <th style="min-width:90px;">Fecha</th>
                                <th id="sdp-th-credito" style="min-width:90px;">Crédito</th>
                                <th id="sdp-th-total" class="text-end" style="min-width:90px;">Total Doc.</th>
                                <th class="text-end" style="min-width:100px;">Monto a cobrar</th>
                            </tr>
                        </thead>
                        <tbody id="sdp-tbody">
                            <tr><td colspan="7" class="text-center py-4 text-muted">
                                <span class="spinner-border spinner-border-sm me-2"></span>Cargando documentos...
                            </td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer justify-content-between bg-light border-top p-2 align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3 small text-muted">
                    <span><i class="bi bi-check2-square me-1 text-primary"></i>
                        Seleccionados: <strong id="sdp-lbl-sel" class="text-dark">0</strong>
                    </span>
                    <span><i class="bi bi-cash-coin me-1 text-success"></i>
                        Total: <strong id="sdp-lbl-total" class="text-dark">$0.00</strong>
                    </span>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i> Cancelar
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="confirmarSeleccionDocsPendientes()">
                        <i class="bi bi-plus-circle me-1"></i> Agregar seleccionados
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Offcanvas para Previsualizar Documento -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasDocPreview" aria-labelledby="offcanvasDocPreviewLabel" style="width: 420px;">
    <div class="offcanvas-header bg-light border-bottom py-2 px-3">
        <h6 class="offcanvas-title fw-bold text-primary mb-0 d-flex align-items-center" id="offcanvasDocPreviewLabel">
            <i class="bi bi-file-earmark-text me-2 fs-5"></i> Detalle del Documento
        </h6>
        <button type="button" class="btn-close btn-close-sm text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0 d-flex flex-column bg-light bg-opacity-25" style="overflow:hidden;">
        <div id="preview-doc-loading" class="text-center py-5 d-none flex-grow-1 d-flex flex-column justify-content-center">
            <div class="spinner-border spinner-border-sm text-primary mx-auto mb-2" role="status"></div>
            <div class="small text-muted">Cargando desglose...</div>
        </div>
        <div id="preview-doc-content" class="d-flex flex-column h-100 w-100">
            <!-- Encabezado Rápido -->
            <div class="bg-white p-3 border-bottom shadow-sm">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <div>
                        <span id="p-badge-tipo" class="badge bg-primary bg-opacity-10 text-primary border mb-1" style="font-size:0.65rem;">FACTURA</span>
                        <h6 id="p-txt-numero" class="fw-bold mb-0 text-dark" style="font-family:monospace; font-size: 0.95rem;">000-000-000000000</h6>
                    </div>
                    <div class="text-end">
                        <span class="small text-muted d-block" style="font-size:0.7rem;">Fecha</span>
                        <strong id="p-txt-fecha" class="small text-dark">--/--/----</strong>
                    </div>
                </div>
                <div class="mt-2 pt-2 border-top">
                    <span class="small text-muted d-block mb-0" id="p-lbl-sujeto" style="font-size:0.7rem;">Cliente / Proveedor</span>
                    <span id="p-txt-sujeto" class="small fw-medium text-dark">CONSUMIDOR FINAL</span>
                </div>
            </div>

            <!-- Listado de Ítems -->
            <div class="flex-grow-1 overflow-auto p-3" style="max-height: calc(100dvh - 260px);">
                <h6 class="small fw-bold text-muted mb-2" style="font-size:0.75rem; letter-spacing: 0.5px;">ÍTEMS DETALLADOS</h6>
                <div id="p-container-items" class="d-flex flex-column gap-2">
                    <!-- Tarjetas de ítems inyectadas aquí -->
                </div>
            </div>

            <!-- Totales Finales -->
            <div class="bg-white p-3 border-top shadow-sm mt-auto">
                <div class="d-flex justify-content-between mb-1">
                    <span class="small text-muted" style="font-size:0.75rem;">Subtotal</span>
                    <span id="p-txt-subtotal" class="small fw-medium text-dark">$0.00</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="small text-muted" style="font-size:0.75rem;">IVA</span>
                    <span id="p-txt-iva" class="small fw-medium text-dark">$0.00</span>
                </div>
                <div class="d-flex justify-content-between pt-2 border-top border-2">
                    <span class="fw-bold text-dark" style="font-size:0.85rem;">Total Documento</span>
                    <span id="p-txt-total" class="fw-bold text-primary fs-6">$0.00</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// ── Modales compartidos incluidos desde Ingresos ─────────────────────────────
// Cada uno solo se carga si el usuario puede crear en ese módulo (mismo criterio que
// los botones de la barra superior, ver $permAtajos).

// 1. Forma de Pago
if (!empty($atajos['forma_pago'])) {
    include_once MVC_APP . '/views/modulos/formas_cobros_pagos/modal_forma_pago.php';
}

// 2. Opción de Ingreso / Egreso
if (!empty($atajos['opcion'])) {
    $urlBase    = BASE_URL . '/modulos/opciones_ingreso_egreso';
    $permOIE    = $perm; // guardar permisos actuales
    $perm       = ['ver' => true, 'crear' => true, 'actualizar' => true, 'eliminar' => true, 'todo' => true];
    include_once MVC_APP . '/views/modulos/opciones_ingreso_egreso/modal_opcion.php';
    $perm = $permOIE;
}

// 3. Clientes
if (!empty($atajos['cliente'])) {
    $urlBaseClientes  = BASE_URL . '/modulos/clientes';
    include_once MVC_APP . '/views/modulos/clientes/modal_cliente.php';
}
?>

<script>
// ── Conectar botones de la barra superior del modal de Ingresos ──────────────

// Botón: Crear Forma de Pago
window.modalCrearFormaPago = function () {
    abrirModalFP();
};

// Callback tras guardar forma de pago: la agrega al combo "Forma de Cobro" (con los mismos
// data-* que las que pinta el servidor) y la deja seleccionada para usarla de inmediato.
// `info` = {tipo, aplica_en, mostrar_saldo} (ver modal_forma_pago.php).
window.onFormaPagoCreada = function (id, nombre, info) {
    info = info || {};
    const combo = document.getElementById('m-add-cobro-forma');
    const aplicaIngreso = !info.aplica_en || ['AMBAS', 'INGRESO'].includes(info.aplica_en);
    if (combo && id && aplicaIngreso) {
        let opt = [...combo.options].find(o => o.value == id);
        if (!opt) {
            const esAnt   = info.tipo === 'ANTICIPO';
            const conSaldo = !!info.mostrar_saldo && !esAnt; // forma nueva: saldo 0
            opt = document.createElement('option');
            opt.value = id;
            opt.dataset.tipo         = info.tipo || '';
            opt.dataset.anticipo     = esAnt ? '1' : '0';
            opt.dataset.nombre       = nombre;
            opt.dataset.mostrarSaldo = info.mostrar_saldo ? '1' : '0';
            opt.dataset.saldo        = conSaldo ? '0.00' : '';
            opt.textContent = nombre + (conSaldo ? ' — $0.00' : '');
            combo.appendChild(opt);
        }
        if (!combo.disabled) {
            combo.value = id;
            combo.dispatchEvent(new Event('change'));
        }
    }
    Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: aplicaIngreso ? 2500 : 3500,
        icon: aplicaIngreso ? 'success' : 'info',
        title: aplicaIngreso
            ? `Forma "${nombre}" creada y seleccionada en la forma de cobro.`
            : `Forma "${nombre}" creada, pero no aplica a Ingresos.` });
};

// Botón: Crear Opción de Ingreso (preselecciona "Ingreso" antes de abrir)
window.modalCrearOpcionIngreso = function () {
    const rdoIng = document.getElementById('oie-rdo-ingreso');
    if (rdoIng) rdoIng.checked = true;
    abrirModalOpcion();
};

// Callback tras guardar opción: agrega el nuevo botón de concepto dinámicamente.
// `cuenta` ({id, codigo, nombre} o null) es la cuenta con la que se creó el concepto.
// `aplica` ({ingreso, egreso}) dice a qué documentos aplica: si se creó solo para Egresos,
// no se agrega aquí.
window.onOpcionCreada = function (id, nombre, comportamiento, cuenta, aplica) {
    comportamiento = comportamiento || 'GENERAL';
    if (aplica && aplica.ingreso === false) {
        Swal.fire({ toast: true, position: 'top-end', icon: 'info', showConfirmButton: false, timer: 3500,
            title: `"${nombre}" se creó como opción de egreso: no aparece en Ingresos.` });
        return;
    }
    // Ingreso en solo lectura (anulado/periodo cerrado): se agrega, pero no se selecciona.
    const editable = !document.getElementById('m-recibo-de-input')?.disabled;
    const grupo  = document.getElementById('concepto-btns-group');
    const sel    = document.getElementById('m-select-concepto');
    const selGen = document.getElementById('m-select-concepto-general');

    if (sel) {
        // Agregar al select oculto (fuente de verdad del concepto seleccionado)
        const opt = document.createElement('option');
        opt.value = id;
        opt.dataset.comportamiento = comportamiento;
        // Con su cuenta, igual que los que vienen del servidor: sin esto, el concepto recién
        // creado no prellenaba su cuenta en las líneas manuales hasta recargar la página.
        if (cuenta && cuenta.id) {
            opt.dataset.cuentaId     = cuenta.id;
            opt.dataset.cuentaCodigo = cuenta.codigo || '';
            opt.dataset.cuentaNombre = cuenta.nombre || '';
        }
        opt.textContent = nombre;
        sel.appendChild(opt);
    }

    if (comportamiento === 'GENERAL') {
        // Concepto sin relación con módulos → al selector, y queda seleccionado para usarlo
        if (selGen) {
            const optG = document.createElement('option');
            optG.value = id;
            optG.textContent = nombre;
            selGen.appendChild(optG);
            if (editable && !selGen.disabled) {
                selGen.value = id;
                seleccionarConceptoGeneralIngreso(id);
            }
        }
    } else if (grupo && sel) {
        // Concepto relacionado con un módulo → botón (oculto si es de documentos y no hay
        // ninguno pendiente de cobro: misma regla que los que dibuja el servidor).
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-secondary concepto-ingreso-btn';
        btn.dataset.id = id;
        btn.dataset.comportamiento = comportamiento;
        btn.textContent = nombre;
        btn.addEventListener('click', function () { ingOnClickConceptoBtn(this); });
        // Insertar antes del selector general para conservar el orden
        if (selGen) grupo.insertBefore(btn, selGen); else grupo.appendChild(btn);
        if (ING_COMP_DOC.includes(comportamiento) && !ingCompConPendientes.includes(comportamiento)) {
            btn.classList.add('d-none');
            Swal.fire({ toast: true, position: 'top-end', icon: 'info', showConfirmButton: false, timer: 4000,
                title: `Opción "${nombre}" creada. Su botón aparece cuando haya documentos pendientes de cobro.` });
            return;
        }
        // Queda elegido, igual que si se pulsara el botón (puede abrir los documentos pendientes).
        if (editable) ingOnClickConceptoBtn(btn);
    }

    Swal.fire({ toast: true, position: 'top-end', icon: 'success', showConfirmButton: false, timer: 2500,
        title: editable ? `Opción "${nombre}" creada y seleccionada.` : `Opción "${nombre}" creada.` });
};

// window.abrirModalClienteCrear ya lo expone public/js/modulos/clientes_modal.js
// (incluido más abajo). Tras guardar el nuevo cliente, se auto-selecciona en "Recibo de".
document.addEventListener('clienteGuardado', async (ev) => {
    let ident = '';
    if (ev.detail && ev.detail.data && ev.detail.data.identificacion) ident = String(ev.detail.data.identificacion).trim();
    if (!ident || ev.detail?.nuevo === false) return; // editar un cliente no lo cambia en el ingreso
    if (!document.getElementById('modalNuevoIngreso')?.classList.contains('show')) return;
    // Un ingreso en solo lectura (anulado/periodo cerrado) no cambia de cliente.
    if (document.getElementById('m-recibo-de-input')?.disabled) return;
    try {
        const res  = await fetch(`<?= BASE_URL ?>/<?= $rutaModulo ?>/getClientesAjax?q=${encodeURIComponent(ident)}`);
        const data = await res.json();
        const lista = data.data || [];
        const match = lista.find(c => String(c.identificacion || '') === ident) || lista[0];
        if (match) seleccionarClienteReciboDe(match);
    } catch (e) {}
});
</script>
<script src="<?= BASE_URL ?>/js/modulos/asiento_contable_tab.js?v=<?= asset_ver('/js/modulos/asiento_contable_tab.js') ?>"></script>
<?php if (!empty($atajos['cliente'])): ?>
<script src="<?= BASE_URL ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>"></script>
<?php endif; ?>