<?php

/** @var string $titulo */
/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $rows */
/** @var string $buscar */

$base = BASE_URL;
$urlBase = $base . '/' . $rutaModulo;
$rows = $rows ?? [];
$buscar = $buscar ?? '';
?>

<style>
    .afc-scroll { max-height: calc(100dvh - 240px); overflow-y: auto; }
    .afc-scroll thead th { position: sticky; top: 0; z-index: 1; background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; }
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-diagram-3 me-1 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
    <div class="d-flex gap-2">
        <?php if ($perm['crear']): ?>
            <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm" onclick="AFC_abrirModal()">
                <i class="bi bi-plus-lg me-1"></i> Nueva Categoría
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <?php
        // Buscador estándar (FiltrosModal): texto libre + embudo + filtros fijados por el usuario.
        // Las claves deben existir en ActivoFijoCategoriaRepository::getListado().
        $filtrosAFC = [
            ['tab' => 'Categoría', 'key' => 'nombre',        'label' => 'Nombre',                 'icon' => 'bi-diagram-3',      'type' => 'text',         'grupo' => 'Categoría'],
            ['tab' => 'Categoría', 'key' => 'porcentaje',    'label' => '% anual de depreciación', 'icon' => 'bi-percent',        'type' => 'number_range', 'grupo' => 'Categoría'],
            ['tab' => 'Categoría', 'key' => 'observaciones', 'label' => 'Observaciones',          'icon' => 'bi-chat-left-text', 'type' => 'text',         'grupo' => 'Categoría'],
            ['tab' => 'Categoría', 'key' => 'estado',        'label' => 'Estado',                 'icon' => 'bi-flag',           'type' => 'select',       'grupo' => 'Categoría', 'options' => [
                ['v' => 'true',  'l' => 'Activa'],
                ['v' => 'false', 'l' => 'Inactiva'],
            ]],
        ];
        ?>
        <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
        <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
        <div id="fmBuscadorAFC"></div>
        <?php // El JS del módulo (AFC_buscar) lee el filtro serializado de este input oculto. ?>
        <input type="hidden" id="txtBuscarAFC" value="<?= htmlspecialchars($buscar) ?>">
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (!window.FiltrosModal) return;
                new FiltrosModal({
                    // Barra personalizable por usuario: filtros fijados (filtros_modal.js).
                    estable: true,
                    secciones: 'catalogo',   // solo bloques, anchos uniformes
                    fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/activos_fijos_categorias') ?>,
                    containerId: 'fmBuscadorAFC',
                    hiddenInputId: 'txtBuscarAFC',
                    placeholder: 'Buscar en todas las columnas...',
                    titulo: 'Filtros de categorías de activos fijos',
                    inputWidth: 320,
                    fields: <?= json_encode($filtrosAFC, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                    loadingTarget: '#tbodyAFC',
                    onApply: () => window.AFC_buscar && window.AFC_buscar(),
                }).init();
            });
        </script>
    </div>

    <div class="card-body p-0">
        <div class="afc-scroll w-100">
            <table class="table table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" data-col="nombre">Categoría</th>
                        <th class="text-end" data-col="porcentaje">% Anual</th>
                        <th data-col="observaciones">Observaciones</th>
                        <th class="text-center pe-3" data-col="estado">Estado</th>
                    </tr>
                </thead>
                <tbody id="tbodyAFC">
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="4" class="text-center py-5 text-muted"><i class="bi bi-diagram-3 fs-3 d-block mb-2"></i>No hay categorías registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            // Postgres vía PDO devuelve boolean como 't'/'f': empty('f') sería false, hay que comparar explícito.
                            $estadoActivo = ($r['estado'] === true || $r['estado'] === 't' || $r['estado'] === '1' || $r['estado'] === 1);
                            $estCls = $estadoActivo ? 'bg-success bg-opacity-10 text-success border-success' : 'bg-secondary bg-opacity-10 text-secondary border-secondary';
                            $estTxt = $estadoActivo ? 'Activa' : 'Inactiva';
                            ?>
                            <tr role="button" onclick="AFC_abrirModal(<?= (int) $r['id'] ?>)">
                                <td class="ps-3" data-col="nombre"><?= htmlspecialchars($r['nombre']) ?></td>
                                <td class="text-end" data-col="porcentaje"><?= number_format((float) $r['porcentaje_depreciacion_anual'], 2) ?>%</td>
                                <td data-col="observaciones"><?= htmlspecialchars((string) ($r['observaciones'] ?? '')) ?></td>
                                <td class="text-center pe-3" data-col="estado"><span class="badge <?= $estCls ?> border border-opacity-25"><?= $estTxt ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Categoría -->
<div class="modal fade" id="modalAFC" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-diagram-3 text-primary me-2"></i><span id="afcModalTitulo">Nueva Categoría de Activos Fijos</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formAFC">
                <input type="hidden" name="id" id="afc-id" value="">
                <div class="modal-body p-3">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Nombre de la Categoría</label>
                            <input type="text" name="nombre" id="afc-nombre" class="form-control form-control-sm" placeholder="Ej. Equipo de Cómputo" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">% Depreciación Anual</label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.01" min="0" max="100" name="porcentaje_depreciacion_anual" id="afc-porcentaje" class="form-control text-end" placeholder="10.00" required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                    <p class="text-muted small mt-3 mb-0">
                        <i class="bi bi-info-circle me-1"></i>Las cuentas contables (Activo, Depreciación Acumulada y Gasto por Depreciación)
                        se configuran en cada activo fijo, no en la categoría.
                    </p>
                    <div class="row g-3 mt-1">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Observaciones</label>
                            <input type="text" name="observaciones" id="afc-observaciones" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="estado" id="afc-estado" checked>
                                <label class="form-check-label small fw-bold" for="afc-estado">Categoría activa</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                    <button type="button" id="afc-btn-eliminar" class="btn btn-outline-danger btn-sm d-none" onclick="window.AFC_eliminar()">
                        <i class="bi bi-trash me-1"></i> Eliminar
                    </button>
                    <div class="ms-auto d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                        <button type="button" id="afc-btn-guardar" class="btn btn-primary btn-sm px-4" onclick="window.AFC_guardar()">
                            <i class="bi bi-check-lg me-1"></i> Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.AFC_URL_BASE = '<?= $urlBase ?>';
    window.AFC_PERM = <?= json_encode($perm) ?>;
</script>
<script src="<?= rtrim(BASE_URL, '/') ?>/js/modulos/activos_fijos_categorias.js?v=<?= asset_ver('/js/modulos/activos_fijos_categorias.js') ?>"></script>
