<?php
/**
 * Contenido del modal de configuración (configuracionAjax; niveles 2 y 3). Los modales están en modal_configuracion.php.
 * @var array $perm
 * @var array $config
 * @var array $preguntas
 * @var array $empresas
 * @var array $excluidos
 * @var bool  $sistema   true = la empresa vende el sistema; false = sigue a sus propios clientes
 */
use App\Helpers\Seguimiento;

$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$num = static function (string $k, string $etq, string $ayuda) use ($config, $h): string {
    return '<div class="col-6 col-md-4 col-xl-3"><label class="form-label small mb-1 d-block" for="c-' . $k . '">' . $h($etq) . '</label>'
        . '<input type="number" step="' . (in_array($k, ['umbral_referido', 'porcentaje_comision'], true) ? '0.01' : '1') . '" min="0" class="form-control form-control-sm" id="c-' . $k . '" name="' . $k . '" value="' . $h((float) $config[$k]) . '" required>'
        . '<div class="form-text" style="font-size:.72rem">' . $h($ayuda) . '</div></div>';
};
$area = static fn (string $k, string $etq, int $filas = 3): string => '<div class="col-md-6"><label class="form-label small mb-1 d-block" for="c-' . $k . '">' . $h($etq) . '</label>'
    . '<textarea class="form-control form-control-sm" id="c-' . $k . '" name="' . $k . '" rows="' . $filas . '" maxlength="3000" required>' . $h($config[$k]) . '</textarea></div>';
?>
<ul class="nav nav-tabs mb-3" role="tablist">
    <?php foreach (['llamadas' => 'A quién y cuándo llamar'] + ($sistema ? ['comision' => 'Comisión por referido'] : [])
        + ['guion' => 'Guion del asesor', 'preguntas' => 'Preguntas', 'excluidos' => 'Clientes excluidos'] as $k => $t): ?>
        <li class="nav-item" role="presentation"><button type="button" class="nav-link<?= $k === 'llamadas' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#sc-<?= $k ?>" role="tab"><?= $t ?></button></li>
    <?php endforeach; ?>
</ul>
<form class="tab-content" id="seg-config" novalidate>
    <div class="tab-pane show active" id="sc-llamadas" role="tabpanel"><div class="row g-3 mx-0">
        <?php if ($sistema): ?>
            <div class="col-12 col-md-6"><label class="form-label small mb-1 d-block" for="c-contacto">A quién se llama</label>
                <select class="form-select form-select-sm" id="c-contacto" name="contacto_tipo">
                    <?php foreach (['usuarios' => 'A los usuarios del cliente (el que más usa el sistema)', 'cliente' => 'Al teléfono y correo de la empresa del cliente'] as $k => $t): ?>
                        <option value="<?= $k ?>" <?= $config['contacto_tipo'] === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select><div class="form-text" style="font-size:.72rem">Rige para los seguimientos nuevos.</div></div>
            <div class="w-100 m-0"></div>
        <?php else: ?>
            <div class="col-12"><div class="alert alert-info small py-2 mb-0">Los clientes salen de su módulo <b>Clientes</b> y las fechas, de sus facturas autorizadas. Se llama al teléfono y correo de la ficha del cliente.</div></div>
        <?php endif; ?>
        <?= $num('dias_bienvenida', 'Primera llamada (días)', $sistema ? 'Desde que se creó la empresa.' : 'Desde su primera factura.') ?>
        <?= $sistema ? $num('dias_mes', 'Segunda llamada (días)', 'Desde que se creó la empresa.') : '' ?>
        <?= $num('dias_ciclo', 'Seguimiento periódico (días)', 'Desde el último formulario respondido.') ?>
        <?= $sistema ? $num('dias_inactivo', 'Dejó de usar (días)', 'Sin entrar al sistema.') : $num('dias_inactivo', 'Dejó de comprar (días)', 'Desde su última factura.') ?>
        <?= $num('dias_minimo', 'Mínimo entre llamadas (días)', 'Para no molestar al mismo cliente.') ?>
        <?= $num('max_intentos', 'Intentos por ronda', 'Llamadas sin respuesta antes de desistir.') ?>
        <?= $num('cupo_diario', 'Llamadas nuevas por día', $sistema ? 'Tope para las periódicas y de quien dejó de usar.' : 'Máximo que se agrega solo cada día. Con 0 solo se usa «Nuevo».') ?>
        <?= $num('dias_enlace', 'Vigencia del formulario (días)', 'Cuando se envía por WhatsApp o correo.') ?>
        <?= $num('dias_recordatorio', 'Recordatorio (días)', 'Si no responde el formulario.') ?>
        <?= $sistema ? $num('dias_revisar_video', 'Preguntar por el video (días)', 'Después de enviarlo.') : '' ?>
    </div></div>
    <?php if ($sistema): ?>
    <div class="tab-pane" id="sc-comision" role="tabpanel"><div class="row g-3 mx-0">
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
    </div></div>
    <?php endif; ?>
    <div class="tab-pane" id="sc-guion" role="tabpanel">
        <p class="small text-muted mb-2 px-2">Se reemplazan solos: {contacto} {asesor} <?= $sistema ? '{empresa} {porcentaje} {dias}' : '{negocio}' ?></p><div class="row g-3 mx-0">
        <?= $area('guion_presentacion', 'Presentación') . $area('guion_modalidad', 'Responder ahora o por enlace') . ($sistema ? $area('guion_video', 'Al recomendar un video') . $area('guion_referido', 'Al ofrecer la comisión') : '') . $area('guion_cierre', 'Despedida') ?>
    </div></div>
    <div class="tab-pane" id="sc-preguntas" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-2"><span class="small text-muted">Pulse una pregunta para cambiarla. Se guarda al momento.</span>
            <?php if (!empty($perm['actualizar'])): ?><button type="button" class="btn btn-sm btn-primary" id="sq-nueva"><i class="bi bi-plus-lg me-1"></i>Nueva</button><?php endif; ?></div>
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th class="ps-3">Orden</th><th>Pregunta</th><th>Tipo</th><th>Cuándo se hace</th><th class="text-center">Obligatoria</th><th>Estado</th></tr></thead>
        <tbody id="sq-tabla">
        <?php foreach ($preguntas as $p):
            $js = ['id' => (int) $p['id'], 'texto' => $p['texto'], 'tipo' => $p['tipo'], 'opciones' => (string) $p['opciones'], 'texto_na' => (string) $p['texto_na'],
                   'etapas' => explode(',', $p['etapas']), 'obligatoria' => (bool) $p['obligatoria'], 'orden' => (int) $p['orden'], 'estado' => $p['estado']]; ?>
            <tr role="button" data-pregunta="<?= $h(json_encode($js, JSON_UNESCAPED_UNICODE)) ?>">
                <td class="ps-3"><?= (int) $p['orden'] ?></td><td><?= $h($p['texto']) ?></td><td class="small"><?= $h(Seguimiento::TIPOS_PREGUNTA[$p['tipo']]) ?></td>
                <td class="small"><?= $h(implode(', ', array_map(static fn (string $e): string => Seguimiento::etapa($e, $sistema), $js['etapas']))) ?></td>
                <td class="text-center"><?= $p['obligatoria'] ? '<i class="bi bi-check-lg text-success"></i>' : '' ?></td>
                <td><?= $p['estado'] === 'activo' ? 'Activa' : '<span class="text-muted">Inactiva</span>' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </div>
    <div class="tab-pane" id="sc-excluidos" role="tabpanel">
        <p class="small text-muted mb-2">A estos clientes no se les hace seguimiento. Para excluir a uno, abra su ficha y pulse <b>Excluir cliente</b>.</p>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th class="ps-3">Cliente</th><th><?= $sistema ? 'RUC' : 'Identificación' ?></th><th>Motivo</th><th>Excluido por</th><th>Fecha</th><th></th></tr></thead>
            <tbody id="sx-tabla">
            <?php foreach ($excluidos as $x): ?>
                <tr><td class="ps-3"><?= $h($x['empresa']) ?></td><td><?= $h($x['identificacion']) ?></td><td class="small"><?= $h($x['motivo']) ?></td><td class="small"><?= $h($x['usuario']) ?></td>
                    <td class="small text-nowrap"><?= $h(Seguimiento::fecha($x['created_at'])) ?></td>
                    <td class="text-end"><?php if (!empty($perm['actualizar'])): ?><button type="button" class="btn btn-sm btn-outline-primary" data-incluir="<?= $h($x['ruc']) ?>">Volver a incluir</button><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if ($excluidos === []): ?><tr><td colspan="6" class="text-center text-muted py-4">No hay clientes excluidos.</td></tr><?php endif; ?>
            </tbody></table></div>
    </div>
</form>
