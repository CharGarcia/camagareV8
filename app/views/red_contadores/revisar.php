<?php
/**
 * Revisión de una tarea de la Red por el miembro revisor (página independiente, como el
 * panel). Solo el seudónimo del cliente, nunca la empresa real.
 *
 * @var array       $rev
 * @var array|null  $aviso
 * @var string      $urlResolver
 * @var string      $urlVolver
 * @var bool        $esSupervisor
 */
use App\Helpers\RedContadores;

$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$t = $rev['tarea'];
$tituloPagina = 'Revisión #' . (int) $t['id'];
$subtitulo    = RedContadores::etiquetaTrabajo((string) $t['tipo']) . ' · Cliente ' . $t['seudonimo'];
$barraDerecha = '<a href="' . $e($urlVolver) . '"><i class="bi bi-arrow-left me-1"></i>Mi panel</a>';
require MVC_APP . '/views/publica/red-contadores/_cabecera.php';
?>
    <?php if ($aviso): ?>
        <div class="alert alert-<?= ($aviso['tipo'] ?? '') === 'success' ? 'success' : 'danger' ?> rounded-3 shadow-sm"><?= $e($aviso['msg'] ?? '') ?></div>
    <?php endif; ?>
    <div class="alert alert-light border rounded-3 small">
        <i class="bi bi-info-circle me-1"></i>Revisa cada registro. <strong>Aprobar</strong> lo deja registrado en la empresa (genera su asiento).
        <strong>Devolver</strong> lo regresa a quien lo hizo para corregir. <strong>Rechazar</strong> lo anula.
        Cuando no quede nada por revisar, la tarea se cierra sola. Cualquier duda, al supervisor de CMG.
    </div>
    <?php require MVC_APP . '/views/red_contadores/_revision.php'; ?>
<?php require MVC_APP . '/views/publica/red-contadores/_pie.php'; ?>
