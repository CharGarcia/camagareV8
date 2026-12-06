<?php
/** @var string $email */
/** @var string $token */
/** @var string|null $error */
/** @var bool $exito */
$base = BASE_URL ?? '/sistema/public';
$error = $error ?? null;
$exito = $exito ?? false;
$reintentar = !empty($reintentar); // error de validación: se vuelve a mostrar el formulario
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <?php require MVC_APP . "/views/partials/csrf.php"; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $exito ? 'Contraseña actualizada' : 'Restablecer contraseña' ?> | CaMaGaRe ERP</title>
    <link rel="shortcut icon" type="image/png" href="<?= rtrim(BASE_URL ?? '', '/') ?>/image/logofinal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 bg-light">
    <div class="card shadow-sm" style="width: 100%; max-width: 400px;">
        <div class="card-header bg-primary text-white text-center py-3">
            <h4 class="mb-0 fw-bold">CaMaGaRe ERP</h4>
            <small class="opacity-75"><?= $exito ? 'Contraseña actualizada' : 'Restablecer contraseña' ?></small>
        </div>
        <div class="card-body">
            <?php if ($exito): ?>
                <div class="alert alert-success">
                    <i class="bi bi-check-circle"></i> Tu contraseña se ha actualizado correctamente.
                </div>
                <a href="<?= $base ?>/auth/index" class="btn btn-primary w-100">
                    <i class="bi bi-box-arrow-in-right"></i> Iniciar sesión
                </a>
            <?php elseif ($error && !$reintentar): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                </div>
                <a href="<?= $base ?>/auth/index" class="btn btn-outline-primary w-100">
                    <i class="bi bi-arrow-left"></i> Volver al inicio
                </a>
            <?php else: ?>
                <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>
                <p class="text-muted small">Ingresa tu nueva contraseña. Debe tener un nivel de seguridad «Fuerte» o mayor.</p>
                <form method="POST" action="" id="form-confirmar-clave">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                    <div class="mb-3">
                        <label for="password" class="form-label">Nueva contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="password" name="password" class="form-control" required minlength="8" placeholder="Mínimo 8 caracteres" autofocus autocomplete="new-password" autocapitalize="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-secondary js-ver-clave" data-target="password" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                        </div>
                        <div id="fuerza-password"></div>
                    </div>
                    <div class="mb-3">
                        <label for="confirmar_password" class="form-label">Confirmar contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="confirmar_password" name="confirmar_password" class="form-control" required minlength="8" placeholder="Repite la contraseña" autocomplete="new-password" autocapitalize="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-secondary js-ver-clave" data-target="confirmar_password" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                        </div>
                        <div id="clave-coincide" class="form-text"></div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-key"></i> Cambiar contraseña
                    </button>
                </form>
                <script src="<?= $base ?>/js/fuerza-clave.js?v=<?= asset_ver('/js/fuerza-clave.js') ?>"></script>
                <script>
                (function () {
                    CMG_fuerzaClave('password', 'fuerza-password');
                    var nueva   = document.getElementById('password');
                    var repetir = document.getElementById('confirmar_password');
                    var aviso   = document.getElementById('clave-coincide');
                    var form    = document.getElementById('form-confirmar-clave');

                    // Ojo: muestra u oculta lo que se escribe en cada campo.
                    document.querySelectorAll('.js-ver-clave').forEach(function (btn) {
                        btn.addEventListener('click', function () {
                            var input = document.getElementById(btn.getAttribute('data-target'));
                            var ver = input.type === 'password';
                            input.type = ver ? 'text' : 'password';
                            btn.querySelector('i').className = ver ? 'bi bi-eye-slash' : 'bi bi-eye';
                            btn.title = ver ? 'Ocultar contraseña' : 'Mostrar contraseña';
                            input.focus();
                        });
                    });

                    // Aviso en vivo; compara igual que el servidor (sin espacios al inicio/fin).
                    function comparar() {
                        var a = nueva.value.trim(), b = repetir.value.trim();
                        if (b === '') { aviso.textContent = ''; aviso.className = 'form-text'; return true; }
                        var ok = a === b;
                        aviso.innerHTML = ok
                            ? '<i class="bi bi-check-circle"></i> Las contraseñas coinciden.'
                            : '<i class="bi bi-x-circle"></i> Las contraseñas no coinciden.';
                        aviso.className = 'form-text ' + (ok ? 'text-success' : 'text-danger');
                        return ok;
                    }
                    nueva.addEventListener('input', comparar);
                    repetir.addEventListener('input', comparar);
                    form.addEventListener('submit', function (e) {
                        if (!CMG_claveSegura(nueva.value)) {
                            e.preventDefault();
                            aviso.innerHTML = '<i class="bi bi-shield-exclamation"></i> La contraseña nueva debe llegar al menos al nivel «Fuerte».';
                            aviso.className = 'form-text text-danger';
                            nueva.focus();
                            return;
                        }
                        if (!comparar()) { e.preventDefault(); repetir.focus(); }
                    });
                })();
                </script>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
