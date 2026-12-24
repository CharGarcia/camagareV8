<?php
/**
 * Pronósticos (Reportes): pestañas Ventas, Temporadas, Productos, Clientes, Precios de venta, Compras,
 * Precios de compra y Nómina.
 * Los datos y las tablas los pinta public/js/modulos/pronosticos.js.
 *
 * @var string $rutaModulo
 * @var string $base
 * @var string[] $pestanas          pestañas que puede ver, en orden
 * @var bool $verGanancia
 * @var array $documentos
 * @var int[] $horizontes
 * @var int[] $ventanas
 * @var array $comparaciones
 * @var array<string,array> $lecturas  por pestaña: clave => texto (Productos, Clientes, Precios y Precios de compra)
 * @var int[] $simulaciones        % de cambio de precio que se puede simular
 * @var array $vendedores
 * @var bool $vendedorFijo
 * @var array $categorias
 * @var array $establecimientos     etiquetas del grupo RUC (solo en la matriz)
 */
use App\Helpers\ColumnasReporte;
use App\Helpers\PestanasModulo;

$e       = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES);
$lbl     = 'form-label small fw-bold mb-1 d-block text-muted text-uppercase';
$control = 'shadow-none border';
$inicial = $pestanas[0] ?? '';
// Nómina no está en el catálogo de pestañas porque nace oculta (ver AccionesModulo::VER_NOMINA).
$defs    = PestanasModulo::pestanas($rutaModulo) + ['nomina' => ['icono' => 'bi-person-vcard', 'titulo' => 'Nómina']];
$ver     = array_fill_keys($pestanas, true);
// Pestañas de lista (misma estructura; las pinta el mismo código): indicadores del pie.
$listas = array_intersect_key([
    'productos' => ['cae' => ['bi-arrow-down-circle', 'danger'], 'dejo' => ['bi-x-circle', 'danger'], 'sube' => ['bi-arrow-up-circle', 'primary'], 'nuevo' => ['bi-stars', 'secondary']],
    'clientes'  => ['dejando' => ['bi-exclamation-circle', 'warning'], 'dejo' => ['bi-x-circle', 'danger'], 'al_dia' => ['bi-check-circle', 'success']],
    'precios'   => ['subio_menos' => ['bi-graph-down-arrow', 'danger'], 'subio_igual' => ['bi-check-circle', 'success'], 'bajo_mas' => ['bi-graph-up-arrow', 'primary'], 'bajo_igual' => ['bi-dash-circle', 'warning']],
    'costos'    => ['subio' => ['bi-arrow-up-circle', 'danger'], 'bajo' => ['bi-arrow-down-circle', 'success']],
], $ver);
// Pestañas de pronóstico (misma estructura): prefijo de sus id y textos propios.
$pronosticos = array_intersect_key([
    'ventas'  => ['pre' => 'pr-', 'hecho' => 'Vendido', 'grafico' => 'Ventas por mes, sin IVA', 'real' => 'Venta real'],
    'compras' => ['pre' => 'pr-compras-', 'hecho' => 'Comprado', 'grafico' => 'Compras por mes, sin IVA', 'real' => 'Compra real'],
], $ver);
// Los filtros de ventas (documento, vendedor, categoría) no aplican a las compras.
$deVentas = 'data-pr-solo="ventas temporadas productos clientes precios"';
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .pronosticos-scroll { overflow-x:auto; }
    .pronosticos-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    .pronosticos-scroll td { white-space:nowrap; }
    #form-filtros-pronosticos .form-select,
    #form-filtros-pronosticos .form-control { height:28px; font-size:.75rem; }
    .pr-tabs .nav-link { font-weight:600; font-size:.85rem; }
    .pr-tabs .nav-link.active { border-bottom:3px solid var(--bs-primary); }
    .pr-grafico { position:relative; height:300px; }
    .pr-leyenda { font-size:.75rem; color:#495057; }
    .pr-leyenda span.pr-marca { display:inline-block; width:22px; margin-right:.35rem; vertical-align:middle; }
    .pr-mapa td.pr-celda { text-align:right; border:2px solid #fff; border-radius:4px; }
    .pr-mapa td.pr-celda small { display:block; color:#495057; font-size:.68rem; line-height:1; }
    @media (max-width: 767.98px) {
        #modulo-pronosticos .pronosticos-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-pronosticos">

    <!-- ── Tarjeta de control fija ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-graph-up me-2 text-primary"></i>Pronósticos</h5>
            <?= ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-pronosticos" class="d-flex flex-wrap align-items-start gap-2">
                <?php if ($pronosticos || isset($ver['nomina'])): ?>
                <div data-pr-solo="ventas compras nomina">
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-horizonte">Pronosticar</label>
                    <select id="pr-horizonte" name="horizonte" class="form-select form-select-sm <?= $control ?>" style="width:130px;">
                        <?php foreach ($horizontes as $h): ?>
                            <option value="<?= $h ?>"<?= $h === 6 ? ' selected' : '' ?>><?= $h ?> meses</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if (isset($ver['productos']) || isset($ver['costos'])): ?>
                <div data-pr-solo="productos costos">
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-ventana">Comparar los últimos</label>
                    <select id="pr-ventana" name="ventana" class="form-select form-select-sm <?= $control ?>" style="width:130px;">
                        <?php foreach ($ventanas as $n): ?>
                            <option value="<?= $n ?>"<?= $n === 3 ? ' selected' : '' ?>><?= $n ?> meses</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if (isset($ver['productos'])): ?>
                <div data-pr-solo="productos">
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-comparar">Contra</label>
                    <select id="pr-comparar" name="comparar" class="form-select form-select-sm <?= $control ?>" style="width:215px;">
                        <?php foreach ($comparaciones as $k => $t): ?>
                            <option value="<?= $e($k) ?>"<?= $k === 'anio' ? ' selected' : '' ?>><?= $e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if (isset($ver['precios']) && $verGanancia): ?>
                <div data-pr-solo="precios">
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-simular">¿Y si el precio…?</label>
                    <select id="pr-simular" name="simular" class="form-select form-select-sm <?= $control ?>" style="width:130px;"
                            title="Calcula cuánto pueden variar las unidades para ganar lo mismo. Solo en productos con costo">
                        <?php foreach ($simulaciones as $n): ?>
                            <option value="<?= $n ?>"<?= $n === 5 ? ' selected' : '' ?>><?= ($n > 0 ? 'Sube ' : 'Baja ') . abs($n) ?> %</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php foreach (array_keys($listas) as $p): ?>
                <div data-pr-solo="<?= $p ?>" class="position-relative" style="width:300px;">
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-buscar-<?= $p ?>">Buscar</label>
                    <input type="search" id="pr-buscar-<?= $p ?>" name="buscar_<?= $p ?>" maxlength="200" autocomplete="off"
                           class="form-control form-control-sm <?= $control ?>" data-pr-buscar="<?= $p ?>"
                           role="combobox" aria-expanded="false" aria-controls="pr-sugerencias-<?= $p ?>"
                           placeholder="<?= ['clientes' => 'Nombre o cédula / RUC', 'costos' => 'Producto o proveedor'][$p] ?? 'Código o nombre del producto' ?>">
                    <input type="hidden" name="elegido_<?= $p ?>" id="pr-elegido-<?= $p ?>">
                    <div id="pr-sugerencias-<?= $p ?>" role="listbox" class="list-group shadow position-absolute d-none" style="z-index:1050;width:100%;max-height:260px;overflow-y:auto;margin-top:2px;"></div>
                </div>
                <?php endforeach; ?>
                <div <?= $deVentas ?><?= ColumnasReporte::filtro($rutaModulo, 'documento') ?>>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-documento">Documentos</label>
                    <select id="pr-documento" name="tipo_documento" class="form-select form-select-sm <?= $control ?>" style="width:250px;">
                        <?php foreach ($documentos as $v => $t): ?>
                            <option value="<?= $e($v) ?>"<?= $v === 'TODOS' ? ' selected' : '' ?>><?= $e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($establecimientos): ?>
                <div<?= ColumnasReporte::filtro($rutaModulo, 'alcance') ?>>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-alcance">Establecimientos</label>
                    <select id="pr-alcance" name="alcance" class="form-select form-select-sm <?= $control ?>" style="width:180px;"
                            title="<?= $e('Consolidado por RUC: ' . implode(' · ', $establecimientos)) ?>">
                        <option value="" selected>Solo este (matriz)</option>
                        <option value="CONSOLIDADO">Todos (consolidado)</option>
                    </select>
                </div>
                <?php endif; ?>
                <div <?= $deVentas ?><?= ColumnasReporte::filtro($rutaModulo, 'vendedor') ?>>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-vendedor">Vendedor</label>
                    <?php if ($vendedorFijo): ?>
                        <input type="text" id="pr-vendedor" class="form-control form-control-sm <?= $control ?> bg-light" style="width:190px;" disabled
                               title="El pronóstico se calcula solo con las ventas que usted puede ver"
                               value="<?= $e($vendedores[0]['nombre'] ?? 'Solo sus documentos') ?>">
                    <?php else: ?>
                        <select id="pr-vendedor" name="id_vendedor" class="form-select form-select-sm <?= $control ?>" style="width:190px;">
                            <option value="" selected>Todos</option>
                            <?php foreach ($vendedores as $v): ?>
                                <option value="<?= (int) $v['id'] ?>"><?= $e($v['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div <?= $deVentas ?><?= ColumnasReporte::filtro($rutaModulo, 'categoria') ?>>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;" for="pr-categoria">Categoría</label>
                    <select id="pr-categoria" name="id_categoria" class="form-select form-select-sm <?= $control ?>" style="width:170px;">
                        <option value="" selected>Todas</option>
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= $e($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        <div class="card-footer bg-white border-top py-2 px-3">
            <div class="cmg-control-card__pie">
                <?php foreach ($pronosticos as $p => $t): ?>
                <div class="cmg-control-card__stats" data-pr-solo="<?= $p ?>">
                    <?php foreach ([
                        ['cierre', 'bi-flag', 'primary', 'Cierre estimado del mes'],
                        ['vendido', 'bi-receipt', 'success', $t['hecho'] . ' hasta hoy'],
                        ['total', 'bi-graph-up', 'info', 'Próximos meses'],
                        ['error', 'bi-bullseye', 'secondary', 'Desvío promedio'],
                    ] as [$k, $icono, $color, $texto]): ?>
                    <div class="cmg-control-card__stat">
                        <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="<?= $t['pre'] ?>kpi-<?= $k ?>">—</div>
                            <div class="cmg-control-card__stat-label" id="<?= $t['pre'] ?>kpi-<?= $k ?>-lbl"><?= $texto ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
                <?php foreach ($listas as $p => $indicadores): ?>
                <div class="cmg-control-card__stats" data-pr-solo="<?= $p ?>">
                    <?php foreach ($indicadores as $k => [$icono, $color]): ?>
                    <div class="cmg-control-card__stat">
                        <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="pr-<?= $p ?>-<?= $k ?>">—</div>
                            <div class="cmg-control-card__stat-label"><?= $e($lecturas[$p][$k]) ?>, al mes</div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
                <?php if (isset($ver['nomina'])): ?>
                <div class="cmg-control-card__stats" data-pr-solo="nomina">
                    <?php foreach ([
                        ['mes', 'bi-person-vcard', 'primary', 'Sueldos e IESS del mes'],
                        ['apartar', 'bi-piggy-bank', 'success', 'Apartar al mes para décimos'],
                        ['pesado', 'bi-calendar-event', 'warning', 'Mes más pesado'],
                        ['peso', 'bi-pie-chart', 'info', 'Parte de la venta'],
                    ] as [$k, $icono, $color, $texto]): ?>
                    <div class="cmg-control-card__stat">
                        <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="pr-nomina-kpi-<?= $k ?>">—</div>
                            <div class="cmg-control-card__stat-label" id="pr-nomina-kpi-<?= $k ?>-lbl"><?= $texto ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="cmg-control-card__acciones">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-2" id="pr-limpiar" title="Limpiar filtros">
                        <i class="bi bi-eraser me-1"></i>Limpiar
                    </button>
                    <button type="submit" form="form-filtros-pronosticos" class="btn btn-success btn-sm px-2 shadow-sm" id="pr-mostrar" title="Mostrar">
                        <i class="bi bi-search me-1"></i>Mostrar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($inicial === ''): ?>
    <div class="alert alert-warning shadow-sm rounded-3" role="alert">
        <i class="bi bi-lock-fill me-2"></i><strong>No tiene habilitada ninguna pestaña de este reporte.</strong>
        <div class="small mt-1">El administrador decide qué pestañas ve cada usuario en <em>Configuración → Permisos por módulo</em>,
        tarjeta <strong>Pestañas que puede ver</strong>.</div>
    </div>
    <?php else: ?>
    <ul class="nav nav-tabs pr-tabs mb-3" id="prTabs" role="tablist">
        <?php foreach ($pestanas as $p): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link<?= $p === $inicial ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#pr-tab-<?= $p ?>"
                    data-pr-pestana="<?= $p ?>" type="button" role="tab">
                <i class="bi <?= $defs[$p]['icono'] ?> me-1"></i><?= $e($defs[$p]['titulo']) ?>
            </button>
        </li>
        <?php endforeach; ?>
    </ul>

    <?php
    $exportar = static function (string $p) : string {
        return '<div class="btn-group btn-group-sm">'
            . '<button type="button" class="btn btn-outline-danger" data-pr-exportar="exportPdf" data-pr-de="' . $p . '" disabled title="Exportar a PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></button>'
            . '<button type="button" class="btn btn-outline-success" data-pr-exportar="exportExcel" data-pr-de="' . $p . '" disabled title="Exportar a Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></button>'
            . '</div>';
    };
    ?>
    <div class="tab-content">
        <?php foreach ($pronosticos as $p => $t): ?>
        <div class="tab-pane fade<?= $inicial === $p ? ' show active' : '' ?>" id="pr-tab-<?= $p ?>" role="tabpanel">
            <div id="<?= $t['pre'] ?>mensaje"></div>

            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="<?= $t['pre'] ?>card-grafico">
                <div class="card-header bg-white border-bottom-0 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="fw-bold" style="font-size:.95rem;"><?= $e($t['grafico']) ?></span>
                    <div class="pr-leyenda d-flex flex-wrap gap-3" id="<?= $t['pre'] ?>leyenda">
                        <span><span class="pr-marca" style="border-top:2px solid #257de0;"></span><?= $e($t['real']) ?></span>
                        <span><span class="pr-marca" style="border-top:2px dashed #257de0;"></span>Pronóstico</span>
                        <span><span class="pr-marca" style="height:10px;background:#cce3fd;"></span>Rango probable</span>
                    </div>
                </div>
                <div class="card-body pt-0">
                    <div class="pr-grafico"><canvas id="<?= $t['pre'] ?>canvas" role="img" aria-label="<?= $e($t['grafico']) ?>, y pronóstico; los valores del pronóstico están en la tabla siguiente"></canvas></div>
                </div>
            </div>

            <div id="<?= $t['pre'] ?>ganancia"></div>

            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="<?= $t['pre'] ?>card-pronostico">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <?= $exportar($p) ?>
                    <small class="text-muted fw-medium" id="<?= $t['pre'] ?>metodo"></small>
                </div>
                <div class="card-body p-0"><div class="pronosticos-scroll w-100">
                    <table class="table table-sm table-hover mb-0" style="font-size:.82rem;" id="<?= $t['pre'] ?>tabla-pronostico"><thead></thead><tbody></tbody></table>
                </div></div>
            </div>

            <div class="card border-0 shadow-sm rounded-3 d-none" id="<?= $t['pre'] ?>card-precision">
                <div class="card-header bg-white py-2 px-3 border-bottom">
                    <div class="fw-bold" style="font-size:.95rem;">¿Qué tan bien habría acertado?</div>
                    <div class="small text-muted" id="<?= $t['pre'] ?>precision-txt"></div>
                </div>
                <div class="card-body p-0"><div class="pronosticos-scroll w-100">
                    <table class="table table-sm table-hover mb-0" style="font-size:.82rem;" id="<?= $t['pre'] ?>tabla-precision"><thead></thead><tbody></tbody></table>
                </div></div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (isset($ver['temporadas'])): ?>
        <div class="tab-pane fade<?= $inicial === 'temporadas' ? ' show active' : '' ?>" id="pr-tab-temporadas" role="tabpanel">
            <div id="pr-temp-mensaje"></div>
            <div class="card border-0 shadow-sm rounded-3 d-none" id="pr-card-temporadas">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <?= $exportar('temporadas') ?>
                    <div class="pr-leyenda d-flex flex-wrap gap-3">
                        <span><span class="pr-marca" style="height:10px;background:#84b9f3;"></span>Vendió más de lo normal</span>
                        <span><span class="pr-marca" style="height:10px;background:#efefef;"></span>Normal</span>
                        <span><span class="pr-marca" style="height:10px;background:#f5a3a3;"></span>Vendió menos de lo normal</span>
                    </div>
                </div>
                <div class="card-body p-0"><div class="pronosticos-scroll w-100">
                    <table class="table table-sm mb-0 pr-mapa" style="font-size:.82rem;" id="pr-tabla-temporadas"><thead></thead><tbody></tbody></table>
                </div></div>
            </div>
        </div>
        <?php endif; ?>

        <?php foreach (array_keys($listas) as $p): ?>
        <div class="tab-pane fade<?= $inicial === $p ? ' show active' : '' ?>" id="pr-tab-<?= $p ?>" role="tabpanel">
            <div id="pr-<?= $p ?>-mensaje"></div>
            <div class="card border-0 shadow-sm rounded-3 d-none" id="pr-<?= $p ?>-card">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <?= $exportar($p) ?>
                        <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtrar por lectura" id="pr-<?= $p ?>-lecturas"></div>
                    </div>
                    <small class="text-muted fw-medium" id="pr-<?= $p ?>-cuenta"></small>
                </div>
                <div class="card-body p-0"><div class="pronosticos-scroll w-100">
                    <table class="table table-sm table-hover mb-0" style="font-size:.82rem;" id="pr-<?= $p ?>-tabla"><thead></thead><tbody></tbody></table>
                </div></div>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if (isset($ver['nomina'])): ?>
        <div class="tab-pane fade<?= $inicial === 'nomina' ? ' show active' : '' ?>" id="pr-tab-nomina" role="tabpanel">
            <div id="pr-nomina-mensaje"></div>
            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="pr-nomina-card-grafico">
                <div class="card-header bg-white border-bottom-0 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="fw-bold" style="font-size:.95rem;">Costo de la nómina por mes</span>
                    <div class="pr-leyenda d-flex flex-wrap gap-3">
                        <span><span class="pr-marca" style="height:10px;background:#257de0;"></span>Sueldos e ingresos</span>
                        <span><span class="pr-marca" style="height:10px;background:#f47230;"></span>IESS de la empresa</span>
                        <span><span class="pr-marca" style="height:10px;background:#00b894;"></span>Décimos</span>
                        <span><span class="pr-marca" style="height:12px;width:1px;border-left:2px dashed #6c757d;"></span>Desde aquí, estimado</span>
                    </div>
                </div>
                <div class="card-body pt-0">
                    <div class="pr-grafico"><canvas id="pr-nomina-canvas" role="img" aria-label="Costo de la nómina por mes; los valores están en las tablas siguientes"></canvas></div>
                </div>
            </div>
            <?php foreach ([
                'nomina'  => ['Cuánto costará cada mes', ''],
                'decimos' => ['Próximos décimos', 'Si aún no ha apartado nada, divida el valor para los meses que faltan.'],
                'roles'   => ['Lo que costaron los roles pasados', 'Roles mensuales de producción, sin contar los anulados ni los borradores.'],
            ] as $k => [$tituloCard, $ayuda]): ?>
            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="pr-nomina-card-<?= $k ?>">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <div class="fw-bold" style="font-size:.95rem;"><?= $tituloCard ?></div>
                        <?php if ($ayuda !== ''): ?><div class="small text-muted"><?= $ayuda ?></div><?php endif; ?>
                    </div>
                    <?= $k === 'nomina' ? $exportar('nomina') : '' ?>
                </div>
                <div class="card-body p-0"><div class="pronosticos-scroll w-100">
                    <table class="table table-sm table-hover mb-0" style="font-size:.82rem;" id="pr-nomina-tabla-<?= $k ?>"><thead></thead><tbody></tbody></table>
                </div></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?= ColumnasReporte::modal($rutaModulo) ?>

<?php if ($inicial !== ''): ?>
<script>window.PRONOSTICOS = <?= json_encode(['url' => rtrim($base, '/') . '/' . $rutaModulo, 'lecturas' => $lecturas], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="<?= $base ?>/js/modulos/pronosticos.js?v=<?= asset_ver('/js/modulos/pronosticos.js') ?>"></script>
<?php endif; ?>
