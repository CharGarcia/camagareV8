<?php
/** @var string|null $error */
$base = BASE_URL;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <?php require MVC_APP . "/views/partials/csrf.php"; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | CaMaGaRe ERP</title>
    <link rel="shortcut icon" type="image/png" href="<?= rtrim(BASE_URL ?? '', '/') ?>/image/logofinal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <?php require __DIR__ . '/../partials/theme-vars.php'; ?>
    <link href="<?= rtrim(BASE_URL ?? '', '/') ?>/css/app.css?v=<?= asset_ver('/css/app.css') ?>" rel="stylesheet">
    <link href="<?= rtrim(BASE_URL ?? '', '/') ?>/css/theme.css?v=<?= asset_ver('/css/theme.css') ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100">
    <div class="card shadow-sm" style="width: 100%; max-width: 400px;">
        <div class="card-header bg-primary text-white text-center py-3">
            <h4 class="mb-0 fw-bold"><a href="https://camagare.com.ec/" class="text-white text-decoration-none" title="Ir a la página web de CaMaGaRe">CaMaGaRe ERP</a></h4>
            <small class="opacity-75">Iniciar sesión</small>
        </div>
        <div class="card-body">
            <?php if ($error === '1'): ?>
            <div class="alert alert-danger py-2" role="alert">
                Usuario o contraseña incorrectos.
            </div>
            <?php endif; ?>
            <?php if ($error === '2'): ?>
            <div class="alert alert-warning py-2" role="alert">
                El usuario no tiene empresas asignadas.
            </div>
            <?php endif; ?>
            <?php if ($error === '3'): ?>
            <div class="alert alert-warning py-2 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-shield-lock-fill"></i>
                <?= htmlspecialchars(urldecode($_GET['msg'] ?? 'Demasiados intentos fallidos. Espere unos minutos.')) ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($_GET['sesion_cerrada'])): ?>
            <div class="alert alert-warning py-2 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <?= htmlspecialchars(urldecode($_GET['msg'] ?? 'Su sesión fue cerrada.')) ?>
            </div>
            <?php endif; ?>
            <form method="POST" action="<?= $base ?>/auth/login" id="form-login">
                <input type="hidden" name="force_login" id="force_login" value="">
                <div class="mb-3">
                    <label for="cedula" class="form-label">Cédula</label>
                    <input type="text" class="form-control" id="cedula" name="cedula" placeholder="Ingresa tu cédula" required autofocus autocomplete="username">
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Contraseña</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" placeholder="Ingresa tu contraseña" required autocomplete="current-password" autocapitalize="off" spellcheck="false">
                        <button type="button" class="btn btn-outline-secondary" id="btn-ver-clave" title="Mostrar contraseña" tabindex="-1"><i class="bi bi-eye"></i></button>
                    </div>
                    <div id="aviso-mayus" class="form-text text-warning d-none">
                        <i class="bi bi-exclamation-triangle"></i> Bloq Mayús está activado.
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 mb-2" id="btn-login">
                    <i class="bi bi-box-arrow-in-right"></i> Iniciar sesión
                </button>
                <div class="text-center">
                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0" id="btn-recuperar" title="Recuperar contraseña">
                        <i class="bi bi-key"></i> Recuperar contraseña
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal recuperar contraseña -->
    <div class="modal fade" id="modalRecuperar" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-key"></i> Recuperar contraseña</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Ingresa el correo electrónico asociado a tu cuenta. Recibirás un enlace para restablecer tu contraseña.</p>
                    <div class="mb-3">
                        <label for="email-recuperar" class="form-label">Correo electrónico</label>
                        <input type="email" class="form-control" id="email-recuperar" placeholder="tu@correo.com">
                        <div id="msg-recuperar" class="form-text"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" id="btn-enviar-recuperar">
                        <span class="spinner-border spinner-border-sm d-none" id="spinner-recuperar"></span>
                        <span id="texto-enviar">Enviar</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    // Ojo para ver/ocultar la contraseña y aviso de Bloq Mayús.
    (function () {
        var input = document.getElementById('password');
        var btn   = document.getElementById('btn-ver-clave');
        var aviso = document.getElementById('aviso-mayus');
        btn.addEventListener('click', function () {
            var ver = input.type === 'password';
            input.type = ver ? 'text' : 'password';
            btn.querySelector('i').className = ver ? 'bi bi-eye-slash' : 'bi bi-eye';
            btn.title = ver ? 'Ocultar contraseña' : 'Mostrar contraseña';
            input.focus();
        });
        function revisarMayus(e) {
            if (e.getModifierState) aviso.classList.toggle('d-none', !e.getModifierState('CapsLock'));
        }
        input.addEventListener('keydown', revisarMayus);
        input.addEventListener('keyup', revisarMayus);
        input.addEventListener('blur', function () { aviso.classList.add('d-none'); });
    })();
    </script>
    <script>
    // Control de sesiones concurrentes
    (function() {
        var form       = document.getElementById('form-login');
        var forceInput = document.getElementById('force_login');
        var btnLogin   = document.getElementById('btn-login');
        var urlLogin   = '<?= rtrim($base ?? BASE_URL, "/") ?>/auth/login';

        form.addEventListener('submit', function(e) {
            e.preventDefault();

            var cedula   = document.getElementById('cedula').value.trim();
            var password = document.getElementById('password').value;
            var force    = forceInput.value;

            if (!cedula || !password) return;

            btnLogin.disabled = true;
            btnLogin.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Verificando...';

            var formData = new FormData();
            formData.append('cedula',      cedula);
            formData.append('password',    password);
            formData.append('force_login', force);
            formData.append('ajax_login',  '1');

            fetch(urlLogin, { method: 'POST', body: formData })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.sesion_activa) {
                    btnLogin.disabled = false;
                    btnLogin.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Iniciar sesión';

                    Swal.fire({
                        icon: 'warning',
                        title: 'Sesión activa detectada',
                        html: '<p class="mb-1">Ya existe una sesión iniciada desde:</p>' +
                              '<p class="mb-1"><strong>IP:</strong> ' + (data.ip || 'desconocida') + '</p>' +
                              '<p class="mb-0"><strong>Última actividad:</strong> ' + (data.ultima_actividad || 'desconocida') + '</p>' +
                              '<p class="mt-2 text-muted small">¿Desea cerrar esa sesión e iniciar una nueva aquí?</p>',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, cerrar sesión anterior',
                        cancelButtonText: 'Cancelar',
                        confirmButtonColor: '#0d6efd',
                        cancelButtonColor: '#6c757d',
                    }).then(function(res) {
                        if (res.isConfirmed) {
                            forceInput.value = '1';
                            btnLogin.disabled = true;
                            btnLogin.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Ingresando...';
                            form.dispatchEvent(new Event('submit'));
                        }
                    });

                } else if (data.ok && data.redirect) {
                    window.location.href = data.redirect;

                } else if (data.error) {
                    btnLogin.disabled = false;
                    btnLogin.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Iniciar sesión';
                    var msgEl = document.createElement('div');
                    msgEl.className = 'alert alert-danger py-2 mt-2';
                    msgEl.textContent = data.msg || 'Usuario o contraseña incorrectos.';
                    var existingAlert = form.querySelector('.alert');
                    if (existingAlert) existingAlert.remove();
                    form.prepend(msgEl);

                } else {
                    form.submit();
                }
            })
            .catch(function() {
                // Error de red o respuesta no-JSON: enviar el formulario normalmente
                btnLogin.disabled = false;
                btnLogin.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Iniciar sesión';
                form.submit();
            });
        });
    })();
    </script>
    <script>
    (function() {
        var modal = new bootstrap.Modal(document.getElementById('modalRecuperar'));
        var btnRecuperar = document.getElementById('btn-recuperar');
        var btnEnviar = document.getElementById('btn-enviar-recuperar');
        var emailInput = document.getElementById('email-recuperar');
        var msgDiv = document.getElementById('msg-recuperar');
        var spinner = document.getElementById('spinner-recuperar');
        var textoEnviar = document.getElementById('texto-enviar');
        var urlSolicitar = '<?= rtrim($base ?? BASE_URL, "/") ?>/auth/solicitar-recuperar';
        var urlEnviar = '<?= rtrim($base ?? BASE_URL, "/") ?>/auth/enviar-correo-recuperar';

        btnRecuperar.addEventListener('click', function() {
            emailInput.value = '';
            msgDiv.textContent = '';
            msgDiv.className = 'form-text';
            modal.show();
        });

        btnEnviar.addEventListener('click', function() {
            var correo = emailInput.value.trim();
            if (!correo) {
                msgDiv.textContent = 'Ingresa tu correo electrónico.';
                msgDiv.className = 'form-text text-danger';
                return;
            }
            var regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!regex.test(correo)) {
                msgDiv.textContent = 'El correo no es válido.';
                msgDiv.className = 'form-text text-danger';
                return;
            }

            btnEnviar.disabled = true;
            spinner.classList.remove('d-none');
            textoEnviar.textContent = 'Enviando...';
            msgDiv.textContent = '';
            msgDiv.className = 'form-text';

            var formData = new FormData();
            formData.append('correo', correo);

            fetch(urlSolicitar, {
                method: 'POST',
                body: formData
            })
            .then(function(r) { return r.text(); })
            .then(function(text) {
                var data;
                try { data = JSON.parse(text); } catch(e) { data = { status: 'error', message: 'Error en la respuesta' }; }
                if (data.status === 'success') {
                    msgDiv.textContent = 'Enviando correo...';
                    msgDiv.className = 'form-text text-muted';
                    enviarCorreo(correo, msgDiv, modal).finally(function() {
                        btnEnviar.disabled = false;
                        spinner.classList.add('d-none');
                        textoEnviar.textContent = 'Enviar';
                    });
                } else {
                    msgDiv.textContent = data.message || 'No se pudo procesar la solicitud.';
                    msgDiv.className = 'form-text text-danger';
                    btnEnviar.disabled = false;
                    spinner.classList.add('d-none');
                    textoEnviar.textContent = 'Enviar';
                }
            })
            .catch(function(err) {
                msgDiv.textContent = 'Error de conexión. Intenta de nuevo.';
                msgDiv.className = 'form-text text-danger';
                btnEnviar.disabled = false;
                spinner.classList.add('d-none');
                textoEnviar.textContent = 'Enviar';
            });
        });

        // Solo se envía el correo: el servidor resuelve el usuario y manda el enlace a
        // la dirección que tiene guardada. El navegador no elige el destinatario.
        function enviarCorreo(correo, msgEl, modalEl) {
            var formData = new FormData();
            formData.append('correo', correo);
            return fetch(urlEnviar, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(function(r) {
                return r.text().then(function(t) {
                    try { return JSON.parse(t); } catch(e) { return {}; }
                });
            })
            .catch(function() { return {}; })
            .then(function(res) {
                if (res && res.ok === true) {
                    msgEl.textContent = res.msg || 'Revisa tu correo (y carpeta de spam) para restablecer la contraseña.';
                    msgEl.className = 'form-text text-success';
                    setTimeout(function() { if (modalEl) modalEl.hide(); }, 2500);
                } else {
                    msgEl.textContent = (res && res.error) || 'No se pudo enviar el correo. Verifica la configuración en Config → Correos.';
                    msgEl.className = 'form-text text-danger';
                }
            })
            .catch(function(err) {
                msgEl.textContent = 'Error de conexión. Revisa la consola (F12) o storage/logs/email_errors.log';
                msgEl.className = 'form-text text-danger';
            });
        }
    })();
    </script>
</body>
</html>
