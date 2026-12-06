<?php
/**
 * Supervisión de la Red fuera de la empresa administradora (CMG).
 * @var string $titulo
 * @var string $mensaje
 */
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-person-badge"></i> <?= htmlspecialchars($titulo) ?></h5>
</div>
<div class="card border-0 shadow-sm rounded-3">
    <div class="card-body text-center py-5 text-muted">
        <i class="bi bi-shield-lock fs-2 d-block mb-2"></i>
        <div class="fw-medium"><?= htmlspecialchars($mensaje) ?></div>
        <?php if (empty($sinPista)): ?><div class="small mt-1">Cambia a esa empresa desde el selector de empresas para supervisar la Red.</div><?php endif; ?>
    </div>
</div>
