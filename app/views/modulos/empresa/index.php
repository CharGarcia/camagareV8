<?php $base = BASE_URL; ?>
<?php
// Validaciones de completitud por pestaña
$warnGeneral = empty($empresa['nombre_comercial']) || empty($empresa['tipo']) || empty($empresa['direccion']);
$warnEmisor = empty($empresa['id_tipo_regimen']) || empty($empresa['tipo_ambiente']);
// Con "Usar correo de Camagare" el correo ya está configurado (correo central),
// por eso solo se marca pendiente cuando se usa correo propio y faltan datos SMTP.
$tipoCorreoCfg = $correo['tipo_correo'] ?? 'camagare';
$warnCorreo = ($tipoCorreoCfg === 'propio') && (empty($correo['host']) || empty($correo['correo_emisor']));
$warnFirma = empty($firmas);
$estPrincipal = $establecimientos[0] ?? null;
$warnEst = !$estPrincipal || empty($estPrincipal['nombre']) || empty($estPrincipal['direccion']);
$warnPuntos = empty($puntos);

$warnIcon = '<i class="bi bi-exclamation-circle-fill text-warning ms-1" title="Configuración pendiente"></i>';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <h4 class="fw-bold"><i class="bi bi-building-gear me-2"></i>Configuración de Empresa</h4>
            <p class="text-muted small">Administra la información legal, emisor electrónico y puntos de emisión de tu empresa.</p>
        </div>
    </div>

    <div class="card shadow-sm border-0 rounded-3">
        <div class="d-flex align-items-center bg-light px-3 pt-2 rounded-top border-bottom">
            <ul class="nav nav-tabs border-bottom-0 flex-nowrap tab-pestaña pb-1" id="empresaTabs" role="tablist" data-cmg-tabs-deslizables>
                <li class="nav-item" role="presentation">
                    <button class="nav-link active px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="general-tab" data-bs-toggle="tab" data-bs-target="#general" type="button" role="tab">
                        Información General <?= $warnGeneral ? $warnIcon : '' ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="emisor-tab" data-bs-toggle="tab" data-bs-target="#emisor" type="button" role="tab">
                        Emisor Electrónico <?= $warnEmisor ? $warnIcon : '' ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="correo-tab" data-bs-toggle="tab" data-bs-target="#correo" type="button" role="tab">
                        Configuración Correo <span id="warnCorreoIcon" style="display: <?= $warnCorreo ? 'inline' : 'none' ?>;"><?= $warnIcon ?></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="firma-tab" data-bs-toggle="tab" data-bs-target="#firma" type="button" role="tab">
                        Firma Electrónica <?= $warnFirma ? $warnIcon : '' ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="establecimientos-tab" data-bs-toggle="tab" data-bs-target="#establecimientos" type="button" role="tab">
                        Establecimiento <?= $warnEst ? $warnIcon : '' ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="secuenciales-tab" data-bs-toggle="tab" data-bs-target="#secuenciales" type="button" role="tab">
                        Puntos de Emisión y Secuenciales <?= $warnPuntos ? $warnIcon : '' ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="decimales-tab" data-bs-toggle="tab" data-bs-target="#decimales" type="button" role="tab">
                        Decimales
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="iva-tab" data-bs-toggle="tab" data-bs-target="#iva" type="button" role="tab">
                        Form 104 IVA
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="ice-tab" data-bs-toggle="tab" data-bs-target="#ice" type="button" role="tab">
                        Configuración ICE
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="facturacion-tab" data-bs-toggle="tab" data-bs-target="#facturacion_config" type="button" role="tab">
                        Facturación
                    </button>
                </li>
                <?php if (!empty($verPestanaInventario)): ?>
                <!-- Solo con acceso al módulo de inventarios (EmpresaController::puedeVerPestanaInventario) -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="inventario-tab" data-bs-toggle="tab" data-bs-target="#inventario_config" type="button" role="tab">
                        Inventario
                    </button>
                </li>
                <?php endif; ?>
                <?php foreach (($configModulos ?? []) as $cmTab): ?>
                    <!-- Personalización del módulo (catálogo App\Helpers\ConfigModulo) -->
                    <li class="nav-item" role="presentation">
                        <button class="nav-link px-2 py-1 small text-nowrap" style="font-size: 0.75rem;" id="cfgmod-<?= htmlspecialchars($cmTab['slug']) ?>-tab" data-bs-toggle="tab" data-bs-target="#cfgmod-<?= htmlspecialchars($cmTab['slug']) ?>" type="button" role="tab">
                            <?= htmlspecialchars($cmTab['titulo']) ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="card-body p-0">
            <div class="tab-content border-top px-3 py-3" id="empresaTabsContent">

                <!-- Pestaña: Información General -->
                <div class="tab-pane fade show active" id="general" role="tabpanel">
                    <form id="form-general" method="POST">
                        <input type="hidden" name="section" value="general">
                        <div class="form-msg mb-3"></div>

                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">RUC</label>
                                <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= htmlspecialchars($empresa['ruc'] ?? '') ?>" readonly>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Número Establecimiento</label>
                                <input type="text" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($empresa['establecimiento'] ?? '') ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Razón Social</label>
                                <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['nombre'] ?? '') ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Nombre Comercial</label>
                                <input type="text" name="nombre_comercial" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['nombre_comercial'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Tipo de Contribuyente</label>
                                <select name="tipo" class="form-select form-select-sm">
                                    <option value="">Seleccione...</option>
                                    <?php foreach ($tiposEmpresa as $t): ?>
                                        <option value="<?= $t['id'] ?>" <?= ($empresa['tipo'] == $t['id']) ? 'selected' : '' ?>><?= $t['nombre'] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Teléfono Empresa</label>
                                <input type="text" name="telefono" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['telefono'] ?? '') ?>">
                            </div>

                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Obligado a llevar contabilidad</label>
                                <select name="obligado_contabilidad" class="form-select form-select-sm">
                                    <option value="NO" <?= (($empresa['obligado_contabilidad'] ?? 'NO') === 'NO') ? 'selected' : '' ?>>NO</option>
                                    <option value="SI" <?= (($empresa['obligado_contabilidad'] ?? 'NO') === 'SI') ? 'selected' : '' ?>>SI</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Correo Empresa</label>
                                <input type="email" name="mail" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['mail'] ?? '') ?>">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Dirección Matriz</label>
                                <input type="text" name="direccion" class="form-control form-control-sm" id="direccion_empresa_general" value="<?= htmlspecialchars($empresa['direccion'] ?? '') ?>">
                            </div>



                            <!-- Representante Legal -->
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Nombre Representante Legal</label>
                                <input type="text" name="nom_rep_legal" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['nom_rep_legal'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Identificación Rep. Legal</label>
                                <input type="text" name="ced_rep_legal" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['ced_rep_legal'] ?? '') ?>">
                            </div>

                            <!-- Contador y Estado -->
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Nombre Contador</label>
                                <input type="text" name="nombre_contador" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['nombre_contador'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">RUC Contador</label>
                                <input type="text" name="ruc_contador" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['ruc_contador'] ?? '') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Estado Empresa</label>
                                <select name="estado" class="form-select form-select-sm bg-light" disabled>
                                    <option value="1" <?= ($empresa['estado'] == '1') ? 'selected' : '' ?>>Activa</option>
                                    <option value="0" <?= ($empresa['estado'] == '0') ? 'selected' : '' ?>>Inactiva</option>
                                </select>
                            </div>

                            <!-- Usuarios asignados a la empresa -->
                            <?php
                            $usuariosEmpresa = $usuarios_empresa ?? [];
                            $totalUsuarios   = count($usuariosEmpresa);
                            $maxUsuarios     = (int)($empresa['max_usuarios'] ?? 3);
                            $disponibles     = max(0, $maxUsuarios - $totalUsuarios);
                            $cupoLleno       = $totalUsuarios >= $maxUsuarios;
                            ?>
                            <div class="col-12">
                                <div class="card border-0 mt-3" style="background:#f8fafc;">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <h6 class="fw-bold small text-primary mb-0">
                                                <i class="bi bi-people me-2"></i>Usuarios con acceso a esta empresa
                                            </h6>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge <?= $cupoLleno ? 'bg-danger bg-opacity-10 text-danger border border-danger' : 'bg-success bg-opacity-10 text-success border border-success' ?> rounded-pill px-3" style="font-size:.72rem;">
                                                    <i class="bi bi-person-fill me-1"></i>
                                                    <?= $totalUsuarios ?>/<?= $maxUsuarios ?> asignados
                                                </span>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary rounded-pill px-2" style="font-size:.7rem;">
                                                    <?= $cupoLleno ? '<i class="bi bi-slash-circle me-1"></i>Sin cupos disponibles' : "<i class='bi bi-check-circle me-1'></i>{$disponibles} " . ($disponibles === 1 ? 'disponible' : 'disponibles') ?>
                                                </span>
                                            </div>
                                        </div>
                                        <?php if (empty($usuariosEmpresa)): ?>
                                            <p class="text-muted small mb-0"><i class="bi bi-info-circle me-1"></i>No hay usuarios asignados a esta empresa.</p>
                                        <?php else: ?>
                                            <div class="table-responsive">
                                                <table class="table table-sm mb-0" style="font-size:.78rem;">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th class="py-1 ps-2">Nombre</th>
                                                            <th class="py-1">Correo</th>
                                                            <th class="py-1 text-center">Tipo</th>
                                                            <th class="py-1 text-center pe-2">Estado</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($usuariosEmpresa as $u):
                                                            $nivelU  = (int)($u['nivel'] ?? 1);
                                                            $estadoU = (int)($u['estado'] ?? 1);
                                                            $nivelLabel = match($nivelU) {
                                                                3       => ['Super Admin', 'danger'],
                                                                2       => ['Administrador', 'info'],
                                                                default => ['Usuario', 'secondary'],
                                                            };
                                                        ?>
                                                        <tr>
                                                            <td class="py-1 ps-2 align-middle fw-semibold"><?= htmlspecialchars($u['nombre'] ?? '') ?></td>
                                                            <td class="py-1 align-middle text-muted"><?= htmlspecialchars($u['correo'] ?? '') ?></td>
                                                            <td class="py-1 text-center align-middle">
                                                                <span class="badge bg-<?= $nivelLabel[1] ?> bg-opacity-10 text-<?= $nivelLabel[1] ?> border border-<?= $nivelLabel[1] ?> border-opacity-25 rounded-pill" style="font-size:.65rem;">
                                                                    <?= $nivelLabel[0] ?>
                                                                </span>
                                                            </td>
                                                            <td class="py-1 text-center align-middle pe-2">
                                                                <span class="badge rounded-pill <?= $estadoU ? 'bg-success bg-opacity-10 text-success border border-success' : 'bg-secondary bg-opacity-10 text-secondary border border-secondary' ?>" style="font-size:.65rem;">
                                                                    <?= $estadoU ? 'Activo' : 'Inactivo' ?>
                                                                </span>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Cupo de empleados activos (lo asigna el superadministrador) -->
                            <?php if (!empty($cupo_empleados)):
                                $empLleno = $cupo_empleados['activos'] >= $cupo_empleados['max'];
                                $empLibres = max(0, $cupo_empleados['max'] - $cupo_empleados['activos']);
                            ?>
                            <div class="col-12">
                                <div class="card border-0 mt-3" style="background:#f8fafc;">
                                    <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                                        <h6 class="fw-bold small text-primary mb-0">
                                            <i class="bi bi-person-badge me-2"></i>Empleados activos permitidos
                                        </h6>
                                        <span class="badge bg-opacity-10 border <?= $empLleno ? 'bg-danger text-danger border-danger' : 'bg-success text-success border-success' ?> rounded-pill px-3" style="font-size:.72rem;">
                                            <?= $cupo_empleados['activos'] ?>/<?= $cupo_empleados['max'] ?> activos · <?= $empLleno ? 'sin cupos disponibles' : $empLibres . ($empLibres === 1 ? ' disponible' : ' disponibles') ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Cobro y Vigencia -->
                            <div class="col-12">
                                <div class="card bg-light border-0 mt-3">
                                    <div class="card-body p-3">
                                        <?php
                                        $tieneSusc = !empty($suscripcion_info);
                                        // Reventa con varias suscripciones del mismo cliente y ninguna
                                        // asignada a esta empresa: no se puede saber cuál corresponde.
                                        $suscVarias = (int) ($suscripcion_varias ?? 0);
                                        // Las indicaciones de configuración (Empresas del sistema) solo las ve el
                                        // superadministrador: el cliente no tiene acceso a esa pantalla.
                                        $esSuperadminSusc = (int) ($_SESSION['nivel'] ?? 1) >= 3;
                                        // Regalía vigente: la empresa no paga suscripción. El cliente solo ve «Plan sin costo»;
                                        // el motivo interno lo ve únicamente el superadministrador.
                                        $regaliaS = (!empty($suscripcion_regalia) && !empty($suscripcion_regalia['vigente'])) ? $suscripcion_regalia : null;
                                        ?>
                                        <div class="d-flex align-items-center justify-content-between mb-3">
                                            <h6 class="fw-bold mb-0 small text-primary"><i class="bi bi-shield-check me-2"></i>Suscripción y Vigencia del Sistema</h6>
                                            <?php if ($regaliaS): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success" style="font-size: 0.62rem;"><i class="bi bi-gift"></i> Plan sin costo</span>
                                            <?php elseif ($tieneSusc): ?>
                                                <a href="<?= rtrim(BASE_URL, '/') ?>/modulos/suscripciones" class="badge bg-success bg-opacity-10 text-success text-decoration-none" style="font-size: 0.62rem;" title="Ver en el módulo de suscripciones">
                                                    <i class="bi bi-link-45deg"></i> Vinculada a suscripción
                                                </a>
                                            <?php elseif ($suscVarias > 1): ?>
                                                <span class="badge bg-warning bg-opacity-10 text-warning" style="font-size: 0.62rem;"><i class="bi bi-exclamation-triangle"></i> Falta asignar</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary" style="font-size: 0.62rem;"><i class="bi bi-pencil"></i> Datos manuales</span>
                                            <?php endif; ?>
                                        </div>

                                        <?php
                                        // Vencimiento real (VigenciaSuscripcionService): un documento con saldo
                                        // manda sobre el próximo cobro. Mismo dato del aviso del navbar y del modal.
                                        $vigS = $suscripcion_vigencia ?? null;
                                        ?>
                                        <?php if ($vigS && ($vigS['estado'] !== 'por_vencer' || $vigS['dias'] <= 15)): ?>
                                            <?php $vencidaS = $vigS['estado'] === 'vencida'; ?>
                                            <div class="alert alert-<?= $vencidaS ? 'danger' : 'warning' ?> d-flex align-items-start py-2 px-3 mb-3" style="font-size: 0.75rem;">
                                                <i class="bi bi-<?= $vencidaS ? 'exclamation-octagon-fill' : 'hourglass-split' ?> me-2 mt-1"></i>
                                                <div>
                                                    <?php if ($vencidaS): ?>
                                                        <strong>Suscripción vencida</strong> desde el <?= date('d-m-Y', strtotime($vigS['fecha'])) ?>
                                                        <?php if ($vigS['dias'] < 0): ?>(hace <?= abs((int) $vigS['dias']) ?> <?= abs((int) $vigS['dias']) === 1 ? 'día' : 'días' ?>)<?php endif; ?>.
                                                    <?php elseif ($vigS['estado'] === 'vence_hoy'): ?>
                                                        <strong>La suscripción vence hoy</strong> (<?= date('d-m-Y', strtotime($vigS['fecha'])) ?>).
                                                    <?php else: ?>
                                                        <strong>La suscripción vence en <?= (int) $vigS['dias'] ?> <?= (int) $vigS['dias'] === 1 ? 'día' : 'días' ?></strong> (<?= date('d-m-Y', strtotime($vigS['fecha'])) ?>).
                                                    <?php endif; ?>
                                                    <?php if ($vigS['motivo'] === 'pendiente' && $vigS['saldo'] !== null): ?>
                                                        <br>Saldo pendiente: <strong>$ <?= number_format((float) $vigS['saldo'], 2) ?></strong>
                                                        <?php if (!empty($vigS['documento'])): ?>
                                                            — <?= htmlspecialchars($vigS['documento']) ?><?= $vigS['documentos_pendientes'] > 1 ? ' y ' . ($vigS['documentos_pendientes'] - 1) . ' más' : '' ?>
                                                        <?php endif; ?>
                                                    <?php elseif ($vigS['motivo'] === 'pendiente'): ?>
                                                        <br>Hay un período pendiente de pago.
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($regaliaS): ?>
                                            <div class="alert alert-success d-flex align-items-start py-2 px-3 mb-0" style="font-size: 0.75rem;">
                                                <i class="bi bi-gift me-2 mt-1"></i>
                                                <div>
                                                    <strong>Plan sin costo</strong><?php if (!empty($regaliaS['hasta'])): ?> hasta el <?= date('d-m-Y', strtotime($regaliaS['hasta'])) ?><?php endif; ?>.
                                                    <?php if ($esSuperadminSusc && !empty($regaliaS['motivo'])): ?>
                                                        <br><span class="text-muted">Regalía — Motivo: <?= htmlspecialchars($regaliaS['motivo']) ?> (solo lo ve el superadministrador).</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php elseif (!$tieneSusc && $suscVarias > 1): ?>
                                            <div class="alert alert-warning py-2 px-3 mb-0" style="font-size: 0.75rem;">
                                                <i class="bi bi-exclamation-triangle me-1"></i>
                                                <?php if ($esSuperadminSusc): ?>
                                                    El cliente al que se factura tiene <strong><?= $suscVarias ?> suscripciones</strong>.
                                                    Para mostrar la que corresponde a esta empresa, asígnala en
                                                    <strong>Configuración → Empresas del sistema</strong>, editando esta empresa
                                                    en el campo <em>«Suscripción que cubre a esta empresa»</em>.
                                                <?php else: ?>
                                                    La información de la suscripción de esta empresa no está disponible por el momento.
                                                    Si tiene dudas sobre su plan o sus pagos, comuníquese con soporte.
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($tieneSusc): ?>
                                            <?php
                                            $mapEstadoSusc = ['activo' => 'success', 'pausado' => 'warning', 'suspendido' => 'danger', 'cancelado' => 'secondary'];
                                            $mapEstadoPago = ['exitoso' => 'success', 'pendiente' => 'warning', 'fallido' => 'danger'];
                                            ?>
                                            <?php foreach ($suscripcion_info as $idx => $s): ?>
                                                <?php
                                                $estadoSusc = strtolower($s['estado'] ?? '');
                                                $colSusc = $mapEstadoSusc[$estadoSusc] ?? 'secondary';
                                                $estadoPago = strtolower($s['ultimo_pago_estado'] ?? '');
                                                $colPago = $mapEstadoPago[$estadoPago] ?? 'secondary';
                                                $ini  = $s['fecha_inicio'] ?? null;
                                                $prox = $s['proximo_cobro'] ?? null;
                                                $porcentaje = 0;
                                                $diasRestantes = 0;
                                                $colorBar = 'success';
                                                if ($ini && $prox) {
                                                    $t1 = strtotime($ini);
                                                    $t2 = strtotime($prox);
                                                    $now = time();
                                                    $total = $t2 - $t1;
                                                    if ($total > 0) {
                                                        $porcentaje = min(100, max(0, round((($now - $t1) / $total) * 100)));
                                                    }
                                                    $diasRestantes = ceil(($t2 - $now) / 86400);
                                                    if ($diasRestantes < 15) $colorBar = 'danger';
                                                    elseif ($diasRestantes < 30) $colorBar = 'warning';
                                                }
                                                $textoDias = max(0, $diasRestantes) . ' días';
                                                $anchoBar  = 100 - $porcentaje;
                                                $avisoPend = '';
                                                // Misma regla que el aviso y el modal (VigenciaSuscripcionService):
                                                // con un documento del período impago la barra NO puede verse vigente,
                                                // aunque el próximo cobro esté lejos.
                                                $vs = $vigS['por_suscripcion'][(int) ($s['id'] ?? 0)] ?? null;
                                                if ($vs) {
                                                    $dVs = (int) $vs['dias'];
                                                    if ($vs['estado'] === 'vencida') {
                                                        $colorBar  = 'danger';
                                                        $anchoBar  = 100;
                                                        $textoDias = 'Vencida hace ' . abs($dVs) . (abs($dVs) === 1 ? ' día' : ' días');
                                                    } elseif ($vs['estado'] === 'vence_hoy') {
                                                        $colorBar  = 'danger';
                                                        $textoDias = 'Vence hoy';
                                                    } elseif ($vs['motivo'] === 'pendiente') {
                                                        $colorBar  = 'warning';
                                                        $textoDias = $dVs . ($dVs === 1 ? ' día' : ' días') . ' para pagar';
                                                    }
                                                    if ($vs['motivo'] === 'pendiente') {
                                                        $avisoPend = (!empty($vs['documento']) ? htmlspecialchars($vs['documento']) : 'Período')
                                                            . ' pendiente de pago desde el ' . date('d-m-Y', strtotime($vs['fecha_periodo']))
                                                            . ' (fecha límite ' . date('d-m-Y', strtotime($vs['fecha'])) . ')'
                                                            . ($vs['saldo'] !== null ? ' · Saldo $ ' . number_format((float) $vs['saldo'], 2) : '');
                                                    }
                                                }
                                                ?>
                                                <?php if (!empty($suscripcion_sin_valores)): ?>
                                                    <!-- Modo reventa: solo estado, periodicidad y vigencia (sin montos ni detalles) -->
                                                    <div class="row g-3 align-items-center <?= $idx > 0 ? 'border-top pt-3 mt-1' : '' ?>">
                                                        <div class="col-md-3">
                                                            <div class="text-muted mb-1" style="font-size: 0.65rem;">Periodicidad</div>
                                                            <?php if (!empty($s['periodicidad'])): ?>
                                                                <span class="badge bg-info text-white rounded-pill" style="font-size: 0.65rem;">
                                                                    <i class="bi bi-arrow-repeat me-1" style="font-size: 0.55rem;"></i> <?= htmlspecialchars($s['periodicidad']) ?>
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="text-muted" style="font-size: 0.65rem;">—</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="col-md-3 border-start ps-3">
                                                            <div class="text-muted mb-1" style="font-size: 0.65rem;">Estado suscripción</div>
                                                            <span class="badge bg-<?= $colSusc ?> bg-opacity-10 text-<?= $colSusc ?> rounded-pill" style="font-size: 0.65rem;">
                                                                <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem;"></i> <?= strtoupper($estadoSusc ?: '—') ?>
                                                            </span>
                                                        </div>
                                                        <div class="col-md-6 border-start ps-4">
                                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                                <div class="text-muted" style="font-size: 0.65rem;">Vigencia: <span class="text-dark fw-bold"><?= $ini ? date('d-m-Y', strtotime($ini)) : '-' ?></span> — próximo cobro <span class="text-dark fw-bold"><?= $prox ? date('d-m-Y', strtotime($prox)) : '-' ?></span></div>
                                                                <div class="fw-bold text-<?= $colorBar ?> text-nowrap" style="font-size: 0.65rem;"><?= $textoDias ?></div>
                                                            </div>
                                                            <div class="progress" style="height: 6px; background: #e2e8f0;">
                                                                <div class="progress-bar bg-<?= $colorBar ?> progress-bar-striped progress-bar-animated" role="progressbar" style="width: <?= $anchoBar ?>%"></div>
                                                            </div>
                                                            <?php if ($avisoPend !== ''): ?><div class="text-danger mt-1" style="font-size: 0.6rem;"><i class="bi bi-exclamation-circle me-1"></i><?= $avisoPend ?></div><?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                <div class="row g-3 align-items-center <?= $idx > 0 ? 'border-top pt-3 mt-1' : '' ?>">
                                                    <div class="col-md-2">
                                                        <div class="text-muted mb-1" style="font-size: 0.65rem;">Monto suscripción</div>
                                                        <div class="fw-bold text-dark" style="font-size: 0.8rem;">$ <?= number_format((float)($s['monto'] ?? 0), 2) ?></div>
                                                        <?php if (!empty($s['periodicidad'])): ?>
                                                            <span class="badge bg-info text-white rounded-pill mt-1" style="font-size: 0.65rem;">
                                                                <i class="bi bi-arrow-repeat me-1" style="font-size: 0.55rem;"></i> <?= htmlspecialchars($s['periodicidad']) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="col-md-2 border-start ps-3">
                                                        <div class="text-muted mb-1" style="font-size: 0.65rem;">Estado suscripción</div>
                                                        <span class="badge bg-<?= $colSusc ?> bg-opacity-10 text-<?= $colSusc ?> rounded-pill" style="font-size: 0.65rem;">
                                                            <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem;"></i> <?= strtoupper($estadoSusc ?: '—') ?>
                                                        </span>
                                                    </div>
                                                    <div class="col-md-3 border-start ps-3">
                                                        <div class="text-muted mb-1" style="font-size: 0.65rem;">Estado de pago (último período)</div>
                                                        <?php
                                                        $pagoReal = $s['pago_real'] ?? null;
                                                        $mapPagoReal = ['pagado' => 'success', 'parcial' => 'warning', 'pendiente' => 'danger'];
                                                        ?>
                                                        <?php if ($pagoReal): ?>
                                                            <?php $colReal = $mapPagoReal[$pagoReal['estado']] ?? 'secondary'; ?>
                                                            <span class="badge bg-<?= $colReal ?> bg-opacity-10 text-<?= $colReal ?> rounded-pill" style="font-size: 0.65rem;">
                                                                <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem;"></i> <?= strtoupper($pagoReal['estado']) ?>
                                                            </span>
                                                            <div class="text-muted mt-1" style="font-size: 0.6rem;">
                                                                Cobrado $ <?= number_format((float)$pagoReal['cobrado'], 2) ?> / $ <?= number_format((float)$pagoReal['total'], 2) ?>
                                                                <?php if ((float)$pagoReal['saldo'] > 0): ?><br>Saldo $ <?= number_format((float)$pagoReal['saldo'], 2) ?><?php endif; ?>
                                                                <?php if ((float)$pagoReal['retenido'] > 0): ?><br>Retención $ <?= number_format((float)$pagoReal['retenido'], 2) ?><?php endif; ?>
                                                            </div>
                                                        <?php elseif ($estadoPago): ?>
                                                            <span class="badge bg-<?= $colPago ?> bg-opacity-10 text-<?= $colPago ?> rounded-pill" style="font-size: 0.65rem;"><?= strtoupper($estadoPago) ?></span>
                                                            <div class="text-muted mt-1" style="font-size: 0.6rem;">Sin factura vinculada</div>
                                                        <?php else: ?>
                                                            <span class="text-muted" style="font-size: 0.65rem;">Sin pagos registrados</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="col-md-5 border-start ps-4">
                                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                                            <div class="text-muted" style="font-size: 0.65rem;">Próximo cobro: <span class="text-dark fw-bold"><?= $prox ? date('d-m-Y', strtotime($prox)) : '-' ?></span></div>
                                                            <div class="fw-bold text-<?= $colorBar ?> text-nowrap" style="font-size: 0.65rem;"><?= $textoDias ?></div>
                                                        </div>
                                                        <div class="progress" style="height: 6px; background: #e2e8f0;">
                                                            <div class="progress-bar bg-<?= $colorBar ?> progress-bar-striped progress-bar-animated" role="progressbar" style="width: <?= $anchoBar ?>%"></div>
                                                        </div>
                                                        <?php if ($avisoPend !== ''): ?><div class="text-danger mt-1" style="font-size: 0.6rem;"><i class="bi bi-exclamation-circle me-1"></i><?= $avisoPend ?></div><?php endif; ?>
                                                        <div class="text-muted mt-1" style="font-size: 0.6rem;">Cliente: <?= htmlspecialchars($s['nombre_cliente'] ?? '') ?></div>
                                                    </div>
                                                </div>
                                                <?php if (!empty($s['items'])): ?>
                                                    <div class="mt-2">
                                                        <div class="text-muted mb-1" style="font-size: 0.62rem;"><i class="bi bi-list-ul me-1"></i>Ítems de la suscripción</div>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm mb-0 align-middle" style="font-size: 0.68rem;">
                                                                <thead>
                                                                    <tr class="text-muted">
                                                                        <th class="fw-normal">Descripción</th>
                                                                        <th class="fw-normal text-end" style="width: 70px;">Cant.</th>
                                                                        <th class="fw-normal text-end" style="width: 90px;">P. Unit.</th>
                                                                        <th class="fw-normal text-end" style="width: 55px;">IVA %</th>
                                                                        <th class="fw-normal text-end" style="width: 100px;">Subtotal</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <?php foreach ($s['items'] as $it): ?>
                                                                        <tr>
                                                                            <td><?= htmlspecialchars($it['descripcion'] ?: ($it['nombre_producto'] ?? '—')) ?></td>
                                                                            <td class="text-end"><?= rtrim(rtrim(number_format((float)($it['cantidad'] ?? 0), 2), '0'), '.') ?></td>
                                                                            <td class="text-end">$ <?= number_format((float)($it['precio_unitario'] ?? 0), 2) ?></td>
                                                                            <td class="text-end"><?= number_format((float)($it['porcentaje_iva'] ?? 0), 0) ?></td>
                                                                            <td class="text-end fw-bold">$ <?= number_format((float)($it['subtotal'] ?? 0), 2) ?></td>
                                                                        </tr>
                                                                    <?php endforeach; ?>
                                                                </tbody>
                                                                <tfoot>
                                                                    <tr class="border-top">
                                                                        <td colspan="4" class="text-end fw-bold text-muted">Total</td>
                                                                        <td class="text-end fw-bold text-dark">$ <?= number_format((float)($s['monto'] ?? 0), 2) ?></td>
                                                                    </tr>
                                                                </tfoot>
                                                            </table>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="alert alert-info d-flex align-items-center py-2 px-3 mb-3" style="font-size: 0.72rem;">
                                                <i class="bi bi-info-circle me-2"></i>
                                                <div>
                                                    <?php if ($esSuperadminSusc): ?>
                                                        No hay ninguna <strong>suscripción asociada</strong> a la empresa actual (RUC <strong><?= htmlspecialchars($empresa['ruc'] ?? '') ?></strong>).
                                                        <?php if (empty($suscripcion_controladora)): ?>
                                                            <br><span class="text-muted">No se ha definido la empresa que controla las suscripciones. Configúrala en <em>Empresas del sistema</em>.</span>
                                                        <?php endif; ?>
                                                        <br><span class="text-muted">Se muestran los datos manuales de vigencia.</span>
                                                    <?php else: ?>
                                                        Datos de vigencia del sistema para esta empresa.
                                                        <br><span class="text-muted">Si tiene dudas sobre su plan o sus pagos, comuníquese con soporte.</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="row g-3 align-items-center">
                                                <div class="col-md-3">
                                                    <div class="text-muted mb-1" style="font-size: 0.65rem;">Costo de Suscripción</div>
                                                    <div class="fw-bold text-dark" style="font-size: 0.8rem;">$ <?= number_format((float)($empresa['valor_cobro'] ?? 0), 2) ?></div>
                                                </div>
                                                <div class="col-md-3 border-start ps-3">
                                                    <div class="text-muted mb-1" style="font-size: 0.65rem;">Estado de Pago</div>
                                                    <?php $estP = strtolower($empresa['estado_pago'] ?? 'pendiente'); ?>
                                                    <span class="badge bg-<?= ($estP === 'pagado') ? 'success' : 'warning' ?> bg-opacity-10 text-<?= ($estP === 'pagado') ? 'success' : 'warning' ?> rounded-pill" style="font-size: 0.65rem;">
                                                        <i class="bi bi-circle-fill me-1" style="font-size: 0.4rem;"></i> <?= strtoupper($estP) ?>
                                                    </span>
                                                </div>
                                                <div class="col-md-6 border-start ps-4">
                                                    <?php
                                                    $desde = $empresa['periodo_vigencia_desde'] ?? null;
                                                    $hasta = $empresa['periodo_vigencia_hasta'] ?? null;
                                                    $porcentaje = 0;
                                                    $diasRestantes = 0;
                                                    $colorBar = 'primary';
                                                    if ($desde && $hasta) {
                                                        $t1 = strtotime($desde);
                                                        $t2 = strtotime($hasta);
                                                        $now = time();
                                                        $total = $t2 - $t1;
                                                        if ($total > 0) {
                                                            $transcurrido = $now - $t1;
                                                            $porcentaje = min(100, max(0, round(($transcurrido / $total) * 100)));
                                                            $diasRestantes = ceil(($t2 - $now) / 86400);
                                                            if ($diasRestantes < 15) $colorBar = 'danger';
                                                            elseif ($diasRestantes < 30) $colorBar = 'warning';
                                                        }
                                                    }
                                                    ?>
                                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                                        <div class="text-muted" style="font-size: 0.65rem;">Vigencia: <span class="text-dark fw-bold"><?= $desde ? date('d-m-Y', strtotime($desde)) : '-' ?></span> al <span class="text-dark fw-bold"><?= $hasta ? date('d-m-Y', strtotime($hasta)) : '-' ?></span></div>
                                                        <div class="fw-bold text-<?= $colorBar ?>" style="font-size: 0.65rem;"><?= max(0, $diasRestantes) ?> días restantes</div>
                                                    </div>
                                                    <div class="progress" style="height: 6px; background: #e2e8f0;">
                                                        <div class="progress-bar bg-<?= $colorBar ?> progress-bar-striped progress-bar-animated" role="progressbar" style="width: <?= 100 - $porcentaje ?>%"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Documentos Legales y Archivos de la Empresa -->
                            <div class="col-12">
                                <div class="card bg-light border-0 mt-3">
                                    <div class="card-body p-3">
                                        <h6 class="fw-bold mb-3 small text-primary"><i class="bi bi-file-earmark-text me-2"></i>Documentos Legales</h6>

                                        <?php
                                        $ultimoEnvioDocs = $documentosLegales[0] ?? null;
                                        if (!$ultimoEnvioDocs) {
                                            $docBadge = 'bg-danger';
                                            $docTxt = 'Sin enviar';
                                            $docIco = 'x-circle-fill';
                                            $docTit = 'No se han enviado los documentos legales a esta empresa.';
                                        } elseif (($ultimoEnvioDocs['estado'] ?? '') === 'aceptado') {
                                            $docBadge = 'bg-success';
                                            $docTxt = 'Aceptado';
                                            $docIco = 'check-circle-fill';
                                            $docTit = 'Aceptados el ' . date('d-m-Y H:i:s', strtotime((string) $ultimoEnvioDocs['aceptado_at']));
                                        } else {
                                            $docBadge = 'bg-warning text-dark';
                                            $docTxt = 'Pendiente de aceptación';
                                            $docIco = 'hourglass-split';
                                            $docTit = 'Enviados el ' . date('d-m-Y H:i:s', strtotime((string) $ultimoEnvioDocs['enviado_at'])) . ', aún no aceptados.';
                                        }
                                        // Se puede (re)enviar mientras no estén aceptados: sin enviar, o
                                        // enviados pero pendientes de aceptación (para insistir/reenviar el enlace).
                                        $puedeEnviarDocsLegales = !$ultimoEnvioDocs || (($ultimoEnvioDocs['estado'] ?? '') !== 'aceptado');
                                        ?>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="badge <?= $docBadge ?>" style="font-size: 0.68rem;" title="<?= htmlspecialchars($docTit) ?>">
                                                    <i class="bi bi-<?= $docIco ?> me-1"></i><?= $docTxt ?>
                                                </span>
                                                <?php if ($ultimoEnvioDocs): ?>
                                                    <span class="text-muted" style="font-size: 0.68rem;">
                                                        Enviados el <?= date('d-m-Y H:i:s', strtotime((string) $ultimoEnvioDocs['enviado_at'])) ?>
                                                        a <?= htmlspecialchars($ultimoEnvioDocs['correo_destino'] ?? '') ?>
                                                        <?php if (($ultimoEnvioDocs['estado'] ?? '') === 'aceptado'): ?>
                                                            · Aceptado por <?= htmlspecialchars($ultimoEnvioDocs['aceptado_nombre'] ?? '') ?>
                                                            el <?= date('d-m-Y H:i:s', strtotime((string) $ultimoEnvioDocs['aceptado_at'])) ?>
                                                        <?php endif; ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if (!$ultimoEnvioDocs): ?>
                                            <div class="alert alert-secondary py-2 px-3 mb-2" style="font-size: 0.72rem;">
                                                <i class="bi bi-info-circle me-1"></i>
                                                Aún no se han enviado a esta empresa el <strong>Acuerdo de Uso de Datos</strong> ni el <strong>Contrato de Uso del Sistema</strong>. Puede revisarlos abajo antes de enviarlos, al correo <strong><?= htmlspecialchars($empresa['mail'] ?? '') ?></strong>.
                                            </div>
                                        <?php endif; ?>

                                        <div class="table-responsive mb-2">
                                            <table class="table table-sm mb-0 align-middle" style="font-size: 0.75rem;">
                                                <tbody>
                                                    <tr>
                                                        <td>
                                                            <i class="bi bi-file-earmark-lock2 me-2 text-muted"></i>Acuerdo de Uso de Datos
                                                            <?php if ($ultimoEnvioDocs): ?><span class="text-muted">(v<?= (int) ($ultimoEnvioDocs['acuerdo_version'] ?? 0) ?>)</span><?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <a href="<?= rtrim(BASE_URL, '/') ?>/config/empresas-sistema?action=descargarDocumentoLegal&id=<?= (int) $id_empresa ?>&tipo=acuerdo_datos" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye me-1"></i>Ver PDF</a>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>
                                                            <i class="bi bi-file-earmark-text me-2 text-muted"></i>Contrato de Uso del Sistema
                                                            <?php if ($ultimoEnvioDocs): ?><span class="text-muted">(v<?= (int) ($ultimoEnvioDocs['contrato_version'] ?? 0) ?>)</span><?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <a href="<?= rtrim(BASE_URL, '/') ?>/config/empresas-sistema?action=descargarDocumentoLegal&id=<?= (int) $id_empresa ?>&tipo=contrato_uso" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye me-1"></i>Ver PDF</a>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <?php if ($puedeEnviarDocsLegales): ?>
                                            <!-- Debajo de la tabla, pequeño y de contorno a propósito: no debe confundirse
                                                 con el botón azul "Guardar Información General" de la misma pestaña. -->
                                            <div class="text-end mb-2">
                                                <button type="button" id="btn-enviar-documentos-legales" class="btn btn-outline-secondary" style="font-size: 0.68rem; padding: 0.1rem 0.5rem;" onclick="enviarDocumentosLegalesEmpresa(this)">
                                                    <i class="bi bi-envelope me-1"></i><?= $ultimoEnvioDocs ? 'Reenviar documentos legales' : 'Enviar documentos legales' ?>
                                                </button>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (count($documentosLegales) > 1): ?>
                                            <details class="mb-3" style="font-size: 0.7rem;">
                                                <summary class="text-muted" style="cursor: pointer;">Ver envíos anteriores (<?= count($documentosLegales) - 1 ?>)</summary>
                                                <ul class="list-unstyled mt-2 mb-0 ps-3">
                                                    <?php foreach (array_slice($documentosLegales, 1) as $ev): ?>
                                                        <li class="mb-1 text-muted">
                                                            <?= date('d-m-Y H:i:s', strtotime((string) $ev['enviado_at'])) ?> —
                                                            <?= ($ev['estado'] ?? '') === 'aceptado' ? 'Aceptado' : 'Enviado (no aceptado)' ?>
                                                            (v<?= (int) ($ev['acuerdo_version'] ?? 0) ?> / v<?= (int) ($ev['contrato_version'] ?? 0) ?>)
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </details>
                                        <?php endif; ?>

                                        <hr class="my-3">

                                        <h6 class="fw-bold mb-3 small text-primary"><i class="bi bi-folder2-open me-2"></i>Otros Documentos Cargados</h6>
                                        <?php if (empty($documentosEmpresa)): ?>
                                            <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-info-circle me-1"></i>No hay documentos adicionales cargados para esta empresa.</div>
                                        <?php else: ?>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-hover mb-0 align-middle" style="font-size: 0.75rem;">
                                                    <thead>
                                                        <tr class="text-muted">
                                                            <th class="fw-normal">Tipo</th>
                                                            <th class="fw-normal">Archivo</th>
                                                            <th class="fw-normal">Descripción</th>
                                                            <th class="fw-normal">Fecha</th>
                                                            <th class="fw-normal text-end">Acción</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php
                                                        $tiposDocTxt = ['contrato' => 'Contrato', 'ruc' => 'RUC', 'licencia' => 'Licencia', 'poder' => 'Poder', 'otro' => 'Otro'];
                                                        foreach ($documentosEmpresa as $d):
                                                            $tipoTxt = $tiposDocTxt[$d['tipo_documento'] ?? 'otro'] ?? 'Otro';
                                                        ?>
                                                            <tr>
                                                                <td><span class="badge bg-secondary bg-opacity-10 text-secondary border" style="font-size: 0.65rem;"><?= $tipoTxt ?></span></td>
                                                                <td><?= htmlspecialchars($d['nombre_original'] ?? '') ?></td>
                                                                <td class="text-muted"><?= htmlspecialchars($d['descripcion'] ?? '') ?></td>
                                                                <td class="text-muted"><?= !empty($d['fecha_subida']) ? date('d-m-Y H:i:s', strtotime($d['fecha_subida'])) : '-' ?></td>
                                                                <td class="text-end">
                                                                    <a href="<?= rtrim(BASE_URL, '/') ?>/config/empresas-sistema?action=descargarDocumento&id=<?= (int) $d['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="Descargar"><i class="bi bi-download"></i></a>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Información General</button>
                        </div>
                    </form>
                </div>

                <!-- Pestaña: Emisor Electrónico -->
                <div class="tab-pane fade" id="emisor" role="tabpanel">
                    <form id="form-emisor" class="row g-3" method="POST">
                        <input type="hidden" name="section" value="emisor">
                        <div class="col-12 form-msg mb-0"></div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Número Resolución Contribuyente Especial</label>
                            <input type="text" name="resolucion_contribuyente" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['resolucion_contribuyente'] ?? '') ?>" placeholder="Ej: 001">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tipo Régimen SRI</label>
                            <select name="id_tipo_regimen" class="form-select form-select-sm">
                                <option value="">Seleccione...</option>
                                <?php foreach ($regimenes as $r): ?>
                                    <option value="<?= $r['id'] ?>" <?= ($empresa['id_tipo_regimen'] == $r['id']) ? 'selected' : '' ?>><?= $r['nombre'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tipo Ambiente</label>
                            <?php $esDemo = filter_var($empresa['es_demo'] ?? false, FILTER_VALIDATE_BOOLEAN); ?>
                            <select name="tipo_ambiente" class="form-select form-select-sm" <?= $esDemo ? 'disabled' : '' ?> title="<?= $esDemo ? 'Empresa demo: no se puede cambiar a Producción.' : '' ?>">
                                <option value="1" <?= ($empresa['tipo_ambiente'] == 1) ? 'selected' : '' ?>>Pruebas</option>
                                <option value="2" <?= ($empresa['tipo_ambiente'] == 2) ? 'selected' : '' ?>>Producción</option>
                            </select>
                            <?php if ($esDemo): ?>
                                <input type="hidden" name="tipo_ambiente" value="1">
                                <div class="form-text text-warning-emphasis">
                                    <i class="bi bi-shield-lock me-1"></i>Empresa demo: siempre queda en Pruebas.
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Agente de Retención</label>
                            <input type="text" name="agente_retencion" class="form-control form-control-sm" value="<?= htmlspecialchars($empresa['agente_retencion'] ?? '') ?>" placeholder="Solo Nro. (ej: 1)" inputmode="numeric" pattern="[0-9]*" maxlength="8" title="Número de resolución del SRI: solo dígitos, máx. 8. Vacío = no es agente de retención.">
                            <div class="form-text" style="font-size:0.68rem;">Solo el número (SRI: máx. 8 dígitos). Vacío = no aplica.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tipo Emisión</label>
                            <select name="tipo_emision" class="form-select form-select-sm">
                                <option value="1" selected>Normal</option>
                            </select>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Configuración SRI</button>
                        </div>
                    </form>
                </div>

                <!-- Pestaña: Configuración Correo -->
                <div class="tab-pane fade" id="correo" role="tabpanel">
                    <form id="form-correo" method="POST">
                        <input type="hidden" name="section" value="correo">
                        <div class="form-msg mb-3"></div>

                        <div class="row g-3">
                            <div class="col-12 mb-2">
                                <label class="form-label small fw-bold d-block">Tipo de Correo</label>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="tipo_correo" id="tipo_camagare" value="camagare" <?= (($correo['tipo_correo'] ?? 'camagare') === 'camagare') ? 'checked' : '' ?> onchange="toggleSmtpFields()">
                                    <label class="form-check-label small" for="tipo_camagare">Usar correo de Camagare</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="tipo_correo" id="tipo_propio" value="propio" <?= (($correo['tipo_correo'] ?? '') === 'propio') ? 'checked' : '' ?> onchange="toggleSmtpFields()">
                                    <label class="form-check-label small" for="tipo_propio">Usar correo propio</label>
                                </div>
                            </div>
                            
                            <div class="col-12 mb-2">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="envio_automatico" id="envio_automatico" <?= ($correo['envio_automatico'] ?? false) ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold" for="envio_automatico">Enviar correos de forma automática (después de que un documento haya sido autorizado por el SRI)</label>
                                </div>
                            </div>

                            <div class="col-12" id="smtp_fields_container" style="display: <?= (($correo['tipo_correo'] ?? 'camagare') === 'propio') ? 'block' : 'none' ?>;">
                                <div class="row g-3 border rounded p-2 bg-light mb-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">Host SMTP</label>
                                        <input type="text" name="host" class="form-control form-control-sm" value="<?= htmlspecialchars($correo['host'] ?? '') ?>" placeholder="ej: smtp.gmail.com">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small fw-bold">Puerto</label>
                                        <input type="number" name="puerto" class="form-control form-control-sm" value="<?= htmlspecialchars($correo['puerto'] ?? '') ?>" placeholder="587">
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mt-4 pt-1">
                                            <input class="form-check-input" type="checkbox" name="ssl_habilitado" id="ssl_habilitado" <?= ($correo['ssl_habilitado'] ?? true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="ssl_habilitado">SSL/TLS Habilitado</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">Usuario/Correo Emisor</label>
                                        <input type="email" name="correo_emisor" class="form-control form-control-sm" value="<?= htmlspecialchars($correo['correo_emisor'] ?? '') ?>" placeholder="correo@ejemplo.com">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">Contraseña del Correo</label>
                                        <div class="input-group input-group-sm">
                                            <input type="password" name="password_correo_emisor" class="form-control" autocomplete="new-password" value="<?= htmlspecialchars($correo['password_correo_emisor'] ?? '') ?>">
                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword(this)"><i class="bi bi-eye"></i></button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tarjeta informativa: cómo obtener host/puerto/SSL según el proveedor de correo -->
                                <div class="card border-info-subtle bg-info bg-opacity-10 mb-2">
                                    <div class="card-body p-2">
                                        <p class="small fw-bold mb-2 text-info-emphasis"><i class="bi bi-info-circle me-1"></i> ¿No sabes qué Host, Puerto o SSL usar? Guíate según tu proveedor de correo:</p>
                                        <div class="accordion accordion-flush" id="accordionCorreoAyuda">
                                            <div class="accordion-item">
                                                <h2 class="accordion-header" id="headingGmail">
                                                    <button class="accordion-button collapsed py-2 small fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseGmail" aria-expanded="false" aria-controls="collapseGmail">
                                                        <i class="bi bi-envelope-at me-2"></i> Gmail / Google Workspace
                                                    </button>
                                                </h2>
                                                <div id="collapseGmail" class="accordion-collapse collapse" aria-labelledby="headingGmail" data-bs-parent="#accordionCorreoAyuda">
                                                    <div class="accordion-body small py-2">
                                                        <ul class="mb-1 ps-3">
                                                            <li><strong>Host:</strong> smtp.gmail.com</li>
                                                            <li><strong>Puerto:</strong> 587 (con SSL/TLS habilitado). También funciona el puerto 465.</li>
                                                            <li><strong>Usuario:</strong> tu correo completo (ej: nombre@gmail.com)</li>
                                                            <li><strong>Contraseña:</strong> Gmail <u>no acepta tu contraseña normal</u>. Debes activar la verificación en dos pasos y generar una <strong>"Contraseña de aplicación"</strong> en <span class="text-body">myaccount.google.com → Seguridad → Verificación en dos pasos → Contraseñas de aplicaciones</span>, y usar esa clave de 16 caracteres aquí.</li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="accordion-item">
                                                <h2 class="accordion-header" id="headingOutlook">
                                                    <button class="accordion-button collapsed py-2 small fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOutlook" aria-expanded="false" aria-controls="collapseOutlook">
                                                        <i class="bi bi-envelope-at me-2"></i> Outlook / Hotmail / Office 365
                                                    </button>
                                                </h2>
                                                <div id="collapseOutlook" class="accordion-collapse collapse" aria-labelledby="headingOutlook" data-bs-parent="#accordionCorreoAyuda">
                                                    <div class="accordion-body small py-2">
                                                        <ul class="mb-1 ps-3">
                                                            <li><strong>Host:</strong> smtp.office365.com (cuentas @outlook.com, @hotmail.com y Office 365)</li>
                                                            <li><strong>Puerto:</strong> 587 (con SSL/TLS habilitado)</li>
                                                            <li><strong>Usuario:</strong> tu correo completo (ej: nombre@outlook.com)</li>
                                                            <li><strong>Contraseña:</strong> si tienes activada la verificación en dos pasos (recomendado), Microsoft exige generar una <strong>"Contraseña de aplicación"</strong> en account.microsoft.com → Seguridad, en lugar de tu contraseña normal.</li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="accordion-item">
                                                <h2 class="accordion-header" id="headingOtro">
                                                    <button class="accordion-button collapsed py-2 small fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOtro" aria-expanded="false" aria-controls="collapseOtro">
                                                        <i class="bi bi-envelope-at me-2"></i> Correo propio / dominio empresarial (cPanel, Zoho, etc.)
                                                    </button>
                                                </h2>
                                                <div id="collapseOtro" class="accordion-collapse collapse" aria-labelledby="headingOtro" data-bs-parent="#accordionCorreoAyuda">
                                                    <div class="accordion-body small py-2">
                                                        <ul class="mb-1 ps-3">
                                                            <li><strong>Host:</strong> normalmente <code>mail.tudominio.com</code> o <code>smtp.tudominio.com</code> — lo indica tu proveedor de hosting o correo.</li>
                                                            <li><strong>Puerto:</strong> 587 (SSL/TLS, recomendado) o 465 (SSL directo).</li>
                                                            <li><strong>Usuario:</strong> tu correo completo (ej: nombre@tudominio.com)</li>
                                                            <li><strong>Contraseña:</strong> la contraseña normal de esa cuenta de correo.</li>
                                                            <li>En cPanel: entra a <em>Cuentas de correo</em> → tu cuenta → <em>Configurar cliente de correo</em> para ver los datos exactos de tu proveedor.</li>
                                                        </ul>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="small mb-0 mt-2 text-muted"><i class="bi bi-lightbulb me-1"></i> Guarda la configuración y usa el botón <strong>"Probar Envío"</strong> para confirmar que todo funciona antes de activar el envío automático.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-12 mt-2">
                                <label class="form-label small fw-bold">Asunto predeterminado del correo</label>
                                <input type="text" name="asunto_correo" id="asunto_correo" class="form-control form-control-sm" maxlength="<?= \App\Helpers\AsuntoCorreo::LARGO_MAXIMO ?>" value="<?= htmlspecialchars($correo['asunto_correo'] ?? '') ?>" placeholder="Ej.: {ruc} {tipo_documento} {numero}">
                                <div class="form-text small mb-1">
                                    Puede escribir un texto fijo o armar el asunto con los datos de cada comprobante. Haga clic en una etiqueta para insertarla:
                                </div>
                                <div class="d-flex flex-wrap gap-1" id="asunto_correo_etiquetas">
                                    <?php foreach (\App\Helpers\AsuntoCorreo::ETIQUETAS as $etq => [$etqDescripcion, $etqEjemplo]): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:.72rem;"
                                                data-etiqueta="<?= htmlspecialchars($etq) ?>"
                                                title="<?= htmlspecialchars($etqDescripcion . ' — ej.: ' . $etqEjemplo) ?>">{<?= htmlspecialchars($etq) ?>}</button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="small text-muted mt-1">
                                    <i class="bi bi-eye me-1"></i>Así llegaría: <strong id="asunto_correo_vista"></strong>
                                </div>
                                <script>
                                (function () {
                                    const input  = document.getElementById('asunto_correo');
                                    const vista  = document.getElementById('asunto_correo_vista');
                                    const chips  = document.getElementById('asunto_correo_etiquetas');
                                    const EJEMPLOS   = <?= json_encode(\App\Helpers\AsuntoCorreo::ejemplos(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
                                    const POR_DEFECTO = <?= json_encode(\App\Helpers\AsuntoCorreo::POR_DEFECTO, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
                                    if (!input || !vista || !chips) return;

                                    // Misma regla que AsuntoCorreo::armar(): etiqueta desconocida se deja como está.
                                    function pintarVista() {
                                        const texto = input.value.trim().replace(/\{\s*([a-zA-Z_]+)\s*\}/g, (m, clave) => {
                                            clave = clave.toLowerCase();
                                            return Object.prototype.hasOwnProperty.call(EJEMPLOS, clave) ? EJEMPLOS[clave] : m;
                                        }).replace(/\s+/g, ' ').trim();
                                        vista.textContent = texto || POR_DEFECTO;
                                    }

                                    chips.addEventListener('click', (e) => {
                                        const btn = e.target.closest('[data-etiqueta]');
                                        if (!btn) return;
                                        const etiqueta = '{' + btn.dataset.etiqueta + '}';
                                        const ini = input.selectionStart ?? input.value.length;
                                        const fin = input.selectionEnd ?? input.value.length;
                                        const antes = input.value.slice(0, ini);
                                        const sep = antes !== '' && !/\s$/.test(antes) ? ' ' : '';
                                        input.value = antes + sep + etiqueta + input.value.slice(fin);
                                        const pos = (antes + sep + etiqueta).length;
                                        input.focus();
                                        input.setSelectionRange(pos, pos);
                                        pintarVista();
                                    });
                                    input.addEventListener('input', pintarVista);
                                    pintarVista();
                                })();
                                </script>
                            </div>
                            <div class="col-md-12 mt-2">
                                <label class="form-label small fw-bold d-block">¿Cómo se envía el cuerpo del correo?</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="modo_cuerpo_correo" id="modo_cuerpo_diseno" value="diseno" <?= (($correo['modo_cuerpo_correo'] ?? 'diseno') !== 'propio') ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="modo_cuerpo_diseno">
                                        <strong>Usar el diseño del sistema</strong> — su texto se muestra dentro del correo diseñado, que ya incluye el logo de la empresa, los datos del comprobante (número, fecha, autorización y valor), la firma con la razón social y el pie de confidencialidad.
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="modo_cuerpo_correo" id="modo_cuerpo_propio" value="propio" <?= (($correo['modo_cuerpo_correo'] ?? 'diseno') === 'propio') ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="modo_cuerpo_propio">
                                        <strong>Enviar solo mi contenido</strong> — se envía únicamente lo que usted escriba abajo, sin el diseño del sistema. Escriba entonces el correo completo (saludo, mensaje y despedida). Si lo deja vacío, se usará el diseño del sistema para no enviar un correo en blanco.
                                    </label>
                                </div>
                            </div>

                            <?php if (!empty($portal_comprobantes['disponible'])): ?>
                            <div class="col-md-12 mt-2">
                                <input type="hidden" name="publicar_portal_comprobantes" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="publicar_portal_comprobantes" id="publicar_portal_comprobantes" value="1" <?= !empty($portal_comprobantes['publicar']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="publicar_portal_comprobantes">
                                        <strong>Publicar mis comprobantes en el portal «Mis comprobantes»</strong> — el correo de cada comprobante autorizado lleva el botón <em>Ver y descargar todos mis comprobantes</em>. Sus clientes y proveedores entran con su cédula o RUC, verifican un código enviado al correo registrado en su ficha y descargan el PDF y el XML de lo que usted les emitió.
                                        <?php if (!empty($portal_comprobantes['url'])): ?>
                                            <a href="<?= htmlspecialchars($portal_comprobantes['url']) ?>" target="_blank" rel="noopener">Abrir el portal</a>
                                        <?php endif; ?>
                                    </label>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="col-md-12 mt-2">
                                <label class="form-label small fw-bold">Cuerpo del correo (Diseño HTML)</label>
                                <!-- Contenedor para Quill -->
                                <div id="cuerpo_correo_editor" style="height: 250px; background: white;"><?= $correo['cuerpo_correo'] ?? '' ?></div>
                                <!-- Input oculto donde se guardará el HTML para enviar al servidor -->
                                <input type="hidden" name="cuerpo_correo" id="cuerpo_correo_input" value="<?= htmlspecialchars($correo['cuerpo_correo'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="col-12 mt-4 text-end">
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3 me-2" onclick="probarEnvioCorreo()"><i class="bi bi-send"></i> Probar Envío</button>
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Configuración SMTP</button>
                        </div>
                    </form>
                </div>

                <!-- Pestaña: Firma Electrónica -->
                <div class="tab-pane fade" id="firma" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-md-5">
                            <form id="form-firma" class="p-4 border rounded bg-light shadow-sm" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="section" value="firma">
                                <div class="form-msg mb-3"></div>
                                <h6 class="fw-bold mb-3 small"><i class="bi bi-key-fill me-2"></i>Cargar Nueva Firma</h6>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Archivo de Firma (.p12)</label>
                                    <input type="file" name="archivo_p12" class="form-control form-control-sm" accept=".p12" required>
                                    <div class="form-text small" style="font-size: 0.65rem;">Sube tu certificado de firma electrónica emitido por el SRI.</div>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label small fw-bold">Contraseña de la Firma</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="password_firma" class="form-control" autocomplete="new-password" required>
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword(this)"><i class="bi bi-eye"></i></button>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-success btn-sm w-100 fw-bold py-2">ACTIVAR FIRMA</button>
                            </form>
                        </div>
                        <div class="col-md-7">
                            <h6 class="fw-bold mb-3 small"><i class="bi bi-clock-history me-2"></i>Historial de Firmas</h6>
                            <div class="table-responsive" style="max-height: 300px;">
                                <table class="table table-sm table-hover small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Archivo</th>
                                            <th>Fecha Emisión</th>
                                            <th>Vigencia Hasta</th>
                                            <th>Contraseña</th>
                                            <th class="text-center">Estado</th>
                                            <th class="text-center">Descargar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($firmas)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center text-muted py-4">No hay firmas cargadas anteriormente.</td>
                                            </tr>
                                            <?php else: foreach ($firmas as $f): ?>
                                                <tr>
                                                    <td class="align-middle"><?= htmlspecialchars($f['archivo_nombre']) ?></td>
                                                    <td class="align-middle"><?= $f['fecha_emision'] ? date('d-m-Y', strtotime($f['fecha_emision'])) : '-' ?></td>
                                                    <td class="align-middle"><?= $f['fecha_expiracion'] ? date('d-m-Y', strtotime($f['fecha_expiracion'])) : '-' ?></td>
                                                    <td class="align-middle">
                                                        <div class="d-flex align-items-center">
                                                            <input type="password" class="form-control form-control-sm border-0 bg-transparent p-0 shadow-none text-muted" value="<?= htmlspecialchars($f['password_firma'] ?? '') ?>" readonly style="width: 140px; min-width: 100px;">
                                                            <button class="btn btn-link text-muted p-0 ms-2 text-decoration-none shadow-none" type="button" onclick="togglePassword(this)">
                                                                <i class="bi bi-eye"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    <td class="text-center align-middle">
                                                        <span class="badge bg-<?= $f['es_activo'] ? 'success' : 'secondary' ?> bg-opacity-10 text-<?= $f['es_activo'] ? 'success' : 'secondary' ?> border border-<?= $f['es_activo'] ? 'success' : 'secondary' ?> rounded-pill" style="font-size: 0.65rem;">
                                                            <?= $f['es_activo'] ? 'VIGENTE' : 'CADUCADA/ANTERIOR' ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        <a href="<?= $base ?>/modulos/empresa/descargarFirma?id=<?= $f['id'] ?>" class="btn btn-link btn-sm text-primary p-0 shadow-none"><i class="bi bi-cloud-download fs-5"></i></a>
                                                    </td>
                                                </tr>
                                        <?php endforeach;
                                        endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pestaña: Establecimiento -->
                <div class="tab-pane fade" id="establecimientos" role="tabpanel">
                    <?php
                    // Siempre el establecimiento Activo (primero de la lista, ver
                    // EmpresaRepository::getEstablecimientos()). Si la empresa tiene más de
                    // uno (dato anómalo), este módulo solo muestra/edita el activo — cuál lo
                    // está se administra desde Configuración → Empresas del sistema.
                    $est = !empty($establecimientos) ? $establecimientos[0] : null;
                    ?>

                    <!-- Matriz del grupo RUC: distinto del "Tipo" (Matriz/Sucursal) del establecimiento SRI de
                         abajo, que es solo una etiqueta. Este flag es el que usan los procesos que consolidan
                         varios establecimientos del mismo RUC (ej. Declaración de IVA/Retenciones). -->
                    <div class="alert <?= !empty($empresa['es_matriz']) ? 'alert-success' : 'alert-light border' ?> d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <i class="bi bi-building-fill-check me-2"></i>
                            <strong>
                                <?= !empty($empresa['es_matriz'])
                                    ? 'Este es el establecimiento matriz del RUC ' . htmlspecialchars((string)($empresa['ruc'] ?? ''))
                                    : 'Este NO es el establecimiento matriz del RUC ' . htmlspecialchars((string)($empresa['ruc'] ?? '')) ?>
                            </strong>
                            <div class="small text-muted mt-1" style="font-size:.72rem;">
                                Los procesos que consolidan varios establecimientos del mismo RUC (ej. Declaración de IVA / Retenciones)
                                se ejecutan siempre contra el establecimiento matriz. Solo un establecimiento por RUC puede serlo.
                            </div>
                        </div>
                        <?php if (!empty($empresa['es_matriz'])): ?>
                            <span class="badge bg-success flex-shrink-0 ms-3"><i class="bi bi-check-circle me-1"></i>Es la matriz</span>
                        <?php else: ?>
                            <form id="form-matriz" method="POST" class="flex-shrink-0 ms-3">
                                <input type="hidden" name="section" value="matriz">
                                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="bi bi-building-fill-check me-1"></i>Marcar como matriz</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if ($est): ?>
                        <form id="form-establecimiento-directo" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="section" value="establecimiento">
                            <input type="hidden" name="id" value="<?= htmlspecialchars((string)($est['id'] ?? '')) ?>">
                            <div class="form-msg mb-3"></div>

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Código</label>
                                    <input type="text" name="codigo" class="form-control form-control-sm fw-bold bg-light" value="<?= htmlspecialchars((string)($est['codigo'] ?? '')) ?>" readonly title="El código del establecimiento se administra desde Configuración → Empresas del sistema.">
                                </div>
                                <div class="col-md-9">
                                    <label class="form-label small fw-bold">Nombre Establecimiento</label>
                                    <input type="text" name="nombre" class="form-control form-control-sm" required value="<?= htmlspecialchars((string)($est['nombre'] ?? '')) ?>">
                                </div>
                                <!-- Tipo y Estado se administran desde Configuración → Empresas del
                                     sistema, no desde aquí; se reenvían sin cambios para no alterarlos. -->
                                <input type="hidden" name="tipo" value="<?= htmlspecialchars((string) ($est['tipo'] ?? 'Matriz')) ?>">
                                <input type="hidden" name="estado" value="<?= strtolower((string) ($est['estado'] ?? '')) === 'activo' ? 'activo' : 'inactivo' ?>">
                                <div class="col-md-12">
                                    <label class="form-label small fw-bold">Dirección Completa</label>
                                    <textarea name="direccion" id="est-direccion-input" class="form-control form-control-sm" rows="2" required><?= htmlspecialchars((string)($est['direccion'] ?? '')) ?></textarea>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label small fw-bold">Logo del Establecimiento</label>
                                    <div class="d-flex align-items-center gap-3 flex-wrap">

                                        <!-- Miniatura actual / preview -->
                                        <div class="d-flex flex-column align-items-center gap-1 flex-shrink-0">
                                            <div class="border rounded-2 bg-light d-flex align-items-center justify-content-center overflow-hidden"
                                                 style="width:110px;height:80px;" id="est-logo-wrap">
                                                <?php if (!empty($est['logo_ruta'])): ?>
                                                    <img id="est-logo-preview"
                                                         src="<?= htmlspecialchars((string)$est['logo_ruta']) ?>"
                                                         alt="Logo actual"
                                                         style="max-width:108px;max-height:78px;object-fit:contain;"
                                                         onerror="this.style.display='none';document.getElementById('est-logo-placeholder').style.display='flex';">
                                                    <div id="est-logo-placeholder" class="flex-column align-items-center justify-content-center text-muted" style="display:none;font-size:.65rem;text-align:center;">
                                                        <i class="bi bi-image fs-4 d-block mb-1"></i>Sin logo
                                                    </div>
                                                <?php else: ?>
                                                    <img id="est-logo-preview" src="" alt="" style="max-width:108px;max-height:78px;object-fit:contain;display:none;">
                                                    <div id="est-logo-placeholder" class="flex-column align-items-center justify-content-center text-muted" style="display:flex;font-size:.65rem;text-align:center;">
                                                        <i class="bi bi-image fs-4 d-block mb-1"></i>Sin logo
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($est['logo_ruta'])): ?>
                                                <a href="<?= htmlspecialchars((string)$est['logo_ruta']) ?>" download target="_blank" rel="noopener"
                                                   class="small text-decoration-none" style="font-size:.65rem;">
                                                    <i class="bi bi-download me-1"></i>Descargar logo actual
                                                </a>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Input de archivo -->
                                        <div class="flex-grow-1">
                                            <input type="file" name="logo_establecimiento" id="est-logo-input"
                                                   class="form-control form-control-sm" accept="image/png,image/jpeg,image/gif,image/webp"
                                                   onchange="previewLogoEst(this)">
                                            <div class="form-text" style="font-size:.65rem;">
                                                PNG, JPG o GIF. Recomendado fondo transparente. Máx. 2 MB.
                                                <?php if (!empty($est['logo_ruta'])): ?>
                                                    <br><span class="text-success"><i class="bi bi-check-circle me-1"></i>Logo actual guardado.</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="alert alert-light border py-2 px-2 mt-2 mb-0" style="font-size:.68rem;">
                                                <i class="bi bi-info-circle me-1 text-primary"></i>
                                                <strong>Espacio del logo en el PDF (factura, NC, retención, liquidación, guía, recibo):</strong>
                                                un recuadro de <strong>81&nbsp;mm × 25.4&nbsp;mm</strong> (≈ relación de aspecto <strong>3.2&nbsp;: 1</strong>, panorámico).
                                                El logo se ajusta completo dentro del recuadro sin deformarse (se centra y se reduce si hace falta),
                                                así que un logo <strong>horizontal/apaisado</strong> aprovecha mejor el espacio que uno cuadrado o vertical.
                                                Resolución sugerida para buena nitidez al imprimir: <strong>~960 × 300&nbsp;px</strong> (o mayor, misma proporción).
                                            </div>
                                        </div>

                                    </div>
                                </div>
                                <div class="col-12 mt-3">
                                    <h6 class="fw-bold fs-6 text-primary mb-3"><i class="bi bi-file-earmark-text me-2"></i>Mensaje Personalizado en PDF</h6>
                                    <p class="text-muted small mb-3">Este mensaje aparecerá en la parte inferior del PDF de la factura (ideal para Cuentas Bancarias, Notas, etc.).</p>
                                    <div class="row g-3">
                                        <div class="col-md-12">
                                            <label class="form-label small fw-bold">Título del Mensaje</label>
                                            <input type="text" name="leyenda_pdf_titulo" class="form-control form-control-sm" placeholder="Ej: CUENTAS BANCARIAS" value="<?= htmlspecialchars((string)($est['leyenda_pdf_titulo'] ?? '')) ?>">
                                        </div>
                                        <div class="col-md-12">
                                            <label class="form-label small fw-bold">Contenido del Mensaje</label>
                                            <textarea name="leyenda_pdf_mensaje" class="form-control form-control-sm" rows="3" placeholder="Escribe aquí los datos..."><?= htmlspecialchars((string)($est['leyenda_pdf_mensaje'] ?? '')) ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mt-4 text-end">
                                <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Información del Establecimiento</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-info">No se encontró información del establecimiento.</div>
                    <?php endif; ?>
                </div>

                <!-- Pestaña: Secuenciales -->
                <div class="tab-pane fade" id="secuenciales" role="tabpanel">
                    <?php
                    // Se muestran TODOS los puntos de emisión, activos e inactivos: un punto
                    // inactivo (p. ej. el dedicado a "Facturas de reembolso" que se crea
                    // inactivo al dar de alta la empresa, ver EmpresaInicializadorService)
                    // debe poder preconfigurarse aquí — con cualquier tipo de documento, no
                    // solo el que le dio origen — antes de activarlo desde su botón
                    // editar. Mientras esté inactivo, no se puede emitir desde
                    // él (se marca con el badge "Inactivo"), pero sí configurar.
                    // Activos primero: son los que se usan para emitir documentos, así que
                    // conviene tenerlos a mano sin desplazarse. usort() es estable desde
                    // PHP 8, así que dentro de cada grupo se conserva el orden que ya trae
                    // getPuntosEmision() (por establecimiento y código de punto).
                    $puntosSec = $puntos;
                    usort($puntosSec, static function ($a, $b) {
                        $aActivo = strtolower((string) ($a['estado'] ?? 'activo')) === 'activo' ? 0 : 1;
                        $bActivo = strtolower((string) ($b['estado'] ?? 'activo')) === 'activo' ? 0 : 1;
                        return $aActivo <=> $bActivo;
                    });
                    ?>
                    <!-- Tarjeta informativa: cómo nombrar y crear secuenciales -->
                    <div class="card border-0 mb-3" style="background:#eff6ff;">
                        <div class="card-body p-3">
                            <div class="d-flex align-items-center justify-content-between" role="button" data-bs-toggle="collapse" data-bs-target="#sec-ayuda" aria-expanded="false">
                                <h6 class="fw-bold small text-primary mb-0"><i class="bi bi-info-circle me-2"></i>¿Cómo funcionan los secuenciales? (nombres válidos y cómo crearlos)</h6>
                                <i class="bi bi-chevron-down text-primary"></i>
                            </div>
                            <div class="collapse mt-3" id="sec-ayuda">
                                <div class="small text-muted mb-3" style="font-size:0.78rem;">
                                    El secuencial es el <strong>número inicial</strong> de cada tipo de documento, <strong>por punto de emisión</strong>. El sistema detecta huecos (números faltantes) desde ese inicial y nunca asigna un número menor al configurado.
                                </div>
                                <div class="alert alert-warning py-2 px-3 small mb-3" style="font-size:0.76rem;">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    <strong>Importante:</strong> el nombre del secuencial debe escribirse <strong>idéntico</strong> a uno de los siguientes (respetando mayúsculas y tildes); si no coincide, el módulo correspondiente no tomará su numeración.
                                </div>
                                <div class="row g-2">
                                    <?php foreach (($tiposSecuencialAgrupados ?? []) as $area => $tipos): ?>
                                        <div class="col-md-6 col-lg-4">
                                            <div class="border rounded-3 bg-white h-100 p-2">
                                                <div class="fw-bold text-secondary text-uppercase mb-1" style="font-size:0.66rem;letter-spacing:.03em;"><?= htmlspecialchars($area) ?></div>
                                                <?php foreach ($tipos as $t): ?>
                                                    <div class="d-flex align-items-center mb-1">
                                                        <code class="text-dark bg-light px-2 py-1 rounded" style="font-size:0.72rem;"><?= htmlspecialchars($t) ?></code>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (!empty($tiposSecuencialModoFecha)): ?>
                                    <div class="border rounded-3 bg-white p-2 mt-3">
                                        <div class="fw-bold text-secondary text-uppercase mb-1" style="font-size:0.66rem;letter-spacing:.03em;">Modo de numeración</div>
                                        <div class="small text-muted" style="font-size:0.76rem;">
                                            Cada tipo elige cómo se calcula su siguiente número:
                                            <ul class="mb-1 mt-1 ps-3">
                                                <li><strong>Consecutivo</strong> (el de siempre): un correlativo corrido que nunca se reinicia — <code>000000017</code>.</li>
                                                <li><strong>Por fecha de emisión</strong>: el correlativo vuelve a empezar en cada periodo y el periodo va como prefijo, dentro de los mismos 9 dígitos. El año siempre ocupa 4 dígitos y el mes 2; el correlativo se lleva lo que sobra.
                                                    <em>Anual</em> → <code>2026</code>+<code>00017</code> = <code>202600017</code> (documento 17 del año 2026); <em>Mensual</em> → <code>202609</code>+<code>017</code> = <code>202609017</code> (documento 17 de septiembre de 2026).
                                                    Eso da 99.999 documentos al año o 999 al mes por punto de emisión; si un periodo se queda corto, el número gana un dígito (<code>2026091000</code>) en vez de invadir el periodo siguiente.</li>
                                            </ul>
                                            La opción solo aparece en los documentos <strong>internos</strong>: los que se envían al SRI (facturas, notas de crédito y débito, guías, liquidaciones, retenciones) numeran siempre de forma consecutiva, porque su secuencial forma parte de la clave de acceso.
                                            <div class="mt-1"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Cambiar el modo solo afecta a los documentos <strong>nuevos</strong>: los ya emitidos conservan su número. Y si se pasa de <em>mensual</em> a <em>anual</em> dentro del mismo año, los números nuevos arrancan por debajo de los ya emitidos (<code>202600001</code> es menor que <code>202609017</code>), aunque nunca se repiten.</div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="small text-muted mt-3" style="font-size:0.76rem;">
                                    <strong>Cómo crearlos desde aquí:</strong>
                                    <ul class="mb-0 mt-1 ps-3">
                                        <li>En cualquier punto, activo o recién creado, elija el tipo en el <strong>selector "Agregar Tipo Documento"</strong> — solo aparecen los que faltan en ese punto — y presione <strong>Agregar</strong> (o escriba uno personalizado con "Otro").</li>
                                        <li>Si faltan varios tipos, el botón <strong>"Agregar todos los faltantes"</strong> (junto a Agregar) los agrega todos de una vez, con el mismo resultado que agregarlos uno por uno.</li>
                                        <li>Puede <strong>editar</strong> el nombre (ícono lápiz) y el <strong>número inicial</strong> de cada uno, y luego <strong>Guardar</strong>.</li>
                                        <li>Puede <strong>eliminar</strong> un tipo (ícono papelera) mientras no tenga documentos emitidos en ese punto; si ya los tiene, el sistema lo bloquea.</li>
                                        <li>Dos tipos que ante el SRI son el mismo comprobante (mismo codDoc, p. ej. Facturas de venta / Facturas de reembolso) nunca se crean juntos en el mismo punto: numerarían el mismo documento dos veces.</li>
                                        <li>Algunos tipos (p. ej. <strong>Facturas de reembolso</strong>) solo pueden existir en <strong>un único punto</strong> de toda la empresa: si ya está configurado en otro punto, no aparece en el selector de este.</li>
                                        <li>Un punto marcado <strong>Inactivo</strong> (p. ej. el que se crea automáticamente para Facturas de Reembolso) se puede configurar aquí igual que cualquier otro — incluso con otros tipos de documento, no solo el que le dio origen — pero no podrá emitir documentos hasta activarlo con el botón <i class="bi bi-pencil-square"></i> (editar) del punto, en la lista de la izquierda.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row g-4">
                        <div class="col-md-4 border-end">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <label class="form-label small fw-bold mb-0 text-primary">Puntos de Emisión</label>
                                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" onclick="nuevoPunto()"><i class="bi bi-plus-lg me-1"></i>Nuevo Punto</button>
                            </div>
                            <div class="list-group list-group-flush small rounded-3 border" id="secuenciales-puntos-list">
                                <?php if (empty($puntosSec)): ?>
                                    <div class="list-group-item text-muted small py-3"><i class="bi bi-info-circle me-1"></i>No hay puntos de emisión. Cree el primero con <strong>Nuevo Punto</strong>.</div>
                                <?php else: foreach ($puntosSec as $idx => $p): $ptoInactivo = strtolower((string)($p['estado'] ?? 'activo')) !== 'activo'; ?>
                                    <a href="#" class="list-group-item list-group-item-action py-2 <?= ($idx === 0) ? 'active' : '' ?>"
                                        data-punto-id="<?= (int)($p['id'] ?? 0) ?>"
                                        onclick="event.preventDefault(); cargarSecuenciales(this, <?= (int)($p['id'] ?? 0) ?>)">
                                        <div class="d-flex align-items-center gap-2 w-100">
                                            <?php if (!empty($p['logo_ruta'])): ?>
                                                <span class="border rounded-2 bg-white d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0" style="width:38px;height:38px;">
                                                    <img src="<?= htmlspecialchars((string) $p['logo_ruta']) ?>" alt="Logo del punto" style="max-width:36px;max-height:36px;object-fit:contain;">
                                                </span>
                                            <?php else: ?>
                                                <span class="bg-primary bg-opacity-10 text-primary rounded-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width:38px;height:38px;">
                                                    <i class="bi bi-shop"></i>
                                                </span>
                                            <?php endif; ?>
                                            <span class="flex-grow-1 min-w-0">
                                                <span class="fw-medium d-block text-truncate"><?= htmlspecialchars((string) $p['codigo_punto']) ?> - <?= htmlspecialchars((string) $p['nombre']) ?></span>
                                                <span class="d-block opacity-75" style="font-size:.65rem;">
                                                    <?= !empty($p['logo_ruta']) ? '<i class="bi bi-image me-1"></i>Logo propio' : '<i class="bi bi-building me-1"></i>Logo del establecimiento' ?>
                                                </span>
                                            </span>
                                            <?php if ($ptoInactivo): ?>
                                                <span class="badge bg-danger" style="font-size: 0.62rem;" title="Este punto está inactivo: se puede configurar aquí, pero no se pueden emitir documentos desde él hasta activarlo (botón editar del punto).">Inactivo</span>
                                            <?php else: ?>
                                                <span class="badge bg-success" style="font-size: 0.62rem;">Activo</span>
                                            <?php endif; ?>
                                            <span role="button" class="btn btn-sm btn-light border py-0 px-1 flex-shrink-0" title="Editar punto (nombre, código, estado, logo)"
                                                data-punto='<?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>'
                                                onclick="event.preventDefault(); event.stopPropagation(); editarPunto(this)">
                                                <i class="bi bi-pencil-square"></i>
                                            </span>
                                        </div>
                                    </a>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <div class="col-md-8 bg-light bg-opacity-50 p-4 rounded-3 border">
                            <form id="form-secuenciales" method="POST">
                                <input type="hidden" name="section" value="secuenciales">
                                <input type="hidden" name="id_punto_emision" id="sec-punto-id" value="<?= $puntosSec[0]['id'] ?? '' ?>">
                                <?php if (!empty($puntosSec)): ?>
                                <div class="d-flex justify-content-end mb-2">
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                                                title="PDF con los números que faltan en cada serie, por qué faltan y quién eliminó el documento (solo producción)">
                                            <i class="bi bi-file-earmark-pdf me-1"></i>Secuenciales faltantes
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end small">
                                            <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); pdfSecuencialesFaltantes(false)"><i class="bi bi-shop me-2"></i>Del punto seleccionado</a></li>
                                            <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); pdfSecuencialesFaltantes(true)"><i class="bi bi-diagram-3 me-2"></i>De todos los puntos</a></li>
                                        </ul>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <div class="form-msg mb-3"></div>
                                <div class="row g-3" id="secuenciales-fields">
                                    <div class="col-12 text-center py-4 text-muted small">
                                        <i class="bi bi-info-circle me-2"></i>Seleccione un punto de emisión para ver sus secuenciales.
                                    </div>
                                </div>
                                <div class="mt-5 border-top pt-3 d-flex justify-content-between align-items-center gap-2 flex-wrap">
                                    <div class="d-flex align-items-center gap-2" style="min-width:0;">
                                        <select id="sec-add-tipo" class="form-select form-select-sm" style="max-width:320px;">
                                            <option value="">Agregar Tipo Documento…</option>
                                        </select>
                                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 text-nowrap" id="btn-agregar-sec" onclick="agregarSecuencialSeleccionado()">
                                            <i class="bi bi-plus-lg me-1"></i>Agregar
                                        </button>
                                        <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 text-nowrap" id="btn-agregar-todos-sec" onclick="agregarTodosSecuencialesFaltantes()" title="Agrega de una vez todos los tipos que todavía faltan en este punto (respeta duplicados y conflictos de codDoc)">
                                            <i class="bi bi-collection-fill me-1"></i>Agregar todos los faltantes
                                        </button>
                                    </div>
                                    <button type="submit" id="btn-guardar-sec" class="btn btn-primary btn-sm px-4 rounded-pill shadow-sm fw-bold">
                                        <i class="bi bi-save me-1"></i>GUARDAR SECUENCIALES
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Pestaña: Decimales -->
                <div class="tab-pane fade" id="decimales" role="tabpanel">
                    <form id="form-decimales" method="POST">
                        <input type="hidden" name="section" value="decimales">
                        <input type="hidden" name="id_establecimiento" value="<?= (int)($estPrincipal['id'] ?? 0) ?>">
                        <div class="form-msg mb-3"></div>
                        <div class="row g-4">
                            <div class="col-md-6 col-lg-4">
                                <label class="form-label small fw-bold">Decimales para Cantidad</label>
                                <select name="decimales_cantidad" class="form-select form-select-sm">
                                    <?php for ($i = 0; $i <= 6; $i++): ?>
                                        <option value="<?= $i ?>" <?= (($empresa['decimales_cantidad'] ?? 2) == $i) ? 'selected' : '' ?>><?= $i ?> decimales</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-6 col-lg-4">
                                <label class="form-label small fw-bold">Decimales para Precio</label>
                                <select name="decimales_precio" class="form-select form-select-sm">
                                    <?php for ($i = 0; $i <= 6; $i++): ?>
                                        <option value="<?= $i ?>" <?= (($empresa['decimales_precio'] ?? 2) == $i) ? 'selected' : '' ?>><?= $i ?> decimales</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Decimales</button>
                        </div>
                    </form>
                </div>

                <!-- Pestaña: Form 104 IVA -->
                <div class="tab-pane fade" id="iva" role="tabpanel">
                    <form id="form-iva" method="POST">
                        <input type="hidden" name="section" value="iva">
                        <input type="hidden" name="id_establecimiento" value="<?= (int)($estPrincipal['id'] ?? 0) ?>">
                        <div class="form-msg mb-3"></div>

                        <div class="row g-4">

                            <!-- Régimen de liquidación diferida de IVA - PRIMERO, antes de los acordeones -->
                            <div class="col-12">
                                <div class="border rounded-3 bg-light p-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="usa_liquidacion_diferida_iva" name="usa_liquidacion_diferida_iva" value="1" <?= !empty($empresa['usa_liquidacion_diferida_iva']) ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-medium" for="usa_liquidacion_diferida_iva">
                                            Esta empresa declara bajo el régimen de <b>liquidación diferida de IVA por ventas a plazo</b> (art. 67 LRTI, casilleros 480-499)
                                        </label>
                                        <p class="text-muted small mb-0 mt-1">Actívelo solo si vende a crédito con IVA diferido. Con esta opción encendida, el casillero 499 (impuesto a liquidar este mes) reemplaza al IVA en ventas normal para calcular el IVA a pagar/saldo a favor de la declaración.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Tabla: Casilleros IVA por Tarifa -->
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <h6 class="fw-bold fs-6 text-primary mb-1"><i class="bi bi-list-check me-2"></i>Casilleros SRI Formulario 104 IVA</h6>
                                        <p class="text-muted small mb-0">Configura los códigos de los casilleros del SRI para cada tipo de documento y tarifa de IVA.</p>
                                    </div>
                                    <div>
                                        <!-- button type="button" class="btn btn-sm btn-outline-success me-2" onclick="importarExcelCasilleros()">
                                            <i class="bi bi-file-earmark-excel me-1"></i> Importar Excel
                                        </button -->
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="cargarCasillerosDefault()">
                                            <i class="bi bi-cloud-download me-1"></i> Carga Rápida
                                        </button>
                                    </div>
                                </div>

                                <?php
                                $tiposDocumento = [
                                    'factura_venta' => 'Facturas de Venta',
                                    'nota_credito_venta' => 'Notas de Crédito (Venta)',
                                    'factura_compra' => 'Facturas de Compra',
                                    'nota_venta_compra' => 'Notas de Venta (Compra)',
                                    'liquidacion_compra' => 'Liquidaciones de Compra',
                                    'nota_credito_compra' => 'Notas de Crédito (Compra)',
                                    'nota_debito_compra' => 'Notas de Débito (Compra)',
                                    'importacion' => 'Importaciones (crédito tributario aduanero)',
                                    'importacion_activo_fijo' => 'Importaciones de Activos Fijos (crédito tributario aduanero)',
                                ];
                                $idxAcc = 0;
                                ?>
                                <div class="accordion mb-4 shadow-sm" id="accordionCasillerosIva">
                                    <?php foreach ($tiposDocumento as $tdKey => $tdName): $idxAcc++; ?>
                                        <div class="accordion-item border-0 border-bottom">
                                            <h2 class="accordion-header" id="heading<?= $idxAcc ?>">
                                                <button class="accordion-button collapsed bg-white text-dark fw-medium" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $idxAcc ?>" aria-expanded="false" aria-controls="collapse<?= $idxAcc ?>">
                                                    <?= $tdName ?>
                                                </button>
                                            </h2>
                                            <div id="collapse<?= $idxAcc ?>" class="accordion-collapse collapse" aria-labelledby="heading<?= $idxAcc ?>" data-bs-parent="#accordionCasillerosIva">
                                                <div class="accordion-body p-0">
                                                    <?php if ($tdKey === 'importacion' || $tdKey === 'importacion_activo_fijo'): ?>
                                                        <p class="text-muted small px-3 pt-2 mb-0"><i class="bi bi-info-circle me-1"></i>El IVA pagado en aduana (nacionalización) no viene desglosado por tarifa: complete la fila 15% (la tarifa habitual de importación) con los casilleros oficiales
                                                            <?= $tdKey === 'importacion' ? '<b>504 / 514 / 524</b> (bienes, excepto activos fijos)' : '<b>505 / 515 / 525</b> (activos fijos)' ?>.
                                                            Bruto y Neto se llenan con una <b>base referencial</b> (IVA ÷ 15%), ya que el módulo de Importaciones no captura una base imponible real por tarifa. El IVA de cada importación se reparte entre esta fila y la de
                                                            <?= $tdKey === 'importacion' ? '"Importaciones de Activos Fijos"' : '"Importaciones"' ?>
                                                            a prorrata del valor FOB de las líneas marcadas como "Activo Fijo" en cada importación.</p>
                                                    <?php endif; ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-hover mb-0 small border-top-0">
                                                            <thead class="table-light">
                                                                <tr>
                                                                    <th class="ps-3 py-2 text-muted fw-semibold" style="width: 25%;">Tarifa</th>
                                                                    <th class="py-2 text-center text-muted fw-semibold" style="width: 15%;">%</th>
                                                                    <th class="py-2 text-center text-muted fw-semibold" style="width: 20%;">Casillero Bruto</th>
                                                                    <th class="py-2 text-center text-muted fw-semibold" style="width: 20%;">Casillero Neto</th>
                                                                    <th class="py-2 text-center text-muted fw-semibold" style="width: 20%;">Casillero Impuesto</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($tarifasIva as $tar):
                                                                    $idTar = $tar['id'];
                                                                    $bruto = $iva_casilleros[$tdKey][$idTar]['bruto'] ?? '';
                                                                    $neto  = $iva_casilleros[$tdKey][$idTar]['neto'] ?? '';
                                                                    $imp   = $iva_casilleros[$tdKey][$idTar]['impuesto'] ?? '';
                                                                ?>
                                                                    <tr>
                                                                        <td class="ps-3 align-middle fw-medium text-dark"><?= htmlspecialchars($tar['tarifa']) ?></td>
                                                                        <td class="text-center align-middle">
                                                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border"><?= $tar['porcentaje_iva'] ?>%</span>
                                                                        </td>
                                                                        <td class="align-middle">
                                                                            <input type="text" name="iva_casilleros[<?= $tdKey ?>][<?= $idTar ?>][bruto]"
                                                                                class="form-control form-control-sm border-0 bg-light text-center"
                                                                                value="<?= htmlspecialchars($bruto) ?>">
                                                                        </td>
                                                                        <td class="align-middle">
                                                                            <input type="text" name="iva_casilleros[<?= $tdKey ?>][<?= $idTar ?>][neto]"
                                                                                class="form-control form-control-sm border-0 bg-light text-center"
                                                                                value="<?= htmlspecialchars($neto) ?>">
                                                                        </td>
                                                                        <td class="align-middle">
                                                                            <input type="text" name="iva_casilleros[<?= $tdKey ?>][<?= $idTar ?>][impuesto]"
                                                                                class="form-control form-control-sm border-0 bg-light text-center"
                                                                                value="<?= htmlspecialchars($imp) ?>">
                                                                        </td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <!-- Retenciones SRI - IVA: mismo acordeón, también encogido -->
                                    <div class="accordion-item border-0 border-bottom">
                                        <h2 class="accordion-header" id="headingRetIva">
                                            <button class="accordion-button collapsed bg-white text-dark fw-medium" type="button" data-bs-toggle="collapse" data-bs-target="#collapseRetIva" aria-expanded="false" aria-controls="collapseRetIva">
                                                <i class="bi bi-percent me-2"></i>Retenciones SRI - IVA
                                            </button>
                                        </h2>
                                        <div id="collapseRetIva" class="accordion-collapse collapse" aria-labelledby="headingRetIva" data-bs-parent="#accordionCasillerosIva">
                                            <div class="accordion-body p-0">
                                                <p class="text-muted small px-3 pt-2 mb-0">Conceptos de retención de IVA del SRI. Configure los casilleros del Formulario 104 para cada porcentaje de retención.</p>
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-hover mb-0 small border-top-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th class="ps-3 py-2 text-muted fw-semibold" style="width: 45%;">Concepto</th>
                                                                <th class="py-2 text-center text-muted fw-semibold" style="width: 10%;">%</th>
                                                                <th class="py-2 text-center text-muted fw-semibold" style="width: 22%;">Cas. Compras</th>
                                                                <th class="py-2 text-center text-muted fw-semibold pe-3" style="width: 23%;">Cas. Ventas</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php if (empty($retenciones_sri_iva)): ?>
                                                                <tr>
                                                                    <td colspan="4" class="text-center py-4 text-muted">
                                                                        <i class="bi bi-info-circle me-2"></i>No hay retenciones de IVA registradas en la tabla <code>retenciones_sri</code>.
                                                                    </td>
                                                                </tr>
                                                            <?php else: ?>
                                                                <?php foreach ($retenciones_sri_iva as $ret):
                                                                    $idRet      = (int)$ret['id'];
                                                                    $casComp    = $retenciones_casilleros[$idRet]['casillero_compras'] ?? '';
                                                                    $casVen     = $retenciones_casilleros[$idRet]['casillero_ventas']  ?? '';
                                                                ?>
                                                                    <tr>
                                                                        <td class="ps-3 align-middle"><?= htmlspecialchars($ret['concepto_ret']) ?></td>
                                                                        <td class="text-center align-middle">
                                                                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill"><?= htmlspecialchars($ret['porcentaje']) ?>%</span>
                                                                        </td>
                                                                        <td class="text-center align-middle">
                                                                            <input type="text" name="ret_casilleros[<?= $idRet ?>][cas_compras]"
                                                                                class="form-control form-control-sm border-0 bg-light text-center"
                                                                                value="<?= htmlspecialchars($casComp) ?>">
                                                                        </td>
                                                                        <td class="pe-3 text-center align-middle">
                                                                            <input type="text" name="ret_casilleros[<?= $idRet ?>][cas_ventas]"
                                                                                class="form-control form-control-sm border-0 bg-light text-center"
                                                                                value="<?= htmlspecialchars($casVen) ?>">
                                                                        </td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            <?php endif; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="col-12 mt-5 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4 rounded-pill shadow-sm fw-bold">
                                <i class="bi bi-save me-2"></i>GUARDAR CONFIGURACIÓN IVA
                            </button>
                        </div>
                    </form>
                </div>


                <!-- Pestaña: Configuración ICE -->
                <div class="tab-pane fade" id="ice" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h6 class="fw-bold mb-1 fs-6 text-primary"><i class="bi bi-percent me-2"></i>Configuración de ICE</h6>
                            <p class="text-muted small mb-0">Gestiona los códigos de Impuesto a los Consumos Especiales (ICE) para tus productos.</p>
                        </div>
                        <button class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm fw-bold" onclick="nuevoIce()">
                            <i class="bi bi-plus-lg me-1"></i>NUEVO ICE
                        </button>
                    </div>

                    <div class="table-responsive rounded-3 border">
                        <table class="table table-sm table-hover mb-0 small" id="tabla-ice">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3 py-2">Nombre ICE</th>
                                    <th class="py-2">Código ATS</th>
                                    <th class="py-2 text-center">Valor / %</th>
                                    <th class="py-2">Casillero Base ICE</th>
                                    <th class="py-2">Casillero ICE</th>
                                    <th class="py-2 pe-3 text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($ices)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">
                                            <i class="bi bi-info-circle me-2"></i>No hay configuraciones de ICE registradas.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($ices as $i): ?>
                                        <tr class="align-middle">
                                            <td class="ps-3 fw-medium"><?= htmlspecialchars($i['nombre_ice']) ?></td>
                                            <td><code class="text-secondary"><?= htmlspecialchars($i['codigo_ats']) ?></code></td>
                                            <td class="text-center">
                                                <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill">
                                                    <?= number_format($i['valor_ice'], 2) ?>
                                                </span>
                                            </td>
                                            <td><span class="small text-muted"><?= htmlspecialchars($i['casillero_base_ice'] ?? '') ?></span></td>
                                            <td><span class="small text-muted"><?= htmlspecialchars($i['casillero_ice'] ?? '') ?></span></td>
                                            <td class="pe-3 text-end">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-secondary border-0 shadow-none px-2" onclick='editarIce(<?= json_encode($i) ?>)'>
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-outline-danger border-0 shadow-none px-2" onclick="eliminarIce(<?= $i['id'] ?>)">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pestaña: Reglas Facturación -->
                <div class="tab-pane fade" id="facturacion_config" role="tabpanel">
                    <form id="form-facturacion-config" method="POST">
                        <input type="hidden" name="section" value="facturacion_config">
                        <input type="hidden" name="id_establecimiento" value="<?= (int)($estPrincipal['id'] ?? 0) ?>">
                        <div class="form-msg mb-3"></div>
                        <div class="row g-4">

                            <div class="col-md-12">
                                <h6 class="fw-bold fs-6 text-primary border-bottom pb-2 mb-3">Reglas de Facturación</h6>
                                <div class="row g-3">
                                    <div class="col-md-6 border-end">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="facturacion_libre" id="sw_libre" <?= (($empresa['facturacion_libre'] ?? false) === 'true' || ($empresa['facturacion_libre'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_libre">Permitir ingreso de registros libremente (solo servicios)</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Permite escribir libremente un servicio en la factura, sin que se haya registrado previamente. Se puede combinar con «La facturación afecta al inventario»: los servicios libres no mueven stock y los productos del catálogo sí.</div>
                                        </div>
                                        <div class="mb-3" id="div-iva-libre" style="<?= (($empresa['facturacion_libre'] ?? false) === 'true' || ($empresa['facturacion_libre'] ?? false) === true) ? '' : 'display:none;' ?>">
                                            <label class="form-label small fw-bold mb-1" for="id_tarifa_iva_defecto_libre">Tipo de IVA por defecto para ítems libres</label>
                                            <select class="form-select form-select-sm" name="id_tarifa_iva_defecto_libre" id="id_tarifa_iva_defecto_libre">
                                                <option value="">(la primera tarifa de la lista)</option>
                                                <?php foreach ($tarifasIva as $tar): ?>
                                                    <option value="<?= (int) $tar['id'] ?>" <?= ((int) ($empresa['id_tarifa_iva_defecto_libre'] ?? 0) === (int) $tar['id']) ? 'selected' : '' ?>><?= htmlspecialchars($tar['tarifa']) ?> (<?= $tar['porcentaje_iva'] ?>%)</option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Se preselecciona automáticamente al escribir un servicio libre en la factura o el recibo de venta.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="facturacion_inventario" id="sw_inv" <?= (($empresa['facturacion_inventario'] ?? true) === 'true' || ($empresa['facturacion_inventario'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_inv">La facturación afecta al inventario</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Si está activo, las ventas descontarán stock automáticamente, siempre que el producto sea inventariable.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="factura_solo_stock_positivo" id="sw_solo_pos" <?= (($empresa['factura_solo_stock_positivo'] ?? false) === 'true' || ($empresa['factura_solo_stock_positivo'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_solo_pos">¿Trabajar con stock positivo?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Si está activo, solo se podrá facturar productos con saldo positivo en la bodega seleccionada.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="obligatorio_lotes" id="sw_lotes" <?= (($empresa['obligatorio_lotes'] ?? false) === 'true' || ($empresa['obligatorio_lotes'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_lotes">Obligatorio usar Lotes</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Requiere seleccionar un lote en facturación de forma obligatoria.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="obligatorio_caducidad" id="sw_cad" <?= (($empresa['obligatorio_caducidad'] ?? false) === 'true' || ($empresa['obligatorio_caducidad'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_cad">Obligatorio usar Fecha de Caducidad</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Requiere seleccionar fecha de caducidad en facturación de forma obligatoria.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="obligatorio_nup" id="sw_nup" <?= (($empresa['obligatorio_nup'] ?? false) === 'true' || ($empresa['obligatorio_nup'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_nup">Obligatorio usar NUP (Número Único / Serial)</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Requiere seleccionar un NUP en facturación de forma obligatoria.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="mostrar_unidad_medida" id="sw_medida" <?= (($empresa['mostrar_unidad_medida'] ?? true) === 'true' || ($empresa['mostrar_unidad_medida'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_medida">Mostrar unidad de medida en facturación</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Habilita la columna y selección de unidades en el detalle de la factura.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="sugerir_productos_similares" id="sw_sug_similares" <?= (($empresa['sugerir_productos_similares'] ?? false) === 'true' || ($empresa['sugerir_productos_similares'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_sug_similares">Mostrar sugerencias de productos similares</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Al elegir un producto sin saldo en la bodega, ofrece productos parecidos (misma categoría, marca o nombre) que sí tienen saldo.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="sugerir_equivalencias" id="sw_sug_equiv" <?= (($empresa['sugerir_equivalencias'] ?? false) === 'true' || ($empresa['sugerir_equivalencias'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_sug_equiv">Mostrar equivalencias</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Al elegir un producto sin saldo en la bodega, ofrece sus productos equivalentes (ficha del producto, pestaña Referencias) que sí tienen saldo.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 ps-4">

                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="mostrar_cajero_factura" id="sw_cajero" <?= (($empresa['mostrar_cajero_factura'] ?? false) === 'true' || ($empresa['mostrar_cajero_factura'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_cajero">Mostrar nombre del cajero en la factura</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Agrega automáticamente en información adicional el nombre del usuario que genera la factura.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="mostrar_vendedor_factura" id="sw_vendedor" <?= (($empresa['mostrar_vendedor_factura'] ?? false) === 'true' || ($empresa['mostrar_vendedor_factura'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_vendedor">Mostrar nombre del vendedor en la factura</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Agrega automáticamente en información adicional el vendedor seleccionado en la factura.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="editar_precio_factura" id="sw_edit_precio" <?= (($empresa['editar_precio_factura'] ?? true) === 'true' || ($empresa['editar_precio_factura'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_edit_precio">¿Se puede editar el precio de un producto o servicio en la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Permite modificar el precio unitario directamente en el detalle de la factura.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="editar_descripcion_factura" id="sw_edit_descripcion" <?= (($empresa['editar_descripcion_factura'] ?? false) === 'true' || ($empresa['editar_descripcion_factura'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_edit_descripcion">¿Se puede editar la descripción de un producto o servicio en la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Después de elegir el producto, permite modificar su descripción manteniendo el mismo código. En facturas y recibos de venta la descripción nueva queda también en el catálogo de productos; en proformas, solo en la proforma.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="editar_iva_factura" id="sw_edit_iva" <?= (($empresa['editar_iva_factura'] ?? true) === 'true' || ($empresa['editar_iva_factura'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_edit_iva">¿Se puede editar el tipo de iva en un producto o servicio en la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Permite cambiar la tarifa de IVA asignada a un ítem en el detalle de la factura.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="editar_descuento_factura" id="sw_edit_desc" <?= (($empresa['editar_descuento_factura'] ?? true) === 'true' || ($empresa['editar_descuento_factura'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_edit_desc">¿Se puede editar el descuento en un producto o servicio en la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Habilita la edición manual del valor de descuento por cada ítem.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="mostrar_columna_adicional_factura" id="sw_col_adicional" <?= (($empresa['mostrar_columna_adicional_factura'] ?? true) === 'true' || ($empresa['mostrar_columna_adicional_factura'] ?? true) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_col_adicional">¿Mostrar la columna Adicional en los ítems de la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Columna "Adicional" (detalle adicional por ítem) de la tabla de productos del modal. Encendida por defecto; apáguela si no la usa. No afecta lo ya guardado ni el PDF.</div>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="mostrar_propina_factura" id="sw_propina" <?= (($empresa['mostrar_propina_factura'] ?? false) === 'true' || ($empresa['mostrar_propina_factura'] ?? false) === true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_propina">¿Mostrar el campo de propina en la factura?</label>
                                            <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">Habilita el campo de propina en el pie de la factura (aplicable a ciertos sectores).</div>
                                        </div>
                                        <?php
                                            // Recargo por servicio del POS Restaurante. Va colgando del
                                            // switch de propina —con sangría y borde— porque no es una
                                            // opción independiente: se emite EN ese campo del
                                            // comprobante. De ahí también el tope del 10%, que es del
                                            // SRI y no una decisión del sistema.
                                            $servModo = (string) ($empresa['servicio_restaurante'] ?? 'no');
                                            $servPct  = (float) ($empresa['servicio_restaurante_porcentaje'] ?? 10);
                                            $propinaOn = (($empresa['mostrar_propina_factura'] ?? false) === 'true'
                                                       || ($empresa['mostrar_propina_factura'] ?? false) === true);
                                        ?>
                                        <div class="ms-4 ps-3 mb-3 border-start border-2 border-success <?= $propinaOn ? '' : 'd-none' ?>" id="bloque_servicio_restaurante">
                                            <label class="form-label small fw-bold mb-1">Recargo por servicio (restaurantes)</label>
                                            <div class="form-text mt-0 sub-text mb-2" style="font-size:0.65rem;">
                                                El "10%" que se cobra en el salón. Se aplica a las comandas del POS Restaurante y se emite
                                                en el comprobante como <strong>propina</strong>: se calcula sobre el subtotal y se suma
                                                después del IVA, sin formar parte de la base imponible. El SRI no acepta una propina mayor
                                                al 10% del subtotal, así que ese es el tope.
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1" for="sel_servicio_restaurante">¿Se cobra recargo por servicio?</label>
                                                    <select class="form-select form-select-sm" name="servicio_restaurante" id="sel_servicio_restaurante" <?= $propinaOn ? '' : 'disabled' ?>>
                                                        <option value="no" <?= $servModo === 'no' ? 'selected' : '' ?>>No se cobra</option>
                                                        <option value="obligatorio" <?= $servModo === 'obligatorio' ? 'selected' : '' ?>>Obligatorio</option>
                                                        <option value="opcional" <?= $servModo === 'opcional' ? 'selected' : '' ?>>Opcional</option>
                                                    </select>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1" for="inp_servicio_pct">Porcentaje</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" class="form-control" name="servicio_restaurante_porcentaje" id="inp_servicio_pct"
                                                               min="0" max="10" step="0.01"
                                                               value="<?= number_format($servModo === 'no' ? 0 : $servPct, 2, '.', '') ?>"
                                                               <?= $servModo === 'no' ? 'readonly' : '' ?> <?= $propinaOn ? '' : 'disabled' ?>>
                                                        <span class="input-group-text">%</span>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">
                                                        <strong>Obligatorio</strong>: toda comanda lo lleva y el salón no puede quitarlo.
                                                        <strong>Opcional</strong>: también lo lleva, pero el mesero puede retirarlo cuando
                                                        el cliente no quiere pagarlo. El porcentaje se calcula sobre el subtotal, máximo 10%.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php
                                            // Propina voluntaria de las comandas. NO cuelga del switch de
                                            // propina: el campo <propina> del comprobante ya lo ocupa el
                                            // recargo por servicio de arriba —y es uno solo, topado al 10%—,
                                            // así que esta propina se emite como una LÍNEA MÁS del detalle.
                                            // De ahí que haga falta un producto con el cual emitirla.
                                            $idProdPropina = (int) ($empresa['id_producto_propina'] ?? 0);
                                            $productoPropina = $productoPropina ?? null;
                                            $etiquetaPropina = $productoPropina
                                                ? (($productoPropina['codigo'] ? $productoPropina['codigo'] . ' - ' : '') . $productoPropina['nombre']
                                                   . ' (IVA ' . (float) ($productoPropina['porcentaje_iva'] ?? 0) . '%)')
                                                : '';
                                        ?>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold mb-1" for="buscar_producto_propina">Propina voluntaria (restaurantes)</label>
                                            <div class="form-text mt-0 sub-text mb-2" style="font-size:0.65rem;">
                                                La que deja el cliente por su cuenta, aparte del recargo por servicio. Como el campo de
                                                propina del comprobante ya lo ocupa ese recargo, esta se emite como <strong>una línea más</strong>
                                                de la factura. Busque con qué producto: debe ser un <strong>servicio</strong> (no inventariable),
                                                con <strong>IVA 0%</strong> y precio 0 — el monto lo pone el mesero en cada comanda.
                                                Déjelo vacío para que el salón no pueda cobrar propina voluntaria.
                                            </div>
                                            <div class="position-relative">
                                                <input type="text" class="form-control form-control-sm" id="buscar_producto_propina"
                                                       placeholder="Buscar servicio por nombre o código..." autocomplete="off"
                                                       value="<?= htmlspecialchars($etiquetaPropina) ?>">
                                                <input type="hidden" name="id_producto_propina" id="id_producto_propina" value="<?= $idProdPropina ?: '' ?>">
                                                <div id="dropdown_producto_propina" class="list-group position-absolute w-100 shadow-sm"
                                                     style="z-index:1080; display:none; max-height:220px; overflow-y:auto;"></div>
                                            </div>
                                            <div class="form-text mt-1 sub-text" style="font-size:0.65rem;">
                                                Solo aparecen los productos marcados como servicio. Para borrar la selección, pulse Backspace sobre el campo.
                                            </div>
                                        </div>
                                        <script>
                                        // Buscador del producto de propina: el catálogo puede tener miles
                                        // de ítems, así que se piden al servidor a medida que se escribe en
                                        // vez de volcarlos todos en un <select>. Mismo patrón que el
                                        // producto vinculado del Menú.
                                        (function () {
                                            const input    = document.getElementById('buscar_producto_propina');
                                            const hidden   = document.getElementById('id_producto_propina');
                                            const dropdown = document.getElementById('dropdown_producto_propina');
                                            if (!input || !hidden || !dropdown) return;

                                            const urlBuscar = '<?= rtrim(BASE_URL, "/") ?>/modulos/empresa/getServiciosAjax';
                                            let timer;

                                            const escapar = (s) => String(s ?? '').replace(/[&<>"']/g,
                                                c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));

                                            function cerrar() { dropdown.style.display = 'none'; dropdown.innerHTML = ''; }

                                            // Con una selección hecha, Backspace/Delete la borra entera en vez
                                            // de ir comiendo la etiqueta letra por letra.
                                            input.addEventListener('keydown', (e) => {
                                                if ((e.key === 'Backspace' || e.key === 'Delete') && hidden.value !== '') {
                                                    e.preventDefault();
                                                    hidden.value = ''; input.value = '';
                                                    cerrar();
                                                }
                                            });

                                            input.addEventListener('input', () => {
                                                hidden.value = '';
                                                clearTimeout(timer);
                                                const q = input.value.trim();
                                                timer = setTimeout(async () => {
                                                    let items = [];
                                                    try {
                                                        const r = await fetch(`${urlBuscar}?q=${encodeURIComponent(q)}`);
                                                        const d = await r.json();
                                                        items = d.ok ? (d.data || []) : [];
                                                    } catch (err) { return; }
                                                    if (!items.length) {
                                                        dropdown.innerHTML = '<div class="list-group-item py-1 px-2 small text-muted">Sin servicios que coincidan.</div>';
                                                        dropdown.style.display = 'block';
                                                        return;
                                                    }
                                                    dropdown.innerHTML = items.map(it => {
                                                        const etiqueta = (it.codigo ? it.codigo + ' - ' : '') + it.nombre
                                                                       + ' (IVA ' + (parseFloat(it.porcentaje_iva) || 0) + '%)';
                                                        return `<a href="#" class="list-group-item list-group-item-action py-1 px-2 small"
                                                                   data-id="${it.id}" data-label="${escapar(etiqueta).replace(/"/g, '&quot;')}">${escapar(etiqueta)}</a>`;
                                                    }).join('');
                                                    dropdown.style.display = 'block';
                                                }, 300);
                                            });

                                            dropdown.addEventListener('click', (e) => {
                                                const a = e.target.closest('a[data-id]');
                                                if (!a) return;
                                                e.preventDefault();
                                                hidden.value = a.dataset.id;
                                                input.value  = a.dataset.label;
                                                cerrar();
                                            });

                                            document.addEventListener('click', (e) => {
                                                if (e.target !== input && !dropdown.contains(e.target)) cerrar();
                                            });

                                            // Texto escrito a medias y sin elegir nada de la lista: se limpia al
                                            // salir, para no dejar creyendo que hay un producto configurado.
                                            input.addEventListener('blur', () => {
                                                setTimeout(() => { if (hidden.value === '') input.value = ''; }, 200);
                                            });
                                        })();
                                        </script>
                                        <script>
                                        // El recargo por servicio vive dentro del campo de propina del
                                        // comprobante: sin ese campo no hay dónde emitirlo, así que al
                                        // apagar el switch la tarjeta entera desaparece (el servidor
                                        // igual fuerza "No se cobra" al guardar — la pantalla no puede
                                        // prometer algo que el cobro no hará).
                                        // Los campos se deshabilitan además de ocultarse: un input
                                        // oculto pero activo sigue entrando en la validación del
                                        // formulario, y un valor fuera de rango bloquearía el guardado
                                        // con un error que nadie puede ver.
                                        (function () {
                                            const sw = document.getElementById('sw_propina');
                                            const bloque = document.getElementById('bloque_servicio_restaurante');
                                            const sel = document.getElementById('sel_servicio_restaurante');
                                            const pct = document.getElementById('inp_servicio_pct');
                                            if (!sw || !sel || !pct || !bloque) return;

                                            // Con "No se cobra" el porcentaje se muestra en 0 y bloqueado:
                                            // un 10% escrito junto a "no se cobra" es una contradicción a la
                                            // vista. Se recuerda el último valor real para devolverlo si el
                                            // usuario vuelve a activar el recargo.
                                            let ultimoPct = parseFloat(pct.value) > 0 ? pct.value : '10.00';

                                            function sincronizarModo() {
                                                const cobra = sel.value !== 'no';
                                                if (cobra) {
                                                    if (parseFloat(pct.value) <= 0) pct.value = ultimoPct;
                                                } else {
                                                    if (parseFloat(pct.value) > 0) ultimoPct = pct.value;
                                                    pct.value = '0.00';
                                                }
                                                pct.readOnly = !cobra;
                                            }

                                            function sincronizar() {
                                                const on = sw.checked;
                                                bloque.classList.toggle('d-none', !on);
                                                sel.disabled = !on;
                                                pct.disabled = !on;
                                                if (!on) sel.value = 'no';
                                                sincronizarModo();
                                            }

                                            sel.addEventListener('change', sincronizarModo);
                                            sw.addEventListener('change', sincronizar);
                                            sincronizar();
                                        })();
                                        </script>
                                    </div>
                                </div>
                                <?php
                                    $fvAgrupar = (string) ($empresa['factura_agrupar_items'] ?? 'no');
                                    $fvChk = function ($campo) use ($empresa) {
                                        $v = $empresa[$campo] ?? false;
                                        return ($v === 'true' || $v === true) ? 'checked' : '';
                                    };
                                ?>
                                <div class="row pt-3 border-top mt-3">
                                    <div class="col-12">
                                        <label class="form-label small fw-bold mb-1">Presentación de los ítems en el PDF y el XML</label>
                                        <div class="form-text mt-0 sub-text mb-3" style="font-size:0.65rem;">
                                            Aplica al documento emitido, no al detalle que se captura en el modal. El XML enviado al SRI lleva
                                            exactamente la misma información que la representación impresa.
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <!-- Los tres switches comparten name: agrupar es excluyente. Si los tres
                                             quedan apagados no se envía el campo y el servicio asume 'no'. -->
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input sw-agrupar-items" type="checkbox" role="switch" name="factura_agrupar_items" value="nombre" id="sw_agrupar_nombre" <?= $fvAgrupar === 'nombre' ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_agrupar_nombre">Agrupar los ítems por nombre</label>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input sw-agrupar-items" type="checkbox" role="switch" name="factura_agrupar_items" value="lote" id="sw_agrupar_lote" <?= $fvAgrupar === 'lote' ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_agrupar_lote">Agrupar los ítems por lote</label>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input sw-agrupar-items" type="checkbox" role="switch" name="factura_agrupar_items" value="nup" id="sw_agrupar_nup" <?= $fvAgrupar === 'nup' ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-bold" for="sw_agrupar_nup">Agrupar los ítems por NUP / Serie</label>
                                        </div>
                                        <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">
                                            Con los tres apagados se emite una línea por cada ítem. Al agrupar se suman las cantidades y los totales
                                            de las líneas del mismo producto que comparten el criterio elegido; solo se fusionan si además coinciden
                                            en precio unitario, unidad de medida e impuestos, para que los totales del comprobante sigan cuadrando.
                                            <strong>Por nombre</strong> junta todas las líneas del mismo producto sin importar el lote ni el NUP.
                                            Los tres criterios son excluyentes: al encender uno se apagan los otros.
                                        </div>
                                    </div>
                                    <div class="col-md-6 ps-4">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="factura_item_mostrar_unidad" id="sw_item_unidad" <?= $fvChk('factura_item_mostrar_unidad') ?>>
                                            <label class="form-check-label small fw-bold" for="sw_item_unidad">Mostrar la unidad de medida en cada ítem</label>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="factura_item_mostrar_lote" id="sw_item_lote" <?= $fvChk('factura_item_mostrar_lote') ?>>
                                            <label class="form-check-label small fw-bold" for="sw_item_lote">Mostrar el lote en cada ítem</label>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="factura_item_mostrar_caducidad" id="sw_item_caducidad" <?= $fvChk('factura_item_mostrar_caducidad') ?>>
                                            <label class="form-check-label small fw-bold" for="sw_item_caducidad">Mostrar la fecha de caducidad en cada ítem</label>
                                        </div>
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" role="switch" name="factura_item_mostrar_nup" id="sw_item_nup" <?= $fvChk('factura_item_mostrar_nup') ?>>
                                            <label class="form-check-label small fw-bold" for="sw_item_nup">Mostrar el NUP / Serie en cada ítem</label>
                                        </div>
                                        <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">
                                            Lo activado se anexa a la descripción del ítem, por ejemplo:
                                            <em>Aceite 20W50 (Unidad: UND | Lote: L-2024A | Caduca: 31-12-2027)</em>.
                                        </div>
                                    </div>
                                </div>
                                <div class="row pt-3 border-top mt-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">Forma de Pago Predeterminada SRI</label>
                                        <select class="form-select form-select-sm" name="id_forma_pago_sri_def">
                                            <option value="">-- Seleccionar --</option>
                                            <?php foreach ($formasPagoSri as $fp): ?>
                                                <option value="<?= $fp['id'] ?>" <?= ((int)($empresa['id_forma_pago_sri_def'] ?? 0) === (int)$fp['id']) ? 'selected' : '' ?>>
                                                    <?= $fp['codigo'] ?> - <?= $fp['nombre'] ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="form-text mt-1 sub-text" style="font-size:0.65rem;">
                                            Esta forma de pago se usará por defecto si el cliente no tiene una asignada.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12 mt-3">
                            <h6 class="fw-bold fs-6 text-primary border-bottom pb-2 mb-3">Límites de Facturación</h6>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold" for="valor_limite_cf">
                                        Valor límite a consumidor final
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control form-control-sm" id="valor_limite_cf"
                                            name="valor_limite_consumidor_final" min="0" step="0.01"
                                            value="<?= isset($empresa['valor_limite_consumidor_final']) && $empresa['valor_limite_consumidor_final'] !== null ? htmlspecialchars($empresa['valor_limite_consumidor_final']) : '' ?>"
                                            placeholder="Sin límite">
                                    </div>
                                    <div class="form-text mt-0" style="font-size:0.65rem;">
                                        Monto máximo (impuestos incluidos) por factura a consumidor final. Deje vacío para no aplicar límite.
                                    </div>
                                </div>
                            </div>
                            <div class="row g-3 mt-2">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Método de cálculo de IVA en facturación</label>
                                    <select name="calculo_iva_facturacion" class="form-select form-select-sm">
                                        <option value="linea_linea" <?= (($empresa['calculo_iva_facturacion'] ?? 'linea_linea') == 'linea_linea') ? 'selected' : '' ?>>Línea por línea</option>
                                        <option value="subtotal" <?= (($empresa['calculo_iva_facturacion'] ?? '') == 'subtotal') ? 'selected' : '' ?>>Al subtotal</option>
                                    </select>
                                    <div class="form-text mt-0 sub-text" style="font-size:0.65rem;">
                                        Determina cómo se calcula el impuesto en documentos con múltiples ítems.
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Configuración</button>
                        </div>
                    </form>
                </div>

                <!-- Pestaña: Reglas Inventario -->
                <?php if (!empty($verPestanaInventario)): ?>
                <div class="tab-pane fade" id="inventario_config" role="tabpanel">
                    <form id="form-inventario-config" method="POST">
                        <input type="hidden" name="section" value="inventario_config">
                        <input type="hidden" name="id_establecimiento" value="<?= (int)($estPrincipal['id'] ?? 0) ?>">
                        <div class="form-msg mb-3"></div>
                        <div class="row g-4">
                            <div class="col-md-12">
                                <h6 class="fw-bold fs-6 text-primary border-bottom pb-2 mb-3">Reglas de Inventario</h6>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">Método de Costeo de Inventario</label>
                                        <select name="metodo_costeo" class="form-select form-select-sm">
                                            <option value="promedio" <?= (($empresa['metodo_costeo'] ?? 'promedio') == 'promedio') ? 'selected' : '' ?>>Promedio Ponderado</option>
                                            <option value="fifo" <?= (($empresa['metodo_costeo'] ?? '') == 'fifo') ? 'selected' : '' ?>>FIFO (Primeras entradas, primeras salidas)</option>
                                            <option value="lifo" <?= (($empresa['metodo_costeo'] ?? '') == 'lifo') ? 'selected' : '' ?>>LIFO (Últimas entradas, primeras salidas)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm px-4">Guardar Configuración</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <?php foreach (($configModulos ?? []) as $cm) { require __DIR__ . '/config_modulo_pane.php'; } ?>

            </div>
        </div>
    </div>
</div>
<script src="<?= $base ?>/js/modulos/empresa_config_modulos.js?v=<?= asset_ver('/js/modulos/empresa_config_modulos.js') ?>"></script>

<!-- Modal: ICE -->
<div class="modal fade" id="modalIce" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom-0 pb-0">
                <h6 class="modal-title fw-bold" id="tituloModalIce">Nuevo ICE</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-3">
                <form id="form-ice" method="POST">
                    <input type="hidden" name="id" id="ice-id">
                    <div class="form-msg mb-3"></div>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label small fw-bold">Nombre del ICE</label>
                            <input type="text" name="nombre_ice" id="ice-nombre" class="form-control form-control-sm" required placeholder="Ej: Bebidas Gaseosas 12%">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Código ATS</label>
                            <input type="text" name="codigo_ats" id="ice-codigo" class="form-control form-control-sm" required placeholder="Ej: 3011">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Casillero Base ICE (SRI)</label>
                            <input type="text" name="casillero_base_ice" id="ice-casillero-base" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Casillero ICE (SRI)</label>
                            <input type="text" name="casillero_ice" id="ice-casillero" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Valor (%)</label>
                            <input type="number" step="0.0001" name="valor_ice" id="ice-valor" class="form-control form-control-sm" required value="0">
                        </div>
                    </div>
                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" id="btn-eliminar-ice" class="btn btn-outline-danger btn-sm px-3 rounded-pill d-none" onclick="eliminarIceDirecto()">
                            <i class="bi bi-trash me-1"></i>Eliminar
                        </button>
                        <div class="ms-auto">
                            <button type="button" class="btn btn-light btn-sm px-3 me-2 rounded-pill" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary btn-sm px-4 rounded-pill shadow-sm fw-bold">Guardar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Punto de Emisión -->
<div class="modal fade" id="modalPunto" tabindex="-1">
    <div class="modal-dialog">
        <form id="form-punto" class="modal-content border-0 shadow-lg" method="POST" enctype="multipart/form-data">
            <div class="modal-header bg-primary text-white py-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-shop me-2"></i>Punto de Emisión</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="section" value="punto">
                <input type="hidden" name="id" id="punto-id">
                <div class="form-msg mb-3"></div>
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Establecimiento</label>
                        <input type="text" class="form-control form-control-sm bg-light fw-bold" readonly value="<?= htmlspecialchars((string)($establecimientos[0]['codigo'] ?? '')) ?> - <?= htmlspecialchars((string)($establecimientos[0]['nombre'] ?? '')) ?>">
                        <input type="hidden" name="id_establecimiento" id="punto-id-est-hidden" value="<?= htmlspecialchars((string)($establecimientos[0]['id'] ?? '')) ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Nombre del Punto</label>
                        <input type="text" name="nombre" class="form-control form-control-sm" required placeholder="Ej: Caja 1 o Ventanilla Principal">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-bold">Código Punto</label>
                        <input type="text" name="codigo_punto" class="form-control form-control-sm" required placeholder="001" maxlength="3">
                        <div id="punto-codigo-hint" class="form-text text-warning small" style="display:none;font-size:0.62rem;">
                            <i class="bi bi-lock"></i> Este punto ya tiene documentos: el código no se puede cambiar (solo nombre y estado).
                        </div>
                        <div id="punto-eliminar-riesgo-hint" class="form-text text-danger small" style="display:none;font-size:0.62rem;">
                            <i class="bi bi-exclamation-triangle"></i> Este punto tiene documentos emitidos. Solo se puede eliminar porque otro punto de esta empresa tiene el mismo número — si más adelante se reutiliza este mismo establecimiento con este mismo número, la numeración podría chocar con los documentos que ya tuvo.
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Estado</label>
                        <select name="estado" class="form-select form-select-sm">
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">Logo del Punto <span class="text-muted fw-normal">(opcional)</span></label>
                        <input type="hidden" name="quitar_logo" id="punto-quitar-logo" value="">
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <div class="d-flex flex-column align-items-center gap-1 flex-shrink-0">
                                <div class="border rounded-2 bg-light d-flex align-items-center justify-content-center overflow-hidden" style="width:110px;height:80px;">
                                    <img id="punto-logo-preview" src="" alt="" style="max-width:108px;max-height:78px;object-fit:contain;display:none;">
                                    <div id="punto-logo-placeholder" class="flex-column align-items-center justify-content-center text-muted" style="display:flex;font-size:.65rem;text-align:center;">
                                        <i class="bi bi-image fs-4 d-block mb-1"></i>Sin logo propio
                                    </div>
                                </div>
                                <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 d-none" id="btn-quitar-logo-punto"
                                        style="font-size:.65rem;" onclick="quitarLogoPunto()">
                                    <i class="bi bi-x-circle me-1"></i>Quitar logo
                                </button>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" name="logo_punto" id="punto-logo-input"
                                       class="form-control form-control-sm" accept="image/png,image/jpeg,image/gif,image/webp"
                                       onchange="previewLogoPunto(this)">
                                <div class="form-text" id="punto-logo-hint" style="font-size:.65rem;">
                                    PNG, JPG, GIF o WEBP. Máx. 2 MB. Mismo espacio en el PDF que el logo del establecimiento.
                                    <br><span id="punto-logo-hint-fallback"><i class="bi bi-info-circle me-1 text-primary"></i>Sin logo propio, los documentos de este punto usan el <strong>logo del establecimiento</strong>.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                <div>
                    <button type="button" class="btn btn-outline-danger btn-sm px-3 fw-bold d-none" id="btn-eliminar-punto" onclick="eliminarPunto()">
                        <i class="bi bi-trash me-1"></i>ELIMINAR
                    </button>
                </div>
                <div>
                    <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none" data-bs-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm">GUARDAR PUNTO</button>
                </div>
            </div>
        </form>
    </div>
</div>


<script>
    // ── Helpers de notificación (SweetAlert2) ─────────────────────────────────
    // Unifican todos los mensajes del módulo Empresa. Requieren Swal (cargado en
    // partials/scripts.php). Si por algún motivo Swal no está, hacen fallback.
    // Éxito: mensaje rápido (toast) en la esquina superior derecha, se va solo; mismo
    // formato que Empresas del sistema. Devuelve la promesa: las acciones que recargan
    // la página lo hacen al cerrarse el aviso.
    function swalToastOk(mensaje) {
        if (typeof Swal === 'undefined') { return; }
        return Swal.fire({
            toast: true, position: 'top-end', icon: 'success',
            title: mensaje || 'Cambios guardados correctamente',
            showConfirmButton: false, timer: 2500, timerProgressBar: true
        });
    }
    function swalError(mensaje, titulo) {
        if (typeof Swal === 'undefined') { alert(mensaje || 'Ocurrió un error'); return; }
        return Swal.fire(titulo || 'Error', mensaje || 'Ocurrió un error', 'error');
    }
    function swalInfo(mensaje, titulo) {
        if (typeof Swal === 'undefined') { alert(mensaje || ''); return; }
        return Swal.fire(titulo || 'Aviso', mensaje || '', 'warning');
    }
    // Devuelve una promesa que resuelve a true si el usuario confirma.
    async function swalConfirm(mensaje, opts) {
        opts = opts || {};
        if (typeof Swal === 'undefined') { return confirm(mensaje); }
        const res = await Swal.fire({
            title: opts.titulo || '¿Confirmar?',
            text: mensaje,
            icon: opts.icon || 'warning',
            showCancelButton: true,
            confirmButtonText: opts.confirmText || 'Sí, continuar',
            cancelButtonText: opts.cancelText || 'Cancelar',
            confirmButtonColor: opts.confirmColor || '#d33',
            cancelButtonColor: '#6c757d',
            reverseButtons: true
        });
        return res.isConfirmed;
    }

    // ── Documentos Legales: enviar (solo si aún no se han enviado) ────────────
    async function enviarDocumentosLegalesEmpresa(btn) {
        if (!await swalConfirm('Se enviará el Acuerdo de Uso de Datos y el Contrato de Uso del Sistema al correo registrado de la empresa.', { titulo: '¿Enviar documentos legales?', confirmText: 'Sí, enviar', confirmColor: '#0d6efd' })) return;

        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Enviando...';

        try {
            const fd = new FormData();
            fd.append('section', 'enviar_documentos_legales');
            const res = await fetch(`<?= $base ?>/modulos/empresa/save`, { method: 'POST', body: fd });
            const json = await res.json();

            if (json.ok) {
                Promise.resolve(swalToastOk(json.msg || 'Documentos legales enviados')).then(() => location.reload());
            } else {
                swalError(json.error || 'No se pudieron enviar los documentos legales');
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        } catch (err) {
            swalError('Error de conexión con el servidor');
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }

    // ── Preview logo establecimiento ──────────────────────────────────────────
    function previewLogoEst(input) {
        const preview     = document.getElementById('est-logo-preview');
        const placeholder = document.getElementById('est-logo-placeholder');
        if (!preview || !input.files || !input.files[0]) return;

        const file = input.files[0];
        if (!file.type.startsWith('image/')) {
            Swal.fire('Archivo no válido', 'Seleccione una imagen (PNG, JPG, GIF, WEBP).', 'warning');
            input.value = '';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            Swal.fire('Archivo muy grande', 'El logo no debe superar los 2 MB.', 'warning');
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = e => {
            preview.src = e.target.result;
            preview.style.display = 'block';
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(file);
    }

    function togglePassword(btn) {
        const input = btn.previousElementSibling;
        if (input.type === "password") {
            input.type = "text";
            btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
        } else {
            input.type = "password";
            btn.innerHTML = '<i class="bi bi-eye"></i>';
        }
    }



    let puntoEnUsoActual = false;

    // ── Logo propio del punto de emisión (si no tiene, se usa el del establecimiento) ──
    function pintarLogoPunto(src) {
        const preview     = document.getElementById('punto-logo-preview');
        const placeholder = document.getElementById('punto-logo-placeholder');
        const hayLogo = !!src;
        preview.src = hayLogo ? src : '';
        preview.style.display = hayLogo ? 'block' : 'none';
        placeholder.style.display = hayLogo ? 'none' : 'flex';
        document.getElementById('btn-quitar-logo-punto').classList.toggle('d-none', !hayLogo);
        document.getElementById('punto-logo-hint-fallback').style.display = hayLogo ? 'none' : 'inline';
    }

    function previewLogoPunto(input) {
        if (!input.files || !input.files[0]) return;
        const file = input.files[0];
        if (!file.type.startsWith('image/')) {
            Swal.fire('Archivo no válido', 'Seleccione una imagen (PNG, JPG, GIF, WEBP).', 'warning');
            input.value = '';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            Swal.fire('Archivo muy grande', 'El logo no debe superar los 2 MB.', 'warning');
            input.value = '';
            return;
        }
        document.getElementById('punto-quitar-logo').value = '';
        const reader = new FileReader();
        reader.onload = e => pintarLogoPunto(e.target.result);
        reader.readAsDataURL(file);
    }

    function quitarLogoPunto() {
        document.getElementById('punto-logo-input').value = '';
        document.getElementById('punto-quitar-logo').value = '1';
        pintarLogoPunto('');
    }

    function nuevoPunto() {
        const form = document.getElementById('form-punto');
        form.reset();
        document.getElementById('punto-id').value = '';
        document.getElementById('punto-quitar-logo').value = '';
        pintarLogoPunto('');
        document.getElementById('btn-eliminar-punto').classList.add('d-none');
        puntoEnUsoActual = false;
        // Rehabilitar el código (por si se venía de editar un punto en uso).
        const codigoInput = form.querySelector('[name=codigo_punto]');
        codigoInput.readOnly = false;
        codigoInput.classList.remove('bg-light');
        const hint = document.getElementById('punto-codigo-hint');
        if (hint) hint.style.display = 'none';
        const riesgoHint = document.getElementById('punto-eliminar-riesgo-hint');
        if (riesgoHint) riesgoHint.style.display = 'none';
        const modal = new bootstrap.Modal(document.getElementById('modalPunto'));
        modal.show();
    }

    function editarPunto(el) {
        const data = JSON.parse(el.getAttribute('data-punto'));
        const form = document.getElementById('form-punto');
        form.querySelector('[name=id]').value = data.id || '';
        // El id_establecimiento ahora es fijo por el campo hidden en el modal
        form.querySelector('[name=nombre]').value = data.nombre || '';
        const codigoInput = form.querySelector('[name=codigo_punto]');
        codigoInput.value = data.codigo_punto || '';
        form.querySelector('[name=estado]').value = data.estado || 'activo';
        document.getElementById('punto-logo-input').value = '';
        document.getElementById('punto-quitar-logo').value = '';
        pintarLogoPunto(data.logo_ruta || '');

        // Si el punto ya tiene documentos: el código no se puede cambiar (rompería la
        // numeración). Sí se permite cambiar nombre y estado (activar/inhabilitar), y
        // eliminarlo solo si queda otro punto con el mismo número en otro
        // establecimiento de la empresa (ver EmpresaService::deletePunto()).
        const enUso = data.en_uso === true || data.en_uso === 1 || data.en_uso === '1';
        const puedeEliminar = data.puede_eliminar === true || data.puede_eliminar === 1 || data.puede_eliminar === '1';
        puntoEnUsoActual = enUso;
        codigoInput.readOnly = enUso;
        codigoInput.classList.toggle('bg-light', enUso);
        const hint = document.getElementById('punto-codigo-hint');
        if (hint) hint.style.display = enUso ? 'block' : 'none';
        const riesgoHint = document.getElementById('punto-eliminar-riesgo-hint');
        if (riesgoHint) riesgoHint.style.display = (enUso && puedeEliminar) ? 'block' : 'none';
        document.getElementById('btn-eliminar-punto').classList.toggle('d-none', !puedeEliminar);

        const modal = new bootstrap.Modal(document.getElementById('modalPunto'));
        modal.show();
    }

    async function eliminarPunto() {
        const idPunto = document.getElementById('punto-id').value;
        if (!idPunto) return;

        const msgConfirm = puntoEnUsoActual
            ? 'Este punto ya tiene documentos emitidos. Se puede eliminar porque otro punto de esta empresa tiene el mismo número, pero si más adelante se reutiliza este mismo establecimiento con este mismo número, la numeración podría chocar con esos documentos. Esta acción no se puede deshacer.'
            : 'Esta acción no se puede deshacer.';
        if (!await swalConfirm(msgConfirm, { titulo: '¿Eliminar punto de emisión?', confirmText: 'Sí, eliminar' })) return;

        try {
            const response = await fetch('<?= $base ?>/modulos/empresa/deletePunto', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: `id=${idPunto}`
            });
            const res = await response.json();
            if (res.ok) {
                Promise.resolve(swalToastOk('Punto de emisión eliminado')).then(() => location.reload());
            } else {
                swalError(res.error || 'No se pudo eliminar');
            }
        } catch (err) {
            swalError('Error de conexión');
        }
    }


    // HTML del estado "sin secuenciales" del punto seleccionado, con la opción
    // de eliminar el punto mismo (solo tiene sentido ofrecerla acá: sin ningún
    // tipo configurado, ya no puede tener documentos emitidos bajo ningún tipo).
    function _secPlaceholderVacio() {
        return '<div class="col-12 text-center py-4 text-muted small">' +
            '<i class="bi bi-info-circle me-2"></i>Este punto aún no tiene secuenciales registrados. Agréguelos con el selector de abajo.' +
            '<div class="mt-3">' +
            '<button type="button" class="btn btn-outline-danger btn-sm" onclick="eliminarPuntoDesdeSecuenciales()">' +
            '<i class="bi bi-trash me-1"></i>Eliminar este punto de emisión' +
            '</button>' +
            '</div>' +
            '</div>';
    }

    // Elimina el punto de emisión seleccionado. El backend (deletePunto,
    // mismo endpoint que el botón Eliminar del modal del punto) vuelve a validar que no tenga documentos emitidos antes de
    // borrar — este botón solo se ofrece cuando no tiene secuenciales, pero la
    // validación real y definitiva es esa.
    async function eliminarPuntoDesdeSecuenciales() {
        const idPunto = document.getElementById('sec-punto-id').value;
        if (!idPunto) return;

        if (!await swalConfirm('Esta acción no se puede deshacer.', { titulo: '¿Eliminar este punto de emisión?', confirmText: 'Sí, eliminar' })) return;

        try {
            const response = await fetch('<?= $base ?>/modulos/empresa/deletePunto', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${idPunto}`
            });
            const res = await response.json();
            if (res.ok) {
                Promise.resolve(swalToastOk('Punto de emisión eliminado')).then(() => location.reload());
            } else {
                swalError(res.error || 'No se pudo eliminar');
            }
        } catch (err) {
            swalError('Error de conexión');
        }
    }

    async function eliminarSecuencial(id, btn) {
        if (!await swalConfirm('Esta acción no se puede deshacer. Si este tipo ya tiene documentos emitidos en este punto de emisión, no se podrá eliminar.', { titulo: '¿Eliminar este tipo de secuencial?', confirmText: 'Sí, eliminar' })) return;

        btn.disabled = true;
        try {
            const response = await fetch('<?= $base ?>/modulos/empresa/deleteSecuencial', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${id}`
            });
            const res = await response.json();
            if (res.ok) {
                swalToastOk('Tipo de secuencial eliminado');
                const fila = btn.closest('.col-md-6');
                if (fila) fila.remove();
                refrescarSelectorTipos();
                if (!document.querySelector('#secuenciales-fields [name$="[valor]"]')) {
                    document.getElementById('secuenciales-fields').innerHTML = _secPlaceholderVacio();
                }
            } else {
                swalError(res.error || 'No se pudo eliminar');
                btn.disabled = false;
            }
        } catch (err) {
            swalError('Error de conexión');
            btn.disabled = false;
        }
    }

    // PDF de secuenciales faltantes: del punto elegido en la lista o de todos los puntos.
    function pdfSecuencialesFaltantes(todos) {
        const idPunto = todos ? 0 : parseInt(document.getElementById('sec-punto-id').value || '0', 10);
        if (!todos && !idPunto) {
            swalInfo('Seleccione un punto de emisión en la lista de la izquierda.', 'Falta el punto');
            return;
        }
        CMG_descargar(`<?= $base ?>/modulos/empresa/pdfSecuencialesFaltantes?id_punto=${idPunto}`,
            { nombre: 'PDF', archivo: 'Secuenciales_faltantes.pdf' });
    }

    async function cargarSecuenciales(el, id) {
        document.querySelectorAll('#secuenciales-puntos-list a').forEach(a => a.classList.remove('active'));
        el.classList.add('active');
        document.getElementById('sec-punto-id').value = id;
        // Recordar el punto elegido: tras guardar, la página se recarga y vuelve a él.
        try { sessionStorage.setItem('empresa_sec_punto', String(id)); } catch (e) {}

        const container = document.getElementById('secuenciales-fields');
        container.innerHTML = '<div class="col-12 text-center py-4"><div class="spinner-border spinner-border-sm text-primary" role="status"></div><span class="ms-2 small">Cargando secuenciales...</span></div>';

        try {
            const res = await fetch(`<?= $base ?>/modulos/empresa/getSecuenciales?id_punto=${id}`);
            const json = await res.json();

            container.innerHTML = '';

            if (json.ok) {
                secTiposBloqueadosOtroPunto = json.tipos_bloqueados || [];
                const data = json.data;
                if (!data || data.length === 0) {
                    container.innerHTML = _secPlaceholderVacio();
                    refrescarSelectorTipos();
                    return;
                }

                for (const item of data) {
                    const secId = item.id;
                    const rawNombre = item.tipo_documento || '';
                    const nombre = rawNombre.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
                    const valor = item.secuencial_inicial;
                    const div = document.createElement('div');
                    div.className = 'col-md-6 col-lg-4';
                    div.innerHTML = `
                        <div class="sec-nombre-wrapper d-flex align-items-center gap-1 mb-1">
                            <span class="sec-nombre-label fw-bold text-muted small flex-grow-1 text-truncate" title="${nombre}" style="cursor:default;min-width:0;">${nombre}</span>
                            <input type="text" name="secuenciales[${secId}][nombre]"
                                class="sec-nombre-input form-control form-control-sm border shadow-sm fw-bold text-muted d-none flex-grow-1"
                                value="${nombre}" placeholder="Nombre del tipo de documento">
                            <button type="button" class="btn btn-link btn-sm p-0 text-muted sec-btn-editar" title="Editar nombre" onclick="editarNombreSec(this)">
                                <i class="bi bi-pencil" style="font-size:0.72rem;"></i>
                            </button>
                            <button type="button" class="btn btn-link btn-sm p-0 text-success sec-btn-guardar d-none" title="Confirmar" onclick="guardarNombreSec(this)">
                                <i class="bi bi-check-lg" style="font-size:0.8rem;"></i>
                            </button>
                            <button type="button" class="btn btn-link btn-sm p-0 text-secondary sec-btn-cancelar d-none" title="Cancelar" onclick="cancelarNombreSec(this)">
                                <i class="bi bi-x-lg" style="font-size:0.72rem;"></i>
                            </button>
                        </div>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-0 shadow-sm text-muted small">#</span>
                            <input type="number" name="secuenciales[${secId}][valor]" class="form-control border-0 shadow-sm" value="${valor}" min="1">
                            <button type="button" class="btn btn-outline-danger border-0 bg-white" title="Eliminar este tipo de secuencial" onclick="eliminarSecuencial(${secId}, this)">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                        ${_secBloqueModo(secId, rawNombre, item.modo_numeracion, item.periodo_reinicio)}
                    `;
                    container.appendChild(div);
                    _secRevisarInicial(div);
                }
                refrescarSelectorTipos();
            }
        } catch (err) {
            container.innerHTML = '<div class="col-12 text-center py-4 text-danger small">Error al conectar con el servidor.</div>';
        }
    }

    // Tipos de documento soportados por el motor de numeración (fuente: SecuencialRepository::DOCUMENT_MAP).
    const APP_SEC_TIPOS = <?= json_encode(array_values($tiposSecuencialSoportados ?? []), JSON_UNESCAPED_UNICODE) ?>;
    // Tipos que pueden numerar por fecha de emisión: los internos. Los electrónicos quedan fuera
    // porque su secuencial forma parte de la clave de acceso del SRI. Llega vacío si la base
    // todavía no tiene la migración del modo (20260909_secuencial_modo_periodo.sql).
    const APP_SEC_TIPOS_MODO_FECHA = <?= json_encode(array_values($tiposSecuencialModoFecha ?? []), JSON_UNESCAPED_UNICODE) ?>;
    // Tipos que comparten codDoc SRI (no pueden coexistir en el mismo punto de emisión — ej. Facturas de venta / Facturas de reembolso).
    const APP_SEC_CONFLICTOS_CODDOC = <?= json_encode($tiposSecuencialConflictos ?? [], JSON_UNESCAPED_UNICODE) ?>;
    // Tipos de "un único punto por empresa" (ej. Facturas de reembolso) ya configurados en
    // OTRO punto de esta empresa — lo llena cargarSecuenciales() con lo que devuelve el
    // backend (tipos_bloqueados) cada vez que se selecciona un punto.
    let secTiposBloqueadosOtroPunto = [];

    function _secEscape(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // ¿Este tipo de documento puede numerar por fecha de emisión?
    function _secPermiteModoFecha(tipo) {
        return APP_SEC_TIPOS_MODO_FECHA.includes((tipo || '').trim());
    }

    // Selectores de modo de numeración de una fila. Devuelve cadena vacía en los tipos que no
    // lo admiten (electrónicos), para que ni siquiera viaje el campo al guardar.
    function _secBloqueModo(key, tipo, modo, periodo) {
        if (!_secPermiteModoFecha(tipo)) return '';
        const porFecha = modo === 'por_fecha';
        const per = periodo || 'anual';
        return `
            <div class="d-flex align-items-center gap-1 mt-1">
                <select name="secuenciales[${key}][modo]" class="form-select form-select-sm border-0 shadow-sm sec-modo"
                        style="font-size:0.72rem;" onchange="_secToggleModo(this)"
                        title="Cómo se calcula el siguiente número de este tipo de documento">
                    <option value="consecutivo" ${porFecha ? '' : 'selected'}>Consecutivo</option>
                    <option value="por_fecha" ${porFecha ? 'selected' : ''}>Por fecha de emisión</option>
                </select>
                <select name="secuenciales[${key}][periodo]" class="form-select form-select-sm border-0 shadow-sm sec-periodo ${porFecha ? '' : 'd-none'}"
                        style="font-size:0.72rem;max-width:110px;" title="Cada cuánto vuelve a empezar el correlativo">
                    <option value="anual" ${per === 'mensual' ? '' : 'selected'}>Anual</option>
                    <option value="mensual" ${per === 'mensual' ? 'selected' : ''}>Mensual</option>
                </select>
            </div>`;
    }

    // Avisa bajo la fila si el número inicial no corresponde al modo elegido (caso típico: escribir
    // 202400001 para «numerar por año» en modo consecutivo).
    function _secRevisarInicial(fila) {
        const valor = parseInt(fila.querySelector('input[name$="[valor]"]')?.value || '0', 10);
        const modo = fila.querySelector('.sec-modo');
        let aviso = fila.querySelector('.sec-aviso');
        if (!modo) { aviso?.remove(); return; }
        const porFecha = modo.value === 'por_fecha';
        const mensual = fila.querySelector('.sec-periodo')?.value === 'mensual';
        let texto = '', boton = '';
        if (porFecha && valor > (mensual ? 999 : 99999)) {
            texto = `En este modo el año${mensual ? ' y el mes los' : ' lo'} pone el sistema. Escriba solo el número inicial, normalmente 1.`;
            boton = 'Poner 1';
        } else if (!porFecha && valor > 99999999) {
            texto = 'Parece un número con el año adelante. Así no cambiará al empezar otro año.';
            boton = 'Numerar por año';
        }
        if (!texto) { aviso?.remove(); return; }
        if (!aviso) {
            aviso = document.createElement('div');
            aviso.className = 'sec-aviso small text-warning-emphasis bg-warning bg-opacity-10 border border-warning-subtle rounded p-2 mt-1';
            fila.appendChild(aviso);
        }
        aviso.innerHTML = `<i class="bi bi-exclamation-triangle me-1"></i>${texto} <button type="button" class="btn btn-link btn-sm p-0 align-baseline">${boton}</button>`;
        aviso.querySelector('button').onclick = () => {
            fila.querySelector('input[name$="[valor]"]').value = 1;
            if (!porFecha) { modo.value = 'por_fecha'; fila.querySelector('.sec-periodo').value = 'anual'; _secToggleModo(modo); }
            _secRevisarInicial(fila);
        };
    }
    ['input', 'change'].forEach(ev => document.getElementById('secuenciales-fields')?.addEventListener(ev, (e) => {
        const fila = [...e.currentTarget.children].find(f => f.contains(e.target));
        if (fila) _secRevisarInicial(fila);
    }));

    // Muestra el periodo solo cuando el modo es "por fecha".
    function _secToggleModo(sel) {
        const periodo = sel.parentElement.querySelector('.sec-periodo');
        if (periodo) periodo.classList.toggle('d-none', sel.value !== 'por_fecha');
    }

    // Nombres de secuenciales ya presentes en el punto seleccionado (existentes + nuevos sin guardar).
    function _secNombresPresentes() {
        const nombres = [];
        document.querySelectorAll('#secuenciales-fields input[name$="[nombre]"]').forEach(i => {
            const v = (i.value || '').trim();
            if (v) nombres.push(v.toLowerCase());
        });
        return nombres;
    }

    // Repuebla el selector con los tipos soportados que aún NO existen en el punto + opción "Otro".
    // Excluye también los tipos que comparten codDoc SRI con uno ya presente (ver
    // APP_SEC_CONFLICTOS_CODDOC): compartir punto de emisión duplicaría el número
    // de documento ante el SRI (ej. Facturas de venta / Facturas de reembolso). Y excluye
    // los tipos de "un único punto por empresa" (ej. Facturas de reembolso) que ya están
    // configurados en otro punto (ver secTiposBloqueadosOtroPunto).
    function refrescarSelectorTipos() {
        const sel = document.getElementById('sec-add-tipo');
        if (!sel) return;
        const presentes = _secNombresPresentes();
        const enConflicto = new Set();
        presentes.forEach(p => {
            const original = APP_SEC_TIPOS.find(t => t.toLowerCase() === p);
            (APP_SEC_CONFLICTOS_CODDOC[original] || []).forEach(c => enConflicto.add(c.toLowerCase()));
        });
        const bloqueadosOtroPunto = new Set(secTiposBloqueadosOtroPunto.map(t => t.toLowerCase()));
        let html = '<option value="">Agregar Tipo Documento…</option>';
        APP_SEC_TIPOS.forEach(t => {
            const tl = t.toLowerCase();
            if (!presentes.includes(tl) && !enConflicto.has(tl) && !bloqueadosOtroPunto.has(tl)) {
                html += `<option value="${_secEscape(t)}">${_secEscape(t)}</option>`;
            }
        });
        html += '<option value="__otro__">Otro (personalizado)…</option>';
        sel.innerHTML = html;
    }

    // Contador propio para las claves de filas nuevas: Date.now() por sí solo se
    // repite entre llamadas hechas en el mismo milisegundo (pasa siempre con
    // "Agregar todos los faltantes", que agrega varias en un bucle síncrono) —
    // dos filas con la MISMA clave "new_<timestamp>" hacen que el navegador solo
    // envíe la última al guardar, perdiendo las demás en silencio.
    let _secNewKeySeq = 0;

    function _agregarCampoSecuencial(name) {
        const container = document.getElementById('secuenciales-fields');
        const placeholder = container.querySelector('.text-muted');
        if (placeholder && placeholder.closest('.col-12')) container.innerHTML = '';

        const newKey = 'new_' + Date.now() + '_' + (++_secNewKeySeq);
        const safeName = _secEscape(name);
        const div = document.createElement('div');
        div.className = 'col-md-6 col-lg-4';
        div.innerHTML = `
            <div class="sec-nombre-wrapper d-flex align-items-center gap-1 mb-1">
                <span class="sec-nombre-label fw-bold text-muted small flex-grow-1 text-truncate" title="${safeName}" style="cursor:default;min-width:0;">${safeName}</span>
                <input type="text" name="secuenciales[${newKey}][nombre]"
                    class="sec-nombre-input form-control form-control-sm border shadow-sm fw-bold text-muted d-none flex-grow-1"
                    value="${safeName}" placeholder="Nombre del tipo de documento">
                <button type="button" class="btn btn-link btn-sm p-0 text-muted sec-btn-editar" title="Editar nombre" onclick="editarNombreSec(this)">
                    <i class="bi bi-pencil" style="font-size:0.72rem;"></i>
                </button>
                <button type="button" class="btn btn-link btn-sm p-0 text-success sec-btn-guardar d-none" title="Confirmar" onclick="guardarNombreSec(this)">
                    <i class="bi bi-check-lg" style="font-size:0.8rem;"></i>
                </button>
                <button type="button" class="btn btn-link btn-sm p-0 text-secondary sec-btn-cancelar d-none" title="Cancelar" onclick="cancelarNombreSec(this)">
                    <i class="bi bi-x-lg" style="font-size:0.72rem;"></i>
                </button>
            </div>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light border-0 shadow-sm text-muted small">#</span>
                <input type="number" name="secuenciales[${newKey}][valor]" class="form-control border-0 shadow-sm" value="1" min="1">
                <button type="button" class="btn btn-outline-danger border-0 bg-white" onclick="this.closest('.col-md-6').remove(); refrescarSelectorTipos();">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            ${_secBloqueModo(newKey, name, 'consecutivo', 'anual')}
        `;
        container.appendChild(div);
        refrescarSelectorTipos();
    }

    // Agrega el tipo elegido en el selector (o uno personalizado si eligió "Otro").
    async function agregarSecuencialSeleccionado() {
        const sel = document.getElementById('sec-add-tipo');
        if (!sel) return;
        let name = sel.value;
        if (!name) return;
        if (name === '__otro__') {
            if (typeof Swal !== 'undefined') {
                const r = await Swal.fire({
                    title: 'Nuevo tipo de documento',
                    input: 'text',
                    inputLabel: 'Debe coincidir exacto con el que espera el módulo',
                    inputPlaceholder: 'Ej.: Facturas',
                    showCancelButton: true,
                    confirmButtonText: 'Agregar',
                    cancelButtonText: 'Cancelar',
                    inputValidator: (v) => (!v || !v.trim()) ? 'Ingrese un nombre' : undefined
                });
                if (!r.isConfirmed) return;
                name = (r.value || '').trim();
            } else {
                name = (prompt('Nombre del tipo de documento (debe coincidir exacto con el que espera el módulo):') || '').trim();
            }
            if (!name) return;
        }
        const presentes = _secNombresPresentes();
        if (presentes.includes(name.toLowerCase())) {
            swalInfo('Ese tipo de documento ya existe en este punto de emisión.', 'Duplicado');
            return;
        }
        if (secTiposBloqueadosOtroPunto.map(t => t.toLowerCase()).includes(name.toLowerCase())) {
            swalInfo('Este tipo de documento ya está configurado en otro punto de emisión de esta empresa. Solo puede existir en uno.', 'No disponible');
            return;
        }
        _agregarCampoSecuencial(name);
    }

    // Agrega de una vez todos los tipos que todavía faltan en este punto (los
    // mismos que ofrece el selector "Agregar Tipo Documento", sin el "Otro…").
    // Se re-lee el selector en cada vuelta porque agregar un tipo puede sacar
    // a otro de la lista (conflicto de codDoc, ver refrescarSelectorTipos) —
    // el resultado es el mismo que agregarlos uno por uno a mano.
    function agregarTodosSecuencialesFaltantes() {
        const sel = document.getElementById('sec-add-tipo');
        if (!sel) return;

        const leerFaltantes = () => Array.from(sel.options).map(o => o.value).filter(v => v && v !== '__otro__');

        let faltantes = leerFaltantes();
        if (!faltantes.length) {
            swalInfo('No quedan tipos de documento disponibles para agregar en este punto.', 'Sin pendientes');
            return;
        }

        let agregados = 0;
        while (faltantes.length) {
            _agregarCampoSecuencial(faltantes[0]);
            agregados++;
            faltantes = leerFaltantes();
        }

        swalToastOk(`Se agregaron ${agregados} tipo(s) de documento. Revise los números iniciales y presione Guardar.`);
    }

    /* ---------------------------------------------------------
       Edición inline de nombre de secuencial
    --------------------------------------------------------- */
    function editarNombreSec(btn) {
        const w = btn.closest('.sec-nombre-wrapper');
        w.querySelector('.sec-nombre-label').classList.add('d-none');
        const input = w.querySelector('.sec-nombre-input');
        input.classList.remove('d-none');
        input.focus();
        input.select();
        w.querySelector('.sec-btn-editar').classList.add('d-none');
        w.querySelector('.sec-btn-guardar').classList.remove('d-none');
        w.querySelector('.sec-btn-cancelar').classList.remove('d-none');

        input.addEventListener('keydown', function _kd(e) {
            if (e.key === 'Enter') { e.preventDefault(); guardarNombreSec(w.querySelector('.sec-btn-guardar')); input.removeEventListener('keydown', _kd); }
            if (e.key === 'Escape') { cancelarNombreSec(w.querySelector('.sec-btn-cancelar')); input.removeEventListener('keydown', _kd); }
        }, { once: false });
    }

    function guardarNombreSec(btn) {
        const w = btn.closest('.sec-nombre-wrapper');
        const input = w.querySelector('.sec-nombre-input');
        const newName = input.value.trim();
        if (!newName) { input.focus(); return; }
        const label = w.querySelector('.sec-nombre-label');
        label.textContent = newName;
        label.title = newName;
        input.classList.add('d-none');
        label.classList.remove('d-none');
        w.querySelector('.sec-btn-editar').classList.remove('d-none');
        w.querySelector('.sec-btn-guardar').classList.add('d-none');
        w.querySelector('.sec-btn-cancelar').classList.add('d-none');
        _secSyncModoTrasRenombrar(w, newName);
    }

    // Renombrar el tipo puede cambiar si admite o no numeración por fecha (p. ej. pasar de
    // "Egresos" a "Nota de crédito"): se repinta el bloque de modo conservando lo elegido,
    // o se quita del todo si el nuevo nombre es de un documento electrónico.
    function _secSyncModoTrasRenombrar(wrapper, nombre) {
        const col = wrapper.closest('.col-md-6');
        if (!col) return;

        const inputNombre = wrapper.querySelector('.sec-nombre-input');
        const key = (inputNombre.getAttribute('name').match(/secuenciales\[(.+?)\]/) || [])[1];
        if (!key) return;

        const bloque  = col.querySelector('.sec-modo')?.parentElement || null;
        const modo    = col.querySelector('.sec-modo')?.value || 'consecutivo';
        const periodo = col.querySelector('.sec-periodo')?.value || 'anual';

        if (bloque) bloque.remove();
        col.insertAdjacentHTML('beforeend', _secBloqueModo(key, nombre, modo, periodo));
    }

    function cancelarNombreSec(btn) {
        const w = btn.closest('.sec-nombre-wrapper');
        const input = w.querySelector('.sec-nombre-input');
        const label = w.querySelector('.sec-nombre-label');
        input.value = label.textContent;
        input.classList.add('d-none');
        label.classList.remove('d-none');
        w.querySelector('.sec-btn-editar').classList.remove('d-none');
        w.querySelector('.sec-btn-guardar').classList.add('d-none');
        w.querySelector('.sec-btn-cancelar').classList.add('d-none');
    }

    /* ---------------------------------------------------------
       Gestión de ICE
    --------------------------------------------------------- */
    window.nuevoIce = function() {
        const f = document.getElementById('form-ice');
        f.reset();
        document.getElementById('ice-id').value = '';
        document.getElementById('tituloModalIce').textContent = 'Nuevo ICE';
        document.getElementById('btn-eliminar-ice').classList.add('d-none');
        new bootstrap.Modal(document.getElementById('modalIce')).show();
    }

    window.editarIce = function(data) {
        const f = document.getElementById('form-ice');
        f.reset();
        document.getElementById('ice-id').value = data.id;
        document.getElementById('ice-nombre').value = data.nombre_ice;
        document.getElementById('ice-codigo').value = data.codigo_ats;
        document.getElementById('ice-casillero').value = data.casillero_ice || '';
        document.getElementById('ice-casillero-base').value = data.casillero_base_ice || '';
        document.getElementById('ice-valor').value = data.valor_ice;

        document.getElementById('tituloModalIce').textContent = 'Editar ICE';
        document.getElementById('btn-eliminar-ice').classList.remove('d-none');
        new bootstrap.Modal(document.getElementById('modalIce')).show();
    }

    window.eliminarIceDirecto = function() {
        const id = document.getElementById('ice-id').value;
        if (id) eliminarIce(id);
    }

    window.eliminarIce = async function(id) {
        if (!await swalConfirm('¿Seguro que desea eliminar esta configuración de ICE?', { titulo: 'Eliminar ICE', confirmText: 'Sí, eliminar' })) return;

        try {
            const response = await fetch('<?= $base ?>/modulos/empresa/deleteIce', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: `id=${id}`
            });
            const res = await response.json();
            if (res.ok) {
                Promise.resolve(swalToastOk('Configuración de ICE eliminada')).then(() => location.reload());
            } else {
                swalError(res.error || 'No se pudo eliminar');
            }
        } catch (err) {
            swalError('Error de conexión');
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const forms = ['form-general', 'form-emisor', 'form-correo', 'form-firma', 'form-punto', 'form-secuenciales', 'form-establecimiento-directo', 'form-decimales', 'form-iva', 'form-facturacion-config', 'form-inventario-config', 'form-ice', 'form-matriz'];
        forms.forEach(id => {
            const f = document.getElementById(id);
            if (!f) return;
            f.addEventListener('submit', async (e) => {
                e.preventDefault();

                const msgContainer = f.querySelector('.form-msg');
                if (msgContainer) msgContainer.innerHTML = '';

                const formData = new FormData(f);

                try {
                    const formIdStr = f.getAttribute('id');
                    const urlTarget = formIdStr === 'form-ice' ? '<?= $base ?>/modulos/empresa/saveIce' : '<?= $base ?>/modulos/empresa/save';
                    const response = await fetch(urlTarget, {
                        method: 'POST',
                        body: formData
                    });
                    const res = await response.json();
                    if (res.ok) {
                        const avisoOk = swalToastOk(res.msg || 'Cambios guardados correctamente');
                        if (id === 'form-punto') {
                            // Tras recargar, dejar seleccionado el punto recién creado o editado.
                            const idPto = res.id || formData.get('id');
                            if (idPto) { try { sessionStorage.setItem('empresa_sec_punto', String(idPto)); } catch (e) {} }
                        }
                        if (id === 'form-firma' || id === 'form-punto' || id === 'form-ice' || id === 'form-matriz' || id === 'form-establecimiento-directo') Promise.resolve(avisoOk).then(() => location.reload());
                    } else {
                        if (res.confirm) {
                            if (await swalConfirm(res.msg, { titulo: 'Confirmación requerida', icon: 'question', confirmText: 'Sí, continuar', confirmColor: '#0d6efd' })) {
                                if (!f.querySelector('input[name="forzar"]')) {
                                    const input = document.createElement('input');
                                    input.type = 'hidden';
                                    input.name = 'forzar';
                                    input.value = '1';
                                    f.appendChild(input);
                                }
                                f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                            }
                            // Canceló la confirmación: no es un error, solo se cierra el diálogo.
                            return;
                        }
                        swalError(res.error || res.msg || 'Error al guardar');
                    }
                } catch (err) {
                    console.error(err);
                    swalError('Error de conexión con el servidor');
                }
            });
        });

        // Auto-cargar secuenciales del primer punto ACTIVO al mostrar la pestaña
        <?php if (!empty($puntosSec)): ?>
            const secTab = document.getElementById('secuenciales-tab');
            if (secTab) {
                secTab.addEventListener('shown.bs.tab', function() {
                    // Vuelve al punto que se estaba editando antes de recargar; si ya no
                    // existe, carga el primero.
                    let idGuardado = '';
                    try { idGuardado = sessionStorage.getItem('empresa_sec_punto') || ''; } catch (e) {}
                    const link = (idGuardado && document.querySelector(`#secuenciales-puntos-list a[data-punto-id="${CSS.escape(idGuardado)}"]`))
                        || document.querySelector('#secuenciales-puntos-list a');
                    if (link && !link.dataset.loaded) {
                        link.dataset.loaded = '1';
                        cargarSecuenciales(link, parseInt(link.dataset.puntoId, 10) || 0);
                    }
                }, {
                    once: true
                });
            }
        <?php endif; ?>

        // Pestaña activa: se recuerda al cambiarla y se restaura al recargar la página
        // (varios guardados recargan), para que el usuario siga en la pestaña donde estaba.
        // sessionStorage: dura solo en esta pestaña del navegador; si falla, abre en General.
        document.querySelectorAll('#empresaTabs [data-bs-toggle="tab"]').forEach(btn => {
            btn.addEventListener('shown.bs.tab', () => {
                const destino = btn.getAttribute('data-bs-target');
                try { sessionStorage.setItem('empresa_tab_activa', destino); } catch (e) {}
                // El #pestaña de la URL sigue a la pestaña actual: si no, al recargar
                // ganaría el # con el que se entró y no la pestaña donde se estaba.
                if (location.hash && location.hash !== destino) {
                    history.replaceState(null, '', location.pathname + location.search + destino);
                }
            });
        });
        // Un enlace con #pestaña (p. ej. modulos/empresa#establecimientos desde Declaración
        // de IVA) manda sobre la pestaña recordada.
        // "#puntos" era la antigua pestaña Puntos de Emisión, hoy unida a Secuenciales.
        const buscarTab = t => {
            if (t === '#puntos') t = '#secuenciales';
            return t ? document.querySelector(`#empresaTabs [data-bs-target="${CSS.escape(t)}"]`) : null;
        };
        let btnTab = buscarTab(location.hash);
        if (!btnTab) {
            try { btnTab = buscarTab(sessionStorage.getItem('empresa_tab_activa')); } catch (e) {}
        }
        if (btnTab) bootstrap.Tab.getOrCreateInstance(btnTab).show();

        // Agrupación de ítems: los dos criterios son excluyentes.
        document.querySelectorAll('.sw-agrupar-items').forEach(sw => {
            sw.addEventListener('change', () => {
                if (!sw.checked) return;
                document.querySelectorAll('.sw-agrupar-items').forEach(otro => {
                    if (otro !== sw) otro.checked = false;
                });
            });
        });

        // «Facturación libre» e «Inventario» son independientes: una empresa puede
        // escribir servicios libres (que se crean como servicios, sin stock) y a la vez
        // facturar productos del catálogo que sí descuentan inventario. El ítem libre
        // nunca mueve stock ni pide lote/caducidad/NUP (FacturaVentaRules /
        // FacturaVentaService lo excluyen), así que no hay nada que bloquear.
        const swLibre = document.getElementById('sw_libre');
        const swInv = document.getElementById('sw_inv');

        const toggleDependencies = () => {
            if (!swInv) return;

            const divIvaLibre = document.getElementById('div-iva-libre');
            if (divIvaLibre && swLibre) divIvaLibre.style.display = swLibre.checked ? '' : 'none';

            // Reglas que dependen de que el Inventario esté activo (las sugerencias
            // se basan en el saldo de la bodega: sin inventario no hay a qué sugerir).
            const invDeps = ['sw_lotes', 'sw_cad', 'sw_nup', 'sw_solo_pos', 'sw_sug_similares', 'sw_sug_equiv'];

            swInv.disabled = false;
            const swMedida = document.getElementById('sw_medida');
            if (swMedida) swMedida.disabled = false;

            invDeps.forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                if (!swInv.checked) {
                    el.checked = false;
                    el.disabled = true;
                } else {
                    el.disabled = false;
                }
            });
        };

        if (swLibre) swLibre.addEventListener('change', toggleDependencies);
        if (swInv) swInv.addEventListener('change', toggleDependencies);

        // Ejecutar al cargar
        toggleDependencies();
    });

    // Inicializar estado de campos SMTP al cargar
    document.addEventListener('DOMContentLoaded', function() {
        toggleSmtpFields();
    });

    async function probarEnvioCorreo() {
        if (typeof Swal === 'undefined') { alert('SweetAlert no disponible'); return; }

        const { value: destino } = await Swal.fire({
            title: 'Probar envío de correo',
            text: 'Se enviará un correo de prueba usando la configuración actual (Camagare o propia).',
            input: 'email',
            inputLabel: 'Correo de destino',
            inputPlaceholder: 'correo@ejemplo.com',
            showCancelButton: true,
            confirmButtonText: 'Enviar prueba',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d',
            reverseButtons: true,
            inputValidator: (value) => {
                if (!value) return 'Ingrese un correo de destino';
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return 'Ingrese un correo válido';
            }
        });

        if (!destino) return;

        Swal.fire({
            title: 'Enviando correo de prueba...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        try {
            const form = document.getElementById('form-correo');
            const formData = new FormData(form);
            formData.set('destino', destino);

            // Respaldo: el servidor ya corta la conexión SMTP a los 15 s por intento, pero si
            // algo se queda atascado el navegador no debe esperar indefinidamente.
            const abortCtrl = new AbortController();
            const temporizador = setTimeout(() => abortCtrl.abort(), 90000);

            const response = await fetch('<?= $base ?>/modulos/empresa/testCorreo', {
                method: 'POST',
                body: formData,
                signal: abortCtrl.signal
            });
            clearTimeout(temporizador);
            const res = await response.json();
            Swal.close();

            if (res.ok) {
                swalToastOk('Correo de prueba enviado correctamente a ' + destino);
            } else {
                swalError(res.error || 'No se pudo enviar el correo de prueba');
            }
        } catch (err) {
            Swal.close();
            if (err && err.name === 'AbortError') {
                swalError('El servidor de correo no respondió a tiempo. Verifique el host, el puerto y la opción SSL/TLS.');
            } else {
                swalError('Error de conexión con el servidor');
            }
        }
    }

    function toggleSmtpFields() {
        const isPropio = document.getElementById('tipo_propio').checked;
        const container = document.getElementById('smtp_fields_container');
        container.style.display = isPropio ? 'block' : 'none';
        container.querySelectorAll('input, select, textarea').forEach(el => {
            el.disabled = !isPropio;
        });
        actualizarAvisoCorreo();
    }

    // El aviso "Configuración pendiente" solo aplica al usar correo propio sin datos SMTP.
    // Con "Usar correo de Camagare" el correo ya está configurado.
    function actualizarAvisoCorreo() {
        const icon = document.getElementById('warnCorreoIcon');
        if (!icon) return;
        const isPropio = document.getElementById('tipo_propio').checked;
        if (!isPropio) {
            icon.style.display = 'none';
            return;
        }
        const host   = (document.querySelector('[name="host"]')?.value || '').trim();
        const emisor = (document.querySelector('[name="correo_emisor"]')?.value || '').trim();
        icon.style.display = (host === '' || emisor === '') ? 'inline' : 'none';
    }

    function cargarCasillerosDefault() {
        Swal.fire({
            title: '¿Cargar casilleros predeterminados?',
            text: "Se reemplazarán los casilleros actuales de IVA y Retenciones con la configuración estándar del SRI 104.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Sí, cargar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('<?= BASE_URL ?>/modulos/empresa/cargarPredefinidos104', {
                    method: 'POST'
                })
                .then(res => res.json())
                .then(data => {
                    if (data.ok) {
                        Swal.fire('Cargado!', 'Los casilleros han sido configurados.', 'success')
                        .then(() => location.reload());
                    } else {
                        Swal.fire('Error', data.error || 'No se pudo cargar la configuración', 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    Swal.fire('Error', 'Error de conexión', 'error');
                });
            }
        });
    }

</script>
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (document.getElementById('cuerpo_correo_editor')) {
            var quillCuerpo = new Quill('#cuerpo_correo_editor', {
                theme: 'snow',
                modules: {
                    toolbar: [
                        [{ 'header': [1, 2, 3, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ 'color': [] }, { 'background': [] }],
                        [{ 'align': [] }],
                        [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                        ['link', 'image'],
                        ['clean']
                    ]
                }
            });

            quillCuerpo.on('text-change', function() {
                var html = quillCuerpo.root.innerHTML;
                if (html === '<p><br></p>') html = '';
                document.getElementById('cuerpo_correo_input').value = html;
            });
        }
    });
</script>