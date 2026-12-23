<?php
/**
 * Asistente IA de Estados Financieros (/config/asistente-ajustes-eeff, solo nivel 3): encendido general,
 * modelo, créditos y límites del Asistente IA de Estados Financieros, y su consumo.
 *
 * @var bool  $disponible
 * @var array $config
 * @var array $consumo
 * @var int   $dias
 * @var array $modelos
 * @var bool  $porEmpresa  SQL de la asignación por empresa aplicado
 * @var array $planes
 * @var float $costoMes    USD gastados este mes con la IA de CaMaGaRe en Estados Financieros
 */

$base = rtrim(BASE_URL, '/');
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$m = fn($v) => number_format((float) $v, 2, ',', '.');
?>
<div class="container-fluid px-3 px-lg-4 py-3" style="max-width: 1100px;">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="mb-0 fw-bold"><i class="bi bi-robot me-1 text-primary"></i> Asistente IA de Estados Financieros</h5>
        <div class="d-flex gap-2">
            <a href="<?= $base ?>/config/normativa-ia" class="btn btn-outline-primary btn-sm"><i class="bi bi-journal-bookmark me-1"></i> Normativa para la IA</a>
            <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Volver</a>
        </div>
    </div>

<?php if (!$disponible): ?>
    <div class="alert alert-warning small">
        <i class="bi bi-exclamation-triangle me-1"></i>
        Falta aplicar en la base el SQL <code>database/2026-12-19_asistente_ajustes_eeff_fase5.sql</code> (después de los de las fases 1, 2 y 3).
    </div>
</div>
<?php return; endif; ?>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-2"><span class="fw-semibold small"><i class="bi bi-sliders me-1"></i>Configuración para todas las empresas</span></div>
                <div class="card-body small">
                    <form id="form-aeg">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="aeg-activo" name="activo" value="1" <?= $config['activo'] ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="aeg-activo">Asistente encendido</label>
                        </div>
                        <div class="mb-2">
                            <label class="form-label d-block mb-1">Mensaje si está apagado</label>
                            <input type="text" class="form-control form-control-sm" name="mensaje_inactivo" maxlength="300" value="<?= $h($config['mensaje_inactivo'] ?? '') ?>"
                                   placeholder="El Asistente IA de Estados Financieros está desactivado temporalmente. Intente más tarde.">
                        </div>
                        <div class="mb-2">
                            <label class="form-label d-block mb-1">Modelo de IA</label>
                            <select class="form-select form-select-sm" name="modelo">
                                <option value="">Por defecto (el más capaz)</option>
                                <?php foreach ($modelos as $k => $etq): ?>
                                    <option value="<?= $h($k) ?>" <?= ($config['modelo'] ?? '') === $k ? 'selected' : '' ?>><?= $h($etq) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Aplica a las empresas que usan la IA de CaMaGaRe y a las que usan su IA propia de Anthropic.</div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <div style="width:150px"><label class="form-label d-block mb-1">Créditos por consulta</label>
                                <input type="number" class="form-control form-control-sm" name="creditos_consulta" min="0" max="20" required value="<?= (int) $config['creditos_consulta'] ?>"></div>
                            <div style="width:160px"><label class="form-label d-block mb-1">Créditos por propuesta</label>
                                <input type="number" class="form-control form-control-sm" name="creditos_propuesta" min="0" max="20" required value="<?= (int) $config['creditos_propuesta'] ?>"></div>
                            <div style="width:170px"><label class="form-label d-block mb-1">Consultas por usuario y día</label>
                                <input type="number" class="form-control form-control-sm" name="max_turnos_dia" min="1" max="500" required value="<?= (int) $config['max_turnos_dia'] ?>"></div>
                            <div style="width:200px"><label class="form-label d-block mb-1">Herramientas por pregunta</label>
                                <input type="number" class="form-control form-control-sm" name="max_vueltas" min="2" max="15" required value="<?= (int) $config['max_vueltas'] ?>"></div>
                        </div>
<?php if ($porEmpresa): ?>
                        <div class="mt-2" style="max-width:330px"><label class="form-label d-block mb-1">Tope de gasto por mes en Estados Financieros (USD)</label>
                            <input type="text" inputmode="decimal" class="form-control form-control-sm" name="tope_usd_mes" value="<?= $h($config['tope_usd_mes'] ?? '') ?>" placeholder="Vacío: comparte el del Asistente WhatsApp">
                        </div>
                        <div class="form-text">Gastado este mes con la IA de CaMaGaRe: <strong>US$ <?= $m($costoMes) ?></strong>. Con un tope aquí, este gasto no suma al del Asistente WhatsApp ni lo detiene. Vacío, los dos comparten un solo tope.</div>
<?php endif; ?>
                        <div class="form-text mb-2">Los créditos se descuentan a las empresas que usan la IA de CaMaGaRe (o que se pusieron un límite propio en el Asistente WhatsApp). Una pregunta que no consulta la contabilidad no cobra.
                            «Herramientas por pregunta» limita cuántas veces la IA consulta datos antes de responder (más vueltas = respuestas más completas y más costo).</div>
                        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                        <?php if (!empty($config['updated_at'])): ?>
                            <span class="text-muted ms-2">Última modificación: <?= $h(date('d-m-Y H:i:s', strtotime((string) $config['updated_at']))) ?></span>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                    <span class="fw-semibold small"><i class="bi bi-graph-up me-1"></i>Consumo desde el <?= $h(date('d-m-Y', strtotime((string) $consumo['desde']))) ?></span>
                    <form method="get" class="d-flex gap-1">
                        <select name="dias" class="form-select form-select-sm" style="width:130px" onchange="this.form.submit()">
                            <?php foreach ([7 => 'Últimos 7 días', 30 => 'Últimos 30 días', 90 => 'Últimos 90 días', 365 => 'Último año'] as $d => $etq): ?>
                                <option value="<?= $d ?>" <?= $dias === $d ? 'selected' : '' ?>><?= $etq ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <div class="card-body small">
                    <?php $t = $consumo['totales'] ?? []; $pr = $consumo['propuestas'] ?: ['total' => 0, 'creadas' => 0]; ?>
                    <div class="d-flex flex-wrap gap-3 mb-3">
                        <div><div class="fs-5 fw-bold"><?= (int) ($t['consultas'] ?? 0) ?></div><div class="text-muted">consultas</div></div>
                        <div><div class="fs-5 fw-bold"><?= (int) ($t['empresas'] ?? 0) ?></div><div class="text-muted">empresas</div></div>
                        <div><div class="fs-5 fw-bold"><?= (int) ($t['creditos'] ?? 0) ?></div><div class="text-muted">créditos</div></div>
                        <div><div class="fs-5 fw-bold">US$ <?= $m($t['costo_usd'] ?? 0) ?></div><div class="text-muted">costo estimado</div></div>
                        <div><div class="fs-5 fw-bold"><?= (int) $pr['total'] ?> / <?= (int) $pr['creadas'] ?></div><div class="text-muted">propuestas / creadas</div></div>
                        <div><div class="fs-5 fw-bold <?= ($t['errores'] ?? 0) > 0 ? 'text-danger' : '' ?>"><?= (int) ($t['errores'] ?? 0) ?></div><div class="text-muted">errores</div></div>
                    </div>
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Empresa</th><th class="text-end">Consultas</th><th class="text-end">Créditos</th><th class="text-end">US$</th></tr></thead>
                        <tbody>
                        <?php foreach ($consumo['empresas'] ?? [] as $e): ?>
                            <tr>
                                <td><?= $h(($e['nombre_comercial'] ?? '') ?: ('Empresa ' . $e['id_empresa'])) ?>
                                    <div class="text-muted"><?= $h(trim(($e['ruc'] ?? '') . ' ' . ($e['establecimiento'] ? '· ' . $e['establecimiento'] : ''))) ?></div></td>
                                <td class="text-end"><?= (int) $e['consultas'] ?></td>
                                <td class="text-end"><?= (int) $e['creditos'] ?></td>
                                <td class="text-end"><?= $m($e['costo_usd']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($consumo['empresas'])): ?>
                            <tr><td colspan="4" class="text-muted text-center">Sin consultas en el período.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white py-2"><span class="fw-semibold small"><i class="bi bi-buildings me-1"></i>Empresas: qué IA usan en Estados Financieros</span></div>
        <div class="card-body small">
<?php if (!$porEmpresa): ?>
            <div class="alert alert-warning small mb-0">Para asignar la IA por empresa falta aplicar en la base el SQL <code>database/2026-12-23_asistente_ajustes_eeff_ia_empresas.sql</code>.</div>
<?php else: ?>
            <ul class="text-muted ps-3 mb-2">
                <li><strong>Igual que WhatsApp</strong>: usa lo que tenga la empresa en el Asistente WhatsApp.</li>
                <li><strong>Créditos de CaMaGaRe</strong>: usa la IA de CaMaGaRe con un plan, aunque no tenga WhatsApp. Si su WhatsApp ya es compartido, los dos usan el mismo saldo y plan.</li>
                <li><strong>IA propia</strong>: usa la clave de Anthropic de la empresa (IA Soporte → Configuración).</li>
            </ul>
            <div class="d-flex gap-2 mb-2" style="max-width:440px">
                <input type="text" id="aeg-buscar" class="form-control form-control-sm" placeholder="Buscar empresa por nombre o RUC">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="aeg-btn-buscar" title="Buscar"><i class="bi bi-search"></i></button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-2">
                    <thead class="table-light"><tr><th>Empresa</th><th style="width:210px">IA que usa</th><th style="width:170px">Plan</th><th class="text-end" style="width:140px">Saldo del mes</th><th style="width:100px"></th></tr></thead>
                    <tbody id="aeg-empresas"><tr><td colspan="5" class="text-muted">Cargando…</td></tr></tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div id="aeg-info" class="text-muted"></div>
                <div class="d-flex align-items-center gap-2">
                    <select id="aeg-por-pagina" class="form-select form-select-sm" style="width:auto" title="Empresas por página">
                        <option value="25">25</option><option value="50">50</option><option value="100">100</option>
                    </select>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="aeg-ant" title="Anterior" disabled><i class="bi bi-chevron-left"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="aeg-sig" title="Siguiente" disabled><i class="bi bi-chevron-right"></i></button>
                </div>
            </div>
            <div class="form-text">Los planes, los paquetes y la clave de Anthropic se administran en <a href="<?= $base ?>/config/asistente-whatsapp">Asistente WhatsApp</a>.</div>
<?php endif; ?>
        </div>
    </div>
</div>
<script>
    window.AEG_PLANES = <?= json_encode(array_values($planes), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script>window.AEG_URL = <?= json_encode($base . '/config/asistente-ajustes-eeff') ?>;</script>
<script src="<?= $base ?>/js/config/asistente_ajustes_eeff.js?v=<?= asset_ver('/js/config/asistente_ajustes_eeff.js') ?>"></script>
