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
/** @var array $establecimientos */
/** @var array $puntosEmision */

$base      = BASE_URL;
$urlBaseOc = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');

$rows       = $rows       ?? [];
$total      = $total      ?? 0;
$page       = $page       ?? 1;
$totalPages = $totalPages ?? 1;
$perPage    = $perPage    ?? 20;
$ordenCol   = $ordenCol   ?? 'created_at';
$ordenDir   = $ordenDir   ?? 'desc';
$buscar     = $buscar     ?? '';
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;
?>
<style>
    .oc-header { flex-shrink: 0; }
    .oc-scroll { max-height: calc(100dvh - 240px); overflow-y: auto; }
    .oc-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .oc-row { cursor: pointer; }
    .oc-row:hover { background-color: rgba(0,0,0,.04); }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<div class="oc-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-cart3"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if (!empty($perm['crear'])): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="ocAbrirCrear()">
            <i class="bi bi-plus-lg"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            $opcionesSerie   = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesUsuario = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $tO = 'Orden de compra';
            // Filas de 12 columnas:
            //   Documento: [Fecha de la orden 6][Fecha de recepción 6]
            //              [Fecha de envío 6][Fecha de aprobación 6]
            //              [Estado 4][Serie 4][Secuencial 4]
            //              [Nº orden 4][Compra vinculada 4][Usuario 4]
            //   Valores:   [Total 6][Nº de ítems 6]
            //   Proveedor: [Proveedor 4][Identificación 4][Aprobado por 4]
            //              [Observaciones 12]
            $filtrosOrdenes = [
                ['tab' => $tO, 'key' => 'fecha',            'label' => 'Fecha de la orden',   'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tO, 'key' => 'fecha_recepcion',  'label' => 'Fecha de recepción',  'icon' => 'bi-box-seam',       'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6],
                ['tab' => $tO, 'key' => 'fecha_envio',      'label' => 'Fecha de envío al proveedor', 'icon' => 'bi-send', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6],
                ['tab' => $tO, 'key' => 'fecha_aprobacion', 'label' => 'Fecha de aprobación', 'icon' => 'bi-check2-circle',  'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6],
                ['tab' => $tO, 'key' => 'estado',           'label' => 'Estado',              'icon' => 'bi-flag',           'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'borrador', 'l' => 'Borrador'],
                    ['v' => 'enviado',  'l' => 'Enviado'],
                    ['v' => 'aprobado', 'l' => 'Aprobado'],
                    ['v' => 'parcial',  'l' => 'Recibido parcial'],
                    ['v' => 'recibido', 'l' => 'Recibido'],
                    ['v' => 'anulado',  'l' => 'Anulado'],
                ]],
                ['tab' => $tO, 'key' => 'serie',            'label' => 'Serie',               'icon' => 'bi-upc-scan',       'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesSerie],
                ['tab' => $tO, 'key' => 'secuencial',       'label' => 'Secuencial',          'icon' => 'bi-123',            'type' => 'text',       'grupo' => 'Documento', 'col' => 4, 'placeholder' => 'Sin ceros'],
                ['tab' => $tO, 'key' => 'numero',           'label' => 'Nº orden',            'icon' => 'bi-hash',           'type' => 'text',       'grupo' => 'Documento', 'col' => 4, 'placeholder' => '001-001-000000123'],
                ['tab' => $tO, 'key' => 'compra',           'label' => 'Compra vinculada',    'icon' => 'bi-cart-check',     'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => [
                    ['v' => 'si', 'l' => 'Con compra vinculada'],
                    ['v' => 'no', 'l' => 'Sin compra vinculada'],
                ]],
                ['tab' => $tO, 'key' => 'id_usuario',       'label' => 'Usuario que la creó', 'icon' => 'bi-person-gear',    'type' => 'select',     'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesUsuario],
                // Valores
                ['tab' => $tO, 'key' => 'monto',            'label' => 'Total (con IVA)',     'icon' => 'bi-currency-dollar','type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                ['tab' => $tO, 'key' => 'items',            'label' => 'Número de ítems',     'icon' => 'bi-list-ol',        'type' => 'number_range', 'grupo' => 'Valores', 'col' => 6],
                // Proveedor
                ['tab' => $tO, 'key' => 'proveedor',        'label' => 'Proveedor',           'icon' => 'bi-building',       'type' => 'text',   'grupo' => 'Proveedor', 'col' => 4],
                ['tab' => $tO, 'key' => 'ruc',              'label' => 'Identificación',      'icon' => 'bi-card-text',      'type' => 'text',   'grupo' => 'Proveedor', 'col' => 4],
                ['tab' => $tO, 'key' => 'aprobado_por',     'label' => 'Aprobado por',        'icon' => 'bi-person-check',   'type' => 'text',   'grupo' => 'Proveedor', 'col' => 4],
                ['tab' => $tO, 'key' => 'obs',              'label' => 'Observaciones',       'icon' => 'bi-chat-left-text', 'type' => 'text',   'grupo' => 'Proveedor', 'col' => 12],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <form id="formOC" method="POST" action="<?= $urlBaseOc ?>" class="d-none" onsubmit="return false;">
                <input type="hidden" name="page" value="1">
                <input type="hidden" name="sort" value="<?= htmlspecialchars($ordenCol) ?>">
                <input type="hidden" name="dir"  value="<?= htmlspecialchars($ordenDir) ?>">
                <input type="hidden" name="b" id="ocInputBuscar" value="<?= htmlspecialchars($buscar) ?>">
            </form>
            <div id="fmBuscadorOC"></div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    window.OC_filtros = new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/ordenes-compra') ?>,
                        containerId: 'fmBuscadorOC',
                        hiddenInputId: 'ocInputBuscar',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de órdenes de compra',
                        inputWidth: 420,
                        extraId: 'fmExtraOC',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las órdenes (ítems y compras vinculadas).
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= $urlBaseOc ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de las órdenes de compra',
                            placeholder: 'Producto, código, descripción, notas, número de la compra vinculada...',
                            columns: [
                                { key: 'origen',      label: 'Tipo' },
                                { key: 'tipo',        label: 'Código / Compra' },
                                { key: 'descripcion', label: 'Descripción / Fecha' },
                                { key: 'cantidad',    label: 'Cant.', align: 'end' },
                                { key: 'monto',       label: 'Valor', align: 'end' },
                                { key: 'numero',      label: 'Orden', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',       label: 'Fecha' },
                                { key: 'proveedor',   label: 'Proveedor' },
                                { key: 'estado',      label: 'Estado' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                            onOpen: (row, fm) => {
                                fm.hide();
                                // ocAbrirEditar lee la orden del data-row de la fila.
                                setTimeout(() => window.ocAbrirEditar({ dataset: { row: JSON.stringify(row.orden) } }), 350);
                            },
                        },
                        fields: <?= json_encode($filtrosOrdenes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyOrdenesCompra',   // se atenúa mientras se busca
                        onApply: () => {
                            ocCurrentBuscar = document.getElementById('ocInputBuscar').value;
                            return ocBuscar(1);
                        },
                    });
                    window.OC_filtros.init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraOC" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero_orden'              => 'N° Orden',
                    'fecha_orden'               => 'Fecha Orden',
                    'proveedor_nombre'          => 'Proveedor',
                    'proveedor_identificacion'  => 'Identificación',
                    'fecha_recepcion'           => 'Fecha Recepción',
                    'observaciones'             => 'Observaciones',
                    'estado'                    => 'Estado',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>
                <a id="btnExportPdf"
                   href="<?= $urlBaseOc ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-danger" title="Exportar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel"
                   href="<?= $urlBaseOc ?>/export-excel?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-success" title="Exportar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <?php if ($page <= 1): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-left"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="ocCambiarPagina(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <?php endif; ?>
                <?php if ($page >= $totalPages): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-right"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="ocCambiarPagina(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="oc-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="numero_orden" data-col="numero_orden">N° Orden <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="fecha_orden" data-col="fecha_orden">Fecha Orden <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="proveedor_nombre" data-col="proveedor_nombre">Proveedor <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="proveedor_identificacion" data-col="proveedor_identificacion">Identificación <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="fecha_recepcion" data-col="fecha_recepcion">Fecha Recepción <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="observaciones" data-col="observaciones">Observaciones <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                    </tr>
                </thead>
                <tbody id="tbodyOrdenesCompra">
                    <?php
                    $estadoBadgeMap = [
                        'borrador' => '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Borrador</span>',
                        'aprobado' => '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Aprobado</span>',
                        'anulado'  => '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>',
                        'recibido' => '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">Recibido</span>',
                    ];
                    if (empty($rows)):
                    ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted"><i class="bi bi-cart3 fs-3 d-block mb-2"></i>No se encontraron órdenes de compra.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r):
                            $rowData     = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                            $estadoBadge = $estadoBadgeMap[$r['estado'] ?? 'borrador'] ?? '<span class="badge bg-secondary">-</span>';
                        ?>
                        <tr class="oc-row" role="button" tabindex="0" data-row='<?= $rowData ?>' onclick="ocAbrirEditar(this)">
                            <td class="ps-3" data-col="numero_orden"><code class="text-secondary"><?= htmlspecialchars($r['numero_orden'] ?? '') ?></code></td>
                            <td data-col="fecha_orden"><?= htmlspecialchars($r['fecha_orden'] ?? '-') ?></td>
                            <td class="fw-medium text-truncate" data-col="proveedor_nombre" style="max-width:250px"><?= htmlspecialchars($r['proveedor_nombre'] ?? '-') ?></td>
                            <td data-col="proveedor_identificacion"><small><?= htmlspecialchars($r['proveedor_identificacion'] ?? '-') ?></small></td>
                            <td data-col="fecha_recepcion"><?= htmlspecialchars($r['fecha_recepcion'] ?? '-') ?></td>
                            <td class="text-truncate" data-col="observaciones" style="max-width:200px"><small><?= htmlspecialchars($r['observaciones'] ?? '-') ?></small></td>
                            <td class="text-center pe-3" data-col="estado"><?= $estadoBadge ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/modal_orden.php'; ?>
<?php include __DIR__ . '/../proveedores/modal_proveedor.php'; ?>
<script defer src="<?= rtrim(BASE_URL, '/') ?>/js/modulos/proveedores_modal.js?v=<?= asset_ver('/js/modulos/proveedores_modal.js') ?>"></script>

<script>
const OC_URL_BASE  = '<?= $urlBaseOc ?>';
const OC_PERM      = <?= json_encode($perm) ?>;
const OC_ESTABLECIMIENTOS = <?= json_encode($establecimientos ?? []) ?>;
const OC_PUNTOS_EMISION   = <?= json_encode($puntosEmision ?? []) ?>;
// Catálogo de tarifas de IVA para el selector de cada línea del detalle (mismo
// origen que Compras: tarifa_iva activas).
window.OC_TARIFAS_IVA     = <?= json_encode(array_values($tarifasIva ?? [])) ?>;

let ocCurrentSort  = '<?= $ordenCol ?>';
let ocCurrentDir   = '<?= $ordenDir ?>';
let ocCurrentPage  = <?= $page ?>;
// Arranca con la búsqueda con la que se cargó la página (?b=), no vacía: si no,
// paginar u ordenar tras abrir una URL con filtros los perdía.
let ocCurrentBuscar= document.getElementById('ocInputBuscar')?.value || '';

// ── Auto-fill proveedor al crear uno nuevo desde el modal ────────────────────
document.addEventListener('proveedorGuardado', function(e) {
    const d = e.detail;
    if (!d || !d.id) return;
    const nombre = d.nombre || d.data?.razon_social || '';
    document.getElementById('oc_proveedor_id').value    = d.id;
    document.getElementById('oc_proveedor_texto').value = nombre;
    document.getElementById('oc_lista_proveedores').classList.add('d-none');
});

// ── Búsqueda ─────────────────────────────────────────────────────────────────
const ocInputBuscar = document.getElementById('ocInputBuscar');
let ocDebounceTimer = null;
if (ocInputBuscar) {
    ocInputBuscar.addEventListener('input', function() {
        clearTimeout(ocDebounceTimer);
        ocDebounceTimer = setTimeout(() => { ocCurrentBuscar = this.value; ocBuscar(1); }, 400);
    });
}

// ── Ordenamiento (motor global: persiste __ordenCol__/__ordenDir__) ────────────
window.CMG_initSort('ordenes-compra', (col, dir) => {
    ocCurrentSort = col;
    ocCurrentDir  = dir;
    ocBuscar(1);
}, { col: ocCurrentSort, dir: ocCurrentDir });

// ── Paginación ────────────────────────────────────────────────────────────────
window.ocCambiarPagina = function(page) { ocBuscar(page); };

// ── AJAX búsqueda ─────────────────────────────────────────────────────────────
async function ocBuscar(page = 1) {
    ocCurrentPage = page;
    const params = new URLSearchParams({
        b:    ocCurrentBuscar,
        page: page,
        sort: ocCurrentSort,
        dir:  ocCurrentDir,
    });
    // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
    // carga, también al paginar y ordenar, que llaman a esta función directo.
    const tbodyCarga = document.getElementById('tbodyOrdenesCompra');
    if (tbodyCarga) tbodyCarga.classList.add('fm-cargando-target');
    try {
        const resp = await fetch(`${OC_URL_BASE}/searchAjax?${params}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await resp.json();
        if (!data.ok) return;
        document.getElementById('tbodyOrdenesCompra').innerHTML = data.rows;
        document.getElementById('paginationContainer').innerHTML = data.pagination;
        document.getElementById('paginationInfo').textContent     = data.info;
        document.getElementById('btnExportPdf').href   = data.pdf_url;
        document.getElementById('btnExportExcel').href = data.excel_url;
    } catch (e) { console.error(e); }
    finally { if (tbodyCarga) tbodyCarga.classList.remove('fm-cargando-target'); }
}

// ── Poblar select serie (un único select combinado cod_est-cod_punto) ──────────
function ocPopularPuntosSelect() {
    const sel = document.getElementById('oc_id_punto_emision');
    sel.innerHTML = '';
    OC_PUNTOS_EMISION.forEach(p => {
        const opt = document.createElement('option');
        opt.value          = p.id;
        opt.dataset.est    = p.id_establecimiento;
        opt.dataset.codEst = p.cod_establecimiento;
        opt.dataset.codPunto = p.codigo_punto;
        opt.textContent    = `${p.cod_establecimiento}-${p.codigo_punto}`;
        sel.appendChild(opt);
    });
}

// ── Sync serie: setea establecimiento y obtiene secuencial (solo en nuevo) ────
async function ocSyncSerie(idPunto) {
    if (!idPunto) return;
    const sel = document.getElementById('oc_id_punto_emision');
    const opt = sel.options[sel.selectedIndex];
    if (opt) {
        document.getElementById('oc_id_establecimiento').value = opt.dataset.est || '';
    }
    if (document.getElementById('oc_id').value) return; // edición: no sobreescribir secuencial
    try {
        const resp = await fetch(`${OC_URL_BASE}/getSiguienteSecuencial?id_punto_emision=${idPunto}&fecha=${encodeURIComponent(document.getElementById('oc_fecha_orden')?.value || '')}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await resp.json();
        if (data.ok) {
            document.getElementById('oc_secuencial').value = data.secuencial;
        }
    } catch(e) {}
}

// ── Parsear fecha a YYYY-MM-DD independientemente del formato recibido ────────
function ocParseDate(str) {
    if (!str) return '';
    if (/^\d{4}-\d{2}-\d{2}/.test(str)) return str.substring(0, 10);
    if (/^\d{2}-\d{2}-\d{4}/.test(str)) {
        const p = str.substring(0, 10).split('-');
        return `${p[2]}-${p[1]}-${p[0]}`;
    }
    return '';
}

// ── Solo lectura: orden ya enviada/aprobada/recibida (parcial o completa) ─────
const OC_AVISOS_BLOQUEO = {
    enviado:  'Esta orden ya fue <strong>enviada</strong> al proveedor y es de solo lectura. Puede aprobarla manualmente, o esperar a que el proveedor la apruebe desde el correo.',
    aprobado: 'Esta orden ya fue <strong>aprobada</strong> y es de solo lectura.',
    parcial:  'Esta orden está <strong>recibida parcialmente</strong> (el proveedor todavía debe entregar parte del pedido) y es de solo lectura. Puede vincular más compras desde Compras, o cerrarla como recibida si el proveedor ya no va a entregar el resto.',
    recibido: 'Esta orden ya fue <strong>recibida</strong> (vinculada a una compra) y es de solo lectura. Para modificarla, desvincúlela primero desde la compra correspondiente.',
    anulado:  'Esta orden está <strong>anulada</strong> y es de solo lectura.',
    borrador: 'Esta orden ya fue <strong>enviada</strong> al proveedor y la regresaron a Borrador: sus ítems siguen de solo lectura. Para corregirla, duplíquela.',
};

// Estado guardado de la orden abierta y si ya salió alguna vez al proveedor (fecha_envio).
// Sirven para revertir el selector si se cancela un cambio y para decidir el solo lectura.
window._OC_ESTADO_GUARDADO = 'borrador';
window._OC_YA_ENVIADA      = false;

// Eliminar solo aplica a Borrador; Anular solo a Enviado/Aprobado (sin entregas reales
// todavía); Duplicar a partir de Enviado/Aprobado/Parcial (para corregir y reenviar).
// Recibido hay que desvincularlo primero desde la compra; Anulado ya no tiene acciones.
window.ocActualizarBotonesAccion = function(estado) {
    document.getElementById('oc_btn_eliminar')?.classList.toggle('d-none', estado !== 'borrador');
    document.getElementById('oc_btn_anular')?.classList.toggle('d-none', !['enviado', 'aprobado'].includes(estado));
    const duplicable = ['enviado', 'aprobado', 'parcial'].includes(estado) || (estado === 'borrador' && window._OC_YA_ENVIADA);
    document.getElementById('oc_btn_duplicar')?.classList.toggle('d-none', !duplicable);
    if (estado === 'borrador' && window._OC_YA_ENVIADA) {
        document.getElementById('oc_btn_eliminar')?.classList.add('d-none');
    }
};

window.ocLimpiarSoloLectura = function() {
    const modal = document.getElementById('modalOrdenCompra');
    if (!modal) return;
    modal.querySelectorAll('.oc-lock-off').forEach(el => {
        el.disabled = false;
        el.classList.remove('oc-lock-off');
    });
    document.getElementById('oc-bloqueo-aviso')?.classList.add('d-none');
    document.getElementById('oc_btn_guardar')?.classList.remove('d-none');
    document.getElementById('oc_btn_aprobar')?.classList.add('d-none');
    document.getElementById('oc_btn_anular')?.classList.add('d-none');
    document.getElementById('oc_btn_duplicar')?.classList.add('d-none');
};

window.ocAplicarSoloLectura = function(estado) {
    const modal = document.getElementById('modalOrdenCompra');
    if (!modal) return;

    const aviso = document.getElementById('oc-bloqueo-aviso-texto');
    if (aviso) aviso.innerHTML = OC_AVISOS_BLOQUEO[estado] || 'Esta orden es de solo lectura.';
    document.getElementById('oc-bloqueo-aviso')?.classList.remove('d-none');
    document.getElementById('oc_btn_guardar')?.classList.add('d-none');
    document.getElementById('oc_btn_aprobar')?.classList.toggle('d-none', estado !== 'enviado');
    ocActualizarBotonesAccion(estado);

    const bloquear = el => {
        if (el.disabled) return;
        el.disabled = true;
        el.classList.add('oc-lock-off');
    };
    // El selector de Estado queda activo: en solo lectura cambia el estado al instante.
    modal.querySelectorAll('.modal-body input, .modal-body select, .modal-body textarea').forEach(el => {
        if (el.id !== 'oc_estado') bloquear(el);
    });
    modal.querySelectorAll('.modal-body button').forEach(btn => {
        if (['ocPdf', 'ocExcel', 'ocEnviarCorreo', 'ocAprobarManual', 'ocAnular', 'ocDuplicar'].some(fn => (btn.getAttribute('onclick') || '').includes(fn))) return;
        bloquear(btn);
    });
};

// ── Abrir modal crear ─────────────────────────────────────────────────────────
window.ocAbrirCrear = function() {
    ocLimpiarSoloLectura();
    document.getElementById('oc_id').value = '';
    document.getElementById('oc_titulo_modal').textContent = 'Nueva Orden de Compra';
    document.getElementById('oc_fecha_orden').value = CMG_fechaLocal();
    document.getElementById('oc_fecha_recepcion').value = '';
    document.getElementById('oc_solicitado_por').value  = '';
    document.getElementById('oc_observaciones').value   = '';
    document.getElementById('oc_estado').value           = 'borrador';
    window._OC_ESTADO_GUARDADO = 'borrador';
    window._OC_YA_ENVIADA      = false;
    document.getElementById('oc_proveedor_id').value    = '';
    document.getElementById('oc_proveedor_texto').value = '';
    window._OC_PROVEEDOR_EMAIL = '';

    ocPopularPuntosSelect();
    const sel = document.getElementById('oc_id_punto_emision');
    if (sel.options.length > 0) {
        sel.selectedIndex = 0;
        ocSyncSerie(sel.value);
    } else {
        document.getElementById('oc_id_establecimiento').value = '';
        document.getElementById('oc_secuencial').value = '';
    }

    ocLimpiarDetalle();
    ocAgregarFilaDetalle();
    const btnElim = document.getElementById('oc_btn_eliminar');
    if (btnElim) btnElim.classList.add('d-none');

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalOrdenCompra')).show();
};

// ── Abrir modal editar ────────────────────────────────────────────────────────
window.ocAbrirEditar = function(tr) {
    const d = JSON.parse(tr.dataset.row);
    ocLimpiarSoloLectura();

    document.getElementById('oc_id').value = d.id ?? '';
    document.getElementById('oc_titulo_modal').textContent = `Editar Orden de Compra #${d.numero_orden || ''}`;
    document.getElementById('oc_fecha_orden').value     = ocParseDate(d.fecha_orden ?? '');
    document.getElementById('oc_fecha_recepcion').value = ocParseDate(d.fecha_recepcion ?? '');
    document.getElementById('oc_solicitado_por').value  = d.solicitado_por ?? '';
    document.getElementById('oc_observaciones').value   = d.observaciones ?? '';
    document.getElementById('oc_estado').value          = d.estado ?? 'borrador';
    window._OC_ESTADO_GUARDADO = d.estado ?? 'borrador';
    window._OC_YA_ENVIADA      = !!d.fecha_envio;
    document.getElementById('oc_proveedor_id').value    = d.id_proveedor ?? '';
    document.getElementById('oc_proveedor_texto').value = d.proveedor_nombre ?? '';
    window._OC_PROVEEDOR_EMAIL = d.proveedor_email ?? '';

    ocPopularPuntosSelect();
    const sel = document.getElementById('oc_id_punto_emision');
    if (d.id_punto_emision) {
        // La lista solo trae puntos ACTIVOS con secuencial de "Órdenes de compra". Si la
        // orden se emitió en un punto que luego se inactivó, se agrega su serie solo para
        // ESTE documento: sin ella el select quedaba vacío y la orden no se podía guardar.
        if (![...sel.options].some(o => o.value === String(d.id_punto_emision))) {
            const opt = document.createElement('option');
            opt.value       = d.id_punto_emision;
            opt.dataset.est = d.id_establecimiento ?? '';
            opt.textContent = `${d.establecimiento ?? ''}-${d.punto_emision ?? ''}`;
            sel.appendChild(opt);
        }
        sel.value = d.id_punto_emision;
        const opt = sel.options[sel.selectedIndex];
        if (opt) document.getElementById('oc_id_establecimiento').value = opt.dataset.est || '';
    }
    document.getElementById('oc_secuencial').value = d.secuencial ?? '';

    const soloLectura = ['enviado', 'aprobado', 'parcial', 'recibido', 'anulado'].includes(d.estado ?? '') || window._OC_YA_ENVIADA;
    if (soloLectura) {
        ocAplicarSoloLectura(d.estado);
    } else {
        ocActualizarBotonesAccion(d.estado ?? 'borrador');
    }

    ocLimpiarDetalle();
    fetch(`${OC_URL_BASE}/getDetalle?id=${d.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok && res.detalle) res.detalle.forEach(item => ocAgregarFilaDetalle(item));
        // Las filas del detalle se crean después de la respuesta AJAX: hay que
        // volver a aplicar el bloqueo para alcanzar también esos inputs nuevos.
        if (soloLectura) ocAplicarSoloLectura(d.estado);
    })
    .catch(() => {})
    .finally(() => {
        document.getElementById('oc-modal-loader')?.classList.add('d-none');
    });

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalOrdenCompra')).show();
    document.getElementById('oc-modal-loader')?.classList.remove('d-none');
};

document.getElementById('oc_id_punto_emision')?.addEventListener('change', function() {
    ocSyncSerie(this.value);
});

// ── Cambio manual de estado (selector Estado) ────────────────────────────────
// Orden nueva o Borrador editable: el estado elegido se guarda con el botón Guardar.
// Orden de solo lectura (ya enviada/aprobada/recibida/anulada): se cambia al instante,
// sin tocar los ítems, con confirmación previa.
let ocCambiandoEstado = false;
document.getElementById('oc_estado')?.addEventListener('change', async function() {
    const id     = document.getElementById('oc_id').value;
    const editable = !document.getElementById('oc_btn_guardar')?.classList.contains('d-none');
    if (!id || editable) return;

    const sel      = this;
    const nuevo    = sel.value;
    const anterior = window._OC_ESTADO_GUARDADO;
    if (nuevo === anterior) return;
    if (ocCambiandoEstado) { sel.value = anterior; return; }
    ocCambiandoEstado = true;
    sel.disabled = true;

    const modal    = document.getElementById('modalOrdenCompra');
    const etiqueta = sel.options[sel.selectedIndex]?.text || nuevo;
    const aviso    = ['parcial', 'recibido'].includes(nuevo)
        ? '<br><small class="text-muted">Este estado normalmente lo pone el sistema al vincular la orden con una compra.</small>'
        : (nuevo === 'borrador' ? '<br><small class="text-muted">Los ítems de una orden ya enviada siguen sin poder editarse.</small>' : '');

    try {
        const confirm = await Swal.fire({
            icon: 'question',
            title: '¿Cambiar el estado?',
            html: `La orden pasará a <strong>${ocEscHtml(etiqueta)}</strong>.${aviso}`,
            showCancelButton: true,
            confirmButtonText: 'Sí, cambiar',
            cancelButtonText: 'Cancelar',
            target: modal,
        });
        if (!confirm.isConfirmed) { sel.value = anterior; return; }

        const fd = new FormData();
        fd.append('id', id);
        fd.append('estado', nuevo);
        const res  = await fetch(`${OC_URL_BASE}/cambiarEstadoAjax`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await res.json();
        if (!data.ok) {
            sel.value = anterior;
            Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje || 'No se pudo cambiar el estado.', target: modal });
            return;
        }

        window._OC_ESTADO_GUARDADO = nuevo;
        if (!['borrador', 'anulado'].includes(nuevo)) window._OC_YA_ENVIADA = true;
        ocLimpiarSoloLectura();
        ocAplicarSoloLectura(nuevo);
        ocBuscar(ocCurrentPage);
        Swal.fire({ icon: 'success', title: 'Estado actualizado', text: data.mensaje, timer: 1600, showConfirmButton: false, target: modal });
    } catch (e) {
        sel.value = anterior;
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de comunicación con el servidor.', target: modal });
    } finally {
        sel.disabled = false;
        ocCambiandoEstado = false;
    }
});

// ── Guardar ───────────────────────────────────────────────────────────────────
document.getElementById('formOrdenCompra')?.addEventListener('submit', async function(e) {
    e.preventDefault();

    const id    = document.getElementById('oc_id').value;
    const items = ocObtenerItems();

    if (!document.getElementById('oc_proveedor_id').value) {
        Swal.fire({ icon: 'warning', title: 'Proveedor requerido', text: 'Debe seleccionar un proveedor.', confirmButtonColor: '#0d6efd' });
        return;
    }
    if (!document.getElementById('oc_id_punto_emision').options.length) {
        Swal.fire({ icon: 'warning', title: 'Sin serie disponible', html: 'No hay una serie (punto de emisión) <strong>activa</strong> con secuencial de "Órdenes de compra".<br>Configúrela en <strong>Empresa → Puntos de emisión</strong>.', confirmButtonColor: '#0d6efd' });
        return;
    }
    if (!document.getElementById('oc_id_establecimiento').value) {
        Swal.fire({ icon: 'warning', title: 'Establecimiento requerido', text: 'Debe seleccionar un establecimiento.', confirmButtonColor: '#0d6efd' });
        return;
    }
    if (!document.getElementById('oc_id_punto_emision').value) {
        Swal.fire({ icon: 'warning', title: 'Punto de emisión requerido', text: 'Debe seleccionar un punto de emisión.', confirmButtonColor: '#0d6efd' });
        return;
    }
    if (items.length === 0) {
        Swal.fire({ icon: 'warning', title: 'Sin ítems', text: 'Debe agregar al menos un ítem al detalle.', confirmButtonColor: '#0d6efd' });
        return;
    }

    const url    = id ? `${OC_URL_BASE}/update` : `${OC_URL_BASE}/store`;
    const fd     = new FormData(this);
    fd.set('id_proveedor', document.getElementById('oc_proveedor_id').value);
    fd.set('items', JSON.stringify(items));
    if (id) fd.set('id', id);

    const btn = document.getElementById('oc_btn_guardar');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';

    try {
        const resp = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (data.ok) {
            bootstrap.Modal.getInstance(document.getElementById('modalOrdenCompra'))?.hide();
            Swal.fire({ icon: 'success', title: 'Guardado', text: data.msg, timer: 1800, showConfirmButton: false });
            ocBuscar(ocCurrentPage);
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.error ?? 'Error al guardar.', confirmButtonColor: '#0d6efd' });
        }
    } catch(err) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de comunicación con el servidor.', confirmButtonColor: '#0d6efd' });
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check2-circle"></i> Guardar';
    }
});

// ── Eliminar ──────────────────────────────────────────────────────────────────
window.ocEliminar = async function() {
    const id = document.getElementById('oc_id').value;
    if (!id) return;

    const confirm = await Swal.fire({
        icon: 'warning',
        title: '¿Eliminar orden?',
        text: 'Esta acción no se puede deshacer.',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
    });
    if (!confirm.isConfirmed) return;

    try {
        const fd = new FormData();
        fd.append('id_eliminar', id);
        const resp = await fetch(`${OC_URL_BASE}/delete`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (data.ok) {
            bootstrap.Modal.getInstance(document.getElementById('modalOrdenCompra'))?.hide();
            Swal.fire({ icon: 'success', title: 'Eliminado', text: data.msg, timer: 1800, showConfirmButton: false });
            ocBuscar(ocCurrentPage);
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.error, confirmButtonColor: '#0d6efd' });
        }
    } catch(e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de comunicación.', confirmButtonColor: '#0d6efd' });
    }
};

window.ocAnular = async function() {
    const id = document.getElementById('oc_id').value;
    if (!id) return;

    const confirm = await Swal.fire({
        icon: 'warning',
        title: '¿Anular esta orden de compra?',
        text: 'Ya no se podrá vincular con ninguna compra. Esta acción no se puede deshacer.',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sí, anular',
        cancelButtonText: 'Cancelar',
        target: document.getElementById('modalOrdenCompra'),
    });
    if (!confirm.isConfirmed) return;

    try {
        const fd = new FormData();
        fd.append('id', id);
        const resp = await fetch(`${OC_URL_BASE}/anularAjax`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (data.ok) {
            document.getElementById('oc_estado').value = 'anulado';
            bootstrap.Modal.getInstance(document.getElementById('modalOrdenCompra'))?.hide();
            Swal.fire({ icon: 'success', title: 'Anulada', text: data.mensaje || 'Orden de compra anulada.', timer: 1800, showConfirmButton: false });
            ocBuscar(ocCurrentPage);
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje || 'No se pudo anular la orden.', confirmButtonColor: '#0d6efd' });
        }
    } catch(e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de comunicación.', confirmButtonColor: '#0d6efd' });
    }
};

window.ocDuplicar = async function() {
    const id = document.getElementById('oc_id').value;
    if (!id) return;
    const estado = document.getElementById('oc_estado').value;
    const modal = document.getElementById('modalOrdenCompra');

    let anular = false;
    if (estado === 'parcial') {
        const confirm = await Swal.fire({
            icon: 'question',
            title: '¿Duplicar esta orden?',
            text: 'Se creará una nueva orden en Borrador con las cantidades que aún faltan por recibir, para que la pueda editar y volver a enviar.',
            showCancelButton: true,
            confirmButtonText: 'Sí, duplicar',
            cancelButtonText: 'Cancelar',
            target: modal,
        });
        if (!confirm.isConfirmed) return;
    } else if (estado === 'borrador') {
        // Borrador que ya salió al proveedor (sus ítems están bloqueados): se duplica sin anularla.
        const confirm = await Swal.fire({
            icon: 'question',
            title: '¿Duplicar esta orden?',
            text: 'Se creará una nueva orden en Borrador con los mismos ítems, para que la pueda editar y volver a enviar.',
            showCancelButton: true,
            confirmButtonText: 'Sí, duplicar',
            cancelButtonText: 'Cancelar',
            target: modal,
        });
        if (!confirm.isConfirmed) return;
    } else {
        const confirm = await Swal.fire({
            icon: 'question',
            title: '¿Duplicar esta orden?',
            html: 'Se creará una nueva orden en Borrador con los mismos ítems, para que la pueda editar y volver a enviar.' +
                  '<div class="form-check text-start mt-3">' +
                  '<input type="checkbox" class="form-check-input" id="oc-dup-anular" checked>' +
                  '<label class="form-check-label" for="oc-dup-anular">Anular esta orden al duplicarla</label>' +
                  '</div>',
            showCancelButton: true,
            confirmButtonText: 'Sí, duplicar',
            cancelButtonText: 'Cancelar',
            target: modal,
            preConfirm: () => document.getElementById('oc-dup-anular')?.checked ?? false,
        });
        if (!confirm.isConfirmed) return;
        anular = confirm.value;
    }

    try {
        const fd = new FormData();
        fd.append('id', id);
        if (anular) fd.append('anular_original', '1');
        const resp = await fetch(`${OC_URL_BASE}/duplicarAjax`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const data = await resp.json();
        if (data.ok) {
            bootstrap.Modal.getInstance(modal)?.hide();
            Swal.fire({ icon: 'success', title: 'Duplicada', text: data.mensaje || 'Se creó una nueva orden en Borrador.', timer: 2200, showConfirmButton: false });
            ocBuscar(ocCurrentPage);
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.mensaje || 'No se pudo duplicar la orden.', confirmButtonColor: '#0d6efd' });
        }
    } catch(e) {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de comunicación.', confirmButtonColor: '#0d6efd' });
    }
};

// ── Búsqueda de proveedor ─────────────────────────────────────────────────────
let ocProvDebounce = null;
document.getElementById('oc_proveedor_texto')?.addEventListener('input', function() {
    clearTimeout(ocProvDebounce);
    const q = this.value.trim();
    if (!q) {
        document.getElementById('oc_proveedor_id').value = '';
        document.getElementById('oc_lista_proveedores').classList.add('d-none');
        return;
    }
    ocProvDebounce = setTimeout(() => ocBuscarProveedores(q), 350);
});

async function ocBuscarProveedores(q) {
    try {
        const resp = await fetch(`${OC_URL_BASE}/getProveedoresAjax?q=${encodeURIComponent(q)}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await resp.json();
        const lista = document.getElementById('oc_lista_proveedores');
        lista.innerHTML = '';
        if (data.ok && data.data.length > 0) {
            data.data.forEach(p => {
                const a = document.createElement('a');
                a.href = '#';
                a.className = 'list-group-item list-group-item-action py-1 px-2 small';
                a.textContent = p.razon_social + ' - ' + p.identificacion;
                a.addEventListener('click', function(e) {
                    e.preventDefault();
                    document.getElementById('oc_proveedor_id').value    = p.id;
                    document.getElementById('oc_proveedor_texto').value = p.razon_social;
                    window._OC_PROVEEDOR_EMAIL = p.email ?? '';
                    lista.classList.add('d-none');
                });
                lista.appendChild(a);
            });
            lista.classList.remove('d-none');
        } else {
            lista.classList.add('d-none');
        }
    } catch(e) {}
}

document.addEventListener('click', function(e) {
    const lista = document.getElementById('oc_lista_proveedores');
    if (lista && !lista.contains(e.target) && e.target.id !== 'oc_proveedor_texto') {
        lista.classList.add('d-none');
    }
});
    // Cambiar la fecha del documento puede cambiar su número: con numeración por fecha
    // de emisión (Empresa → Secuenciales), cada periodo lleva su propio correlativo.
    // Se vuelve a pedir la vista previa disparando el 'change' del selector de serie.
    (function _recalcularSecuencialPorFecha() {
        const enganchar = () => {
            const inputFecha = document.getElementById('oc_fecha_orden');
            const selSerie   = document.getElementById('oc_id_punto_emision');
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
