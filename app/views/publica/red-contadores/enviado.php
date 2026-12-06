<?php
/**
 * Postulación recibida. El mensaje es el mismo exista o no la cédula (no revela quién está en la Red).
 * @var string $correo
 */
$tituloPagina = 'Revisa tu correo';
require __DIR__ . '/_cabecera.php';
?>
    <div class="card border-0 shadow-sm p-4 text-center">
        <i class="bi bi-envelope-check text-primary" style="font-size:2.6rem"></i>
        <h5 class="fw-bold mt-2">Recibimos tu postulación</h5>
        <p class="text-secondary mb-2">
            Si los datos son nuevos, te enviamos un enlace para confirmar tu correo<?= $correo !== '' ? ' (<strong>' . htmlspecialchars($correo, ENT_QUOTES) . '</strong>)' : '' ?>.
            Ábrelo para que el equipo de CMG revise tu postulación.
        </p>
        <p class="small text-muted mb-0">¿No llega? Revisa la carpeta de correo no deseado. El enlace vence en <?= \App\Helpers\RedContadores::VERIFICACION_HORAS ?> horas; si vence, vuelve a enviar el formulario.</p>
    </div>
<?php require __DIR__ . '/_pie.php'; ?>
