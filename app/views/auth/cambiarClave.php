<?php
/** @var string|null $error */
/** @var bool $exito */
$base = BASE_URL ?? '/sistema/public';
$error = $error ?? null;
$exito = $exito ?? false;
$titulo = 'Cambiar contraseña';
?>
<div class="d-flex justify-content-center">
    <div class="card shadow-sm" style="width: 100%; max-width: 420px;">
        <div class="card-header bg-warning text-dark text-center py-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-key"></i> Cambiar contraseña</h5>
            <small class="opacity-75">Actualiza tu contraseña de acceso</small>
        </div>
        <div class="card-body">
            <?php if ($exito): ?>
                <div class="alert alert-success">
                    <i class="bi bi-check-circle"></i> La contraseña se actualizó correctamente.
                </div>
                <a href="<?= $base ?>/home/index" class="btn btn-primary w-100">
                    <i class="bi bi-house"></i> Ir al inicio
                </a>
            <?php else: ?>
                <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>
                <p class="text-muted small">Ingresa tu contraseña actual y la nueva contraseña. Debe tener un nivel de seguridad «Fuerte» o mayor.</p>
                <form method="POST" action="" id="form-cambiar-clave">
                    <div class="mb-3">
                        <label for="clave_actual" class="form-label">Contraseña actual <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="clave_actual" name="clave_actual" class="form-control" required autofocus autocomplete="current-password" autocapitalize="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-secondary js-ver-clave" data-target="clave_actual" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="nueva_clave" class="form-label">Nueva contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="nueva_clave" name="nueva_clave" class="form-control" required minlength="8" placeholder="Mínimo 8 caracteres" autocomplete="new-password" autocapitalize="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-secondary js-ver-clave" data-target="nueva_clave" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                        </div>
                        <div id="fuerza-nueva-clave"></div>
                    </div>
                    <div class="mb-3">
                        <label for="repetir_clave" class="form-label">Repetir contraseña <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="repetir_clave" name="repetir_clave" class="form-control" required minlength="8" autocomplete="new-password" autocapitalize="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-secondary js-ver-clave" data-target="repetir_clave" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                        </div>
                        <div id="clave-coincide" class="form-text"></div>
                    </div>
                    <button type="submit" class="btn btn-warning w-100">
                        <i class="bi bi-key"></i> Actualizar contraseña
                    </button>
                </form>
                <script src="<?= $base ?>/js/fuerza-clave.js?v=<?= asset_ver('/js/fuerza-clave.js') ?>"></script>
                <script>
                (function () {
                    CMG_fuerzaClave('nueva_clave', 'fuerza-nueva-clave');
                    var nueva   = document.getElementById('nueva_clave');
                    var repetir = document.getElementById('repetir_clave');
                    var aviso   = document.getElementById('clave-coincide');
                    var form    = document.getElementById('form-cambiar-clave');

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
                <div class="mt-3 text-center">
                    <a href="<?= $base ?>/config" class="text-decoration-none small">
                        <i class="bi bi-arrow-left"></i> Volver al inicio
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
