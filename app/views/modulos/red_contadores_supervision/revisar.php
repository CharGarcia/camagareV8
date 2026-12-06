<?php
/**
 * Revisión de una tarea de la Red por el supervisor de CMG (layout estándar). Ve la empresa
 * real y decide lo por revisar y también lo devuelto (última palabra).
 *
 * @var string      $titulo
 * @var array       $rev
 * @var string      $empresa
 * @var array|null  $aviso
 * @var string      $urlResolver
 * @var string      $urlVolver
 * @var bool        $esSupervisor
 * @var array       $perm
 */
use App\Helpers\RedContadores;

$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$t = $rev['tarea'];
if (empty($perm['actualizar'])) {
    // Sin permiso de modificar: solo consulta (el servidor también lo bloquea).
    foreach ($rev['items'] as &$it) {
        $it['puede_decidir'] = false;
    }
    unset($it);
}
?>
<div class="container-fluid py-3" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-0 fw-bold"><i class="bi bi-clipboard-check me-2 text-primary"></i><?= $e($titulo) ?></h5>
            <div class="small text-secondary">
                <?= $e(RedContadores::etiquetaTrabajo((string) $t['tipo'])) ?> · <?= $e($empresa) ?> (<?= $e($t['seudonimo'] ?? '') ?>)
                · Hizo: <?= $e($t['contador_nombres'] ?? '—') ?>
                · Revisa: <?= $e($t['revisor_nombres'] ?? 'Supervisor CMG') ?>
                · <?= RedContadores::badgeEstado((string) $t['estado']) ?>
            </div>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="<?= $e($urlVolver) ?>"><i class="bi bi-arrow-left me-1"></i>Solicitudes</a>
    </div>
    <?php if ($aviso): ?>
        <div class="alert alert-<?= ($aviso['tipo'] ?? '') === 'success' ? 'success' : 'danger' ?> rounded-3"><?= $e($aviso['msg'] ?? '') ?></div>
    <?php endif; ?>
    <div class="alert alert-light border rounded-3 small">
        <i class="bi bi-info-circle me-1"></i>Como supervisor decides lo que está por revisar y también lo devuelto (si quien lo hizo no está de acuerdo).
        Aprobar registra el documento en la empresa y genera su asiento; rechazar lo anula.
    </div>
    <?php require MVC_APP . '/views/red_contadores/_revision.php'; ?>
</div>
