<?php
/**
 * Configuración del seguimiento a clientes (niveles 2 y 3).
 * @var string $titulo
 * @var string $rutaModulo
 * @var array  $perm
 * @var array  $config
 * @var array  $preguntas
 * @var array  $empresas
 */
use App\Helpers\Seguimiento;

$base = rtrim(BASE_URL, '/');
$urlBase = $base . '/' . $rutaModulo;
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$num = static function (string $k, string $etq, string $ayuda) use ($config, $h): string {
    return '<div class="col-6 col-md-4 col-xl-3"><label class="form-label small mb-1 d-block" for="c-' . $k . '">' . $h($etq) . '</label>'
        . '<input type="number" step="' . (in_array($k, ['umbral_referido', 'porcentaje_comision'], true) ? '0.01' : '1') . '" min="0" class="form-control form-control-sm" id="c-' . $k . '" name="' . $k . '" value="' . $h((float) $config[$k]) . '" required>'
        . '<div class="form-text" style="font-size:.72rem">' . $h($ayuda) . '</div></div>';
};
$area = static fn (string $k, string $etq, int $filas = 3): string => '<div class="col-md-6"><label class="form-label small mb-1 d-block" for="c-' . $k . '">' . $h($etq) . '</label>'
    . '<textarea class="form-control form-control-sm" id="c-' . $k . '" name="' . $k . '" rows="' . $filas . '" maxlength="3000" required>' . $h($config[$k]) . '</textarea></div>';
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-gear"></i> <?= $h($titulo) ?></h5>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $h($urlBase) ?>"><i class="bi bi-arrow-left me-1"></i>Volver a las llamadas</a>
</div>
<form id="seg-config">
    <div class="card border-0 shadow-sm rounded-3 mb-3"><div class="card-header bg-white fw-semibold small">A quién y cuándo llamar</div><div class="card-body"><div class="row g-3">
        <?= $num('dias_bienvenida', 'Primera llamada (días)', 'Desde que se creó la empresa.') ?>
        <?= $num('dias_mes', 'Segunda llamada (días)', 'Desde que se creó la empresa.') ?>
        <?= $num('dias_ciclo', 'Seguimiento periódico (días)', 'Desde el último formulario respondido.') ?>
        <?= $num('dias_inactivo', 'Dejó de usar (días)', 'Sin entrar al sistema.') ?>
        <?= $num('dias_minimo', 'Mínimo entre llamadas (días)', 'Para no molestar al mismo cliente.') ?>
        <?= $num('max_intentos', 'Intentos por ronda', 'Llamadas sin respuesta antes de desistir.') ?>
        <?= $num('cupo_diario', 'Llamadas nuevas por día', 'Tope para las periódicas y de quien dejó de usar.') ?>
        <?= $num('dias_enlace', 'Vigencia del formulario (días)', 'Cuando se envía por WhatsApp o correo.') ?>
        <?= $num('dias_recordatorio', 'Recordatorio (días)', 'Si no responde el formulario.') ?>
        <?= $num('dias_revisar_video', 'Preguntar por el video (días)', 'Después de enviarlo.') ?>
    </div></div></div>
    <div class="card border-0 shadow-sm rounded-3 mb-3"><div class="card-header bg-white fw-semibold small">Comisión por referido</div><div class="card-body"><div class="row g-3">
        <?= $num('umbral_referido', 'Calificación mínima (%)', 'Para ofrecer la comisión.') ?>
        <?= $num('porcentaje_comision', 'Comisión (%)', 'Del primer pago sin IVA. Rige para los referidos nuevos.') ?>
        <?= $num('dias_referido', 'Plazo para contratar (días)', 'Desde que se registra el referido.') ?>
        <?= $num('dias_entre_ofertas', 'Días entre ofertas', 'A la misma persona.') ?>
        <div class="col-md-6"><label class="form-label small mb-1 d-block" for="c-crm">Empresa donde se crea la oportunidad en el CRM</label>
            <select class="form-select form-select-sm" id="c-crm" name="id_empresa_crm"><option value="0">Automática (la que vende el sistema)</option>
                <?php foreach ($empresas as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) $config['id_empresa_crm'] === (int) $e['id'] ? 'selected' : '' ?>><?= $h($e['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="col-12"><label class="form-label small mb-1 d-block" for="c-cond">Condiciones que recibe el cliente ({porcentaje} y {dias} se reemplazan solos)</label>
            <textarea class="form-control form-control-sm" id="c-cond" name="condiciones_referido" rows="7" maxlength="3000" required><?= $h($config['condiciones_referido']) ?></textarea></div>
    </div></div></div>
    <div class="card border-0 shadow-sm rounded-3 mb-3"><div class="card-header bg-white fw-semibold small">Guion del asesor <span class="fw-normal text-muted">— se reemplazan solos: {contacto} {asesor} {empresa} {porcentaje} {dias}</span></div><div class="card-body"><div class="row g-3">
        <?= $area('guion_presentacion', 'Presentación') . $area('guion_modalidad', 'Responder ahora o por enlace') . $area('guion_video', 'Al recomendar un video')
            . $area('guion_referido', 'Al ofrecer la comisión') . $area('guion_cierre', 'Despedida') ?>
    </div></div><div class="card-footer bg-white text-end"><?php if (!empty($perm['actualizar'])): ?><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar configuración</button><?php endif; ?></div></div>
</form>

<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center"><span class="fw-semibold small">Preguntas del formulario</span>
        <?php if (!empty($perm['actualizar'])): ?><button type="button" class="btn btn-sm btn-primary" id="sq-nueva"><i class="bi bi-plus-lg me-1"></i>Nueva</button><?php endif; ?></div>
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th class="ps-3">Orden</th><th>Pregunta</th><th>Tipo</th><th>Cuándo se hace</th><th class="text-center">Obligatoria</th><th>Estado</th></tr></thead>
        <tbody id="sq-tabla">
        <?php foreach ($preguntas as $p):
            $js = ['id' => (int) $p['id'], 'texto' => $p['texto'], 'tipo' => $p['tipo'], 'opciones' => (string) $p['opciones'], 'texto_na' => (string) $p['texto_na'],
                   'etapas' => explode(',', $p['etapas']), 'obligatoria' => (bool) $p['obligatoria'], 'orden' => (int) $p['orden'], 'estado' => $p['estado']]; ?>
            <tr role="button" data-pregunta="<?= $h(json_encode($js, JSON_UNESCAPED_UNICODE)) ?>">
                <td class="ps-3"><?= (int) $p['orden'] ?></td><td><?= $h($p['texto']) ?></td><td class="small"><?= $h(Seguimiento::TIPOS_PREGUNTA[$p['tipo']]) ?></td>
                <td class="small"><?= $h(implode(', ', array_map([Seguimiento::class, 'etapa'], $js['etapas']))) ?></td>
                <td class="text-center"><?= $p['obligatoria'] ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                <td><?= $p['estado'] === 'activo' ? 'Activa' : '<span class="text-muted">Inactiva</span>' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
</div>

<div class="modal fade" id="modalSegPregunta" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content border-0 shadow-lg" id="sq-form">
    <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold"><i class="bi bi-question-circle text-primary me-1"></i>Pregunta</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <input type="hidden" name="id">
        <label class="form-label small mb-1 d-block" for="sq-texto">Pregunta</label><textarea class="form-control form-control-sm mb-2" id="sq-texto" name="texto" rows="2" maxlength="300" required></textarea>
        <label class="form-label small mb-1 d-block" for="sq-tipo">Tipo de respuesta</label>
        <select class="form-select form-select-sm mb-2" id="sq-tipo" name="tipo"><?php foreach (Seguimiento::TIPOS_PREGUNTA as $k => $t): ?><option value="<?= $k ?>"><?= $h($t) ?></option><?php endforeach; ?></select>
        <div class="mb-2 d-none" id="sq-w-opciones"><label class="form-label small mb-1 d-block" for="sq-opciones">Opciones separadas por |</label><input class="form-control form-control-sm" id="sq-opciones" name="opciones" maxlength="500"></div>
        <div class="mb-2 d-none" id="sq-w-na"><label class="form-label small mb-1 d-block" for="sq-na">Opción «no aplica» (vacío = no se muestra)</label><input class="form-control form-control-sm" id="sq-na" name="texto_na" maxlength="80" placeholder="Ej.: No la ha usado"></div>
        <div class="mb-2"><span class="form-label small mb-1 d-block">Cuándo se hace</span>
            <?php foreach (Seguimiento::ETAPAS as $k => $t): ?><label class="form-check form-check-inline small"><input class="form-check-input" type="checkbox" name="etapas[]" value="<?= $k ?>"> <?= $h($t) ?></label><?php endforeach; ?></div>
        <div class="row g-2"><div class="col-4"><label class="form-label small mb-1 d-block" for="sq-orden">Orden</label><input type="number" class="form-control form-control-sm" id="sq-orden" name="orden" min="0" max="9999" value="10"></div>
            <div class="col-4"><label class="form-label small mb-1 d-block" for="sq-estado">Estado</label><select class="form-select form-select-sm" id="sq-estado" name="estado"><option value="activo">Activa</option><option value="inactivo">Inactiva</option></select></div>
            <div class="col-4 d-flex align-items-end"><label class="form-check small"><input class="form-check-input" type="checkbox" name="obligatoria" value="1"> Obligatoria</label></div></div>
    </div>
    <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between"><button type="button" class="btn btn-sm btn-outline-danger" id="sq-eliminar"><i class="bi bi-trash me-1"></i>Eliminar</button>
        <div class="d-flex gap-2 ms-auto"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button></div></div>
</form></div></div>
<script>window.SEG_CONFIG_URL = <?= json_encode($urlBase, JSON_HEX_TAG) ?>; window.SEG_CONFIG_EDITA = <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>;</script>
<script src="<?= $base ?>/js/modulos/seguimiento_clientes_config.js?v=<?= asset_ver('/js/modulos/seguimiento_clientes_config.js') ?>"></script>
