<?php
/**
 * Registros de una tarea de la Red para revisar (pieza común: panel del revisor y pantalla
 * del supervisor). Cada registro muestra el documento completo (líneas y formas de pago) y,
 * si se puede decidir, el formulario Aprobar / Devolver / Rechazar.
 *
 * @var array  $rev           RedRevisionService::getRevision()
 * @var string $urlResolver   POST de la decisión
 * @var bool   $esSupervisor
 */
use App\Helpers\RedContadores;

$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$dinero = static fn ($v): string => '$' . number_format((float) $v, 2, ',', '.');
$fecha = static fn ($v, string $f = 'd-m-Y'): string => $v ? date($f, strtotime((string) $v)) : '';
$tRev = $rev['tarea'];
$cnt = $rev['conteo'];
?>
<div class="d-flex flex-wrap gap-2 mb-3 small">
    <?php foreach (RedContadores::ESTADOS_ITEM as $k => [$txt, $color]): ?>
        <span class="badge bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> border border-<?= $color ?> border-opacity-25 fw-medium">
            <?= $h($txt) ?>: <?= (int) ($cnt[$k] ?? 0) ?>
        </span>
    <?php endforeach; ?>
</div>

<?php if (!$rev['abierta_a_revision']): ?>
    <div class="alert alert-light border rounded-3 small">
        <i class="bi bi-info-circle me-1"></i>La tarea está «<?= $h(RedContadores::etiquetaEstado((string) $tRev['estado'])) ?>»: por ahora no hay nada que decidir.
    </div>
<?php endif; ?>

<?php if ($rev['items'] === []): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center py-5 text-muted">
        <i class="bi bi-inbox fs-2 d-block mb-2"></i>Esta tarea todavía no tiene registros.
    </div></div>
<?php endif; ?>

<?php foreach ($rev['items'] as $it):
    $esIngreso = $it['tabla'] === 'ingresos_cabecera';
    $campoMonto = $esIngreso ? 'monto_cobrado' : 'monto_pagado';
    $campoForma = $esIngreso ? 'forma_cobro_nombre' : 'forma_pago_nombre';
?>
    <div class="card border-0 shadow-sm mb-3" id="item-<?= (int) $it['id'] ?>">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-semibold"><?= $esIngreso ? 'Ingreso' : 'Egreso' ?> <?= $h($it['numero'] ?? '') ?></span>
                <span class="text-secondary small">· <?= $h($fecha($it['fecha'])) ?> · <?= $h($it['contraparte'] ?? '') ?></span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="fw-semibold"><?= $h($dinero($it['monto'] ?? 0)) ?></span>
                <?= RedContadores::badgeItem((string) $it['estado_revision']) ?>
            </div>
        </div>
        <div class="card-body p-3 small">
            <div class="text-secondary mb-2">
                <?= $h($it['tipo_documento'] ?? '') ?><?php if ($it['concepto'] !== ''): ?> · Concepto: <?= $h($it['concepto']) ?><?php endif; ?>
                · Documento: <?= $h(RedContadores::etiquetaEstadoDocumento((string) ($it['estado_documento'] ?? ''))) ?>
            </div>
            <?php if ($it['observaciones_documento'] !== ''): ?>
                <div class="mb-2" style="white-space:pre-line"><span class="text-secondary">Observaciones:</span> <?= $h($it['observaciones_documento']) ?></div>
            <?php endif; ?>

            <?php if ($it['detalles'] !== []): ?>
                <div class="table-responsive mb-2">
                    <table class="table table-sm table-bordered mb-0 align-middle" data-sin-marca-anulado>
                        <thead class="table-light"><tr>
                            <th>Documento</th><th>Descripción</th><th>Cuenta</th><th class="text-end"><?= $esIngreso ? 'Cobrado' : 'Pagado' ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($it['detalles'] as $d): ?>
                            <tr>
                                <td><?= $h(trim(($d['tipo_documento'] ?? '') . ' ' . ($d['numero_documento'] ?? ''))) ?></td>
                                <td><?= $h($d['descripcion'] ?? ($d['cliente_nombre'] ?? '')) ?></td>
                                <td><?= $h(trim(($d['cuenta_codigo'] ?? '') . ' ' . ($d['cuenta_nombre'] ?? ''))) ?></td>
                                <td class="text-end"><?= $h($dinero($d[$campoMonto] ?? 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($it['pagos'] !== []): ?>
                <div class="table-responsive mb-2">
                    <table class="table table-sm table-bordered mb-0 align-middle" data-sin-marca-anulado>
                        <thead class="table-light"><tr>
                            <th><?= $esIngreso ? 'Forma de cobro' : 'Forma de pago' ?></th><th>Referencia</th><th class="text-end">Monto</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($it['pagos'] as $p): ?>
                            <tr>
                                <td><?= $h($p[$campoForma] ?? '') ?><?= !empty($p['banco_nombre']) ? ' · ' . $h($p['banco_nombre']) : '' ?></td>
                                <td><?= $h(trim(($p['referencia'] ?? '') . (!empty($p['numero_cheque']) ? ' Cheque ' . $p['numero_cheque'] : ''))) ?></td>
                                <td class="text-end"><?= $h($dinero($p['monto'] ?? 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if (!empty($it['observacion'])): ?>
                <div class="border rounded-3 px-2 py-1 mb-2 bg-light" style="white-space:pre-line">
                    <span class="text-secondary">Observación de la revisión<?= !empty($it['revisado_por_nombre']) ? ' (' . $h($it['revisado_por_nombre']) . ')' : '' ?><?= !empty($it['revisado_at']) ? ' · ' . $h($fecha($it['revisado_at'], 'd-m-Y H:i:s')) : '' ?>:</span>
                    <?= $h($it['observacion']) ?>
                </div>
            <?php endif; ?>

            <?php if ($it['puede_decidir']): ?>
                <form method="post" action="<?= $h($urlResolver) ?>" class="border-top pt-2 mt-2">
                    <input type="hidden" name="id_tarea" value="<?= (int) $tRev['id'] ?>">
                    <input type="hidden" name="id_item" value="<?= (int) $it['id'] ?>">
                    <label class="form-label d-block mb-1" for="obs-<?= (int) $it['id'] ?>">Observación <span class="text-secondary fw-normal">(obligatoria para devolver o rechazar)</span></label>
                    <textarea class="form-control form-control-sm mb-2" id="obs-<?= (int) $it['id'] ?>" name="observacion" rows="2" maxlength="1000"
                              placeholder="Qué hay que corregir, o por qué se rechaza"></textarea>
                    <div class="d-flex flex-wrap gap-2 justify-content-end">
                        <button type="submit" name="decision" value="rechazar" class="btn btn-sm btn-outline-dark"
                                onclick="return confirm('¿Rechazar este registro? El documento se anulará y no se podrá recuperar.');">
                            <i class="bi bi-x-octagon me-1"></i>Rechazar
                        </button>
                        <button type="submit" name="decision" value="devolver" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-arrow-return-left me-1"></i>Devolver para corregir
                        </button>
                        <button type="submit" name="decision" value="aprobar" class="btn btn-sm btn-success">
                            <i class="bi bi-check2-circle me-1"></i>Aprobar
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
