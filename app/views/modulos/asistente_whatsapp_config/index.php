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
// Ícono (?) con la explicación del campo (tooltip; se activa en public/js/modulos/asistente_whatsapp_config.js).
$ayuda = fn(string $t) => ' <span tabindex="0" class="text-primary awc-ayuda" style="cursor:help" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-custom-class="awc-tooltip" title="'
    . $h($t) . '"><i class="bi bi-question-circle-fill"></i></span>';
?>
<style>.awc-tooltip .tooltip-inner{max-width:380px;text-align:left;}</style>
<?php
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
    clientes y el resumen de ventas, pedir reportes en Excel o PDF (ventas, compras, cuentas por cobrar y por pagar),
    emitir facturas, pedidos y proformas con confirmación (si se habilitan abajo), enviar fotos de un pedido escrito o notas de voz
    y recibir reportes programados (módulo <em>Automatizaciones</em> → <em>Asistente WhatsApp</em>),
    <strong>con sus mismos permisos</strong> del sistema. Cada usuario vincula su
    celular en <strong>Mi perfil → WhatsApp</strong>.
</div>

<?php if ($modo !== 'apagado' && (int) ($datos['habilitados'] ?? 0) === 0): ?>
<div class="alert alert-warning py-2 px-3 small">
    <i class="bi bi-exclamation-triangle me-1"></i>
    <strong>El asistente está activo, pero ningún usuario está habilitado</strong>, así que nadie puede usarlo todavía.
    En la pestaña <strong>Usuarios</strong> active el interruptor <em>Habilitado</em> de cada usuario que lo usará; luego cada uno
    vincula su celular en <strong>Mi perfil</strong>.
</div>
<?php endif; ?>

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
                <label class="form-label small fw-bold d-block">Modo<?= $ayuda('Cómo funciona el asistente en esta empresa. APAGADO: nadie puede usarlo. COMPARTIDO: los usuarios escriben al número de WhatsApp de CaMaGaRe y responde la inteligencia artificial de CaMaGaRe; la empresa usa los créditos del plan que le asigna CaMaGaRe (solo CaMaGaRe lo activa o lo cambia). PROPIO: los usuarios escriben al número de WhatsApp de la propia empresa (Configuración de WhatsApp) y responde la IA con la clave de Anthropic de la empresa (IA Soporte → Configuración); el costo lo paga la empresa a Meta y Anthropic, sin créditos de CaMaGaRe.') ?></label>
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
                <label class="form-label small fw-bold d-block">Créditos de este mes<?= $ayuda('Lo que le queda a la empresa para usar el asistente este mes. Cada acción descuenta créditos: consultar datos 1; reporte, foto o nota de voz 2; documento emitido 3; enviar el documento por correo 1. Saludar o conversar no descuenta. Los del plan se renuevan el 1.º de cada mes y no se acumulan. «Sin límite» = modo propio sin tope.') ?></label>
                <?php if ($saldo['controlado']): ?>
                    <div class="form-control form-control-sm bg-light">
                        <strong><?= (int) $saldo['saldo'] ?></strong> disponibles de <?= (int) $saldo['total'] ?> (<?= (int) $saldo['usado_pct'] ?>% usado)
                    </div>
                <?php else: ?>
                    <div class="form-control form-control-sm bg-light">Sin límite</div>
                <?php endif; ?>
                <div class="form-text small">Consulta de datos: 1 crédito · reporte, foto o nota de voz: 2 · documento emitido: 3. Conversar no consume.</div>
            </div>
            <?php if ($modo !== 'compartido'): ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Límite de créditos por mes (modo propio)<?= $ayuda('Solo en modo propio: un tope mensual que la empresa se pone para controlar su gasto en la IA. Al llegar, el asistente deja de atender hasta el mes siguiente. Vacío = sin límite.') ?></label>
                <input type="number" min="0" name="limite_creditos_propio" class="form-control form-control-sm" value="<?= $h($cfg['limite_creditos_propio'] ?? '') ?>" placeholder="Vacío = sin límite" <?= $puede ? '' : 'disabled' ?>>
            </div>
            <?php endif; ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Atiende desde<?= $ayuda('Hora desde la que el asistente responde. Fuera del horario contesta que no está atendiendo y no consume créditos. Puede cruzar la medianoche (ej.: 22:00 a 06:00). Vacías las dos = todo el día.') ?></label>
                <input type="time" name="hora_desde" class="form-control form-control-sm" value="<?= $h(substr((string) ($cfg['hora_desde'] ?? ''), 0, 5)) ?>" <?= $puede ? '' : 'disabled' ?>>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold d-block">Hasta<?= $ayuda('Hora hasta la que el asistente responde. Vacías las dos = todo el día.') ?></label>
                <input type="time" name="hora_hasta" class="form-control form-control-sm" value="<?= $h(substr((string) ($cfg['hora_hasta'] ?? ''), 0, 5)) ?>" <?= $puede ? '' : 'disabled' ?>>
                <div class="form-text small">Vacías = todo el día.</div>
            </div>
            <?php if (!empty($datos['fase3'])):
                $esSi = fn($v) => in_array($v, [true, 't', 'true', 1, '1'], true);
                $docs = ['factura' => 'Facturas', 'pedido' => 'Pedidos', 'proforma' => 'Proformas'];
                if (!empty($datos['cobros'])) {
                    $docs['cobro'] = 'Cobros';
                }
                $colDoc = count($docs) > 3 ? 'col-md-3' : 'col-md-4'; ?>
            <div class="col-12">
                <div class="border rounded-3 p-2">
                    <div class="small fw-bold mb-1"><i class="bi bi-file-earmark-plus me-1"></i>Documentos por WhatsApp<?= $ayuda('Permite que los usuarios pidan facturas, pedidos o proformas, y registren cobros de facturas, por WhatsApp. El asistente muestra una propuesta (cliente, productos, IVA y total, o las facturas que se cobran) y el documento se crea solo cuando el usuario responde SÍ (escrito). Si no activa nada aquí, el asistente solo consulta y envía reportes.') ?></div>
                    <div class="small text-muted mb-2">
                        El asistente arma una propuesta (cliente, productos, precios e IVA reales) y el documento se emite
                        solo cuando el usuario responde <strong>SÍ</strong>. Cada usuario necesita además el permiso
                        <em>Crear</em> del módulo. Las facturas se guardan en <em>borrador</em> y el asistente pregunta si se
                        envían al SRI (un segundo <strong>SÍ</strong>). Los cobros crean un Ingreso.
                    </div>
                    <div class="row g-2 align-items-end">
                        <?php foreach ($docs as $tipo => $etq): ?>
                        <div class="<?= $colDoc ?>">
                            <div class="form-check form-switch mb-1">
                                <input class="form-check-input" type="checkbox" name="permite_<?= $tipo ?>" value="1" id="awc-permite-<?= $tipo ?>"
                                       <?= $esSi($cfg["permite_{$tipo}"] ?? false) ? 'checked' : '' ?> <?= $puede ? '' : 'disabled' ?>>
                                <label class="form-check-label small" for="awc-permite-<?= $tipo ?>">Permitir <?= mb_strtolower($etq) ?></label><?= $ayuda(['factura' => 'Activa las facturas por WhatsApp con la serie elegida debajo. Con el primer SÍ la factura se guarda en borrador; luego el asistente pregunta si la envía al SRI y, con un segundo SÍ, la envía y le manda el PDF autorizado. Si responde NO, queda en borrador para enviarla desde Facturas de Venta.', 'pedido' => 'Activa la creación de pedidos por WhatsApp con la serie elegida debajo.', 'proforma' => 'Activa la creación de proformas (cotizaciones) por WhatsApp con la serie elegida debajo.', 'cobro' => 'Permite registrar cobros de facturas de venta por WhatsApp (p. ej. «Juan pagó $50 en efectivo de la factura 123»). Se crea un Ingreso con la serie elegida debajo, que debe tener configurado el secuencial de Ingresos. Cada usuario necesita el permiso Crear de Ingresos.'][$tipo]) ?>
                            </div>
                            <select name="id_punto_<?= $tipo ?>" class="form-select form-select-sm" title="Serie (punto de emisión)" <?= $puede ? '' : 'disabled' ?>>
                                <option value="">— Serie —</option>
                                <?php foreach ($datos['puntos'] as $pt): ?>
                                    <option value="<?= (int) $pt['id'] ?>" <?= (int) ($cfg["id_punto_{$tipo}"] ?? 0) === (int) $pt['id'] ? 'selected' : '' ?>>
                                        <?= $h($pt['establecimiento'] . '-' . $pt['punto'] . ' · ' . $pt['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold d-block mb-1">Forma de pago de las facturas<?= $ayuda('Forma de pago del SRI que llevan las facturas emitidas por WhatsApp (por ejemplo 01 = sin utilización del sistema financiero, 20 = otros con utilización del sistema financiero).') ?></label>
                            <select name="forma_pago_factura" class="form-select form-select-sm" <?= $puede ? '' : 'disabled' ?>>
                                <?php foreach ($datos['formas_pago'] as $cod => $nom): ?>
                                    <option value="<?= $h($cod) ?>" <?= (string) ($cfg['forma_pago_factura'] ?? '01') === (string) $cod ? 'selected' : '' ?>><?= $h($cod . ' - ' . $nom) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold d-block mb-1">Monto máximo por factura<?= $ayuda('Control de seguridad: si el total de una factura pedida por WhatsApp supera este valor, se guarda en BORRADOR y el asistente ni siquiera ofrece enviarla al SRI; alguien debe revisarla en Facturas de Venta. Vacío = sin límite.') ?></label>
                            <input type="number" step="0.01" min="0" name="monto_maximo_documento" class="form-control form-control-sm"
                                   value="<?= $h($cfg['monto_maximo_documento'] ?? '') ?>" placeholder="Vacío = sin límite" <?= $puede ? '' : 'disabled' ?>>
                        </div>
                    </div>
                    <div class="form-text small">Una factura que supere el monto máximo se guarda en <em>borrador</em> y solo se puede enviar al SRI desde el sistema.</div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!empty($datos['fase4']) && $modo !== 'apagado'): ?>
            <div class="col-12">
                <div class="border rounded-3 p-2">
                    <div class="small fw-bold mb-1"><i class="bi bi-mic me-1"></i>Notas de voz<?= $ayuda('Permite que los usuarios manden audios en lugar de escribir; el asistente los transcribe y responde igual (2 créditos cada uno). En modo compartido las activa CaMaGaRe; en modo propio se necesita una clave de OpenAI de la empresa. Un documento nunca se confirma por voz.') ?></div>
                    <?php if ($modo === 'compartido'): ?>
                        <div class="small"><?= !empty($datos['voz_compartida'])
                            ? '<i class="bi bi-check-circle text-success me-1"></i>Activas: el asistente escucha las notas de voz (2 créditos cada una).'
                            : '<i class="bi bi-dash-circle text-muted me-1"></i>Todavía no están activas en el asistente de CaMaGaRe.' ?></div>
                    <?php else: ?>
                        <div class="small text-muted mb-2">Para que el asistente escuche notas de voz, ponga una clave de OpenAI de la empresa (se transcriben con <?= $h(\App\Services\modulos\AsistenteVozService::MODELO) ?>, unos US$ 0,003 por minuto, que cobra OpenAI a la empresa). Sin clave, el asistente pide escribir.</div>
                        <div class="row g-2 align-items-center">
                            <div class="col-md-6">
                                <input type="password" name="voz_api_key" class="form-control form-control-sm" autocomplete="new-password" <?= $puede ? '' : 'disabled' ?>
                                       placeholder="<?= ($cfg['pista_voz'] ?? '') !== '' ? 'Guardada (' . $h($cfg['pista_voz']) . '). Vacío = conservar' : 'sk-…' ?>">
                            </div>
                            <?php if (($cfg['pista_voz'] ?? '') !== ''): ?>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="voz_quitar" value="1" id="awc-voz-quitar" <?= $puede ? '' : 'disabled' ?>>
                                    <label class="form-check-label small" for="awc-voz-quitar">Quitar la clave (desactivar notas de voz)</label>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <div class="col-12">
                <div class="border rounded-3 p-2 small bg-light">
                    <strong><i class="bi bi-shield-lock me-1"></i>Aviso de privacidad.</strong><?= $ayuda('Obligatorio para activar el asistente. Lo acepta una sola vez un administrador en nombre de la empresa y queda registrado quién y cuándo.') ?>
                    Para responder, el asistente envía a un proveedor de inteligencia artificial (Anthropic) el mensaje del
                    usuario y los datos que consulta (por ejemplo, el nombre y saldo de un cliente o el stock de un producto);
                    las notas de voz se transcriben con OpenAI.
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
                <thead><tr><th>Usuario</th><th>Correo</th><th>Celular vinculado<?= $ayuda('El celular que el usuario vinculó desde Mi perfil → WhatsApp. Solo los celulares vinculados pueden escribirle al asistente.') ?></th><th style="width:120px" class="text-center">Habilitado<?= $ayuda('Active el interruptor para que el usuario pueda usar el asistente en esta empresa (se guarda al instante). Luego el usuario vincula su celular en Mi perfil. Lo que puede consultar o emitir depende de sus permisos en el sistema.') ?></th></tr></thead>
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
        <?php if (!empty($datos['fase4']) && $modo === 'compartido'):
            $solicitudes = $datos['solicitudes'];
            $pendiente = array_values(array_filter($solicitudes, fn($x) => $x['estado'] === 'pendiente'))[0] ?? null;
            $esAdmin = $puede && (int) ($_SESSION['nivel'] ?? 0) >= 2;
            $estados = ['pendiente' => ['Pendiente', 'warning'], 'acreditada' => ['Acreditada', 'success'], 'rechazada' => ['Rechazada', 'danger'], 'cancelada' => ['Cancelada', 'secondary']]; ?>
        <div class="border rounded-3 p-2 mb-3">
            <div class="small fw-bold mb-1"><i class="bi bi-bag-plus me-1"></i>Paquetes de créditos extra<?= $ayuda('Créditos adicionales al plan del mes. Se piden aquí a CaMaGaRe, el pago se coordina con CaMaGaRe fuera del sistema y, cuando lo confirma, se suman al saldo. Vencen al cerrar el mes siguiente. Solo una solicitud pendiente a la vez.') ?></div>
            <div class="small text-muted mb-2">Si los créditos del mes no alcanzan, pida un paquete a CaMaGaRe. Se suman cuando CaMaGaRe confirma el pago y vencen al cerrar el mes siguiente. El pago se coordina con CaMaGaRe (no se cobra desde aquí).</div>
            <?php if ($pendiente): ?>
                <div class="alert alert-warning py-1 px-2 small mb-2">
                    Solicitud de <strong><?= (int) $pendiente['creditos'] ?> créditos</strong> enviada el <?= $h($fecha($pendiente['created_at'])) ?>, pendiente de CaMaGaRe.
                    <?php if ($esAdmin): ?><button type="button" class="btn btn-link btn-sm p-0 ms-2" onclick="AWC_cancelarSolicitud(<?= (int) $pendiente['id'] ?>)">Cancelar</button><?php endif; ?>
                </div>
            <?php elseif (!$datos['paquetes']): ?>
                <div class="small text-muted">CaMaGaRe todavía no ofrece paquetes. Comuníquese con soporte.</div>
            <?php elseif ($esAdmin): ?>
                <form id="awc-form-paquete" class="d-flex flex-wrap gap-2 align-items-start" onsubmit="return false">
                    <select name="creditos" class="form-select form-select-sm" style="width:220px">
                        <?php foreach ($datos['paquetes'] as $pq): ?>
                            <option value="<?= (int) $pq['creditos'] ?>"><?= (int) $pq['creditos'] ?> créditos<?= $pq['precio'] !== null ? ' · $' . number_format((float) $pq['precio'], 2, ',', '.') : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="nota" maxlength="300" class="form-control form-control-sm" style="width:320px" placeholder="Nota para CaMaGaRe (opcional)">
                    <button type="button" id="awc-solicitar" class="btn btn-success btn-sm" onclick="AWC_solicitarPaquete()"><i class="bi bi-send me-1"></i>Solicitar</button>
                </form>
            <?php else: ?>
                <div class="small text-muted">Solo un administrador de la empresa puede solicitar paquetes.</div>
            <?php endif; ?>
            <?php if ($solicitudes): ?>
            <table class="table table-sm small mt-2 mb-0">
                <thead><tr><th>Fecha</th><th>Solicitó</th><th class="text-end">Créditos</th><th>Estado</th><th>Respuesta</th></tr></thead>
                <tbody>
                <?php foreach ($solicitudes as $x): [$et, $co] = $estados[$x['estado']] ?? [$x['estado'], 'secondary']; ?>
                    <tr data-anulado="0"><td class="text-nowrap"><?= $h($fecha($x['created_at'])) ?></td><td><?= $h($x['solicitante']) ?></td>
                        <td class="text-end"><?= (int) $x['creditos'] ?></td>
                        <td><span class="badge bg-<?= $co ?> bg-opacity-10 text-<?= $co ?> border border-<?= $co ?> border-opacity-25"><?= $h($et) ?></span></td>
                        <td><?= $h($x['respuesta']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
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
                    $herr = ['buscar_cliente' => 'Clientes', 'buscar_producto' => 'Productos', 'saldo_cliente' => 'Saldos', 'resumen_ventas' => 'Ventas', 'generar_reporte' => 'Reporte', 'preparar_documento' => 'Propuesta', 'enviar_documento_cliente' => 'Propuesta de correo', 'emitir_factura' => 'Factura', 'emitir_pedido' => 'Pedido', 'emitir_proforma' => 'Proforma', 'enviar_sri' => 'Envío al SRI', 'preparar_cobro' => 'Propuesta de cobro', 'emitir_cobro' => 'Cobro', 'enviar_correo' => 'Correo al cliente', 'leer_foto' => 'Foto', 'nota_voz' => 'Nota de voz', 'reporte_programado' => 'Reporte programado'];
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
