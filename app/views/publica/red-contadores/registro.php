<?php
/**
 * Formulario PÚBLICO de postulación a la Red Contable.
 * @var array       $form
 * @var string|null $error
 * @var string      $campoTrampa
 */
$tituloPagina = 'Únete a la Red Contable';
$subtitulo    = 'Gana dinero extra registrando trabajo contable de empresas que usan CaMaGaRe.';
require __DIR__ . '/_cabecera.php';
?>
    <div class="card border-0 shadow-sm p-3 p-sm-4 mb-3">
        <h6 class="fw-bold mb-2">¿Cómo funciona?</h6>
        <ol class="small mb-0 ps-3">
            <li>Envías esta postulación y confirmas tu correo.</li>
            <li>El equipo de CMG revisa tu experiencia. Si te aprueba, recibes un correo para crear tu contraseña.</li>
            <li>El supervisor te asigna tareas (por ahora, registrar cobros y pagos). Las empresas aparecen con un código, no con su nombre.</li>
            <li>Un miembro de la Red de un nivel más alto revisa tu trabajo. Se paga por cada transacción aprobada.</li>
        </ol>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger rounded-3 shadow-sm">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars((string) $error, ENT_QUOTES) ?>
        </div>
    <?php endif; ?>

    <?php
    $accion     = rtrim(BASE_URL, '/') . '/red-contadores/registrar';
    $cuentaFija = null;
    $textoBoton = 'Enviar mi postulación';
    require __DIR__ . '/_formulario.php';
    ?>

    <p class="text-center small mt-3 mb-0">
        ¿Ya usas CaMaGaRe? <a href="<?= rtrim(BASE_URL, '/') ?>/">Inicia sesión</a> y postula desde <strong>Mi perfil</strong> (clic en tu nombre, arriba a la derecha).
    </p>
<?php require __DIR__ . '/_pie.php'; ?>
