<?php
/** @var array $usuario */
/** @var string|null $error */
/** @var string|null $exito */
$base = BASE_URL ?? '/sistema/public';
$error = $error ?? null;
$exito = $exito ?? null;
$usuario = $usuario ?? [];
$nivelTexto = match ((int)($usuario['nivel'] ?? 1)) {
    3 => 'Super administrador',
    2 => 'Administrador',
    default => 'Usuario',
};
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-0"><i class="bi bi-person-circle"></i> Mi perfil</h5>
        <p class="text-muted mb-0 small">Actualiza tu información personal (excepto el nivel).</p>
    </div>
    <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver</a>
</div>

<?php if ($exito): ?>
<div class="alert alert-success alert-dismissible fade show">
    <i class="bi bi-check-circle"></i> <?= htmlspecialchars($exito) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php
// Tres columnas: Mi perfil | Red Contable | Asistente por WhatsApp (en pantallas angostas, una debajo de otra).
$whatsapp = $whatsapp ?? null;
?>
<div class="row g-3 align-items-stretch">
<div class="col-12 col-lg-4">
<div class="card shadow-sm h-100">
    <div class="card-body">
        <div class="fw-bold mb-3"><i class="bi bi-person-vcard text-primary me-1"></i>Mis datos</div>
        <form method="POST" action="<?= $base ?>/perfil/guardar">
            <div class="mb-3">
                <label for="nombre" class="form-label">Nombre <span class="text-danger">*</span></label>
                <input type="text" id="nombre" name="nombre" class="form-control" required
                       value="<?= htmlspecialchars($usuario['nombre'] ?? '') ?>" placeholder="Tu nombre completo">
            </div>
            <div class="mb-3">
                <label for="cedula" class="form-label">Cédula <span class="text-danger">*</span></label>
                <input type="text" id="cedula" name="cedula" class="form-control" required
                       value="<?= htmlspecialchars($usuario['cedula'] ?? '') ?>" placeholder="Número de cédula">
            </div>
            <div class="mb-3">
                <label for="mail" class="form-label">Correo electrónico</label>
                <input type="email" id="mail" name="mail" class="form-control"
                       value="<?= htmlspecialchars($usuario['mail'] ?? '') ?>" placeholder="correo@ejemplo.com">
            </div>
            <div class="mb-3">
                <label class="form-label text-muted">Nivel</label>
                <input type="text" class="form-control bg-light" readonly
                       value="<?= htmlspecialchars($nivelTexto) ?>">
                <small class="text-muted">El nivel no puede ser modificado desde aquí.</small>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Guardar cambios
                </button>
                <a href="<?= $base ?>/auth/cambiar-clave" class="btn btn-outline-warning">
                    <i class="bi bi-key"></i> Cambiar contraseña
                </a>
            </div>
        </form>
    </div>
</div>
</div>

<?php // Red Contable CaMaGaRe: el panel decide si muestra «Unirme a la Red» o las tareas del miembro. ?>
<div class="col-12 col-lg-4">
<div class="card shadow-sm h-100">
    <div class="card-body">
        <div class="fw-bold mb-1"><i class="bi bi-people text-primary me-1"></i>Red Contable CaMaGaRe</div>
        <div class="text-muted small mb-3">Registra trabajo contable de otras empresas y gana por cada transacción aprobada.</div>
        <a href="<?= $base ?>/red-contadores" class="btn btn-outline-primary btn-sm text-nowrap">
            <i class="bi bi-box-arrow-in-right"></i> Ir a la Red
        </a>
    </div>
</div>
</div>

<?php
// Asistente por WhatsApp: vincular el celular (solo si el usuario lo tiene habilitado en alguna empresa).
if ($whatsapp):
    $wa = $whatsapp;
    $central = (string) $wa['numero_central'];
?>
<div class="col-12 col-lg-4">
<div class="card shadow-sm h-100" id="perfil-whatsapp">
    <div class="card-body">
        <div class="fw-bold mb-1"><i class="bi bi-whatsapp text-success me-1"></i>Asistente por WhatsApp</div>
        <?php if ($wa['telefono'] !== ''): ?>
            <div class="small mb-2">
                Celular vinculado: <strong>+<?= htmlspecialchars($wa['telefono']) ?></strong>
                <span class="text-muted">(desde <?= htmlspecialchars(date('d-m-Y H:i:s', strtotime((string) $wa['verificado_at']))) ?>)</span>
            </div>
            <?php if ($wa['empresas_central'] && $central !== ''): ?>
                <div class="small text-muted mb-2">Escríbele al asistente de CaMaGaRe:
                    <a href="https://wa.me/<?= htmlspecialchars($central) ?>" target="_blank" rel="noopener">+<?= htmlspecialchars($central) ?></a>
                </div>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="PERFIL_waDesvincular()"><i class="bi bi-x-circle me-1"></i>Desvincular</button>
        <?php else: ?>
            <div class="text-muted small mb-2">Consulta stock, saldos de clientes y ventas desde tu WhatsApp. Vincula tu celular enviando un código.</div>
            <button type="button" class="btn btn-success btn-sm" id="perfil-wa-generar" onclick="PERFIL_waCodigo()"><i class="bi bi-qr-code me-1"></i>Vincular mi celular</button>
            <div id="perfil-wa-codigo" class="mt-2 small d-none"></div>
        <?php endif; ?>
    </div>
</div>
</div>
<script>
    window.PERFIL_WA = <?= json_encode([
        'url'      => rtrim($base, '/') . '/perfil',
        'central'  => $wa['empresas_central'] ? $central : '',
        'propias'  => array_column($wa['empresas_propio'], 'nombre'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= $base ?>/js/perfil_whatsapp.js?v=<?= asset_ver('/js/perfil_whatsapp.js') ?>"></script>
<?php endif; ?>
</div>
