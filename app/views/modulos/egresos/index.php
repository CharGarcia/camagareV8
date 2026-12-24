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
/** @var array $formasPago */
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

<style>
    .egr-header {
        flex-shrink: 0;
    }
    .egreso-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }
    .egreso-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }
    .egreso-row {
        cursor: pointer;
    }
    .egreso-row:hover {
        background-color: rgba(0, 0, 0, .04);
    }
    /* Fila del egreso recién guardado (nuevo o editado): se resalta un momento para que
       se vea en el listado qué registro cambió. */
    @keyframes eg-fila-guardada {
        from { background-color: rgba(25, 135, 84, .22); }
        to   { background-color: transparent; }
    }
    .egreso-row.fila-guardada > td {
        animation: eg-fila-guardada 3s ease-out;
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

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="egr-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-cash-stack me-1 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
    <div class="d-flex gap-2">
        <?php if ($perm['crear']): ?>
            <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="abrirModalEgreso()">
                <i class="bi bi-plus-lg me-1"></i> Nuevo
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar: texto libre (sin sugerencias), embudo que abre el modal de
            // filtros y chips dentro de la caja. Las claves (key) deben existir en los mapas
            // de EgresoRepository::getListado().
            $etiquetasTipoEgreso = [
                'COMPRA'                  => 'Compra',
                'LIQUIDACION'             => 'Liquidación de compra',
                'IMPORTACION_FACTURA'     => 'Importación',
                'ROL'                     => 'Rol de pago',
                'QUINCENA'                => 'Quincena',
                'PRESTAMO'                => 'Préstamo',
                'ANTICIPO'                => 'Anticipo',
                'DECLARACION_IVA'         => 'Declaración de IVA',
                'DECLARACION_RETENCIONES' => 'Declaración de retenciones',
                'SALDO_INICIAL'           => 'Saldo inicial',
                'PAGO'                    => 'Pago',
                'GENERAL'                 => 'General / otros conceptos',
            ];
            $opcionesSerie    = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesTipo     = array_map(fn($t) => ['v' => $t, 'l' => $etiquetasTipoEgreso[$t] ?? ucfirst(strtolower(str_replace('_', ' ', $t)))], $tiposFiltro ?? []);
            $opcionesConcepto = array_map(fn($c) => ['v' => (string) $c['id'], 'l' => $c['nombre']], $conceptos ?? []);
            $opcionesUsuario  = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $tE = 'Egreso';
            // Orden pensado en filas de 12 columnas (mismo diseño que Ingresos):
            //   Documento:    [Fecha de emisión 6][Estado 3][Tipo 3]
            //                 [Serie 3][Nº egreso 3][Secuencial 2][Monto 4]
            //                 [Concepto 4][Asiento 4][Usuario 4]
            //   Beneficiario: [Tipo de beneficiario 3][Beneficiario 3][RUC 3][Observaciones 3]
            $filtrosEgresos = [
                ['tab' => $tE, 'key' => 'fecha',       'label' => 'Fecha de emisión',   'icon' => 'bi-calendar-event',  'type' => 'date_range',   'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tE, 'key' => 'estado',      'label' => 'Estado',             'icon' => 'bi-flag',            'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'registrado', 'l' => 'Registrado'],
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                ['tab' => $tE, 'key' => 'tipo',        'label' => 'Tipo de egreso',     'icon' => 'bi-tag',             'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesTipo],
                ['tab' => $tE, 'key' => 'serie',       'label' => 'Serie',              'icon' => 'bi-upc-scan',        'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tE, 'key' => 'numero',      'label' => 'Nº egreso',          'icon' => 'bi-hash',            'type' => 'text',         'grupo' => 'Documento', 'col' => 3, 'placeholder' => '001-001-000000123'],
                ['tab' => $tE, 'key' => 'secuencial',  'label' => 'Secuencial',         'icon' => 'bi-123',             'type' => 'text',         'grupo' => 'Documento', 'col' => 2, 'placeholder' => 'Sin ceros'],
                ['tab' => $tE, 'key' => 'monto',       'label' => 'Monto',              'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Documento', 'col' => 4],
                ['tab' => $tE, 'key' => 'id_concepto', 'label' => 'Concepto de egreso', 'icon' => 'bi-bookmark',        'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesConcepto],
                ['tab' => $tE, 'key' => 'asiento',     'label' => 'Asiento contable',   'icon' => 'bi-journal-check',   'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'si', 'l' => 'Con asiento'],
                    ['v' => 'no', 'l' => 'Sin asiento'],
                ]],
                ['tab' => $tE, 'key' => 'usuario',     'label' => 'Usuario que registró','icon' => 'bi-person-gear',    'type' => 'select',       'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesUsuario],
                // Beneficiario
                ['tab' => $tE, 'key' => 'sujeto',      'label' => 'Tipo de beneficiario','icon' => 'bi-people',         'type' => 'select',       'grupo' => 'Beneficiario', 'col' => 3, 'options' => [
                    ['v' => 'proveedor', 'l' => 'Proveedor'],
                    ['v' => 'empleado',  'l' => 'Empleado'],
                    ['v' => 'otro',      'l' => 'Otro'],
                ]],
                ['tab' => $tE, 'key' => 'beneficiario','label' => 'Beneficiario',       'icon' => 'bi-person-badge',    'type' => 'text',         'grupo' => 'Beneficiario', 'col' => 3],
                ['tab' => $tE, 'key' => 'ruc',         'label' => 'RUC / Cédula',       'icon' => 'bi-card-text',       'type' => 'text',         'grupo' => 'Beneficiario', 'col' => 3],
                ['tab' => $tE, 'key' => 'observaciones','label' => 'Observaciones',     'icon' => 'bi-chat-left-text',  'type' => 'text',         'grupo' => 'Beneficiario', 'col' => 3],
                // Cheque (columna "Cheque" del listado)
                ['tab' => $tE, 'key' => 'cheque',      'label' => 'Nº de cheque',       'icon' => 'bi-credit-card-2-front', 'type' => 'text',     'grupo' => 'Cheque', 'col' => 3, 'placeholder' => '001234'],
                ['tab' => $tE, 'key' => 'banco',       'label' => 'Banco del cheque',   'icon' => 'bi-bank',            'type' => 'text',         'grupo' => 'Cheque', 'col' => 3, 'placeholder' => 'Pichincha'],
            ];
            if ($conProyecto) {
                // Todos los proyectos de la empresa (también cerrados): un egreso viejo puede ser de uno ya terminado.
                $filtrosEgresos[] = ['tab' => $tE, 'key' => 'id_proyecto', 'label' => 'Proyecto', 'icon' => 'bi-kanban', 'type' => 'select', 'grupo' => 'Proyecto', 'col' => 6,
                    'options' => array_map(fn($p) => ['v' => (string) $p['id'], 'l' => $p['nombre'] . ($p['estado'] !== 'activo' ? ' (cerrado)' : '')], $proyectosFiltro ?? [])];
            }
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorEGR"></div>
            <input type="hidden" id="buscarEgreso" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/egresos') ?>,
                        containerId: 'fmBuscadorEGR',
                        hiddenInputId: 'buscarEgreso',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de egresos',
                        inputWidth: 420,
                        extraId: 'fmExtraEGR',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de los egresos (documentos
                        // pagados y formas de pago). Cada coincidencia dice a qué egreso pertenece.
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de los egresos',
                            placeholder: 'Nº de compra o rol, descripción, cuenta, forma de pago, referencia, cheque, monto...',
                            columns: [
                                { key: 'origen',        label: 'Tipo' },
                                { key: 'tipo',          label: 'Detalle' },
                                { key: 'referencia',    label: 'Nº / Referencia', class: 'font-monospace' },
                                { key: 'descripcion',   label: 'Descripción' },
                                { key: 'monto',         label: 'Monto', align: 'end' },
                                { key: 'numero_egreso', label: 'Egreso', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',         label: 'Fecha' },
                                { key: 'beneficiario',  label: 'Beneficiario' },
                                { key: 'estado',        label: 'Estado' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero_egreso }),
                            onOpen: (row, fm) => { fm.hide(); setTimeout(() => abrirModalEgresoVer(row.id_egreso), 350); },
                        },
                        fields: <?= json_encode($filtrosEgresos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyEgresos',   // se atenúa mientras se busca
                        onApply: () => window.EGR_fetchSearch && window.EGR_fetchSearch(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraEGR" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero_egreso' => 'Nº Egreso',
                    'fecha_emision'  => 'Fecha',
                    'tipo_egreso'   => 'Tipo',
                    'sujeto_nombre' => 'Beneficiario',
                    'cheques'       => 'Cheque',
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
                <?php if (!empty($perm['ver'])): ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="abrirModalChequesImprimir()" title="Imprimir cheques emitidos">
                        <i class="bi bi-printer"></i><span class="d-none d-md-inline"> Imprimir cheques</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="window.EGR_cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="window.EGR_cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="egreso-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero_egreso" data-col="numero_egreso">
                            Nº Egreso <i class="bi <?= $ordenCol === 'numero_egreso' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="fecha_emision" data-col="fecha_emision">
                            Fecha <i class="bi <?= $ordenCol === 'fecha_emision' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="tipo_egreso" data-col="tipo_egreso">
                            Tipo <i class="bi <?= $ordenCol === 'tipo_egreso' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="sortable-header" role="button" data-sort="sujeto_nombre" data-col="sujeto_nombre">
                            Beneficiario <i class="bi <?= $ordenCol === 'sujeto_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <?php // Sin orden: un egreso puede tener varios cheques. Se busca con cheque: / banco: o con el número en el buscador. ?>
                        <th data-col="cheques" title="Número y banco de los cheques del egreso">Cheque</th>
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
                <tbody id="tbodyEgresos">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $conProyecto ? 9 : 8 ?>" class="text-center py-5 text-muted"><i class="bi bi-cash-stack fs-3 d-block mb-2"></i>No se encontraron egresos.</td>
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

<!-- Modal Principal Nuevo / Ver Egreso -->
<div class="modal fade" id="modalNuevoEgreso" data-cmg-nav="off" data-bs-backdrop="static" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold">
                    <i id="modalEgresoIcono" class="bi bi-cash-stack text-primary me-2"></i>
                    <span id="modalEgresoTitulo">Registrar Nuevo Egreso</span>
                </h5>
                <!-- Navegación Anterior / Siguiente: recorre las filas del listado en el orden y
                     filtro vigentes (salta de página al llegar al borde). Solo en egresos guardados. -->
                <div id="eg-nav-registro" class="btn-group btn-group-sm ms-auto me-2 d-none">
                    <button type="button" id="btnEgresoAnterior" class="btn btn-outline-secondary" onclick="EGR_navegarRegistro(-1)" title="Egreso anterior (Alt+←)">
                        <i class="bi bi-chevron-left"></i>
                    </button>
                    <button type="button" id="btnEgresoSiguiente" class="btn btn-outline-secondary" onclick="EGR_navegarRegistro(1)" title="Egreso siguiente (Alt+→)">
                        <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Barra de Acciones Superior -->
                <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
                    <?php
                        // Atajos "crear X": solo si el usuario puede crear en ese módulo (ver EgresosController::index).
                        $atajos = $permAtajos ?? [];
                        $atajoCatalogos = !empty($atajos['forma_pago']) || !empty($atajos['opcion']);
                        $atajoSujetos   = !empty($atajos['proveedor']) || !empty($atajos['empleado']);
                    ?>
                    <?php if (!empty($atajos['forma_pago'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearFormaPago()" title="Crear Forma de Pago">
                        <i class="bi bi-credit-card fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <?php if (!empty($atajos['opcion'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearOpcionEgreso()" title="Crear Opción de Egreso / Concepto">
                        <i class="bi bi-tags fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <?php if ($atajoCatalogos && $atajoSujetos): ?>
                    <div class="vr mx-1"></div>
                    <?php endif; ?>
                    <?php if (!empty($atajos['proveedor'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearProveedor()" title="Registrar nuevo Proveedor">
                        <i class="bi bi-person-plus fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <?php if (!empty($atajos['empleado'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="window.modalCrearEmpleado()" title="Registrar nuevo Empleado">
                        <i class="bi bi-person-lines-fill fs-6"></i>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-danger btn-sm px-2 d-none" id="btnPdfEgreso" onclick="abrirPdfEgreso()" title="Generar PDF del comprobante">
                        <i class="bi bi-file-earmark-pdf fs-6"></i>
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm px-2 d-none" id="btnExcelEgreso" onclick="exportarExcelEgreso()" title="Exportar Excel">
                        <i class="bi bi-file-earmark-excel fs-6"></i>
                    </button>
                    <button type="button" class="btn btn-outline-info btn-sm px-2 d-none" id="btnCorreoEgreso" onclick="enviarCorreoEgreso()" title="Enviar comprobante por correo">
                        <i class="bi bi-envelope fs-6"></i>
                    </button>
                    <!-- Conceptos de egreso (derecha): los relacionados con un módulo van como botón; el resto en un selector -->
                    <?php
                        // Botones ligados a un tipo de documento (Compra/Liquidación/Nómina): solo se
                        // muestran si hay algún documento pendiente de ese tipo en la empresa. Los demás
                        // botones (p. ej. Anticipo Proveedor, sin búsqueda de documentos) siempre se muestran.
                        $comportamientosDocDriven = ['COMPRA', 'LIQUIDACION', 'ROL', 'QUINCENA', 'PRESTAMO'];
                        $conPendientes = $comportamientosConPendientes ?? [];
                        $conceptosBoton  = array_values(array_filter($conceptos, function ($c) use ($comportamientosDocDriven, $conPendientes) {
                            $comp = $c['comportamiento'] ?? 'GENERAL';
                            if ($comp === 'GENERAL') return false;
                            if (in_array($comp, $comportamientosDocDriven, true) && !in_array($comp, $conPendientes, true)) return false;
                            return true;
                        }));
                        $conceptosSelect = array_values(array_filter($conceptos, fn($c) => ($c['comportamiento'] ?? 'GENERAL') === 'GENERAL'));
                    ?>
                    <div id="concepto-egreso-btns-group" class="ms-auto d-flex gap-1 align-items-center flex-wrap">
                        <div class="vr mx-1"></div>
                        <?php foreach ($conceptosBoton as $c): ?>
                        <button type="button"
                                class="btn btn-sm btn-outline-secondary concepto-egreso-btn"
                                data-id="<?= $c['id'] ?>"
                                data-comportamiento="<?= htmlspecialchars($c['comportamiento'] ?? 'GENERAL') ?>">
                            <?= htmlspecialchars($c['nombre']) ?>
                        </button>
                        <?php endforeach; ?>
                        <select id="eg-select-concepto-general" class="form-select form-select-sm" style="width:auto;max-width:220px;"
                                onchange="seleccionarConceptoGeneralEgreso(this.value)"
                                title="Otros conceptos (sin relación con módulos)">
                            <option value="">Otro concepto…</option>
                            <?php foreach ($conceptosSelect as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Aviso de solo lectura (periodo contable cerrado): lo muestra abrirModalEgresoVer() -->
                <div id="eg-bloqueo-aviso" class="alert alert-warning small rounded-0 border-0 border-bottom mb-0 py-2 px-3 d-none" role="alert">
                    <i class="bi bi-lock-fill me-1"></i><span id="eg-bloqueo-aviso-texto"></span>
                </div>

                <!-- Pestañas Principales -->
                <div class="d-flex align-items-center bg-light px-3 pt-2">
                    <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsModalEgreso" role="tablist">
                        <li class="nav-item"><a class="nav-link active py-2 small fw-bold" id="tab-egreso-gen-btn" data-bs-toggle="tab" data-bs-target="#eg-tab-general" href="#eg-tab-general" role="tab"><i class="bi bi-card-text me-1"></i> General</a></li>
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
                        <li class="nav-item" id="tab-egreso-cnt-li"><a class="nav-link py-2 small fw-bold" id="tab-egreso-cnt-btn" data-bs-toggle="tab" data-bs-target="#eg-tab-contable" href="#eg-tab-contable" role="tab"><i class="bi bi-calculator me-1"></i> Asiento contable</a></li>
                        <?php endif; ?>
                        <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                        <?= \App\Helpers\InformacionRegistro::boton('eg', 'py-2 small fw-bold') ?>
                    </ul>
                    <div class="ms-2">
                        <?php
                        // La pestaña del asiento solo es configurable si el usuario la ve.
                        $pestanasConfig = \App\Helpers\AsientoPestana::puedeVer()
                            ? ['eg-tab-contable' => 'Asiento contable']
                            : [];
                        $pestanasConfig += \App\Helpers\InformacionRegistro::pestanaConfigurable('eg');
                        echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfig, $vistaConfig ?? [], 'egresos');
                        ?>
                    </div>
                </div>
                <div class="border-bottom bg-light mb-0"></div>

                <form id="formEgresoModal">
                    <input type="hidden" name="id" id="eg-input-id" value="">

                    <div class="tab-content border-top">
                        <!-- PESTAÑA 1: GENERAL -->
                        <div class="tab-pane fade show active" id="eg-tab-general" role="tabpanel">
                            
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
                                    <!-- Fila única: Fecha, Serie, Secuencial, Tipo Sujeto, Beneficiario y Proyecto -->
                                    <div class="col-md-2 cab-fijo" style="--w:135px">
                                        <label class="form-label small fw-bold">Fecha de Emisión</label>
                                        <input type="date" name="fecha_emision" id="eg-input-fecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-md-2 cab-fijo" style="--w:120px">
                                        <label class="form-label small fw-bold d-flex align-items-center">Serie <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('egresos', 'eg-select-punto', 'id_punto_emision_default') ?></label>
                                        <select name="id_punto_emision" id="eg-select-punto" class="form-select form-select-sm" onchange="syncEgresoSecuencial(this.value)" required>
                                            <?php foreach ($puntos as $p): ?>
                                                <option value="<?= $p['id'] ?>"
                                                        data-est="<?= $p['id_establecimiento'] ?>"
                                                        data-cod-est="<?= htmlspecialchars($p['cod_establecimiento']) ?>"
                                                        data-cod-punto="<?= htmlspecialchars($p['codigo_punto']) ?>">
                                                    <?= $p['cod_establecimiento'] ?>-<?= $p['codigo_punto'] ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="id_establecimiento" id="eg-id-establecimiento">
                                        <input type="hidden" name="establecimiento" id="eg-txt-establecimiento">
                                        <input type="hidden" name="punto_emision" id="eg-txt-punto">
                                    </div>
                                    <div class="col-md-2 cab-fijo" style="--w:120px">
                                        <label class="form-label small fw-bold">Secuencial</label>
                                        <input type="text" name="secuencial" id="eg-input-secuencial" class="form-control form-control-sm bg-light" readonly>
                                    </div>
                                    <div class="col-md-2 cab-fijo" style="--w:135px">
                                        <label class="form-label small fw-bold d-flex align-items-center">Tipo Sujeto <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('egresos', 'eg-select-tipo-sujeto', 'tipo_sujeto_default') ?></label>
                                        <select name="tipo_sujeto" id="eg-select-tipo-sujeto" class="form-select form-select-sm" onchange="toggleBuscadorSujeto(this.value)">
                                            <option value="PROVEEDOR">Proveedor</option>
                                            <option value="EMPLEADO">Empleado</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 cab-flex" style="--g:3" id="eg-box-search-sujeto">
                                        <label class="form-label small fw-bold" id="eg-lbl-search">Buscar Proveedor</label>
                                        <div class="position-relative">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-white"><i class="bi bi-person-badge" id="eg-icon-search"></i></span>
                                                <input type="text" id="eg-search-input" class="form-control" placeholder="Ingrese nombre o identificación..." autocomplete="off">
                                                <input type="hidden" name="id_sujeto" id="eg-input-id-sujeto">
                                            </div>
                                            <div id="eg-dropdown-sujetos" class="list-group shadow dropdown-predictivo position-absolute d-none w-100" style="max-height:200px; overflow-y:auto;"></div>
                                        </div>
                                    </div>

                                    <?php if (!empty($proyectos)): // solo si la empresa tiene proyectos activos ?>
                                    <!-- Proyecto del egreso: al generar el asiento se copia a todas sus líneas -->
                                    <div class="col-md-4 cab-flex" style="--g:2">
                                        <label class="form-label small fw-bold d-flex align-items-center" for="eg-select-proyecto">Proyecto <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('egresos', 'eg-select-proyecto', 'id_proyecto_default') ?></label>
                                        <select name="id_proyecto" id="eg-select-proyecto" class="form-select form-select-sm">
                                            <option value="">— Sin proyecto —</option>
                                            <?php foreach ($proyectos as $pr): ?>
                                                <option value="<?= (int) $pr['id'] ?>"><?= htmlspecialchars($pr['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Select oculto: fuente de verdad del concepto seleccionado -->
                                    <select name="id_egreso_concepto" id="eg-select-concepto" class="d-none" onchange="manejarCambioConceptoEgreso(this)">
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
                                    <input type="hidden" name="tipo_egreso" id="eg-input-tipo-egreso" value="GENERAL">
                                </div>
                            </div>

                            <!-- Tabs de Detalle vs Pago -->
                            <div class="d-flex align-items-center bg-light px-3 pt-2 border-bottom">
                                <ul class="nav nav-tabs nav-tabs-sm border-bottom-0 flex-grow-1" role="tablist" style="font-size: 0.8rem;">
                                    <li class="nav-item">
                                        <a class="nav-link active py-1 px-3 fw-bold" data-bs-toggle="tab" href="#eg-subtab-det" role="tab"><i class="bi bi-file-earmark-text me-1"></i> Obligaciones / Documentos</a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link py-1 px-3 fw-bold" data-bs-toggle="tab" href="#eg-subtab-pag" role="tab"><i class="bi bi-credit-card-2-front me-1"></i> Formas de Pago</a>
                                    </li>
                                </ul>
                            </div>

                            <div class="tab-content bg-white">
                                <!-- TAB DOCUMENTOS PENDIENTES -->
                                <div class="tab-pane fade show active pt-1 px-3 pb-3" id="eg-subtab-det" role="tabpanel">

                                    <div id="eg-block-docs">
                                        <span id="eg-status-docs" class="badge bg-light text-muted border d-none mb-1">Cargando...</span>
                                        <div class="table-responsive border rounded mb-3" style="max-height: 240px;">
                                            <table class="table table-sm table-detalle mb-0">
                                                <thead class="table-light sticky-top">
                                                    <tr>
                                                        <th style="width:80px;">Tipo</th>
                                                        <th>Documento</th>
                                                        <th>Fecha</th>
                                                        <th class="text-end">Total Doc.</th>
                                                        <th class="text-end" style="width:120px;">Monto a Pagar</th>
                                                        <th style="width:36px;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="eg-tbody-docs-pendientes">
                                                    <tr><td colspan="6" class="text-center text-muted py-3 small">Use los botones de concepto (arriba) para agregar documentos pendientes de pago.</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <div id="eg-block-otros" class="mt-2">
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
                                                    <tbody id="eg-tbody-otros">
                                                        <!-- Filas editables dinámicas -->
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="agregarFilaManualEgreso()">
                                                    <i class="bi bi-plus-circle me-1"></i> Agregar línea
                                                </button>
                                                <div class="small fw-bold text-muted pe-3">
                                                    Items: <span id="eg-man-count-items">0</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Dropdown compartido del buscador de cuentas por línea -->
                                    <div id="eg-cuenta-drop" class="list-group shadow position-fixed d-none" style="z-index:2200; max-height:200px; overflow-y:auto; width:320px;"></div>

                                    <div class="mt-3 d-flex align-items-center gap-2">
                                        <label class="form-label small fw-bold mb-0 text-nowrap" for="eg-input-obs">Observaciones del Egreso</label>
                                        <input type="text" name="observaciones" id="eg-input-obs" class="form-control form-control-sm">
                                    </div>
                                </div>

                                <!-- TAB PAGOS -->
                                <div class="tab-pane fade pt-1 px-3 pb-3" id="eg-subtab-pag" role="tabpanel">
                                    <div class="alert alert-light border p-2 small mb-3 d-flex align-items-center justify-content-between">
                                        <span>Saldo a Pagar:</span>
                                        <span class="fw-bold fs-5 text-dark" id="eg-sumary-total">$0.00</span>
                                    </div>

                                    <div class="mb-2 bg-light p-2 rounded border">
                                        <div class="d-flex flex-wrap align-items-start gap-2">
                                            <div style="width:210px;">
                                                <label class="form-label small fw-bold d-flex align-items-center">Forma de pago <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('egresos', 'eg-add-pago-forma', 'id_forma_pago_default') ?></label>
                                                <select id="eg-add-pago-forma" class="form-select form-select-sm" onchange="manejarCambioFormaPagoEgreso(this)">
                                                    <option value="">-- Seleccione --</option>
                                                    <?php foreach ($formasPago as $fp):
                                                        $esAnt = !empty($fp['es_anticipo']);
                                                        // "Mostrar saldo" de Formas de Cobro y Pago: desmarcado, el saldo no viaja ni en la etiqueta ni en data-saldo.
                                                        $muestraSaldo = !empty($fp['mostrar_saldo']);
                                                        $conSaldo = $muestraSaldo && !$esAnt;
                                                        $lblSaldo = $conSaldo ? ' — $' . number_format((float)($fp['saldo'] ?? 0), 2) : '';
                                                    ?>
                                                        <option value="<?= $fp['id'] ?>"
                                                                data-tipo="<?= htmlspecialchars($fp['tipo'] ?? '') ?>"
                                                                data-anticipo="<?= $esAnt ? '1' : '0' ?>"
                                                                data-nombre="<?= htmlspecialchars($fp['nombre']) ?>"
                                                                data-mostrar-saldo="<?= $muestraSaldo ? '1' : '0' ?>"
                                                                data-saldo="<?= $conSaldo ? number_format((float)($fp['saldo'] ?? 0), 2, '.', '') : '' ?>"><?= htmlspecialchars($fp['nombre']) . $lblSaldo ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div id="eg-wrapper-banco-extra" class="d-none" style="width:150px;">
                                                <label class="form-label small fw-bold d-flex align-items-center">Operación Bancaria <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('egresos', 'eg-add-pago-tipo-banco', 'tipo_operacion_bancaria_default') ?></label>
                                                <select id="eg-add-pago-tipo-banco" class="form-select form-select-sm bg-warning bg-opacity-10" onchange="manejarCambioTipoOperacionEgreso(this.value)">
                                                    <option value="TRANSFERENCIA" selected>Transferencia</option>
                                                    <option value="DEPOSITO">Depósito</option>
                                                    <option value="DEBITO">Débito</option>
                                                    <option value="CHEQUE">Cheque</option>
                                                </select>
                                            </div>
                                            <div class="eg-div-cheque-fields d-none" style="width:130px;">
                                                <label class="form-label small fw-bold text-primary"><i class="bi bi-card-checklist me-1"></i>N° Cheque</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="text" id="eg-add-pago-num-cheque" class="form-control border-primary" maxlength="50" placeholder="Auto...">
                                                    <button type="button" class="btn btn-outline-primary btn-sm" title="Recargar secuencia" onclick="recargarSecuenciaCheque()">
                                                        <i class="bi bi-arrow-clockwise"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="eg-div-cheque-fields d-none" style="width:140px;">
                                                <label class="form-label small fw-bold text-primary"><i class="bi bi-calendar-date me-1"></i>Fecha Cobro</label>
                                                <input type="date" id="eg-add-pago-fecha-cheque" class="form-control form-control-sm border-primary" max="<?= date('Y-m-d', strtotime('+1 year')) ?>">
                                            </div>
                                            <div style="width:110px;">
                                                <label class="form-label small fw-bold">Monto</label>
                                                <input type="number" id="eg-add-pago-monto" class="form-control form-control-sm input-numeric fw-bold" step="0.01" min="0" value="0.00">
                                            </div>
                                            <div style="flex:1 1 auto; min-width:160px;">
                                                <label class="form-label small fw-bold">Nº Referencia / Comprobante</label>
                                                <!-- maxlength = largo de egresos_pagos.referencia (igual que en Ingresos). -->
                                                <input type="text" id="eg-add-pago-ref" class="form-control form-control-sm" maxlength="255" placeholder="Nota, referencia, etc...">
                                            </div>
                                            <div>
                                                <label class="form-label small fw-bold d-block">&nbsp;</label>
                                                <button type="button" class="btn btn-primary btn-sm px-2" onclick="addEgresoPago()" title="Agregar forma de pago">
                                                    <i class="bi bi-plus-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div id="eg-saldo-forma" class="small mt-1 d-none"></div>

                                        <!-- Campo secundario (opcional, solo cheque): no forma parte de la fila principal -->
                                        <div class="eg-div-cheque-fields d-none mt-2" style="width:260px;">
                                            <label class="form-label small fw-bold text-primary"><i class="bi bi-person me-1"></i>Nombre en el cheque <span class="text-muted fw-normal">(opcional)</span></label>
                                            <input type="text" id="eg-add-pago-benef-cheque" class="form-control form-control-sm border-primary" placeholder="Por defecto: beneficiario del egreso" style="text-transform:uppercase">
                                        </div>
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
                                            <tbody id="eg-tbody-pagos">
                                                <tr><td colspan="4" class="text-center text-muted py-3 small">No hay formas de pago cargadas.</td></tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div id="eg-wrapper-pagos-anulados" class="table-responsive border rounded mt-2 d-none">
                                        <table class="table table-sm mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="text-danger small"><i class="bi bi-ban me-1"></i>Cheques anulados</th>
                                                    <th class="text-end small" style="width: 120px;">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody id="eg-tbody-pagos-anulados"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Footer Total -->
                            <div class="py-1 px-3 bg-light border-top d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="text-muted" style="font-size:0.68rem;">Total Formas de Pago:</div>
                                    <div id="eg-footer-pago-tot" class="fw-bold text-muted" style="font-size:0.9rem;">$0.00</div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-muted" style="font-size:0.68rem;">MONTO TOTAL EGRESO</div>
                                    <div class="total-big" id="eg-final-total">$ 0.00</div>
                                </div>
                            </div>
                        </div>

                        <!-- ASIENTO -->
                        <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
                        <div class="tab-pane fade p-3" id="eg-tab-contable" role="tabpanel">
                            <?php $prefijo = 'eg'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
                        </div>
                        <?php endif; ?>

                        <!-- PESTAÑA INFORMACIÓN (solo lectura; sin controles, por eso puede ir dentro del form) -->
                        <?= \App\Helpers\InformacionRegistro::panel('eg', $rutaModulo, 'eg-input-id') ?>
                    </div>
                </form>
            </div>

            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div id="eg-footer-ver-extra" class="d-none">
                    <button type="button" class="btn btn-outline-danger btn-sm" id="btnAnularEgreso" onclick="anularEgreso()">
                        <i class="bi bi-slash-circle me-1"></i> Anular
                    </button>
                </div>
                <div class="ms-auto">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm" id="btnGuardarEgreso" onclick="guardarEgreso()">
                        <i class="bi bi-check2-circle me-1"></i> Guardar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    let docsEgreso = [];
    let manualEgreso = [];
    let pagosEgreso = [];
    let pagosAnuladosEgreso = []; // cheques anulados: solo historial, no se editan ni cuentan en el total
    let esEgresoAnulado = false;
    let esEgresoSoloLectura = false; // anulado O periodo contable cerrado: nada del egreso se edita
    const EGR_URL = '<?= BASE_URL ?>/<?= $rutaModulo ?>';

    // Conceptos cuyo botón busca documentos pendientes (mismos que deciden si el botón se
    // muestra, arriba en la barra de conceptos). Ver egConceptoCuentaActual().
    const EGR_COMP_CON_DOCUMENTOS = <?= json_encode($comportamientosDocDriven) ?>;

    // ── Observaciones automáticas ─────────────────────────────────────────────
    // "Observaciones del Egreso" se arma sola con lo que se va cargando: "Pago factura de compra
    // 123; liquidación de compra 45" más la descripción de cada
    // línea de "Otros conceptos". En cuanto el usuario escribe su propio texto el campo ya no se
    // toca; si lo vacía por completo, vuelve a completarse solo con el siguiente cambio.
    let egObsAuto = true;

    // Nómina (roles, anticipos, préstamos, décimos) no lleva etiqueta: su "número" ya lo dice
    // todo ("Rol Mensual 9/2026", "Décimo Tercero 2026", "Préstamo Empresa (desembolso)").
    const EG_OBS_TIPOS = {
        COMPRA:      ['factura de compra', 'facturas de compra'],
        LIQUIDACION: ['liquidación de compra', 'liquidaciones de compra'],
        SALDO_INICIAL: ['saldo inicial', 'saldos iniciales']
    };

    // Facturas y liquidaciones de compra: solo el secuencial, sin establecimiento/punto ni ceros
    // a la izquierda ("002-004-000042869" → "42869"). Nómina conserva su número completo.
    const EG_OBS_SECUENCIAL_CORTO = ['COMPRA', 'LIQUIDACION'];

    function egSecuencialCorto(numero) {
        const partes = String(numero || '').trim().split('-');
        const ultimo = partes[partes.length - 1].replace(/^0+(?=\d)/, '');
        return ultimo !== '' ? ultimo : String(numero || '');
    }

    function egGenerarObservaciones() {
        // Mismo filtro que egConstruirDetalles(): un documento desmarcado o en $0 no se guarda.
        const grupos = {};
        docsEgreso.filter(d => d.seleccionado && d.pagado > 0).forEach(d => {
            const tipo = d.tipo_bd || '';
            (grupos[tipo] = grupos[tipo] || []).push(EG_OBS_SECUENCIAL_CORTO.includes(tipo) ? egSecuencialCorto(d.numero) : d.numero);
        });
        const partes = Object.keys(grupos).map(tipo => {
            const nums = grupos[tipo];
            const etiqueta = EG_OBS_TIPOS[tipo];
            return etiqueta ? `${nums.length > 1 ? etiqueta[1] : etiqueta[0]} ${nums.join(', ')}` : nums.join(', ');
        });
        const textos = partes.length ? ['Pago ' + partes.join('; ')] : [];
        manualEgreso.forEach(m => {
            const desc = String(m.desc || '').trim();
            if (desc) textos.push(desc);
        });
        // Formas de pago: "Pagado con EFECTIVO $50.00, BANCO PICHINCHA $500.00 (cheque #45),
        // BANCO GUAYAQUIL $100.00 (transferencia ref. 4455)". Los cheques anulados no están en
        // pagosEgreso, así que no salen en el texto.
        const formas = pagosEgreso.map(egTextoFormaPago).filter(Boolean);
        if (formas.length) textos.push('Pagado con ' + formas.join(', '));
        return textos.join('; ');
    }

    const EG_OBS_OPERACION = { TRANSFERENCIA: 'transferencia', DEPOSITO: 'depósito', DEBITO: 'débito' };

    function egTextoFormaPago(p) {
        const nombre = String(p.nombre || '').trim();
        if (!nombre) return '';
        const detalles = [];
        const op = String(p.tipo_operacion_bancaria || '').toUpperCase();
        if (op === 'CHEQUE') detalles.push('cheque #' + (p.numero_cheque || '?'));
        else if (op) detalles.push(EG_OBS_OPERACION[op] || op.toLowerCase());
        const ref = String(p.ref || '').trim();
        if (ref) detalles.push('ref. ' + ref);
        const monto = Number(p.monto) || 0;
        return `${nombre} $${monto.toFixed(2)}` + (detalles.length ? ` (${detalles.join(' ')})` : '');
    }

    function egActualizarObservacionesAuto() {
        const el = document.getElementById('eg-input-obs');
        if (!el || el.disabled || !egObsAuto) return;
        el.value = egGenerarObservaciones();
    }

    // ── Modal secundario: selección de documentos pendientes de pago ──────────
    let _egDocsModal    = [];
    let _egSelModal     = {};
    let _egTipoDocActual = '';
    let _egModoItems    = false; // switch "Pagar por ítems"
    let _egItemsModal   = [];    // ítems aplanados
    let _egSelItems     = {};    // { iuid: monto }
    let _egDocsHasMore  = false;

    document.addEventListener('DOMContentLoaded', () => {
        const p = document.getElementById('eg-select-punto');
        if(p) syncEgresoSecuencial(p.value);

        // Si el usuario escribe en Observaciones, su texto manda; si lo vacía, vuelve el automático.
        document.getElementById('eg-input-obs')?.addEventListener('input', (e) => {
            egObsAuto = e.target.value.trim() === '';
        });

        // Predictivo
        const inSrc = document.getElementById('eg-search-input');
        let timerSrc = null;
        if (inSrc) {
            inSrc.addEventListener('input', (e) => {
                clearTimeout(timerSrc);
                const q = e.target.value.trim();
                if (q.length < 2) { document.getElementById('eg-dropdown-sujetos').classList.add('d-none'); return; }
                timerSrc = setTimeout(() => fetchSujetosPredictivo(q), 300);
            });
            inSrc.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' || e.key === 'Delete') {
                    inSrc.value = '';
                    document.getElementById('eg-input-id-sujeto').value = '';
                    docsEgreso = [];
                    renderDocsEgreso();
                    recalcEgresoTot();
                    document.getElementById('eg-dropdown-sujetos').classList.add('d-none');
                    e.preventDefault();
                }
            });
        }

        document.addEventListener('click', (e) => {
            const d = document.getElementById('eg-dropdown-sujetos');
            if (d && !d.contains(e.target) && e.target !== inSrc) d.classList.add('d-none');
        });

        // ── Modal secundario docs pendientes: z-index y búsqueda predictiva ──
        const modalEgDocs = document.getElementById('modalEgDocsPendientes');
        if (modalEgDocs) {
            modalEgDocs.addEventListener('show.bs.modal', () => {
                modalEgDocs.style.zIndex = '1080';
                requestAnimationFrame(() => {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length) backdrops[backdrops.length - 1].style.zIndex = '1072';
                });
            });
        }

        // Click handlers para botones de concepto de egreso
        document.querySelectorAll('.concepto-egreso-btn').forEach(btn => {
            btn.addEventListener('click', function () { egOnClickConceptoBtn(this); });
        });
    });

    /**
     * Click de un botón de concepto (COMPRA/LIQUIDACION/ROL/etc.), tanto los que ya
     * existen al cargar la página como los creados al vuelo desde "+ Crear Opción de
     * Egreso" (ver window.onOpcionCreada). Compartido para que ambos se comporten igual.
     */
    function egOnClickConceptoBtn(btn) {
        const comp = btn.dataset.comportamiento || 'GENERAL';

        // Ya es el ÚLTIMO concepto tocado → re-abrir el modal de docs pendientes
        // (no hace falta "seleccionarlo" de nuevo, los conceptos ya no son excluyentes).
        const selActual = document.getElementById('eg-select-concepto');
        if (selActual.value == btn.dataset.id) {
            if (['COMPRA', 'LIQUIDACION'].includes(comp)) {
                abrirModalEgDocsPendientes(comp);
            } else if (['ROL', 'QUINCENA', 'PRESTAMO'].includes(comp)) {
                abrirModalEgDocsPendientes('ROL');
            }
            return;
        }

        egCambiarConcepto(btn.dataset.id, comp, () => {
            if (['COMPRA', 'LIQUIDACION'].includes(comp)) {
                setTimeout(() => abrirModalEgDocsPendientes(comp), 150);
            } else if (['ROL', 'QUINCENA', 'PRESTAMO'].includes(comp)) {
                setTimeout(() => abrirModalEgDocsPendientes('ROL'), 150);
            } else if (manualEgreso.length === 0) {
                // Concepto sin documentos (Anticipo Proveedor…): dejar una línea manual lista con
                // su cuenta, igual que el selector de "Otro concepto…". Con documentos ya cargados
                // puede no quedar ninguna línea, y entonces no había dónde ver la cuenta del anticipo.
                agregarFilaManualEgreso();
            }
        });
    }

    // Deja el combo de serie apuntando a la serie con la que se GUARDÓ el documento y sincroniza
    // los hidden (id_establecimiento / establecimiento / punto_emision) con ella, sin pedir al
    // servidor un secuencial nuevo. El combo solo trae las series con las que se puede emitir hoy
    // (puntos activos del primer establecimiento con secuencial de Egresos configurado); si el
    // documento nació con otra —migrados con 001-001 cuando la empresa ya emite con 001-101, punto
    // desactivado, otro establecimiento— se agrega una opción temporal (data-temporal) con su serie
    // real, que abrirModalEgreso() descarta. Sin esto el combo quedaba en blanco.
    function seleccionarSerieDocumentoEgreso(e) {
        const sel = document.getElementById('eg-select-punto');
        if (!sel) return;
        sel.querySelectorAll('option[data-temporal]').forEach(o => o.remove());

        const idPunto  = String(e.id_punto_emision || '');
        const codEst   = String(e.establecimiento || '');
        const codPunto = String(e.punto_emision || '');
        let opt = idPunto ? Array.from(sel.options).find(o => o.value === idPunto) : null;
        if (!opt && codEst && codPunto) {
            opt = new Option(`${codEst}-${codPunto}`, idPunto);
            opt.dataset.temporal = '1';
            opt.dataset.est      = String(e.id_establecimiento || '');
            opt.dataset.codEst   = codEst;
            opt.dataset.codPunto = codPunto;
            sel.add(opt);
        }
        if (!opt) return;
        sel.value = opt.value;
        document.getElementById('eg-id-establecimiento').value  = opt.dataset.est || '';
        document.getElementById('eg-txt-establecimiento').value = opt.dataset.codEst || '';
        document.getElementById('eg-txt-punto').value           = opt.dataset.codPunto || '';
    }

    function syncEgresoSecuencial(id) {
        const s = document.getElementById('eg-select-punto');
        if(!s) return;
        const o = s.options[s.selectedIndex];
        if(!o) return;
        document.getElementById('eg-id-establecimiento').value = o.dataset.est||'';
        document.getElementById('eg-txt-establecimiento').value = o.dataset.codEst||'';
        document.getElementById('eg-txt-punto').value = o.dataset.codPunto||'';
        if (!id) return;
        // La fecha viaja siempre: si este tipo está configurado para numerar por fecha de
        // emisión (Empresa → Secuenciales), el número depende del periodo al que pertenece.
        // En modo consecutivo el servidor la ignora y devuelve el mismo número de siempre.
        const fecha = document.getElementById('eg-input-fecha')?.value || '';
        fetch(`${EGR_URL}/getSecuencialAjax?id_punto_emision=${id}&fecha=${encodeURIComponent(fecha)}`).then(r => r.json()).then(res => {
            // En modo edición (ya existe un ID) NO se recalcula el secuencial:
            // debe conservarse el secuencial original del documento que se está editando.
            if (document.getElementById('eg-input-id')?.value) return;
            if (res.ok) document.getElementById('eg-input-secuencial').value = String(res.secuencial).padStart(9,'0');
        }).catch(console.error);
    }

    // Cambiar la fecha del documento puede cambiar su número: con numeración por fecha de
    // emisión, cada periodo (año o mes) lleva su propio correlativo. Solo en documentos
    // nuevos — al editar, el número ya está asignado y no se toca.
    (function _engancharRecalculoPorFechaEgreso() {
        const enganchar = () => {
            const inputFecha = document.getElementById('eg-input-fecha');
            if (!inputFecha) return;
            inputFecha.addEventListener('change', () => {
                if (document.getElementById('eg-input-id')?.value) return;
                const s = document.getElementById('eg-select-punto');
                if (s && s.value) syncEgresoSecuencial(s.value);
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', enganchar);
        } else {
            enganchar();
        }
    })();

    /**
     * Concepto de un egreso ya guardado que NO está en el combo (el combo solo trae los activos;
     * típico: el concepto de la migración, desactivado después). Se agrega como opción temporal
     * —con su cuenta contable— para que el modal lo muestre y preste la cuenta a las líneas de
     * «otros conceptos». Con null (documento nuevo u otro documento) solo limpia la anterior.
     */
    function egMostrarConceptoDocumento(c) {
        const sel    = document.getElementById('eg-select-concepto');
        const selGen = document.getElementById('eg-select-concepto-general');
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

    function sincronizarBotonesConceptoEgreso(id) {
        document.querySelectorAll('.concepto-egreso-btn').forEach(btn => {
            const activo = btn.dataset.id == id;
            btn.classList.toggle('btn-secondary', activo);
            btn.classList.toggle('btn-outline-secondary', !activo);
            btn.classList.toggle('active', activo);
        });
        // Sincronizar el selector de conceptos generales (sin relación con módulos)
        const selGen = document.getElementById('eg-select-concepto-general');
        if (selGen) {
            const existe = [...selGen.options].some(o => o.value !== '' && o.value == id);
            selGen.value = existe ? id : '';
        }
    }

    function setConceptoEgresoBotonesDisabled(disabled) {
        document.querySelectorAll('.concepto-egreso-btn').forEach(btn => { btn.disabled = disabled; });
        const selGen = document.getElementById('eg-select-concepto-general');
        if (selGen) selGen.disabled = disabled;
    }

    /**
     * Modo edición de un egreso guardado: el concepto de cabecera no cambia (define el tipo
     * del documento y su asiento), pero el botón del concepto ACTIVO queda habilitado para
     * poder agregar más documentos pendientes del mismo tipo — un nuevo clic sobre el
     * concepto ya seleccionado reabre el buscador (ver egOnClickConceptoBtn). El resto de
     * botones y el selector de conceptos generales quedan bloqueados.
     */
    function setConceptoEgresoBotonesModoEdicion() {
        const idActual = document.getElementById('eg-select-concepto').value;
        document.querySelectorAll('.concepto-egreso-btn').forEach(btn => {
            const comp = btn.dataset.comportamiento || 'GENERAL';
            const activoConDocs = btn.dataset.id == idActual && ['COMPRA', 'LIQUIDACION', 'ROL', 'QUINCENA', 'PRESTAMO'].includes(comp);
            btn.disabled = !activoConDocs;
        });
        const selGen = document.getElementById('eg-select-concepto-general');
        if (selGen) selGen.disabled = true;
    }

    function seleccionarConceptoGeneralEgreso(id) {
        const sel = document.getElementById('eg-select-concepto');
        if (!sel || sel.value == id || !id) return;
        const opt = [...sel.options].find(o => o.value == id);
        const comp = opt ? (opt.dataset.comportamiento || 'GENERAL') : 'GENERAL';
        egCambiarConcepto(id, comp, () => {
            // Concepto general (SRI, IESS, etc.): dejar una línea manual lista con su cuenta.
            if (manualEgreso.length === 0) agregarFilaManualEgreso();
        });
    }

    /** Sujeto (Proveedor/Empleado) que implica un comportamiento de concepto. */
    function egSujetoParaComportamiento(comp, actual) {
        if (['COMPRA', 'LIQUIDACION', 'ANTICIPO_PROVEEDOR'].includes(comp)) return 'PROVEEDOR';
        if (['ROL', 'QUINCENA', 'PRESTAMO'].includes(comp)) return 'EMPLEADO';
        if (comp === 'GENERAL' && (!actual || actual === 'OTRO')) return 'PROVEEDOR';
        return actual;
    }

    /**
     * Cambia/agrega un concepto al egreso. Los conceptos YA NO son excluyentes entre sí
     * (un egreso puede combinar, p. ej., una factura de Compra con líneas de "Otros
     * conceptos"): lo cargado se conserva y solo se pide confirmar cuando el nuevo
     * concepto implica un beneficiario distinto (Proveedor ↔ Empleado), porque el egreso
     * solo admite UNO — ahí sí hay que soltar lo anterior.
     */
    function egCambiarConcepto(id, comp, despues) {
        const sel   = document.getElementById('eg-select-concepto');
        const selSuj = document.getElementById('eg-select-tipo-sujeto');
        const nuevoSujeto = egSujetoParaComportamiento(comp, selSuj.value);
        const chocaSujeto = nuevoSujeto !== selSuj.value && (
            docsEgreso.length > 0 || manualEgreso.some(m => m.desc.trim() !== '' || m.monto > 0) ||
            pagosEgreso.length > 0 || !!document.getElementById('eg-input-id-sujeto').value
        );

        const aplicar = () => {
            sel.value = id;
            sincronizarBotonesConceptoEgreso(id);
            document.getElementById('eg-input-tipo-egreso').value = comp;

            // Llevar la cuenta contable del concepto a las líneas manuales (mismo fix que
            // manejarCambioConceptoEgreso): como sel.value se fija por código en vez de por
            // interacción del usuario, no dispara el evento 'change' de ese handler, así que hay
            // que repetirlo aquí antes de renderizar.
            egAplicarCuentaConceptoALineas();

            if (nuevoSujeto !== selSuj.value) {
                selSuj.value = nuevoSujeto;
                toggleBuscadorSujeto(nuevoSujeto); // limpia sujeto + arrays (solo corre si hubo choque confirmado)
            } else {
                renderDocsEgreso();
            }
            renderPagosEgreso();
            recalcEgresoTot();
            if (despues) despues();
        };

        if (chocaSujeto) {
            Swal.fire({
                title: '¿Cambiar de beneficiario?',
                html: `Este concepto se paga a un <b>${nuevoSujeto === 'EMPLEADO' ? 'Empleado' : 'Proveedor'}</b>. ` +
                      'Un egreso solo puede tener un beneficiario: si continúa, se eliminarán los documentos y conceptos ya cargados (las formas de pago se conservan).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, cambiar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#d33'
            }).then(r => { if (r.isConfirmed) aplicar(); else sincronizarBotonesConceptoEgreso(sel.value); });
        } else {
            aplicar();
        }
    }

    /** Compatibilidad: sigue usándose para (re)renderizar tras cambios puntuales del concepto. */
    function manejarCambioConceptoEgreso(sel) {
        sincronizarBotonesConceptoEgreso(sel.value);
        const opt = sel.options[sel.selectedIndex];
        const comp = opt.dataset.comportamiento || 'GENERAL';
        document.getElementById('eg-input-tipo-egreso').value = comp;

        // Llevar la cuenta contable del concepto a las líneas manuales: la fila en blanco que
        // crea renderManualEgreso() al abrir el modal se genera ANTES de elegir concepto
        // (egConceptoCuentaActual() no tiene nada que copiar en ese momento), y como ya existe
        // una fila, no se vuelve a crear otra al seleccionar el concepto — sin esto, esa fila se
        // quedaba sin cuenta para siempre. Ya no se corta cuando hay documentos cargados: un
        // Anticipo tocado después de cargar una compra presta su cuenta igual (ver
        // egConceptoCuentaActual()).
        egAplicarCuentaConceptoALineas();

        renderDocsEgreso();
        renderPagosEgreso();
        recalcEgresoTot();
    }

    function toggleBuscadorSujeto(val) {
        document.getElementById('eg-input-id-sujeto').value = '';
        document.getElementById('eg-search-input').value = '';
        docsEgreso = [];
        manualEgreso = [];
        renderDocsEgreso();
        recalcEgresoTot();

        const lbl = document.getElementById('eg-lbl-search');
        const icon = document.getElementById('eg-icon-search');
        
        // Aseguramos que el buscador siempre esté visible ahora que "OTRO" sujeto no existe
        document.getElementById('eg-box-search-sujeto').classList.remove('d-none');

        if (val === 'PROVEEDOR') {
            lbl.innerText = 'Buscar Proveedor';
            icon.className = 'bi bi-truck';
        } else if (val === 'EMPLEADO') {
            lbl.innerText = 'Buscar Empleado';
            icon.className = 'bi bi-person-badge';
        }
    }

    function fetchSujetosPredictivo(q) {
        const type = document.getElementById('eg-select-tipo-sujeto').value;
        const endpoint = type === 'PROVEEDOR' ? 'getProveedoresAjax' : 'getEmpleadosAjax';
        const dropdown = document.getElementById('eg-dropdown-sujetos');

        fetch(`${EGR_URL}/${endpoint}?q=${encodeURIComponent(q)}`).then(r=>r.json()).then(res => {
            dropdown.innerHTML = '';
            if(!res.data || res.data.length === 0) {
                dropdown.innerHTML = '<div class="list-group-item small text-muted">Sin coincidencias.</div>';
            } else {
                res.data.forEach(item => {
                    const name = item.razon_social || item.nombres_apellidos || '';
                    const ruc = item.ruc || item.identificacion || '';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'list-group-item list-group-item-action py-2';
                    btn.innerHTML = `<div class="d-flex justify-content-between"><strong>${name}</strong> <small>${ruc}</small></div>`;
                    btn.onclick = () => selectSujeto(item, type);
                    dropdown.appendChild(btn);
                });
            }
            dropdown.classList.remove('d-none');
        });
    }

    function selectSujeto(item, type) {
        document.getElementById('eg-input-id-sujeto').value = item.id;
        document.getElementById('eg-search-input').value = item.razon_social || item.nombres_apellidos || '';
        document.getElementById('eg-dropdown-sujetos').classList.add('d-none');
        if (typeof EGR_renderSaldoForma === 'function') EGR_renderSaldoForma();

        // COMPRA/LIQUIDACION/NÓMINA: los documentos a pagar se agregan mediante el
        // modal de documentos pendientes (botón de concepto). No se cargan aquí.
    }

    function quitarDocEgreso(i) {
        docsEgreso.splice(i, 1);
        renderDocsEgreso();
        recalcEgresoTot();
    }

    // Documentos (Compra/Liquidación/Nómina) y "Otros conceptos" (líneas manuales) ya NO
    // son excluyentes: un mismo egreso puede combinarlos (p. ej. una factura de compra +
    // un gasto sin sustento). Se renderizan siempre los dos bloques.
    function renderDocsEgreso() {
        renderDocsPendientesEgreso();
        renderManualEgreso();
        egActualizarObservacionesAuto();
    }

    function renderDocsPendientesEgreso() {
        const tb = document.getElementById('eg-tbody-docs-pendientes');
        tb.innerHTML = '';

        const isReadOnly = document.getElementById('eg-input-obs').disabled;
        const docsConfirmados = docsEgreso.filter(d => d.seleccionado);

        if (docsConfirmados.length === 0) {
            tb.innerHTML = `<tr><td colspan="6" class="text-center py-3 text-muted small">No hay documentos seleccionados. Use los botones de concepto (arriba) para agregar facturas de compra, liquidaciones o roles pendientes — puede combinarlos entre sí y con "Otros conceptos".</td></tr>`;
            return;
        }

        docsConfirmados.forEach((d) => {
            const i = docsEgreso.indexOf(d);
            const badgesDoc = {
                COMPRA:      '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" style="font-size:0.65rem">COMPRA</span>',
                LIQUIDACION: '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem">LIQUID.</span>',
                ROL:         '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size:0.65rem">NÓMINA</span>',
                ANTICIPO:    '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size:0.65rem">ANTICIPO</span>',
                SALDO_INICIAL: '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size:0.65rem" title="Cuenta por pagar de apertura (Saldos Iniciales)">SALDO INI.</span>'
            };
            const esPrestamo = String(d.tipo_bd || '').startsWith('PRESTAMO');
            const esNominaTipo = d.tipo_bd === 'ROL' || d.tipo_bd === 'ANTICIPO' || esPrestamo;
            // La Quincena cargada como novedad (código 15) se paga como ANTICIPO; su número
            // empieza con el nombre del tipo ("Quincena 11/2026"), así se distingue en la etiqueta.
            const esQuincenaNov = d.tipo_bd === 'ANTICIPO' && /^Quincena\b/i.test(String(d.numero || ''));
            const tipoBadge = esPrestamo
                ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem">PRÉSTAMO</span>'
                : esQuincenaNov
                ? '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size:0.65rem">QUINCENA</span>'
                : (badgesDoc[d.tipo_bd] || `<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size:0.65rem">${d.tipo_bd}</span>`);
            // Nómina migrada aún sin enlazar a su rol: el número es la llave técnica del sistema anterior
            // (ROL_PAGOS22882 / QUINCENA2722); se muestra su texto ("Rol de pagos 11-2023 …"), que trae el mes.
            const numeroVisible = (esNominaTipo && /^(ROL[_ ]?PAGOS?|QUINCENA)\d+$/i.test(String(d.numero || '')) && d.descripcion)
                ? d.descripcion : d.numero;
            const numeroCell = esNominaTipo
                ? `<span class="small fw-bold">${String(numeroVisible).replace(/</g, '&lt;')}</span>`
                : (d.id && ['COMPRA', 'LIQUIDACION'].includes(d.tipo_bd)
                    ? `<code class="small text-primary fw-bold pointer text-decoration-underline" onclick="abrirPrevisualizadorDoc(${d.id}, '${d.tipo_bd}')">${d.numero}</code>`
                    : `<code class="small text-secondary fw-bold">${d.numero}</code>`);
            const tieneItems = Array.isArray(d.items) && d.items.length > 0;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${tipoBadge}</td>
                <td>${numeroCell}</td>
                <td class="small">${d.fecha ? d.fecha.split('-').reverse().join('/') : ''}</td>
                <td class="text-end small">$${d.total.toFixed(2)}</td>
                <td class="text-end"><input type="number" class="form-control form-control-sm input-numeric px-1" style="height:26px;" step="0.01" min="0" value="${d.pagado > 0 ? d.pagado.toFixed(2) : ''}" ${(isReadOnly || tieneItems) ? 'disabled' : ''} oninput="updateDocAmt(${i}, this.value, this)"></td>
                <td class="text-center">${!isReadOnly ? `<button type="button" class="btn btn-link btn-sm p-0 text-danger" onclick="quitarDocEgreso(${i})" title="Quitar"><i class="bi bi-x-lg"></i></button>` : ''}</td>
            `;
            tb.appendChild(tr);

            if (tieneItems) {
                const filas = d.items.map(it => `
                    <div class="d-flex justify-content-between align-items-center px-2 py-1 border-top border-light" style="font-size:0.74rem;">
                        <span class="text-truncate text-secondary" style="max-width:75%"><i class="bi bi-dot"></i>${String(it.desc).replace(/</g, '&lt;')}</span>
                        <span class="fw-bold text-secondary">$${(it.pagado || 0).toFixed(2)}</span>
                    </div>`).join('');
                const trItems = document.createElement('tr');
                trItems.className = 'eg-items-detalle';
                trItems.innerHTML = `<td class="border-0"></td>
                    <td colspan="5" class="p-0 border-0">
                        <div class="bg-light bg-opacity-50 rounded-bottom mb-1">
                            <div class="small text-muted px-2 pt-1 fw-bold"><i class="bi bi-list-check me-1"></i>Ítems pagados</div>
                            ${filas}
                        </div>
                    </td>`;
                tb.appendChild(trItems);
            }
        });
    }

    function renderManualEgreso() {
        const tb = document.getElementById('eg-tbody-otros');
        tb.innerHTML = '';

        const isReadOnly = document.getElementById('eg-input-obs').disabled;

        // Primera fila vacía automática solo en un egreso recién abierto y aún sin ningún
        // documento ni línea manual (arranque rápido para SRI/IESS/etc.); si ya hay
        // documentos cargados, agregar una línea manual es una acción explícita del botón
        // "+ Agregar línea", para no ensuciar con filas vacías inesperadas.
        if (manualEgreso.length === 0 && docsEgreso.length === 0 && !isReadOnly) {
            manualEgreso.push({ desc: '', monto: 0, ...egConceptoCuentaActual() });
        }

        if (manualEgreso.length === 0) {
            tb.innerHTML = '<tr><td colspan="4" class="text-center py-3 small text-muted">Sin registros asignados.</td></tr>';
        } else {
            manualEgreso.forEach((m, i) => {
                const tr = document.createElement('tr');
                tr.className = 'row-detalle';
                const ctaTxt = m.cuenta_codigo ? `${m.cuenta_codigo} - ${m.cuenta_nombre}` : '';
                tr.innerHTML = `
                    <td class="ps-3">
                        <input type="text" class="form-control form-control-sm input-detalle"
                            value="${m.desc}"
                            placeholder="Escriba el detalle o concepto del egreso..."
                            ${isReadOnly ? 'disabled' : ''}
                            oninput="actualizarManualEgresoDesc(${i}, this.value)">
                    </td>
                    <td class="px-1">
                        <input type="text" class="form-control form-control-sm input-detalle eg-cuenta-input"
                            value="${ctaTxt.replace(/"/g, '&quot;')}"
                            placeholder="Buscar cuenta contable..."
                            autocomplete="off"
                            data-idx="${i}"
                            ${isReadOnly ? 'disabled' : ''}
                            oninput="egCuentaInput(this)"
                            onfocus="this.select()"
                            onblur="egCuentaBlur(this)">
                    </td>
                    <td class="pe-4">
                        <input type="number" class="form-control form-control-sm input-detalle text-end fw-bold"
                            value="${m.monto > 0 ? m.monto.toFixed(2) : ''}"
                            placeholder="0.00"
                            step="0.01"
                            min="0"
                            ${isReadOnly ? 'disabled' : ''}
                            oninput="actualizarManualEgresoMonto(${i}, this.value)">
                    </td>
                    <td class="text-center align-middle">
                        ${!isReadOnly ? `<i class="bi bi-trash text-danger pointer remove-row" title="Eliminar fila" onclick="eliminarFilaManualEgreso(${i})"></i>` : ''}
                    </td>
                `;
                tb.appendChild(tr);
            });
        }

        const btnAddLine = document.querySelector('#eg-block-otros button.btn-link');
        if (btnAddLine) btnAddLine.style.display = isReadOnly ? 'none' : '';

        const itemsCounter = document.getElementById('eg-man-count-items');
        if (itemsCounter) itemsCounter.innerText = manualEgreso.length;
    }

    function toggleEgDoc(i, s) {
        docsEgreso[i].seleccionado = s;
        docsEgreso[i].pagado = s ? docsEgreso[i].pendiente : 0;
        renderDocsEgreso();
        recalcEgresoTot();
    }
    function updateDocAmt(i, v, el) {
        const crudo = parseFloat(v) || 0;
        let val = Math.max(0, crudo);
        const limit = docsEgreso[i].pendiente;
        if (val > limit) {
            val = limit;
        }
        if (val !== crudo && el) {
            el.value = val > 0 ? val.toFixed(2) : ''; // Forzar valor de vuelta (negativo o por encima del límite)
        }
        docsEgreso[i].pagado = val;
        recalcEgresoTot();
        egActualizarObservacionesAuto(); // un documento en $0 sale del texto (no se guarda)
    }

    function agregarFilaManualEgreso() {
        manualEgreso.push({ desc: '', monto: 0, ...egConceptoCuentaActual() });
        renderDocsEgreso();
        recalcEgresoTot();
    }

    // ── Cuenta contable por línea ─────────────────────────────────────────────
    // Cuenta por defecto = la del último concepto tocado (puede cambiarse por línea): la que
    // tiene en Configuración Contable → Ingresos y Egresos, la misma que usa el asiento.
    // - Los conceptos de cartera (Compra, Liquidación, Rol) no traen ninguna desde el servidor:
    //   su cuenta es la de Cuentas por Pagar / Sueldos por Pagar, nunca la de un renglón sin
    //   documento (ver EgresoService::getConceptosEgreso()).
    // - Con documentos ya cargados, un concepto que busca documentos (Quincena, Préstamo) no
    //   presta la suya: ese "último concepto tocado" es el del documento, y su cuenta sería la
    //   incorrecta para un renglón de "otros conceptos" — mejor forzar la elección explícita.
    // - Un concepto libre (Anticipo Proveedor, "Otro concepto…") la presta siempre, haya o no
    //   documentos: es justo la cuenta de ese renglón (p. ej. pagar una compra y dejar un
    //   anticipo para el próximo pedido). Antes se cortaba con cualquier documento cargado, así
    //   que el Anticipo quedaba sin cuenta y el guardado la exigía.
    function egConceptoCuentaActual() {
        const sel = document.getElementById('eg-select-concepto');
        const opt = sel ? sel.options[sel.selectedIndex] : null;
        if (!opt) return {};
        const comp = opt.dataset.comportamiento || 'GENERAL';
        if (docsEgreso.length > 0 && EGR_COMP_CON_DOCUMENTOS.includes(comp)) return {};
        const id = parseInt(opt.dataset.cuentaId || '0') || 0;
        if (!id) return {};
        // cuenta_auto: la puso el concepto, no el usuario (ver egAplicarCuentaConceptoALineas).
        return { id_cuenta: id, cuenta_codigo: opt.dataset.cuentaCodigo || '', cuenta_nombre: opt.dataset.cuentaNombre || '', cuenta_auto: true };
    }

    /**
     * Lleva la cuenta del concepto recién tocado a las líneas de "Otros conceptos" sin cuenta, y
     * a las que siguen en blanco (sin descripción ni monto) con la que les dejó el concepto
     * anterior. Nunca pisa una cuenta elegida en el buscador ni la de una línea ya escrita: los
     * conceptos se combinan, así que esa línea puede ser del concepto anterior.
     */
    function egAplicarCuentaConceptoALineas() {
        const cuenta = egConceptoCuentaActual();
        if (!cuenta.id_cuenta) return;
        manualEgreso.forEach(m => {
            const enBlanco = !String(m.desc || '').trim() && !(m.monto > 0);
            if (!m.id_cuenta || (m.cuenta_auto && enBlanco)) Object.assign(m, cuenta);
        });
    }

    let _egCuentaTimer = null;
    function egCuentaInput(input) {
        const drop = document.getElementById('eg-cuenta-drop');
        const idx  = parseInt(input.dataset.idx);
        const q    = input.value.trim();
        clearTimeout(_egCuentaTimer);
        if (q.length < 2) { drop.classList.add('d-none'); return; }
        _egCuentaTimer = setTimeout(() => {
            fetch(`${EGR_URL}/searchCuentasAjax?q=${encodeURIComponent(q)}`)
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
                            b.onmousedown = (e) => { e.preventDefault(); egCuentaSelect(idx, item); };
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

    function egCuentaSelect(idx, item) {
        if (manualEgreso[idx]) {
            manualEgreso[idx].id_cuenta     = item.id;
            manualEgreso[idx].cuenta_codigo = item.codigo;
            manualEgreso[idx].cuenta_nombre = item.nombre;
            manualEgreso[idx].cuenta_auto   = false; // elegida a mano: ningún concepto la pisa
        }
        document.getElementById('eg-cuenta-drop').classList.add('d-none');
        renderDocsEgreso();
    }

    function egCuentaBlur(input) {
        setTimeout(() => {
            document.getElementById('eg-cuenta-drop').classList.add('d-none');
            const idx = parseInt(input.dataset.idx);
            const m = manualEgreso[idx];
            if (m) input.value = m.cuenta_codigo ? `${m.cuenta_codigo} - ${m.cuenta_nombre}` : '';
        }, 150);
    }

    function eliminarFilaManualEgreso(i) {
        manualEgreso.splice(i, 1);
        renderDocsEgreso();
        recalcEgresoTot();
    }

    function actualizarManualEgresoDesc(i, val) {
        if (manualEgreso[i]) manualEgreso[i].desc = val;
        egActualizarObservacionesAuto();
    }

    function actualizarManualEgresoMonto(i, val) {
        if (manualEgreso[i]) {
            manualEgreso[i].monto = Math.max(0, parseFloat(val) || 0);
            recalcEgresoTot();
        }
    }

    function recalcEgresoTot() {
        // Documentos y "Otros conceptos" se suman juntos: ya no son excluyentes.
        let total = 0;
        docsEgreso.filter(d => d.seleccionado).forEach(d => total += d.pagado);
        manualEgreso.forEach(m => total += m.monto);
        document.getElementById('eg-final-total').innerText = '$ ' + total.toFixed(2);
        document.getElementById('eg-sumary-total').innerText = '$ ' + total.toFixed(2);

        // El monto sugerido siempre refleja lo que falta por pagar (= saldo a pagar).
        document.getElementById('eg-add-pago-monto').value = egPendientePago().toFixed(2);
    }

    // Monto que falta por pagar = total del egreso − suma de pagos ya cargados.
    function egPendientePago() {
        const total = parseFloat(document.getElementById('eg-final-total').innerText.replace('$', '').trim()) || 0;
        const sum = pagosEgreso.reduce((a, b) => a + b.monto, 0);
        return Math.max(0, +(total - sum).toFixed(2));
    }

    function manejarCambioFormaPagoEgreso(el) {
        const wrapper = document.getElementById('eg-wrapper-banco-extra');
        if (!wrapper) return;

        const sel = el.options[el.selectedIndex];
        const tipo = sel ? (sel.dataset.tipo || '') : '';

        if (tipo.toUpperCase() === 'BANCO') {
            wrapper.classList.remove('d-none');
            const selTipoBanco = document.getElementById('eg-add-pago-tipo-banco');
            const opciones = ['TRANSFERENCIA', 'DEPOSITO', 'DEBITO', 'CHEQUE'];
            const fav = (typeof APP_FAVORITOS !== 'undefined') ? APP_FAVORITOS['tipo_operacion_bancaria_default'] : null;
            selTipoBanco.value = opciones.includes(fav) ? fav : 'TRANSFERENCIA';
            // Dispara 'change' en vez de llamar la función directo: así corre el mismo
            // onchange="manejarCambioTipoOperacionEgreso(this.value)" del <select> y de
            // paso sincroniza la estrella de favorito (favoritos.js escucha 'change').
            selTipoBanco.dispatchEvent(new Event('change'));
        } else {
            wrapper.classList.add('d-none');
            // Operación bancaria y campos de cheque ya no están anidados dentro de
            // "wrapper" (fila única): hay que ocultarlos explícitamente aquí también.
            manejarCambioTipoOperacionEgreso('');
        }
        EGR_renderSaldoForma();

        // Al elegir forma de pago, sugerir el monto pendiente por pagar (= saldo a pagar).
        const inpMonto = document.getElementById('eg-add-pago-monto');
        if (sel && sel.value) {
            inpMonto.value = egPendientePago().toFixed(2);
        }
    }

    function EGR_fmtMoney(n) {
        return '$' + (parseFloat(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function EGR_renderSaldoForma() {
        const combo = document.getElementById('eg-add-pago-forma');
        const box   = document.getElementById('eg-saldo-forma');
        if (!combo || !box) return;
        const opt = combo.options[combo.selectedIndex];
        // Forma sin "Mostrar saldo" (Formas de Cobro y Pago): ni se muestra ni se consulta.
        if (!opt || !opt.value || opt.dataset.mostrarSaldo === '0') { box.classList.add('d-none'); box.innerHTML = ''; return; }

        const esAnt = opt.dataset.anticipo === '1';
        if (!esAnt) {
            const saldo = parseFloat(opt.dataset.saldo || '0');
            box.className = 'small mt-1 fw-bold ' + (saldo < 0 ? 'text-danger' : 'text-success');
            box.innerHTML = '<i class="bi bi-wallet2 me-1"></i>Saldo disponible: ' + EGR_fmtMoney(saldo);
            box.classList.remove('d-none');
            return;
        }

        // Anticipo: el saldo depende del proveedor seleccionado
        const tipoSujeto = (document.getElementById('eg-select-tipo-sujeto') || {}).value || '';
        const idProv = document.getElementById('eg-input-id-sujeto').value || '';
        if (tipoSujeto !== 'PROVEEDOR' || !idProv) {
            box.className = 'small mt-1 fw-bold text-warning';
            box.innerHTML = '<i class="bi bi-info-circle me-1"></i>Selecciona el proveedor para ver su saldo de anticipo.';
            box.classList.remove('d-none');
            return;
        }
        box.className = 'small mt-1 text-muted';
        box.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Consultando saldo...';
        box.classList.remove('d-none');
        fetch(`${EGR_URL}/getSaldoAnticipoAjax?id_forma=${opt.value}&id_tercero=${idProv}`)
            .then(r => r.json())
            .then(res => {
                if (combo.value !== opt.value) return; // se eligió otra forma mientras se consultaba
                if (!res.ok) { box.className = 'small mt-1 text-danger'; box.innerHTML = res.mensaje || 'No se pudo obtener el saldo.'; return; }
                const saldo = parseFloat(res.saldo) || 0;
                box.className = 'small mt-1 fw-bold ' + (saldo < 0 ? 'text-danger' : 'text-success');
                box.innerHTML = '<i class="bi bi-person-badge me-1"></i>Saldo de anticipo del proveedor: ' + EGR_fmtMoney(saldo);
            })
            .catch(() => { box.className = 'small mt-1 text-danger'; box.innerHTML = 'Error al consultar el saldo.'; });
    }

    function manejarCambioTipoOperacionEgreso(val) {
        const divs = document.querySelectorAll('.eg-div-cheque-fields');
        if (val === 'CHEQUE') {
            divs.forEach(d => d.classList.remove('d-none'));
            recargarSecuenciaCheque();
            // Fecha de cobro por defecto = hoy (si está vacía).
            const fch = document.getElementById('eg-add-pago-fecha-cheque');
            if (fch && !fch.value) fch.value = CMG_fechaLocal();
            // Nombre por defecto = beneficiario del egreso (editable).
            const benef = document.getElementById('eg-add-pago-benef-cheque');
            const sujeto = (document.getElementById('eg-search-input')?.value || '').trim();
            if (benef) { benef.disabled = false; if (!benef.value && sujeto) benef.value = sujeto; }
        } else {
            divs.forEach(d => d.classList.add('d-none'));
        }
    }

    function recargarSecuenciaCheque() {
        const fp = document.getElementById('eg-add-pago-forma').value;
        if (!fp) return;
        const input = document.getElementById('eg-add-pago-num-cheque');
        input.placeholder = 'Buscando...';
        
        fetch(`${EGR_URL}/getUltimoChequeAjax?id_forma_pago=${fp}`)
            .then(r => r.json())
            .then(res => {
                if (res.ok && res.siguiente) {
                    input.value = res.siguiente;
                } else {
                    input.value = '';
                    input.placeholder = 'Manual Nº';
                }
            })
            .catch(() => { input.placeholder = 'Manual Nº'; });
    }

    // 'YYYY-MM-DD' -> 'DD-MM-YYYY' (formato de fecha del sistema).
    function fmtFechaCorta(v) {
        if (!v) return '';
        const s = String(v).substring(0, 10).split('-');
        return s.length === 3 ? `${s[2]}-${s[1]}-${s[0]}` : String(v);
    }

    function renderPagosEgreso() {
        const tb = document.getElementById('eg-tbody-pagos');
        tb.innerHTML = '';
        if (pagosEgreso.length === 0) {
            tb.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted small">Con una sola forma de pago basta elegirla arriba: se agrega sola al guardar. Use <i class="bi bi-plus-lg"></i> solo si son varias.</td></tr>';
        } else {
            pagosEgreso.forEach((p, i) => {
                let txtRef = p.ref || '';
                if (p.tipo_operacion_bancaria) {
                    let pref = p.tipo_operacion_bancaria;
                    if (pref === 'CHEQUE') pref = `CHQ#${p.numero_cheque||'?'} (${p.fecha_cobro||'?'})`;
                    // Transferencia/depósito/débito: cobrado el día del egreso (fecha que pone el servidor al guardar).
                    else if (p.fecha_cobro) pref += ` · cobro ${p.fecha_cobro}`;
                    txtRef = `[${pref}] ` + txtRef;
                }
                if (!txtRef.trim()) txtRef = '-';

                const btnTrash = esEgresoSoloLectura ? '' : `<button type="button" class="btn btn-link btn-sm text-danger p-0" onclick="pagosEgreso.splice(${i},1);renderPagosEgreso();"><i class="bi bi-trash"></i></button>`;
                // Imprimir cheque: solo para pagos con cheque YA guardados (con id de BD).
                const btnChq = (p.tipo_operacion_bancaria === 'CHEQUE' && p.id_pago)
                    ? `<button type="button" class="btn btn-link btn-sm text-success p-0 ms-1 align-baseline" title="Imprimir cheque" onclick="imprimirChequeIndividual(${p.id_pago})"><i class="bi bi-printer"></i></button>`
                    : '';
                const btnChqDl = (p.tipo_operacion_bancaria === 'CHEQUE' && p.id_pago)
                    ? `<button type="button" class="btn btn-link btn-sm text-danger p-0 ms-1 align-baseline" title="Descargar PDF del cheque" onclick="descargarChequesPdf(${p.id_pago})"><i class="bi bi-file-earmark-pdf"></i></button>`
                    : '';
                const btnChqCfg = (p.tipo_operacion_bancaria === 'CHEQUE' && p.id_forma)
                    ? `<button type="button" class="btn btn-link btn-sm text-secondary p-0 ms-1 align-baseline" title="Configurar impresión de cheques de este banco" onclick="configurarImpresionCheque(${p.id_forma})"><i class="bi bi-gear"></i></button>`
                    : '';

                // Cheque: permitir editar la fecha de cobro solo si NO está reportado como cobrado (conciliado).
                let btnEditFecha = '', badgeCobrado = '', btnEditNombre = '', infoNombre = '', btnAnular = '';
                if (p.tipo_operacion_bancaria === 'CHEQUE' && p.id_pago) {
                    if (p.beneficiario_cheque) {
                        infoNombre = ` <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" title="Nombre a imprimir en el cheque"><i class="bi bi-person"></i> ${p.beneficiario_cheque}</span>`;
                    }
                    if (p.conciliado) {
                        // Fecha real en que el banco lo hizo efectivo (Fecha Banco de Control Bancario).
                        const fechaCobro = p.fecha_banco ? ' el ' + fmtFechaCorta(p.fecha_banco) : '';
                        badgeCobrado = ` <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" title="Cobrado: el banco lo hizo efectivo (conciliado en Conciliación Bancaria)"><i class="bi bi-check-circle-fill"></i> Cobrado${fechaCobro}</span>`;
                    } else if (!esEgresoSoloLectura) {
                        badgeCobrado =` <span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25" title="Aún no se registra la Fecha Banco en Conciliación Bancaria: el cheque sigue en circulación"><i class="bi bi-hourglass-split"></i> No cobrado</span>`;
                    }
                    if (!p.conciliado && !esEgresoSoloLectura) {
                        btnEditFecha  =`<button type="button" class="btn btn-link btn-sm text-primary p-0 ms-1 align-baseline" title="Editar fecha de cobro" onclick="editarFechaCobroCheque(${p.id_pago}, '${p.fecha_cobro || ''}', ${i})"><i class="bi bi-calendar-event"></i></button>`;
                        btnEditNombre = `<button type="button" class="btn btn-link btn-sm text-secondary p-0 ms-1 align-baseline" title="Nombre a imprimir en el cheque" onclick="editarNombreCheque(${p.id_pago}, ${i})"><i class="bi bi-person-gear"></i></button>`;
                        btnAnular     = `<button type="button" class="btn btn-link btn-sm text-danger p-0 ms-1 align-baseline" title="Anular este cheque" onclick="anularChequeEgreso(${p.id_pago}, ${i})"><i class="bi bi-ban"></i></button>`;
                    }
                }

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary border border-opacity-25">${p.nombre}</span></td>
                    <td class="small">${txtRef} ${btnChq}${btnChqDl}${btnChqCfg}${btnEditFecha}${btnEditNombre}${btnAnular}${infoNombre}${badgeCobrado}</td>
                    <td class="text-end fw-bold text-primary">$${p.monto.toFixed(2)}</td>
                    <td class="text-center">${btnTrash}</td>
                `;
                tb.appendChild(tr);
            });
        }
        // Recalc pago footer (los cheques anulados ya no están en pagosEgreso, así que
        // su valor no se suma: si quedó descubierto, el footer se pone en rojo hasta que
        // se agregue otra forma de pago que cubra la diferencia).
        let sum = 0; pagosEgreso.forEach(p=>sum+=p.monto);
        const f = document.getElementById('eg-footer-pago-tot');
        f.innerText = '$ ' + sum.toFixed(2);
        const final = parseFloat(document.getElementById('eg-final-total').innerText.replace('$ ','')) || 0;
        f.className = 'fw-bold ' + (Math.abs(sum - final) < 0.01 ? 'text-success' : 'text-danger');

        renderPagosAnuladosEgreso();
        egActualizarObservacionesAuto(); // las formas de pago también van en el texto
        // Al quitar una forma de pago, la fila de captura vuelve a sugerir lo que falta
        // (es lo que se toma sola al guardar si el usuario no pulsa "+").
        document.getElementById('eg-add-pago-monto').value = egPendientePago().toFixed(2);
    }

    function renderPagosAnuladosEgreso() {
        const wrap = document.getElementById('eg-wrapper-pagos-anulados');
        const tb = document.getElementById('eg-tbody-pagos-anulados');
        if (!pagosAnuladosEgreso.length) {
            wrap.classList.add('d-none');
            tb.innerHTML = '';
            return;
        }
        wrap.classList.remove('d-none');
        tb.innerHTML = pagosAnuladosEgreso.map((p, i) => {
            const motivo = p.motivo_anulacion_cheque ? ` — ${escapeHtmlEg(p.motivo_anulacion_cheque)}` : '';
            if (p.pendiente) {
                // Aún no se guarda: se anula al pulsar Guardar, junto con el pago que lo reemplace.
                return `<tr class="text-muted">
                    <td class="small"><span class="text-decoration-line-through">CHQ#${escapeHtmlEg(p.numero_cheque || '?')}</span>${motivo}
                        <span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25 ms-1">Se anula al guardar</span>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" onclick="deshacerAnulacionCheque(${i})">Deshacer</button></td>
                    <td class="text-end small text-decoration-line-through">$${(p.monto || 0).toFixed(2)}</td>
                </tr>`;
            }
            const fecha  = p.anulado_cheque_at ? ` (${p.anulado_cheque_at})` : '';
            return `<tr class="text-decoration-line-through text-muted">
                <td class="small">CHQ#${escapeHtmlEg(p.numero_cheque || '?')}${motivo}${fecha}</td>
                <td class="text-end small">$${(p.monto || 0).toFixed(2)}</td>
            </tr>`;
        }).join('');
    }

    /** Vuelve a dejar vigente un cheque marcado para anular (antes de guardar). */
    function deshacerAnulacionCheque(i) {
        const a = pagosAnuladosEgreso[i];
        if (!a || !a.pendiente) return;
        pagosAnuladosEgreso.splice(i, 1);
        pagosEgreso.push(a.pago);
        renderPagosEgreso();
        recalcEgresoTot();
    }

    /**
     * Anular un cheque (dañado, mal impreso…): se marca aquí y se aplica al GUARDAR el egreso,
     * junto con lo que lo reemplace — otra forma de pago, o menos pagado a cada documento (la
     * compra vuelve a quedar con saldo). El guardado exige que las formas de pago cubran el total,
     * así el egreso nunca queda descubierto con la compra figurando pagada.
     * Servidor: EgresoService::actualizarPagos() → anularChequesDelEgreso().
     */
    async function anularChequeEgreso(idPago, index) {
        const p = pagosEgreso[index];
        const { value: motivo, isConfirmed } = await Swal.fire({
            icon: 'warning',
            title: 'Anular cheque',
            html: `Vas a anular el cheque <b>#${p ? escapeHtmlEg(p.numero_cheque || '?') : '?'}</b>.<br>
                   El egreso NO se anula. Antes de <b>Guardar</b>, cubre su valor: agrega otra forma de pago
                   o baja lo pagado de cada documento (la compra quedará con saldo pendiente).<br>
                   <span class="small text-muted">Si no se pagó nada, anula el egreso completo.</span>`,
            input: 'text',
            inputPlaceholder: 'Motivo de la anulación (obligatorio)',
            showCancelButton: true,
            confirmButtonText: 'Anular cheque',
            confirmButtonColor: '#dc3545',
            cancelButtonText: 'Cancelar',
            target: document.getElementById('modalNuevoEgreso') || 'body',
            heightAuto: false,
            preConfirm: (v) => {
                if (!v || !v.trim()) { Swal.showValidationMessage('Ingrese el motivo de la anulación'); return false; }
                return v.trim();
            }
        });
        if (!isConfirmed || !p) return;

        pagosAnuladosEgreso.push({
            id_pago: idPago,
            numero_cheque: p.numero_cheque,
            monto: p.monto,
            motivo_anulacion_cheque: motivo,
            pendiente: true,
            pago: p, // para «Deshacer»
        });
        pagosEgreso.splice(index, 1);
        renderPagosEgreso();
        recalcEgresoTot();
        Swal.fire({
            icon: 'info',
            title: 'Cheque marcado para anular',
            text: 'Se anula al guardar el egreso. Cubra su valor con otra forma de pago o baje lo pagado de cada documento.',
            target: document.getElementById('modalNuevoEgreso') || 'body',
            heightAuto: false,
        });
    }

    // ── Impresión de cheques ──────────────────────────────────────────────────
    // Imprime directo (abre el diálogo de impresión) usando un iframe oculto,
    // sin descargar el PDF. Si el navegador no lo permite, abre en pestaña.
    function imprimirChequesDirecto(ids) {
        const url = `${EGR_URL}/imprimirCheque?ids=${ids}`;
        let ifr = document.getElementById('cmg-print-frame');
        if (!ifr) {
            ifr = document.createElement('iframe');
            ifr.id = 'cmg-print-frame';
            ifr.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
            document.body.appendChild(ifr);
        }
        ifr.onload = () => {
            try {
                ifr.contentWindow.focus();
                ifr.contentWindow.print();
            } catch (e) {
                window.open(url, '_blank');
            }
        };
        ifr.src = url;
    }

    // Descarga el PDF del/los cheque(s) (para imprimir desde el visor de PDF).
    function descargarChequesPdf(ids) {
        const a = document.createElement('a');
        a.href = `${EGR_URL}/imprimirCheque?ids=${ids}&dl=1`;
        a.download = '';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    // Abre el diseñador visual de Plantillas de Documentos, ya listo para el banco
    // de esta forma de pago (crea la plantilla si aún no existe). Afecta a TODOS
    // los cheques de ese banco, no solo al pago actual.
    async function configurarImpresionCheque(idFormaPago) {
        if (!idFormaPago) {
            Swal.fire({ icon: 'info', title: 'Selecciona un banco', text: 'Elige una cuenta/banco específico para configurar su plantilla de cheque.' });
            return;
        }
        try {
            const res = await (await fetch(`${EGR_URL}/configurarImpresionChequeAjax?id_forma_pago=${idFormaPago}`)).json();
            if (!res.ok) { Swal.fire('No se pudo', res.mensaje || 'Error al configurar la impresión.', 'warning'); return; }
            window.open(res.url, '_blank');
        } catch (e) {
            Swal.fire('Error', 'No se pudo abrir el configurador de impresión.', 'error');
        }
    }

    async function imprimirChequeIndividual(idPago) {
        try {
            const res = await (await fetch(`${EGR_URL}/estadoChequesAjax?ids=${idPago}`)).json();
            const est = (res.estados && res.estados[idPago]) ? res.estados[idPago] : null;
            if (est && est.veces > 0) {
                const c = await Swal.fire({
                    icon: 'warning',
                    title: 'Cheque ya impreso',
                    html: `Este cheque ya se imprimió <b>${est.veces}</b> vez(ces).<br>Última impresión: ${est.ultima_fecha || ''}.<br><br>¿Deseas <b>reimprimirlo</b>?`,
                    showCancelButton: true, confirmButtonText: 'Sí, reimprimir', cancelButtonText: 'Cancelar'
                });
                if (!c.isConfirmed) return;
            }
        } catch (e) { /* si falla el estado, seguimos igual */ }
        imprimirChequesDirecto(idPago);
    }

    async function editarFechaCobroCheque(idPago, fechaActual, index) {
        const { value: nueva } = await Swal.fire({
            title: 'Fecha de cobro del cheque',
            html: `<input type="date" id="swal-fecha-cobro" class="swal2-input" value="${fechaActual || ''}">`,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar',
            target: document.getElementById('modalNuevoEgreso') || 'body',
            heightAuto: false,
            preConfirm: () => {
                const v = document.getElementById('swal-fecha-cobro').value;
                if (!v) { Swal.showValidationMessage('Ingrese una fecha'); return false; }
                return v;
            }
        });
        if (!nueva) return;
        const fd = new FormData();
        fd.append('id_pago', idPago);
        fd.append('fecha_cobro', nueva);
        try {
            const res = await (await fetch(`${EGR_URL}/actualizarFechaCobroChequeAjax`, { method: 'POST', body: fd })).json();
            if (!res.ok) { Swal.fire('No se pudo', res.mensaje, 'warning'); return; }
            if (pagosEgreso[index]) pagosEgreso[index].fecha_cobro = nueva;
            renderPagosEgreso();
            Swal.fire({ icon: 'success', title: 'Actualizada', text: res.mensaje, timer: 1400, showConfirmButton: false });
        } catch (e) {
            Swal.fire('Error', 'No se pudo actualizar la fecha.', 'error');
        }
    }

    async function editarNombreCheque(idPago, index) {
        const override = (pagosEgreso[index] && pagosEgreso[index].beneficiario_cheque) ? pagosEgreso[index].beneficiario_cheque : '';
        const sujeto   = (document.getElementById('eg-search-input')?.value || '').trim();
        const actual   = override || sujeto; // por defecto, el beneficiario del egreso
        const { value: nombre, isConfirmed } = await Swal.fire({
            title: 'Nombre en el cheque',
            input: 'text',
            inputValue: (actual || '').toUpperCase(),
            inputPlaceholder: 'Nombre a imprimir en el cheque',
            inputAttributes: { style: 'text-transform:uppercase' },
            footer: 'No cambia el beneficiario del egreso. Deja vacío para usar el del egreso.',
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar',
            target: document.getElementById('modalNuevoEgreso') || 'body',
            heightAuto: false
        });
        if (!isConfirmed) return;
        const nombreUp = (nombre || '').trim().toUpperCase();
        const fd = new FormData();
        fd.append('id_pago', idPago);
        fd.append('nombre', nombreUp);
        try {
            const res = await (await fetch(`${EGR_URL}/actualizarBeneficiarioChequeAjax`, { method: 'POST', body: fd })).json();
            if (!res.ok) { Swal.fire('No se pudo', res.mensaje, 'warning'); return; }
            if (pagosEgreso[index]) pagosEgreso[index].beneficiario_cheque = nombreUp || null;
            renderPagosEgreso();
            Swal.fire({ icon: 'success', title: 'Actualizado', text: res.mensaje, timer: 1400, showConfirmButton: false });
        } catch (e) {
            Swal.fire('Error', 'No se pudo actualizar el nombre.', 'error');
        }
    }

    function abrirModalChequesImprimir() {
        new bootstrap.Modal(document.getElementById('modalChequesImprimir')).show();
        cargarChequesImprimir();
    }

    async function cargarChequesImprimir() {
        const forma = document.getElementById('chq-filtro-forma').value;
        const desde = document.getElementById('chq-filtro-desde').value;
        const hasta = document.getElementById('chq-filtro-hasta').value;
        const b     = document.getElementById('chq-filtro-buscar').value;
        const soloP = document.getElementById('chq-filtro-pendientes').checked ? '1' : '0';
        const tb = document.getElementById('chq-tbody');
        const chkAll = document.getElementById('chq-check-all');
        if (chkAll) chkAll.checked = false;
        tb.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted">Cargando…</td></tr>';
        try {
            const url = `${EGR_URL}/chequesPorImprimirAjax?id_forma_pago=${forma}&desde=${desde}&hasta=${hasta}&b=${encodeURIComponent(b)}&solo_pendientes=${soloP}`;
            const res = await (await fetch(url)).json();
            tb.innerHTML = '';
            if (!res.ok || !res.cheques.length) {
                tb.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted">No hay cheques que coincidan.</td></tr>';
                return;
            }
            res.cheques.forEach(c => {
                const impreso = !!c.impreso_id;
                const badge = impreso
                    ? `<span class="badge bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25" title="Impreso ${c.impreso_fecha || ''} por ${c.impreso_usuario || ''}">Impreso</span>`
                    : `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Pendiente</span>`;
                const tr = document.createElement('tr');
                tr.style.cursor = 'pointer';
                tr.innerHTML = `
                    <td class="text-center"><input type="checkbox" class="chq-check form-check-input" value="${c.id_pago}" data-impreso="${impreso ? 1 : 0}"></td>
                    <td class="fw-bold">${c.numero_cheque || '-'}</td>
                    <td class="small">${c.fecha_cheque || '-'}</td>
                    <td class="small">${c.beneficiario || ''}</td>
                    <td class="text-end fw-bold text-primary">$${parseFloat(c.monto || 0).toFixed(2)}</td>
                    <td class="small text-muted">${(c.banco_nombre || '').trim()} ${c.cuenta_numero || ''}</td>
                    <td class="text-center">${badge}</td>`;
                tb.appendChild(tr);
            });
        } catch (e) {
            tb.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger">Error al cargar.</td></tr>';
        }
    }

    function chqToggleAll(el) {
        document.querySelectorAll('.chq-check').forEach(c => c.checked = el.checked);
    }

    // Clic en cualquier parte de la fila marca/desmarca su cheque (el clic sobre el
    // propio checkbox ya lo cambia el navegador). "Todos" se sincroniza con las filas.
    // Delegado en document: el modal se declara más abajo que este script.
    document.addEventListener('click', (e) => {
        const tr = e.target.closest('#chq-tbody tr');
        const chk = tr?.querySelector('.chq-check');
        if (!chk) return;
        if (e.target !== chk) chk.checked = !chk.checked;
        const todos = [...document.querySelectorAll('.chq-check')];
        const chkAll = document.getElementById('chq-check-all');
        if (chkAll) chkAll.checked = todos.length > 0 && todos.every(c => c.checked);
    });

    async function imprimirChequesSeleccionados(modo = 'print') {
        const checks = [...document.querySelectorAll('.chq-check:checked')];
        if (!checks.length) { Swal.fire('Sin selección', 'Selecciona al menos un cheque.', 'info'); return; }
        const ids = checks.map(c => c.value);
        const accion = (modo === 'download') ? 'descargar' : 'imprimir';
        const yaImpresos = checks.filter(c => c.dataset.impreso === '1').length;
        if (yaImpresos > 0) {
            const r = await Swal.fire({
                icon: 'warning', title: 'Reimpresión',
                html: `<b>${yaImpresos}</b> de ${ids.length} cheque(s) ya fueron impresos.<br>¿Continuar y ${accion} de todas formas?`,
                showCancelButton: true, confirmButtonText: `Sí, ${accion}`, cancelButtonText: 'Cancelar'
            });
            if (!r.isConfirmed) return;
        }
        if (modo === 'download') descargarChequesPdf(ids.join(','));
        else imprimirChequesDirecto(ids.join(','));
        setTimeout(cargarChequesImprimir, 1500); // refrescar estados
    }

    function addEgresoPago() {
        const c = document.getElementById('eg-add-pago-forma');
        if (!c.value) { Swal.fire('Requerido', 'Seleccione forma de pago', 'warning'); return false; }
        
        const selOpt = c.options[c.selectedIndex];
        const tipoPadre = (selOpt.dataset.tipo || '').toUpperCase();
        const m = parseFloat(document.getElementById('eg-add-pago-monto').value) || 0;
        const r = document.getElementById('eg-add-pago-ref').value;

        if (m <= 0) { Swal.fire('Inválido', 'Monto debe ser mayor a 0', 'warning'); return false; }

        let tipoOp = null;
        let numChq = null;
        let fecChq = null;
        let benefChq = null;

        if (tipoPadre === 'BANCO') {
            tipoOp = document.getElementById('eg-add-pago-tipo-banco').value;
            if (tipoOp === 'CHEQUE') {
                numChq = document.getElementById('eg-add-pago-num-cheque').value.trim();
                fecChq = document.getElementById('eg-add-pago-fecha-cheque').value;
                benefChq = document.getElementById('eg-add-pago-benef-cheque').value.trim().toUpperCase() || null;
                if (!numChq) { Swal.fire('Campo requerido', 'Ingrese número de cheque', 'warning'); return false; }
                if (!fecChq) { Swal.fire('Campo requerido', 'Ingrese fecha de cobro del cheque', 'warning'); return false; }
                const maxFecChq = new Date(); maxFecChq.setFullYear(maxFecChq.getFullYear() + 1);
                if (new Date(fecChq + 'T00:00:00') > maxFecChq) {
                    Swal.fire('Fecha Inválida', 'La fecha de cobro del cheque no puede ser mayor a 1 año desde hoy.', 'warning');
                    return false;
                }
            }
        }

        pagosEgreso.push({
            id_forma: c.value,
            nombre: selOpt.dataset.nombre || selOpt.text, // sin el " — $saldo" de la etiqueta
            monto: m,
            ref: r,
            tipo_operacion_bancaria: tipoOp,
            numero_cheque: numChq,
            fecha_cobro: fecChq,
            beneficiario_cheque: benefChq
        });

        // Reset inputs
        document.getElementById('eg-add-pago-ref').value = '';
        document.getElementById('eg-add-pago-num-cheque').value = '';
        document.getElementById('eg-add-pago-fecha-cheque').value = '';
        document.getElementById('eg-add-pago-benef-cheque').value = '';

        renderPagosEgreso();
        // Pre-cargar el monto con lo que aún falta por pagar.
        document.getElementById('eg-add-pago-monto').value = egPendientePago().toFixed(2);
        return true;
    }

    // ── Fila de captura tomada al guardar ─────────────────────────────────────
    // Con una sola forma de pago el usuario no necesita pulsar "+": la fila de captura ya
    // trae el monto pendiente (egPendientePago) y, si hay favorito, la forma. Al guardar (alta
    // o edición), si esa fila tiene forma y monto y aún falta cubrir el total, se agrega como
    // si se hubiera pulsado "+" (misma función, mismas validaciones de cheque/banco).
    // Devuelve false solo si la fila tenía datos inválidos (el aviso ya se mostró).
    function egTomarFilaPagoPendiente(total) {
        if (esEgresoSoloLectura) return true;
        const c = document.getElementById('eg-add-pago-forma');
        const m = parseFloat(document.getElementById('eg-add-pago-monto').value) || 0;
        if (!c || c.disabled || !c.value || m <= 0) return true;
        const sum = pagosEgreso.reduce((a, b) => a + b.monto, 0);
        if (total - sum <= 0.009) return true; // ya cuadra: no hay nada que tomar
        if (addEgresoPago()) return true;
        egMostrarPestanaPagos();
        return false;
    }

    /** Formas de pago en el formato que recibe el servidor (alta y edición). */
    function egPagosPayload() {
        return pagosEgreso.map(p => ({
            id_forma_pago: p.id_forma,
            monto: p.monto,
            referencia: p.ref,
            tipo_operacion_bancaria: p.tipo_operacion_bancaria,
            numero_cheque: p.numero_cheque,
            fecha_cobro: p.fecha_cobro,
            beneficiario_cheque: p.beneficiario_cheque
        }));
    }

    function egMostrarPestanaPagos() {
        if (!window.bootstrap) return;
        const gen = document.getElementById('tab-egreso-gen-btn');
        if (gen) bootstrap.Tab.getOrCreateInstance(gen).show();
        const sub = document.querySelector('a[href="#eg-subtab-pag"]');
        if (sub) bootstrap.Tab.getOrCreateInstance(sub).show();
    }

    /** Valida que las formas de pago cubran el total; si no, muestra cuánto falta y abre la pestaña. */
    function egValidarCuadrePagos(total) {
        const sum = pagosEgreso.reduce((a, b) => a + b.monto, 0);
        const falta = +(total - sum).toFixed(2);
        if (Math.abs(falta) <= 0.01) return true;
        egMostrarPestanaPagos();
        let msg;
        if (falta > 0 && pagosEgreso.length === 0) {
            msg = `Elija la forma de pago del egreso ($${total.toFixed(2)}) en la pestaña "Formas de Pago".`;
        } else if (falta > 0) {
            msg = `Faltan $${falta.toFixed(2)} por asignar a una forma de pago (pagos $${sum.toFixed(2)} de $${total.toFixed(2)}).`;
        } else {
            msg = `Las formas de pago ($${sum.toFixed(2)}) superan el total del egreso ($${total.toFixed(2)}) en $${(-falta).toFixed(2)}.`;
        }
        Swal.fire('Formas de pago', msg, 'warning');
        return false;
    }

    // ── Navegación Anterior / Siguiente entre egresos (encabezado del modal) ──────────
    // Recorre las filas visibles de #tbodyEgresos (mismo filtro y orden que ve el usuario).
    // En el borde de la página carga la página vecina con EGR_fetchSearch y abre su
    // primera/última fila.
    let egNavId = null;       // egreso que muestra el modal (null = egreso nuevo)
    let egNavOcupado = false; // evita dobles clics mientras carga el siguiente
    let egNavFoto = null;     // estado del egreso recién abierto, para detectar cambios sin guardar

    // Foto de lo que el usuario puede editar (cabecera + documentos + otros conceptos +
    // formas de pago). Se toma al terminar de hidratar el egreso y se compara al navegar.
    function egNavTomarFoto() {
        const v = id => document.getElementById(id)?.value ?? '';
        return JSON.stringify({
            fecha: v('eg-input-fecha'), tipoSujeto: v('eg-select-tipo-sujeto'),
            idSujeto: v('eg-input-id-sujeto'), obs: v('eg-input-obs'),
            docs: docsEgreso, manual: manualEgreso,
            // Fecha de cobro y nombre en el cheque se guardan al instante (sus propios
            // endpoints): no cuentan como cambios pendientes.
            pagos: pagosEgreso.map(p => [p.id_pago, p.id_forma, p.monto, p.ref, p.tipo_operacion_bancaria, p.numero_cheque])
        });
    }

    function egNavHayCambios() {
        return !esEgresoSoloLectura && egNavFoto !== null && egNavTomarFoto() !== egNavFoto;
    }

    function egNavFilas() {
        return Array.from(document.querySelectorAll('#tbodyEgresos tr[data-id]'));
    }

    function egNavPaginaHabilitada(dir) {
        const btns = document.querySelectorAll('#paginationContainer button');
        const b = dir < 0 ? btns[0] : btns[btns.length - 1];
        return !!b && !b.disabled;
    }

    function egNavActualizar() {
        const cont = document.getElementById('eg-nav-registro');
        if (!cont) return;
        cont.classList.toggle('d-none', !egNavId);
        // La X trae margin-left:auto; con las flechas visibles, el ms-auto lo llevan ellas.
        document.querySelector('#modalNuevoEgreso .modal-header > .btn-close')?.classList.toggle('ms-0', !!egNavId);
        if (!egNavId) return;
        const filas = egNavFilas();
        const idx = filas.findIndex(tr => tr.dataset.id === String(egNavId));
        const hayAnt = idx > 0 || egNavPaginaHabilitada(-1);
        const haySig = (idx >= 0 && idx < filas.length - 1) || egNavPaginaHabilitada(1);
        document.getElementById('btnEgresoAnterior').disabled  = egNavOcupado || !hayAnt;
        document.getElementById('btnEgresoSiguiente').disabled = egNavOcupado || !haySig;
        filas.forEach(tr => tr.classList.toggle('table-active', tr.dataset.id === String(egNavId)));
    }

    window.EGR_navegarRegistro = async function (dir) {
        if (egNavOcupado || !egNavId) return;
        if (egNavHayCambios()) {
            const r = await Swal.fire({
                icon: 'warning',
                title: 'Cambios sin guardar',
                text: 'Modificó este egreso y no pulsó Actualizar. Si continúa, esos cambios se pierden.',
                showCancelButton: true,
                confirmButtonText: 'Descartar y continuar',
                cancelButtonText: 'Seguir editando',
                confirmButtonColor: '#dc3545',
                reverseButtons: true,
                target: document.getElementById('modalNuevoEgreso')
            });
            if (!r.isConfirmed) return;
        }
        egNavOcupado = true;
        egNavActualizar();
        try {
            let filas = egNavFilas();
            const idx = filas.findIndex(tr => tr.dataset.id === String(egNavId));
            let destino = idx >= 0 ? filas[idx + dir] : null;
            if (!destino && egNavPaginaHabilitada(dir)) {
                await window.EGR_fetchSearch((window.EGR_currentPage || 1) + dir);
                filas = egNavFilas();
                destino = dir > 0 ? filas[0] : filas[filas.length - 1];
            }
            if (destino) abrirModalEgresoVer(parseInt(destino.dataset.id, 10));
        } finally {
            egNavOcupado = false;
            egNavActualizar();
        }
    };

    document.addEventListener('keydown', (ev) => {
        if (!ev.altKey || (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight')) return;
        if (!document.getElementById('modalNuevoEgreso')?.classList.contains('show')) return;
        ev.preventDefault();
        window.EGR_navegarRegistro(ev.key === 'ArrowLeft' ? -1 : 1);
    });

    document.getElementById('modalNuevoEgreso')?.addEventListener('hidden.bs.modal', () => {
        document.querySelectorAll('#tbodyEgresos tr.table-active').forEach(tr => tr.classList.remove('table-active'));
    });

    function abrirModalEgreso(esNuevo = true) {
        if (esNuevo) egMostrarConceptoDocumento(null); // quita el concepto inactivo del documento anterior
        egNavId = null;
        egNavFoto = null;
        egNavActualizar();
        document.getElementById('modalEgresoTitulo').textContent = 'Registrar Nuevo Egreso';
        document.getElementById('modalEgresoIcono').className = 'bi bi-cash-stack text-primary me-2';
        document.getElementById('formEgresoModal').reset();
        // Quitar la serie "prestada" que pudo inyectar seleccionarSerieDocumentoEgreso() al abrir
        // un documento cuyo punto ya no está en el combo: un egreso NUEVO solo puede emitirse
        // con las series activas que renderizó el servidor.
        document.querySelectorAll('#eg-select-punto option[data-temporal]').forEach(o => o.remove());
        document.querySelectorAll('#eg-select-proyecto option[data-temporal]').forEach(o => o.remove());
        document.getElementById('eg-input-id').value = '';
        document.getElementById('eg-input-id-sujeto').value = '';

        const boxSaldoEgr = document.getElementById('eg-saldo-forma');
        if (boxSaldoEgr) { boxSaldoEgr.classList.add('d-none'); boxSaldoEgr.innerHTML = ''; }

        // Reset pestaña Asiento contable (placeholder para registros nuevos)
        if (_egAsientoTab) _egAsientoTab.limpiar();

        // Un egreso nuevo aún no tiene asiento contable: ocultar la pestaña hasta que se guarde.
        const tabCntLiEg = document.getElementById('tab-egreso-cnt-li');
        if (tabCntLiEg) tabCntLiEg.classList.toggle('d-none', esNuevo);
        if (esNuevo) document.getElementById('tab-egreso-gen-btn')?.click();

        esEgresoAnulado = false;
        esEgresoSoloLectura = false;
        // Egreso nuevo: Observaciones se completa sola. Al abrir uno guardado no se pisa lo
        // guardado; abrirModalEgresoVer() decide tras hidratar (ver egGenerarObservaciones).
        egObsAuto = esNuevo;
        document.getElementById('eg-bloqueo-aviso')?.classList.add('d-none');
        const btnG = document.getElementById('btnGuardarEgreso');
        btnG.classList.remove('d-none');
        btnG.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar';
        btnG.onclick = () => guardarEgreso(); // Restablecer a callback normal

        setControlesGeneralesHabilitados(true);
        setPagosControlesHabilitados(true);

        document.getElementById('eg-footer-ver-extra').classList.add('d-none');
        document.getElementById('btnPdfEgreso').classList.add('d-none');
        document.getElementById('btnExcelEgreso').classList.add('d-none');
        document.getElementById('btnCorreoEgreso').classList.add('d-none');
        document.getElementById('eg-input-fecha').value = CMG_fechaLocal();
        
        // Resetear controles dinámicos de pagos
        document.getElementById('eg-add-pago-forma').value = '';
        document.getElementById('eg-wrapper-banco-extra').classList.add('d-none');
        
        docsEgreso = []; manualEgreso = []; pagosEgreso = []; pagosAnuladosEgreso = [];
        const p = document.getElementById('eg-select-punto');
        if(p && esNuevo) syncEgresoSecuencial(p.value);
        
        document.getElementById('eg-select-concepto').value = '';
        manejarCambioConceptoEgreso(document.getElementById('eg-select-concepto'));
        setConceptoEgresoBotonesDisabled(false);

        // Aplicar preferencias/favoritos del usuario
        if (typeof window.aplicarFavoritosModal === 'function') {
            window.aplicarFavoritosModal('#modalNuevoEgreso');
        }

        renderPagosEgreso();
        recalcEgresoTot();

        const t = new bootstrap.Tab(document.querySelector('#tabsModalEgreso a[href="#eg-tab-general"]'));
        t.show();
        
        // getOrCreateInstance (no `new`): si el modal ya está abierto —al recargarlo tras guardar—
        // reutiliza la instancia y show() no hace nada, en vez de crear otra con su propio fondo.
        const m = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNuevoEgreso'));
        m.show();
    }

    /**
     * Arma el detalle del egreso (documentos pendientes + "otros conceptos") a partir del
     * estado del modal, con las mismas validaciones tanto al REGISTRAR como al EDITAR un
     * egreso guardado. Devuelve null si algo no cuadra (ya avisó al usuario con Swal).
     */
    function egConstruirDetalles() {
        // Documentos pendientes (Compra/Liquidación/Nómina) y "Otros conceptos" (líneas
        // manuales) se combinan en el mismo egreso: ya no son excluyentes.
        const docsSel = docsEgreso.filter(d => d.seleccionado && d.pagado > 0);
        const manualCon = manualEgreso.filter(m => m.desc.trim() !== '' || m.monto > 0);

        if (docsSel.length === 0 && manualCon.length === 0) {
            Swal.fire('Atención', 'Agregue al menos un documento pendiente o un concepto/ítem manual.', 'warning');
            return null;
        }

        if (manualCon.some(m => m.monto <= 0)) {
            Swal.fire('Atención', 'Todos los montos en la cuadrícula de "Otros conceptos" deben ser superiores a cero.', 'warning');
            return null;
        }

        // Validar que ningún abono de documento supere el límite permitido
        const invalido = docsSel.find(s => s.pagado > s.pendiente + 0.01);
        if (invalido) {
            Swal.fire('Monto Inválido', `El monto a pagar ($${invalido.pagado.toFixed(2)}) en el documento ${invalido.numero} no puede superar su saldo pendiente de $${invalido.pendiente.toFixed(2)}.`, 'warning');
            return null;
        }

        // Si se mezcla un documento de módulo con líneas manuales, cada línea manual debe
        // traer SU PROPIA cuenta contable: si no, heredaría por defecto la cuenta "oficial"
        // del último concepto tocado (p. ej. Cuentas por Pagar de la compra), clasificando
        // mal un gasto que no tiene nada que ver con esa cartera.
        if (docsSel.length > 0 && manualCon.length > 0) {
            const sinCuenta = manualCon.find(m => !m.id_cuenta);
            if (sinCuenta) {
                Swal.fire('Falta cuenta contable', `Indique la cuenta contable de la línea "${sinCuenta.desc || 'Otros conceptos'}": al combinarla con un documento (compra, liquidación, etc.) no se puede asumir una cuenta por defecto.`, 'warning');
                return null;
            }
        }

        const detalles = [];

        manualCon.forEach(m => {
            detalles.push({ tipo_documento: 'MANUAL', descripcion: m.desc, monto_documento: m.monto, saldo_anterior: m.monto, monto_pagado: m.monto, saldo_actual: 0, id_cuenta_contable: m.id_cuenta || null });
        });

        docsSel.forEach(s => {
            if (Array.isArray(s.items) && s.items.length > 0) {
                // Un renglón por ítem pagado (mismo documento; el saldo se calcula por SUMA)
                s.items.forEach(it => {
                    if ((it.pagado || 0) <= 0) return;
                    const tItem = it.total || it.pagado;
                    detalles.push({
                        tipo_documento: s.tipo_bd,
                        id_referencia_documento: s.id,
                        numero_documento: s.numero,
                        fecha_documento: s.fecha || '',
                        descripcion: `${s.numero} · ${it.desc}`,
                        monto_documento: tItem,
                        saldo_anterior: tItem,
                        monto_pagado: it.pagado,
                        saldo_actual: Math.max(0, tItem - it.pagado)
                    });
                });
            } else {
                detalles.push({
                    tipo_documento: s.tipo_bd,
                    id_referencia_documento: s.id,
                    numero_documento: s.numero,
                    fecha_documento: s.fecha || '',
                    monto_documento: s.total,
                    saldo_anterior: s.pendiente,
                    monto_pagado: s.pagado,
                    saldo_actual: s.pendiente - s.pagado
                });
            }
        });

        return { detalles, docsSel };
    }

    // Un solo guardado a la vez: sin este candado, un doble clic durante la verificación del
    // periodo (await) mandaba dos guardados y, con un pago parcial, se registraban dos egresos
    // (el botón se deshabilitaba recién después de esa espera).
    let egGuardando = false;
    async function guardarEgreso() {
        if (egGuardando) return;
        egGuardando = true;
        const btnG = document.getElementById('btnGuardarEgreso');
        if (btnG) btnG.disabled = true;
        try {
            await guardarEgresoInterno();
        } finally {
            // Si algo terminó sin mostrar otro mensaje, no dejar colgado el aviso "Guardando…".
            if (Swal.isLoading()) Swal.close();
            egGuardando = false;
            if (btnG) btnG.disabled = false;
        }
    }

    async function guardarEgresoInterno() {
        const tS = document.getElementById('eg-select-tipo-sujeto').value;
        const inputFec = document.getElementById('eg-input-fecha').value;
        const hoy = CMG_fechaLocal();
        if (inputFec > hoy) {
            Swal.fire('Fecha Inválida', 'La fecha de emisión no puede ser posterior a la fecha actual.', 'warning');
            return;
        }

        const data = {
            fecha_emision: document.getElementById('eg-input-fecha').value,
            establecimiento: document.getElementById('eg-txt-establecimiento').value,
            punto_emision: document.getElementById('eg-txt-punto').value,
            id_punto_emision: document.getElementById('eg-select-punto').value,
            secuencial: document.getElementById('eg-input-secuencial').value,
            tipo_egreso: document.getElementById('eg-input-tipo-egreso').value,
            id_egreso_concepto: document.getElementById('eg-select-concepto').value,
            tipo_sujeto: tS,
            observaciones: document.getElementById('eg-input-obs').value,
            ...egProyectoPayload(),
            detalles: [],
            pagos: [] // se arma con egPagosPayload() después de tomar la fila de captura
        };

        const valSujeto = document.getElementById('eg-input-id-sujeto').value;
        if (!valSujeto) { Swal.fire('Requerido', 'Seleccione un Beneficiario (Proveedor/Empleado) válido.', 'warning'); return; }

        if (tS === 'PROVEEDOR') data.id_proveedor = valSujeto;
        else if (tS === 'EMPLEADO') data.id_empleado = valSujeto;

        if (!data.id_egreso_concepto) { Swal.fire('Requerido', 'Debe seleccionar el Concepto del Egreso.', 'warning'); return; }

        const construido = egConstruirDetalles();
        if (!construido) return;
        const docsSel = construido.docsSel;
        data.detalles = construido.detalles;

        data.monto_total = data.detalles.reduce((a,b)=>a+b.monto_pagado,0);
        // Formas de pago: la fila de captura (forma + monto) se toma sola si el usuario no
        // pulsó "+"; solo con varias formas hace falta agregarlas a la lista.
        if (!egTomarFilaPagoPendiente(data.monto_total)) return;
        if (!egValidarCuadrePagos(data.monto_total)) return;
        data.pagos = egPagosPayload();
        // renderPagosEgreso() pudo actualizar el texto automático de observaciones con la forma tomada.
        data.observaciones = document.getElementById('eg-input-obs').value;

        // Validación 1 (cliente): fecha de emisión no puede ser anterior a la fecha de los documentos
        for (const d of docsSel) {
            if (d.fecha && data.fecha_emision < d.fecha) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Fecha inválida',
                    html: `La fecha de emisión del egreso no puede ser anterior a la fecha del documento <strong>${d.numero}</strong> (${d.fecha.split('-').reverse().join('/')}).`
                });
                return;
            }
        }

        // Desde aquí todo va al servidor (periodo, guardado, asiento y recarga del egreso): se avisa
        // para que el usuario no quede sin respuesta hasta el mensaje final. Cualquier Swal posterior
        // (error, pregunta "Registrar nuevo", toast) reemplaza este aviso.
        egMostrarGuardando(!document.getElementById('eg-input-id').value);

        // Validación 2 (servidor): verificar que la fecha esté dentro de un periodo contable abierto
        try {
            const periodoRes = await fetch(`${EGR_URL}/verificarPeriodoAjax?fecha=${encodeURIComponent(data.fecha_emision)}`);
            const periodoJson = await periodoRes.json();
            if (!periodoJson.ok) {
                Swal.fire({ icon: 'error', title: 'Periodo Contable Cerrado', text: periodoJson.mensaje });
                return;
            }
        } catch (e) {
            Swal.fire('Error', 'No se pudo verificar el periodo contable. Intente de nuevo.', 'error');
            return;
        }

        const b = document.getElementById('btnGuardarEgreso'); b.disabled = true;
        const eraNuevo = !document.getElementById('eg-input-id').value; // "Registrar nuevo" solo al crear
        return fetch(`${EGR_URL}/guardarAjax`, {
            method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body: 'data=' + encodeURIComponent(JSON.stringify(data))
        }).then(r=>r.json()).then(res => {
            if(res.ok) {
                // Actualizar el registro en el listado (misma página, orden y filtros)
                EGR_mostrarRegistroGuardado(res.id, res.fila);
                // El modal NO se cierra: se recarga en el mismo lugar con el egreso ya guardado
                // (número asignado, botones de PDF/correo/cheques, pestaña Asiento), para seguir
                // trabajando sobre él. abrirModalEgreso() usa getOrCreateInstance, así que el
                // show() sobre el modal ya abierto no duplica el fondo.
                // Se ESPERA la recarga: hasta que deja el botón en "Actualizar", egGuardando y el
                // botón desactivado impiden que otro clic cree un segundo egreso.
                return abrirModalEgresoVer(res.id).then(() => {
                    // Egreso nuevo ya recargado (eg-input-id con el id creado): ofrecer seguir
                    // con otro en el mismo modal sin cerrar y volver a pulsar "Nuevo".
                    // Al actualizar, el aviso es el toast (va después de la recarga para no
                    // cerrar antes de tiempo el "Guardando…").
                    if (eraNuevo) egPreguntarRegistrarOtro(res.mensaje);
                    else Toast.fire({ icon: 'success', title: res.mensaje });
                }, () => {
                    // Guardado pero sin poder recargarlo: se oculta Guardar para no crear otro.
                    b.classList.add('d-none');
                    Swal.fire('Egreso guardado', 'El egreso se registró, pero no se pudo volver a abrir. Ábralo desde el listado para seguir trabajando en él.', 'warning');
                });
            } else {
                b.disabled = false;
                Swal.fire('Error al guardar', res.mensaje, 'error');
            }
        }).catch(e=> { 
            b.disabled = false; 
            Swal.fire('Error de Red', 'No se pudo completar la operación en este momento.', 'error'); 
        });
    }

    // Aviso bloqueante mientras el guardado va al servidor (el botón desactivado solo no se nota).
    function egMostrarGuardando(nuevo) {
        Swal.fire({
            title: nuevo ? 'Guardando egreso…' : 'Actualizando egreso…',
            text: 'Por favor espere.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });
    }

    // Tras crear un egreso: "Registrar nuevo" limpia el modal (abrirModalEgreso) para empezar
    // uno nuevo en el acto; "Seguir en este" deja abierto el recién guardado (PDF, cheques, asiento);
    // "Cerrar" cierra el modal del egreso y vuelve al listado.
    function egPreguntarRegistrarOtro(mensaje) {
        Swal.fire({
            icon: 'success',
            title: mensaje || 'Egreso guardado',
            text: '¿Desea registrar un nuevo egreso o seguir en este?',
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonText: '<i class="bi bi-plus-circle me-1"></i> Registrar nuevo',
            cancelButtonText: 'Seguir en este',
            denyButtonText: '<i class="bi bi-x-lg me-1"></i> Cerrar',
            denyButtonColor: '#6c757d',
            reverseButtons: true,
            allowOutsideClick: false
        }).then(r => {
            if (r.isConfirmed) abrirModalEgreso();
            else if (r.isDenied) bootstrap.Modal.getInstance(document.getElementById('modalNuevoEgreso'))?.hide();
        });
    }

    function abrirPdfEgreso() {
        const id = document.getElementById('eg-input-id').value;
        if (!id) return;
        CMG_pdfDocumento(`${EGR_URL}/pdf?id=${id}&_=${Date.now()}`);
    }

    function exportarExcelEgreso() {
        const id = document.getElementById('eg-input-id').value;
        if (!id) return;
        const url = `${EGR_URL}/exportarExcelAjax?id=${id}`;
        CMG_descargar(url);
    }

    async function enviarCorreoEgreso() {
        const id = document.getElementById('eg-input-id').value;
        if (!id) return;
        const emailPrecargado = document.getElementById('btnCorreoEgreso').dataset.email || '';
        const { value: correo } = await Swal.fire({
            title: 'Enviar comprobante',
            input: 'email',
            inputLabel: 'Correo del destinatario',
            inputPlaceholder: 'proveedor@correo.com',
            inputValue: emailPrecargado,
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-envelope me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            target: document.getElementById('modalNuevoEgreso'),
            inputValidator: (v) => {
                if (!v || !v.trim()) return 'Ingrese un correo.';
                if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v.trim())) return 'Correo no válido.';
            }
        });
        if (correo === undefined) return;

        Swal.fire({ title: 'Enviando…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        try {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('correo', correo || '');
            const res = await fetch(`${EGR_URL}/enviarCorreoAjax`, { method: 'POST', body: fd });
            const json = await res.json();
            Swal.fire({ icon: json.ok ? 'success' : 'error', title: json.ok ? 'Enviado' : 'Atención', text: json.mensaje });
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo enviar el correo.' });
        }
    }

    function abrirModalEgresoVer(id) {
        return fetch(`${EGR_URL}/getEgresoAjax?id=${id}`).then(r=>r.json()).then(res => {
            if(!res.ok) return alert(res.mensaje);
            const e = res.data;
            abrirModalEgreso(false);
            egNavId = e.id;
            egNavActualizar();
            // Periodo contable cerrado (lo calcula el servidor con la misma regla que aplica al
            // guardar/anular): el modal abre en solo lectura y avisa el motivo, en vez de dejar
            // editar y rechazar recién al pulsar Actualizar.
            const periodoCerrado = (e.periodo_cerrado === true || e.periodo_cerrado === 't' || e.periodo_cerrado === 1 || e.periodo_cerrado === '1');
            esEgresoAnulado     = (e.estado === 'anulado');
            esEgresoSoloLectura = esEgresoAnulado || periodoCerrado;
            document.getElementById('modalEgresoTitulo').textContent = esEgresoSoloLectura ? `Ver Egreso #${e.numero_egreso}` : `Editar Egreso #${e.numero_egreso}`;
            document.getElementById('modalEgresoIcono').className = esEgresoSoloLectura ? 'bi bi-eye text-primary me-2' : 'bi bi-pencil-square text-primary me-2';
            document.getElementById('eg-input-id').value = e.id;
            document.getElementById('btnPdfEgreso').classList.remove('d-none');
            document.getElementById('btnExcelEgreso').classList.remove('d-none');
            const _btnCorreoEg = document.getElementById('btnCorreoEgreso');
            _btnCorreoEg.classList.remove('d-none');
            _btnCorreoEg.dataset.email = e.sujeto_email || '';
            document.getElementById('eg-input-fecha').value = e.fecha_emision;
            // Mostrar la serie (punto) original del documento, sin disparar el cálculo del siguiente
            // secuencial (inyecta una opción temporal si esa serie ya no está en el combo).
            seleccionarSerieDocumentoEgreso(e);
            document.getElementById('eg-input-secuencial').value = String(e.secuencial ?? '').padStart(9,'0');
            document.getElementById('eg-input-obs').value = e.observaciones || '';
            egSeleccionarProyecto(e);
            const comp = e.tipo_egreso || 'GENERAL';
            document.getElementById('eg-input-tipo-egreso').value = comp;
            egMostrarConceptoDocumento(e.concepto_documento); // concepto inactivo: igual se muestra
            document.getElementById('eg-select-concepto').value = e.id_egreso_concepto;
            sincronizarBotonesConceptoEgreso(e.id_egreso_concepto);
            setConceptoEgresoBotonesDisabled(true); // En modo ver/editar el concepto es de solo lectura

            const ts = e.tipo_sujeto || 'PROVEEDOR';
            document.getElementById('eg-select-tipo-sujeto').value = ts;
            toggleBuscadorSujeto(ts);
            document.getElementById('eg-input-id-sujeto').value = e.id_proveedor || e.id_empleado || '';

            // Documentos y "Otros conceptos" ya no son excluyentes: un egreso guardado puede
            // traer ambos a la vez (p. ej. una factura de compra + un gasto sin sustento).
            // Se separan por tipo_documento y se hidratan los dos bloques juntos.
            document.getElementById('eg-search-input').value = e.sujeto_nombre;

            manualEgreso = (e.detalles || [])
                .filter(d => (d.tipo_documento || 'MANUAL') === 'MANUAL')
                .map(d => ({
                    desc: d.descripcion || 'Detalle',
                    monto: parseFloat(d.monto_pagado),
                    id_cuenta: d.id_cuenta_contable ? parseInt(d.id_cuenta_contable) : 0,
                    cuenta_codigo: d.cuenta_codigo || '',
                    cuenta_nombre: d.cuenta_nombre || ''
                }));
            // Línea guardada sin cuenta (migrada): se muestra la del concepto, que es la que usa
            // el asiento para ella.
            egAplicarCuentaConceptoALineas();

            // Hidratar docsEgreso agrupando por documento (varias filas = pago por ítems)
            docsEgreso = [];
            const _egGrupos = {};
            (e.detalles || []).filter(d => (d.tipo_documento || 'MANUAL') !== 'MANUAL').forEach(d => {
                const tipoBd = d.tipo_documento || comp;
                // Sin documento enlazado (p. ej. nómina migrada cuyo rol no se migró) cada línea va aparte:
                // agrupar por id nulo juntaba en una sola fila los pagos de distintos empleados.
                const key = tipoBd + ':' + (d.id_referencia_documento != null ? d.id_referencia_documento : ('linea' + d.id));
                const prefItem = (d.numero_documento || '') + ' · ';
                const esItem = (d.descripcion || '').startsWith(prefItem);
                if (!_egGrupos[key]) {
                    _egGrupos[key] = {
                        id:          d.id_referencia_documento,
                        tipo_bd:     tipoBd,
                        numero:      d.numero_documento || '-',
                        descripcion: d.descripcion || '',
                        fecha:       d.fecha_documento || null,
                        total:       0,
                        pendiente:   0,
                        seleccionado: true,
                        pagado:      0,
                        items:       [],
                        _hasItems:   false
                    };
                    docsEgreso.push(_egGrupos[key]);
                }
                const g = _egGrupos[key];
                g.total     += parseFloat(d.monto_documento || 0);
                g.pendiente += parseFloat(d.saldo_anterior || d.monto_documento || 0);
                g.pagado    += parseFloat(d.monto_pagado || 0);
                if (esItem) {
                    g._hasItems = true;
                    g.items.push({ desc: (d.descripcion || '').slice(prefItem.length) || d.numero_documento, pagado: parseFloat(d.monto_pagado || 0), total: parseFloat(d.monto_documento || 0) });
                }
            });
            docsEgreso.forEach(g => { if (!g._hasItems) g.items = null; delete g._hasItems; });

            // Rellenar la cuenta contable del concepto en líneas manuales sin cuenta propia
            // (mismo fix que egCambiarConcepto/manejarCambioConceptoEgreso): al ABRIR un
            // egreso ya guardado, el concepto se fija por código (línea 2010) y el select
            // queda deshabilitado — nunca dispara esos handlers, así que las líneas MANUAL
            // que nunca tuvieron cuenta persistida (registros de antes de esta corrección, o
            // sin match en la inferencia por descripción) se quedaban sin cuenta al editar.
            if (docsEgreso.length === 0) {
                const cuentaEd = egConceptoCuentaActual();
                if (cuentaEd.id_cuenta) {
                    manualEgreso.forEach(m => {
                        if (!m.id_cuenta) {
                            m.id_cuenta = cuentaEd.id_cuenta;
                            m.cuenta_codigo = cuentaEd.cuenta_codigo;
                            m.cuenta_nombre = cuentaEd.cuenta_nombre;
                        }
                    });
                }
            }

            // Renderizado diferido hasta que se definan los permisos visuales más abajo
            // (isReadOnly depende de eg-input-obs, que aún no se ha fijado en este punto).

            // Los cheques con estado_cheque='anulado' son historial: van aparte, no se
            // editan ni se cuentan en el total de formas de pago.
            const _pagosActivos = (e.pagos || []).filter(p => p.estado_cheque !== 'anulado');
            const _pagosAnulados = (e.pagos || []).filter(p => p.estado_cheque === 'anulado');

            pagosEgreso = _pagosActivos.map(p=>({
                id_pago: p.id,
                id_forma: p.id_forma_pago,
                nombre: p.forma_pago_nombre,
                monto: parseFloat(p.monto),
                ref: p.referencia,
                tipo_operacion_bancaria: p.tipo_operacion_bancaria,
                numero_cheque: p.numero_cheque,
                fecha_cobro: p.fecha_cobro,
                beneficiario_cheque: p.beneficiario_cheque,
                conciliado: (p.cheque_conciliado === true || p.cheque_conciliado === 't' || p.cheque_conciliado === 1 || p.cheque_conciliado === '1'),
                // Fecha Banco de Control Bancario: cuándo se hizo efectivo el cheque.
                fecha_banco: p.cheque_fecha_banco || null
            }));

            pagosAnuladosEgreso = _pagosAnulados.map(p=>({
                numero_cheque: p.numero_cheque,
                monto: parseFloat(p.monto),
                motivo_anulacion_cheque: p.motivo_anulacion_cheque,
                anulado_cheque_at: p.anulado_cheque_at
            }));

            const btnGuardar = document.getElementById('btnGuardarEgreso');

            if (esEgresoSoloLectura) {
                // Modo estrictamente solo lectura: anulado o periodo contable cerrado
                setControlesGeneralesHabilitados(false);
                setConceptoEgresoBotonesDisabled(true);
                btnGuardar.classList.add('d-none');
                setPagosControlesHabilitados(false);
                document.getElementById('eg-input-fecha').disabled = true;
                if (esEgresoAnulado) {
                    document.getElementById('modalEgresoTitulo').innerHTML += ' <span class="badge bg-danger ms-2">ANULADO</span>';
                }
                if (periodoCerrado) {
                    document.getElementById('modalEgresoTitulo').innerHTML += ' <span class="badge bg-warning text-dark ms-2">PERIODO CERRADO</span>';
                    const aviso    = document.getElementById('eg-bloqueo-aviso');
                    const avisoTxt = document.getElementById('eg-bloqueo-aviso-texto');
                    if (avisoTxt) avisoTxt.textContent = esEgresoAnulado
                        ? 'Este egreso está anulado y su periodo contable está cerrado: es de solo lectura.'
                        : 'El periodo contable de este egreso está cerrado: es de solo lectura, no puede editarse ni anularse. Para corregirlo, reabra el periodo en Contabilidad → Periodos Contables o registre el ajuste en un periodo abierto.';
                    aviso?.classList.remove('d-none');
                }
            } else {
                // EDITABLE (periodo abierto y no anulado), para CUALQUIER tipo de egreso: fecha,
                // beneficiario, observaciones, documentos pagados y sus montos, otros conceptos y
                // formas de pago. Solo queda fija la identidad del documento: serie, secuencial y
                // concepto de cabecera. El servidor vuelve a validar el periodo (original y nuevo)
                // y el saldo real de cada documento al guardar.
                btnGuardar.classList.remove('d-none');
                btnGuardar.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Actualizar';
                btnGuardar.onclick = () => actualizarPagosEgreso();
                setPagosControlesHabilitados(true);

                document.getElementById('eg-select-punto').disabled = true;
                document.getElementById('eg-select-concepto').disabled = true;
                document.getElementById('eg-input-secuencial').disabled = true;
                setConceptoEgresoBotonesModoEdicion(); // solo el concepto activo, para agregar más documentos del mismo tipo

                document.getElementById('eg-select-tipo-sujeto').disabled = false;
                document.getElementById('eg-search-input').disabled = false;
                document.getElementById('eg-input-obs').disabled = false;
                document.getElementById('eg-input-fecha').disabled = false;
            }

            // Observaciones automáticas al editar: siguen completándose solas únicamente si lo
            // guardado es justo el texto automático (nadie lo reescribió); un texto propio —o
            // vacío, como los egresos anteriores a esta función— no se toca.
            const obsGuardada = (e.observaciones || '').trim();
            egObsAuto = !esEgresoSoloLectura && obsGuardada !== '' && obsGuardada === egGenerarObservaciones();

            // Render único (ambos bloques: documentos + otros conceptos), ya con
            // eg-input-obs.disabled definitivo para que isReadOnly salga correcto.
            renderDocsEgreso();
            renderPagosEgreso();
            recalcEgresoTot();
            egNavFoto = egNavTomarFoto(); // punto de partida para "¿hay cambios sin guardar?"

            // Anular solo cuando se puede editar (no anulado y periodo abierto).
            if (!esEgresoSoloLectura) document.getElementById('eg-footer-ver-extra').classList.remove('d-none');

            // Cargar el asiento contable generado para este egreso
            cargarAsientoContableEgreso(e.id);
        });
    }

    // ── Pestaña Asiento contable ──────────────────────────────────────────────
    // Componente compartido (public/js/modulos/asiento_contable_tab.js): muestra el asiento del
    // egreso y —con permiso de actualizar en Asientos Contables— permite corregirlo y guardarlo,
    // validando que siga cuadrando contra el monto del egreso.
    let _egAsientoTab = null;

    function egAsientoTab() {
        // Sin permiso sobre Asientos Contables la pestaña no se renderiza: nada que inicializar.
        if (!document.getElementById('eg-asiento-tbody')) return null;
        if (!_egAsientoTab && typeof window.crearAsientoTab === 'function') {
            _egAsientoTab = window.crearAsientoTab({
                prefijo: 'eg',
                moduloOrigen: 'egreso',
                // Sin asiento: propone las líneas de las reglas contables y deja registrarlo a
                // mano (ver AsientoManualDocumentoService).
                previewUrl: `${EGR_URL}/getAsientoSugeridoAjax`,
                manualUrl: `${EGR_URL}/registrarAsientoManualAjax`,
                cuentasUrl: `<?= BASE_URL ?>/modulos/plan-cuentas/searchAjaxCuentas`,
                asientosUrl: `<?= BASE_URL ?>/modulos/asientos-contables`
            });
        }
        return _egAsientoTab;
    }

    function cargarAsientoContableEgreso(id) {
        const tab = egAsientoTab();
        if (tab) tab.cargar(id);
    }

    // ── Proyecto del egreso ────────────────────────────────────────────────────
    // Un solo proyecto por egreso; el servidor lo copia a todas las líneas del asiento. El
    // selector solo existe si la empresa tiene proyectos activos: sin él no se manda la clave y
    // el servidor conserva el proyecto que ya tenía el egreso.
    function egProyectoPayload() {
        const sel = document.getElementById('eg-select-proyecto');
        return sel ? { id_proyecto: sel.value } : {};
    }

    /** Fija el proyecto guardado; si ya no está activo (no viene en el combo) lo agrega temporalmente. */
    function egSeleccionarProyecto(e) {
        const sel = document.getElementById('eg-select-proyecto');
        if (!sel) return;
        const id = e.id_proyecto ? String(e.id_proyecto) : '';
        if (id && !sel.querySelector(`option[value="${id}"]`)) {
            const opt = new Option(e.proyecto_nombre || ('Proyecto #' + id), id);
            opt.dataset.temporal = '1';
            sel.appendChild(opt);
        }
        sel.value = id;
    }

    function setControlesGeneralesHabilitados(hab) {
        const els = [
            'eg-select-punto', 'eg-select-concepto',
            'eg-select-tipo-sujeto', 'eg-search-input', 'eg-input-obs', 'eg-select-proyecto'
        ];
        els.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = !hab;
        });

        // Forzar re-renderizado de la grilla manual para sincronizar botones y inputs bloqueados
        const comp = document.getElementById('eg-input-tipo-egreso').value;
        if (comp === 'GENERAL') {
            renderDocsEgreso();
        }
    }

    function setPagosControlesHabilitados(hab) {
        const els = [
            'eg-add-pago-forma', 'eg-add-pago-monto', 'eg-add-pago-ref',
            'eg-add-pago-tipo-banco', 'eg-add-pago-num-cheque', 'eg-add-pago-fecha-cheque',
            'eg-add-pago-benef-cheque'
        ];
        els.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = !hab;
        });
        const btnAddFP = document.querySelector('#eg-subtab-pag button.btn-primary');
        if (btnAddFP) {
            if (hab) btnAddFP.classList.remove('d-none');
            else btnAddFP.classList.add('d-none');
        }
    }

    function actualizarPagosEgreso() {
        const id = document.getElementById('eg-input-id').value;
        if (!id) return;

        const inputFecEdit = document.getElementById('eg-input-fecha').value;
        if (inputFecEdit > CMG_fechaLocal()) {
            Swal.fire('Fecha Inválida', 'La fecha de emisión no puede ser posterior a la fecha actual.', 'warning');
            return;
        }

        // Edición completa, para CUALQUIER tipo de egreso: beneficiario, observaciones,
        // documentos pagados / otros conceptos (mismo armado y validaciones que al registrar)
        // y formas de pago. El servidor (EgresoService::actualizarPagos) reescribe el detalle,
        // revalida periodo contable y saldo real de cada documento, y regenera el asiento.
        const valSujeto = document.getElementById('eg-input-id-sujeto').value;
        if (!valSujeto) {
            Swal.fire('Requerido', 'Debe seleccionar un Beneficiario (Proveedor/Empleado) válido.', 'warning');
            return;
        }

        const construido = egConstruirDetalles();
        if (!construido) return;

        // La fecha de emisión no puede ser anterior a la de los documentos que paga
        for (const d of construido.docsSel) {
            if (d.fecha && inputFecEdit < d.fecha) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Fecha inválida',
                    html: `La fecha de emisión del egreso no puede ser anterior a la fecha del documento <strong>${d.numero}</strong> (${d.fecha.split('-').reverse().join('/')}).`
                });
                return;
            }
        }

        const montoTotal = construido.detalles.reduce((a, b) => a + b.monto_pagado, 0);
        if (!egTomarFilaPagoPendiente(montoTotal)) return;
        if (!egValidarCuadrePagos(montoTotal)) return;

        const btn = document.getElementById('btnGuardarEgreso');
        const oldHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Actualizando...';

        const ts = document.getElementById('eg-select-tipo-sujeto').value;
        const payload = {
            id: id,
            fecha_emision: inputFecEdit,
            tipo_sujeto: ts,
            id_proveedor: ts === 'PROVEEDOR' ? valSujeto : null,
            id_empleado: ts === 'EMPLEADO' ? valSujeto : null,
            observaciones: document.getElementById('eg-input-obs').value,
            ...egProyectoPayload(),
            detalles: construido.detalles,
            monto_total: montoTotal,
            pagos: egPagosPayload(),
            // Cheques marcados para anular en el modal: se anulan en este mismo guardado.
            cheques_anular: pagosAnuladosEgreso
                .filter(p => p.pendiente)
                .map(p => ({ id_pago: p.id_pago, motivo: p.motivo_anulacion_cheque }))
        };

        fetch(`${EGR_URL}/actualizarPagosAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'data=' + encodeURIComponent(JSON.stringify(payload))
        })
        .then(async r => {
            const text = await r.text();
            try {
                return JSON.parse(text);
            } catch (e) {
                throw new Error("El servidor no devolvió un JSON válido. Respuesta: " + text.substring(0, 250));
            }
        })
        .then(res => {
            btn.disabled = false;
            btn.innerHTML = oldHtml;
            if (res.ok) {
                // Igual que al guardar: el modal se queda abierto y se recarga con lo actualizado.
                abrirModalEgresoVer(res.id || id);
                // Actualizar el registro en el listado (misma página, orden y filtros)
                EGR_mostrarRegistroGuardado(res.id || id, res.fila);
                Toast.fire({ icon: 'success', title: res.mensaje });
            } else {
                Swal.fire('Error al actualizar', res.mensaje, 'error');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = oldHtml;
            Swal.fire('Error del Servidor / Red', err.message, 'error');
        });
    }

    function anularEgreso() {
        const id = document.getElementById('eg-input-id').value;
        if (!id) return;
        Swal.fire({
            title: '¿Anular Egreso?',
            text: 'Esta acción anulará el egreso y no podrá deshacerse.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'Cancelar'
        }).then(result => {
            if (result.isConfirmed) {
                fetch(`${EGR_URL}/anularAjax`, {
                    method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'id=' + id
                }).then(r => r.json()).then(res => {
                    if (res.ok) {
                        Swal.fire('Anulado', res.mensaje, 'success').then(() => {
                            bootstrap.Modal.getInstance(document.getElementById('modalNuevoEgreso'))?.hide();
                            window.EGR_fetchSearch(1);
                        });
                    } else {
                        Swal.fire('Error', res.mensaje, 'error');
                    }
                });
            }
        });
    }

    // Global para orden
    window.currentSort = '<?= $ordenCol ?>';
    window.currentDir = '<?= $ordenDir ?>';
    // Orden múltiple (Shift+clic): lista completa de criterios, en el formato que lee
    // OrdenListado en PHP. currentSort/currentDir quedan como el principal.
    window.currentSorts = <?= $ordenJson ?? '[]' ?>;
    let EGR_sorter = null;
    // Página que se está viendo: al guardar, el listado se repinta en ESTA página.
    window.EGR_currentPage = <?= (int) $page ?>;
    window.EGR_cambiarPaginaAjax = (p) => window.EGR_fetchSearch(p);

    /**
     * Tras guardar un egreso (nuevo o editado): repinta el listado en la misma página, con
     * el mismo buscador/filtros y orden, y resalta la fila del egreso guardado. Esa fila se
     * pone con el HTML que devolvió el servidor al guardar (el mismo partial del listado):
     * así se ve actualizada aunque el refresco fallara, y aparece arriba de todo aunque no
     * caiga en la página actual (un egreso nuevo viendo la página 3, o uno que el filtro
     * vigente ya no incluye). En la siguiente búsqueda o cambio de página vuelve a su sitio.
     */
    async function EGR_mostrarRegistroGuardado(id, filaHtml) {
        await window.EGR_fetchSearch(window.EGR_currentPage || 1);

        const tbody = document.getElementById('tbodyEgresos');
        if (!tbody || !id || !filaHtml) return;
        const tmp = document.createElement('tbody');
        tmp.innerHTML = filaHtml.trim();
        const fila = tmp.querySelector('tr');
        if (!fila) return;

        const actual = tbody.querySelector(`tr[data-id="${id}"]`);
        if (actual) {
            actual.replaceWith(fila);
        } else {
            // Quitar el aviso "No se encontraron egresos" si el listado quedó vacío
            tbody.querySelector('td[colspan]')?.closest('tr')?.remove();
            tbody.prepend(fila);
        }
        fila.classList.add('fila-guardada');
        setTimeout(() => fila.classList.remove('fila-guardada'), 3000);

        // Que se vea: si quedó fuera del área visible, desplazar solo lo necesario,
        // descontando el encabezado fijo (sticky) de la tabla, que si no la taparía.
        const cont = fila.closest('.egreso-scroll');
        if (cont) {
            const rc = cont.getBoundingClientRect();
            const rf = fila.getBoundingClientRect();
            const arriba = rc.top + cont.clientTop + (cont.querySelector('thead')?.offsetHeight || 0);
            const abajo  = rc.top + cont.clientTop + cont.clientHeight;
            if (rf.top < arriba) cont.scrollBy({ top: rf.top - arriba, behavior: 'smooth' });
            else if (rf.bottom > abajo) cont.scrollBy({ top: rf.bottom - abajo, behavior: 'smooth' });
        }
    }

    window.EGR_fetchSearch = async function(p = 1) {
        const b = document.getElementById('buscarEgreso').value.trim();
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa en vez de
        // vaciarse, así no salta de alto. Se aplica aquí también para que paginar y
        // ordenar (que llaman a esta función directo) muestren que se está cargando.
        const tbody = document.getElementById('tbodyEgresos');
        if (tbody) tbody.classList.add('fm-cargando-target');
        // Solo vale la ÚLTIMA búsqueda: la anterior se cancela y nunca pinta encima.
        if (window.EGR_busquedaCtrl) window.EGR_busquedaCtrl.abort();
        const ctrl = new AbortController();
        window.EGR_busquedaCtrl = ctrl;
        try {
            const orden = window.CMG_ordenParam(window.currentSorts || []);
            const res = await (await fetch(`${EGR_URL}/searchAjax?b=${encodeURIComponent(b)}&page=${p}&orden=${encodeURIComponent(orden)}`, { signal: ctrl.signal })).json();
            if (ctrl !== window.EGR_busquedaCtrl) return;
            document.getElementById('tbodyEgresos').innerHTML = res.rows;
            document.getElementById('paginationContainer').innerHTML = res.pagination;
            document.getElementById('paginationInfo').innerText = res.info;
            window.EGR_currentPage = p;

            // Actualizar enlaces de exportación para que bajen con el filtro/orden vigente
            const btnPdf = document.getElementById('btnExportPdf');
            const btnXls = document.getElementById('btnExportExcel');
            if (btnPdf) btnPdf.href = `${EGR_URL}/export-pdf?b=${encodeURIComponent(b)}&orden=${encodeURIComponent(orden)}`;
            if (btnXls) btnXls.href = `${EGR_URL}/export-excel?b=${encodeURIComponent(b)}&orden=${encodeURIComponent(orden)}`;

            // Los íconos (incluida la prioridad 1/2/3 del orden múltiple) los repinta
            // el motor global; aquí solo se le pide que se refresque.
            if (EGR_sorter) EGR_sorter.refreshIcons();
        } catch(e){ if (e.name !== 'AbortError') console.error(e); }
        finally { if (tbody && ctrl === window.EGR_busquedaCtrl) tbody.classList.remove('fm-cargando-target'); }
    }

    document.addEventListener('DOMContentLoaded', () => {
        // Ordenamiento: motor global (window.CMG_initSort, en public/js/favoritos.js).
        // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3
        // (ASC → DESC → fuera del orden), con la prioridad numerada en cada encabezado.
        // reload:false porque EGR_fetchSearch repinta todo lo que depende del orden.
        EGR_sorter = window.CMG_initSort('egresos', (col, dir, sorts) => {
            window.currentSort  = col;
            window.currentDir   = dir;
            window.currentSorts = sorts;
            window.EGR_fetchSearch(1);
        }, { sorts: window.currentSorts, multi: true, container: '.egreso-scroll', reload: false });

        const iB = document.getElementById('buscarEgreso');
        let tSrc; if(iB) iB.addEventListener('input', () => { clearTimeout(tSrc); tSrc = setTimeout(()=>window.EGR_fetchSearch(1), 400); });
    });

    // ── Funciones del modal secundario: docs pendientes de pago ──────────────

    function abrirModalEgDocsPendientes(tipoBehav) {
        _egSelModal      = {};
        _egDocsModal     = [];
        _egTipoDocActual = tipoBehav;

        const titulos = {
            COMPRA:      'Facturas de Compra - Pendientes de Pago',
            LIQUIDACION: 'Liquidaciones de Compra - Pendientes de Pago',
            ROL:         'Nómina - Roles y Anticipos Pendientes de Pago'
        };
        const el = document.getElementById('eg-sdp-titulo');
        if (el) el.textContent = titulos[tipoBehav] || 'Documentos Pendientes de Pago';
        // La columna "sujeto" muestra Empleado para nómina, Proveedor para compras.
        const thSuj = document.getElementById('eg-sdp-th-suj');
        if (thSuj) thSuj.textContent = tipoBehav === 'ROL' ? 'Empleado' : 'Proveedor';

        const inpBuscar = document.getElementById('eg-sdp-buscar');
        if (inpBuscar) inpBuscar.value = '';
        const inpFDesde = document.getElementById('eg-sdp-fecha-desde');
        const inpFHasta = document.getElementById('eg-sdp-fecha-hasta');
        if (inpFDesde) inpFDesde.value = '';
        if (inpFHasta) inpFHasta.value = '';

        // Reset del modo "Pagar por ítems"; solo aplica a COMPRA/LIQUIDACION (documentos con ítems).
        _egModoItems = false;
        _egSelItems  = {};
        _egItemsModal = [];
        const swWrap = document.getElementById('eg-sdp-modo-items-wrap');
        const sw     = document.getElementById('eg-sdp-modo-items');
        if (sw) sw.checked = false;
        if (swWrap) swWrap.classList.toggle('d-none', !['COMPRA', 'LIQUIDACION'].includes(tipoBehav));

        actualizarResumenModalEg();

        const modalEl = document.getElementById('modalEgDocsPendientes');
        document.body.appendChild(modalEl);
        modalEl.style.zIndex = '1080';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        // Cargar todos los documentos pendientes al abrir
        buscarEnModalEgDocsPendientes('');
    }

    function buscarEnModalEgDocsPendientes(q) {
        const tbody     = document.getElementById('eg-sdp-tbody');
        const excluirId = document.getElementById('eg-input-id')?.value || '';
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Buscando...</td></tr>';

        const fDesde = document.getElementById('eg-sdp-fecha-desde')?.value || '';
        const fHasta = document.getElementById('eg-sdp-fecha-hasta')?.value || '';

        let uri = `${EGR_URL}/buscarDocumentosPendientesEgresoAjax?q=${encodeURIComponent(q)}&tipo=${encodeURIComponent(_egTipoDocActual)}`;
        if (excluirId) uri += `&excluir_egreso_id=${encodeURIComponent(excluirId)}`;
        if (fDesde) uri += `&fecha_desde=${encodeURIComponent(fDesde)}`;
        if (fHasta) uri += `&fecha_hasta=${encodeURIComponent(fHasta)}`;

        fetch(uri)
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-3 text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>${res.mensaje || 'Error al buscar documentos.'}</td></tr>`;
                    return;
                }
                _egDocsModal = res.data || [];
                _egDocsHasMore = !!res.has_more;
                if (_egModoItems) cargarEgItemsYRender();
                else renderTablaEgDocsPendientes(_egDocsModal, _egDocsHasMore);
            })
            .catch(err => {
                console.error('buscarDocumentosPendientesEgresoAjax:', err);
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>Error de comunicación con el servidor. Revise la consola.</td></tr>';
            });
    }

    function renderTablaEgDocsPendientes(docs, hasMore) {
        const tbody = document.getElementById('eg-sdp-tbody');
        setHeadersModoEg('doc');
        tbody.innerHTML = '';
        const chkTodosEg = document.getElementById('eg-sdp-chk-todos');
        if (chkTodosEg) chkTodosEg.checked = false;

        if (docs.length === 0) {
            const tipo = _egTipoDocActual === 'COMPRA' ? 'facturas de compra' : _egTipoDocActual === 'LIQUIDACION' ? 'liquidaciones de compras' : _egTipoDocActual === 'ROL' ? 'roles de pago' : 'documentos';
            tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted"><i class="bi bi-inbox fs-4 d-block mb-1"></i>No hay ${tipo} pendientes de pago.</td></tr>`;
            actualizarResumenModalEg();
            return;
        }

        docs.forEach(doc => {
            // Clave compuesta: rol_detalle.id y novedades.id pueden colisionar en el modal mixto.
            const uid        = doc.tipo_doc_bd + '_' + doc.id;
            const yaAgregado = docsEgreso.some(d => d.id == doc.id && d.tipo_bd == doc.tipo_doc_bd && d.seleccionado);
            const saldo      = parseFloat(doc.saldo_pendiente);
            const checked    = _egSelModal[uid] !== undefined;
            const montoPrev  = checked ? _egSelModal[uid] : saldo;

            const creditoBadge = (() => {
                if (!doc.fecha_emision) return '<span class="text-muted">-</span>';
                const hoy = new Date(); hoy.setHours(0, 0, 0, 0);
                const fEm = new Date(doc.fecha_emision + 'T00:00:00');
                const dias = Math.floor((hoy - fEm) / 86400000);
                const diasCred = parseInt(doc.dias_credito) || 0;
                if (diasCred > 0 && dias <= diasCred) {
                    return `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">${dias} días</span>`;
                }
                const vencido = diasCred > 0 ? dias - diasCred : dias;
                return `<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Vencido ${vencido} días</span>`;
            })();

            const tr = document.createElement('tr');
            tr.className = yaAgregado ? 'table-success' : '';
            if (!yaAgregado) {
                tr.style.cursor = 'pointer';
                tr.addEventListener('click', function (e) {
                    if (e.target.closest('input[type="checkbox"]') || e.target.closest('input[type="number"]')) return;
                    const chk = this.querySelector('.eg-sdp-chk');
                    if (!chk) return;
                    chk.checked = !chk.checked;
                    toggleEgDocModal(uid, chk.checked, saldo);
                });
            }

            tr.innerHTML = `
                <td class="text-center ps-2">
                    ${yaAgregado
                        ? '<i class="bi bi-check-circle-fill text-success" title="Ya agregado"></i>'
                        : `<input type="checkbox" class="form-check-input eg-sdp-chk" data-id="${uid}" data-saldo="${saldo}"
                               ${checked ? 'checked' : ''}
                               onchange="toggleEgDocModal('${uid}', this.checked, ${saldo})">`
                    }
                </td>
                <td><code class="text-primary small">${doc.numero_documento}</code></td>
                <td class="small text-truncate" style="max-width:160px;" title="${(doc.proveedor_nombre || '').replace(/"/g,'&quot;')}">${doc.proveedor_nombre || '-'}</td>
                <td class="small">${doc.fecha_emision ? doc.fecha_emision.split('-').reverse().join('/') : ''}</td>
                <td class="small">${creditoBadge}</td>
                <td class="text-end small">$${parseFloat(doc.monto_total).toFixed(2)}</td>
                <td class="text-end">
                    ${yaAgregado
                        ? `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small">Agregado</span>`
                        : `<input type="number" class="form-control form-control-sm text-end eg-sdp-monto px-1"
                               data-id="${uid}" data-saldo="${saldo}"
                               style="height:26px;font-size:0.8rem;width:90px;"
                               step="0.01" min="0.01" max="${saldo}"
                               value="${montoPrev.toFixed(2)}"
                               ${checked ? '' : 'disabled'}
                               oninput="actualizarMontoEgModal('${uid}', this)">`
                    }
                </td>`;
            tbody.appendChild(tr);
        });

        if (hasMore) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td colspan="7" class="text-center small text-muted py-2 bg-light border-top">
                <i class="bi bi-info-circle me-1"></i>Hay más de 300 documentos. Refine la búsqueda para ver más.
            </td>`;
            tbody.appendChild(tr);
        }

        actualizarResumenModalEg();
    }

    // Autocompleta el sujeto del egreso desde un documento del modal, si aún no hay uno.
    function egAutocompletarSujeto(doc) {
        if (!doc || !doc.proveedor_id) return;
        const campoId = document.getElementById('eg-input-id-sujeto');
        if (campoId.value) return; // ya hay datos ingresados → no sobreescribir
        const esNomina = _egTipoDocActual === 'ROL';
        document.getElementById('eg-select-tipo-sujeto').value = esNomina ? 'EMPLEADO' : 'PROVEEDOR';
        campoId.value = doc.proveedor_id;
        document.getElementById('eg-search-input').value = doc.proveedor_nombre || '';
        const lblSuj = document.getElementById('eg-lbl-search');
        if (lblSuj) lblSuj.innerText = esNomina ? 'Buscar Empleado' : 'Buscar Proveedor';
        if (typeof EGR_renderSaldoForma === 'function') EGR_renderSaldoForma();
    }

    function toggleEgDocModal(uid, checked, saldo) {
        const inputMonto = document.querySelector(`.eg-sdp-monto[data-id="${uid}"]`);
        const doc = _egDocsModal.find(d => (d.tipo_doc_bd + '_' + d.id) === uid);
        if (checked) {
            // Nómina: un egreso es por empleado. Evitar mezclar líneas de empleados distintos.
            if (_egTipoDocActual === 'ROL') {
                const campoId = document.getElementById('eg-input-id-sujeto');
                if (campoId.value && doc && String(campoId.value) !== String(doc.proveedor_id)) {
                    const chk = document.querySelector(`.eg-sdp-chk[data-id="${uid}"]`);
                    if (chk) chk.checked = false;
                    Swal.fire('Un empleado por egreso', 'Este egreso ya corresponde a otro empleado. Registre un egreso independiente para cada empleado.', 'warning');
                    return;
                }
            }
            const monto = inputMonto ? parseFloat(inputMonto.value) || saldo : saldo;
            _egSelModal[uid] = monto;
            if (inputMonto) inputMonto.disabled = false;
            // Nómina: al seleccionar la línea, autocompletar el empleado en el egreso.
            if (_egTipoDocActual === 'ROL') egAutocompletarSujeto(doc);
        } else {
            delete _egSelModal[uid];
            if (inputMonto) inputMonto.disabled = true;
        }
        actualizarResumenModalEg();
    }

    // Checkbox "Seleccionar todos" del encabezado: marca/desmarca todas las filas visibles.
    function toggleSeleccionarTodosModalEg(checked) {
        if (_egModoItems) {
            document.querySelectorAll('#eg-sdp-tbody .eg-item-chk').forEach(chk => {
                chk.checked = checked;
                toggleEgItemModal(chk.dataset.iuid, checked);
            });
        } else {
            document.querySelectorAll('#eg-sdp-tbody .eg-sdp-chk').forEach(chk => {
                chk.checked = checked;
                toggleEgDocModal(chk.dataset.id, checked, parseFloat(chk.dataset.saldo));
            });
        }
    }

    function actualizarMontoEgModal(uid, input) {
        const saldo = parseFloat(input.dataset.saldo);
        let val = parseFloat(input.value);
        if (isNaN(val) || val <= 0) val = 0;
        if (val > saldo) { val = saldo; input.value = saldo.toFixed(2); }
        _egSelModal[uid] = val;
        actualizarResumenModalEg();
    }

    // ── Pago por ítems (egresos): switch global ───────────────────────────────
    function toggleEgModoItems(on) {
        _egModoItems = !!on;
        if (_egModoItems) { _egSelModal = {}; cargarEgItemsYRender(); }
        else { _egSelItems = {}; renderTablaEgDocsPendientes(_egDocsModal, _egDocsHasMore); }
    }

    function setHeadersModoEg(modo) {
        const hDoc = document.getElementById('eg-sdp-th-doc');
        const hCre = document.getElementById('eg-sdp-th-credito');
        const hTot = document.getElementById('eg-sdp-th-total');
        if (!hDoc) return;
        if (modo === 'items') { hDoc.textContent = 'Ítem'; hCre.textContent = 'Documento'; hTot.textContent = 'Total ítem'; }
        else { hDoc.textContent = 'Nº Documento'; hCre.textContent = 'Crédito'; hTot.textContent = 'Total Doc.'; }
    }

    async function cargarEgItemsYRender() {
        const tbody = document.getElementById('eg-sdp-tbody');
        setHeadersModoEg('items');
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando ítems…</td></tr>';
        _egItemsModal = [];

        await Promise.all((_egDocsModal || []).map(async doc => {
            const uid   = doc.tipo_doc_bd + '_' + doc.id;
            const saldo = parseFloat(doc.saldo_pendiente);
            // Saldo inicial CxP: no tiene ítems; es un solo ítem por todo su saldo (igual que en Ingresos).
            if (doc.tipo_doc_bd === 'SALDO_INICIAL') {
                _egItemsModal.push({ iuid: uid + '#0', docUid: uid, docId: doc.id, tipo_bd: doc.tipo_doc_bd,
                    numero_documento: doc.numero_documento, proveedor_nombre: doc.proveedor_nombre, proveedor_id: doc.proveedor_id,
                    fecha: doc.fecha_emision, saldo_doc: saldo, desc: 'Saldo inicial', cant: 1, total_item: saldo });
                return;
            }
            const ep    = (doc.tipo_doc_bd === 'LIQUIDACION') ? 'liquidacion-compra/getLiquidacionAjax' : 'compras/getCompraAjax';
            try {
                const res  = await (await fetch(`<?= BASE_URL ?>/modulos/${ep}?id=${doc.id}`)).json();
                const dets = res.detalles || (res.data && res.data.detalles) || [];
                dets.forEach((d, idx) => {
                    const cant  = parseFloat(d.cantidad || 0);
                    const base  = parseFloat(d.precio_total_sin_impuesto || d.subtotal || (cant * parseFloat(d.precio_unitario || 0)) || 0);
                    const imp   = (d.impuestos || []).reduce((a, x) => a + parseFloat(x.valor || 0), 0);
                    const tItem = Math.round((base + imp) * 100) / 100;
                    _egItemsModal.push({ iuid: uid + '#' + idx, docUid: uid, docId: doc.id, tipo_bd: doc.tipo_doc_bd,
                        numero_documento: doc.numero_documento, proveedor_nombre: doc.proveedor_nombre, proveedor_id: doc.proveedor_id,
                        fecha: doc.fecha_emision, saldo_doc: saldo, desc: (d.descripcion || d.producto_nombre || 'Ítem'), cant, total_item: tItem });
                });
            } catch (e) { /* documento sin ítems accesibles */ }
        }));

        renderEgItemsModal();
    }

    function renderEgItemsModal() {
        const tbody = document.getElementById('eg-sdp-tbody');
        tbody.innerHTML = '';
        const chkTodosEgIt = document.getElementById('eg-sdp-chk-todos');
        if (chkTodosEgIt) chkTodosEgIt.checked = false;
        if (_egItemsModal.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><i class="bi bi-inbox fs-4 d-block mb-1"></i>No hay ítems pendientes.</td></tr>';
            actualizarResumenModalEg();
            return;
        }
        _egItemsModal.forEach(it => {
            const iuid    = it.iuid;
            const yaDoc   = docsEgreso.some(d => d.id == it.docId && d.tipo_bd == it.tipo_bd && d.seleccionado);
            const checked = _egSelItems[iuid] !== undefined;
            const montoPrev = _egSelItems[iuid] !== undefined ? _egSelItems[iuid] : it.total_item;
            const desc = String(it.desc).replace(/</g, '&lt;');

            const tr = document.createElement('tr');
            tr.className = yaDoc ? 'table-success' : '';
            if (!yaDoc) {
                tr.style.cursor = 'pointer';
                tr.addEventListener('click', function (e) {
                    if (e.target.closest('input')) return;
                    const chk = this.querySelector('.eg-item-chk');
                    if (!chk) return;
                    chk.checked = !chk.checked;
                    toggleEgItemModal(iuid, chk.checked);
                });
            }
            tr.innerHTML = `
                <td class="text-center ps-2">
                    ${yaDoc
                        ? '<i class="bi bi-check-circle-fill text-success" title="Documento ya agregado"></i>'
                        : `<input type="checkbox" class="form-check-input eg-item-chk" data-iuid="${iuid}" ${checked ? 'checked' : ''} onchange="toggleEgItemModal('${iuid}', this.checked)">`
                    }
                </td>
                <td class="small"><strong>${desc}</strong>${it.cant ? ` <span class="text-muted">(x${it.cant})</span>` : ''}</td>
                <td class="small text-truncate" style="max-width:150px;">${it.proveedor_nombre || ''}</td>
                <td class="small">${it.fecha ? it.fecha.split('-').reverse().join('/') : ''}</td>
                <td class="small"><code class="text-primary">${it.numero_documento}</code></td>
                <td class="text-end small">$${it.total_item.toFixed(2)}</td>
                <td class="text-end">
                    ${yaDoc
                        ? `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small">Agregado</span>`
                        : `<input type="number" class="form-control form-control-sm text-end eg-item-monto px-1" data-iuid="${iuid}"
                               style="height:26px;font-size:0.8rem;width:90px;" step="0.01" min="0.01" max="${it.total_item.toFixed(2)}"
                               value="${checked ? montoPrev.toFixed(2) : it.total_item.toFixed(2)}"
                               ${checked ? '' : 'disabled'} oninput="actualizarEgItemMonto('${iuid}', this)">`
                    }
                </td>`;
            tbody.appendChild(tr);
        });
        if (_egDocsHasMore) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td colspan="7" class="text-center small text-muted py-2 bg-light border-top"><i class="bi bi-info-circle me-1"></i>Hay más de 300 documentos. Refine la búsqueda para ver más.</td>`;
            tbody.appendChild(tr);
        }
        actualizarResumenModalEg();
    }

    function egDocSaldoRestante(docUid_, exceptIuid) {
        const it0 = _egItemsModal.find(x => x.docUid === docUid_);
        const saldo = it0 ? it0.saldo_doc : Infinity;
        let usado = 0;
        Object.keys(_egSelItems).forEach(k => {
            if (k === exceptIuid) return;
            const it = _egItemsModal.find(x => x.iuid === k);
            if (it && it.docUid === docUid_) usado += _egSelItems[k];
        });
        return Math.max(0, saldo - usado);
    }

    function toggleEgItemModal(iuid, checked) {
        const it = _egItemsModal.find(x => x.iuid === iuid);
        if (!it) return;
        const input = document.querySelector(`.eg-item-monto[data-iuid="${iuid}"]`);
        if (checked) {
            const monto = Math.min(it.total_item, egDocSaldoRestante(it.docUid, iuid));
            _egSelItems[iuid] = monto;
            if (input) { input.disabled = false; input.value = monto.toFixed(2); }
        } else {
            delete _egSelItems[iuid];
            if (input) input.disabled = true;
        }
        actualizarResumenModalEg();
    }

    function actualizarEgItemMonto(iuid, input) {
        const it = _egItemsModal.find(x => x.iuid === iuid);
        if (!it) return;
        let v = parseFloat(input.value);
        if (isNaN(v) || v < 0) v = 0;
        if (v > it.total_item) v = it.total_item;
        const tope = egDocSaldoRestante(it.docUid, iuid);
        if (v > tope) v = tope;
        input.value = v > 0 ? v.toFixed(2) : '';
        _egSelItems[iuid] = v;
        actualizarResumenModalEg();
    }

    function actualizarResumenModalEg() {
        let n, total;
        if (_egModoItems) {
            const ids = Object.keys(_egSelItems);
            n = ids.length; total = ids.reduce((s, k) => s + (_egSelItems[k] || 0), 0);
        } else {
            const ids = Object.keys(_egSelModal);
            n = ids.length; total = ids.reduce((s, id) => s + (_egSelModal[id] || 0), 0);
        }
        const lblSel = document.getElementById('eg-sdp-lbl-sel');
        const lblTot = document.getElementById('eg-sdp-lbl-total');
        if (lblSel) lblSel.textContent = n;
        if (lblTot) lblTot.textContent = `$${total.toFixed(2)}`;
    }

    function confirmarSeleccionEgDocsPendientes() {
        // Mapa docUid → monto y desglose de ítems (según modo).
        const montosPorDoc = {};
        const itemsPorDoc  = {};
        if (_egModoItems) {
            Object.keys(_egSelItems).forEach(iuid => {
                const it = _egItemsModal.find(x => x.iuid === iuid);
                if (!it || (_egSelItems[iuid] || 0) <= 0.0001) return;
                montosPorDoc[it.docUid] = (montosPorDoc[it.docUid] || 0) + (_egSelItems[iuid] || 0);
                (itemsPorDoc[it.docUid] = itemsPorDoc[it.docUid] || []).push({ desc: it.desc, pagado: _egSelItems[iuid] || 0, total: it.total_item });
            });
        } else {
            Object.keys(_egSelModal).forEach(uid => { montosPorDoc[uid] = _egSelModal[uid]; });
        }

        const uids = Object.keys(montosPorDoc).filter(u => (montosPorDoc[u] || 0) > 0.0001);
        if (uids.length === 0) {
            Swal.fire('Atención', 'Seleccione al menos un documento o ítem para continuar.', 'warning');
            return;
        }

        let agregados     = 0;
        let proveedorId   = '';
        let proveedorNom  = '';

        uids.forEach(uid => {
            const doc = _egDocsModal.find(d => (d.tipo_doc_bd + '_' + d.id) === uid);
            if (!doc) return;
            if (docsEgreso.some(d => d.id == doc.id && d.tipo_bd == doc.tipo_doc_bd)) return; // evitar duplicados

            const saldo = parseFloat(doc.saldo_pendiente);
            const monto = Math.min(montosPorDoc[uid] || saldo, saldo);
            docsEgreso.push({
                id:           doc.id,
                tipo_bd:      doc.tipo_doc_bd,
                numero:       doc.numero_documento,
                fecha:        doc.fecha_emision,
                total:        parseFloat(doc.monto_total),
                pendiente:    saldo,
                seleccionado: true,
                pagado:       monto,
                items:        itemsPorDoc[uid] || null
            });

            // Capturar el sujeto (proveedor o empleado) del primer documento seleccionado
            if (!proveedorId && doc.proveedor_id) {
                proveedorId  = doc.proveedor_id;
                proveedorNom = doc.proveedor_nombre || '';
            }
            agregados++;
        });

        // Auto-rellenar el sujeto en el formulario principal si no había uno seleccionado.
        const esNomina = _egTipoDocActual === 'ROL';
        const campoIdSujeto = document.getElementById('eg-input-id-sujeto');
        if (proveedorId && !campoIdSujeto.value) {
            document.getElementById('eg-select-tipo-sujeto').value = esNomina ? 'EMPLEADO' : 'PROVEEDOR';
            campoIdSujeto.value = proveedorId;
            document.getElementById('eg-search-input').value = proveedorNom;
            const lblSuj = document.getElementById('eg-lbl-search');
            if (lblSuj) lblSuj.innerText = esNomina ? 'Buscar Empleado' : 'Buscar Proveedor';
        }

        renderDocsEgreso();
        recalcEgresoTot();

        bootstrap.Modal.getInstance(document.getElementById('modalEgDocsPendientes'))?.hide();

        if (agregados > 0 && typeof showToast === 'function') {
            showToast(`Se agregaron ${agregados} documento(s) al egreso.`, 'success');
        }
    }

    // ─── Callbacks globales para modales compartidos ──────────────────────────
    window.modalCrearFormaPago = function () { abrirModalFP(); };
    // Tras guardar la forma de pago: se agrega al combo "Forma de pago" (con los mismos data-*
    // que las que pinta el servidor) y queda seleccionada para usarla de inmediato.
    // `info` = {tipo, aplica_en, mostrar_saldo} (ver modal_forma_pago.php).
    window.onFormaPagoCreada = function (id, nombre, info) {
        info = info || {};
        const combo = document.getElementById('eg-add-pago-forma');
        const aplicaEgreso = !info.aplica_en || ['AMBAS', 'EGRESO'].includes(info.aplica_en);
        if (combo && id && aplicaEgreso) {
            let opt = [...combo.options].find(o => o.value == id);
            if (!opt) {
                const esAnt    = info.tipo === 'ANTICIPO';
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
        Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: aplicaEgreso ? 2500 : 3500,
            icon: aplicaEgreso ? 'success' : 'info',
            title: aplicaEgreso
                ? `Forma de pago "${nombre}" creada y seleccionada.`
                : `Forma de pago "${nombre}" creada, pero no aplica a Egresos.` });
    };

    window.modalCrearOpcionEgreso = function () {
        // Después de abrir: abrirModalOpcion() reinicia el formulario y deja marcado Ingreso.
        abrirModalOpcion();
        const rdoEgr = document.getElementById('oie-rdo-egreso');
        if (rdoEgr) rdoEgr.checked = true;
    };
    // `cuenta` ({id, codigo, nombre} o null) es la cuenta con la que se creó el concepto.
    // `aplica` ({ingreso, egreso}) dice a qué documentos aplica: si se creó solo para Ingresos,
    // no se agrega aquí.
    window.onOpcionCreada = function (id, nombre, comportamiento, cuenta, aplica) {
        comportamiento = comportamiento || 'GENERAL';
        if (aplica && aplica.egreso === false) {
            Swal.fire({ toast: true, position: 'top-end', icon: 'info', showConfirmButton: false, timer: 3500,
                title: `"${nombre}" se creó como opción de ingreso: no aparece en Egresos.` });
            return;
        }
        // Egreso en solo lectura (anulado/periodo cerrado): se agrega, pero no se selecciona.
        const editable = !document.getElementById('eg-search-input')?.disabled;
        // Agregar al select oculto (fuente de verdad del concepto seleccionado)
        const sel = document.getElementById('eg-select-concepto');
        if (sel) {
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
            // Concepto sin relación con módulos → al selector
            const selGen = document.getElementById('eg-select-concepto-general');
            if (selGen) {
                const optG = document.createElement('option');
                optG.value = id;
                optG.textContent = nombre;
                selGen.appendChild(optG);
                // Queda seleccionado para usarlo (salvo egreso en solo lectura)
                if (editable && !selGen.disabled) {
                    selGen.value = id;
                    seleccionarConceptoGeneralEgreso(id);
                }
            }
        } else {
            // Concepto relacionado con un módulo → botón dinámico
            const grp = document.getElementById('concepto-egreso-btns-group');
            if (grp) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-outline-secondary concepto-egreso-btn';
                btn.dataset.id = id;
                btn.dataset.comportamiento = comportamiento;
                btn.textContent = nombre;
                btn.addEventListener('click', function () { egOnClickConceptoBtn(this); });
                // Insertar antes del selector general para conservar el orden
                const selGen = document.getElementById('eg-select-concepto-general');
                if (selGen) grp.insertBefore(btn, selGen); else grp.appendChild(btn);
                // Queda elegido, igual que si se pulsara el botón (puede abrir los documentos pendientes).
                if (editable) egOnClickConceptoBtn(btn);
            }
        }
        Swal.fire({ toast: true, position: 'top-end', icon: 'success', showConfirmButton: false, timer: 2500,
            title: editable ? `Opción de egreso "${nombre}" creada y seleccionada.` : `Opción de egreso "${nombre}" creada.` });
    };

    window.modalCrearProveedor = function () {
        if (typeof window.abrirModalProveedorCrear === 'function') {
            window.abrirModalProveedorCrear();
        } else {
            const modalEl = document.getElementById('modalProveedor');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    window.modalCrearEmpleado = function () {
        if (typeof window.abrirModalCrear === 'function') {
            window.abrirModalCrear();
        } else {
            const modalEl = document.getElementById('modalEmpleado');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    /**
     * Deja como beneficiario del egreso al proveedor/empleado recién creado desde los atajos
     * de la barra superior. Si el egreso ya tiene cargado algo de otro beneficiario (o del
     * otro tipo de sujeto), pide confirmación antes de soltarlo, igual que egCambiarConcepto().
     */
    function egUsarSujetoCreado(item, tipo) {
        const modalEg = document.getElementById('modalNuevoEgreso');
        if (!modalEg || !modalEg.classList.contains('show')) return;
        if (document.getElementById('eg-search-input')?.disabled) return; // solo lectura
        if (!item || !item.id) return;

        const selSuj   = document.getElementById('eg-select-tipo-sujeto');
        const idActual = document.getElementById('eg-input-id-sujeto').value;
        if (selSuj.value === tipo && String(idActual) === String(item.id)) {
            selectSujeto(item, tipo); // mismo sujeto (p. ej. se volvió a guardar): refresca el nombre
            return;
        }

        const cambiaTipo  = selSuj.value !== tipo;
        const hayDocs     = docsEgreso.length > 0;
        const hayContenido = cambiaTipo
            ? (hayDocs || manualEgreso.some(m => m.desc.trim() !== '' || m.monto > 0))
            : hayDocs && !!idActual;

        const aplicar = () => {
            if (cambiaTipo) {
                selSuj.value = tipo;
                toggleBuscadorSujeto(tipo); // limpia sujeto, documentos y conceptos
            } else if (hayDocs) {
                docsEgreso = []; // los documentos eran del beneficiario anterior
                renderDocsEgreso();
                recalcEgresoTot();
            }
            selectSujeto(item, tipo);
        };

        if (!hayContenido) { aplicar(); return; }

        Swal.fire({
            title: '¿Usar el nuevo beneficiario?',
            html: `Se registró <b>${escapeHtmlEg(item.razon_social || item.nombres_apellidos || '')}</b>. ` +
                  (cambiaTipo
                      ? 'Para usarlo se eliminarán los documentos y conceptos ya cargados (las formas de pago se conservan).'
                      : 'Para usarlo se quitarán los documentos del beneficiario anterior.'),
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sí, usarlo',
            cancelButtonText: 'No'
        }).then(r => { if (r.isConfirmed) aplicar(); });
    }

    function escapeHtmlEg(s) {
        return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // proveedores_modal.js emite 'proveedorGuardado' (en document) con {id, data: {razon_social, ...}}.
    document.addEventListener('proveedorGuardado', (ev) => {
        const d = ev.detail || {};
        const id = d.id || (d.data && d.data.id);
        const nombre = (d.data && (d.data.razon_social || d.data.nombre)) || d.nombre || '';
        // Editar otro proveedor no cambia el beneficiario; editar el mismo refresca su nombre.
        if (d.nuevo === false && String(id) !== String(document.getElementById('eg-input-id-sujeto')?.value || '')) return;
        if (id && nombre) egUsarSujetoCreado({ id, razon_social: nombre }, 'PROVEEDOR');
    });

    // empleados_modal.js emite 'empleadoGuardado' (en window) con {id} solo al crear; el id y
    // el nombre se toman del propio formulario del modal, que ya quedó en modo edición.
    window.addEventListener('empleadoGuardado', (ev) => {
        const id = (ev.detail && ev.detail.id) || document.getElementById('emp_id')?.value;
        // Editar otro empleado no cambia el beneficiario; editar el mismo refresca su nombre.
        if (ev.detail?.nuevo === false && String(id) !== String(document.getElementById('eg-input-id-sujeto')?.value || '')) return;
        const nombre = (document.getElementById('emp_nombres_apellidos')?.value || '').trim();
        if (id && nombre) egUsarSujetoCreado({ id, nombres_apellidos: nombre }, 'EMPLEADO');
    });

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
        if (tipo === 'FACTURA_VENTA' || tipo === 'VENTA' || tipo === 'RECIBO_VENTA') {
            url = `<?= BASE_URL ?>/modulos/factura-venta/getFacturaAjax?id=${id}`;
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
                                    <small class="d-block text-muted" style="font-size: 0.7rem;">${cod ? `Cod: ${escapeHtmlEg(cod)}` : ''}</small>
                                    <strong class="d-block text-dark small text-break" style="white-space:normal;">${escapeHtmlEg(desc)}</strong>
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

<!-- ── Modal Secundario: Selección de Documentos Pendientes de Pago ─────────── -->
<div class="modal fade" id="modalEgDocsPendientes" tabindex="-1" aria-labelledby="modalEgDocsPendientesLabel">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="modalEgDocsPendientesLabel">
                    <i class="bi bi-receipt text-primary me-2"></i>
                    <span id="eg-sdp-titulo">Documentos Pendientes de Pago</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body p-0 d-flex flex-column" style="min-height: 280px; max-height: 60vh;">
                <!-- Barra de búsqueda única -->
                <div class="px-3 pt-3 pb-2 border-bottom bg-light bg-opacity-50 d-flex align-items-center gap-2 flex-nowrap flex-shrink-0">
                    <div class="input-group input-group-sm flex-grow-1" style="min-width:160px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="text" id="eg-sdp-buscar" class="form-control"
                               placeholder="Buscar por Nº documento, proveedor o RUC..."
                               oninput="clearTimeout(window._timerEgDocsBuscar); window._timerEgDocsBuscar = setTimeout(() => buscarEnModalEgDocsPendientes(this.value.trim()), 350)">
                        <button type="button" class="btn btn-outline-secondary"
                                onclick="buscarEnModalEgDocsPendientes(document.getElementById('eg-sdp-buscar').value.trim())"
                                title="Buscar">
                            <i class="bi bi-search"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary"
                                onclick="document.getElementById('eg-sdp-buscar').value=''; buscarEnModalEgDocsPendientes('')"
                                title="Limpiar">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                        <input type="date" id="eg-sdp-fecha-desde" class="form-control form-control-sm" style="width:135px;" title="Fecha desde"
                               onchange="buscarEnModalEgDocsPendientes(document.getElementById('eg-sdp-buscar').value.trim())">
                        <span class="text-muted small">a</span>
                        <input type="date" id="eg-sdp-fecha-hasta" class="form-control form-control-sm" style="width:135px;" title="Fecha hasta"
                               onchange="buscarEnModalEgDocsPendientes(document.getElementById('eg-sdp-buscar').value.trim())">
                    </div>
                    <div class="form-check form-switch mb-0 text-nowrap flex-shrink-0 d-none" id="eg-sdp-modo-items-wrap" title="Desglosa los ítems de cada documento para pagar por ítem">
                        <input class="form-check-input" type="checkbox" role="switch" id="eg-sdp-modo-items" onchange="toggleEgModoItems(this.checked)">
                        <label class="form-check-label small fw-bold text-secondary" for="eg-sdp-modo-items"><i class="bi bi-list-check me-1"></i>Pagar por ítems</label>
                    </div>
                </div>

                <!-- Tabla de documentos -->
                <div class="flex-grow-1 overflow-auto px-0">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.82rem;">
                        <thead class="table-light sticky-top" style="top:0; z-index:1;">
                            <tr>
                                <th class="text-center ps-2" style="width:42px;">
                                    <input type="checkbox" class="form-check-input" id="eg-sdp-chk-todos" title="Seleccionar todos" onchange="toggleSeleccionarTodosModalEg(this.checked)">
                                </th>
                                <th style="min-width:140px;" id="eg-sdp-th-doc">Nº Documento</th>
                                <th style="min-width:160px;" id="eg-sdp-th-suj">Proveedor</th>
                                <th style="min-width:90px;">Fecha</th>
                                <th style="min-width:100px;" id="eg-sdp-th-credito">Crédito</th>
                                <th class="text-end" style="min-width:90px;" id="eg-sdp-th-total">Total Doc.</th>
                                <th class="text-end" style="min-width:110px;">Monto a Pagar</th>
                            </tr>
                        </thead>
                        <tbody id="eg-sdp-tbody">
                            <tr><td colspan="7" class="text-center py-4 text-muted">
                                <span class="spinner-border spinner-border-sm me-2"></span>Cargando...
                            </td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer justify-content-between bg-light border-top p-2 align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3 small text-muted">
                    <span>
                        <i class="bi bi-check2-square me-1 text-primary"></i>
                        Seleccionados: <strong id="eg-sdp-lbl-sel" class="text-dark">0</strong>
                    </span>
                    <span>
                        <i class="bi bi-cash-coin me-1 text-success"></i>
                        Total: <strong id="eg-sdp-lbl-total" class="text-dark">$0.00</strong>
                    </span>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i> Cancelar
                    </button>
                    <button type="button" class="btn btn-primary btn-sm px-4" onclick="confirmarSeleccionEgDocsPendientes()">
                        <i class="bi bi-plus-circle me-1"></i> Agregar seleccionados
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===== Modal: Imprimir cheques (masivo) ===== -->
<div class="modal fade" id="modalChequesImprimir" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-printer me-2 text-primary"></i>Imprimir cheques</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-2 align-items-end">
          <div class="col-md-3">
            <label class="form-label small fw-bold">Cuenta / Banco</label>
            <div class="d-flex gap-1">
              <select id="chq-filtro-forma" class="form-select form-select-sm" onchange="cargarChequesImprimir()">
                <option value="0">Todas</option>
                <?php foreach ($formasPago as $fp): if (strtoupper($fp['tipo'] ?? '') !== 'BANCO') continue; ?>
                  <option value="<?= (int)$fp['id'] ?>"><?= htmlspecialchars($fp['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn btn-outline-secondary btn-sm" title="Configurar impresión del banco seleccionado" onclick="configurarImpresionCheque(document.getElementById('chq-filtro-forma').value)">
                <i class="bi bi-gear"></i>
              </button>
            </div>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-bold">Desde (cobro)</label>
            <input type="date" id="chq-filtro-desde" class="form-control form-control-sm" onchange="cargarChequesImprimir()">
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-bold">Hasta (cobro)</label>
            <input type="date" id="chq-filtro-hasta" class="form-control form-control-sm" onchange="cargarChequesImprimir()">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-bold">Buscar</label>
            <input type="text" id="chq-filtro-buscar" class="form-control form-control-sm" placeholder="N° cheque, beneficiario, egreso…" onkeyup="if(event.key==='Enter')cargarChequesImprimir()">
          </div>
          <div class="col-md-2">
            <div class="form-check mt-2">
              <input class="form-check-input" type="checkbox" id="chq-filtro-pendientes" checked onchange="cargarChequesImprimir()">
              <label class="form-check-label small" for="chq-filtro-pendientes">Solo pendientes</label>
            </div>
          </div>
        </div>
        <div class="table-responsive" style="max-height:52vh;overflow:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light" style="position:sticky;top:0;z-index:1;">
              <tr>
                <th class="text-center" style="width:36px;"><input type="checkbox" id="chq-check-all" class="form-check-input" onclick="chqToggleAll(this)"></th>
                <th>N° Cheque</th>
                <th>Fecha cobro</th>
                <th>Beneficiario</th>
                <th class="text-end">Monto</th>
                <th>Cuenta</th>
                <th class="text-center">Estado</th>
              </tr>
            </thead>
            <tbody id="chq-tbody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer d-flex justify-content-between flex-wrap gap-2">
        <span class="small text-muted"><i class="bi bi-info-circle me-1"></i>Los cheques ya impresos se marcan; puedes reimprimir confirmando.</span>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
          <button type="button" class="btn btn-outline-danger btn-sm" onclick="imprimirChequesSeleccionados('download')">
            <i class="bi bi-file-earmark-pdf me-1"></i> Descargar PDF
          </button>
          <button type="button" class="btn btn-primary btn-sm" onclick="imprimirChequesSeleccionados('print')">
            <i class="bi bi-printer me-1"></i> Imprimir seleccionados
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
// ─── Modales compartidos ─────────────────────────────────────────────────────
// Cada uno solo se carga si el usuario puede crear en ese módulo (mismo criterio que
// los botones de la barra superior, ver $permAtajos).

// 1. Forma de Pago
if (!empty($atajos['forma_pago'])) {
    include_once MVC_APP . '/views/modulos/formas_cobros_pagos/modal_forma_pago.php';
}

// 2. Opción de Egreso (reutiliza modal de opciones_ingreso_egreso)
if (!empty($atajos['opcion'])) {
    $urlBase = BASE_URL . '/modulos/opciones_ingreso_egreso';
    $permOIE = $perm;
    $perm    = ['ver' => true, 'crear' => true, 'actualizar' => true, 'eliminar' => true, 'todo' => true];
    include_once MVC_APP . '/views/modulos/opciones_ingreso_egreso/modal_opcion.php';
    $perm = $permOIE;
}

// 3. Proveedor
if (!empty($atajos['proveedor'])) {
    include_once MVC_APP . '/views/modulos/proveedores/modal_proveedor.php';
}

// 4. Empleado
if (!empty($atajos['empleado'])) {
    include_once MVC_APP . '/views/modulos/empleados/modal_empleado.php';
}
?>

<!-- Variable global BASE_URL requerida por los JS externos de modales compartidos -->
<script>window.BASE_URL = '<?= BASE_URL ?>';</script>

<!-- JS para modales de proveedores y empleados (expone abrirModalProveedorCrear / abrirModalCrear) -->
<script src="<?= BASE_URL ?>/js/modulos/asiento_contable_tab.js?v=<?= asset_ver('/js/modulos/asiento_contable_tab.js') ?>"></script>
<?php if (!empty($atajos['proveedor'])): ?>
<script src="<?= BASE_URL ?>/js/modulos/proveedores_modal.js?v=<?= asset_ver('/js/modulos/proveedores_modal.js') ?>"></script>
<?php endif; ?>
<?php if (!empty($atajos['empleado'])): ?>
<script src="<?= BASE_URL ?>/js/modulos/empleados_modal.js?v=<?= asset_ver('/js/modulos/empleados_modal.js') ?>"></script>
<?php endif; ?>
