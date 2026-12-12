<?php
/** @var array $perm */
/** @var array $rows */
/** @var int $total */
/** @var array $bancos */
/** @var array $vistaConfig */
/** @var string $rutaModulo */

$base = BASE_URL;
$urlBase = $base . '/' . $rutaModulo;
$rows = $rows ?? [];
$from = $from ?? 0;
$to = $to ?? 0;
$total = $total ?? 0;

echo \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []);
?>

<style>
    .fp-header { flex-shrink: 0; }
    .table-container { max-height: calc(100dvh - 240px); overflow-y: auto; }
    .table-container thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
    .clickable-row { cursor: pointer; }
    .clickable-row:hover { background-color: rgba(0,0,0,0.03); }
    .dropdown-predictivo { z-index: 2000 !important; }
    .fp-row-inactivo { color: #adb5bd; background-color: rgba(220, 53, 69, 0.04); }
    .fp-row-inactivo:hover { background-color: rgba(220, 53, 69, 0.08); }
    .fp-row-inactivo .text-muted { color: #c9ccd0 !important; }
</style>

<div class="fp-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold text-dark">
        <i class="bi bi-credit-card-2-front text-primary me-2"></i> <?= htmlspecialchars($titulo) ?>
    </h5>
    <?php if ($perm['crear']): ?>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirModalFP()">
            <i class="bi bi-plus-lg me-1"></i> Nueva
        </button>
    <?php endif; ?>
</div>

<!-- CONTENEDOR DE TABLA PRINCIPAL -->
<div class="card cmg-table-card border-0 shadow-sm rounded-3 w-100">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador estándar (FiltrosModal): texto libre + embudo + filtros fijados por el usuario.
            // Las claves deben existir en FormaPagoRepository::getListado().
            $tFP = 'Filtros';
            $siNo = [['v' => 'true', 'l' => 'Sí'], ['v' => 'false', 'l' => 'No']];
            $filtrosFP = [
                ['tab' => $tFP, 'key' => 'nombre',        'label' => 'Nombre',       'icon' => 'bi-credit-card', 'type' => 'text',   'grupo' => 'Forma de pago'],
                ['tab' => $tFP, 'key' => 'tipo',          'label' => 'Tipo',         'icon' => 'bi-tag',         'type' => 'select', 'grupo' => 'Forma de pago',
                    'options' => array_map(fn($k, $v) => ['v' => $k, 'l' => $v['nombre']], array_keys(\App\Helpers\TiposFormaPago::CATALOGO), \App\Helpers\TiposFormaPago::CATALOGO)],
                ['tab' => $tFP, 'key' => 'aplica_en',     'label' => 'Aplica en',    'icon' => 'bi-arrow-left-right', 'type' => 'select', 'grupo' => 'Forma de pago', 'options' => [
                    ['v' => 'INGRESO', 'l' => 'Ingresos (cobros)'],
                    ['v' => 'EGRESO',  'l' => 'Egresos (pagos)'],
                    ['v' => 'AMBAS',   'l' => 'Ambos'],
                ]],
                ['tab' => $tFP, 'key' => 'mostrar_saldo', 'label' => 'Muestra saldo', 'icon' => 'bi-eye',        'type' => 'select', 'grupo' => 'Forma de pago', 'options' => $siNo],
                ['tab' => $tFP, 'key' => 'activo',        'label' => 'Estado',       'icon' => 'bi-flag',        'type' => 'select', 'grupo' => 'Forma de pago', 'options' => [
                    ['v' => 'true', 'l' => 'Activo'], ['v' => 'false', 'l' => 'Inactivo'],
                ]],
                ['tab' => $tFP, 'key' => 'banco',         'label' => 'Banco / Cuenta', 'icon' => 'bi-bank',      'type' => 'text',   'grupo' => 'Banco y cuentas contables'],
                ['tab' => $tFP, 'key' => 'cuenta_cobro',  'label' => 'Cta. contable (Cobros)', 'icon' => 'bi-journal-plus',  'type' => 'text', 'grupo' => 'Banco y cuentas contables'],
                ['tab' => $tFP, 'key' => 'cuenta_pago',   'label' => 'Cta. contable (Pagos)',  'icon' => 'bi-journal-minus', 'type' => 'text', 'grupo' => 'Banco y cuentas contables'],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorFP"></div>
            <?php // FP_buscar() lee el filtro serializado de este input oculto. ?>
            <input type="hidden" id="txtBuscarFP" value="<?= htmlspecialchars($buscar ?? '') ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados (filtros_modal.js).
                        estable: true,
                        secciones: 'catalogo',   // solo bloques, anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/formas_cobros_pagos') ?>,
                        containerId: 'fmBuscadorFP',
                        hiddenInputId: 'txtBuscarFP',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de formas de pago',
                        inputWidth: 300,
                        extraId: 'fmExtraFP',   // columnas + PDF + Excel + Cuentas, pegados al final del grupo
                        fields: <?= json_encode($filtrosFP, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyFP',
                        onApply: () => FP_buscar(1),
                    }).init();
                });
            </script>

            <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraFP" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'nombre' => 'Nombre',
                    'tipo' => 'Tipo',
                    'aplica_en' => 'Aplica en',
                    'orden' => 'Orden',
                    'mostrar_saldo' => 'Saldo',
                    'banco_cuenta' => 'Banco / Cuenta',
                    'cuenta_cobro' => 'Cta. Contable (Cobros)',
                    'cuenta_pago' => 'Cta. Contable (Pagos)',
                    'activo' => 'Estado'
                ];
                ?>
                <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>
                
                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar??'') ?>" class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i> PDF
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar??'') ?>" class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                </a>
                <button type="button" class="btn btn-outline-primary" onclick="FP_cuentasBancarias()" title="Datos de las cuentas bancarias para enviar a un cliente">
                    <i class="bi bi-bank"></i> Cuentas
                </button>
            </div>
        </div>
        
        <div class="d-flex align-items-center gap-2">
            <span id="fpInfoPag" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?> / <?= $total ?></span>
            <div class="btn-group btn-group-sm">
                <button class="btn btn-outline-secondary" <?= ($page??1)<=1?'disabled':'' ?> onclick="FP_buscar(<?=($page??1)-1?>)"><i class="bi bi-chevron-left"></i></button>
                <button class="btn btn-outline-secondary" <?= ($page??1)>=($totalPages??1)?'disabled':'' ?> onclick="FP_buscar(<?=($page??1)+1?>)"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-container">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <?php
                        $renderHeader = function($key, $label, $center = false, $title = '') use ($ordenCol, $ordenDir) {
                            $isCur = ($ordenCol === $key);
                            $icon = 'bi-arrow-down-up small text-muted';
                            if ($isCur) {
                                $icon = (strtoupper($ordenDir) === 'ASC') ? 'bi-sort-alpha-down text-primary' : 'bi-sort-alpha-up text-primary';
                            }
                            $cls = $center ? 'text-center' : '';
                            $attrTitle = $title !== '' ? ' title="' . htmlspecialchars($title) . '"' : '';
                            echo '<th class="ps-3 py-2 sortable-header ' . $cls . '" style="cursor:pointer;" data-col="' . $key . '"' . $attrTitle . ' onclick="FP_sort(\'' . $key . '\')">' . $label . ' <i class="bi ' . $icon . ' ms-1"></i></th>';
                        };
                        ?>
                        <?php $renderHeader('nombre', 'Nombre'); ?>
                        <?php $renderHeader('tipo', 'Tipo'); ?>
                        <?php $renderHeader('aplica_en', 'Aplica en'); ?>
                        <?php $renderHeader('orden', 'Orden', true, 'Posición en la lista de formas al registrar Ingresos y Egresos (vacío = al final, por nombre)'); ?>
                        <?php $renderHeader('mostrar_saldo', 'Saldo', true, 'Si Ingresos y Egresos muestran el saldo de la forma junto a su nombre'); ?>
                        <th data-col="banco_cuenta">Banco / Cuenta</th>
                        <th data-col="cuenta_cobro" title="Cuenta con la que se contabiliza un COBRO por esta forma (Configuración Contable → Cobros)">Cta. Contable (Cobros)</th>
                        <th data-col="cuenta_pago" title="Cuenta con la que se contabiliza un PAGO por esta forma (Configuración Contable → Pagos)">Cta. Contable (Pagos)</th>
                        <?php $renderHeader('activo', 'Estado', true); ?>
                    </tr>
                </thead>
                <tbody id="tbodyFP">
                    <?php
                    // Cuenta VIGENTE de cada flujo (asiento programado de Configuración Contable y,
                    // en su defecto, la cuenta base de la forma). Un flujo al que la forma no aplica
                    // no tiene cuenta que mostrar.
                    $celdaCuenta = function (array $r, string $flujo) {
                        $aplica = strtoupper((string) $r['aplica_en']);
                        $aplicaFlujo = $flujo === 'cobro'
                            ? in_array($aplica, ['INGRESO', 'AMBAS'], true)
                            : in_array($aplica, ['EGRESO', 'AMBAS'], true);
                        if (!$aplicaFlujo) {
                            echo '<span class="text-muted">-</span>';
                            return;
                        }
                        if (!empty($r["cuenta_{$flujo}_codigo"])) {
                            echo '<code>' . htmlspecialchars($r["cuenta_{$flujo}_codigo"]) . '</code> '
                               . htmlspecialchars($r["cuenta_{$flujo}_nombre"]);
                            return;
                        }
                        echo '<span class="text-muted italic small">Sin asignar</span>';
                    };
                    ?>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted"><i class="bi bi-credit-card-2-front fs-2 d-block mb-2"></i> No se encontraron formas de pago.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): 
                            $tipoCls = match($r['tipo']) {
                                'BANCO'    => 'bg-primary',
                                'TARJETA'  => 'bg-warning text-dark',
                                'PAYPHONE' => 'bg-danger',
                                'NUVEI'    => 'bg-primary bg-gradient',
                                'EFECTIVO' => 'bg-success',
                                'ANTICIPO' => 'bg-info',
                                'OTRO'     => 'bg-dark',
                                default    => 'bg-secondary'
                            };
                            $aplicaCls = match($r['aplica_en']) {
                                'INGRESO' => 'badge-outline-success border-success text-success',
                                'EGRESO'  => 'badge-outline-danger border-danger text-danger',
                                default   => 'badge-outline-info border-info text-info'
                            };
                        ?>
                            <tr class="clickable-row<?= (empty($r['activo']) || !$r['activo']) ? ' fp-row-inactivo' : '' ?>" onclick="abrirModalFP(<?= $r['id'] ?>)">
                                <td class="ps-3 fw-medium" data-col="nombre"><?= htmlspecialchars($r['nombre']) ?></td>
                                <td data-col="tipo"><span class="badge <?= $tipoCls ?> bg-opacity-10 <?= $r['tipo']==='TARJETA'?'text-dark':'text-'.$tipoCls ?> border"><?= $r['tipo'] ?></span><?php
                                    if (!\App\Helpers\TiposFormaPago::esMonetario((string) $r['tipo'])): ?>
                                    <i class="bi bi-slash-circle text-warning ms-1" title="No mueve dinero: no suma en la entrada/salida de dinero de los reportes"></i><?php endif; ?></td>
                                <td data-col="aplica_en"><span class="badge bg-light text-dark border"><?= $r['aplica_en'] ?></span></td>
                                <td class="text-center" data-col="orden">
                                    <?php if (isset($r['orden'])): ?>
                                        <?= (int) $r['orden'] ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center" data-col="mostrar_saldo">
                                    <?php if (!array_key_exists('mostrar_saldo', $r) || !empty($r['mostrar_saldo'])): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success"><i class="bi bi-eye me-1"></i>Visible</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border"><i class="bi bi-eye-slash me-1"></i>Oculto</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small" data-col="banco_cuenta">
                                    <?php if ($r['tipo'] === 'BANCO'): ?>
                                        <strong><?= htmlspecialchars($r['banco_nombre'] ?? '-') ?></strong><br>
                                        <span class="text-muted"><?= $r['tipo_cuenta'] ?> - <?= $r['numero_cuenta'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small" data-col="cuenta_cobro"><?php $celdaCuenta($r, 'cobro'); ?></td>
                                <td class="small" data-col="cuenta_pago"><?php $celdaCuenta($r, 'pago'); ?></td>
                                <td class="text-center" data-col="activo">
                                    <?php if (!empty($r['activo']) && $r['activo']): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success">Activo</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/modal_forma_pago.php'; ?>

<!-- MODAL: CUENTAS BANCARIAS PARA ENVIAR A CLIENTES -->
<div class="modal fade" id="modalCuentasBancariasFP" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-bank text-primary me-2"></i>Cuentas bancarias para depósitos</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="fpCtasCargando" class="text-center text-muted py-4">
                    <span class="spinner-border spinner-border-sm me-2"></span>Cargando cuentas…
                </div>
                <div id="fpCtasVacio" class="alert alert-warning small mb-0 d-none">
                    No hay cuentas bancarias para mostrar. Registre una forma de tipo <strong>Bancaria</strong>,
                    activa, que aplique a <strong>Ingresos</strong>, con su banco y número de cuenta.
                </div>
                <div id="fpCtasContenido" class="d-none">
                    <label class="form-label small fw-bold d-block mb-1">Cuentas a incluir</label>
                    <div id="fpCtasLista" class="border rounded-3 px-2 py-1 mb-3"></div>
                    <label class="form-label small fw-bold d-block mb-1" for="fpCtasTexto">Mensaje para el cliente</label>
                    <textarea id="fpCtasTexto" class="form-control form-control-sm" rows="10" style="font-size:.85rem;"></textarea>
                    <div class="form-text">Puede ajustar el texto antes de copiarlo o enviarlo.</div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary me-auto" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-sm btn-outline-primary" id="fpCtasBtnCopiar" onclick="FP_ctasCopiar()" disabled>
                    <i class="bi bi-clipboard me-1"></i>Copiar
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" id="fpCtasBtnPdf" onclick="FP_ctasPdf()" disabled>
                    <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// ── Cuentas bancarias para enviar a clientes ────────────────────────────────
let fpCtasData = null;

async function FP_cuentasBancarias(){
    const modalEl = document.getElementById('modalCuentasBancariasFP');
    const ver = (id, mostrar) => document.getElementById(id).classList.toggle('d-none', !mostrar);
    ver('fpCtasCargando', true); ver('fpCtasVacio', false); ver('fpCtasContenido', false);
    document.getElementById('fpCtasBtnCopiar').disabled = true;
    document.getElementById('fpCtasBtnPdf').disabled = true;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const resp = await fetch('<?= $urlBase ?>/getCuentasBancariasAjax', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const res = await resp.json();
        if (!res.ok) throw new Error(res.mensaje || 'No se pudieron cargar las cuentas bancarias.');
        fpCtasData = res.data;
    } catch (e) {
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        Swal.fire('Error', e.message || 'No se pudieron cargar las cuentas bancarias.', 'error');
        return;
    }

    ver('fpCtasCargando', false);
    const cuentas = fpCtasData.cuentas || [];
    if (!cuentas.length) { ver('fpCtasVacio', true); return; }

    const lista = document.getElementById('fpCtasLista');
    lista.innerHTML = '';
    cuentas.forEach((c, i) => {
        const div = document.createElement('div');
        div.className = 'form-check my-1';
        const chk = document.createElement('input');
        chk.type = 'checkbox'; chk.className = 'form-check-input'; chk.id = 'fpCta' + i;
        chk.value = String(i); chk.checked = true;
        chk.addEventListener('change', FP_ctasArmarTexto);
        const lbl = document.createElement('label');
        lbl.className = 'form-check-label small'; lbl.htmlFor = chk.id;
        const b = document.createElement('strong');
        b.textContent = c.banco;
        lbl.appendChild(b);
        lbl.appendChild(document.createTextNode(' — ' + FP_ctasTipo(c.tipo_cuenta) + ' N.° ' + c.numero));
        div.appendChild(chk); div.appendChild(lbl);
        lista.appendChild(div);
    });
    ver('fpCtasContenido', true);
    FP_ctasArmarTexto();
}

function FP_ctasTipo(tipo){
    switch (String(tipo || '').toUpperCase()) {
        case 'AHORROS':   return 'Cuenta de Ahorros';
        case 'CORRIENTE': return 'Cuenta Corriente';
        case 'VIRTUAL':   return 'Cuenta Virtual';
        default:          return 'Cuenta';
    }
}

function FP_ctasArmarTexto(){
    const d = fpCtasData || {};
    const elegidas = Array.from(document.querySelectorAll('#fpCtasLista input:checked'))
        .map(chk => (d.cuentas || [])[parseInt(chk.value, 10)]).filter(Boolean);

    const lineas = [];
    if (elegidas.length) {
        lineas.push('*DATOS PARA DEPÓSITO O TRANSFERENCIA*', '');
        elegidas.forEach(c => {
            lineas.push('*' + c.banco + '*');
            lineas.push(FP_ctasTipo(c.tipo_cuenta) + ' N.° ' + c.numero);
            lineas.push('');
        });
        if (d.titular) lineas.push('Titular: ' + d.titular);
        if (d.ruc)     lineas.push('RUC: ' + d.ruc);
        if (d.correo)  lineas.push('Correo: ' + d.correo);
        lineas.push('', 'Por favor, envíenos el comprobante una vez realizado el pago.');
    }
    document.getElementById('fpCtasTexto').value = lineas.join('\n');
    document.getElementById('fpCtasBtnCopiar').disabled = !elegidas.length;
    document.getElementById('fpCtasBtnPdf').disabled = !elegidas.length;
}

// PDF con el logo de la empresa y las cuentas marcadas (Imprimir / Descargar / Ver).
function FP_ctasPdf(){
    const idx = Array.from(document.querySelectorAll('#fpCtasLista input:checked')).map(chk => chk.value);
    if (!idx.length) return;
    CMG_pdfDocumento('<?= $urlBase ?>/cuentasBancariasPdf?c=' + encodeURIComponent(idx.join(',')));
}

async function FP_ctasCopiar(){
    const ta = document.getElementById('fpCtasTexto');
    if (!ta.value.trim()) return;
    let ok = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(ta.value);
            ok = true;
        }
    } catch (e) {}
    if (!ok) {
        ta.focus(); ta.select();
        try { ok = document.execCommand('copy'); } catch (e) {}
    }
    const btn = document.getElementById('fpCtasBtnCopiar');
    if (ok) {
        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copiado';
        setTimeout(() => { btn.innerHTML = '<i class="bi bi-clipboard me-1"></i>Copiar'; }, 1800);
    } else {
        Swal.fire('Atención', 'No se pudo copiar automáticamente. Seleccione el texto y cópielo a mano.', 'warning');
    }
}
</script>

<script>
let currentSort = '<?= $ordenCol ?>';
let currentDir = '<?= $ordenDir ?>';

// URL limpia: el estado del listado se guarda en sesión y luego se recarga el módulo.
async function FP_buscar(p = 1){
    const fd = new FormData();
    fd.append('b', document.getElementById('txtBuscarFP').value);
    fd.append('page', p);
    fd.append('sort', currentSort);
    fd.append('dir', currentDir);
    try { await fetch('<?= $urlBase ?>/estadoListadoAjax', { method: 'POST', body: fd }); } catch (e) {}
    window.location.href = '<?= $urlBase ?>';
}

function FP_limpiar(){
    document.getElementById('txtBuscarFP').value = '';
    FP_buscar(1);
}

function FP_sort(col){
    if(currentSort === col){
        currentDir = (currentDir.toUpperCase() === 'ASC') ? 'DESC' : 'ASC';
    } else {
        currentSort = col;
        currentDir = 'ASC';
    }
    // Persistir el orden antes de navegar (sendBeacon sobrevive a la recarga)
    if (navigator.sendBeacon && typeof APP_VISTAS_URL !== 'undefined') {
        const fd = new FormData();
        fd.append('modulo', 'formas_cobros_pagos');
        fd.append('vistaPayload', JSON.stringify({ __ordenCol__: currentSort, __ordenDir__: currentDir }));
        navigator.sendBeacon(APP_VISTAS_URL, fd);
    }
    FP_buscar(1);
}
</script>
