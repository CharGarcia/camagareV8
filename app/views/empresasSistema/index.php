<?php
/** @var string $titulo */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var string $buscar */
/** @var int $nivel */
$base = BASE_URL;
$rows = $rows ?? [];
$total = $total ?? 0;
$page = $page ?? 1;
$totalPages = $totalPages ?? 1;
$perPage = $perPage ?? 20;
$ordenCol = $ordenCol ?? 'nombre';
$ordenDir = $ordenDir ?? 'asc';
$buscar = $buscar ?? '';
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to = $total > 0 ? min($page * $perPage, $total) : 0;
$msg = $_SESSION['empresas_msg'] ?? null;
unset($_SESSION['empresas_msg']);
$urlBaseEmpresas = rtrim($base, '/') . '/config/empresas-sistema';
$rowsHtml = $rowsHtml ?? '';

function estadoPagoBadge($estado) {
    $estado = $estado ?? 'pendiente';
    $cls = match ($estado) {
        'pagado' => 'success',
        'vencido' => 'danger',
        default => 'warning',
    };
    $txt = match ($estado) {
        'pagado' => 'Pagado',
        'vencido' => 'Vencido',
        default => 'Pendiente',
    };
    return '<span class="badge bg-' . $cls . '">' . htmlspecialchars($txt) . '</span>';
}
?>
<style>
.empresas-sistema-header { flex-shrink: 0; }
.empresas-sistema-scroll { max-height: calc(100dvh - 240px); overflow-y: auto; }
.empresas-sistema-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
.empresa-row { cursor: pointer; }
.empresa-row:hover { background-color: rgba(0,0,0,.04); }
.usuarios-empresa-scroll { max-height: 280px; overflow-y: auto; }
.usuarios-empresa-scroll thead th { position: sticky; top: 0; z-index: 1; background: #fff; box-shadow: 0 1px 0 #dee2e6; }
.documentos-empresa-scroll { max-height: 280px; overflow-y: auto; }
.documentos-empresa-scroll thead th { position: sticky; top: 0; z-index: 1; background: #fff; box-shadow: 0 1px 0 #dee2e6; }
</style>
<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<div class="empresas-sistema-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-building"></i> <?= htmlspecialchars($titulo) ?></h5>
    <div class="d-flex gap-2">
        <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver</a>
        <?php if ($nivel >= 3): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalCrearEmpresa"><i class="bi bi-plus-lg"></i> Nueva</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($msg): ?>
<?php // Mensaje del servidor tras guardar/eliminar/asignar: ventana SweetAlert, no franja sobre la lista. ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var tipo  = <?= json_encode((string) ($msg[0] ?? 'info'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var texto = <?= json_encode((string) ($msg[1] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var icono  = { success: 'success', danger: 'error', warning: 'warning', info: 'info' }[tipo] || 'info';
    var titulo = { success: 'Listo', danger: 'Error', warning: 'Atención', info: 'Aviso' }[tipo] || 'Aviso';
    if (!window.Swal) { alert(texto); return; }
    Swal.fire(icono === 'success'
        ? { toast: true, position: 'top-end', icon: icono, title: titulo, text: texto, timer: 3000, timerProgressBar: true, showConfirmButton: false }
        : { icon: icono, title: titulo, text: texto });
});
</script>
<?php endif; ?>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <!-- Buscador y Exportación -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar (FiltrosModal), igual que Proveedores: texto libre sobre
            // las columnas del listado + botón embudo que abre el modal con todos los
            // filtros + chips de los activos. Las claves (key) deben existir en los mapas
            // de Empresa::getTodosParaListado().
            $opcFiltro = $opcionesFiltro ?? [];
            $opcionesProvincia = array_map(fn($p) => ['v' => (string) $p['codigo'], 'l' => (string) $p['nombre']], $opcFiltro['provincias'] ?? []);
            $opcionesCiudad    = array_map(fn($c) => ['v' => (string) $c['codigo'], 'l' => $c['nombre'] . (!empty($c['provincia']) ? ' (' . $c['provincia'] . ')' : '')], $opcFiltro['ciudades'] ?? []);
            $opcionesAdmin     = array_map(fn($a) => ['v' => (string) $a['id'], 'l' => (string) $a['nombre']], $opcFiltro['administradoras'] ?? []);
            $opcionesSiNo = fn(string $si, string $no) => [['v' => 'si', 'l' => $si], ['v' => 'no', 'l' => $no]];
            $tE = 'Empresa';
            // Filas de 12 columnas:
            //   Identificación: [Razón social 3][Nombre comercial 3][RUC 3][Establecimiento 3]
            //   Contacto:       [Correo 4][Teléfono 4][Dirección 4]
            //   Ubicación:      [Provincia 6][Ciudad 6]
            //   Situación:      [Estado 3][Documentos legales 3][Obligado a contabilidad 3][Cupo de usuarios 3]
            //   Cobro (nivel 3):[Estado de pago 4][Vigencia desde 4][Vigencia hasta 4][Valor de cobro 4][Administra suscripciones 4][Administradora 4]
            //   Registro:       [Fecha de registro 6][Operadora de transporte 6]
            $filtrosEmpresas = [
                // ── Identificación ──
                ['tab' => $tE, 'key' => 'nombre',          'label' => 'Razón social',    'icon' => 'bi-building',  'type' => 'text', 'grupo' => 'Identificación', 'col' => 3],
                ['tab' => $tE, 'key' => 'comercial',       'label' => 'Nombre comercial','icon' => 'bi-shop',      'type' => 'text', 'grupo' => 'Identificación', 'col' => 3],
                ['tab' => $tE, 'key' => 'ruc',             'label' => 'RUC',             'icon' => 'bi-card-text', 'type' => 'text', 'grupo' => 'Identificación', 'col' => 3],
                ['tab' => $tE, 'key' => 'establecimiento', 'label' => 'Establecimiento', 'icon' => 'bi-123',       'type' => 'text', 'grupo' => 'Identificación', 'col' => 3],
                // ── Contacto ──
                ['tab' => $tE, 'key' => 'email',     'label' => 'Correo',    'icon' => 'bi-envelope',  'type' => 'text', 'grupo' => 'Contacto', 'col' => 4],
                ['tab' => $tE, 'key' => 'telefono',  'label' => 'Teléfono',  'icon' => 'bi-telephone', 'type' => 'text', 'grupo' => 'Contacto', 'col' => 4],
                ['tab' => $tE, 'key' => 'direccion', 'label' => 'Dirección', 'icon' => 'bi-geo',       'type' => 'text', 'grupo' => 'Contacto', 'col' => 4],
                // ── Ubicación ──
                ['tab' => $tE, 'key' => 'cod_provincia', 'label' => 'Provincia', 'icon' => 'bi-map',     'type' => 'select', 'grupo' => 'Ubicación', 'col' => 6, 'options' => $opcionesProvincia],
                ['tab' => $tE, 'key' => 'cod_ciudad',    'label' => 'Ciudad',    'icon' => 'bi-geo-alt', 'type' => 'select', 'grupo' => 'Ubicación', 'col' => 6, 'options' => $opcionesCiudad],
                // ── Situación ──
                ['tab' => $tE, 'key' => 'estado',     'label' => 'Estado',             'icon' => 'bi-flag',            'type' => 'select', 'grupo' => 'Situación', 'col' => 3, 'options' => [
                    ['v' => '1', 'l' => 'Activa'],
                    ['v' => '0', 'l' => 'Inactiva'],
                ]],
                ['tab' => $tE, 'key' => 'documentos', 'label' => 'Documentos legales',  'icon' => 'bi-file-earmark-check', 'type' => 'select', 'grupo' => 'Situación', 'col' => 3, 'options' => [
                    ['v' => 'sin_enviar', 'l' => 'Sin enviar'],
                    ['v' => 'pendiente',  'l' => 'Pendiente de aceptación'],
                    ['v' => 'aceptado',   'l' => 'Aceptados'],
                ]],
                ['tab' => $tE, 'key' => 'obligado',   'label' => 'Obligado a contabilidad', 'icon' => 'bi-journal-check', 'type' => 'select', 'grupo' => 'Situación', 'col' => 3, 'options' => [
                    ['v' => 'SI', 'l' => 'Sí'],
                    ['v' => 'NO', 'l' => 'No'],
                ]],
                ['tab' => $tE, 'key' => 'cupo_lleno', 'label' => 'Cupo de usuarios',   'icon' => 'bi-people',          'type' => 'select', 'grupo' => 'Situación', 'col' => 3, 'options' => $opcionesSiNo('Cupo lleno', 'Con cupo disponible')],
                ['tab' => $tE, 'key' => 'cupo_empleados', 'label' => 'Cupo de empleados', 'icon' => 'bi-person-badge', 'type' => 'select', 'grupo' => 'Situación', 'col' => 6, 'options' => [
                    ['v' => 'excedido',   'l' => 'Excedido (más activos que el cupo)'],
                    ['v' => 'lleno',      'l' => 'Lleno (sin lugar para otro)'],
                    ['v' => 'disponible', 'l' => 'Con cupo disponible'],
                ]],
                ['tab' => $tE, 'key' => 'empleados', 'label' => 'Empleados activos', 'icon' => 'bi-people-fill', 'type' => 'number_range', 'grupo' => 'Situación', 'col' => 6],
            ];
            if ($nivel >= 3) {
                // Datos de cobro/vigencia: solo los ve y gestiona el superadministrador.
                $filtrosEmpresas = array_merge($filtrosEmpresas, [
                    ['tab' => $tE, 'key' => 'estado_pago',    'label' => 'Estado de pago',  'icon' => 'bi-cash-coin',      'type' => 'select',       'grupo' => 'Cobro y vigencia', 'col' => 4, 'options' => [
                        ['v' => 'pendiente', 'l' => 'Pendiente'],
                        ['v' => 'pagado',    'l' => 'Pagado'],
                        ['v' => 'vencido',   'l' => 'Vencido'],
                    ]],
                    ['tab' => $tE, 'key' => 'vigencia_desde', 'label' => 'Vigencia desde',  'icon' => 'bi-calendar-event', 'type' => 'date_range',   'grupo' => 'Cobro y vigencia', 'col' => 4, 'atajos' => true],
                    ['tab' => $tE, 'key' => 'vigencia_hasta', 'label' => 'Vigencia hasta',  'icon' => 'bi-calendar-x',     'type' => 'date_range',   'grupo' => 'Cobro y vigencia', 'col' => 4, 'atajos' => true],
                    ['tab' => $tE, 'key' => 'valor_cobro',    'label' => 'Valor de cobro',  'icon' => 'bi-currency-dollar','type' => 'number_range', 'grupo' => 'Cobro y vigencia', 'col' => 4],
                    ['tab' => $tE, 'key' => 'regalia', 'label' => 'Regalía (sin cobro)', 'icon' => 'bi-gift', 'type' => 'select', 'grupo' => 'Cobro y vigencia', 'col' => 4, 'options' => $opcionesSiNo('Sí, vigente', 'No')],
                    ['tab' => $tE, 'key' => 'suscripcion', 'label' => 'Suscripción del sistema', 'icon' => 'bi-shield-check', 'type' => 'select', 'grupo' => 'Cobro y vigencia', 'col' => 4, 'options' => [
                        ['v' => 'sin', 'l' => 'Sin suscripción'],
                        ['v' => 'por_asignar', 'l' => 'Por asignar (varias del cliente facturado)'],
                        ['v' => 'con', 'l' => 'Con suscripción'],
                        ['v' => 'regalia', 'l' => 'Regalía (sin cobro)'],
                        ['v' => 'vendedora', 'l' => 'Vende el sistema'],
                    ]],
                    ['tab' => $tE, 'key' => 'id_administradora', 'label' => 'Empresa que controla las suscripciones', 'icon' => 'bi-building-gear', 'type' => 'select', 'grupo' => 'Cobro y vigencia', 'col' => 4, 'options' => $opcionesAdmin],
                    ['tab' => $tE, 'key' => 'controladora', 'label' => 'Controladora asignada', 'icon' => 'bi-diagram-2', 'type' => 'select', 'grupo' => 'Cobro y vigencia', 'col' => 4, 'options' => [
                        ['v' => 'sin', 'l' => 'Sin controladora'],
                        ['v' => 'propia', 'l' => 'Asignada'],
                        ['v' => 'hereda', 'l' => 'Hereda de otro establecimiento'],
                    ]],
                ]);
            }
            $filtrosEmpresas = array_merge($filtrosEmpresas, [
                // ── Registro ──
                ['tab' => $tE, 'key' => 'registro',  'label' => 'Fecha de registro',      'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Registro', 'col' => 6, 'atajos' => true],
                ['tab' => $tE, 'key' => 'operadora', 'label' => 'Operadora de transporte', 'icon' => 'bi-truck',         'type' => 'select',     'grupo' => 'Registro', 'col' => 6, 'options' => $opcionesSiNo('Sí', 'No')],
                ['tab' => $tE, 'key' => 'prestador_turistico', 'label' => 'Prestador de servicios turísticos', 'icon' => 'bi-airplane',      'type' => 'select',     'grupo' => 'Registro', 'col' => 6, 'options' => $opcionesSiNo('Sí', 'No')],
            ]);
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorEMPSIS"></div>
            <input type="hidden" id="input-buscar-empresas" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: 'catalogo',   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('config/empresas-sistema') ?>,
                        containerId: 'fmBuscadorEMPSIS',
                        hiddenInputId: 'input-buscar-empresas',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de empresas',
                        inputWidth: 420,
                        extraId: 'fmExtraEMPSIS',   // columnas + PDF + Excel, pegados al final del grupo
                        fields: <?= json_encode($filtrosEmpresas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyEmpresas',   // se atenúa mientras se busca
                        onApply: () => window.fetchSearch && window.fetchSearch(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraEMPSIS" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'nombre'           => 'Razón social',
                    'nombre_comercial' => 'Nombre comercial',
                    'ruc'              => 'RUC',
                    'establecimiento'  => 'Est.',
                    'direccion'        => 'Dirección',
                    'telefono'         => 'Teléfono',
                    'mail'             => 'Correo',
                    'nombre_provincia' => 'Provincia',
                    'nombre_ciudad'    => 'Ciudad',
                    'estado'           => 'Estado',
                    'usuarios'         => 'Usuarios',
                    'empleados'        => 'Empleados',
                    'documentos'       => 'Documentos',
                ];
                $urlExportBase = $urlBaseEmpresas . '?action=';
                $qsExport = '&b=' . urlencode($buscar) . '&orden=' . urlencode($ordenParam ?? '');
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo ?? 'config/empresas-sistema') ?>

                <?php // La URL va con `?action=`, que el listener global de /export-pdf no reconoce: se llama CMG_descargar a mano. ?>
                <a id="btnExportPdf" href="<?= $urlExportBase ?>export-pdf<?= $qsExport ?>" onclick="CMG_descargar(this.href, {nombre: 'PDF'}); return false;"
                    class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlExportBase ?>export-excel<?= $qsExport ?>" onclick="CMG_descargar(this.href, {nombre: 'Excel'}); return false;"
                    class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>

        <!-- Paginación -->
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?>/<?= $total ?></span>
            <div id="paginationContainer" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" <?= $page <= 1 ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page - 1 ?>)" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" <?= $page >= $totalPages ? 'disabled' : '' ?> onclick="cambiarPaginaAjax(<?= $page + 1 ?>)" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <!-- Tabla -->
    <div class="card-body p-0">
        <div class="empresas-sistema-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" role="button" data-sort="nombre" data-col="nombre">Razón social <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="nombre_comercial" data-col="nombre_comercial">Nombre comercial <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="ruc" data-col="ruc">RUC <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="establecimiento" data-col="establecimiento">Est. <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="direccion" data-col="direccion">Dirección <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="telefono" data-col="telefono">Teléfono <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="mail" data-col="mail">Correo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="nombre_provincia" data-col="nombre_provincia">Provincia <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" role="button" data-sort="nombre_ciudad" data-col="nombre_ciudad">Ciudad <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="estado" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="usuarios" data-col="usuarios">Usuarios <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center" role="button" data-sort="empleados" data-col="empleados">Empleados <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header text-center<?= $nivel >= 3 ? '' : ' pe-3' ?>" role="button" data-sort="documentos" data-col="documentos">Documentos <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <?php if ($nivel >= 3): ?><th class="text-center pe-3">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody id="tbodyEmpresas"><?= $rowsHtml ?></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Crear Empresa -->
<?php if ($nivel >= 3): ?>
<div class="modal fade" id="modalCrearEmpresa" tabindex="-1" aria-labelledby="modalCrearEmpresaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="<?= $base ?>/config/empresas-sistema-store" id="form-crear-empresa">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCrearEmpresaLabel"><i class="bi bi-building-add"></i> Crear empresa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="crear-empresa-msg" class="d-none"></div>
                    <div class="row g-3">
                        <!-- Primero el establecimiento: la consulta al SRI llena los datos de ESE
                             establecimiento del RUC (nombre comercial, dirección, provincia, ciudad). -->
                        <div class="col-md-2">
                            <label for="crear-establecimiento" class="form-label">Establecimiento *</label>
                            <input type="text" id="crear-establecimiento" name="establecimiento" class="form-control form-control-sm solo-numero" required placeholder="001" maxlength="3" inputmode="numeric" pattern="[0-9]{1,3}" title="3 dígitos (000 a 999)" value="001" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label for="crear-ruc" class="form-label">RUC *</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="crear-ruc" name="ruc" class="form-control form-control-sm solo-numero" required placeholder="1234567890001" maxlength="13" inputmode="numeric" pattern="[0-9]{13}" title="13 dígitos numéricos" autocomplete="off">
                                <button type="button" id="btn-consultar-ruc" class="btn btn-outline-secondary btn-sm" title="Consultar en el SRI los datos de este RUC y establecimiento"><i class="bi bi-search"></i></button>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label for="crear-estado" class="form-label">Estado</label>
                            <select id="crear-estado" name="estado" class="form-select form-select-sm">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="crear-max-usuarios" class="form-label">Usuarios</label>
                            <input type="number" id="crear-max-usuarios" name="max_usuarios" class="form-control form-control-sm" min="1" max="9999" value="3" required>
                        </div>
                        <div class="col-md-2">
                            <label for="crear-max-empleados" class="form-label">Empleados</label>
                            <input type="number" id="crear-max-empleados" name="max_empleados" class="form-control form-control-sm" min="0" max="9999" step="1" value="<?= \App\models\Empresa::MAX_EMPLEADOS_DEFECTO ?>" required title="Empleados activos permitidos">
                        </div>
                        <div class="col-12 d-none" id="crear-est-sri-wrap">
                            <div class="form-text small mt-0" id="crear-est-sri"></div>
                        </div>
                        <div class="col-12">
                            <label for="crear-nombre" class="form-label">Razón social *</label>
                            <input type="text" id="crear-nombre" name="nombre" class="form-control form-control-sm" required placeholder="Razón social">
                        </div>
                        <div class="col-12">
                            <label for="crear-nombre-comercial" class="form-label">Nombre comercial</label>
                            <input type="text" id="crear-nombre-comercial" name="nombre_comercial" class="form-control form-control-sm" placeholder="Nombre comercial">
                        </div>
                        <div class="col-12">
                            <label for="crear-direccion" class="form-label">Dirección</label>
                            <input type="text" id="crear-direccion" name="direccion" class="form-control form-control-sm" placeholder="Dirección">
                        </div>
                        <div class="col-12">
                            <!-- El hidden garantiza que la clave llegue también con el switch apagado -->
                            <input type="hidden" name="factura_operadora_transporte" value="false">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="crear-operadora-transporte" name="factura_operadora_transporte" value="true">
                                <label class="form-check-label small" for="crear-operadora-transporte">Operadora de transporte comercial (excepto taxis)</label>
                                <div class="form-text mt-0" style="font-size:0.7rem;">Ficha Técnica SRI v2.34, Anexo 25: sus facturas pedirán la <strong>placa del vehículo</strong> (obligatoria) y la incluirán en el XML y el PDF.</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <!-- El hidden garantiza que la clave llegue también con el switch apagado -->
                            <input type="hidden" name="es_prestador_turistico" value="false">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="crear-prestador-turistico" name="es_prestador_turistico" value="true">
                                <label class="form-check-label small" for="crear-prestador-turistico">Prestador de servicios turísticos</label>
                                <div class="form-text mt-0" style="font-size:0.7rem;">Con Registro de Turismo y LUAF (art. 5 y 8 Ley de Turismo): podrá programar en <strong>Productos</strong> el cambio temporal de IVA (8% en feriados por decreto).</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label for="crear-mail" class="form-label">Correo</label>
                            <div class="input-group input-group-sm">
                                <input type="email" id="crear-mail" name="mail" class="form-control form-control-sm" placeholder="correo@empresa.com">
                                <span class="input-group-text bg-white">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="crear-crear-usuario" name="crear_usuario_admin" value="1" checked>
                                        <label class="form-check-label small" for="crear-crear-usuario" title="Crea un usuario administrador con este correo y le envía la invitación para registrarse">
                                            Crear usuario administrador
                                        </label>
                                    </div>
                                </span>
                            </div>
                        </div>
                        <div class="col-12" id="crear-combo-wrap">
                            <label for="crear-combo" class="form-label">Combo de submódulos para el usuario</label>
                            <select id="crear-combo" name="id_combo_submodulos" class="form-select form-select-sm">
                                <option value="">— Ninguno (sin submódulos preasignados) —</option>
                                <?php foreach (($combosSubmodulos ?? []) as $combo): ?>
                                    <option value="<?= (int)$combo['id'] ?>">
                                        <?= htmlspecialchars($combo['nombre']) ?> (<?= (int)($combo['total_submodulos'] ?? 0) ?> submódulos)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                Al crear la empresa se crea el usuario administrador y se le asignan automáticamente
                                los submódulos del combo seleccionado (permisos totales). Se administran en
                                <strong>Configuración → Combos de submódulos</strong>.
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="crear-provincia" class="form-label">Provincia</label>
                            <select id="crear-provincia" name="cod_prov" class="form-select form-select-sm">
                                <option value="">Seleccione provincia</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="crear-ciudad" class="form-label">Ciudad</label>
                            <select id="crear-ciudad" name="cod_ciudad" class="form-select form-select-sm">
                                <option value="">Seleccione ciudad</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="crear-telefono" class="form-label">Teléfono</label>
                            <input type="text" id="crear-telefono" name="telefono" class="form-control form-control-sm" placeholder="Teléfono">
                        </div>
                        <?php
                        // Controladora sugerida: la que se usó en la última empresa creada.
                        $adminLabel = '';
                        foreach (($empresasLista ?? []) as $emp) {
                            if ((int) $emp['id'] === (int) ($idControladoraSugerida ?? 0)) {
                                $adminLabel = ($emp['nombre_comercial'] ?: $emp['nombre']) . ' — ' . ($emp['ruc'] ?? '')
                                    . (!empty($emp['establecimiento']) ? ' (' . $emp['establecimiento'] . ')' : '');
                                break;
                            }
                        }
                        ?>
                        <div class="col-md-8 position-relative">
                            <label for="crear-ctrl-texto" class="form-label">Empresa que controla las suscripciones <span class="text-danger">*</span></label>
                            <input type="text" id="crear-ctrl-texto" class="form-control form-control-sm" placeholder="Buscar empresa por nombre o RUC…" autocomplete="off" value="<?= htmlspecialchars($adminLabel) ?>">
                            <input type="hidden" id="crear-ctrl-id" name="id_empresa_suscripciones" value="<?= (int) ($idControladoraSugerida ?? 0) ?: '' ?>">
                            <div id="crear-ctrl-dropdown" class="list-group position-absolute w-100 shadow" style="display:none;z-index:2000;max-height:220px;overflow:auto;"></div>
                            <div class="form-text">Obligatorio. Viene con la misma de la última empresa creada; puede elegir otra.</div>
                        </div>
                        <div class="col-md-8 position-relative">
                            <label for="crear-fact-texto" class="form-label">Empresa a la que facturamos (reventa)</label>
                            <input type="text" id="crear-fact-texto" class="form-control form-control-sm" placeholder="Buscar cliente por nombre o identificación…" autocomplete="off">
                            <input type="hidden" id="crear-fact-id" name="id_cliente_facturado" value="">
                            <div id="crear-fact-dropdown" class="list-group position-absolute w-100 shadow" style="display:none;z-index:2000;max-height:220px;overflow:auto;"></div>
                            <div class="form-text">Busca entre los <strong>clientes de la empresa controladora</strong>. Si eliges uno, esa selección manda (ficha sin montos); si lo dejas vacío, se usa la regla por RUC propio.</div>
                        </div>
                        <input type="hidden" name="tipo" value="1">
                        <input type="hidden" name="nom_rep_legal" value="">
                        <input type="hidden" name="ced_rep_legal" value="">
                        <input type="hidden" name="nombre_contador" value="">
                        <input type="hidden" name="ruc_contador" value="">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-success" id="btn-crear-empresa"><i class="bi bi-plus-lg"></i> Crear empresa</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal Ficha Empresa (con pestañas) -->
<div class="modal fade" id="modalDetalleEmpresa" tabindex="-1" aria-labelledby="modalDetalleEmpresaLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalDetalleEmpresaLabel"><i class="bi bi-building"></i> <span id="modal-empresa-nombre"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="modal-empresa-id" value="">
                <ul class="nav nav-tabs mb-3" id="tabsEmpresa" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-empresas-general" data-bs-toggle="tab" data-bs-target="#pane-empresas-general" type="button" role="tab">General</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-empresas-establecimientos" data-bs-toggle="tab" data-bs-target="#pane-empresas-establecimientos" type="button" role="tab">Establecimiento</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-empresas-usuarios" data-bs-toggle="tab" data-bs-target="#pane-empresas-usuarios" type="button" role="tab">Usuarios asignados</button>
                    </li>
                    <?php // Solo superadministrador. Se oculta (no se quita) porque el JS de la ficha llena sus campos; el servidor ignora esos datos para nivel 2. ?>
                    <li class="nav-item<?= $nivel >= 3 ? '' : ' d-none' ?>" role="presentation">
                        <button class="nav-link" id="tab-empresas-cobro" data-bs-toggle="tab" data-bs-target="#pane-empresas-cobro" type="button" role="tab">Cobro y vigencia</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-empresas-documentos" data-bs-toggle="tab" data-bs-target="#pane-empresas-documentos" type="button" role="tab">Documentos</button>
                    </li>
                </ul>
                    <div class="tab-content" id="tabsEmpresaContent">
                    <div class="tab-pane fade show active" id="pane-empresas-general" role="tabpanel">
                        <form method="POST" action="<?= $base ?>/config/empresas-sistema-update" id="form-editar-empresa">
                            <div id="editar-empresa-msg" class="d-none mb-3"></div>
                            <input type="hidden" name="id" id="edit-empresa-id" value="">
                            <input type="hidden" name="nom_rep_legal" value="">
                            <input type="hidden" name="ced_rep_legal" value="">
                            <input type="hidden" name="nombre_contador" value="">
                            <input type="hidden" name="ruc_contador" value="">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="edit-ruc" class="form-label">RUC</label>
                                    <input type="text" id="edit-ruc" name="ruc" class="form-control form-control-sm solo-numero" placeholder="RUC" maxlength="13" pattern="[0-9]{13}" inputmode="numeric" title="13 dígitos numéricos" autocomplete="off">
                                </div>
                                <div class="col-md-2">
                                    <label for="edit-establecimiento" class="form-label">Establecimiento</label>
                                    <input type="text" id="edit-establecimiento" name="establecimiento" class="form-control form-control-sm solo-numero" placeholder="001" maxlength="3" pattern="[0-9]{1,3}" title="3 dígitos (000 a 999)">
                                    <div class="form-text small" style="font-size: 0.6rem;">3 dígitos (000-999). No puede repetirse el mismo RUC + establecimiento.</div>
                                </div>
                                <div class="col-md-2">
                                    <label for="edit-estado" class="form-label">Estado</label>
                                    <select id="edit-estado" name="estado" class="form-select form-select-sm">
                                        <option value="1">Activo</option>
                                        <option value="0">Inactivo</option>
                                    </select>
                                </div>
                                <?php // Cupos de usuarios y empleados: parte del plan contratado, solo los cambia el superadministrador (el controlador también lo exige). ?>
                                <div class="col-md-2">
                                    <label for="edit-max-usuarios-gen" class="form-label">Usuarios</label>
                                    <input type="number" id="edit-max-usuarios-gen" name="max_usuarios" class="form-control form-control-sm" min="1" max="9999" value="3" required<?= $nivel >= 3 ? '' : ' disabled' ?>>
                                </div>
                                <div class="col-md-2">
                                    <label for="edit-max-empleados" class="form-label">Empleados</label>
                                    <input type="number" id="edit-max-empleados" name="max_empleados" class="form-control form-control-sm" min="0" max="9999" step="1" required title="Empleados activos permitidos"<?= $nivel >= 3 ? '' : ' disabled' ?>>
                                </div>
                                <div class="col-12">
                                    <label for="edit-nombre" class="form-label">Razón social</label>
                                    <input type="text" id="edit-nombre" name="nombre" class="form-control form-control-sm" placeholder="Razón social">
                                </div>
                                <div class="col-12">
                                    <label for="edit-nombre-comercial" class="form-label">Nombre comercial</label>
                                    <input type="text" id="edit-nombre-comercial" name="nombre_comercial" class="form-control form-control-sm" placeholder="Nombre comercial">
                                </div>
                                <div class="col-md-2">
                                    <label for="edit-obligado-contabilidad" class="form-label">Contabilidad?</label>
                                    <select id="edit-obligado-contabilidad" name="obligado_contabilidad" class="form-select form-select-sm">
                                        <option value="NO">NO</option>
                                        <option value="SI">SI</option>
                                    </select>
                                </div>
                                <div class="col-md-10 d-flex align-items-center">
                                    <!-- El hidden garantiza que la clave llegue también con el switch apagado -->
                                    <input type="hidden" name="factura_operadora_transporte" value="false">
                                    <div class="form-check form-switch mb-0 mt-3">
                                        <input class="form-check-input" type="checkbox" role="switch" id="edit-operadora-transporte" name="factura_operadora_transporte" value="true">
                                        <label class="form-check-label small" for="edit-operadora-transporte">Operadora de transporte comercial (excepto taxis)</label>
                                        <div class="form-text mt-0" style="font-size:0.7rem;">Ficha Técnica SRI v2.34, Anexo 25: sus facturas pedirán la <strong>placa del vehículo</strong> (obligatoria) y la incluirán en el XML y el PDF.</div>
                                    </div>
                                </div>
                                <?php if ((int) ($nivel ?? 1) >= 3): ?>
                                <div class="col-md-10 offset-md-2 d-flex align-items-center">
                                    <!-- Solo el superadmin la cambia (el servidor ignora la clave para nivel 2) -->
                                    <input type="hidden" name="es_prestador_turistico" value="false">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="edit-prestador-turistico" name="es_prestador_turistico" value="true">
                                        <label class="form-check-label small" for="edit-prestador-turistico">Prestador de servicios turísticos</label>
                                        <div class="form-text mt-0" style="font-size:0.7rem;">Con Registro de Turismo y LUAF (art. 5 y 8 Ley de Turismo): podrá programar en <strong>Productos</strong> el cambio temporal de IVA (8% en feriados por decreto).</div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <div class="col-md-5">
                                    <label for="edit-mail" class="form-label">Correo empresa</label>
                                    <input type="email" id="edit-mail" name="mail" class="form-control form-control-sm" placeholder="correo@empresa.com">
                                </div>
                                <div class="col-md-5">
                                    <label for="edit-direccion" class="form-label">Dirección matriz</label>
                                    <input type="text" id="edit-direccion" name="direccion" class="form-control form-control-sm" placeholder="Dirección">
                                </div>
                                <div class="col-md-4">
                                    <label for="edit-provincia" class="form-label">Provincia</label>
                                    <select id="edit-provincia" name="cod_prov" class="form-select form-select-sm">
                                        <option value="">Seleccione provincia</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="edit-ciudad" class="form-label">Ciudad</label>
                                    <select id="edit-ciudad" name="cod_ciudad" class="form-select form-select-sm">
                                        <option value="">Seleccione ciudad</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="edit-telefono" class="form-label">Teléfono</label>
                                    <input type="text" id="edit-telefono" name="telefono" class="form-control form-control-sm" placeholder="Teléfono">
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="tab-pane fade" id="pane-empresas-establecimientos" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-buildings me-2"></i>Establecimientos</h6>
                        </div>
                        <div class="establecimientos-empresa-scroll">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Código</th><th>Nombre</th><th>Tipo</th><th>Estado</th><th class="text-end">Acción</th></tr></thead>
                                <tbody id="tbody-establecimientos-empresa"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="pane-empresas-usuarios" role="tabpanel">
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label for="input-usuario-empresa" class="form-label small">Agregar usuario</label>
                                <div class="position-relative">
                                    <input type="text" id="input-usuario-empresa" class="form-control form-control-sm" placeholder="Buscar usuario por nombre o cédula..." autocomplete="off">
                                    <input type="hidden" id="select-usuario-empresa" value="">
                                    <div id="dropdown-usuario-empresa" class="list-group position-absolute shadow-sm" style="z-index:1060; max-height:220px; overflow:auto; display:none; width:100%;"></div>
                                </div>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <button type="button" class="btn btn-sm btn-primary" id="btn-agregar-usuario-empresa">
                                    <i class="bi bi-plus"></i> Asignar
                                </button>
                            </div>
                        </div>
                        <div class="usuarios-empresa-scroll">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Nombre</th><th>Cédula</th><th>Correo</th><th>Nivel</th><th class="text-end">Quitar</th></tr></thead>
                                <tbody id="tbody-usuarios-empresa"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="pane-empresas-cobro" role="tabpanel">
                        <form method="POST" action="<?= $base ?>/config/empresas-sistema-update" id="form-editar-empresa-cobro">
                            <div id="editar-cobro-msg" class="d-none mb-3"></div>
                            <input type="hidden" name="id" id="edit-empresa-id-cobro" value="">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="edit-valor-cobro" class="form-label">Valor asignado de cobro</label>
                                    <input type="number" id="edit-valor-cobro" name="valor_cobro" class="form-control form-control-sm" step="0.01" min="0" placeholder="0.00">
                                </div>
                                <div class="col-md-6">
                                    <label for="edit-estado-pago" class="form-label">Estado de pago</label>
                                    <select id="edit-estado-pago" name="estado_pago" class="form-select form-select-sm">
                                        <option value="pendiente">Pendiente</option>
                                        <option value="pagado">Pagado</option>
                                        <option value="vencido">Vencido</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="edit-vigencia-desde" class="form-label">Periodo vigencia desde</label>
                                    <input type="date" id="edit-vigencia-desde" name="periodo_vigencia_desde" class="form-control form-control-sm" placeholder="YYYY-MM-DD">
                                </div>
                                <div class="col-md-6">
                                    <label for="edit-vigencia-hasta" class="form-label">Periodo vigencia hasta</label>
                                    <input type="date" id="edit-vigencia-hasta" name="periodo_vigencia_hasta" class="form-control form-control-sm" placeholder="YYYY-MM-DD">
                                </div>
                                <div class="col-12"><hr class="my-1"><small class="text-muted fw-bold"><i class="bi bi-arrow-repeat"></i> Suscripción del sistema</small></div>
                                <div class="col-md-8 position-relative">
                                    <label for="edit-ctrl-texto" class="form-label">Empresa que controla las suscripciones</label>
                                    <input type="text" id="edit-ctrl-texto" class="form-control form-control-sm" placeholder="Buscar empresa por nombre o RUC…" autocomplete="off">
                                    <input type="hidden" id="edit-ctrl-id" name="id_empresa_suscripciones" value="">
                                    <div id="edit-ctrl-dropdown" class="list-group position-absolute w-100 shadow" style="display:none;z-index:2000;max-height:220px;overflow:auto;"></div>
                                    <div class="form-text">Se cruza por RUC contra los clientes de esa empresa para mostrar la suscripción real.</div>
                                </div>
                                <?php if (($nivel ?? 1) >= 3): ?>
                                <!-- Regalía: la empresa no paga suscripción (sin avisos de vencimiento). Auditada en log_sistema. -->
                                <div class="col-md-4">
                                    <label class="form-label d-block">Regalía</label>
                                    <input type="hidden" name="sin_cobro_suscripcion" value="0">
                                    <div class="form-check form-switch mt-1">
                                        <input class="form-check-input" type="checkbox" role="switch" id="edit-sin-cobro" name="sin_cobro_suscripcion" value="1">
                                        <label class="form-check-label small" for="edit-sin-cobro">Sin cobro de suscripción</label>
                                    </div>
                                </div>
                                <div class="col-md-5" id="edit-sin-cobro-motivo-wrap">
                                    <label for="edit-sin-cobro-motivo" class="form-label">Motivo de la regalía <span class="text-danger">*</span></label>
                                    <input type="text" id="edit-sin-cobro-motivo" name="sin_cobro_motivo" class="form-control form-control-sm" maxlength="200" placeholder="Ej.: socio, convenio, empresa del grupo">
                                    <div class="form-text">Interno: el cliente solo ve «Plan sin costo».</div>
                                </div>
                                <div class="col-md-3" id="edit-sin-cobro-hasta-wrap">
                                    <label for="edit-sin-cobro-hasta" class="form-label">Hasta</label>
                                    <input type="date" id="edit-sin-cobro-hasta" name="sin_cobro_hasta" class="form-control form-control-sm">
                                    <div class="form-text">Vacío = indefinida.</div>
                                </div>
                                <?php endif; ?>
                                <div class="col-12 position-relative">
                                    <label for="edit-fact-texto" class="form-label">Empresa a la que facturamos (reventa)</label>
                                    <input type="text" id="edit-fact-texto" class="form-control form-control-sm" placeholder="Buscar cliente por nombre o identificación…" autocomplete="off">
                                    <input type="hidden" id="edit-fact-id" name="id_cliente_facturado" value="">
                                    <div id="edit-fact-dropdown" class="list-group position-absolute w-100 shadow" style="display:none;z-index:2000;max-height:220px;overflow:auto;"></div>
                                    <div class="form-text">Busca entre los <strong>clientes de la empresa controladora</strong> seleccionada arriba. Si eliges uno, esa selección manda y la ficha muestra solo estado, periodicidad y vigencia (sin montos). Si lo dejas vacío, se aplica la regla por RUC propio.</div>
                                </div>
                                <div class="col-12" id="edit-susc-wrap" style="display:none;">
                                    <label for="edit-id-suscripcion" class="form-label">Suscripción que cubre a esta empresa</label>
                                    <select id="edit-id-suscripcion" name="id_suscripcion" class="form-select form-select-sm">
                                        <option value="">— Automático (si el cliente tiene una sola) —</option>
                                    </select>
                                    <div class="form-text">
                                        Cuando el cliente facturado tiene <strong>varias suscripciones</strong> (una por cada empresa suya),
                                        indica aquí cuál corresponde a <strong>esta</strong> empresa. Si no la eliges, la ficha avisará que falta asignarla.
                                        <br>Cada opción muestra primero el <strong>detalle adicional</strong> de la suscripción
                                        (donde se suele anotar el nombre del cliente final), para distinguirlas.
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="tab-pane fade" id="pane-empresas-documentos" role="tabpanel">

                        <!-- Documentos legales del sistema (acuerdo de datos + contrato de uso) -->
                        <div class="card border mb-3">
                            <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
                                <span class="small fw-semibold">
                                    <i class="bi bi-shield-check me-1"></i>Documentos legales del sistema
                                </span>
                                <span id="dl-estado-badge"></span>
                            </div>
                            <div class="card-body p-3">
                                <p class="text-muted small mb-2">
                                    Acuerdo de uso de datos y contrato de uso que se envían al correo de la empresa.
                                </p>

                                <div id="dl-info" class="small mb-2 text-muted">Cargando…</div>

                                <div class="d-flex gap-2 flex-wrap align-items-center">
                                    <a id="dl-btn-acuerdo" href="#" download class="btn btn-sm btn-outline-danger"
                                       title="Descargar el PDF del acuerdo de uso de datos">
                                        <i class="bi bi-download"></i> Acuerdo de uso de datos
                                    </a>
                                    <a id="dl-btn-contrato" href="#" download class="btn btn-sm btn-outline-danger"
                                       title="Descargar el PDF del contrato de uso">
                                        <i class="bi bi-download"></i> Contrato de uso
                                    </a>
                                    <div class="vr mx-1"></div>
                                    <button type="button" id="dl-btn-enviar" class="btn btn-sm btn-primary">
                                        <i class="bi bi-envelope"></i> <span id="dl-btn-enviar-txt">Enviar por correo</span>
                                    </button>
                                </div>

                                <div id="dl-historial" class="mt-3"></div>
                            </div>
                        </div>

                        <hr class="my-3">

                        <p class="text-muted small mb-2">Documentos propios de la empresa: contratos, RUC, licencias, etc.</p>
                        <form method="POST" action="<?= $base ?>/config/empresas-sistema?action=uploadDocumento" enctype="multipart/form-data" class="mb-3">
                            <input type="hidden" name="action" value="uploadDocumento">
                            <input type="hidden" name="id_empresa" id="upload-id-empresa" value="">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label for="upload-tipo" class="form-label small">Tipo</label>
                                    <select id="upload-tipo" name="tipo_documento" class="form-select form-select-sm">
                                        <option value="contrato">Contrato</option>
                                        <option value="ruc">RUC</option>
                                        <option value="licencia">Licencia</option>
                                        <option value="poder">Poder</option>
                                        <option value="otro">Otro</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="upload-archivo" class="form-label small">Archivo</label>
                                    <input type="file" id="upload-archivo" name="archivo" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.xls,.xlsx" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="upload-descripcion" class="form-label small">Descripción (opcional)</label>
                                    <input type="text" id="upload-descripcion" name="descripcion" class="form-control form-control-sm" placeholder="Ej: Contrato 2024">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Subir documento</button>
                                </div>
                            </div>
                        </form>
                        <div class="documentos-empresa-scroll">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Tipo</th><th>Archivo</th><th>Descripción</th><th class="text-end">Acciones</th></tr></thead>
                                <tbody id="tbody-documentos-empresa"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php // Guardar envía el formulario de la pestaña activa (General o Cobro y vigencia); en las demás se oculta. El modal NO se cierra al guardar. ?>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="btn-guardar-empresa"><i class="bi bi-check-lg"></i> Guardar cambios</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Editar Establecimiento (desde Sistema) -->
<div class="modal fade" id="modalEditarEstSistema" tabindex="-1">
    <div class="modal-dialog">
        <form id="form-edit-est-sistema" class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title fw-bold small"><i class="bi bi-buildings me-2"></i>Editar Establecimiento</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" name="action" value="updateEstablecimiento">
                <input type="hidden" name="id" id="edit-est-id-sistema">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Código</label>
                        <input type="text" name="codigo" id="edit-est-codigo-sistema" class="form-control form-control-sm fw-bold solo-numero" maxlength="3" pattern="[0-9]{1,3}" title="3 dígitos (000 a 999)" required>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label small fw-bold">Nombre</label>
                        <input type="text" name="nombre" id="edit-est-nombre-sistema" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Tipo</label>
                        <select name="tipo" id="edit-est-tipo-sistema" class="form-select form-select-sm">
                            <option value="Matriz">Casa Matriz</option>
                            <option value="Sucursal">Sucursal</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Estado</label>
                        <select name="estado" id="edit-est-estado-sistema" class="form-select form-select-sm">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Dirección</label>
                        <textarea name="direccion" id="edit-est-direccion-sistema" class="form-control form-control-sm" rows="2" required></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-1">
                <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none" data-bs-dismiss="modal">Cerrar</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm">GUARDAR CAMBIOS</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ---------------------------------------------------------
   Alertas del módulo con SweetAlert (cargado global en partials/scripts.php).
   Si por algo no estuviera, caen a alert()/confirm() del navegador.
   - EMPSIS_alerta(icono, titulo, texto)            → Promise
   - EMPSIS_confirmar(titulo, texto, boton, peligro) → Promise<bool>
--------------------------------------------------------- */
window.EMPSIS_alerta = function (icono, titulo, texto) {
    if (window.Swal) {
        // Éxito: mensaje rápido (toast) en la esquina superior derecha, se va solo.
        // Errores y advertencias: ventana, para que se lean.
        if (icono === 'success') {
            return Swal.fire({
                toast: true, position: 'top-end', icon: 'success',
                title: titulo, text: texto || '',
                showConfirmButton: false, timer: 3000, timerProgressBar: true
            });
        }
        return Swal.fire({ icon: icono, title: titulo, text: texto || '' });
    }
    alert(texto ? titulo + '\n' + texto : titulo);
    return Promise.resolve();
};
window.EMPSIS_confirmar = function (titulo, texto, boton, peligro) {
    if (window.Swal) {
        return Swal.fire({
            icon: peligro ? 'warning' : 'question',
            title: titulo,
            text: texto || '',
            showCancelButton: true,
            confirmButtonText: boton || 'Aceptar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: peligro ? '#dc3545' : '#0d6efd',
            reverseButtons: true
        }).then(function (r) { return r.isConfirmed; });
    }
    return Promise.resolve(confirm(texto ? titulo + '\n' + texto : titulo));
};

(function() {
    var base = '<?= $base ?>';

    document.querySelectorAll('.solo-numero').forEach(function(inp) {
        inp.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '');
        });
        inp.addEventListener('paste', function(e) {
            e.preventDefault();
            var text = (e.clipboardData || window.clipboardData).getData('text');
            var nums = text.replace(/\D/g, '');
            var start = this.selectionStart, end = this.selectionEnd;
            this.value = this.value.substring(0, start) + nums + this.value.substring(end);
            this.setSelectionRange(start + nums.length, start + nums.length);
        });
    });

    var modal = document.getElementById('modalDetalleEmpresa');
    var tbody = document.getElementById('tbody-usuarios-empresa');
    var idEmpresa = 0;
    var elEmpresaActual = null;

    function cargarProvincias(selectId, callback) {
        var sel = document.getElementById(selectId);
        if (!sel) return;
        fetch(base + '/config/empresas-sistema?action=provincias', { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var opts = sel.options;
                opts.length = 1;
                (data.provincias || []).forEach(function(p) {
                    var o = document.createElement('option');
                    o.value = p.codigo || '';
                    o.textContent = p.nombre || '';
                    opts.add(o);
                });
                if (typeof callback === 'function') callback();
            })
            .catch(function() { if (typeof callback === 'function') callback(); });
    }

    function cargarCiudades(codProv, selectId, valorSeleccionado) {
        var sel = document.getElementById(selectId);
        if (!sel) return;
        sel.innerHTML = '<option value="">Seleccione ciudad</option>';
        if (!codProv) return;
        fetch(base + '/config/empresas-sistema?action=ciudades&cod_prov=' + encodeURIComponent(codProv), { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var opts = sel.options;
                opts.length = 1;
                (data.ciudades || []).forEach(function(c) {
                    var o = document.createElement('option');
                    o.value = c.codigo || '';
                    o.textContent = c.nombre || '';
                    opts.add(o);
                });
                if (valorSeleccionado) sel.value = valorSeleccionado;
            })
            .catch(function() {});
    }

    function abrirModalEmpresa(el) {
        idEmpresa = parseInt(el.dataset.id, 10);
        elEmpresaActual = el;
        document.getElementById('modal-empresa-id').value = idEmpresa;
        document.getElementById('edit-empresa-id').value = idEmpresa;
        document.getElementById('edit-empresa-id-cobro').value = idEmpresa;
        document.getElementById('upload-id-empresa').value = idEmpresa;
        document.getElementById('modal-empresa-nombre').textContent = el.dataset.nombre || el.dataset.nombreComercial || el.dataset.establecimiento || '';
        document.getElementById('edit-nombre-comercial').value = el.dataset.nombreComercial || '';
        document.getElementById('edit-ruc').value = el.dataset.ruc || '';
        document.getElementById('edit-establecimiento').value = el.dataset.establecimiento || '001';
        document.getElementById('edit-nombre').value = el.dataset.nombre || '';
        document.getElementById('edit-direccion').value = el.dataset.direccion || '';
        document.getElementById('edit-telefono').value = el.dataset.telefono || '';
        document.getElementById('edit-mail').value = el.dataset.mail || '';
        document.getElementById('edit-obligado-contabilidad').value = (el.dataset.obligadoContabilidad || 'NO').toUpperCase() === 'SI' ? 'SI' : 'NO';
        document.getElementById('edit-operadora-transporte').checked = (el.dataset.operadoraTransporte || 'false') === 'true';
        const swPrestador = document.getElementById('edit-prestador-turistico');
        if (swPrestador) swPrestador.checked = (el.dataset.prestadorTuristico || 'false') === 'true';
        document.getElementById('edit-estado').value = (el.dataset.estado === '1') ? '1' : '0';
        var codProv = el.dataset.codProv || '';
        var codCiudad = el.dataset.codCiudad || '';
        cargarProvincias('edit-provincia', function() {
            document.getElementById('edit-provincia').value = codProv;
            cargarCiudades(codProv, 'edit-ciudad', codCiudad);
        });
        document.getElementById('edit-max-usuarios-gen').value = el.dataset.maxUsuarios || '3';
        document.getElementById('edit-max-empleados').value = el.dataset.maxEmpleados;
        document.getElementById('edit-valor-cobro').value = el.dataset.valorCobro || '';
        document.getElementById('edit-vigencia-desde').value = el.dataset.periodoVigenciaDesde || '';
        document.getElementById('edit-vigencia-hasta').value = el.dataset.periodoVigenciaHasta || '';
        document.getElementById('edit-estado-pago').value = el.dataset.estadoPago || 'pendiente';
        // Buscador: empresa que controla las suscripciones (precarga id + etiqueta)
        var ctrlId = document.getElementById('edit-ctrl-id');
        var ctrlTxt = document.getElementById('edit-ctrl-texto');
        if (ctrlId && ctrlTxt) {
            var hasCtrl = el.dataset.idEmpresaSuscripciones && el.dataset.idEmpresaSuscripciones !== '0';
            ctrlId.value  = hasCtrl ? el.dataset.idEmpresaSuscripciones : '';
            ctrlTxt.value = hasCtrl ? (el.dataset.ctrlLabel || '') : '';
        }
        // Regalía (sin cobro de suscripción)
        var chkSinCobro = document.getElementById('edit-sin-cobro');
        if (chkSinCobro) {
            chkSinCobro.checked = (el.dataset.sinCobro === '1');
            document.getElementById('edit-sin-cobro-motivo').value = el.dataset.sinCobroMotivo || '';
            document.getElementById('edit-sin-cobro-hasta').value = el.dataset.sinCobroHasta || '';
            if (typeof window.EMPSIS_syncSinCobro === 'function') window.EMPSIS_syncSinCobro();
        }
        // Buscador: cliente al que facturamos (reventa)
        var factId = document.getElementById('edit-fact-id');
        var factTxt = document.getElementById('edit-fact-texto');
        if (factId && factTxt) {
            var hasFact = el.dataset.idClienteFacturado && el.dataset.idClienteFacturado !== '0';
            factId.value  = hasFact ? el.dataset.idClienteFacturado : '';
            factTxt.value = hasFact ? (el.dataset.factLabel || '') : '';
        }
        // Selector de suscripción específica (solo aplica en reventa)
        cargarSuscripcionesCliente(el.dataset.idSuscripcion || '');
        document.getElementById('tab-empresas-general').click();
        cargarUsuarios();
        limpiarBuscadorUsuarioEmpresa();
        cargarDocumentos();
        cargarEstablecimientos();
        new bootstrap.Modal(modal).show();
    }

    // Buscador tipo "chip" de usuarios disponibles: mismo patrón que
    // setupTypeahead() en app/views/modulos/mayores/index.php.
    var inputUsuarioEmpresa = document.getElementById('input-usuario-empresa');
    var dropdownUsuarioEmpresa = document.getElementById('dropdown-usuario-empresa');
    var selectUsuarioEmpresa = document.getElementById('select-usuario-empresa');

    function setupTypeaheadUsuarioEmpresa(inputEl, dropdownEl, hiddenEl, fetchFn, renderLabel) {
        var debounceTimer;
        inputEl.addEventListener('keydown', function(e) {
            if ((e.key === 'Backspace' || e.key === 'Delete') && hiddenEl.value !== '') {
                e.preventDefault();
                hiddenEl.value = '';
                inputEl.value = '';
                dropdownEl.style.display = 'none';
                dropdownEl.innerHTML = '';
            }
        });
        inputEl.addEventListener('input', function() {
            hiddenEl.value = '';
            clearTimeout(debounceTimer);
            var q = inputEl.value.trim();
            if (q.length < 1) { dropdownEl.style.display = 'none'; dropdownEl.innerHTML = ''; return; }
            debounceTimer = setTimeout(function() {
                fetchFn(q).then(function(items) {
                    if (!items || !items.length) { dropdownEl.style.display = 'none'; dropdownEl.innerHTML = ''; return; }
                    dropdownEl.innerHTML = items.map(function(it) {
                        var label = renderLabel(it);
                        return '<a href="#" class="list-group-item list-group-item-action py-1 px-2 small" data-id="' + it.id_usuario + '" data-label="' + label.replace(/"/g, '&quot;') + '">' + label + '</a>';
                    }).join('');
                    dropdownEl.style.display = 'block';
                }).catch(function() {
                    dropdownEl.innerHTML = '<span class="list-group-item text-danger small">Error al buscar.</span>';
                    dropdownEl.style.display = 'block';
                });
            }, 300);
        });
        dropdownEl.addEventListener('click', function(e) {
            var a = e.target.closest('a[data-id]');
            if (!a) return;
            e.preventDefault();
            hiddenEl.value = a.dataset.id;
            inputEl.value = a.dataset.label;
            dropdownEl.style.display = 'none';
        });
        document.addEventListener('click', function(e) {
            if (e.target !== inputEl && !dropdownEl.contains(e.target)) dropdownEl.style.display = 'none';
        });
    }

    setupTypeaheadUsuarioEmpresa(
        inputUsuarioEmpresa,
        dropdownUsuarioEmpresa,
        selectUsuarioEmpresa,
        function(q) {
            return fetch(base + '/config/empresas-sistema?action=usuariosDisponiblesEmpresa&id_empresa=' + idEmpresa + '&q=' + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) { return data.usuarios || []; });
        },
        function(u) { return (u.nombre || '') + ' (' + (u.cedula || '') + ')'; }
    );

    function limpiarBuscadorUsuarioEmpresa() {
        inputUsuarioEmpresa.value = '';
        selectUsuarioEmpresa.value = '';
        dropdownUsuarioEmpresa.style.display = 'none';
        dropdownUsuarioEmpresa.innerHTML = '';
    }

    /**
     * Carga las suscripciones del cliente facturado para elegir cuál cubre a
     * esta empresa. Solo tiene sentido en reventa (hay cliente facturado); si
     * el cliente tiene una sola, el selector queda oculto (se resuelve solo).
     */
    window.cargarSuscripcionesCliente = function(idSeleccionada) {
        var wrap = document.getElementById('edit-susc-wrap');
        var sel  = document.getElementById('edit-id-suscripcion');
        if (!wrap || !sel) return;

        var idCtrl = (document.getElementById('edit-ctrl-id') || {}).value || '';
        var idCli  = (document.getElementById('edit-fact-id') || {}).value || '';

        // Sin cliente facturado no hay reventa: no aplica.
        if (!idCli) {
            wrap.style.display = 'none';
            sel.innerHTML = '<option value="">— Automático —</option>';
            return;
        }

        fetch(base + '/config/empresas-sistema?action=suscripcionesCliente&id_controladora=' +
              encodeURIComponent(idCtrl) + '&id_cliente=' + encodeURIComponent(idCli), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            var rows = (res && res.data) ? res.data : [];
            // Con 0 o 1 suscripción no hay ambigüedad: se resuelve automáticamente.
            if (rows.length < 2 && !idSeleccionada) {
                wrap.style.display = 'none';
                return;
            }
            var html = '<option value="">— Automático (si el cliente tiene una sola) —</option>';
            rows.forEach(function(s) {
                var monto = parseFloat(s.monto || 0).toFixed(2);
                // El detalle adicional (donde se anota el cliente final) va primero:
                // es lo que permite distinguir una suscripción de otra.
                var etiqueta = (s.info_texto || '').trim();
                if (!etiqueta) etiqueta = (s.items || '').trim();
                if (!etiqueta) etiqueta = (s.observaciones || '').trim();
                if (etiqueta.length > 60) etiqueta = etiqueta.substring(0, 60) + '…';

                var txt = (etiqueta ? etiqueta + '  —  ' : '') +
                          '#' + s.id + ' · ' + (s.periodicidad || 'sin periodicidad') +
                          ' · $' + monto + ' · ' + (s.estado || '') +
                          (s.proximo_cobro ? ' · próx. ' + s.proximo_cobro : '');
                html += '<option value="' + s.id + '"' +
                        (String(s.id) === String(idSeleccionada) ? ' selected' : '') + '>' +
                        txt.replace(/</g, '&lt;') + '</option>';
            });
            sel.innerHTML = html;
            wrap.style.display = '';
        })
        .catch(function() { wrap.style.display = 'none'; });
    };

    // ── Documentos legales del sistema (acuerdo de datos + contrato de uso) ──
    function fmtFecha(s) {
        if (!s) return '—';
        var d = new Date(s.replace(' ', 'T'));
        if (isNaN(d)) return s;
        function p(n) { return (n < 10 ? '0' : '') + n; }
        return p(d.getDate()) + '-' + p(d.getMonth() + 1) + '-' + d.getFullYear() +
               ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
    }

    function cargarDocumentosLegales() {
        var badge = document.getElementById('dl-estado-badge');
        var info  = document.getElementById('dl-info');
        var hist  = document.getElementById('dl-historial');
        var btnEnviar = document.getElementById('dl-btn-enviar');
        var btnTxt = document.getElementById('dl-btn-enviar-txt');
        if (!badge || !idEmpresa) return;

        // Enlaces de descarga (siempre disponibles: se regenera el PDF)
        var urlDoc = base + '/config/empresas-sistema?action=descargarDocumentoLegal&id=' + idEmpresa + '&tipo=';
        document.getElementById('dl-btn-acuerdo').href = urlDoc + 'acuerdo_datos';
        document.getElementById('dl-btn-contrato').href = urlDoc + 'contrato_uso';

        info.textContent = 'Cargando…';
        badge.innerHTML = '';
        hist.innerHTML = '';

        fetch(base + '/config/empresas-sistema?action=historialDocumentosLegales&id=' + idEmpresa, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            var rows = (res && res.data) ? res.data : [];
            btnEnviar.style.display = (res && res.puede_enviar) ? '' : 'none';

            if (!rows.length) {
                badge.innerHTML = '<span class="badge bg-secondary">Sin enviar</span>';
                info.innerHTML = '<i class="bi bi-exclamation-circle text-warning me-1"></i>' +
                                 'Todavía no se han enviado los documentos a esta empresa.';
                btnTxt.textContent = 'Enviar por correo';
                return;
            }

            var u = rows[0];
            if (u.estado === 'aceptado') {
                badge.innerHTML = '<span class="badge bg-success">Aceptado</span>';
                info.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>' +
                    'Aceptado el <b>' + fmtFecha(u.aceptado_at) + '</b> por <b>' +
                    (u.aceptado_nombre || '—') + '</b>' +
                    (u.aceptado_identificacion ? ' (' + u.aceptado_identificacion + ')' : '') +
                    '<br><span class="text-muted">IP ' + (u.aceptado_ip || '—') +
                    ' · enviado a ' + (u.correo_destino || '—') + '</span>';
            } else {
                badge.innerHTML = '<span class="badge bg-warning text-dark">Pendiente de aceptación</span>';
                info.innerHTML = '<i class="bi bi-hourglass-split text-warning me-1"></i>' +
                    'Enviado el <b>' + fmtFecha(u.enviado_at) + '</b> a <b>' + (u.correo_destino || '—') +
                    '</b>, aún sin aceptar.';
            }
            btnTxt.textContent = 'Reenviar por correo';

            // Historial (si hay más de un envío)
            if (rows.length > 1) {
                var h = '<div class="small fw-semibold mb-1">Historial de envíos</div>' +
                        '<div style="max-height:150px;overflow:auto;">' +
                        '<table class="table table-sm table-bordered mb-0" style="font-size:.75rem;">' +
                        '<thead class="table-light"><tr><th>Enviado</th><th>Correo</th><th>Estado</th><th>Aceptado</th></tr></thead><tbody>';
                rows.forEach(function(r) {
                    h += '<tr><td>' + fmtFecha(r.enviado_at) + '</td>' +
                         '<td>' + (r.correo_destino || '—') + '</td>' +
                         '<td>' + (r.estado === 'aceptado'
                            ? '<span class="text-success">Aceptado</span>'
                            : '<span class="text-warning">Pendiente</span>') + '</td>' +
                         '<td>' + (r.aceptado_at ? fmtFecha(r.aceptado_at) + ' · ' + (r.aceptado_nombre || '') : '—') + '</td></tr>';
                });
                h += '</tbody></table></div>';
                hist.innerHTML = h;
            }
        })
        .catch(function() {
            info.innerHTML = '<span class="text-danger">Error al cargar el estado de los documentos.</span>';
        });
    }

    // Botón enviar/reenviar dentro de la pestaña Documentos
    document.addEventListener('DOMContentLoaded', function() {
        var b = document.getElementById('dl-btn-enviar');
        if (b) {
            b.addEventListener('click', function() {
                if (!idEmpresa) return;
                window.enviarDocumentosLegales(idEmpresa, b, function() {
                    cargarDocumentosLegales();
                });
            });
        }
    });

    function cargarDocumentos() {
        var tbody = document.getElementById('tbody-documentos-empresa');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center">Cargando...</td></tr>';
        fetch(base + '/config/empresas-sistema?action=documentosEmpresa&id=' + idEmpresa)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.html) {
                    tbody.innerHTML = data.html;
                    tbody.querySelectorAll('.btn-eliminar-doc').forEach(function(b) {
                        b.addEventListener('click', function() {
                            var id = this.dataset.id;
                            EMPSIS_confirmar('¿Eliminar este documento?', 'El documento se quitará de la empresa.', 'Sí, eliminar', true).then(function(ok) {
                                if (!ok) return;
                                var formData = new FormData();
                                formData.append('action', 'deleteDocumento');
                                formData.append('id', id);
                                fetch(base + '/config/empresas-sistema', {
                                    method: 'POST',
                                    body: formData,
                                    credentials: 'same-origin',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                                })
                                .then(function(r) { return r.json(); })
                                .then(function(res) {
                                    if (res.ok) {
                                        cargarDocumentos();
                                        EMPSIS_alerta('success', 'Documento eliminado');
                                    } else {
                                        EMPSIS_alerta('error', 'No se pudo eliminar', res.msg || res.error || 'Error desconocido.');
                                    }
                                })
                                .catch(function() { EMPSIS_alerta('error', 'Error de conexión', 'No se pudo eliminar el documento. Intente de nuevo.'); });
                            });
                        });
                    });
                } else {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Sin documentos</td></tr>';
                }
            })
            .catch(function() { tbody.innerHTML = '<tr><td colspan="4" class="text-danger">Error al cargar</td></tr>'; });
    }

    function cargarEstablecimientos() {
        var tbody = document.getElementById('tbody-establecimientos-empresa');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="5" class="text-center">Cargando...</td></tr>';
        fetch(base + '/config/empresas-sistema?action=establecimientosEmpresa&id=' + idEmpresa)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.html) {
                    tbody.innerHTML = data.html;
                    tbody.querySelectorAll('.btn-edit-est').forEach(function(b) {
                        b.addEventListener('click', function() {
                            var est = JSON.parse(this.dataset.est);
                            document.getElementById('edit-est-id-sistema').value = est.id;
                            document.getElementById('edit-est-codigo-sistema').value = est.codigo || '';
                            document.getElementById('edit-est-nombre-sistema').value = est.nombre || '';
                            document.getElementById('edit-est-direccion-sistema').value = est.direccion || '';
                            document.getElementById('edit-est-tipo-sistema').value = est.tipo || 'Sucursal';
                            document.getElementById('edit-est-estado-sistema').value = est.estado || 'activo';

                            var mEl = document.getElementById('modalEditarEstSistema');
                            var modalEdit = bootstrap.Modal.getInstance(mEl) || new bootstrap.Modal(mEl);
                            modalEdit.show();
                        });
                    });
                    tbody.querySelectorAll('.btn-eliminar-est').forEach(function(b) {
                        b.addEventListener('click', function() {
                            var id = this.dataset.id;
                            EMPSIS_confirmar(
                                '¿Eliminar este establecimiento?',
                                'Solo se puede si no es el matriz, si queda al menos otro establecimiento disponible y si no tiene documentos emitidos.',
                                'Sí, eliminar', true
                            ).then(function(ok) {
                                if (!ok) return;
                                var formData = new FormData();
                                formData.append('action', 'deleteEstablecimiento');
                                formData.append('id', id);
                                fetch(base + '/config/empresas-sistema', {
                                    method: 'POST',
                                    body: formData,
                                    credentials: 'same-origin',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                                })
                                .then(function(r) { return r.json(); })
                                .then(function(res) {
                                    if (res.ok) {
                                        cargarEstablecimientos();
                                        EMPSIS_alerta('success', 'Establecimiento eliminado');
                                    } else {
                                        EMPSIS_alerta('error', 'No se pudo eliminar', res.error || res.msg || 'Error desconocido.');
                                    }
                                })
                                .catch(function() { EMPSIS_alerta('error', 'Error de conexión', 'No se pudo eliminar el establecimiento. Intente de nuevo.'); });
                            });
                        });
                    });
                } else {
                    tbody.innerHTML = '<tr><td colspan="5" class="text-muted text-center py-3">No hay establecimientos registrados.</td></tr>';
                }
            })
            .catch(function() { tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger">Error al cargar sucursales.</td></tr>'; });
    }

    // Submit form edit establecimiento sistema
    var formEditEst = document.getElementById('form-edit-est-sistema');
    if (formEditEst) {
        formEditEst.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = this.querySelector('button[type="submit"]');
            var txtOrig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...';
            
            fetch(base + '/config/empresas-sistema', {
                method: 'POST',
                body: new FormData(this),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function(r) { return r.json(); })
            .then(function(res) {
                btn.disabled = false;
                btn.innerHTML = txtOrig;
                if (res.ok) {
                    bootstrap.Modal.getInstance(document.getElementById('modalEditarEstSistema')).hide();
                    cargarEstablecimientos();
                    // Si el establecimiento editado quedó Activo, su código es el
                    // mismo que empresas.establecimiento (pestaña General) — se
                    // refleja aquí sin esperar a reabrir el modal.
                    var estadoEditado = (document.getElementById('edit-est-estado-sistema').value || '').toLowerCase();
                    var codigoEditado = document.getElementById('edit-est-codigo-sistema').value || '';
                    var campoGeneral = document.getElementById('edit-establecimiento');
                    if (estadoEditado === 'activo' && campoGeneral) {
                        campoGeneral.value = codigoEditado;
                        // También la fila de la tabla externa (dataset + celda visible
                        // "Est."), para que si se cierra y reabre este mismo modal sin
                        // recargar la página no vuelva a precargar el código viejo.
                        if (elEmpresaActual) {
                            elEmpresaActual.dataset.establecimiento = codigoEditado;
                            var celdaEst = elEmpresaActual.cells ? elEmpresaActual.cells[3] : null;
                            if (celdaEst) {
                                celdaEst.textContent = '';
                                var codeEl = document.createElement('code');
                                codeEl.textContent = codigoEditado;
                                celdaEst.appendChild(codeEl);
                            }
                        }
                    }
                    EMPSIS_alerta('success', 'Establecimiento actualizado', res.msg);
                } else {
                    EMPSIS_alerta('error', 'No se pudo actualizar', res.error || 'Error desconocido.');
                }
            }).catch(function() {
                btn.disabled = false;
                btn.innerHTML = txtOrig;
                EMPSIS_alerta('error', 'Error de conexión', 'No se pudo guardar el establecimiento. Intente de nuevo.');
            });
        });
    }

    document.getElementById('tab-empresas-establecimientos').addEventListener('shown.bs.tab', cargarEstablecimientos);
    document.getElementById('tab-empresas-documentos').addEventListener('shown.bs.tab', function() {
        cargarDocumentos();
        cargarDocumentosLegales();
    });
    document.getElementById('tab-empresas-usuarios').addEventListener('shown.bs.tab', function() {
        cargarUsuarios();
        limpiarBuscadorUsuarioEmpresa();
    });

    // Delegación de eventos: las filas se reemplazan en cada búsqueda/orden/página
    // AJAX, por lo que el listener va en el tbody (contenedor fijo), no en cada <tr>.
    var tbodyEmpresas = document.getElementById('tbodyEmpresas');
    if (tbodyEmpresas) {
        tbodyEmpresas.addEventListener('click', function(e) {
            if (e.target.closest('a, button')) return;
            var row = e.target.closest('.empresa-row');
            if (row) abrirModalEmpresa(row);
        });
        tbodyEmpresas.addEventListener('keydown', function(e) {
            if ((e.key !== 'Enter' && e.key !== ' ') || e.target.closest('a, button')) return;
            var row = e.target.closest('.empresa-row');
            if (row) {
                e.preventDefault();
                abrirModalEmpresa(row);
            }
        });
    }

    function cargarUsuarios() {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center">Cargando...</td></tr>';
        fetch(base + '/config/empresas-sistema?action=usuariosEmpresa&id=' + idEmpresa)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.html) {
                    tbody.innerHTML = data.html;
                    tbody.querySelectorAll('.btn-quitar-usuario-empresa').forEach(function(b) {
                        b.addEventListener('click', function() {
                            var id = this.dataset.id;
                            EMPSIS_confirmar('¿Quitar este usuario de la empresa?', 'Dejará de tener acceso a esta empresa.', 'Sí, quitar', true).then(function(ok) {
                                if (!ok) return;
                                var f = document.createElement('form');
                                f.method = 'POST';
                                f.action = base + '/config/asignar-empresas';
                                var i = document.createElement('input');
                                i.type = 'hidden'; i.name = 'action'; i.value = 'quitar';
                                var i2 = document.createElement('input');
                                i2.type = 'hidden'; i2.name = 'id'; i2.value = id;
                                var i3 = document.createElement('input');
                                i3.type = 'hidden'; i3.name = 'redirect'; i3.value = 'empresas-sistema';
                                f.appendChild(i); f.appendChild(i2); f.appendChild(i3);
                                document.body.appendChild(f);
                                f.submit();
                            });
                        });
                    });
                } else {
                    tbody.innerHTML = '<tr><td colspan="5" class="text-muted">Sin usuarios asignados</td></tr>';
                }
                limpiarBuscadorUsuarioEmpresa();
            })
            .catch(function() { tbody.innerHTML = '<tr><td colspan="5" class="text-danger">Error al cargar</td></tr>'; });
    }

    document.getElementById('btn-agregar-usuario-empresa').addEventListener('click', function() {
        var idUsuario = document.getElementById('select-usuario-empresa').value;
        if (!idUsuario) { EMPSIS_alerta('warning', 'Seleccione un usuario', 'Busque y seleccione un usuario de la lista.'); return; }
        var f = document.createElement('form');
        f.method = 'POST';
        f.action = base + '/config/asignar-empresas';
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'action'; i.value = 'asignar';
        var i2 = document.createElement('input');
        i2.type = 'hidden'; i2.name = 'id_empresa'; i2.value = idEmpresa;
        var i3 = document.createElement('input');
        i3.type = 'hidden'; i3.name = 'id_usuario'; i3.value = idUsuario;
        var i4 = document.createElement('input');
        i4.type = 'hidden'; i4.name = 'redirect'; i4.value = 'empresas-sistema';
        f.appendChild(i); f.appendChild(i2); f.appendChild(i3); f.appendChild(i4);
        document.body.appendChild(f);
        f.submit();
    });

    document.getElementById('edit-provincia').addEventListener('change', function() {
        cargarCiudades(this.value, 'edit-ciudad', '');
    });

    var modalCrear = document.getElementById('modalCrearEmpresa');
    var crearProvincia = document.getElementById('crear-provincia');
    if (modalCrear) {
        modalCrear.addEventListener('shown.bs.modal', function() {
            cargarProvincias('crear-provincia');
        });
    }
    if (crearProvincia) {
        crearProvincia.addEventListener('change', function() {
            cargarCiudades(this.value, 'crear-ciudad', '');
        });
    }

    // El selector de combo solo aplica si se va a crear el usuario administrador.
    var chkCrearUsuario = document.getElementById('crear-crear-usuario');
    var comboWrap = document.getElementById('crear-combo-wrap');
    function toggleComboWrap() {
        if (comboWrap && chkCrearUsuario) {
            comboWrap.style.display = chkCrearUsuario.checked ? '' : 'none';
        }
    }
    if (chkCrearUsuario) {
        chkCrearUsuario.addEventListener('change', toggleComboWrap);
        toggleComboWrap();
    }

    // Última respuesta del SRI para el RUC del modal Crear. Trae TODOS los establecimientos
    // del RUC: al cambiar el establecimiento se vuelven a llenar los datos sin consultar otra vez.
    var sriDatos = null;
    var sriRuc = '';

    function rucCrearActual() {
        var inp = document.getElementById('crear-ruc');
        return inp ? (inp.value || '').replace(/\D/g, '') : '';
    }

    function codigoEstablecimientoCrear() {
        var inp = document.getElementById('crear-establecimiento');
        var v = inp ? (inp.value || '').replace(/\D/g, '') : '';
        if (v === '') return '';
        v = ('000' + v).slice(-3);
        if (inp) inp.value = v;
        return v;
    }

    function ocultarEstablecimientosSri() {
        var wrap = document.getElementById('crear-est-sri-wrap');
        var info = document.getElementById('crear-est-sri');
        if (info) info.textContent = '';
        if (wrap) wrap.classList.add('d-none');
    }

    function limpiarDatosSri() {
        sriDatos = null;
        sriRuc = '';
        ocultarEstablecimientosSri();
    }

    function pintarEstablecimientosSri() {
        var wrap = document.getElementById('crear-est-sri-wrap');
        var info = document.getElementById('crear-est-sri');
        if (!wrap || !info) return;
        var lista = (sriDatos && sriDatos.establecimientos) || [];
        if (!lista.length) { ocultarEstablecimientosSri(); return; }
        info.innerHTML = '';
        var tit = document.createElement('i');
        tit.className = 'bi bi-shop me-1';
        info.appendChild(tit);
        info.appendChild(document.createTextNode('Establecimientos del RUC en el SRI: '));
        lista.forEach(function(e, i) {
            if (i > 0) info.appendChild(document.createTextNode(' · '));
            var s = document.createElement('span');
            s.className = e.estado === 'CERRADO' ? 'text-danger' : 'fw-semibold';
            s.textContent = e.codigo + (e.matriz ? ' (matriz)' : '') + (e.estado === 'CERRADO' ? ' (cerrado)' : '');
            if (e.nombre) s.title = e.nombre + (e.direccion ? ' — ' + e.direccion : '');
            info.appendChild(s);
        });
        wrap.classList.remove('d-none');
    }

    function ponerUbicacionCrear(codProv, codCiud) {
        var selProv = document.getElementById('crear-provincia');
        if (!selProv) return;
        selProv.value = codProv || '';
        cargarCiudades(codProv || '', 'crear-ciudad', codCiud || '');
    }

    // Llena el formulario con los datos del establecimiento escrito, tomados de sriDatos.
    function aplicarEstablecimientoSri() {
        var d = sriDatos;
        if (!d) return;
        var lista = d.establecimientos || [];
        var cod = codigoEstablecimientoCrear();
        if (cod === '') {
            cod = d.establecimiento || '001';
            document.getElementById('crear-establecimiento').value = cod;
        }

        // La razón social es del contribuyente: igual para todos sus establecimientos.
        document.getElementById('crear-nombre').value = d.nombre || '';

        // Sin lista (respuesta antigua o sin establecimientos): datos de la matriz, como antes.
        if (!lista.length) {
            document.getElementById('crear-nombre-comercial').value = d.nombre_comercial || '';
            document.getElementById('crear-direccion').value = d.direccion || '';
            if (d.cod_prov) ponerUbicacionCrear(d.cod_prov, d.cod_ciudad);
            return;
        }

        var est = null;
        lista.forEach(function(e) { if (!est && e.codigo === cod) est = e; });

        if (!est) {
            document.getElementById('crear-nombre-comercial').value = d.nombre || '';
            document.getElementById('crear-direccion').value = '';
            ponerUbicacionCrear('', '');
            var disponibles = lista.map(function(e) {
                return e.codigo + (e.estado === 'CERRADO' ? ' (cerrado)' : '');
            }).join(', ');
            EMPSIS_alerta('warning', 'Establecimiento no registrado',
                'El RUC no tiene el establecimiento ' + cod + ' en el SRI. Establecimientos registrados: ' + disponibles + '.');
            return;
        }

        document.getElementById('crear-nombre-comercial').value = est.nombre || d.nombre || '';
        document.getElementById('crear-direccion').value = est.calle || est.direccion || '';
        ponerUbicacionCrear(est.cod_prov, est.cod_ciudad);
        if (est.estado === 'CERRADO') {
            EMPSIS_alerta('warning', 'Establecimiento cerrado',
                'El establecimiento ' + cod + ' figura como CERRADO en el SRI. Se llenaron sus datos, pero revise antes de crear la empresa.');
        }
    }

    function consultarRucSri() {
        var inp = document.getElementById('crear-ruc');
        var btn = document.getElementById('btn-consultar-ruc');
        if (!inp || !btn) return;
        var num = (inp.value || '').replace(/\D/g, '');
        if (num.length !== 13) {
            return;
        }
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
        fetch(base + '/config/empresas-sistema?action=sriIdentificacion&numero=' + encodeURIComponent(num), { credentials: 'same-origin' })
            .then(function(r) {
                var ct = (r.headers.get('content-type') || '');
                if (!ct.includes('application/json')) {
                    return r.text().then(function(t) {
                        throw new Error('El servidor no devolvió JSON (¿sesión expirada o error PHP?). ' + (t ? t.slice(0, 120) : ''));
                    });
                }
                return r.json();
            })
            .then(function(res) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-search"></i>';
                if (res.ok && res.data) {
                    var d = res.data;
                    if (d.tipo && modalCrear) {
                        var tipoInput = modalCrear.querySelector('input[name="tipo"]');
                        if (tipoInput) tipoInput.value = d.tipo;
                    }
                    sriDatos = d;
                    sriRuc = num;
                    pintarEstablecimientosSri();
                    aplicarEstablecimientoSri();
                } else {
                    EMPSIS_alerta('warning', 'Consulta del RUC', res.error || 'No se pudo consultar el RUC.');
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-search"></i>';
                var msg = (err && err.message) ? err.message
                    : 'Error de conexión al consultar el RUC. Revise sri_identification_url en config/app.php y que el servidor salga a internet (probar con curl desde el VPS).';
                EMPSIS_alerta('error', 'No se pudo consultar el RUC', msg);
            });
    }

    var crearRuc = document.getElementById('crear-ruc');
    var btnConsultar = document.getElementById('btn-consultar-ruc');
    if (crearRuc) {
        crearRuc.addEventListener('blur', function() {
            var n = (this.value || '').replace(/\D/g, '');
            // Ya consultado (p. ej. salir del campo sin cambiarlo): no repetir la consulta.
            if (n.length === 13 && !(sriDatos && sriRuc === n)) consultarRucSri();
        });
        // Otro RUC: lo consultado ya no aplica.
        crearRuc.addEventListener('input', function() {
            if (sriDatos && rucCrearActual() !== sriRuc) limpiarDatosSri();
        });
    }
    if (btnConsultar) {
        btnConsultar.addEventListener('click', consultarRucSri);
    }
    // Cambiar el establecimiento después de consultar: se llenan los datos del nuevo con lo
    // que ya trajo el SRI (sin consultarlo otra vez). Si aún no se consultó y el RUC está
    // completo, se consulta.
    var crearEstablecimiento = document.getElementById('crear-establecimiento');
    if (crearEstablecimiento) {
        crearEstablecimiento.addEventListener('change', function() {
            if (codigoEstablecimientoCrear() === '') return;
            if (sriDatos && sriRuc === rucCrearActual()) {
                aplicarEstablecimientoSri();
            } else if (rucCrearActual().length === 13) {
                consultarRucSri();
            }
        });
    }
    var formCrearSri = document.getElementById('form-crear-empresa');
    if (formCrearSri) {
        formCrearSri.addEventListener('reset', limpiarDatosSri);
    }

    function ocultarMsgForm(containerId) {
        var el = document.getElementById(containerId);
        if (el) el.classList.add('d-none');
    }

    // Guarda un formulario por AJAX SIN cerrar el modal ni recargar la página: refresca el
    // listado detrás y devuelve la respuesta para que quien llama dé el aviso. Error:
    // SweetAlert con el mensaje del servidor (antes el catch lo pisaba con "Error de
    // conexión", porque el rechazo del propio else también caía en él).
    function enviarFormAjax(form, url) {
        var yaAvisado = false;
        return fetch(url, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.ok) {
                if (typeof window.fetchSearch === 'function') window.fetchSearch(window.currentPage || 1);
                return res;
            }
            yaAvisado = true;
            EMPSIS_alerta('error', 'No se pudo guardar', res.error || 'Error desconocido.');
            return Promise.reject();
        })
        .catch(function(err) {
            if (!yaAvisado) {
                EMPSIS_alerta('error', 'Error de conexión', (err && err.message) || 'No se pudo guardar. Intente de nuevo.');
            }
            return Promise.reject();
        });
    }

    // Aviso de guardado: éxito se cierra solo; advertencia (p. ej. no se pudo crear el
    // usuario administrador) queda abierta hasta que se lea.
    function avisoGuardado(res, titulo) {
        var advertencia = res && res.tipo === 'warning';
        return EMPSIS_alerta(advertencia ? 'warning' : 'success', titulo, (res && res.msg) || '');
    }

    function btnCargando(btn, on) {
        if (!btn) return;
        if (on) {
            btn.dataset.txtOrig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...';
        } else {
            btn.disabled = false;
            if (btn.dataset.txtOrig) btn.innerHTML = btn.dataset.txtOrig;
        }
    }

    // ── Crear: el modal queda abierto. Tras crear, "Crear empresa" se oculta hasta volver
    //    a abrir el modal (un guardado = un registro: otro clic crearía otra empresa).
    var formCrear = document.getElementById('form-crear-empresa');
    var btnCrear = document.getElementById('btn-crear-empresa');
    var creando = false, empresaCreada = false;
    if (formCrear) {
        formCrear.addEventListener('submit', function(e) {
            e.preventDefault();
            if (creando || empresaCreada) return;
            ocultarMsgForm('crear-empresa-msg');
            // Controladora obligatoria; el servidor valida lo mismo.
            var ctrlIdCrear = document.getElementById('crear-ctrl-id');
            if (ctrlIdCrear && !ctrlIdCrear.value) {
                EMPSIS_alerta('warning', 'Falta un dato', 'Seleccione la empresa que controla las suscripciones.').then(function() {
                    var txtCtrl = document.getElementById('crear-ctrl-texto');
                    if (txtCtrl) txtCtrl.focus();
                });
                return;
            }
            creando = true;
            btnCargando(btnCrear, true);
            enviarFormAjax(formCrear, base + '/config/empresas-sistema-store')
                .then(function(res) {
                    empresaCreada = true;
                    if (btnCrear) btnCrear.classList.add('d-none');
                    avisoGuardado(res, 'Empresa creada');   // sin esperar a que se cierre
                })
                .catch(function() {})
                .finally(function() { creando = false; btnCargando(btnCrear, false); });
        });
    }
    var modalCrearForm = document.getElementById('modalCrearEmpresa');
    if (modalCrearForm) {
        modalCrearForm.addEventListener('show.bs.modal', function() {
            ocultarMsgForm('crear-empresa-msg');
            // Abrir de nuevo tras crear una: formulario limpio (la controladora vuelve a la
            // sugerida, que es su valor por defecto) y el botón Crear visible otra vez.
            if (empresaCreada && formCrear) {
                formCrear.reset();
                empresaCreada = false;
                if (btnCrear) btnCrear.classList.remove('d-none');
            }
        });
    }

    // ── Editar: el pie del modal tiene Cerrar + Guardar. Guardar envía el formulario de la
    //    pestaña activa (General o Cobro y vigencia) y el modal queda abierto.
    var btnGuardarEmp = document.getElementById('btn-guardar-empresa');
    var guardandoEmp = false;
    function formPestanaActiva() {
        var pane = modal ? modal.querySelector('.tab-pane.active') : null;
        return pane ? pane.querySelector('#form-editar-empresa, #form-editar-empresa-cobro') : null;
    }
    function syncBtnGuardarEmp() {
        if (btnGuardarEmp) btnGuardarEmp.classList.toggle('d-none', !formPestanaActiva());
    }
    if (modal) {
        modal.querySelectorAll('[data-bs-toggle="tab"]').forEach(function(t) {
            t.addEventListener('shown.bs.tab', syncBtnGuardarEmp);
        });
        modal.addEventListener('shown.bs.modal', syncBtnGuardarEmp);
        modal.addEventListener('show.bs.modal', function() {
            ocultarMsgForm('editar-empresa-msg');
            ocultarMsgForm('editar-cobro-msg');
        });
    }
    if (btnGuardarEmp) {
        btnGuardarEmp.addEventListener('click', function() {
            var f = formPestanaActiva();
            if (!f) return;
            // requestSubmit respeta los campos obligatorios del formulario (p. ej. motivo de regalía).
            if (typeof f.requestSubmit === 'function') f.requestSubmit();
            else f.dispatchEvent(new Event('submit', { cancelable: true }));
        });
    }
    ['form-editar-empresa', 'form-editar-empresa-cobro'].forEach(function(idForm) {
        var f = document.getElementById(idForm);
        if (!f) return;
        f.addEventListener('submit', function(e) {
            e.preventDefault();
            if (guardandoEmp) return;
            guardandoEmp = true;
            ocultarMsgForm(idForm === 'form-editar-empresa' ? 'editar-empresa-msg' : 'editar-cobro-msg');
            btnCargando(btnGuardarEmp, true);
            enviarFormAjax(f, base + '/config/empresas-sistema-update')
                .then(function(res) {
                    // El título del modal refleja la razón social recién guardada.
                    if (idForm === 'form-editar-empresa') {
                        var nom = f.querySelector('[name="nombre"]');
                        if (nom && nom.value.trim()) document.getElementById('modal-empresa-nombre').textContent = nom.value.trim();
                    }
                    // Sin return: el botón se libera en cuanto responde el servidor, sin esperar
                    // a que se cierre el aviso (antes quedaba 3 s más en «Guardando...»).
                    avisoGuardado(res, 'Cambios guardados');
                })
                .catch(function() {})
                .finally(function() { guardandoEmp = false; btnCargando(btnGuardarEmp, false); });
        });
    });

    // Búsqueda, orden y paginación en tiempo real: reemplazan solo la tabla vía
    // AJAX, sin recargar la página. Mismo patrón que Proveedores
    // (app/views/modulos/proveedores/index.php): FiltrosModal llama a fetchSearch
    // al aplicar; el orden múltiple (Shift+clic) lo maneja CMG_initSort.
    (function() {
        'use strict';
        const urlBase = '<?= $urlBaseEmpresas ?>';
        const inputBuscar = document.getElementById('input-buscar-empresas');
        window.currentSort = '<?= htmlspecialchars($ordenCol) ?>';
        window.currentDir = '<?= htmlspecialchars($ordenDir) ?>';
        // Lista completa de criterios, en el formato que lee OrdenListado en PHP.
        window.currentSorts = <?= $ordenJson ?? '[]' ?>;
        window.currentPage = <?= (int) $page ?>;
        let sorter = null;

        window.cambiarPaginaAjax = (n) => window.fetchSearch(n);
        // Nombres anteriores, por si algún enlace viejo los invoca.
        window.EMPSIS_cargarListado = (n) => window.fetchSearch(n || 1);
        window.EMPSIS_cambiarPagina = (n) => { if (n >= 1) window.fetchSearch(n); };

        window.fetchSearch = async (page = 1) => {
            const term = inputBuscar ? inputBuscar.value.trim() : '';
            const orden = window.CMG_ordenParam(window.currentSorts || []);
            const uri = `${urlBase}?action=search&b=${encodeURIComponent(term)}&page=${page}&orden=${encodeURIComponent(orden)}`;
            // La tabla se atenúa mientras carga (mismo indicador del buscador).
            const tbody = document.getElementById('tbodyEmpresas');
            if (tbody) tbody.classList.add('fm-cargando-target');
            try {
                const resp = await fetch(uri, { credentials: 'same-origin' });
                const data = await resp.json();
                if (data.ok) {
                    window.currentPage = page;
                    if (tbody) tbody.innerHTML = data.rows;
                    document.getElementById('paginationContainer').innerHTML = data.pagination;
                    document.getElementById('paginationInfo').textContent = data.info;
                    document.getElementById('btnExportPdf').href = data.pdf_url;
                    document.getElementById('btnExportExcel').href = data.excel_url;
                    if (sorter) sorter.refreshIcons();
                }
            } catch (e) {
                console.error('Error en búsqueda de empresas:', e);
            } finally {
                if (tbody) tbody.classList.remove('fm-cargando-target');
            }
        };

        // multi: clic normal ordena por una columna; Shift+clic encadena hasta 3.
        // reload:false porque fetchSearch repinta todo lo que depende del orden.
        if (window.CMG_initSort) {
            sorter = window.CMG_initSort('empresas-sistema', (col, dir, sorts) => {
                window.currentSort = col;
                window.currentDir = dir;
                window.currentSorts = sorts;
                fetchSearch(1);
            }, { sorts: window.currentSorts, multi: true, container: '.empresas-sistema-scroll', reload: false });
        }
    })();

    window.eliminarEmpresa = function(id) {
        EMPSIS_confirmar(
            '¿Eliminar esta empresa?',
            'Esta acción no se puede deshacer y solo se permite si la empresa no tiene registros vinculados.',
            'Sí, eliminar', true
        ).then(function(ok) {
            if (!ok) return;

            var formData = new FormData();
            formData.append('id', id);

            fetch(base + '/config/empresas-sistema-delete', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function(r) { return r.json(); })
            .then(function(res) {
                if (res.ok) {
                    EMPSIS_alerta('success', 'Empresa eliminada', res.msg || 'Empresa eliminada correctamente.')
                        .then(function() { window.location.reload(); });
                } else {
                    EMPSIS_alerta('error', 'No se pudo eliminar', res.error || 'No se pudo eliminar la empresa.');
                }
            })
            .catch(function() {
                EMPSIS_alerta('error', 'Error de conexión', 'No se pudo eliminar la empresa. Intente de nuevo.');
            });
        });
    };

    // Envía (o reenvía) el acuerdo de uso de datos y el contrato de uso del
    // sistema al correo registrado de la empresa.
    // onDone: si se pasa, se llama tras un envío exitoso en vez de recargar la
    // página (se usa desde la pestaña Documentos del modal).
    window.enviarDocumentosLegales = function(id, btn, onDone) {
        if (!id) return;

        EMPSIS_confirmar(
            'Enviar documentos legales',
            '¿Enviar el acuerdo de uso de datos y el contrato de uso al correo de esta empresa?',
            'Sí, enviar'
        ).then(function(ok) {
            if (!ok) return;

            var original = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:.8rem;height:.8rem;"></span>';
            }

            var fd = new FormData();
            fd.append('id', id);

            fetch(base + '/config/empresas-sistema?action=enviarDocumentosLegales', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function(r) { return r.json(); })
            .then(function(res) {
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
                if (res.ok) {
                    var despues = function() {
                        if (typeof onDone === 'function') { onDone(); }
                        else { window.location.reload(); }
                    };
                    EMPSIS_alerta('success', 'Enviado', res.msg).then(despues);
                } else {
                    EMPSIS_alerta('error', 'No se pudo enviar', res.error || 'Error desconocido.');
                }
            })
            .catch(function() {
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
                EMPSIS_alerta('error', 'Error de conexión', 'No se pudieron enviar los documentos. Intente de nuevo.');
            });
        });
    };

})();

/* ---------------------------------------------------------
   Buscadores (typeahead) de suscripciones:
   - Empresa que controla las suscripciones → busca empresas.
   - Empresa a la que facturamos (reventa)  → busca CLIENTES de la controladora.
   Con una selección activa, Backspace/Delete limpia toda la selección.
--------------------------------------------------------- */
(function () {
    var base = '<?= $base ?>';

    function setupTypeahead(inputEl, dropdownEl, hiddenEl, fetchFn, onPick) {
        if (!inputEl || !dropdownEl || !hiddenEl) return;
        var debounceTimer;

        inputEl.addEventListener('keydown', function (e) {
            if ((e.key === 'Backspace' || e.key === 'Delete') && hiddenEl.value !== '') {
                e.preventDefault();
                hiddenEl.value = '';
                inputEl.value = '';
                dropdownEl.style.display = 'none';
                dropdownEl.innerHTML = '';
                if (onPick) onPick(null);
            }
        });

        inputEl.addEventListener('input', function () {
            hiddenEl.value = '';
            if (onPick) onPick(null);
            clearTimeout(debounceTimer);
            var q = inputEl.value.trim();
            if (q.length < 1) { dropdownEl.style.display = 'none'; dropdownEl.innerHTML = ''; return; }
            debounceTimer = setTimeout(async function () {
                var res;
                try { res = await fetchFn(q); } catch (err) {
                    dropdownEl.innerHTML = '<span class="list-group-item text-danger small py-1 px-2">Error al buscar.</span>';
                    dropdownEl.style.display = 'block';
                    return;
                }
                if (res && res.error) {
                    dropdownEl.innerHTML = '<span class="list-group-item text-muted small py-1 px-2">' + res.error + '</span>';
                    dropdownEl.style.display = 'block';
                    return;
                }
                var items = (res && res.data) || [];
                if (!items.length) {
                    dropdownEl.innerHTML = '<span class="list-group-item text-muted small py-1 px-2">Sin resultados.</span>';
                    dropdownEl.style.display = 'block';
                    return;
                }
                dropdownEl.innerHTML = items.map(function (it) {
                    var label = String(it.label).replace(/</g, '&lt;');
                    return '<a href="#" class="list-group-item list-group-item-action py-1 px-2 small" data-id="' + it.id + '" data-label="' + label.replace(/"/g, '&quot;') + '">' + label + '</a>';
                }).join('');
                dropdownEl.style.display = 'block';
            }, 300);
        });

        dropdownEl.addEventListener('click', function (e) {
            var a = e.target.closest('a[data-id]');
            if (!a) return;
            e.preventDefault();
            hiddenEl.value = a.dataset.id;
            inputEl.value = a.dataset.label;
            dropdownEl.style.display = 'none';
            if (onPick) onPick(a.dataset.id);
        });

        document.addEventListener('click', function (e) {
            if (e.target !== inputEl && !dropdownEl.contains(e.target)) dropdownEl.style.display = 'none';
        });
    }

    async function fetchJson(url) {
        var r = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return await r.json();
    }

    // Limpia el cliente facturado cuando cambia la controladora (sus clientes son otros).
    function limpiarFacturado(prefijo) {
        var fId = document.getElementById(prefijo + '-fact-id');
        var fTx = document.getElementById(prefijo + '-fact-texto');
        if (fId) fId.value = '';
        if (fTx) fTx.value = '';
    }

    // Regalía: motivo (obligatorio) y "hasta" solo se muestran con el interruptor encendido.
    window.EMPSIS_syncSinCobro = function () {
        var chk = document.getElementById('edit-sin-cobro');
        if (!chk) return;
        var mot = document.getElementById('edit-sin-cobro-motivo');
        document.getElementById('edit-sin-cobro-motivo-wrap').style.display = chk.checked ? '' : 'none';
        document.getElementById('edit-sin-cobro-hasta-wrap').style.display = chk.checked ? '' : 'none';
        if (mot) mot.required = chk.checked;
    };
    var chkSinCobroEl = document.getElementById('edit-sin-cobro');
    if (chkSinCobroEl) {
        chkSinCobroEl.addEventListener('change', window.EMPSIS_syncSinCobro);
        window.EMPSIS_syncSinCobro();
    }

    ['crear', 'edit'].forEach(function (p) {
        // Controladora → empresas
        setupTypeahead(
            document.getElementById(p + '-ctrl-texto'),
            document.getElementById(p + '-ctrl-dropdown'),
            document.getElementById(p + '-ctrl-id'),
            function (q) { return fetchJson(base + '/config/empresas-sistema?action=buscarEmpresas&q=' + encodeURIComponent(q)); },
            function () { limpiarFacturado(p); }
        );
        // Facturada → CLIENTES de la controladora seleccionada
        setupTypeahead(
            document.getElementById(p + '-fact-texto'),
            document.getElementById(p + '-fact-dropdown'),
            document.getElementById(p + '-fact-id'),
            function (q) {
                var ctrl = document.getElementById(p + '-ctrl-id');
                var idEmp = ctrl ? ctrl.value : '';
                if (!idEmp) {
                    return Promise.resolve({ error: 'Seleccione primero la empresa que controla las suscripciones.' });
                }
                return fetchJson(base + '/config/empresas-sistema?action=buscarClientes&q=' + encodeURIComponent(q) + '&id_empresa=' + encodeURIComponent(idEmp));
            },
            // Al cambiar el cliente facturado, recargar sus suscripciones.
            function () {
                if (p === 'edit' && typeof window.cargarSuscripcionesCliente === 'function') {
                    window.cargarSuscripcionesCliente('');
                }
            }
        );
    });
})();
</script>
