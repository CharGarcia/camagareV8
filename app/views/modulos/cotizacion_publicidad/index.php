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
/** @var array $vendedores */
/** @var array $tarifasIva */
/** @var array $categorias */
/** @var array $vistaConfig */

$base    = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');

$rows       = $rows ?? [];
$total      = $total ?? 0;
$page       = $page ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage ?? 20;
$ordenCol   = $ordenCol ?? 'fecha_emision';
$ordenDir   = $ordenDir ?? 'DESC';
$buscar     = $buscar ?? '';
$agrupada   = $agrupada ?? true;
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>

<style>
    .cotizacion-publicidad-header { flex-shrink: 0; }
    .cotizacion-publicidad-scroll { max-height: calc(100dvh - 240px); overflow-y: auto; }
    .cotizacion-publicidad-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; white-space: nowrap; }
    .cotpub-row { cursor: pointer; }
    .cotpub-row:hover { background-color: rgba(0, 0, 0, .04); }
    /* Vista agrupada (carpetas): Cliente → Cotización → Versiones */
    .cotpub-grupo { cursor: pointer; user-select: none; }
    .cotpub-cli > td { background: #f1f3f5 !important; border-top: 1px solid #dee2e6; }
    .cotpub-cli:hover > td { background: #e9ecef !important; }
    .cotpub-cot > td { background: #f8f9ff; }
    .cotpub-cot:hover > td { background: #eef2ff; }
    .cotpub-chev { display: inline-block; transition: transform .15s; font-size: .75rem; color: #6c757d; }
    .cotpub-grupo.abierto .cotpub-chev { transform: rotate(90deg); }
    .cotpub-fold-abierta { display: none; }
    .cotpub-grupo.abierto .cotpub-fold-abierta { display: inline; }
    .cotpub-grupo.abierto .cotpub-fold-cerrada { display: none; }
    .cotpub-pad-cot { padding-left: 1.75rem !important; }
    .cotpub-pad-ver { padding-left: 3.75rem !important; }
</style>

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="cotizacion-publicidad-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-megaphone me-1 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
    <?php if (!empty($perm['crear'])): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="CP.nueva()">
            <i class="bi bi-plus-lg me-1"></i>Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar: texto libre sobre las columnas del listado (sin sugerencias),
            // botón embudo que abre el modal de filtros y chips dentro de la caja.
            // Las claves (key) deben existir en los mapas de CotizacionPublicidadRepository::getListado().
            $opcionesVendedor  = array_map(fn($x) => ['v' => (string) $x['id'], 'l' => $x['nombre']], $vendedoresFiltro ?? []);
            $opcionesUsuario   = array_map(fn($x) => ['v' => (string) $x['id'], 'l' => $x['nombre']], $usuariosFiltro ?? []);
            $opcionesCategoria = array_map(fn($x) => ['v' => (string) $x['id'], 'l' => $x['nombre']], $categoriasFiltro ?? []);
            $tC = 'Cotización';
            // Orden pensado en filas de 12 columnas:
            //   Documento: [Fecha de emisión 6][Estado 3][Nº cotización 3]
            //              [Número 3][Versión 3][Categoría 3][Usuario que registró 3]
            //   Valores:   [Total 4][Presupuesto 4][Comisión % 4]
            //              [Subtotal 4][Valor comisión 4][IVA 4]
            //   Cliente:   [Cliente 3][RUC / CI 3][Ejecutivo 3][Contacto 3]
            //              [Proyecto 4][Observaciones 4][Factura generada 4]
            $filtrosCotizaciones = [
                // ── Documento ──
                ['tab' => $tC, 'key' => 'fecha',  'label' => 'Fecha de emisión', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tC, 'key' => 'estado', 'label' => 'Estado',           'icon' => 'bi-flag',           'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'aprobada',   'l' => 'Aprobada'],
                    ['v' => 'rechazada',  'l' => 'Rechazada'],
                    ['v' => 'convertida', 'l' => 'Convertida'],
                    ['v' => 'anulada',    'l' => 'Anulada'],
                ]],
                // Nº visible exacto (número-año V versión), el mismo formato de la columna Número.
                ['tab' => $tC, 'key' => 'cotizacion',   'label' => 'Nº cotización',        'icon' => 'bi-upc',            'type' => 'text',         'grupo' => 'Documento', 'col' => 3, 'placeholder' => '001-2026 V1'],
                ['tab' => $tC, 'key' => 'numero',       'label' => 'Número',               'icon' => 'bi-hash',           'type' => 'number_range', 'grupo' => 'Documento', 'col' => 3],
                ['tab' => $tC, 'key' => 'version',      'label' => 'Versión',              'icon' => 'bi-layers',         'type' => 'number_range', 'grupo' => 'Documento', 'col' => 3],
                ['tab' => $tC, 'key' => 'id_categoria', 'label' => 'Categoría',            'icon' => 'bi-tags',           'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesCategoria],
                ['tab' => $tC, 'key' => 'id_usuario',   'label' => 'Usuario que registró', 'icon' => 'bi-person-gear',    'type' => 'select',       'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesUsuario],
                // ── Valores ──
                ['tab' => $tC, 'key' => 'total',          'label' => 'Total',          'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tC, 'key' => 'presupuesto',    'label' => 'Presupuesto',    'icon' => 'bi-cash-stack',      'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tC, 'key' => 'comision',       'label' => 'Comisión %',     'icon' => 'bi-percent',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tC, 'key' => 'subtotal',       'label' => 'Subtotal',       'icon' => 'bi-receipt-cutoff',  'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tC, 'key' => 'valor_comision', 'label' => 'Valor comisión', 'icon' => 'bi-coin',            'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tC, 'key' => 'iva',            'label' => 'IVA',            'icon' => 'bi-percent',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                // ── Cliente ──
                ['tab' => $tC, 'key' => 'cliente',     'label' => 'Cliente',       'icon' => 'bi-person',            'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
                ['tab' => $tC, 'key' => 'ruc',         'label' => 'RUC / CI',      'icon' => 'bi-card-text',         'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
                ['tab' => $tC, 'key' => 'id_vendedor', 'label' => 'Ejecutivo',     'icon' => 'bi-person-badge',      'type' => 'select', 'grupo' => 'Cliente', 'col' => 3, 'options' => $opcionesVendedor],
                ['tab' => $tC, 'key' => 'contacto',    'label' => 'Contacto',      'icon' => 'bi-person-lines-fill', 'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
                ['tab' => $tC, 'key' => 'proyecto',    'label' => 'Proyecto',      'icon' => 'bi-kanban',            'type' => 'text',   'grupo' => 'Cliente', 'col' => 4],
                ['tab' => $tC, 'key' => 'obs',         'label' => 'Observaciones', 'icon' => 'bi-chat-left-text',    'type' => 'text',   'grupo' => 'Cliente', 'col' => 4],
                ['tab' => $tC, 'key' => 'factura',     'label' => 'Factura generada', 'icon' => 'bi-receipt',        'type' => 'text',   'grupo' => 'Cliente', 'col' => 4, 'placeholder' => '001-001-000000123'],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim($base, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim($base, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorCP"></div>
            <input type="hidden" id="buscarCotizacion" value="<?= htmlspecialchars($buscar) ?>">
            <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (!window.FiltrosModal) return;
                new FiltrosModal({
                    // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                    estable: true,
                    secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                    fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/cotizacion_publicidad') ?>,
                    containerId: 'fmBuscadorCP',
                    hiddenInputId: 'buscarCotizacion',
                    placeholder: 'Buscar en todas las columnas...',
                    titulo: 'Filtros de cotizaciones',
                    inputWidth: 420,
                    extraId: 'fmExtraCP',   // columnas + Excel, pegados al final del grupo
                    // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las cotizaciones (líneas
                    // cotizadas y costos por proveedor). Cada coincidencia dice a qué
                    // cotización pertenece.
                    busquedaDetalle: {
                        tab: 'Búsqueda por detalle',
                        url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                        label: 'Buscar libremente dentro de las cotizaciones',
                        placeholder: 'Descripción, categoría, valor, proveedor, factura del proveedor...',
                        columns: [
                            { key: 'origen',      label: 'Tipo' },
                            { key: 'tipo',        label: 'Categoría / Proveedor' },
                            { key: 'descripcion', label: 'Descripción' },
                            { key: 'extra',       label: 'Factura proveedor', class: 'font-monospace' },
                            { key: 'cantidad',    label: 'Cant.', align: 'end' },
                            { key: 'monto',       label: 'Valor', align: 'end' },
                            { key: 'numero',      label: 'Cotización', class: 'font-monospace fw-semibold' },
                            { key: 'fecha',       label: 'Fecha' },
                            { key: 'cliente',     label: 'Cliente' },
                            { key: 'estado',      label: 'Estado' },
                        ],
                        onSelect: (row, fm) => fm.aplicarFiltro({ key: 'cotizacion', value: row.numero }),
                        onOpen: (row, fm) => { fm.hide(); setTimeout(() => window.CP && CP.verDetalle(row.id_cotizacion), 350); },
                    },
                    fields: <?= json_encode($filtrosCotizaciones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                    loadingTarget: '#tbodyCotizaciones',   // se atenúa mientras se busca
                    onApply: () => window.fetchSearch && window.fetchSearch(1),
                }).init();
            });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraCP" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero'          => 'Número',
                    'fecha_emision'   => 'Fecha',
                    'cliente_nombre'  => 'Cliente',
                    'contacto'        => 'Contacto',
                    'proyecto'        => 'Proyecto',
                    'vendedor_nombre' => 'Ejecutivo',
                    'presupuesto'     => 'Presupuesto',
                    'comision'        => 'Comisión %',
                    'importe_total'   => 'Total',
                    'estado'          => 'Estado',
                    'observaciones'   => 'Observaciones',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>&agrupada=<?= $agrupada ? '1' : '0' ?>" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>&agrupada=<?= $agrupada ? '1' : '0' ?>" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3 flex-wrap">
            <?php // Vista agrupada por cliente (carpetas) o lista plana; se recuerda por usuario. ?>
            <div class="btn-group btn-group-sm" role="group" aria-label="Vista del listado">
                <button type="button" id="btnVistaAgrupada" class="btn btn-outline-secondary<?= $agrupada ? ' active' : '' ?>" onclick="CP_cambiarVista(true)" title="Agrupar por cliente y cotización (carpetas)">
                    <i class="bi bi-diagram-3"></i><span class="d-none d-lg-inline"> Agrupada</span>
                </button>
                <button type="button" id="btnVistaLista" class="btn btn-outline-secondary<?= $agrupada ? '' : ' active' ?>" onclick="CP_cambiarVista(false)" title="Lista de todas las versiones">
                    <i class="bi bi-list-ul"></i><span class="d-none d-lg-inline"> Lista</span>
                </button>
            </div>
            <div id="grpExpandir" class="btn-group btn-group-sm<?= $agrupada ? '' : ' d-none' ?>" role="group">
                <button type="button" class="btn btn-outline-secondary" onclick="CP_expandirTodo(true)" title="Abrir todas las carpetas"><i class="bi bi-arrows-expand"></i></button>
                <button type="button" class="btn btn-outline-secondary" onclick="CP_expandirTodo(false)" title="Cerrar todas las carpetas"><i class="bi bi-arrows-collapse"></i></button>
            </div>
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?><?= $agrupada ? ' clientes' : '' ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="cotizacion-publicidad-scroll w-100">
            <table id="tablaCotizacionesPublicidad" class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero" data-col="numero">Número <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="fecha_emision" data-col="fecha_emision">Fecha <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="cliente_nombre" data-col="cliente_nombre">Cliente <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="contacto" data-col="contacto">Contacto <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="proyecto" data-col="proyecto">Proyecto <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="vendedor_nombre" data-col="vendedor_nombre">Ejecutivo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="presupuesto" data-col="presupuesto">Presupuesto <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="comision" data-col="comision">Comisión % <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="importe_total" data-col="importe_total">Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header pe-3" role="button" data-sort="observaciones" data-col="observaciones">Observaciones <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                    </tr>
                </thead>
                <tbody id="tbodyCotizaciones">
                    <?php // Filas armadas por el controlador (renderFilasHtml): las mismas que devuelve searchAjax. ?>
                    <?= $filasHtml ?? '' ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
window.BASE_URL   = '<?= $base ?>';
window.CP_CONFIG   = {
    urlBase:    '<?= $urlBase ?>',
    tarifasIva: <?= json_encode(array_values($tarifasIva ?? [])) ?>,
    categorias: <?= json_encode(array_values($categorias ?? [])) ?>,
    storageKey: 'cp_borrador_<?= (int)($_SESSION['id_empresa'] ?? 0) ?>_<?= (int)($_SESSION['id_usuario'] ?? 0) ?>',
    perm: {
        ver:        <?= json_encode(!empty($perm['ver'])) ?>,
        crear:      <?= json_encode(!empty($perm['crear'])) ?>,
        actualizar: <?= json_encode(!empty($perm['actualizar'])) ?>,
        eliminar:   <?= json_encode(!empty($perm['eliminar'])) ?>,
    },
};
</script>

<?php // Modo de IVA por serie (CMG_modoIvaPunto) para los totales de «Generar Factura» (CLAUDE.md §9). ?>
<?php require MVC_APP . '/views/partials/iva_modos_punto.php'; ?>
<?php include __DIR__ . '/modal_cotizacion_publicidad.php'; ?>
<script src="<?= $base ?>/js/modulos/cotizacion_publicidad_modal.js?v=<?= asset_ver('/js/modulos/cotizacion_publicidad_modal.js') ?>"></script>

<!-- Elementos sombra para evitar errores en los scripts originales de clientes/productos -->
<div id="shadow-elements" class="d-none">
    <input id="buscarCliente">
    <input id="buscarProducto">
    <div id="tbodyClientes"></div>
    <div id="tbodyProductos"></div>
</div>
<?php
// Incluir los modales COMPLETOS de Clientes y Productos (botones "Cliente nuevo" /
// "Producto nuevo" de la barra de acciones), reutilizando su Controller/Service/JS
// tal cual — mismo patrón que app/views/modulos/factura_venta/index.php.
$rutaModuloOriginal = $rutaModulo;
$permOriginal       = $perm;
$ordenColOriginal    = $ordenCol;
$ordenDirOriginal    = $ordenDir;
$pageOriginal        = $page ?? 1;
$totalPagesOriginal  = $totalPages ?? 1;

$urlBaseClientes = BASE_URL . '/modulos/clientes';
$perm       = ['crear' => true, 'editar' => true, 'eliminar' => true];
$rutaModulo = 'modulos/productos';
$canCreateVend = true;
$ordenCol   = 'nombre';
$ordenDir   = 'ASC';
$page       = 1;
$totalPages = 1;

include dirname(__DIR__) . '/clientes/modal_cliente.php';
include dirname(__DIR__) . '/productos/modal.php';

$rutaModulo = $rutaModuloOriginal;
$perm       = $permOriginal;
$ordenCol   = $ordenColOriginal;
$ordenDir   = $ordenDirOriginal;
$page       = $pageOriginal;
$totalPages = $totalPagesOriginal;
?>
<script src="<?= $base ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/productos_modal.js?v=<?= asset_ver('/js/modulos/productos_modal.js') ?>"></script>

<script>
(function () {
    'use strict';
    const urlBase   = '<?= $urlBase ?>';
    const inputBusc = document.getElementById('buscarCotizacion');
    window.currentSort = '<?= $ordenCol ?>';
    window.currentDir  = '<?= $ordenDir ?>';
    window.currentSorts = <?= $ordenJson ?? '[]' ?>;
    window.currentPage = <?= $page ?>;
    window.CP_agrupada = <?= $agrupada ? 'true' : 'false' ?>;

    // ── Vista agrupada: abrir/cerrar carpetas (cliente → cotización → versiones) ──
    // Las carpetas abiertas se recuerdan al recargar la tabla (guardar, paginar, ordenar),
    // salvo con búsqueda/filtros: ahí el servidor las manda abiertas para ver lo encontrado.
    const abiertas = new Set();
    const tbodyEl  = () => document.getElementById('tbodyCotizaciones');
    function fijarAbierto(tr, abrir, recordar = true) {
        const key = tr.dataset.key;
        tr.classList.toggle('abierto', abrir);
        if (recordar) { abrir ? abiertas.add(key) : abiertas.delete(key); }
        tbodyEl().querySelectorAll(`tr[data-padre="${CSS.escape(key)}"]`).forEach(hijo => {
            hijo.classList.toggle('d-none', !abrir);
            // Al cerrar un cliente se ocultan también las versiones de sus cotizaciones,
            // sin olvidar qué cotizaciones estaban abiertas.
            if (hijo.dataset.key && hijo.classList.contains('abierto')) {
                tbodyEl().querySelectorAll(`tr[data-padre="${CSS.escape(hijo.dataset.key)}"]`)
                    .forEach(v => v.classList.toggle('d-none', !abrir));
            }
        });
    }
    window.CP_toggleGrupo = (tr) => fijarAbierto(tr, !tr.classList.contains('abierto'));
    window.CP_expandirTodo = (abrir) => {
        tbodyEl().querySelectorAll('tr.cotpub-cli').forEach(tr => fijarAbierto(tr, abrir));
        tbodyEl().querySelectorAll('tr.cotpub-cot').forEach(tr => fijarAbierto(tr, abrir));
    };
    function restaurarAbiertas() {
        tbodyEl().querySelectorAll('tr.cotpub-grupo.abierto').forEach(tr => abiertas.add(tr.dataset.key));
        tbodyEl().querySelectorAll('tr.cotpub-cli').forEach(tr => { if (abiertas.has(tr.dataset.key)) fijarAbierto(tr, true, false); });
        tbodyEl().querySelectorAll('tr.cotpub-cot').forEach(tr => {
            const padre = tbodyEl().querySelector(`tr[data-key="${CSS.escape(tr.dataset.padre)}"]`);
            if (abiertas.has(tr.dataset.key) && padre && padre.classList.contains('abierto')) fijarAbierto(tr, true, false);
        });
    }
    // Enter/Espacio en una carpeta la abre o cierra (las filas son role=button).
    document.getElementById('tbodyCotizaciones')?.addEventListener('keydown', ev => {
        const tr = ev.target.closest && ev.target.closest('tr.cotpub-grupo');
        if (tr && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); CP_toggleGrupo(tr); }
    });

    window.CP_cambiarVista = (agrupada) => {
        if (window.CP_agrupada === agrupada) return;
        window.CP_agrupada = agrupada;
        document.getElementById('btnVistaAgrupada').classList.toggle('active', agrupada);
        document.getElementById('btnVistaLista').classList.toggle('active', !agrupada);
        document.getElementById('grpExpandir').classList.toggle('d-none', !agrupada);
        // Preferencia del usuario (__agrupada__ de la vista), sin recargar la página.
        if (window.CMG_guardarVista) window.CMG_guardarVista('<?= $rutaModulo ?>', { '__agrupada__': agrupada }, { reload: false });
        window.fetchSearch(1);
    };

    let timerId;
    const debounce = (fn, ms = 350) => (...a) => { clearTimeout(timerId); timerId = setTimeout(() => fn(...a), ms); };

    window.cambiarPaginaAjax = (n) => window.fetchSearch(n);

    window.fetchSearch = async (page = 1) => {
        const b = inputBusc ? inputBusc.value.trim() : '';
        const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(b)}&page=${page}&orden=${encodeURIComponent(window.CMG_ordenParam(window.currentSorts))}&agrupada=${window.CP_agrupada ? 1 : 0}`;
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras se
        // busca, también al paginar u ordenar (que llaman a esta función directo).
        const tbody = document.getElementById('tbodyCotizaciones');
        if (tbody) tbody.classList.add('fm-cargando-target');
        try {
            const data = await (await fetch(uri)).json();
            if (!data.ok) return;
            window.currentPage = page;
            document.getElementById('tbodyCotizaciones').innerHTML      = data.rows;
            document.getElementById('paginationContainer').innerHTML    = data.pagination;
            document.getElementById('paginationInfo').textContent       = data.info;
            if (data.excel_url) document.getElementById('btnExportExcel').href = data.excel_url;
            if (data.pdf_url)   document.getElementById('btnExportPdf').href   = data.pdf_url;
            if (window.CP_agrupada && !b) restaurarAbiertas();
        } catch (e) { console.error('Error búsqueda cotizaciones:', e); }
        finally { if (tbody) tbody.classList.remove('fm-cargando-target'); }
    };

    // Motor común de orden (favoritos.js): pinta los íconos, guarda la preferencia y, en
    // modo múltiple (Shift+clic), NO recarga la página — antes guardarOrdenacionVista
    // recargaba y se perdían los filtros del buscador. Solo dentro de la tabla del listado,
    // para no enganchar encabezados de los modales incluidos (clientes/productos).
    window.CMG_initSort('<?= $rutaModulo ?>', (col, dir, sorts) => {
        window.currentSort  = col;
        window.currentDir   = dir;
        window.currentSorts = sorts;
        fetchSearch(1);
    }, { sorts: window.currentSorts, multi: true, container: '#tablaCotizacionesPublicidad' });

    if (inputBusc) inputBusc.addEventListener('input', debounce(() => fetchSearch(1), 400));
})();
</script>
