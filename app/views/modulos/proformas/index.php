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
/** @var array $establecimientos */
/** @var array $puntos */
/** @var array $vendedores */
/** @var array $tarifasIva */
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
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-text me-1 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
    <?php if (!empty($perm['crear'])): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="PF.nueva()">
            <i class="bi bi-plus-lg me-1"></i>Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // "Filtros" que abre un modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de ProformaRepository::getListado().
            $opcionesSerie    = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesVendedor = array_map(fn($v) => ['v' => (string) $v['id'], 'l' => $v['nombre']], $vendedoresFiltro ?? []);
            $opcionesUsuario  = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            // Estado: los del flujo de la proforma + cualquier otro que la empresa tenga
            // guardado (p. ej. "emitida" en proformas migradas).
            $etiquetasEstado = ['borrador' => 'Borrador', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada', 'convertida' => 'Convertida', 'anulada' => 'Anulada'];
            foreach ($estadosFiltro ?? [] as $est) {
                if (!isset($etiquetasEstado[$est])) {
                    $etiquetasEstado[$est] = ucfirst($est);
                }
            }
            $opcionesEstado = [];
            foreach ($etiquetasEstado as $v => $l) {
                $opcionesEstado[] = ['v' => (string) $v, 'l' => $l];
            }
            // Dos pestañas: "Proforma" (filtros por campo de la cabecera) y "Detalles" (solo
            // la búsqueda libre dentro de las proformas, ver `busquedaDetalle` abajo).
            $tP = 'Proforma';
            // Orden pensado en filas de 12 columnas:
            //   Documento: [Fecha de emisión 6][Estado 3][Correo 3]
            //              [Serie 3][Número 4][Secuencial 2][Días de vigencia 3]
            //              [Vigencia 3][Facturada 3][Aprobada por el cliente 3][Usuario 3]
            //   Valores:   [Total 4][Subtotal 4][Descuento 4]
            //   Cliente:   [Cliente 3][RUC 3][Vendedor 3][Observaciones 3]
            $filtrosProformas = [
                // ── Documento ──
                ['tab' => $tP, 'key' => 'fecha',      'label' => 'Fecha de emisión', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tP, 'key' => 'estado',     'label' => 'Estado',           'icon' => 'bi-flag',           'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesEstado],
                ['tab' => $tP, 'key' => 'correo',     'label' => 'Correo',           'icon' => 'bi-envelope',       'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'enviado',   'l' => 'Enviado'],
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                ]],
                ['tab' => $tP, 'key' => 'serie',      'label' => 'Serie',            'icon' => 'bi-upc-scan',       'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tP, 'key' => 'numero',     'label' => 'Número',           'icon' => 'bi-hash',           'type' => 'text',       'grupo' => 'Documento', 'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tP, 'key' => 'secuencial', 'label' => 'Secuencial',       'icon' => 'bi-123',            'type' => 'text',       'grupo' => 'Documento', 'col' => 2, 'placeholder' => 'Sin ceros'],
                ['tab' => $tP, 'key' => 'dias_vigencia', 'label' => 'Días de vigencia', 'icon' => 'bi-hourglass-split', 'type' => 'number_range', 'grupo' => 'Documento', 'col' => 3],
                ['tab' => $tP, 'key' => 'vigencia',   'label' => 'Vigencia',         'icon' => 'bi-calendar-check', 'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'vigente', 'l' => 'Vigente'],
                    ['v' => 'vencida', 'l' => 'Vencida'],
                ]],
                ['tab' => $tP, 'key' => 'facturada',  'label' => 'Facturada',        'icon' => 'bi-receipt',        'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Facturada'],
                    ['v' => 'no', 'l' => 'Sin facturar'],
                ]],
                ['tab' => $tP, 'key' => 'aprobacion_cliente', 'label' => 'Aprobada por el cliente', 'icon' => 'bi-hand-thumbs-up', 'type' => 'select', 'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Sí (desde el correo)'],
                    ['v' => 'no', 'l' => 'No'],
                ]],
                ['tab' => $tP, 'key' => 'id_usuario', 'label' => 'Usuario que registró', 'icon' => 'bi-person-gear', 'type' => 'select',  'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesUsuario],
                // ── Valores ──
                ['tab' => $tP, 'key' => 'total',     'label' => 'Total',     'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tP, 'key' => 'subtotal',  'label' => 'Subtotal',  'icon' => 'bi-receipt',         'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                ['tab' => $tP, 'key' => 'descuento', 'label' => 'Descuento', 'icon' => 'bi-tag',             'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                // ── Cliente ──
                ['tab' => $tP, 'key' => 'cliente',     'label' => 'Cliente',       'icon' => 'bi-person',         'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
                ['tab' => $tP, 'key' => 'ruc',         'label' => 'RUC / Cédula',  'icon' => 'bi-card-text',      'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
                ['tab' => $tP, 'key' => 'id_vendedor', 'label' => 'Vendedor',      'icon' => 'bi-person-badge',   'type' => 'select', 'grupo' => 'Cliente', 'col' => 3, 'options' => $opcionesVendedor],
                ['tab' => $tP, 'key' => 'obs',         'label' => 'Observaciones', 'icon' => 'bi-chat-left-text', 'type' => 'text',   'grupo' => 'Cliente', 'col' => 3],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim($base, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim($base, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorPF"></div>
            <input type="hidden" id="buscarProforma" value="<?= htmlspecialchars($buscar) ?>">
            <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (!window.FiltrosModal) return;
                new FiltrosModal({
                    // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                    estable: true,
                    secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                    fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/proformas') ?>,
                    containerId:   'fmBuscadorPF',
                    hiddenInputId: 'buscarProforma',
                    placeholder:   'Buscar en todas las columnas...',
                    titulo:        'Filtros de proformas',
                    inputWidth:    420,
                    extraId:       'fmExtraPF',   // columnas + PDF + Excel, pegados al final del grupo
                    // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las proformas (productos
                    // cotizados e información adicional). Cada coincidencia dice a qué
                    // proforma pertenece.
                    busquedaDetalle: {
                        tab: 'Búsqueda por detalle',
                        url: `<?= $urlBase ?>/buscarDetallesAjax`,
                        label: 'Buscar libremente dentro de las proformas',
                        placeholder: 'Producto, código, descripción, cantidad, valor, información adicional...',
                        columns: [
                            { key: 'origen',      label: 'Tipo' },
                            { key: 'tipo',        label: 'Código / Campo' },
                            { key: 'descripcion', label: 'Descripción' },
                            { key: 'cantidad',    label: 'Cant.', align: 'end' },
                            { key: 'monto',       label: 'Valor', align: 'end' },
                            { key: 'numero',      label: 'Proforma', class: 'font-monospace fw-semibold' },
                            { key: 'fecha',       label: 'Fecha' },
                            { key: 'cliente',     label: 'Cliente' },
                            { key: 'estado',      label: 'Estado' },
                        ],
                        onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                        onOpen: (row, fm) => { fm.hide(); setTimeout(() => PF.verDetalle(row.id_proforma), 350); },
                    },
                    fields: <?= json_encode($filtrosProformas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                    loadingTarget: '#tbodyProformas',   // se atenúa mientras se busca
                    onApply: () => window.fetchSearch && window.fetchSearch(1),
                }).init();
            });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraPF" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero'         => 'Número',
                    'fecha_emision'  => 'Fecha',
                    'cliente_nombre' => 'Cliente',
                    'cliente_ruc'    => 'RUC/CI',
                    'vendedor_nombre'=> 'Vendedor',
                    'importe_total'  => 'Total',
                    'estado'         => 'Estado',
                    'estado_correo'  => 'Correo',
                    'observaciones'  => 'Observaciones',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
                    class="btn btn-outline-danger" title="Exportar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&orden=<?= urlencode($ordenParam ?? '') ?>"
                    class="btn btn-outline-success" title="Exportar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <!-- Paginación -->
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <!-- Tabla -->
    <div class="card-body p-0">
        <div class="pf-scroll w-100" style="max-height:calc(100dvh - 240px);overflow-y:auto;">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero"          data-col="numero">          Número      <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header"       role="button" data-sort="fecha_emision"  data-col="fecha_emision">   Fecha       <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header"       role="button" data-sort="cliente_nombre" data-col="cliente_nombre">  Cliente     <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header"       role="button" data-sort="cliente_ruc"    data-col="cliente_ruc">     RUC/CI      <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header"       role="button" data-sort="vendedor_nombre" data-col="vendedor_nombre">Vendedor    <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-end" role="button" data-sort="importe_total" data-col="importe_total"> Total       <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado"   data-col="estado">          Estado      <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado_correo" data-col="estado_correo">Correo   <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header"       role="button" data-sort="observaciones"  data-col="observaciones">  Observaciones<i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                    </tr>
                </thead>
                <tbody id="tbodyProformas">
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted">
                            <i class="bi bi-file-earmark-text fs-3 d-block mb-2"></i>No se encontraron proformas.
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r):
                            $estado = $r['estado'] ?? 'borrador';
                            $estadoClass = match($estado) {
                                'aprobada'   => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
                                'anulada'    => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
                                'convertida' => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
                                'rechazada'  => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
                                default      => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
                            };
                            $estadoLabel = match($estado) {
                                'borrador' => 'Borrador', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada',
                                'convertida' => 'Convertida', 'anulada' => 'Anulada', default => ucfirst($estado),
                            };
                            $numero  = ($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '');
                            $fecha   = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-';
                        ?>
                        <tr class="proforma-row" role="button" tabindex="0"
                            data-row='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>'
                            onclick="PF.verDetalle(<?= (int)$r['id'] ?>)">
                            <td class="ps-3 fw-medium" data-col="numero"><code class="text-secondary"><?= htmlspecialchars($numero) ?></code></td>
                            <td data-col="fecha_emision"><?= $fecha ?></td>
                            <td class="text-truncate" style="max-width:220px;" data-col="cliente_nombre"><?= htmlspecialchars($r['cliente_nombre'] ?? '-') ?></td>
                            <td data-col="cliente_ruc"><?= htmlspecialchars($r['cliente_ruc'] ?? '-') ?></td>
                            <td data-col="vendedor_nombre"><?= htmlspecialchars($r['vendedor_nombre'] ?? '-') ?></td>
                            <td class="text-end fw-semibold" data-col="importe_total">$<?= number_format((float)($r['importe_total'] ?? 0), 2) ?></td>
                            <td class="text-center" data-col="estado">
                                <span class="badge <?= $estadoClass ?>"><?= $estadoLabel ?></span>
                            </td>
                            <td class="text-center" data-col="estado_correo"><?= \App\controllers\modulos\ProformasController::badgeCorreo((string)($r['estado_correo'] ?? 'pendiente')) ?></td>
                            <td class="text-truncate text-muted small" style="max-width:200px;" data-col="observaciones"><?= htmlspecialchars(mb_substr($r['observaciones'] ?? '', 0, 60)) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Variables PHP → JS -->
<?php require MVC_APP . '/views/partials/iva_modos_punto.php'; ?>
<script>
window.BASE_URL   = '<?= $base ?>';
window.PF_CONFIG  = {
    urlBase:    '<?= $urlBase ?>',
    tarifasIva: <?= json_encode(array_values($tarifasIva ?? [])) ?>,
    // Configuración de la empresa/establecimiento: los mismos decimales y el mismo
    // modo de cálculo del IVA que usa Facturas de Venta, para que la pantalla, lo
    // que se guarda y el PDF muestren exactamente las mismas cifras.
    decimales_precio:   <?= (int) ($empresa['decimales_precio']   ?? 2) ?>,
    decimales_cantidad: <?= (int) ($empresa['decimales_cantidad'] ?? 2) ?>,
    calculo_iva:        '<?= $empresa['calculo_iva_facturacion'] ?? 'linea_linea' ?>',
    // Empresa → Facturación «¿Se puede editar la descripción…?» (apagado por defecto):
    // permite modificar la descripción de un producto del catálogo solo en la proforma.
    editar_descripcion: <?= (($empresa['editar_descripcion_factura'] ?? false) === 'true' || ($empresa['editar_descripcion_factura'] ?? false) === true) ? 'true' : 'false' ?>,
    // Empresa → Facturación «Permitir ingreso de registros libremente»: igual que en
    // Facturas de Venta, se puede escribir un ítem que no está en el catálogo; al guardar
    // se crea como servicio. Apagado: solo productos del catálogo (el servidor lo valida).
    facturacion_libre: <?= \App\Helpers\Booleano::es($empresa['facturacion_libre'] ?? false) ? 'true' : 'false' ?>,
    id_tarifa_iva_defecto_libre: <?= !empty($empresa['id_tarifa_iva_defecto_libre']) ? (int) $empresa['id_tarifa_iva_defecto_libre'] : 'null' ?>,
    // Largo máximo del concepto de un ítem libre (se crea como producto: mismo tope del catálogo).
    max_nombre_libre: <?= (int) \App\Rules\modulos\ProductoRules::MAX_NOMBRE ?>,
    storageKey: 'pf_borrador_<?= (int)($_SESSION['id_empresa'] ?? 0) ?>_<?= (int)($_SESSION['id_usuario'] ?? 0) ?>',
    // Regresar una proforma aprobada a borrador: solo administrador (nivel 2) y
    // superadministrador (nivel 3). El servidor lo vuelve a validar.
    puedeReabrir: <?= json_encode(!empty($puedeReabrir)) ?>,
    perm: {
        ver:        <?= json_encode(!empty($perm['ver'])) ?>,
        crear:      <?= json_encode(!empty($perm['crear'])) ?>,
        actualizar: <?= json_encode(!empty($perm['actualizar'])) ?>,
        eliminar:   <?= json_encode(!empty($perm['eliminar'])) ?>,
    },
};
</script>

<?php include __DIR__ . '/modal_proforma.php'; ?>
<!-- JS de los modales reutilizados para crear cliente/producto desde la proforma -->
<script src="<?= $base ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/productos_modal.js?v=<?= asset_ver('/js/modulos/productos_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/proformas_modal.js?v=<?= asset_ver('/js/modulos/proformas_modal.js') ?>"></script>

<script>
(function () {
    'use strict';
    const urlBase   = '<?= $urlBase ?>';
    const inputBusc = document.getElementById('buscarProforma');
    window.currentSort = '<?= $ordenCol ?>';
    window.currentDir  = '<?= $ordenDir ?>';
    // Orden múltiple (Shift+clic): lista completa de criterios, en el formato que lee
    // OrdenListado en PHP. currentSort/currentDir quedan como el principal.
    window.currentSorts = <?= $ordenJson ?? '[]' ?>;
    window.currentPage = <?= $page ?>;
    let sorter = null;

    let timerId;
    const debounce = (fn, ms = 350) => (...a) => { clearTimeout(timerId); timerId = setTimeout(() => fn(...a), ms); };

    window.cambiarPaginaAjax = (n) => window.fetchSearch(n);

    window.fetchSearch = async (page = 1) => {
        const b = inputBusc ? inputBusc.value.trim() : '';
        const orden = window.CMG_ordenParam(window.currentSorts || []);
        const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(b)}&page=${page}&orden=${encodeURIComponent(orden)}`;
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
        // carga (también al paginar y ordenar, que llaman a esta función directo).
        const tbody = document.getElementById('tbodyProformas');
        if (tbody) tbody.classList.add('fm-cargando-target');
        try {
            const data = await (await fetch(uri)).json();
            if (!data.ok) return;
            window.currentPage = page;
            document.getElementById('tbodyProformas').innerHTML    = data.rows;
            document.getElementById('paginationContainer').innerHTML = data.pagination;
            document.getElementById('paginationInfo').textContent    = data.info;
            if (data.pdf_url)   document.getElementById('btnExportPdf').href   = data.pdf_url;
            if (data.excel_url) document.getElementById('btnExportExcel').href = data.excel_url;

            // Los íconos (incluida la prioridad 1/2/3 del orden múltiple) los repinta
            // el motor global; aquí solo se le pide que se refresque.
            if (sorter) sorter.refreshIcons();
        } catch (e) {
            console.error('Error búsqueda proformas:', e);
        } finally {
            if (tbody) tbody.classList.remove('fm-cargando-target');
        }
    };

    // Ordenamiento: motor global (window.CMG_initSort, en public/js/favoritos.js).
    // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3
    // (ASC → DESC → fuera del orden), con la prioridad numerada en cada encabezado.
    // reload:false porque fetchSearch repinta todo lo que depende del orden.
    sorter = window.CMG_initSort('proformas', (col, dir, sorts) => {
        window.currentSort  = col;
        window.currentDir   = dir;
        window.currentSorts = sorts;
        fetchSearch(1);
    }, { sorts: window.currentSorts, multi: true, container: '.pf-scroll', reload: false });

    if (inputBusc) inputBusc.addEventListener('input', debounce(() => fetchSearch(1), 400));

    // «Crear proforma» desde una oportunidad del CRM: el CRM dejó la oportunidad y su
    // cliente en sesión (URL limpia) y ProformasController::index() los pasa una sola
    // vez. Se abre una proforma nueva con el cliente puesto; al guardarla, el servidor
    // la enlaza a la oportunidad (ProformaService::crear → CrmOportunidadService).
    (async function desdeOportunidadCrm() {
        const op = <?= json_encode($desdeOportunidad ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        if (!op || !op.id) return;
        // El modal termina de engancharse en DOMContentLoaded (proformas_modal.js).
        if (document.readyState === 'loading') {
            await new Promise(r => document.addEventListener('DOMContentLoaded', r, { once: true }));
        }
        if (!window.PF_CONFIG.perm.crear) {
            Swal.fire({ icon: 'warning', title: 'Sin permiso', text: 'No tiene permiso para crear proformas.' });
            return;
        }
        const idCli = String(op.id_cliente || '');
        let cliente = null;
        try {
            const r = await fetch(`${urlBase}/getClientesAjax?q=${encodeURIComponent(op.identificacion || '')}`);
            const j = await r.json();
            cliente = (j.data || []).find(c => String(c.id) === idCli) || null;
        } catch (e) { console.error(e); }
        window.PF.nuevaDesdeOportunidad({ id: op.id, numero: op.numero, titulo: op.titulo, cliente });
        if (idCli && !cliente) {
            Swal.fire({ icon: 'info', title: 'Seleccione el cliente', text: 'No se encontró el cliente de la oportunidad entre los clientes activos.' });
        }
    })();
})();
</script>

<style>
.proforma-row { cursor: pointer; }
.proforma-row:hover { background-color: rgba(0,0,0,.04); }
.pf-scroll thead th { position: sticky; top: 0; z-index: 1; }
</style>
