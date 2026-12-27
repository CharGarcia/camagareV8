<?php
/**
 * Mis Finanzas: finanzas personales del usuario en sesión.
 * Los datos los pinta public/js/modulos/mis_finanzas.js. Manual: docs/manual/modulos/mis-finanzas.md
 *
 * @var array $perm
 * @var string $rutaModulo
 * @var bool $disponible      false si aún no se aplicó el SQL
 * @var bool $conEnlaces      false si falta el SQL de la fase 2
 * @var bool $conRecordatorios false si falta el SQL de los recordatorios
 * @var array<string,string> $tiposRecordatorio
 * @var array<string,string> $repite
 * @var array<int,string> $anticipacion
 * @var array<int,string> $posponer
 * @var array $categorias
 * @var bool $conSeguros
 * @var bool $conCuentas
 * @var array<string,string> $usosCuenta
 * @var bool $conCategorias
 * @var array<string,string> $tiposDeuda
 * @var array<string,string> $clases
 * @var array<string,string> $consultas
 * @var array<string,string> $tipos
 * @var array $vistaConfig
 * @var string $ordenJson
 * @var string $base
 */
use App\Helpers\PreferenciasHelper;

$e   = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$url = rtrim($base, '/') . '/' . $rutaModulo;
$lbl = 'form-label small fw-bold mb-1 d-block text-muted';
$columnas = ['fecha' => 'Fecha', 'tipo' => 'Tipo', 'categoria' => 'Categoría', 'descripcion' => 'Descripción', 'proviene' => 'Proviene de', 'tarjeta' => 'Tarjeta', 'monto' => 'Valor'];
$puedeGuardar = $perm['crear'] || $perm['actualizar'];
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<style>
    #modulo-mis-finanzas .mfin-scroll { overflow-x:auto; }
    #modulo-mis-finanzas .mfin-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    .mfin-tabla { font-size:.82rem; margin-bottom:0; vertical-align:middle; }
    .mfin-tabla > * > tr > :first-child { padding-left:1rem; }
    .mfin-tabla > * > tr > :last-child { padding-right:1rem; }
    .mfin-tabs .nav-link { font-weight:600; font-size:.85rem; white-space:nowrap; }
    .mfin-tabs .nav-link.active { border-bottom:3px solid var(--bs-primary); }
    .mfin-titulo { font-size:.95rem; font-weight:700; }
    .mfin-luz { width:48px; height:48px; border-radius:50%; flex:0 0 48px; display:flex; align-items:center; justify-content:center; font-size:1.4rem; }
    .mfin-fila { cursor:pointer; }
    .mfin-barra { height:6px; }
    /* Gráficos de «Cómo está hoy» */
    .mfin-medidor { position:relative; display:flex; gap:2px; height:8px; margin:12px 0 4px; }
    .mfin-medidor > span { border-radius:2px; }
    .mfin-medidor > i { position:absolute; top:-9px; width:0; height:0; margin-left:-6px; border:6px solid transparent; border-top:8px solid #212529; border-bottom:0; }
    .mfin-reparto { position:relative; display:flex; gap:2px; height:22px; }
    .mfin-reparto > span { border-radius:4px; min-width:3px; }
    .mfin-reparto > i { position:absolute; top:-4px; bottom:-4px; border-left:2px dashed #212529; }
    .mfin-punto { display:inline-block; width:10px; height:10px; border-radius:3px; margin-right:.35rem; }
    .mfin-columnas { display:flex; gap:4px; }
    .mfin-columnas > div { flex:1 1 0; min-width:0; text-align:center; font-size:.7rem; border-radius:4px; padding:2px 0; }
    .mfin-columnas > div:hover, .mfin-columnas > div:focus { background:#f1f3f5; outline:0; }
    .mfin-columnas .mfin-par { display:flex; align-items:flex-end; justify-content:center; gap:2px; height:110px; border-bottom:1px solid #ced4da; }
    .mfin-tipo.form-select { width:auto; height:26px; padding-top:0; padding-bottom:0; font-size:.75rem; }
    .mfin-lineas { position:relative; }
    .mfin-lineas > svg { position:absolute; left:0; top:2px; width:100%; height:110px; pointer-events:none; }
    .mfin-lineas .mfin-columnas { gap:0; }
    .mfin-columnas .mfin-par.mfin-suelto { display:block; position:relative; }
    .mfin-columnas .mfin-suelto > b { position:absolute; left:50%; width:10px; height:10px; margin:0 0 -5px -5px; border-radius:50%; border:2px solid #fff; }
    .mfin-columnas .mfin-suelto > em { position:absolute; left:50%; width:22px; margin-left:-11px; }
    .mfin-columnas .mfin-suelto > u { position:absolute; left:0; right:0; border-top:1px solid #868e96; }
    .mfin-columnas .mfin-par > span { width:38%; max-width:22px; border-radius:4px 4px 0 0; }
    .mfin-num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    @media (max-width: 767.98px) {
        .mfin-tabs { flex-wrap:nowrap; overflow-x:auto; overflow-y:hidden; }
        #modulo-mis-finanzas .mfin-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-mis-finanzas">

    <!-- ── Tarjeta de control fija (título, botones e indicadores del mes) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-2 text-success"></i>Mis Finanzas
                <i class="bi bi-lock-fill text-muted small ms-1" title="Solo usted ve esta información. Ni el administrador ni el superadministrador la ven en el sistema." role="img" aria-label="Información privada"></i></h5>
            <?php if ($conCategorias && $perm['actualizar']): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" data-mf="personalizar-cat" title="Cambiar, agregar o esconder las opciones de gastos e ingresos"><i class="bi bi-sliders me-1"></i>Opciones</button>
            <?php endif; ?>
        </div>
        <?php if ($disponible): ?>
        <div class="card-footer bg-white border-top-0 py-2 px-3">
            <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <?php foreach ([
                    ['estado', 'bi-speedometer2', 'secondary', 'Cómo está'],
                    ['entra', 'bi-arrow-down-circle', 'success', 'Entra este mes'],
                    ['sale', 'bi-arrow-up-circle', 'danger', 'Sale este mes'],
                    ['queda', 'bi-wallet2', 'primary', 'Puede gastar'],
                    ['debe', 'bi-credit-card', 'warning', 'Debe'],
                    ['ahorros', 'bi-piggy-bank', 'info', 'Ahorros'],
                ] as [$k, $icono, $color, $texto]): ?>
                <div class="cmg-control-card__stat">
                    <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>" id="mfKpiIco-<?= $k ?>"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="mfKpi-<?= $k ?>">—</div>
                        <div class="cmg-control-card__stat-label" id="mfKpiLbl-<?= $k ?>"><?= $texto ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if ($perm['crear']): ?>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-success btn-sm px-3 shadow-sm" data-mf="nuevo" data-tipo="ingreso"><i class="bi bi-plus-lg me-1"></i>Ingreso</button>
                <button type="button" class="btn btn-danger btn-sm px-3 shadow-sm" data-mf="nuevo" data-tipo="gasto"><i class="bi bi-plus-lg me-1"></i>Gasto</button>
            </div>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$disponible): ?>
        <div class="alert alert-warning shadow-sm rounded-3"><i class="bi bi-exclamation-triangle me-2"></i>Falta aplicar en la base de datos el archivo <code>database/2026-12-27_mis_finanzas.sql</code>.</div>
    <?php else: ?>
    <ul class="nav nav-tabs mfin-tabs mb-3" id="mfTabs" role="tablist">
        <?php $pestanas = ['situacion' => ['bi-speedometer2', 'Mi situación'], 'mes' => ['bi-calendar-check', 'Mi mes'], 'proximos' => ['bi-graph-up', 'Próximos meses'], 'movimientos' => ['bi-list-ul', 'Movimientos'], 'deudas' => ['bi-credit-card', 'Deudas']]
            + ($conRecordatorios ? ['recordatorios' => ['bi-alarm', 'Recordatorios']] : []) + [
            'simulador' => ['bi-question-circle', '¿Qué pasa si…?']] + ($conEnlaces ? ['enlaces' => ['bi-link-45deg', 'Enlaces']] : []);
        foreach ($pestanas as $k => [$ico, $t]): ?>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link<?= $k === 'situacion' ? ' active' : '' ?>" id="mfTab-<?= $k ?>" data-bs-toggle="tab" data-bs-target="#mfPane-<?= $k ?>" data-mf-tab="<?= $k ?>" role="tab" aria-controls="mfPane-<?= $k ?>"><i class="bi <?= $ico ?> me-1"></i><?= $t ?></button>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="mfPane-situacion" role="tabpanel" aria-labelledby="mfTab-situacion" aria-live="polite">
            <div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2"></span>Calculando…</div>
        </div>

        <div class="tab-pane fade" id="mfPane-mes" role="tabpanel" aria-labelledby="mfTab-mes" aria-live="polite">
            <div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2"></span>Calculando…</div>
        </div>

        <div class="tab-pane fade" id="mfPane-movimientos" role="tabpanel" aria-labelledby="mfTab-movimientos">
            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="mfFijosCard">
                <div class="card-header bg-white border-bottom py-2 px-3 mfin-titulo"><i class="bi bi-arrow-repeat me-2 text-primary"></i>Se repiten cada mes</div>
                <div class="card-body p-0"><div class="mfin-scroll"><table class="table table-sm table-hover mfin-tabla" data-sin-cabecera-fija><thead class="table-light"><tr><th>Concepto</th><th>Tipo</th><th>Día</th><th class="text-end">Valor</th><th>Este mes</th><?php if ($perm['eliminar']): ?><th></th><?php endif; ?></tr></thead><tbody id="mfFijos"></tbody></table></div></div>
            </div>
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <?php // Buscador estándar (FiltrosModal). Las claves deben existir en MisFinanzasRepository::whereListado().
                        $opciones = static fn (array $l): array => array_map(static fn ($v, $t): array => ['v' => (string) $v, 'l' => $t], array_keys($l), $l);
                        $nombres = array_values(array_unique(array_column($categorias, 'nombre')));
                        $tM = 'Movimiento';
                        $filtrosMf = [
                            ['tab' => $tM, 'key' => 'fecha', 'label' => 'Fecha', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Movimiento', 'col' => 6, 'atajos' => true],
                            ['tab' => $tM, 'key' => 'monto', 'label' => 'Valor', 'icon' => 'bi-currency-dollar', 'type' => 'number_range', 'grupo' => 'Movimiento', 'col' => 6],
                            ['tab' => $tM, 'key' => 'tipo', 'label' => 'Tipo', 'icon' => 'bi-tag', 'type' => 'select', 'grupo' => 'Movimiento', 'col' => 4, 'options' => $opciones($tipos)],
                            ['tab' => $tM, 'key' => 'categoria', 'label' => 'Categoría', 'icon' => 'bi-list-ul', 'type' => 'select', 'grupo' => 'Movimiento', 'col' => 4, 'options' => $opciones(array_combine($nombres, $nombres))],
                            ['tab' => $tM, 'key' => 'descripcion', 'label' => 'Descripción', 'icon' => 'bi-card-text', 'type' => 'text', 'grupo' => 'Movimiento', 'col' => 4],
                            ['tab' => $tM, 'key' => 'proviene', 'label' => 'Proviene de (empresa, venta, compra o rol)', 'icon' => 'bi-building', 'type' => 'text', 'grupo' => 'Movimiento', 'col' => 6],
                        ];
                        ?>
                        <link rel="stylesheet" href="<?= $base ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
                        <script src="<?= $base ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
                        <div id="fmBuscadorMF"></div>
                        <input type="hidden" id="mfBuscar" value="">
                        <div id="fmExtraMF" class="btn-group btn-group-sm">
                            <?= PreferenciasHelper::renderDropdownColumnas($columnas, $vistaConfig, $rutaModulo) ?>
                            <a id="mfPdf" href="<?= $e($url) ?>/export-pdf" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                            <a id="mfExcel" href="<?= $e($url) ?>/export-excel" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <span id="mfInfo" class="text-muted small fw-medium"></span>
                        <div id="paginationContainer" class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" data-mf="pagina" data-paso="-1" aria-label="Página anterior"><i class="bi bi-chevron-left"></i></button>
                            <button type="button" class="btn btn-outline-secondary" data-mf="pagina" data-paso="1" aria-label="Página siguiente"><i class="bi bi-chevron-right"></i></button>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0"><div class="mfin-scroll">
                    <table class="table table-hover table-sm mfin-tabla">
                        <thead class="table-light"><tr>
                            <?php foreach ($columnas as $k => $t): ?>
                            <th class="sortable-header text-nowrap<?= $k === 'monto' ? ' text-end' : '' ?>" role="button" data-sort="<?= $k ?>" data-col="<?= $k ?>"><?= $t ?> <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <?php endforeach; ?>
                        </tr></thead>
                        <tbody id="mfFilas"></tbody>
                    </table>
                </div></div>
                <div class="card-footer bg-white border-top small d-flex flex-wrap gap-3 px-3 py-2" id="mfTotales"></div>
            </div>
        </div>

        <div class="tab-pane fade" id="mfPane-deudas" role="tabpanel" aria-labelledby="mfTab-deudas"></div>

        <?php if ($conRecordatorios): ?>
        <div class="tab-pane fade" id="mfPane-recordatorios" role="tabpanel" aria-labelledby="mfTab-recordatorios"></div>
        <?php endif; ?>

        <div class="tab-pane fade" id="mfPane-simulador" role="tabpanel" aria-labelledby="mfTab-simulador">
            <div class="row g-3">
                <div class="col-lg-4">
                    <form id="mfSimForm" class="card border-0 shadow-sm rounded-3" autocomplete="off">
                        <div class="card-header bg-white border-bottom py-2 px-3 mfin-titulo"><i class="bi bi-question-circle me-2 text-primary"></i>¿Qué pasa si…?</div>
                        <div class="card-body p-3">
                            <p class="small text-muted mb-3">Consulte antes de decidir. Nada se guarda mientras usted no lo confirme.</p>
                            <div class="mb-2">
                                <label class="<?= $lbl ?>" for="mfSimTipo">Consulta</label>
                                <select id="mfSimTipo" name="tipo" class="form-select form-select-sm">
                                    <?php foreach ($consultas as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2" data-sim="compra prestamo">
                                <label class="<?= $lbl ?>" for="mfSimNombre">¿Qué es?</label>
                                <input id="mfSimNombre" class="form-control form-control-sm" maxlength="80" placeholder="Bicicleta">
                            </div>
                            <div class="mb-2" data-sim="unir cuanto">
                                <div class="<?= $lbl ?>">Deudas que cancelaría</div>
                                <div id="mfSimDeudas"></div>
                            </div>
                            <div class="mb-2" id="mfSimMontoCaja">
                                <label class="<?= $lbl ?>" for="mfSimMonto" id="mfSimMontoLbl">¿Cuánto cuesta?</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfSimMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div>
                                <div class="form-text" data-sim="unir">Vacío: lo justo para cancelarlas.</div>
                                <div class="form-text" data-sim="cobro" id="mfSimDeben"></div>
                            </div>
                            <div class="row g-2 mb-2" data-sim="compra prestamo unir cuanto">
                                <div class="col-6" data-sim="compra prestamo unir"><label class="<?= $lbl ?>" for="mfSimPlazo">Cuotas (meses)</label>
                                    <input id="mfSimPlazo" name="plazo" type="number" min="1" max="360" value="6" inputmode="numeric" class="form-control form-control-sm"></div>
                                <div class="col-6" id="mfSimTasaCaja"><label class="<?= $lbl ?>" for="mfSimTasa" id="mfSimTasaLbl">Interés anual %</label>
                                    <input id="mfSimTasa" name="tasa" type="number" step="0.01" min="0" max="100" inputmode="decimal" class="form-control form-control-sm" placeholder="0"></div>
                            </div>
                            <details class="mb-2" data-sim="unir cuanto">
                                <summary class="small text-primary">Datos del banco (opcional, da un resultado más exacto)</summary>
                                <?php foreach (['cuota_banco' => ['mfSimCuota', 'Cuota que le ofrecen', 'La que pagaría cada mes, con seguros.'], 'gastos' => ['mfSimGastos', 'Costos del préstamo', 'Lo que se paga una sola vez: avalúo, notaría, trámites.'], 'cancelar' => ['mfSimCancelar', 'Costo por cancelar antes', 'Si sus deudas actuales cobran por terminarlas antes.']] as $k => [$id, $t, $nota]): ?>
                                <div class="mt-2"<?= $k === 'cuota_banco' ? ' data-sim="unir"' : '' ?>><label class="<?= $lbl ?>" for="<?= $id ?>"><?= $t ?></label>
                                    <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="<?= $id ?>" name="<?= $k ?>" type="number" step="0.01" min="0" inputmode="decimal" class="form-control"></div>
                                    <div class="form-text"><?= $nota ?></div></div>
                                <?php endforeach; ?>
                            </details>
                            <div class="mb-2 d-none" id="mfSimIngresoCaja">
                                <label class="<?= $lbl ?>" for="mfSimIngreso">¿Cuánto gana al mes?</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfSimIngreso" name="ingreso" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control"></div>
                                <div class="form-text">Aún no ha anotado sus ingresos. Se usa solo para esta consulta.</div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm w-100 mt-2 shadow-sm"><i class="bi bi-calculator me-1"></i>Ver qué pasaría</button>
                        </div>
                    </form>
                </div>
                <div class="col-lg-8" id="mfSimResultado" aria-live="polite"></div>
            </div>
        </div>

        <div class="tab-pane fade" id="mfPane-proximos" role="tabpanel" aria-labelledby="mfTab-proximos">
            <div class="row g-3"><div class="col-lg-7" id="mfProximos"></div><div class="col-lg-5" id="mfIdeas"></div></div>
        </div>
        <?php if ($conEnlaces): ?>
        <div class="tab-pane fade" id="mfPane-enlaces" role="tabpanel" aria-labelledby="mfTab-enlaces"></div>
        <?php endif; ?>
    </div>

    <?php if ($conEnlaces): ?>
    <!-- Quiénes le deben -->
    <div class="modal fade" id="mfModalDeben" tabindex="-1" aria-labelledby="mfDebenTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-people me-2 text-primary"></i><span id="mfDebenTitulo">Quiénes le deben</span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                    <div class="input-group input-group-sm" style="max-width:320px;"><span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span><input type="search" id="mfDebenBuscar" class="form-control shadow-none" maxlength="100" placeholder="Buscar por cliente o número" aria-label="Buscar quién le debe"></div>
                    <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="mfDebenVencido"><label class="form-check-label small" for="mfDebenVencido">Solo lo vencido</label></div>
                </div>
                <div id="mfDebenLista"></div>
            </div>
            <div class="modal-footer bg-light border-top p-2"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button></div>
        </div></div>
    </div>
    <!-- Documentos de un enlace -->
    <div class="modal fade" id="mfModalDocs" tabindex="-1" aria-labelledby="mfDocsTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-link-45deg me-2 text-primary"></i><span id="mfDocsTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-2"><span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span><input type="search" id="mfDocsBuscar" class="form-control shadow-none" maxlength="100" placeholder="Buscar por nombre o número" aria-label="Buscar documento"></div>
                <div id="mfDocsLista"></div>
                <div class="form-text" id="mfDocsNota"></div>
            </div>
            <div class="modal-footer bg-light border-top p-2"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cerrar</button></div>
        </div></div>
    </div>
    <?php endif; ?>

    <?php if ($puedeGuardar): ?>
    <!-- Ingreso o gasto -->
    <div class="modal fade" id="mfModalMov" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfMovTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content shadow-lg border-0" id="mfMovForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-cash-stack me-2 text-primary"></i><span id="mfMovTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id"><input type="hidden" name="tipo"><input type="hidden" name="id_recordatorio"><input type="hidden" name="fecha_recordatorio"><input type="hidden" name="ya_en_saldo">
                <div class="mb-3 d-none" id="mfMovClase">
                    <div class="btn-group btn-group-sm w-100" role="group" aria-label="Qué ingreso es">
                        <?php foreach (['recibi' => 'Ya lo recibí', 'fijo' => 'Fijo cada mes'] + ($conRecordatorios ? ['puede' => 'Puede que lo reciba'] : []) as $k => $t): ?>
                        <input type="radio" class="btn-check" name="clase" id="mfMovClase-<?= $k ?>" value="<?= $k ?>"<?= $k === 'recibi' ? ' checked' : '' ?>><label class="btn btn-outline-success" for="mfMovClase-<?= $k ?>"><?= $t ?></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text" id="mfMovClaseNota"></div>
                </div>
                <div class="row g-2">
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfMovMonto">Valor *</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfMovMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfMovFecha" id="mfMovFechaLbl">Fecha *</label>
                        <input id="mfMovFecha" name="fecha" type="date" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" required></div>
                    <div class="col-12" id="mfMovCatCaja"><label class="<?= $lbl ?>" for="mfMovCat" id="mfMovCatLbl"></label>
                        <select id="mfMovCat" name="id_categoria" class="form-select form-select-sm" required></select></div>
                    <div class="col-12 d-none" id="mfCatNueva"><div class="border rounded p-2 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col"><label class="<?= $lbl ?>" for="mfCatNombre">Nombre de la categoría</label><input id="mfCatNombre" class="form-control form-control-sm" maxlength="60"></div>
                            <div class="col" id="mfCatClaseCaja"><label class="<?= $lbl ?>" for="mfCatClase">Este gasto…</label>
                                <select id="mfCatClase" class="form-select form-select-sm"><?php foreach ($clases as $k => $t): ?><option value="<?= $e($k) ?>"<?= $k === 'ajustable' ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
                            <div class="col-auto"><button type="button" class="btn btn-outline-primary btn-sm" data-mf="crear-categoria">Crear</button></div>
                        </div></div></div>
                    <div class="col-12"><label class="<?= $lbl ?>" for="mfMovDesc" id="mfMovDescLbl">Descripción</label>
                        <input id="mfMovDesc" name="descripcion" class="form-control form-control-sm" maxlength="200" placeholder="Opcional"></div>
                    <div class="col-12" id="mfMovTarjetaCaja"><label class="<?= $lbl ?>" for="mfMovTarjeta">¿Con qué lo pagó?</label>
                        <select id="mfMovTarjeta" name="id_tarjeta" class="form-select form-select-sm"></select></div>
                    <div class="col-12" id="mfMovRepetirCaja"><label class="<?= $lbl ?>" for="mfMovRepetir">¿Se repite?</label>
                        <select id="mfMovRepetir" name="repetir" class="form-select form-select-sm"><option value="">No, solo esta vez</option><option value="mes">Cada mes</option><option value="quincena">Cada quincena</option></select>
                        <div class="form-text d-none" id="mfMovFuturo"></div></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div><?php if ($perm['eliminar']): ?><button type="button" class="btn btn-outline-danger btn-sm px-3" id="mfMovEliminar" data-mf="eliminar-mov"><i class="bi bi-trash3 me-1"></i>Eliminar</button><?php endif; ?></div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
                </div>
            </div>
        </form></div>
    </div>

    <?php if ($conRecordatorios): ?>
    <!-- Recordatorio -->
    <div class="modal fade" id="mfModalRec" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfRecTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content shadow-lg border-0" id="mfRecForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-alarm me-2 text-primary"></i><span id="mfRecTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="row g-2">
                    <div class="col-5"><label class="<?= $lbl ?>" for="mfRecTipo">Tipo *</label>
                        <select id="mfRecTipo" name="tipo" class="form-select form-select-sm"><?php foreach ($tiposRecordatorio as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                    <div class="col-7"><label class="<?= $lbl ?>" for="mfRecQue">¿Qué? *</label>
                        <input id="mfRecQue" name="titulo" class="form-control form-control-sm" maxlength="120" required></div>
                    <div class="col-7"><label class="<?= $lbl ?>" for="mfRecQuien">¿A quién?</label>
                        <input id="mfRecQuien" name="a_quien" class="form-control form-control-sm" maxlength="120" placeholder="Opcional"></div>
                    <div class="col-5"><label class="<?= $lbl ?>" for="mfRecMonto">Valor</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfRecMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" placeholder="Opcional"></div></div>
                    <div class="col-4"><label class="<?= $lbl ?>" for="mfRecFecha">Fecha *</label>
                        <input id="mfRecFecha" name="fecha" type="date" class="form-control form-control-sm" required></div>
                    <div class="col-4"><label class="<?= $lbl ?>" for="mfRecRepite">Se repite</label>
                        <select id="mfRecRepite" name="repite" class="form-select form-select-sm"><?php foreach ($repite as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                    <div class="col-4"><label class="<?= $lbl ?>" for="mfRecAntes">Avisarme</label>
                        <select id="mfRecAntes" name="anticipacion" class="form-select form-select-sm"><?php foreach ($anticipacion as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="form-text" id="mfRecNota"></div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div><?php if ($perm['eliminar']): ?><button type="button" class="btn btn-outline-danger btn-sm px-3" id="mfRecEliminar" data-mf="eliminar-rec"><i class="bi bi-trash3 me-1"></i>Eliminar</button><?php endif; ?></div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
                </div>
            </div>
        </form></div>
    </div>
    <?php endif; ?>

    <!-- Confirmar un pendiente o registrar un pago -->
    <div class="modal fade" id="mfModalPago" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfPagoTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content shadow-lg border-0" id="mfPagoForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-check2-square me-2 text-primary"></i><span id="mfPagoTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id"><input type="hidden" name="periodo">
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfPagoMonto">Valor *</label>
                    <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfPagoMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                <div><label class="<?= $lbl ?>" for="mfPagoFecha">Fecha *</label><input id="mfPagoFecha" name="fecha" type="date" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" required></div>
                <div class="form-check form-switch mt-2" id="mfPagoYaCaja">
                    <input class="form-check-input" type="checkbox" role="switch" id="mfPagoYa" name="ya_descontado" value="1">
                    <label class="form-check-label small" for="mfPagoYa">El saldo que anoté ya tiene descontado este pago</label></div>
                <div class="form-text" id="mfPagoNota"></div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="mfPagoOmitir" data-mf="omitir">Este mes no</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm ms-auto"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
            </div>
        </form></div>
    </div>

    <?php if ($conCategorias): ?>
    <!-- Opciones de gastos e ingresos -->
    <div class="modal fade" id="mfModalCat" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfCatTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="mfCatTitulo"><i class="bi bi-sliders me-2 text-primary"></i>Opciones de gastos e ingresos</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="btn-group btn-group-sm mb-2" role="group" aria-label="Tipo">
                    <button type="button" class="btn btn-outline-primary" id="mfCatVer-gasto" data-mf="ver-cat" data-tipo="gasto">Gastos</button>
                    <button type="button" class="btn btn-outline-primary" id="mfCatVer-ingreso" data-mf="ver-cat" data-tipo="ingreso">Ingresos</button>
                </div>
                <div id="mfCatLista"></div>
                <?php if ($perm['crear']): ?>
                <div class="border rounded p-2 bg-light mt-2"><div class="row g-2 align-items-end">
                    <div class="col-sm"><label class="<?= $lbl ?>" for="mfCatOtra">Agregar otra</label><input id="mfCatOtra" class="form-control form-control-sm" maxlength="60" placeholder="Por ejemplo: Empleada de casa"></div>
                    <div class="col-sm" id="mfCatOtraClaseCaja"><label class="<?= $lbl ?>" for="mfCatOtraClase">Este gasto…</label>
                        <select id="mfCatOtraClase" class="form-select form-select-sm"><?php foreach ($clases as $k => $t): ?><option value="<?= $e($k) ?>"<?= $k === 'ajustable' ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
                    <div class="col-auto"><button type="button" class="btn btn-outline-primary btn-sm" data-mf="agregar-cat">Agregar</button></div>
                </div></div>
                <?php endif; ?>
                <div class="form-text">Las que desmarque no salen al registrar, pero lo ya registrado se conserva. Si borra el nombre de una opción del sistema, vuelve al original.</div>
            </div>
            <div class="modal-footer bg-light border-top p-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm" data-mf="guardar-cat"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
            </div>
        </div></div>
    </div>
    <?php endif; ?>

    <!-- Fijo de cada mes -->
    <div class="modal fade" id="mfModalFijo" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfFijoTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content shadow-lg border-0" id="mfFijoForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-arrow-repeat me-2 text-primary"></i><span id="mfFijoTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfFijoMonto">Valor de cada mes *</label>
                    <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfFijoMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfFijoDia">Día del mes *</label><input id="mfFijoDia" name="dia" type="number" min="1" max="31" inputmode="numeric" class="form-control form-control-sm" required></div>
                <div><label class="<?= $lbl ?>" for="mfFijoDesc">Descripción</label><input id="mfFijoDesc" name="descripcion" class="form-control form-control-sm" maxlength="200"></div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <button type="button" class="btn btn-outline-danger btn-sm" data-mf="terminar-fijo">Ya no se repite</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
            </div>
        </form></div>
    </div>

    <?php if ($conCuentas): ?>
    <!-- Mis cuentas -->
    <div class="modal fade" id="mfModalCuentas" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfCuentasTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content shadow-lg border-0" id="mfCuentasForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold" id="mfCuentasTitulo"><i class="bi bi-bank me-2 text-success"></i>Mis cuentas</h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Escriba cuánto tiene <strong>hoy</strong> en cada una, también en efectivo. No escriba números de cuenta ni claves.</p>
                <div id="mfCuentasFilas"></div>
                <button type="button" class="btn btn-outline-primary btn-sm" data-mf="agregar-cuenta"><i class="bi bi-plus-lg me-1"></i>Agregar otra</button>
                <div class="d-flex justify-content-between fw-bold border-top pt-2 mt-3"><span>Total</span><span id="mfCuentasTotal"></span></div>
                <div class="form-text mb-0" id="mfCuentasNota"></div>
                <template id="mfCuentaFila">
                    <div class="row g-2 align-items-end mb-2 mf-cuenta">
                        <div class="col-12 col-sm-5"><label class="<?= $lbl ?>">Nombre *</label><input class="form-control form-control-sm" data-cta="nombre" maxlength="60" placeholder="Banco, cooperativa o efectivo" aria-label="Nombre de la cuenta" required></div>
                        <div class="col-6 col-sm-3"><label class="<?= $lbl ?>">Para qué es</label><select class="form-select form-select-sm" data-cta="uso" aria-label="Para qué es"><?php foreach ($usosCuenta as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                        <div class="col-6 col-sm-4 d-flex gap-1 align-items-end"><div class="flex-grow-1"><label class="<?= $lbl ?>">Tiene hoy *</label><input type="number" class="form-control form-control-sm" data-cta="saldo" step="0.01" min="0" inputmode="decimal" aria-label="Cuánto tiene hoy" required></div>
                            <button type="button" class="btn btn-outline-danger btn-sm" data-mf="quitar-cuenta" title="Quitar" aria-label="Quitar cuenta"><i class="bi bi-trash3"></i></button></div>
                    </div>
                </template>
            </div>
            <div class="modal-footer justify-content-end bg-light border-top p-2">
                <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
            </div>
        </form></div>
    </div>
    <?php endif; ?>

    <!-- Deuda -->
    <div class="modal fade" id="mfModalDeuda" tabindex="-1" data-bs-backdrop="static" aria-labelledby="mfDeudaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content shadow-lg border-0" id="mfDeudaForm" autocomplete="off">
            <div class="modal-header bg-light py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-credit-card me-2 text-primary"></i><span id="mfDeudaTitulo"></span></h5>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="row g-2">
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaTipo">Tipo *</label>
                        <select id="mfDeudaTipo" name="tipo" class="form-select form-select-sm"><?php foreach ($tiposDeuda as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaNombre">Nombre *</label><input id="mfDeudaNombre" name="nombre" class="form-control form-control-sm" maxlength="80" placeholder="Banco, tarjeta o almacén" required></div>
                    <?php if ($conSeguros): ?>
                    <div class="col-12 mt-3" id="mfDeudaModo">
                        <div class="btn-group btn-group-sm w-100" role="group" aria-label="Cómo quiere llenarlo">
                            <input type="radio" class="btn-check" name="modo" id="mfDeudaModoBanco" value="banco"><label class="btn btn-outline-primary" for="mfDeudaModoBanco"><i class="bi bi-table me-1"></i>Tengo la tabla del banco</label>
                            <input type="radio" class="btn-check" name="modo" id="mfDeudaModoManual" value="manual"><label class="btn btn-outline-primary" for="mfDeudaModoManual"><i class="bi bi-pencil me-1"></i>No la tengo</label>
                        </div></div>
                    <div class="col-12 d-none" id="mfDeudaBanco"><div class="border rounded p-2 bg-light">
                        <p class="small mb-2">En su <strong>tabla de amortización</strong> busque la <strong>última cuota que ya pagó</strong> (suele decir <em>Cancelado</em> o <em>Pagado</em>) y copie estos cuatro valores de esa fila:</p>
                        <div class="row g-2">
                            <?php foreach ([['Capital', 'Capital'], ['Interes', 'Interés'], ['Total', 'Total de la cuota'], ['Queda', 'Saldo o capital reducido']] as [$k, $t]): ?>
                            <div class="col-6"><label class="<?= $lbl ?>" for="mfTabla<?= $k ?>"><?= $t ?> *</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfTabla<?= $k ?>" type="number" step="0.01" min="0" inputmode="decimal" class="form-control mf-tabla"></div></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="small mt-2" id="mfTablaNota" role="status"></div></div></div>
                    <?php endif; ?>
                    <div class="col-6 mf-manual"><label class="<?= $lbl ?>" for="mfDeudaSaldo">Saldo total que le falta pagar *</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaSaldo" name="saldo" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" required></div></div>
                    <div class="col-6 mf-manual"><label class="<?= $lbl ?>" for="mfDeudaTasa">Interés anual %</label><input id="mfDeudaTasa" name="tasa" type="number" step="0.01" min="0" max="100" inputmode="decimal" class="form-control form-control-sm" placeholder="Vacío: ya está en lo que debe"></div>
                    <div class="col-12 form-text mt-1 mf-manual" id="mfDeudaSaldoNota"></div>
                    <div class="col-6 mf-manual"><label class="<?= $lbl ?>" for="mfDeudaCuota" id="mfDeudaCuotaLbl">Cuota mensual</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaCuota" name="cuota" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control"></div></div>
                    <div class="col-6 mf-manual" id="mfDeudaPlazoCaja"><label class="<?= $lbl ?>" for="mfDeudaPlazo">o cuotas que faltan</label><input id="mfDeudaPlazo" name="plazo" type="number" min="1" max="360" inputmode="numeric" class="form-control form-control-sm"></div>
                    <?php if ($conSeguros): ?>
                    <div class="col-6 mf-manual" id="mfDeudaSegurosCaja"><label class="<?= $lbl ?>" for="mfDeudaSeguros">De la cuota, seguros y otros cargos</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaSeguros" name="seguros" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" placeholder="Si no tiene, vacío"></div></div>
                    <?php endif; ?>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaPago">Próximo pago *</label><input id="mfDeudaPago" name="proximo_pago" type="date" class="form-control form-control-sm" required></div>
                    <div class="col-12 small text-success d-none" id="mfDeudaYaHecho"><i class="bi bi-check-circle me-1"></i>El pago de este mes ya está registrado. Para otro pago, use el botón Abonar.</div>
                    <div class="col-12" id="mfDeudaYaCaja"><div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="mfDeudaYa" name="ya_pago" value="1">
                        <label class="form-check-label small" for="mfDeudaYa">Ya pagué la cuota de este mes</label></div>
                        <div class="row g-2 mt-0 d-none" id="mfDeudaYaDatos">
                            <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaYaMonto">¿Cuánto pagó?</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaYaMonto" name="pago_monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" placeholder="La cuota"></div></div>
                            <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaYaFecha">¿Cuándo? *</label><input id="mfDeudaYaFecha" name="pago_fecha" type="date" min="<?= date('Y-m-01') ?>" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm"></div>
                            <div class="col-12 form-text mt-1">El saldo debe ser el que quedó después de pagar esa cuota. Con la tabla del banco, use la fila de esa cuota.</div>
                        </div></div>
                </div>
                <div class="alert alert-warning small py-2 px-3 mt-2 mb-0 d-none" id="mfDeudaAviso" role="status"></div>
                <div class="alert alert-success small py-2 px-3 mt-2 mb-0 d-none" id="mfDeudaFin" role="status"></div>
                <div class="form-text mt-2 mf-manual" id="mfDeudaNota"></div>
            </div>
            <div class="modal-footer justify-content-between bg-light border-top p-2">
                <div><?php if ($perm['eliminar']): ?><button type="button" class="btn btn-outline-danger btn-sm px-3" id="mfDeudaEliminar" data-mf="eliminar-deuda"><i class="bi bi-trash3 me-1"></i>Eliminar</button><?php endif; ?></div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm"><i class="bi bi-check2-circle me-1"></i>Guardar</button>
                </div>
            </div>
        </form></div>
    </div>
    <?php endif; ?>

    <script>window.MIS_FINANZAS = <?= json_encode([
        'url' => $url, 'hoy' => date('Y-m-d'), 'categorias' => $categorias, 'orden' => json_decode($ordenJson, true),
        'perm' => ['crear' => (bool) $perm['crear'], 'actualizar' => (bool) $perm['actualizar'], 'eliminar' => (bool) $perm['eliminar']],
        'clases' => $clases, 'personalizar' => $conCategorias && $perm['actualizar'],
        'tipos' => $tipos, 'tiposDeuda' => $tiposDeuda, 'enlaces' => $conEnlaces,
        'recordatorios' => $conRecordatorios, 'repite' => $repite, 'posponer' => (object) $posponer,
        'filtros' => $filtrosMf, 'fijables' => json_decode(PreferenciasHelper::fijablesFiltros($rutaModulo), true),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
    <script src="<?= $base ?>/js/modulos/mis_finanzas.js?v=<?= asset_ver('/js/modulos/mis_finanzas.js') ?>"></script>
    <?php endif; ?>
</div>
