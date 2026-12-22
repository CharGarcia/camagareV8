<?php
/** @var array $rows */
/** @var array $documentos Diseño vigente de los documentos personalizables (DocumentoPersonalizacionService::resumen) */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var int $from */
/** @var int $to */
/** @var string $buscar */
/** @var string $tipoFiltro */
/** @var array $tiposDoc */
/** @var array $tiposConSeed */
/** @var array $bancos */
/** @var array $permisos */
$base = BASE_URL;
$ruta = $base . '/modulos/plantillas-pdf';
// Documentos que no usan plantilla del diseñador (tienen su pantalla «Personalizar»).
$tiposBloqueados = \App\Services\PlantillasPdfService::TIPOS_BLOQUEADOS;
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-0"><i class="bi bi-file-earmark-pdf text-danger"></i> <?= htmlspecialchars($titulo) ?></h5>
        <p class="text-muted mb-0 small">Diseña los PDF de facturas y documentos electrónicos.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
    <div class="dropdown">
        <button type="button" class="btn btn-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" style="padding:4px 12px;font-size:0.8rem">
            <i class="bi bi-palette"></i> Personalizar
        </button>
        <ul class="dropdown-menu">
            <?php foreach (\App\Helpers\PersonalizacionDocumento::TIPOS as $docPers): ?>
            <li><a class="dropdown-item small" href="<?= $ruta . '/' . htmlspecialchars($docPers['url']) ?>"><?= htmlspecialchars($docPers['titulo']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php if ($permisos['crear'] ?? false): ?>
    <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalNueva" style="padding:4px 12px;font-size:0.8rem">
        <i class="bi bi-plus-lg"></i> Nueva plantilla
    </button>
    <?php endif; ?>
    </div>
</div>

<!-- Buscador y filtros -->
<?php
// Buscador estándar (FiltrosModal): texto libre + embudo + filtros fijados por el usuario.
// Las claves deben existir en PlantillasPdfRepository::getListado(). El antiguo ?tipo= de la
// URL se pasa al buscador como tipo:… para que se vea como un filtro más.
$buscarInicial = trim($buscar . ($tipoFiltro !== '' && !preg_match('/(^|\s)tipo:/', $buscar) ? ' tipo:' . $tipoFiltro : ''));
$tPDF = 'Filtros';
$filtrosPDF = [
    ['tab' => $tPDF, 'key' => 'nombre',      'label' => 'Nombre',            'icon' => 'bi-file-earmark-pdf', 'type' => 'text',   'grupo' => 'Plantilla'],
    ['tab' => $tPDF, 'key' => 'tipo',        'label' => 'Tipo de documento', 'icon' => 'bi-files',            'type' => 'select', 'grupo' => 'Plantilla',
        'options' => array_map(fn($k, $v) => ['v' => (string) $k, 'l' => $v], array_keys($tiposDoc), $tiposDoc)],
    ['tab' => $tPDF, 'key' => 'banco',       'label' => 'Banco',             'icon' => 'bi-bank',             'type' => 'text',   'grupo' => 'Plantilla'],
    ['tab' => $tPDF, 'key' => 'estado',      'label' => 'Estado',            'icon' => 'bi-flag',             'type' => 'select', 'grupo' => 'Plantilla', 'options' => [
        ['v' => 'personalizado', 'l' => 'Personalizado'], ['v' => 'estandar', 'l' => 'Diseño estándar'],
        ['v' => 'activa', 'l' => 'Activa'], ['v' => 'borrador', 'l' => 'Borrador'],
    ]],
    ['tab' => $tPDF, 'key' => 'descripcion', 'label' => 'Descripción',       'icon' => 'bi-card-text',        'type' => 'text',   'grupo' => 'Plantilla'],
];
?>
<link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
<script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
<div class="d-flex gap-2 flex-wrap mb-3 align-items-center">
    <div id="fmBuscadorPDF"></div>
    <input type="hidden" id="inp-buscar" value="<?= htmlspecialchars($buscarInicial) ?>">
    <small class="text-muted ms-auto"><?= $from ?>–<?= $to ?> de <?= $total ?> plantilla(s)</small>
</div>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.FiltrosModal) return;
        new FiltrosModal({
            // Barra personalizable por usuario: filtros fijados (filtros_modal.js).
            estable: true,
            secciones: 'catalogo',   // solo bloques, anchos uniformes
            fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/plantillas_pdf') ?>,
            containerId: 'fmBuscadorPDF',
            hiddenInputId: 'inp-buscar',
            placeholder: 'Buscar en todas las columnas...',
            titulo: 'Filtros de plantillas de documentos',
            inputWidth: 320,
            fields: <?= json_encode($filtrosPDF, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
            loadingTarget: '#tbody-plantillas',
            // El listado se pinta en el servidor: se recarga con el filtro en ?b= (sin el ?tipo= antiguo).
            onApply: () => { location.href = '<?= $ruta ?>?b=' + encodeURIComponent(document.getElementById('inp-buscar').value); },
        }).init();
    });
</script>

<!-- Tabla -->
<div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0" style="font-size:0.82rem">
        <thead class="table-light">
            <tr>
                <th style="width:28%">Nombre</th>
                <th style="width:17%">Tipo de Documento</th>
                <th style="width:15%">Banco</th>
                <th style="width:20%">Descripción</th>
                <th class="text-center" style="width:10%">Estado</th>
                <th class="text-center" style="width:10%">Acciones</th>
            </tr>
        </thead>
        <tbody id="tbody-plantillas">
        <?php foreach ($documentos as $d): ?>
            <tr>
                <td>
                    <a class="fw-medium text-decoration-none" href="<?= $ruta . '/' . htmlspecialchars($d['url']) ?>"><?= $d['personalizado'] ? 'Diseño personalizado' : 'Diseño estándar del sistema' ?></a>
                </td>
                <td><?= htmlspecialchars($tiposDoc[$d['tipo']] ?? $d['titulo']) ?></td>
                <td><span class="text-muted">—</span></td>
                <?php
                    $detalle = '';
                    if ($d['personalizado']) {
                        $detalle = 'Modelo ' . $d['modelo']
                            . ($d['cambiado_at'] ? ' · ' . date('d-m-Y H:i:s', strtotime($d['cambiado_at'])) : '')
                            . ($d['cambiado_por'] !== '' ? ' · ' . $d['cambiado_por'] : '');
                    }
                ?>
                <td class="text-muted text-truncate" style="max-width:200px" title="<?= htmlspecialchars($detalle) ?>"><?= htmlspecialchars($detalle) ?></td>
                <td class="text-center">
                    <?php if ($d['personalizado']): ?>
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Personalizado</span>
                    <?php else: ?>
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Estándar</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <a href="<?= $ruta . '/' . htmlspecialchars($d['url']) ?>" class="btn btn-sm <?= $d['personalizado'] ? 'btn-primary' : 'btn-outline-primary' ?>" style="padding:2px 6px;font-size:0.75rem" title="<?= $d['personalizado'] ? 'Ver o cambiar la personalización' : 'Personalizar' ?>">
                        <i class="bi bi-palette"></i>
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($rows) && empty($documentos)): ?>
            <tr><td colspan="6" class="text-center py-5 text-muted">
                <i class="bi bi-file-earmark-pdf fs-3 d-block mb-2"></i>
                <?= $buscarInicial !== '' ? 'No hay resultados con ese filtro.' : 'No hay plantillas. Crea la primera con el botón "Nueva plantilla".' ?>
            </td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <?php
                $activa = (bool)($r['es_activa'] ?? false);
                // Plantilla de un documento que ya no usa el diseñador: no se imprime aunque esté activa.
                $sinUso = in_array($r['tipo_documento'], $tiposBloqueados, true);
                $rowJson = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
            ?>
            <tr data-row="<?= $rowJson ?>">
                <td>
                    <span class="fw-medium"><?= htmlspecialchars($r['nombre']) ?></span>
                    <?php if ($activa && !$sinUso): ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-1" style="font-size:0.7rem">Activa</span>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($tiposDoc[$r['tipo_documento']] ?? $r['tipo_documento']) ?></td>
                <td><?= $r['banco_nombre'] ? htmlspecialchars($r['banco_nombre']) : '<span class="text-muted">—</span>' ?></td>
                <td class="text-muted text-truncate" style="max-width:200px"><?= htmlspecialchars($r['descripcion'] ?? '') ?></td>
                <td class="text-center">
                    <?php if ($sinUso): ?>
                    <span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25" title="Este documento se imprime con el diseño de «Personalizar»; esta plantilla no se usa">No se usa</span>
                    <?php elseif ($activa): ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activa</span>
                    <?php else: ?>
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Borrador</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <div class="d-flex gap-1 justify-content-center">
                        <?php if ($permisos['actualizar'] ?? false): ?>
                        <a href="<?= $ruta ?>?action=disenador&id=<?= (int)$r['id'] ?>"
                           class="btn btn-sm btn-outline-primary" style="padding:2px 6px;font-size:0.75rem" title="Diseñar">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-editar" style="padding:2px 6px;font-size:0.75rem" title="Editar datos">
                            <i class="bi bi-sliders"></i>
                        </button>
                        <?php if (!$activa && $sinUso): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" style="padding:2px 6px;font-size:0.75rem" title="No se puede activar: este documento se diseña con el botón «Personalizar»" disabled>
                            <i class="bi bi-lock"></i>
                        </button>
                        <?php elseif (!$activa): ?>
                        <button type="button" class="btn btn-sm btn-outline-success btn-activar" style="padding:2px 6px;font-size:0.75rem" title="Activar" data-id="<?= (int)$r['id'] ?>">
                            <i class="bi bi-toggle-off"></i>
                        </button>
                        <?php else: ?>
                        <button type="button" class="btn btn-sm btn-outline-warning btn-desactivar" style="padding:2px 6px;font-size:0.75rem" title="Desactivar" data-id="<?= (int)$r['id'] ?>">
                            <i class="bi bi-toggle-on"></i>
                        </button>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($permisos['eliminar'] ?? false): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-eliminar" style="padding:2px 6px;font-size:0.75rem" title="Eliminar" data-id="<?= (int)$r['id'] ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<p class="text-muted small mt-2 mb-0">Los documentos que no aparecen aquí, o que solo tienen plantillas en borrador, se imprimen con el diseño estándar del sistema.</p>

<!-- Paginación -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-content-center gap-2 mt-3">
    <?php if ($page > 1): ?>
    <a href="<?= $ruta ?>?b=<?= urlencode($buscarInicial) ?>&page=<?= $page - 1 ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-chevron-left"></i></a>
    <?php endif; ?>
    <span class="btn btn-sm disabled">Página <?= $page ?> de <?= $totalPages ?></span>
    <?php if ($page < $totalPages): ?>
    <a href="<?= $ruta ?>?b=<?= urlencode($buscarInicial) ?>&page=<?= $page + 1 ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-chevron-right"></i></a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Modal Nueva Plantilla -->
<?php if ($permisos['crear'] ?? false): ?>
<div class="modal fade" id="modalNueva" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-plus-circle text-danger"></i> Nueva plantilla</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Tipo de documento <span class="text-danger">*</span></label>
                    <select id="new-tipo" class="form-select form-select-sm" style="height:28px;font-size:0.85rem;padding:2px 8px">
                        <?php foreach (array_diff_key($tiposDoc, array_flip($tiposBloqueados)) as $k => $v): ?>
                        <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label d-block">¿De dónde parte?</label>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="new-origen" id="new-origen-original" value="original" checked>
                        <label class="form-check-label small" for="new-origen-original">
                            Plantilla original del sistema <span id="new-origen-sinseed" class="text-muted" style="display:none">(no disponible para este tipo; se creará en blanco)</span>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="new-origen" id="new-origen-blanco" value="blanco">
                        <label class="form-check-label small" for="new-origen-blanco">En blanco</label>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Nombre <span class="text-danger">*</span></label>
                    <input type="text" id="new-nombre" class="form-control form-control-sm" placeholder="Ej: Factura estándar empresa" style="height:28px;font-size:0.85rem">
                </div>
                <div class="mb-2" id="new-banco-wrap" style="display:none">
                    <label class="form-label">Banco <span class="text-muted small">(opcional; en blanco = genérica de la empresa)</span></label>
                    <select id="new-banco" class="form-select form-select-sm" style="height:28px;font-size:0.85rem;padding:2px 8px">
                        <option value="">— Genérica de la empresa —</option>
                        <?php foreach ($bancos as $b): ?>
                        <option value="<?= (int)($b['id'] ?? 0) ?>"><?= htmlspecialchars($b['nombre_banco'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Descripción</label>
                    <input type="text" id="new-descripcion" class="form-control form-control-sm" placeholder="Descripción opcional" style="height:28px;font-size:0.85rem">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger btn-sm" id="btn-crear-plantilla"><i class="bi bi-check-lg"></i> Crear</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal Editar Plantilla -->
<?php if ($permisos['actualizar'] ?? false): ?>
<div class="modal fade" id="modalEditar" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-sliders"></i> Editar plantilla</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="edit-id">
                <div class="mb-2">
                    <label class="form-label">Tipo de documento <span class="text-danger">*</span></label>
                    <select id="edit-tipo" class="form-select form-select-sm" style="height:28px;font-size:0.85rem;padding:2px 8px">
                        <?php foreach ($tiposDoc as $k => $v): ?>
                        <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Nombre <span class="text-danger">*</span></label>
                    <input type="text" id="edit-nombre" class="form-control form-control-sm" style="height:28px;font-size:0.85rem">
                </div>
                <div class="mb-2" id="edit-banco-wrap" style="display:none">
                    <label class="form-label">Banco <span class="text-muted small">(opcional; en blanco = genérica de la empresa)</span></label>
                    <select id="edit-banco" class="form-select form-select-sm" style="height:28px;font-size:0.85rem;padding:2px 8px">
                        <option value="">— Genérica de la empresa —</option>
                        <?php foreach ($bancos as $b): ?>
                        <option value="<?= (int)($b['id'] ?? 0) ?>"><?= htmlspecialchars($b['nombre_banco'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Descripción</label>
                    <input type="text" id="edit-descripcion" class="form-control form-control-sm" style="height:28px;font-size:0.85rem">
                </div>
            </div>
            <div class="modal-footer d-flex justify-content-between">
                <?php if ($permisos['eliminar'] ?? false): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" id="btn-eliminar-desde-modal"><i class="bi bi-trash"></i> Eliminar</button>
                <?php else: ?>
                <div></div>
                <?php endif; ?>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-guardar-edicion"><i class="bi bi-check-lg"></i> Guardar</button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const RUTA = '<?= $ruta ?>';
    const TIPOS_CON_SEED = <?= json_encode(array_values($tiposConSeed)) ?>;

    // Si el tipo elegido no tiene plantilla original registrada, deshabilita esa
    // opción y fuerza "En blanco" (solo aplica al modal de creación).
    function toggleOrigenDisponible() {
        const tipo = document.getElementById('new-tipo')?.value;
        const tieneSeed = TIPOS_CON_SEED.includes(tipo);
        const radioOriginal = document.getElementById('new-origen-original');
        const nota = document.getElementById('new-origen-sinseed');
        if (!radioOriginal || !nota) return;
        radioOriginal.disabled = !tieneSeed;
        nota.style.display = tieneSeed ? 'none' : '';
        if (!tieneSeed) document.getElementById('new-origen-blanco').checked = true;
    }
    document.getElementById('new-tipo')?.addEventListener('change', toggleOrigenDisponible);
    toggleOrigenDisponible();

    async function ajaxPost(accion, body) {
        const fd = new FormData();
        fd.append('action', accion);
        for (const [k, v] of Object.entries(body)) fd.append(k, v);
        const res = await fetch(RUTA, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return res.json();
    }

    function toast(msg, tipo = 'success') {
        const el = document.createElement('div');
        el.className = `alert alert-${tipo} alert-dismissible fade show position-fixed bottom-0 end-0 m-3`;
        el.style.zIndex = 9999;
        el.innerHTML = msg + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 3500);
    }

    // Muestra el selector de Banco solo para tipo_documento = 'cheque'.
    function toggleBancoWrap(selTipoId, wrapId) {
        const sel  = document.getElementById(selTipoId);
        const wrap = document.getElementById(wrapId);
        if (!sel || !wrap) return;
        wrap.style.display = (sel.value === 'cheque') ? '' : 'none';
    }
    document.getElementById('new-tipo')?.addEventListener('change', () => toggleBancoWrap('new-tipo', 'new-banco-wrap'));
    document.getElementById('edit-tipo')?.addEventListener('change', () => toggleBancoWrap('edit-tipo', 'edit-banco-wrap'));

    // Crear plantilla
    document.getElementById('btn-crear-plantilla')?.addEventListener('click', async () => {
        const tipo   = document.getElementById('new-tipo').value;
        const nom    = document.getElementById('new-nombre').value.trim();
        const desc   = document.getElementById('new-descripcion').value.trim();
        const banco  = document.getElementById('new-banco')?.value || '';
        const origen = document.querySelector('input[name="new-origen"]:checked')?.value || 'original';
        if (!nom) { toast('El nombre es obligatorio.', 'danger'); return; }

        const r = await ajaxPost('store', { tipo_documento: tipo, nombre: nom, descripcion: desc, id_banco: banco, origen });
        if (r.ok) {
            toast(r.mensaje);
            setTimeout(() => location.reload(), 800);
        } else {
            toast(r.mensaje, 'danger');
        }
    });

    // Abrir modal editar
    document.querySelectorAll('.btn-editar').forEach(btn => {
        btn.addEventListener('click', () => {
            const row = JSON.parse(btn.closest('tr').dataset.row);
            document.getElementById('edit-id').value          = row.id;
            document.getElementById('edit-tipo').value        = row.tipo_documento;
            document.getElementById('edit-nombre').value      = row.nombre;
            document.getElementById('edit-descripcion').value = row.descripcion || '';
            const selBanco = document.getElementById('edit-banco');
            if (selBanco) selBanco.value = row.id_banco || '';
            toggleBancoWrap('edit-tipo', 'edit-banco-wrap');
            const btnElModal = document.getElementById('btn-eliminar-desde-modal');
            if (btnElModal) btnElModal.dataset.id = row.id;
            new bootstrap.Modal(document.getElementById('modalEditar')).show();
        });
    });

    // Guardar edición
    document.getElementById('btn-guardar-edicion')?.addEventListener('click', async () => {
        const id    = document.getElementById('edit-id').value;
        const tipo  = document.getElementById('edit-tipo').value;
        const nom   = document.getElementById('edit-nombre').value.trim();
        const desc  = document.getElementById('edit-descripcion').value.trim();
        const banco = document.getElementById('edit-banco')?.value || '';
        if (!nom) { toast('El nombre es obligatorio.', 'danger'); return; }

        const r = await ajaxPost('update', { id, tipo_documento: tipo, nombre: nom, descripcion: desc, id_banco: banco });
        if (r.ok) {
            toast(r.mensaje);
            setTimeout(() => location.reload(), 800);
        } else {
            toast(r.mensaje, 'danger');
        }
    });

    // Activar
    document.querySelectorAll('.btn-activar').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('¿Activar esta plantilla? Se desactivará la plantilla activa actual para este tipo de documento y banco (si aplica).')) return;
            const r = await ajaxPost('activar', { id: btn.dataset.id });
            if (r.ok) { toast(r.mensaje); setTimeout(() => location.reload(), 800); }
            else toast(r.mensaje, 'danger');
        });
    });

    // Desactivar
    document.querySelectorAll('.btn-desactivar').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('¿Desactivar esta plantilla? Se usará el diseño por defecto del sistema.')) return;
            const r = await ajaxPost('desactivar', { id: btn.dataset.id });
            if (r.ok) { toast(r.mensaje); setTimeout(() => location.reload(), 800); }
            else toast(r.mensaje, 'danger');
        });
    });

    // Eliminar desde tabla
    document.querySelectorAll('.btn-eliminar').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('¿Eliminar esta plantilla? Esta acción no se puede deshacer.')) return;
            const r = await ajaxPost('delete', { id: btn.dataset.id });
            if (r.ok) { toast(r.mensaje); setTimeout(() => location.reload(), 800); }
            else toast(r.mensaje, 'danger');
        });
    });

    // Eliminar desde modal editar
    document.getElementById('btn-eliminar-desde-modal')?.addEventListener('click', async () => {
        const id = document.getElementById('btn-eliminar-desde-modal').dataset.id;
        if (!confirm('¿Eliminar esta plantilla? Esta acción no se puede deshacer.')) return;
        const r = await ajaxPost('delete', { id });
        if (r.ok) { toast(r.mensaje); setTimeout(() => location.reload(), 800); }
        else toast(r.mensaje, 'danger');
    });

    // El buscador (FiltrosModal) recarga la página con ?b=… al aplicar filtros.
})();
</script>
