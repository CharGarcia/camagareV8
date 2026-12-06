<?php
/**
 * Panel de la Red Contable (con sesión). Página independiente: sirve tanto al usuario
 * del sistema como a la cuenta solo de la Red, que no tiene empresa ni menú.
 *
 * @var array|null  $miembro  registro en red_contadores (null = nunca postuló)
 * @var array       $tareas   trabajos y revisiones del miembro (seudónimo, sin la empresa real)
 * @var array       $cuenta   usuario de la sesión (nombre, cedula, mail)
 * @var bool        $soloRed
 * @var string|null $exito
 * @var string|null $error
 * @var array       $form
 */
use App\Helpers\RedContadores;
use App\Helpers\RedTarea;

$b = rtrim(BASE_URL, '/');
$estado = $miembro['estado'] ?? null;
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$tareaActiva = RedTarea::datos();
$ahora = time();

$tituloPagina = 'Mi panel';
$subtitulo    = (string) ($cuenta['nombre'] ?? ($_SESSION['nombre'] ?? ''));
// En modo tarea, «Volver al sistema» llevaría a la empresa del cliente: en su lugar, volver a la tarea.
$barraDerecha = ($tareaActiva !== null
                    ? '<a href="' . $e(RedTarea::urlInicio()) . '"><i class="bi bi-arrow-left me-1"></i>Volver a la tarea #' . (int) $tareaActiva['id'] . '</a>'
                    : ($soloRed ? '' : '<a href="' . $b . '/home/index"><i class="bi bi-arrow-left me-1"></i>Volver al sistema</a>'))
              . '<a href="' . $b . '/auth/logout"><i class="bi bi-box-arrow-right me-1"></i>Salir</a>';
require MVC_APP . '/views/publica/red-contadores/_cabecera.php';
?>
    <?php if ($exito): ?>
        <div class="alert alert-success rounded-3 shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?= $e($exito) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger rounded-3 shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if ($tareaActiva !== null): ?>
        <div class="alert alert-warning rounded-3 shadow-sm d-flex flex-wrap align-items-center gap-2">
            <span class="me-auto"><i class="bi bi-people-fill me-2"></i>Estás trabajando la tarea <strong>#<?= (int) $tareaActiva['id'] ?></strong> · Cliente <?= $e($tareaActiva['seudonimo']) ?>.</span>
            <a class="btn btn-sm btn-outline-dark" href="<?= $e(RedTarea::urlInicio()) ?>">Volver a la tarea</a>
            <form method="post" action="<?= $e($b . '/red-contadores/salir-tarea') ?>" class="m-0">
                <button type="submit" class="btn btn-sm btn-warning">Salir de la tarea</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($estado === null || $estado === 'rechazado'): ?>
        <?php if ($estado === 'rechazado'): ?>
            <div class="alert alert-light border rounded-3">
                <i class="bi bi-info-circle me-1"></i>Tu postulación anterior no fue aprobada. Puedes volver a postular con tus datos actualizados.
            </div>
        <?php endif; ?>
        <div class="card border-0 shadow-sm p-3 p-sm-4 mb-3">
            <h5 class="fw-bold mb-1"><i class="bi bi-people me-2 text-primary"></i>Únete a la Red Contable</h5>
            <p class="small text-secondary mb-0">
                Registra cobros y pagos de empresas que usan CaMaGaRe y gana por cada transacción aprobada.
                Las empresas aparecen con un código, no con su nombre, y otro contador revisa tu trabajo.
            </p>
        </div>
        <?php
        $accion      = $b . '/red-contadores/unirme';
        $cuentaFija  = $cuenta;
        $campoTrampa = null;
        $textoBoton  = 'Unirme a la Red';
        require MVC_APP . '/views/publica/red-contadores/_formulario.php';
        ?>

    <?php elseif ($estado === 'postulante'): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="bi bi-hourglass-split text-warning" style="font-size:2.4rem"></i>
            <h5 class="fw-bold mt-2">Tu postulación está en revisión</h5>
            <p class="text-secondary mb-0">La enviaste el <?= $e(date('d-m-Y H:i:s', strtotime((string) $miembro['created_at']))) ?>. El equipo de CMG te avisará por correo.</p>
        </div>

    <?php elseif ($estado === 'suspendido'): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="bi bi-slash-circle text-danger" style="font-size:2.4rem"></i>
            <h5 class="fw-bold mt-2">Tu participación en la Red está suspendida</h5>
            <p class="text-secondary mb-0">Si crees que es un error, escribe a soporte de CMG.</p>
        </div>

    <?php else: ?>
        <div class="card border-0 shadow-sm p-3 p-sm-4 mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-1"><i class="bi bi-patch-check me-2 text-success"></i>Eres miembro de la Red</h5>
                    <div class="small text-secondary">
                        Nivel: <strong><?= $e(RedContadores::etiquetaNivel($miembro['nivel'])) ?></strong>
                        · desde el <?= $e(date('d-m-Y', strtotime((string) ($miembro['resuelto_at'] ?? $miembro['created_at'])))) ?>
                    </div>
                </div>
                <?= RedContadores::badgeMiembro('aprobado') ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-2 px-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-list-task me-2 text-primary"></i>Mis trabajos</h6>
            </div>
            <?php if ($tareas === []): ?>
                <div class="card-body text-center py-5 text-muted">
                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                    <div class="fw-medium">Todavía no tienes trabajos asignados.</div>
                    <div class="small mt-1">El supervisor de CMG te avisará por correo cuando tengas uno.</div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($tareas as $t): ?>
                        <div class="list-group-item px-3 py-3">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                <div>
                                    <div class="fw-semibold">
                                        #<?= (int) $t['id'] ?> · <?= $e(RedContadores::etiquetaTrabajo((string) $t['tipo'])) ?>
                                        <span class="text-secondary fw-normal">· Cliente <?= $e($t['seudonimo'] ?? '') ?></span>
                                    </div>
                                    <div class="small text-secondary">
                                        <?= $t['papel'] === 'trabajo' ? '<i class="bi bi-pencil-square me-1"></i>Te toca hacerlo' : '<i class="bi bi-check2-square me-1"></i>Te toca revisarlo' ?>
                                        <?php if (!empty($t['fecha_limite'])): ?> · Fecha límite <?= $e(date('d-m-Y', strtotime((string) $t['fecha_limite']))) ?><?php endif; ?>
                                        <?php if (!empty($t['acceso_hasta']) && in_array($t['estado'], RedContadores::ESTADOS_ABIERTOS, true)): ?> · Acceso hasta <?= $e(date('d-m-Y H:i', strtotime((string) $t['acceso_hasta']))) ?><?php endif; ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <?= RedContadores::badgeEstado((string) $t['estado']) ?>
                                    <?php
                                    // «Trabajar»: solo quien hace el trabajo, en estado trabajable y con acceso
                                    // vigente. El servidor lo vuelve a validar todo al entrar.
                                    $puedeTrabajar = $t['papel'] === 'trabajo'
                                        && in_array($t['estado'], RedContadores::ESTADOS_TRABAJABLES, true)
                                        && isset(RedContadores::MODO_TAREA[$t['tipo']])
                                        && !empty($t['acceso_hasta']) && strtotime((string) $t['acceso_hasta']) > $ahora;
                                    ?>
                                    <?php if ($puedeTrabajar): ?>
                                        <form method="post" action="<?= $e($b . '/red-contadores/trabajar') ?>" class="m-0">
                                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-primary">
                                                <i class="bi bi-box-arrow-in-right me-1"></i><?= $tareaActiva !== null && (int) $tareaActiva['id'] === (int) $t['id'] ? 'Continuar' : 'Trabajar' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ($t['mensajes'] !== []): ?>
                                <div class="mt-2 small">
                                    <?php foreach ($t['mensajes'] as $m): ?>
                                        <div class="border rounded-3 px-2 py-1 mb-1 bg-light" style="white-space:pre-line"><span class="text-secondary"><?= $m['autor'] === 'supervisor' ? 'Supervisor CMG' : $e($m['nombre_autor'] ?? '') ?> · <?= $e(date('d-m-Y H:i', strtotime((string) $m['created_at']))) ?>:</span> <?= $e($m['mensaje']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="card-footer bg-white small text-muted">
                    <i class="bi bi-info-circle me-1"></i>Con «Trabajar» entras a la empresa con su código, solo al módulo del trabajo y mientras dure tu acceso.
                    <?php if (!RedContadores::MODO_TAREA_PUEDE_GUARDAR): ?>Por ahora es solo de consulta: registrar llegará junto con la revisión de la Red.<?php endif; ?>
                    Cualquier duda escríbela al supervisor de CMG.
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php require MVC_APP . '/views/publica/red-contadores/_pie.php'; ?>
