<?php
/**
 * Asistente por WhatsApp — configuración de CaMaGaRe (/config/asistente-whatsapp, solo nivel 3).
 * Pestañas: Número central · IA de CaMaGaRe · Planes · Empresas · Consumo y costos.
 * Los secretos nunca se muestran: un campo vacío conserva el valor guardado.
 *
 * @var bool   $disponible
 * @var array  $global
 * @var array  $planes
 * @var array  $consumo
 * @var array  $solicitudes  fase 4: solicitudes de paquetes pendientes
 * @var array  $modelos
 * @var string $webhookUrl
 */

$base = rtrim(BASE_URL, '/');
$url  = $base . '/config/asistente-whatsapp';
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// Ícono (?) con la explicación del campo (tooltip; se activa en public/js/config/asistente_whatsapp.js).
$ayuda = fn(string $t) => ' <span tabindex="0" class="text-primary aw-ayuda" style="cursor:help" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-custom-class="aw-tooltip" title="'
    . $h($t) . '"><i class="bi bi-question-circle-fill"></i></span>';
$usd = fn($v) => '$' . number_format((float) $v, 2, ',', '.');
?>

<div class="container-fluid px-3 px-lg-4 py-3" style="max-width: 1150px;">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="mb-0 fw-bold">
            <i class="bi bi-whatsapp me-1 text-success"></i> Asistente WhatsApp (CaMaGaRe)
        </h5>
        <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Volver
        </a>
    </div>

<?php if (!$disponible): ?>
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1"></i>
        Falta aplicar en la base el SQL <code>database/2026-12-16_asistente_whatsapp_fase1.sql</code>.
    </div>
</div>
<?php return; endif; ?>

    <div class="alert alert-info bg-info bg-opacity-10 border-info border-opacity-25 py-2 px-3 small">
        <i class="bi bi-info-circle me-1"></i>
        El <strong>modo compartido</strong> usa este número y esta IA para las empresas que no tienen los suyos,
        con un plan de créditos por mes. Las empresas con <strong>modo propio</strong> usan su número
        (Configuración de WhatsApp) y su IA (IA Soporte) y no consumen nada de aquí.
    </div>

    <ul class="nav nav-tabs small" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#aw-numero" type="button"><i class="bi bi-telephone me-1"></i>Número central</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#aw-ia" type="button"><i class="bi bi-robot me-1"></i>IA de CaMaGaRe</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#aw-planes" type="button"><i class="bi bi-box me-1"></i>Planes</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#aw-empresas" type="button" id="aw-tab-empresas"><i class="bi bi-buildings me-1"></i>Empresas<?php if (!empty($solicitudes)): ?> <span class="badge rounded-pill bg-danger" title="Solicitudes de paquetes por atender"><?= count($solicitudes) ?></span><?php endif; ?></button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#aw-consumo" type="button"><i class="bi bi-graph-up me-1"></i>Consumo y costos</button></li>
    </ul>

    <style>.aw-tooltip .tooltip-inner{max-width:360px;text-align:left;}</style>
    <div class="tab-content card border-0 border-start border-end border-bottom shadow-sm rounded-bottom-3 bg-white p-3">

        <!-- Número central -->
        <div class="tab-pane fade show active" id="aw-numero">
            <form id="aw-form-config" class="row g-3" autocomplete="off">
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">Número visible<?= $ayuda('El número de WhatsApp del asistente, con 593 y sin + ni espacios (ej.: 593991234567). Es el que ven los usuarios en Mi perfil para escribirle y enviarle el código VINCULAR. Puede ser el mismo número de la empresa que administra el sistema.') ?></label>
                    <input type="text" name="numero_visible" class="form-control form-control-sm" value="<?= $h($global['numero_visible']) ?>" placeholder="593991234567">
                    <div class="form-text small">Con código de país. Es el que ven los usuarios en Mi perfil.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">Phone Number ID<?= $ayuda('En Meta for Developers → tu app → WhatsApp → Configuración de API, campo «Identificador del número de teléfono». Si usa el mismo número de la empresa, es el mismo que está en su Configuración de WhatsApp. Con él el sistema reconoce los mensajes que van al asistente.') ?></label>
                    <input type="text" name="phone_number_id" class="form-control form-control-sm" value="<?= $h($global['phone_number_id']) ?>">
                    <?php if (!empty($global['empresa_mismo_numero'])): ?>
                        <div class="form-text small text-primary"><i class="bi bi-people me-1"></i>Número compartido con <strong><?= $h($global['empresa_mismo_numero']) ?></strong>: los usuarios vinculados van al asistente y los clientes, a su Chat de WhatsApp.</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">WABA ID<?= $ayuda('En Meta for Developers → WhatsApp → Configuración de API, campo «Identificador de la cuenta de WhatsApp Business». Es el mismo de la Configuración de WhatsApp si el número está en esa cuenta.') ?></label>
                    <input type="text" name="waba_id" class="form-control form-control-sm" value="<?= $h($global['waba_id']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Token de acceso permanente<?= $ayuda('En Meta Business → Configuración del negocio → Usuarios del sistema → Generar identificador, con los permisos whatsapp_business_messaging y whatsapp_business_management. NO use el token temporal de 24 horas. Es el mismo «Identificador de acceso» de la Configuración de WhatsApp (allí está cifrado y no se puede copiar: cópielo de Meta). Se guarda cifrado; vacío = conservar el guardado.') ?></label>
                    <input type="password" name="access_token" class="form-control form-control-sm" autocomplete="new-password"
                           placeholder="<?= $global['pista_token'] !== '' ? 'Guardado (' . $h($global['pista_token']) . '). Vacío = conservar' : 'Pegue el token del usuario del sistema' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Clave secreta de la app<?= $ayuda('En Meta for Developers → tu app → Configuración de la app → Básica → «Clave secreta de la app» (botón Mostrar). Con ella se comprueba que cada mensaje viene de Meta: sin ella el número central rechaza todo. Si es la misma app de la Configuración de WhatsApp, es la misma clave.') ?></label>
                    <input type="password" name="app_secret" class="form-control form-control-sm" autocomplete="new-password"
                           placeholder="<?= $global['pista_secreto'] !== '' ? 'Guardada (' . $h($global['pista_secreto']) . '). Vacío = conservar' : 'Obligatoria: sin ella se rechaza todo mensaje' ?>">
                    <?php if ($global['pista_secreto'] === ''): ?>
                        <div class="form-text small text-danger">Sin la clave secreta, el número central no recibe mensajes.</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">URL del webhook<?= $ayuda('Es la misma URL de la Configuración de WhatsApp. Si el número está en la misma app de Meta no hay que hacer nada; si es otra app, péguela en Meta → WhatsApp → Configuración → Webhook y suscriba el campo «messages».') ?></label>
                    <input type="text" class="form-control form-control-sm" value="<?= $h($webhookUrl) ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Token de verificación del webhook<?= $ayuda('Una palabra secreta que usted inventa. Se escribe igual aquí y en Meta, en el campo «Identificador de verificación» al configurar el webhook. Puede ser el mismo de la Configuración de WhatsApp.') ?></label>
                    <input type="text" name="webhook_verify_token" class="form-control form-control-sm" value="<?= $h($global['webhook_verify_token']) ?>" placeholder="Invente uno y péguelo también en Meta">
                </div>
                <?php if (!empty($global['fase4'])): ?>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Plantilla para reportes programados<?= $ayuda('Nombre exacto de una plantilla aprobada por Meta (minúsculas, números y _), categoría utilidad, con encabezado de tipo DOCUMENTO y tres variables en el cuerpo: {{1}} reporte, {{2}} período, {{3}} empresa. Se usa para enviar los reportes de Automatizaciones a usuarios que no le escribieron al asistente en las últimas 24 horas. Vacío = esos reportes no se envían.') ?></label>
                    <input type="text" name="plantilla_reporte" class="form-control form-control-sm" value="<?= $h($global['plantilla_reporte']) ?>" placeholder="nombre_de_la_plantilla">
                    <div class="form-text small">Aprobada en Meta para este número: encabezado <strong>Documento</strong> y cuerpo con {{1}} reporte, {{2}} período, {{3}} empresa. Se usa cuando el usuario no escribió en las últimas 24 h.</div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold d-block">Idioma<?= $ayuda('El código de idioma con que se aprobó la plantilla en Meta, por ejemplo es, es_EC o es_MX. Debe coincidir exactamente.') ?></label>
                    <input type="text" name="plantilla_reporte_idioma" class="form-control form-control-sm" value="<?= $h($global['plantilla_reporte_idioma']) ?>" placeholder="es">
                </div>
                <?php endif; ?>
                <input type="hidden" name="ia_modelo" value="<?= $h($global['ia_modelo']) ?>">
                <input type="hidden" name="tope_usd_mes" value="<?= $h($global['tope_usd_mes']) ?>">
                <input type="hidden" name="pausado" value="<?= $global['pausado'] ? '1' : '0' ?>">
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-success btn-sm" onclick="AW_guardarConfig('aw-form-config')"><i class="bi bi-save me-1"></i>Guardar</button>
                </div>
            </form>
        </div>

        <!-- IA -->
        <div class="tab-pane fade" id="aw-ia">
            <form id="aw-form-ia" class="row g-3" autocomplete="off">
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Clave de Anthropic<?= $ayuda('La clave de la API de Anthropic (console.anthropic.com → API Keys), empieza con sk-ant-. Es la inteligencia artificial que responde en el modo compartido; el costo lo paga CaMaGaRe. Se guarda cifrada; vacío = conservar.') ?></label>
                    <input type="password" name="ia_api_key" class="form-control form-control-sm" autocomplete="new-password"
                           placeholder="<?= $global['pista_api_key'] !== '' ? 'Guardada (' . $h($global['pista_api_key']) . '). Vacío = conservar' : 'sk-ant-…' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Modelo<?= $ayuda('Haiku es el más económico y suficiente para consultas y documentos. Sonnet y Opus razonan mejor pero cuestan varias veces más por mensaje.') ?></label>
                    <select name="ia_modelo" class="form-select form-select-sm">
                        <?php foreach ($modelos as $k => $t): ?>
                            <option value="<?= $h($k) ?>" <?= $global['ia_modelo'] === $k ? 'selected' : '' ?>><?= $h($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">Tope de gasto por mes (USD)<?= $ayuda('Cuánto está dispuesto a gastar CaMaGaRe al mes en IA (Anthropic + OpenAI) para todas las empresas del modo compartido. Al llegar, el asistente compartido se pausa hasta el mes siguiente. Al 80 % le aparece un aviso en la barra superior. Sin tope, el modo compartido no arranca.') ?></label>
                    <input type="text" name="tope_usd_mes" class="form-control form-control-sm" value="<?= $h($global['tope_usd_mes']) ?>" placeholder="Sin valor: el modo compartido no arranca">
                    <div class="form-text small">Al llegar, el asistente compartido se pausa para todas las empresas.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">Gastado este mes<?= $ayuda('Costo estimado en dólares de la IA del modo compartido en el mes en curso, sumando todas las empresas.') ?></label>
                    <div class="form-control form-control-sm bg-light"><?= $usd($global['costo_mes']) ?></div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold d-block">Pausa manual<?= $ayuda('Detiene de inmediato el asistente en el modo compartido para todas las empresas, sin borrar nada. Los usuarios reciben un aviso de pausa. Las empresas en modo propio no se afectan.') ?></label>
                    <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="pausado" value="1" id="aw-pausado" <?= $global['pausado'] ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="aw-pausado">Pausar el asistente compartido</label>
                    </div>
                </div>
                <?php if (!empty($global['fase4'])): ?>
                <div class="col-12"><hr class="my-1"><div class="small fw-bold"><i class="bi bi-mic me-1"></i>Notas de voz</div>
                    <div class="form-text small mt-0">Las notas de voz del modo compartido se transcriben con OpenAI (<?= $h(\App\Services\modulos\AsistenteVozService::MODELO) ?>, unos US$ 0,003 por minuto) y cuestan 2 créditos a la empresa.</div></div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Clave de OpenAI<?= $ayuda('La clave de la API de OpenAI (platform.openai.com → API keys), empieza con sk-. Solo se usa para transcribir notas de voz (unos US$ 0,003 por minuto). Se guarda cifrada; vacío = conservar.') ?></label>
                    <input type="password" name="openai_api_key" class="form-control form-control-sm" autocomplete="new-password"
                           placeholder="<?= $global['pista_openai'] !== '' ? 'Guardada (' . $h($global['pista_openai']) . '). Vacío = conservar' : 'sk-…' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold d-block">Estado<?= $ayuda('Si está activo, los usuarios de las empresas en modo compartido pueden enviar notas de voz (2 créditos cada una). Requiere la clave de OpenAI. Apagado, el asistente les pide que escriban.') ?></label>
                    <div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" name="voz_activa" value="1" id="aw-voz" <?= $global['voz_activa'] ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="aw-voz">Atender notas de voz en el modo compartido</label>
                    </div>
                </div>
                <?php endif; ?>
                <input type="hidden" name="numero_visible" value="<?= $h($global['numero_visible']) ?>">
                <input type="hidden" name="phone_number_id" value="<?= $h($global['phone_number_id']) ?>">
                <input type="hidden" name="waba_id" value="<?= $h($global['waba_id']) ?>">
                <input type="hidden" name="webhook_verify_token" value="<?= $h($global['webhook_verify_token']) ?>">
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-success btn-sm" onclick="AW_guardarConfig('aw-form-ia')"><i class="bi bi-save me-1"></i>Guardar</button>
                </div>
            </form>
        </div>

        <!-- Planes -->
        <div class="tab-pane fade" id="aw-planes">
            <div class="table-responsive">
                <table class="table table-sm align-middle small mb-2">
                    <thead><tr><th>Nombre<?= $ayuda('Nombre del plan que verá al asignarlo a una empresa (ej.: Básico, Pro).') ?></th><th class="text-end" style="width:150px">Créditos por mes<?= $ayuda('Créditos que recibe cada mes la empresa con este plan. Se renuevan el 1.º de cada mes y no se acumulan.') ?></th><th style="width:90px">Orden<?= $ayuda('Posición del plan en las listas (menor primero).') ?></th><th style="width:90px">Activo<?= $ayuda('Un plan inactivo no se puede asignar a nuevas empresas. Un plan con empresas no se elimina: desactívelo.') ?></th><th style="width:120px"></th></tr></thead>
                    <tbody>
                    <?php foreach ($planes as $p): $act = in_array($p['activo'], [true, 't', 'true', 1, '1'], true); ?>
                        <tr data-plan="<?= (int) $p['id'] ?>">
                            <td><input class="form-control form-control-sm" name="nombre" value="<?= $h($p['nombre']) ?>"></td>
                            <td><input class="form-control form-control-sm text-end" name="creditos_mes" type="number" min="0" value="<?= (int) $p['creditos_mes'] ?>"></td>
                            <td><input class="form-control form-control-sm" name="orden" type="number" value="<?= (int) $p['orden'] ?>"></td>
                            <td><input class="form-check-input" name="activo" type="checkbox" <?= $act ? 'checked' : '' ?>></td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-outline-success btn-sm" title="Guardar" onclick="AW_guardarPlan(this)"><i class="bi bi-save"></i></button>
                                <button type="button" class="btn btn-outline-danger btn-sm" title="Eliminar" onclick="AW_eliminarPlan(this)"><i class="bi bi-trash"></i></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                        <tr data-plan="0" class="table-light">
                            <td><input class="form-control form-control-sm" name="nombre" placeholder="Nuevo plan"></td>
                            <td><input class="form-control form-control-sm text-end" name="creditos_mes" type="number" min="0" placeholder="0"></td>
                            <td><input class="form-control form-control-sm" name="orden" type="number" value="<?= count($planes) + 1 ?>"></td>
                            <td><input class="form-check-input" name="activo" type="checkbox" checked></td>
                            <td class="text-end"><button type="button" class="btn btn-success btn-sm" onclick="AW_guardarPlan(this)"><i class="bi bi-plus-lg me-1"></i>Agregar</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="form-text small">Consulta de datos: 1 crédito · reporte, foto o nota de voz: 2 · documento emitido: 3 · reporte programado fuera de las 24 h: +2. Conversar no consume. Los créditos del plan se renuevan cada mes y no se acumulan.</div>
            <?php if (!empty($global['fase4'])): ?>
            <hr>
            <div class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label class="form-label small fw-bold d-block">Paquetes que las empresas pueden solicitar<?= $ayuda('Lista de paquetes de créditos extra, separados por coma, en la forma créditos:precio (el precio es solo referencial, el cobro lo hace usted fuera del sistema). Ej.: 50:5, 100:9. Hasta 6 paquetes.') ?></label>
                    <input type="text" id="aw-paquetes" class="form-control form-control-sm" value="<?= $h($global['paquetes_texto']) ?>" placeholder="50:5.00, 100:9.00">
                    <div class="form-text small">Créditos y precio de referencia (opcional), separados por comas. La empresa los pide en su pestaña Consumo; usted los acredita en la pestaña Empresas cuando confirme el pago. Vencen al cerrar el mes siguiente.</div>
                </div>
                <div class="col-md-4 text-end">
                    <button type="button" class="btn btn-success btn-sm" onclick="AW_guardarPaquetes()"><i class="bi bi-save me-1"></i>Guardar paquetes</button>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Empresas -->
        <div class="tab-pane fade" id="aw-empresas">
            <?php if (!empty($solicitudes)): ?>
            <div class="border border-warning rounded-3 p-2 mb-3 bg-warning bg-opacity-10">
                <div class="small fw-bold mb-1"><i class="bi bi-bag-plus me-1"></i>Solicitudes de paquetes por atender</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle small mb-0">
                        <thead><tr><th>Fecha</th><th>Empresa</th><th>Solicitó</th><th class="text-end">Créditos</th><th class="text-end">Precio ref.</th><th>Nota</th><th style="width:150px"></th></tr></thead>
                        <tbody>
                        <?php foreach ($solicitudes as $sol): ?>
                            <tr data-solicitud="<?= (int) $sol['id'] ?>">
                                <td class="text-nowrap"><?= $h(date('d-m-Y H:i:s', strtotime((string) $sol['created_at']))) ?></td>
                                <td><div class="fw-semibold"><?= $h($sol['empresa']) ?></div><div class="text-muted"><?= $h($sol['ruc']) ?></div></td>
                                <td><?= $h($sol['solicitante']) ?><div class="text-muted"><?= $h($sol['mail']) ?></div></td>
                                <td class="text-end fw-bold"><?= (int) $sol['creditos'] ?></td>
                                <td class="text-end"><?= $sol['precio'] !== null ? $usd($sol['precio']) : '—' ?></td>
                                <td><?= $h($sol['nota']) ?></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-success btn-sm" onclick="AW_acreditar(this)"><i class="bi bi-check-lg me-1"></i>Acreditar</button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" title="Rechazar" onclick="AW_rechazar(this)"><i class="bi bi-x-lg"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            <div class="d-flex gap-2 mb-2" style="max-width:440px">
                <input type="text" id="aw-buscar" class="form-control form-control-sm" placeholder="Buscar empresa por nombre o RUC">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="AW_cargarEmpresas(1)"><i class="bi bi-search"></i></button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle small">
                    <thead><tr><th>Empresa</th><th style="width:140px">Modo<?= $ayuda('Apagado: sin asistente. Compartido: usa el número y la IA de CaMaGaRe con los créditos del plan. Propio: la empresa usa su número y su IA (lo activa la empresa en su pantalla; aquí solo se ve).') ?></th><th style="width:160px">Plan<?= $ayuda('Plan de créditos mensuales de la empresa en modo compartido.') ?></th><th class="text-end" style="width:90px">Usuarios<?= $ayuda('Usuarios que la empresa habilitó para usar el asistente.') ?></th><th class="text-end" style="width:120px">Saldo<?= $ayuda('Créditos disponibles este mes (plan + paquetes + cortesías). Con el botón + agrega un paquete o una cortesía.') ?></th><th style="width:150px"></th></tr></thead>
                    <tbody id="aw-empresas-body"><tr><td colspan="6" class="text-muted">Cargando…</td></tr></tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 small">
                <div id="aw-empresas-info" class="text-muted"></div>
                <div class="d-flex align-items-center gap-2">
                    <select id="aw-por-pagina" class="form-select form-select-sm" style="width:auto" title="Empresas por página">
                        <option value="25">25</option><option value="50">50</option><option value="100">100</option>
                    </select>
                    <nav><ul class="pagination pagination-sm mb-0" id="aw-empresas-pag"></ul></nav>
                </div>
            </div>
            <div class="form-text small">El modo <strong>propio</strong> lo activa cada empresa en Configuración → Asistente WhatsApp; aquí se asigna el <strong>compartido</strong> y su plan.</div>
        </div>

        <!-- Consumo -->
        <div class="tab-pane fade" id="aw-consumo">
            <h6 class="small fw-bold text-uppercase text-muted" style="font-size:.7rem;">Este mes</h6>
            <div class="table-responsive">
                <table class="table table-sm small">
                    <thead><tr><th>Empresa</th><th>Modo</th><th class="text-end">Turnos</th><th class="text-end">Créditos</th><th class="text-end">Costo IA (USD)</th></tr></thead>
                    <tbody>
                    <?php if (!$consumo): ?><tr><td colspan="5" class="text-muted">Sin uso este mes.</td></tr><?php endif; ?>
                    <?php foreach ($consumo as $c): ?>
                        <tr><td><?= $h($c['empresa']) ?></td><td><?= $h($c['modo']) ?></td><td class="text-end"><?= (int) $c['turnos'] ?></td>
                            <td class="text-end"><?= (int) $c['creditos'] ?></td><td class="text-end"><?= $c['modo'] === 'compartido' ? $usd($c['costo_usd']) : '—' ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-text small">En modo propio la IA la paga la empresa con su clave: su costo no se muestra aquí.</div>
        </div>
    </div>
</div>

<script>
    window.AW_URL = '<?= $url ?>';
    window.AW_PLANES = <?= json_encode(array_values(array_filter($planes, fn($p) => in_array($p['activo'], [true, 't', 'true', 1, '1'], true))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= $base ?>/js/config/asistente_whatsapp.js?v=<?= asset_ver('/js/config/asistente_whatsapp.js') ?>"></script>
