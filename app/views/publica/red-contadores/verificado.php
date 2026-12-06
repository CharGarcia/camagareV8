<?php
/**
 * Resultado de abrir el enlace de verificación del correo.
 * @var string|null $nombres null = enlace inválido o vencido
 */
$tituloPagina = $nombres !== null ? 'Correo confirmado' : 'Enlace no válido';
require __DIR__ . '/_cabecera.php';
?>
    <div class="card border-0 shadow-sm p-4 text-center">
        <?php if ($nombres !== null): ?>
            <i class="bi bi-patch-check text-success" style="font-size:2.6rem"></i>
            <h5 class="fw-bold mt-2">¡Gracias, <?= htmlspecialchars($nombres, ENT_QUOTES) ?>!</h5>
            <p class="text-secondary mb-0">Tu correo quedó confirmado y tu postulación pasó a revisión. Te escribiremos cuando el equipo de CMG la revise.</p>
        <?php else: ?>
            <i class="bi bi-link-45deg text-danger" style="font-size:2.6rem"></i>
            <h5 class="fw-bold mt-2">El enlace no es válido o ya venció</h5>
            <p class="text-secondary mb-3">Puede que ya lo hayas usado. Si tu postulación sigue sin confirmar, vuelve a enviar el formulario y te mandaremos un enlace nuevo.</p>
            <a class="btn btn-primary" href="<?= rtrim(BASE_URL, '/') ?>/red-contadores/registro">Ir al formulario</a>
        <?php endif; ?>
    </div>
<?php require __DIR__ . '/_pie.php'; ?>
