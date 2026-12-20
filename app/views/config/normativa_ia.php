<?php
/**
 * Normativa para la IA (/config/normativa-ia, solo nivel 3): biblioteca global de normas que cita
 * el Asistente IA de Estados Financieros. Subir (PDF o texto), ver fragmentos, probar la búsqueda,
 * dar de baja / reactivar y eliminar.
 *
 * @var bool  $disponible
 * @var array $documentos
 * @var array $marcos
 */

$base = rtrim(BASE_URL, '/');
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$f = fn($d) => $d ? date('d-m-Y', strtotime((string) $d)) : '';
$estados = [
    'listo' => ['Vigente', 'success'],
    'baja'  => ['De baja', 'secondary'],
    'error' => ['Error', 'danger'],
];
?>
<div class="container-fluid px-3 px-lg-4 py-3" style="max-width: 1200px;">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="mb-0 fw-bold"><i class="bi bi-journal-bookmark me-1 text-primary"></i> Normativa para la IA</h5>
        <div class="d-flex gap-2">
            <?php if ($disponible): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalNormativa">
                <i class="bi bi-plus-lg me-1"></i> Nuevo documento
            </button>
            <?php endif; ?>
            <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Volver</a>
        </div>
    </div>

<?php if (!$disponible): ?>
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1"></i>
        Falta aplicar en la base el SQL <code>database/2026-12-19_asistente_ajustes_eeff_fase3.sql</code>.
    </div>
</div>
<?php return; endif; ?>

    <div class="alert alert-info bg-info bg-opacity-10 border-info border-opacity-25 py-2 px-3 small">
        <i class="bi bi-info-circle me-1"></i>
        El <strong>Asistente IA de Estados Financieros</strong> solo cita normas que estén aquí y que rijan a la fecha del asiento.
        Sin una cita, la propuesta de ajuste sale en amarillo («sin cita normativa»). Es una biblioteca única para todas las empresas:
        los documentos NIIF se usan según el marco contable de cada empresa (Datos societarios); los tributarios y societarios, siempre.
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body p-2">
            <form id="ni-probar" class="d-flex flex-wrap align-items-start gap-2">
                <div style="width:420px"><label class="form-label small d-block mb-1">Probar la búsqueda (como la hará la IA)</label>
                    <input type="text" class="form-control form-control-sm" name="q" maxlength="300" placeholder="p. ej. corrección de errores de períodos anteriores"></div>
                <div style="width:130px"><label class="form-label small d-block mb-1">A la fecha</label>
                    <input type="date" class="form-control form-control-sm" name="fecha" value="<?= date('Y-m-d') ?>"></div>
                <div style="width:200px"><label class="form-label small d-block mb-1">Marco de la empresa</label>
                    <select class="form-select form-select-sm" name="marco"><option value="">Todos</option>
                        <option value="NIIF_PYMES">NIIF para las PYMES</option><option value="NIIF_COMPLETAS">NIIF completas</option></select></div>
                <div><label class="form-label small d-block mb-1">&nbsp;</label>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Mostrar</button></div>
            </form>
            <div id="ni-resultados" class="small mt-2"></div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="normativa-scroll" style="overflow-x:auto;">
                <table class="table table-sm table-hover mb-0 small align-middle">
                    <thead class="table-light"><tr>
                        <th>Documento</th><th>Fuente</th><th>Marco</th><th>Vigencia</th>
                        <th class="text-end">Fragmentos</th><th>Estado</th><th>Cargado</th><th class="text-end">Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$documentos): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Todavía no hay documentos. Cargue la NIIF para las PYMES, NIC 1, 7, 8 y 12, la LORTI y su Reglamento, y las resoluciones que use.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($documentos as $d): [$etq, $col] = $estados[$d['estado']] ?? [$d['estado'], 'secondary']; ?>
                        <tr data-anulado="0">
                            <td><strong><?= $h($d['titulo']) ?></strong><?= $d['version'] ? ' <span class="text-muted">(' . $h($d['version']) . ')</span>' : '' ?>
                                <?= $d['observaciones'] ? '<div class="text-muted" style="font-size:.7rem">' . $h($d['observaciones']) . '</div>' : '' ?></td>
                            <td><?= $h($d['fuente']) ?></td>
                            <td><?= $h($marcos[$d['marco']] ?? $d['marco']) ?></td>
                            <td class="text-nowrap"><?= $f($d['vigente_desde']) ?><?= $d['vigente_hasta'] ? ' → ' . $f($d['vigente_hasta']) : ' → vigente' ?></td>
                            <td class="text-end"><?= (int) $d['fragmentos'] ?><?= $d['paginas'] ? ' <span class="text-muted">/ ' . (int) $d['paginas'] . ' pág.</span>' : '' ?></td>
                            <td><span class="badge bg-<?= $col ?> bg-opacity-10 text-<?= $col ?> border border-<?= $col ?>"><?= $h($etq) ?></span></td>
                            <td class="text-nowrap"><?= $h(date('d-m-Y H:i:s', strtotime((string) $d['created_at']))) ?><div class="text-muted" style="font-size:.7rem"><?= $h($d['creado_por'] ?? '') ?></div></td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary py-0" data-ni-ver="<?= (int) $d['id'] ?>" title="Ver fragmentos"><i class="bi bi-eye"></i></button>
                                <?php if ($d['estado'] === 'listo'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-warning py-0" data-ni-accion="baja" data-id="<?= (int) $d['id'] ?>" title="Dar de baja (deja de citarse)"><i class="bi bi-pause-circle"></i></button>
                                <?php elseif ($d['estado'] === 'baja'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-success py-0" data-ni-accion="reactivar" data-id="<?= (int) $d['id'] ?>" title="Reactivar"><i class="bi bi-play-circle"></i></button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0" data-ni-accion="eliminar" data-id="<?= (int) $d['id'] ?>" title="Eliminar"><i class="bi bi-trash"></i></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNormativa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="ni-form" enctype="multipart/form-data">
            <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-journal-plus me-1"></i>Nuevo documento de normativa</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body small">
                <div class="row g-2">
                    <div class="col-md-8"><label class="form-label mb-1">Título *</label>
                        <input type="text" class="form-control form-control-sm" name="titulo" maxlength="300" required placeholder="p. ej. NIIF para las PYMES — Sección 10 Políticas, estimaciones y errores"></div>
                    <div class="col-md-4"><label class="form-label mb-1">Versión</label>
                        <input type="text" class="form-control form-control-sm" name="version" maxlength="100" placeholder="p. ej. 2015 / última reforma 2024"></div>
                    <div class="col-md-5"><label class="form-label mb-1">Fuente *</label>
                        <input type="text" class="form-control form-control-sm" name="fuente" maxlength="200" required list="ni-fuentes" placeholder="NIIF para las PYMES, LORTI, Resolución SRI…">
                        <datalist id="ni-fuentes"><option value="NIIF para las PYMES"><option value="NIC"><option value="LORTI"><option value="Reglamento a la LORTI"><option value="Resolución SRI"><option value="Ley de Compañías"><option value="Resolución Superintendencia de Compañías"></datalist></div>
                    <div class="col-md-3"><label class="form-label mb-1">Marco *</label>
                        <select class="form-select form-select-sm" name="marco" required><option value="">Elija…</option>
                        <?php foreach ($marcos as $k => $v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-2"><label class="form-label mb-1">Rige desde *</label>
                        <input type="date" class="form-control form-control-sm" name="vigente_desde" required></div>
                    <div class="col-md-2"><label class="form-label mb-1">Hasta</label>
                        <input type="date" class="form-control form-control-sm" name="vigente_hasta"></div>
                    <div class="col-12"><label class="form-label mb-1">Archivo PDF (con texto, no escaneado; hasta 25 MB)</label>
                        <input type="file" class="form-control form-control-sm" name="archivo" accept="application/pdf"></div>
                    <div class="col-12"><label class="form-label mb-1">…o pegue el texto</label>
                        <textarea class="form-control form-control-sm" name="texto" rows="6" placeholder="Si no sube un PDF, pegue aquí el texto de la norma (mínimo 200 caracteres)."></textarea></div>
                    <div class="col-12"><label class="form-label mb-1">Observaciones</label>
                        <input type="text" class="form-control form-control-sm" name="observaciones" maxlength="2000" placeholder="Origen del texto, quién lo revisó…"></div>
                </div>
                <div class="text-muted mt-2">El texto se divide en fragmentos con la referencia del artículo o sección detectada. Revise la vista previa (<i class="bi bi-eye"></i>) después de cargar.</div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-primary" id="ni-guardar"><i class="bi bi-upload me-1"></i>Cargar</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalNormativaFragmentos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-eye me-1"></i>Primeros fragmentos</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body small" id="ni-fragmentos"></div>
    </div></div>
</div>

<script>window.NI_URL = <?= json_encode($base . '/config/normativa-ia') ?>;</script>
<script src="<?= $base ?>/js/config/normativa_ia.js?v=<?= asset_ver('/js/config/normativa_ia.js') ?>"></script>
