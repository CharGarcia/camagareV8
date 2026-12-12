<?php
/** @var array $perm */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var int $perPage */
/** @var string $buscar */
/** @var string $ordenCol */
/** @var string $ordenDir */
/** @var string $rutaModulo */
/** @var array $empresa */
/** @var array $establecimientos */
/** @var array $puntos */
/** @var array $vistaConfig */

$base    = BASE_URL;
$urlBase = $base . '/' . $rutaModulo;
$from    = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to      = $total > 0 ? min($page * $perPage, $total) : 0;
?>
<style>
.gr-row { cursor: pointer; }
.gr-row:hover { background-color: rgba(0,0,0,.04); }
.gr-scroll { max-height: calc(100dvh - 230px); overflow-y: auto; }
.gr-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
.gr-sortable-header { cursor: pointer; user-select: none; white-space: nowrap; }
.modal-gr .modal-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; padding: 0.75rem 1rem; }
.modal-gr .modal-body { padding: 0 !important; }
.modal-gr label { font-size: 0.85rem; font-weight: 600; color: #495057; margin-bottom: 3px !important; }
.table-detalle th { font-size: 0.7rem !important; text-transform: uppercase; background: #f8f9fa; padding: 4px 8px !important; }
.table-detalle td { padding: 0 !important; vertical-align: middle; }
.input-detalle { border: none; background: transparent; font-size: 0.82rem; padding: 2px 8px; height: 28px; width: 100%; }
.input-detalle:focus { background: #fff; box-shadow: inset 0 0 0 1px #0d6efd; outline: none; }
.row-detalle:hover { background: rgba(13,110,253,.03); }
.remove-row-gr { color: #dc3545; opacity: 0; transition: opacity .2s; }
.row-detalle:hover .remove-row-gr { opacity: 1; }
.dropdown-gr { z-index: 2000 !important; }
.hover-bg-light:hover { background-color: #f8f9fa; }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>
<?= \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfig ?? []) ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-truck me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirModalGR()">
            <i class="bi bi-plus-lg"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // "Filtros" que abre un modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de GuiaRemisionRepository::getListado().
            $opcionesSerie         = array_map(fn($s) => ['v' => $s['establecimiento'] . '-' . $s['punto_emision'], 'l' => $s['establecimiento'] . '-' . $s['punto_emision']], $seriesFiltro ?? []);
            $opcionesUsuario       = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $usuariosFiltro ?? []);
            $opcionesTransportista = array_map(fn($t) => ['v' => (string) $t['id'], 'l' => $t['nombre']], $transportistasFiltro ?? []);
            // Dos pestañas: "Guía" (filtros por campo de la cabecera) y "Detalles" (solo la
            // búsqueda libre dentro de las guías, ver `busquedaDetalle` abajo).
            $tG = 'Guía';
            // Orden pensado en filas de 12 columnas:
            //   Documento:          [Fecha de emisión 6][Estado 3][Correo 3]
            //                       [Serie 3][Nº guía 3][Secuencial 2][Usuario que registró 4]
            //                       [Fecha de autorización 6][Clave de acceso 6]
            //   Traslado:           [Inicio del transporte 6][Fin del transporte 6]
            //                       [Transportista 4][Placa 4][Motivo 4]
            //                       [Dirección de partida 4][Dirección de destino 4][Ruta 4]
            //   Documento sustento: [Nº documento 6][Fecha del documento 6]
            //   Destinatario:       [Destinatario 6][RUC 6]
            $filtrosGuias = [
                // ── Documento ──
                ['tab' => $tG, 'key' => 'fecha',      'label' => 'Fecha de emisión', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6, 'atajos' => true],
                ['tab' => $tG, 'key' => 'estado',     'label' => 'Estado SRI',           'icon' => 'bi-flag',           'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'borrador',   'l' => 'Borrador'],
                    ['v' => 'autorizado', 'l' => 'Autorizado'],
                    ['v' => 'anulado',    'l' => 'Anulado'],
                ]],
                // Aviso "Documentos con novedad del SRI" del navbar: último envío devuelto / no autorizado / con error.
                ['tab' => $tG, 'key' => 'sri',        'label' => 'Novedad SRI',      'icon' => 'bi-exclamation-octagon', 'type' => 'select', 'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'novedad', 'l' => 'Devuelto / no autorizado / con error'],
                ]],
                ['tab' => $tG, 'key' => 'correo',     'label' => 'Correo',           'icon' => 'bi-envelope',       'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => [
                    ['v' => 'enviado',   'l' => 'Enviado'],
                    ['v' => 'pendiente', 'l' => 'Pendiente'],
                ]],
                ['tab' => $tG, 'key' => 'serie',      'label' => 'Serie',            'icon' => 'bi-upc-scan',       'type' => 'select',     'grupo' => 'Documento', 'col' => 3, 'options' => $opcionesSerie],
                ['tab' => $tG, 'key' => 'numero',     'label' => 'Nº guía',          'icon' => 'bi-hash',           'type' => 'text',       'grupo' => 'Documento', 'col' => 3, 'placeholder' => '001-001-000000123'],
                ['tab' => $tG, 'key' => 'secuencial', 'label' => 'Secuencial',       'icon' => 'bi-123',            'type' => 'text',       'grupo' => 'Documento', 'col' => 2, 'placeholder' => 'Sin ceros'],
                ['tab' => $tG, 'key' => 'id_usuario', 'label' => 'Usuario que registró', 'icon' => 'bi-person-gear', 'type' => 'select',  'grupo' => 'Documento', 'col' => 4, 'options' => $opcionesUsuario],
                ['tab' => $tG, 'key' => 'fecha_autorizacion', 'label' => 'Fecha de autorización', 'icon' => 'bi-patch-check', 'type' => 'date_range', 'grupo' => 'Documento', 'col' => 6],
                ['tab' => $tG, 'key' => 'clave',      'label' => 'Clave de acceso',  'icon' => 'bi-key',            'type' => 'text',       'grupo' => 'Documento', 'col' => 6],
                // ── Traslado ──
                ['tab' => $tG, 'key' => 'fecha_inicio',     'label' => 'Inicio del transporte', 'icon' => 'bi-calendar-check', 'type' => 'date_range', 'grupo' => 'Traslado', 'col' => 6],
                ['tab' => $tG, 'key' => 'fecha_fin',        'label' => 'Fin del transporte',    'icon' => 'bi-calendar-x',     'type' => 'date_range', 'grupo' => 'Traslado', 'col' => 6],
                ['tab' => $tG, 'key' => 'id_transportista', 'label' => 'Transportista',         'icon' => 'bi-person-badge',   'type' => 'select',     'grupo' => 'Traslado', 'col' => 4, 'options' => $opcionesTransportista],
                ['tab' => $tG, 'key' => 'placa',            'label' => 'Placa',                 'icon' => 'bi-truck',          'type' => 'text',       'grupo' => 'Traslado', 'col' => 4],
                ['tab' => $tG, 'key' => 'motivo',           'label' => 'Motivo',                'icon' => 'bi-chat-left-text', 'type' => 'text',       'grupo' => 'Traslado', 'col' => 4],
                ['tab' => $tG, 'key' => 'partida',          'label' => 'Dirección de partida',  'icon' => 'bi-geo',            'type' => 'text',       'grupo' => 'Traslado', 'col' => 4],
                ['tab' => $tG, 'key' => 'destino',          'label' => 'Dirección de destino',  'icon' => 'bi-geo-alt',        'type' => 'text',       'grupo' => 'Traslado', 'col' => 4],
                ['tab' => $tG, 'key' => 'ruta',             'label' => 'Ruta',                  'icon' => 'bi-signpost',       'type' => 'text',       'grupo' => 'Traslado', 'col' => 4],
                // ── Documento sustento ──
                ['tab' => $tG, 'key' => 'doc_sustento',   'label' => 'Nº documento sustento', 'icon' => 'bi-receipt',  'type' => 'text',       'grupo' => 'Documento sustento', 'col' => 6, 'placeholder' => '001-001-000000123'],
                ['tab' => $tG, 'key' => 'fecha_sustento', 'label' => 'Fecha del documento',   'icon' => 'bi-calendar', 'type' => 'date_range', 'grupo' => 'Documento sustento', 'col' => 6],
                // ── Destinatario ──
                ['tab' => $tG, 'key' => 'cliente', 'label' => 'Destinatario', 'icon' => 'bi-person',    'type' => 'text', 'grupo' => 'Destinatario', 'col' => 6],
                ['tab' => $tG, 'key' => 'ruc',     'label' => 'RUC / Cédula', 'icon' => 'bi-card-text', 'type' => 'text', 'grupo' => 'Destinatario', 'col' => 6],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorGR"></div>
            <input type="hidden" id="buscarGuia" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/guias_remision') ?>,
                        containerId: 'fmBuscadorGR',
                        hiddenInputId: 'buscarGuia',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de guías de remisión',
                        inputWidth: 420,
                        extraId: 'fmExtraGR',   // columnas + PDF + Excel, pegados al final del grupo
                        // Pestaña "Búsqueda por detalle": búsqueda libre dentro de las guías (productos transportados
                        // e información adicional). Cada coincidencia dice a qué guía pertenece.
                        busquedaDetalle: {
                            tab: 'Búsqueda por detalle',
                            url: `<?= BASE_URL ?>/<?= $rutaModulo ?>/buscarDetallesAjax`,
                            label: 'Buscar libremente dentro de las guías',
                            placeholder: 'Producto, código, descripción, cantidad, información adicional...',
                            columns: [
                                { key: 'origen',        label: 'Tipo' },
                                { key: 'tipo',          label: 'Código / Campo' },
                                { key: 'descripcion',   label: 'Descripción' },
                                { key: 'cantidad',      label: 'Cant.', align: 'end' },
                                { key: 'numero',        label: 'Guía', class: 'font-monospace fw-semibold' },
                                { key: 'fecha',         label: 'Fecha' },
                                { key: 'cliente',       label: 'Destinatario' },
                                { key: 'transportista', label: 'Transportista' },
                                { key: 'estado',        label: 'Estado SRI' },
                            ],
                            onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero }),
                            onOpen: (row, fm) => {
                                fm.hide();
                                setTimeout(() => window.GR_abrirEditar({ id: row.id_guia }), 350);
                            },
                        },
                        fields: <?= json_encode($filtrosGuias, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#gr-tbody',   // se atenúa mientras se busca
                        onApply: () => GR_buscar(),
                    }).init();
                });
            </script>
            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraGR" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'numero'                  => 'Número',
                    'fecha_emision'           => 'Emisión',
                    'cliente_nombre'          => 'Destinatario',
                    'cliente_ruc'             => 'RUC/Cédula',
                    'transportista_nombre'    => 'Transportista',
                    'placa'                   => 'Placa',
                    'motivo_traslado'         => 'Motivo',
                    'fecha_inicio_transporte' => 'F. Inicio',
                    'usuario_nombre'          => 'Usuario',
                    'estado'                  => 'Estado SRI',
                    'estado_correo'           => 'Correo',
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>
                <a id="gr-pdf-btn"
                   href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="gr-excel-btn"
                   href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                   class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span id="gr-info" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="gr-paginacion" class="btn-group btn-group-sm">
                <?php if ($page <= 1): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-left"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="GR_cambiarPagina(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></button>
                <?php endif; ?>
                <?php if ($page >= $totalPages): ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-right"></i></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" onclick="GR_cambiarPagina(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="gr-scroll w-100">
            <table class="table table-hover table-sm mb-0" style="table-layout:fixed;min-width:900px">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 gr-sortable-header" data-sort="numero" data-col="numero">
                            Número <i class="bi <?= $ordenCol === 'numero' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="fecha_emision" data-col="fecha_emision">
                            Emisión <i class="bi <?= $ordenCol === 'fecha_emision' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="cliente_nombre" data-col="cliente_nombre">
                            Destinatario <i class="bi <?= $ordenCol === 'cliente_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="cliente_ruc" data-col="cliente_ruc">
                            RUC/Cédula <i class="bi <?= $ordenCol === 'cliente_ruc' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="transportista_nombre" data-col="transportista_nombre">
                            Transportista <i class="bi <?= $ordenCol === 'transportista_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="placa" data-col="placa">
                            Placa <i class="bi <?= $ordenCol === 'placa' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="motivo_traslado" data-col="motivo_traslado">
                            Motivo <i class="bi <?= $ordenCol === 'motivo_traslado' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="fecha_inicio_transporte" data-col="fecha_inicio_transporte">
                            F. Inicio <i class="bi <?= $ordenCol === 'fecha_inicio_transporte' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="gr-sortable-header" data-sort="usuario_nombre" data-col="usuario_nombre">
                            Usuario <i class="bi <?= $ordenCol === 'usuario_nombre' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="text-center gr-sortable-header" data-sort="estado" data-col="estado">
                            Estado SRI <i class="bi <?= $ordenCol === 'estado' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                        <th class="text-center pe-3 gr-sortable-header" data-sort="estado_correo" data-col="estado_correo">
                            Correo <i class="bi <?= $ordenCol === 'estado_correo' ? ($ordenDir === 'ASC' ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary') : 'bi-arrow-down-up small text-muted' ?> ms-1"></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="gr-tbody">
                <?php if (empty($rows)): ?>
                    <tr><td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-truck fs-3 d-block mb-2"></i>No se encontraron guías de remisión.</td></tr>
                <?php else: foreach ($rows as $r):
                    // estado:eliminada (solo superadmin): fila de restaurar en vez de la normal.
                    if (\App\Helpers\DocumentoEliminadoSri::esEliminado($r)) {
                        echo \App\Helpers\DocumentoEliminadoSri::fila($r, $urlBase . '/restaurarAjax', 11, (string) ($r['cliente_nombre'] ?? ''), null);
                        continue;
                    }
                    $rowData = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                    $numero  = ($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . ($r['secuencial'] ?? '');
                    $estado  = $r['estado'] ?? 'borrador';
                    $estadoClass = match($estado) {
                        'autorizado'              => 'bg-success bg-opacity-10 text-success border-success',
                        'anulado'                 => 'bg-danger bg-opacity-10 text-danger border-danger',
                        'no_autorizado','devuelta' => 'bg-warning bg-opacity-10 text-warning border-warning',
                        'borrador'                => 'bg-secondary bg-opacity-10 text-secondary border-secondary',
                        default                   => 'bg-primary bg-opacity-10 text-primary border-primary',
                    };
                    $estadoCorreo = $r['estado_correo'] ?: 'pendiente';
                    $correoClass  = $estadoCorreo === 'enviado'
                        ? 'bg-success bg-opacity-10 text-success border-success'
                        : 'bg-secondary bg-opacity-10 text-secondary border-secondary';
                ?>
                    <tr class="gr-row" role="button" tabindex="0" data-row='<?= $rowData ?>' onclick="abrirModalGR(this)">
                        <td class="ps-3" data-col="numero"><code class="text-secondary"><?= htmlspecialchars($numero) ?></code></td>
                        <td data-col="fecha_emision"><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                        <td class="fw-medium text-truncate" data-col="cliente_nombre" style="max-width:160px"><?= htmlspecialchars($r['cliente_nombre'] ?? '-') ?></td>
                        <td data-col="cliente_ruc"><small class="text-muted"><?= htmlspecialchars($r['cliente_ruc'] ?? '-') ?></small></td>
                        <td data-col="transportista_nombre" class="text-truncate" style="max-width:130px"><?= htmlspecialchars($r['transportista_nombre'] ?? '-') ?></td>
                        <td data-col="placa"><?= htmlspecialchars($r['placa'] ?? '-') ?></td>
                        <td data-col="motivo_traslado" class="text-truncate" style="max-width:130px"><?= htmlspecialchars($r['motivo_traslado'] ?? '-') ?></td>
                        <td data-col="fecha_inicio_transporte"><?= !empty($r['fecha_inicio_transporte']) ? date('d-m-Y', strtotime($r['fecha_inicio_transporte'])) : '-' ?></td>
                        <td data-col="usuario_nombre"><?= htmlspecialchars($r['usuario_nombre'] ?? '-') ?></td>
                        <td class="text-center" data-col="estado">
                            <span class="badge <?= $estadoClass ?> border border-opacity-25"><?= ucfirst(str_replace('_', ' ', $estado)) ?></span>
                        </td>
                        <td class="text-center pe-3" data-col="estado_correo">
                            <span class="badge <?= $correoClass ?> border border-opacity-25"><?= ucfirst($estadoCorreo) ?></span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'modal_gr.php'; ?>
<?php include __DIR__ . '/../transportistas/modal_transportista.php'; ?>
<?php
// Modal de cliente (botón "Registrar nuevo cliente" de la barra del modal de guía).
// modal_cliente.php resuelve solo sus permisos cuando $rutaModulo no es
// 'modulos/clientes'; se respalda/restaura $perm y $rutaModulo por si los pisa.
$grPermRespaldo = $perm;
$grRutaRespaldo = $rutaModulo;
include __DIR__ . '/../clientes/modal_cliente.php';
$perm       = $grPermRespaldo;
$rutaModulo = $grRutaRespaldo;
?>

<!-- ═══════════════════════════ JAVASCRIPT ═══════════════════════════ -->
<script src="<?= $base ?>/js/modulos/transportistas_modal.js?v=<?= asset_ver('/js/modulos/transportistas_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/clientes_modal.js?v=<?= asset_ver('/js/modulos/clientes_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/guias_remision_modal.js?v=<?= asset_ver('/js/modulos/guias_remision_modal.js') ?>"></script>
<script>
    const GR_urlBase   = '<?= $urlBase ?>';
    let GR_page        = <?= $page ?>;
    let GR_sort        = '<?= $ordenCol ?>';
    let GR_dir         = '<?= $ordenDir ?>';
    window.GR_establecimientos = <?= json_encode($establecimientos) ?>;
    window.GR_decimalesCantidad = <?= (int) ($empresa['decimales_cantidad'] ?? 2) ?>;
    // Restaurar guías eliminadas (aviso de números omitidos del modal): solo superadmin.
    window.GR_urlRestaurar  = GR_urlBase + '/restaurarAjax';
    window.GR_esSuperadmin  = <?= (int) ($_SESSION['nivel'] ?? 1) === 3 ? 'true' : 'false' ?>;

    // Fila de una guía eliminada restaurada (app.js): el listado se repinta por AJAX, sin recargar.
    document.addEventListener('documentoSriRestaurado', ev => {
        ev.preventDefault();
        GR_cargar(GR_page);
    });

    // Sortable headers
    document.querySelectorAll('.gr-sortable-header').forEach(th => {
        th.addEventListener('click', function() {
            const col = this.dataset.sort;
            GR_dir = GR_sort === col ? (GR_dir === 'ASC' ? 'DESC' : 'ASC') : 'DESC';
            GR_sort = col;
            if (typeof window.guardarOrdenacionVista === 'function') {
                window.guardarOrdenacionVista('guias_remision', GR_sort, GR_dir);
            }
            GR_cargar(1);
        });
    });

    function abrirModalGR(el) {
        if (!el) {
            window.GR_abrirCrear();
            return;
        }
        window.GR_abrirEditar(el);
    }

    // Devuelven la promesa: FiltrosModal apaga su indicador de carga cuando termina.
    function GR_buscar() { return GR_cargar(1); }
    function GR_cambiarPagina(p) { return GR_cargar(p); }

    function GR_cargar(p) {
        GR_page = p;
        const q   = document.getElementById('buscarGuia').value;
        const url = GR_urlBase + '/search-ajax?b=' + encodeURIComponent(q) + '&page=' + p + '&sort=' + GR_sort + '&dir=' + GR_dir;
        // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
        // carga (también al paginar y ordenar, que llaman a esta función directo).
        const tbodyCarga = document.getElementById('gr-tbody');
        if (tbodyCarga) tbodyCarga.classList.add('fm-cargando-target');
        return fetch(url)
            .then(r => r.json())
            .then(d => {
                if (!d.ok) return;
                document.getElementById('gr-tbody').innerHTML      = d.rows;
                document.getElementById('gr-paginacion').innerHTML = d.pagination;
                document.getElementById('gr-info').textContent    = d.info;
                if (d.pdf_url)   document.getElementById('gr-pdf-btn').href   = d.pdf_url;
                if (d.excel_url) document.getElementById('gr-excel-btn').href = d.excel_url;
                document.querySelectorAll('#gr-tbody .gr-row').forEach(el => {
                    el.onclick = function() { abrirModalGR(this); };
                });
            })
            .catch(e => console.error('Error al buscar guías:', e))
            .finally(() => { if (tbodyCarga) tbodyCarga.classList.remove('fm-cargando-target'); });
    }

    document.addEventListener('click', e => {
        ['gr-dropdown-transportista','gr-dropdown-cliente','gr-dropdown-factura'].forEach(id => {
            const dd = document.getElementById(id);
            if (dd && !dd.contains(e.target)) dd.style.display = 'none';
        });
    });

    // Carga inicial
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('#gr-tbody .gr-row').forEach(el => {
            el.onclick = function() { abrirModalGR(this); };
        });
    });

    <?php if (!empty($prefill)): ?>
    /* ── Precarga desde otro módulo (Transferencias de Inventario) ──
       Abre el modal de una guía nueva con los productos, direcciones y motivo
       del documento de origen. El destinatario, transportista y placa los
       completa el usuario. */
    (function () {
        const PRE = <?= json_encode($prefill, JSON_HEX_TAG | JSON_HEX_APOS) ?>;

        function aplicarPrefill() {
            if (typeof window.GR_abrirCrear !== 'function') { setTimeout(aplicarPrefill, 200); return; }
            window.GR_abrirCrear();

            // Se aplica después de abrir para que no lo pise el restablecimiento
            // de un borrador guardado en el navegador.
            setTimeout(() => {
                const set = (id, valor) => { const e = document.getElementById(id); if (e && valor) e.value = valor; };
                set('gr-fecha-emision', PRE.fecha);
                set('gr-fecha-inicio',  PRE.fecha);
                set('gr-fecha-fin',     PRE.fecha);
                set('gr-motivo',        PRE.motivo);
                set('gr-partida',       PRE.direccion_partida);
                set('gr-destino',       PRE.direccion_destino);
                set('gr-cod-est-destino', PRE.cod_est_destino);

                const tbody = document.getElementById('gr-tbody-detalle');
                if (tbody) tbody.innerHTML = '';
                (PRE.items || []).forEach(it => window.GR_agregarLinea(it));
                if (typeof window.GR_actualizarNumeracion === 'function') window.GR_actualizarNumeracion();

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Guía precargada',
                        html: 'Datos tomados de la transferencia <strong>' + PRE.numero + '</strong>.<br>'
                            + 'Complete el destinatario, el transportista y la placa antes de guardar.',
                        confirmButtonColor: '#0d6efd',
                        target: document.getElementById('modalGuiaRemision') || document.body,
                    });
                }
            }, 400);
        }

        document.addEventListener('DOMContentLoaded', aplicarPrefill);
    })();
    <?php endif; ?>
</script>
