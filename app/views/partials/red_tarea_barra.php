<?php
/**
 * Red Contable — barra del MODO TAREA. Reemplaza al navbar y al menú mientras el miembro
 * trabaja la tarea: muestra el seudónimo del cliente (nunca el nombre real), el trabajo, el vencimiento del acceso y el botón para salir.
 * La incluye layouts/main.php cuando App\Helpers\RedTarea::activa().
 */
use App\Helpers\RedContadores;
use App\Helpers\RedTarea;

$rtDatos   = RedTarea::datos();
$rtTrabajo = RedTarea::trabajo();
// Siempre el seudónimo: es el mismo nombre que ve el miembro en su panel y en los mensajes.
$rtNombre  = 'Cliente ' . $rtDatos['seudonimo'];
$rtBase    = rtrim(BASE_URL, '/');
?>
<nav class="navbar navbar-dark bg-dark px-3 py-2" aria-label="Modo tarea de la Red Contable">
    <div class="d-flex flex-wrap align-items-center gap-2 w-100">
        <span class="badge bg-warning text-dark"><i class="bi bi-people-fill me-1"></i>Modo tarea</span>
        <span class="text-white fw-semibold"><?= htmlspecialchars($rtNombre) ?></span>
        <span class="text-white-50 small">
            Tarea #<?= (int) $rtDatos['id'] ?> · <?= htmlspecialchars(RedContadores::etiquetaTrabajo((string) $rtDatos['tipo'])) ?>
            <?php if (!empty($rtDatos['acceso_hasta'])): ?>
                · acceso hasta <?= htmlspecialchars(date('d-m-Y H:i:s', strtotime((string) $rtDatos['acceso_hasta']))) ?>
            <?php endif; ?>
        </span>
        <?php if (!RedContadores::MODO_TAREA_PUEDE_GUARDAR): ?>
            <span class="badge bg-secondary" title="Por ahora puedes revisar la información; registrar llegará con la revisión de la Red.">
                <i class="bi bi-eye me-1"></i>Solo consulta
            </span>
        <?php endif; ?>
        <div class="ms-auto d-flex align-items-center gap-2">
            <?php if ($rtTrabajo): ?>
                <a class="btn btn-sm btn-outline-light" href="<?= htmlspecialchars($rtBase . '/' . $rtTrabajo['ruta']) ?>">
                    <i class="bi bi-journal-text me-1"></i><?= htmlspecialchars(RedContadores::etiquetaTrabajo((string) $rtDatos['tipo'])) ?>
                </a>
            <?php endif; ?>
            <form method="post" action="<?= htmlspecialchars($rtBase . '/red-contadores/salir-tarea') ?>" class="m-0">
                <button type="submit" class="btn btn-sm btn-warning">
                    <i class="bi bi-box-arrow-left me-1"></i>Salir de la tarea
                </button>
            </form>
        </div>
    </div>
</nav>
