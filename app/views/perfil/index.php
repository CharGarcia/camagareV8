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
            <?php if (!empty($datos)): $exige = \App\Rules\DatosUsuarioRules::seLePide($datos); ?>
            <div class="mb-3">
                <label for="telefono" class="form-label">Celular<?= $exige ? ' <span class="text-danger">*</span>' : '' ?></label>
                <input type="tel" id="telefono" name="telefono" class="form-control" maxlength="20" <?= $exige ? 'required' : '' ?>
                       value="<?= htmlspecialchars((string) $datos['telefono']) ?>" placeholder="0991234567">
            </div>
            <div class="mb-3">
                <label for="cargo" class="form-label">Cargo<?= $exige ? ' <span class="text-danger">*</span>' : '' ?></label>
                <select id="cargo" name="cargo" class="form-select" <?= $exige ? 'required' : '' ?>>
                    <option value="">Elija su cargo</option>
                    <?php foreach (\App\Rules\DatosUsuarioRules::CARGOS as $k => $texto): ?>
                        <option value="<?= $k ?>" <?= $datos['cargo'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($texto) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="acepta_contacto" name="acepta_contacto" value="1" <?= $datos['acepta_contacto'] ? 'checked' : '' ?>>
                <label class="form-check-label small" for="acepta_contacto">Acepto que me contacten por llamada o WhatsApp para soporte y para saber cómo me va con el sistema.</label>
            </div>
            <?php endif; ?>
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
        <div class="fw-bold mb-1"><i class="bi bi-whatsapp text-success me-1"></i>Char · Asistente por WhatsApp</div>
        <?php
        $waCentral = array_column($wa['empresas_central'], 'nombre');
        $waPropio = array_column($wa['empresas_propio'], 'nombre');
        ?>
        <?php if ($wa['telefono'] !== ''): ?>
            <div class="small mb-2">
                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 me-1"><i class="bi bi-check-circle me-1"></i>Vinculado</span>
                <strong>+<?= htmlspecialchars($wa['telefono']) ?></strong>
                <div class="text-muted">Desde el <?= htmlspecialchars(date('d-m-Y H:i:s', strtotime((string) $wa['verificado_at']))) ?></div>
            </div>
        <?php endif; ?>
        <?php if ($waCentral && $central !== ''): ?>
            <div class="small mb-2">
                <div class="text-muted">Número al que se le escribe a Char, el asistente:</div>
                <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                    <span class="fw-bold font-monospace user-select-all">+<?= htmlspecialchars($central) ?></span>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0" title="Copiar el número"
                            onclick="PERFIL_waCopiar('+<?= htmlspecialchars($central) ?>', this)"><i class="bi bi-clipboard me-1"></i>Copiar</button>
                    <a class="btn btn-outline-success btn-sm py-0" href="https://wa.me/<?= htmlspecialchars($central) ?>" target="_blank" rel="noopener"
                       title="Abrir el chat en WhatsApp"><i class="bi bi-whatsapp me-1"></i>Abrir</a>
                </div>
                <div class="text-muted"><?= count($waCentral) > 1 ? 'Empresas con las que puedes' : 'Empresa con la que puedes' ?> trabajar:</div>
                <ul class="mb-0 ps-3"><?php foreach ($waCentral as $n): ?><li><?= htmlspecialchars((string) $n) ?></li><?php endforeach; ?></ul>
                <?php if (count($waCentral) > 1): ?>
                    <div class="text-muted">El asistente te pregunta con cuál trabajar; para cambiar escribe <em>cambiar empresa</em> o <em>cambiar a</em> y el nombre.</div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($waPropio): ?>
            <div class="small mb-2 text-muted">Con su propio número de WhatsApp: <?= htmlspecialchars(implode(', ', $waPropio)) ?>.</div>
        <?php endif; ?>
        <?php $waPend = $wa['empresas_pendientes'] ?? []; if ($waPend): ?>
            <div class="small mb-2 p-2 rounded-3 border border-warning border-opacity-50 bg-warning bg-opacity-10">
                <div class="fw-bold"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Falta habilitar tu usuario</div>
                <div class="text-muted">El asistente está activo en <?= count($waPend) > 1 ? 'estas empresas' : 'esta empresa' ?>, pero tu usuario no está habilitado, así que aún no puedes usarlo ahí:</div>
                <ul class="mb-1 ps-3"><?php foreach ($waPend as $p): ?><li><?= htmlspecialchars((string) $p['nombre']) ?></li><?php endforeach; ?></ul>
                <div class="text-muted">Para que funcione, el administrador de cada empresa debe entrar a <strong>Configuración → Asistente WhatsApp</strong>, pestaña <strong>Usuarios</strong>, y activar el interruptor <em>Habilitado</em> de tu usuario.</div>
            </div>
        <?php endif; ?>
        <?php if (!$waCentral && !$waPropio): ?>
            <div class="small mb-2 text-warning"><i class="bi bi-exclamation-triangle me-1"></i><?= $wa['telefono'] !== ''
                ? 'Tu usuario ya no tiene el asistente habilitado en ninguna empresa. Pídeselo al administrador.'
                : 'Podrás vincular tu celular cuando tu usuario esté habilitado en alguna empresa.' ?></div>
        <?php endif; ?>
        <?php if ($wa['telefono'] !== ''): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="PERFIL_waDesvincular()"><i class="bi bi-x-circle me-1"></i>Desvincular</button>
        <?php elseif ($waCentral || $waPropio): ?>
            <div class="text-muted small mb-2">Consulta stock, saldos, ventas y reportes; crea facturas, pedidos y proformas; registra cobros. Para empezar, vincula tu celular enviando un código.</div>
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
