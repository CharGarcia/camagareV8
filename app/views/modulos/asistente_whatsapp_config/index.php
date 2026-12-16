<?php
/**
 * Asistente WhatsApp — configuración de la empresa.
 * @var string $titulo
 * @var array  $permisos
 * @var bool   $disponible
 * @var array  $datos  config, saldo, usuarios, consumo, acciones, movimientos, numero_central
 */
$base = rtrim(BASE_URL, '/');
$urlModulo = $base . '/modulos/asistente-whatsapp-config';
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fecha = fn($v) => $v ? date('d-m-Y H:i:s', strtotime((string) $v)) : '';
$puede = !empty($permisos['actualizar']);
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-whatsapp text-success me-1"></i> <?= $h($titulo) ?></h5>
</div>

<?php if (!$disponible): ?>
    <div class="alert alert-warning small">El asistente por WhatsApp todavía no está instalado en el sistema.</div>
<?php return; endif;

$cfg = $datos['config'];
$modo = (string) ($cfg['modo'] ?? 'apagado');
$saldo = $datos['saldo'];
$aceptada = !empty($cfg['privacidad_aceptada_at']);
$etiquetasModo = ['apagado' => 'Apagado', 'compartido' => 'Compartido (número e IA de CaMaGaRe)', 'propio' => 'Propio (número e IA de la empresa)'];
?>

<div class="alert alert-info bg-info bg-opacity-10 border-info border-opacity-25 py-2 px-3 small">
    <i class="bi bi-info-circle me-1"></i>
    Los usuarios habilitados pueden consultar por WhatsApp el stock y precio de productos, los datos y el saldo de
    clientes y el resumen de ventas, y pedir reportes en Excel o PDF (ventas, compras, cuentas por cobrar y por pagar),
    <strong>con sus mismos permisos</strong> del sistema. Cada usuario vincula su
    celular en <strong>Mi perfil → WhatsApp</strong>.
</div>

<ul class="nav nav-tabs small" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#awc-general" type="button"><i class="bi bi-sliders me-1"></i>General</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#awc-usuarios" type="button"><i class="bi bi-people me-1"></i>Usuarios</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#awc-consumo" type="button"><i class="bi bi-graph-up me-1"></i>Consumo</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#awc-probar" type="button"><i class="bi bi-chat-dots me-1"></i>Probar</button></li>
</ul>

<div class="tab-content card border-0 border-start border-end border-bottom shadow-sm rounded-bottom-3 bg-white p-3">

    <!-- General -->
    <div class="tab-pane fade show active" id="awc-general">
        <form id="awc-form" class="row g-3" autocomplete="off" onsubmit="return false">
            <div class="col-md-6">
                <label class="form-label small fw-bold d-block">Modo</label>
                <?php if ($modo === 'compartido'): ?>
                    <div class="form-control form-control-sm bg-light"><?= $h($etiquetasModo['compartido']) ?> · Plan <?= $h($cfg['plan_nombre'] ?? '') ?></div>
                    <input type="hidden" name="modo" value="compartido">
                    <div class="form-text small">Lo administra CaMaGaRe. Para cambiarlo, comuníquese con soporte.</div>
                <?php else: ?>
                    <select name="modo" class="form-select form-select-sm" <?= $puede ? '' : 'disabled' ?>>
                        <option value="apagado" <?= $modo === 'apagado' ? 'selected' : '' ?>>Apagado</option>
                        <option value="propio" <?= $modo === 'propio' ? 'selected' : '' ?>><?= $h($etiquetasModo['propio']) ?></option>
                    </select>
                    <div class="form-text small">Modo propio: usa el número de <em>Configuración de WhatsApp</em> y la clave de Anthropic de <em>IA Soporte → Configuración</em>. ¿No los tiene? Pida a CaMaGaRe el modo compartido.</div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold d-block">Créditos de este mes</label>
                <?php if ($saldo['controlado']): ?>
                    <div class="form-control form-control-sm bg-light">
                        <strong><?= (int) $saldo['saldo'] ?></strong> disponibles de <?= (int) $saldo['total'] ?> (<?= (int) $saldo['usado_pct'] ?>% usado)
                    </div>
                <?php else: ?>
                    <div class="form-control form-control-sm bg-light">Sin límite</div>
                <?php endif; ?>
                <div class="form-text small">Cada consulta de datos usa 1 crédito; conversar no consume.</div>
            </div>
            <?php if ($modo !== 'compartido'): ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Límite de créditos por mes (modo propio)</label>
                <input type="number" min="0" name="limite_creditos_propio" class="form-control form-control-sm" value="<?= $h($cfg['limite_creditos_propio'] ?? '') ?>" placeholder="Vacío = sin límite" <?= $puede ? '' : 'disabled' ?>>
            </div>
            <?php endif; ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Atiende desde</label>
                <input type="time" name="hora_desde" class="form-control form-control-sm" value="<?= $h(substr((string) ($cfg['hora_desde'] ?? ''), 0, 5)) ?>" <?= $puede ? '' : 'disabled' ?>>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Hasta</label>
                <input type="time" name="hora_hasta" class="form-control form-control-sm" value="<?= $h(substr((string) ($cfg['hora_hasta'] ?? ''), 0, 5)) ?>" <?= $puede ? '' : 'disabled' ?>>
                <div class="form-text small">Vacías = todo el día.</div>
            </div>
            <div class="col-12">
                <div class="border rounded-3 p-2 small bg-light">
                    <strong><i class="bi bi-shield-lock me-1"></i>Aviso de privacidad.</strong>
                    Para responder, el asistente envía a un proveedor de inteligencia artificial (Anthropic) el mensaje del
                    usuario y los datos que consulta (por ejemplo, el nombre y saldo de un cliente o el stock de un producto).
                    Esos datos se usan solo para generar la respuesta y no se usan para entrenar modelos. Los mensajes quedan
                    guardados en CaMaGaRe para auditoría.
                    <?php if ($aceptada): ?>
                        <div class="text-success mt-1"><i class="bi bi-check-circle me-1"></i>Aceptado el <?= $h($fecha($cfg['privacidad_aceptada_at'])) ?>.</div>
                    <?php else: ?>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="acepta_privacidad" value="1" id="awc-privacidad" <?= $puede ? '' : 'disabled' ?>>
                            <label class="form-check-label" for="awc-privacidad">Leí y acepto el aviso de privacidad en nombre de la empresa.</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($puede): ?>
            <div class="col-12 text-end">
                <button type="button" id="awc-guardar" class="btn btn-success btn-sm" onclick="AWC_guardar()"><i class="bi bi-save me-1"></i>Guardar</button>
            </div>
            <?php endif; ?>
        </form>
    </div>

    <!-- Usuarios -->
    <div class="tab-pane fade" id="awc-usuarios">
        <div class="table-responsive">
            <table class="table table-sm align-middle small">
                <thead><tr><th>Usuario</th><th>Correo</th><th>Celular vinculado</th><th style="width:120px" class="text-center">Habilitado</th></tr></thead>
                <tbody>
                <?php foreach ($datos['usuarios'] as $u):
                    $hab = in_array($u['habilitado'], [true, 't', 'true', 1, '1'], true); ?>
                    <tr>
                        <td><?= $h($u['nombre']) ?></td>
                        <td class="text-muted"><?= $h($u['mail']) ?></td>
                        <td><?= $u['verificado_at'] ? '<i class="bi bi-check-circle text-success me-1"></i>+' . $h($u['telefono']) : '<span class="text-muted">Sin vincular</span>' ?></td>
                        <td class="text-center">
                            <div class="form-check form-switch d-inline-block">
                                <input class="form-check-input" type="checkbox" <?= $hab ? 'checked' : '' ?> <?= $puede ? '' : 'disabled' ?>
                                       onchange="AWC_usuario(this, <?= (int) $u['id'] ?>)">
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$datos['usuarios']): ?><tr><td colspan="4" class="text-muted">No hay usuarios asignados a esta empresa.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="form-text small">El asistente usa los permisos de cada usuario: solo verá lo que ya puede ver en el sistema.</div>
    </div>

    <!-- Consumo -->
    <div class="tab-pane fade" id="awc-consumo">
        <div class="row g-3">
            <div class="col-lg-5">
                <h6 class="small fw-bold text-uppercase text-muted" style="font-size:.7rem;">Este mes por usuario</h6>
                <table class="table table-sm small">
                    <thead><tr><th>Usuario</th><th class="text-end">Mensajes</th><th class="text-end">Créditos</th></tr></thead>
                    <tbody>
                    <?php foreach ($datos['consumo'] as $c): ?>
                        <tr><td><?= $h($c['nombre']) ?></td><td class="text-end"><?= (int) $c['turnos'] ?></td><td class="text-end"><?= (int) $c['creditos'] ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$datos['consumo']): ?><tr><td colspan="3" class="text-muted">Sin uso este mes.</td></tr><?php endif; ?>
                    </tbody>
                </table>
                <h6 class="small fw-bold text-uppercase text-muted mt-3" style="font-size:.7rem;">Créditos asignados</h6>
                <table class="table table-sm small">
                    <thead><tr><th>Fecha</th><th>Tipo</th><th class="text-end">Créditos</th><th>Vence</th></tr></thead>
                    <tbody>
                    <?php foreach (array_filter($datos['movimientos'], fn($m) => in_array($m['tipo'], ['plan', 'paquete', 'ajuste'], true)) as $m): ?>
                        <tr><td><?= $h($fecha($m['created_at'])) ?></td><td><?= $h(ucfirst($m['tipo'])) ?></td><td class="text-end"><?= (int) $m['creditos'] ?></td><td><?= $h($m['vence_periodo']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="col-lg-7">
                <h6 class="small fw-bold text-uppercase text-muted" style="font-size:.7rem;">Últimos mensajes atendidos</h6>
                <table class="table table-sm small">
                    <thead><tr><th>Fecha</th><th>Usuario</th><th>Consulta</th><th class="text-end">Créditos</th><th>Resultado</th></tr></thead>
                    <tbody>
                    <?php
                    $res = ['respondido' => 'Respondido', 'sin_creditos' => 'Sin créditos', 'error' => 'Error', 'rechazado' => 'No atendido', 'en_curso' => 'En curso'];
                    $herr = ['buscar_cliente' => 'Clientes', 'buscar_producto' => 'Productos', 'saldo_cliente' => 'Saldos', 'resumen_ventas' => 'Ventas', 'generar_reporte' => 'Reporte'];
                    foreach ($datos['acciones'] as $a):
                        $hs = array_filter(explode(',', (string) $a['herramientas']));
                        $hs = $hs ? implode(', ', array_map(fn($x) => $herr[$x] ?? $x, $hs)) : 'Conversación'; ?>
                        <tr><td class="text-nowrap"><?= $h($fecha($a['created_at'])) ?></td><td><?= $h($a['usuario']) ?></td><td><?= $h($hs) ?></td>
                            <td class="text-end"><?= (int) $a['creditos'] ?></td><td><?= $h($res[$a['resultado']] ?? $a['resultado']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$datos['acciones']): ?><tr><td colspan="5" class="text-muted">Todavía no hay mensajes.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Probar: conversación con el asistente desde el sistema, sin WhatsApp -->
    <div class="tab-pane fade" id="awc-probar">
        <div class="alert alert-warning bg-warning bg-opacity-10 border-warning border-opacity-25 py-2 px-3 small">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Escribe como lo harías por WhatsApp. Responde con <strong>tus</strong> permisos y usa la IA real, así que
            <strong>consume créditos</strong> igual que por WhatsApp. Los reportes no se generan aquí: el asistente solo
            te dice qué archivo enviaría (sin costo). Para probar, debes estar habilitado en la pestaña Usuarios.
        </div>
        <?php if ($modo === 'apagado'): ?>
            <div class="text-muted small">El asistente está apagado en esta empresa.</div>
        <?php else: ?>
            <div id="awc-chat" class="border rounded-3 p-2 mb-2 bg-light" style="height:360px;overflow-y:auto;font-size:.85rem;"></div>
            <form id="awc-form-probar" class="d-flex gap-2" autocomplete="off">
                <input type="text" class="form-control form-control-sm" id="awc-probar-texto" maxlength="1000" placeholder="Ej.: ¿cuánto me debe Juan Pérez?">
                <button type="submit" class="btn btn-sm btn-success text-nowrap" id="awc-probar-enviar"><i class="bi bi-send me-1"></i>Enviar</button>
                <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="awc-probar-limpiar" title="Empezar una conversación nueva"><i class="bi bi-arrow-counterclockwise"></i></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>window.AWC_URL = <?= json_encode($urlModulo) ?>;</script>
<script src="<?= $base ?>/js/modulos/asistente_whatsapp_config.js?v=<?= asset_ver('/js/modulos/asistente_whatsapp_config.js') ?>"></script>
