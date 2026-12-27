<?php
/**
 * Mis Finanzas: finanzas personales del usuario en sesión.
 * Los datos los pinta public/js/modulos/mis_finanzas.js. Manual: docs/manual/modulos/mis-finanzas.md
 *
 * @var array $perm
 * @var string $rutaModulo
 * @var bool $disponible      false si aún no se aplicó el SQL
 * @var bool $conEnlaces      false si falta el SQL de la fase 2
 * @var array $categorias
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
$columnas = ['fecha' => 'Fecha', 'tipo' => 'Tipo', 'categoria' => 'Categoría', 'descripcion' => 'Descripción', 'tarjeta' => 'Tarjeta', 'monto' => 'Valor'];
$puedeGuardar = $perm['crear'] || $perm['actualizar'];
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<style>
    .mfin-tabs { flex-wrap:nowrap; overflow-x:auto; overflow-y:hidden; }
    .mfin-tabs .nav-link { font-weight:600; font-size:.9rem; white-space:nowrap; }
    .mfin-tabs .nav-link.active { border-bottom:3px solid var(--bs-primary); }
    #modulo-mis-finanzas .mfin-scroll { overflow-x:auto; max-height:none !important; height:auto !important; overflow-y:visible !important; }
    .mfin-luz { width:56px; height:56px; border-radius:50%; flex:0 0 56px; display:flex; align-items:center; justify-content:center; font-size:1.6rem; color:#fff; }
    .mfin-cifra { font-size:1.35rem; font-weight:700; line-height:1.2; }
    .mfin-fila { cursor:pointer; }
    .mfin-barra { height:7px; }
    .mfin-num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
</style>
<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="container-fluid pt-0 pb-4 px-2 px-md-3" id="modulo-mis-finanzas">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-2 text-success"></i>Mis Finanzas
            <i class="bi bi-lock-fill text-muted small ms-1" title="Solo usted ve esta información. Ni el administrador ni el superadministrador la ven en el sistema." role="img" aria-label="Información privada"></i></h5>
        <?php if ($disponible && $perm['crear']): ?>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm px-3" data-mf="nuevo" data-tipo="ingreso"><i class="bi bi-plus-lg me-1"></i>Ingreso</button>
            <button type="button" class="btn btn-danger btn-sm px-3" data-mf="nuevo" data-tipo="gasto"><i class="bi bi-dash-lg me-1"></i>Gasto</button>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$disponible): ?>
        <div class="alert alert-warning">Falta aplicar en la base de datos el archivo <code>database/2026-12-27_mis_finanzas.sql</code>.</div>
    <?php else: ?>
    <ul class="nav nav-tabs mfin-tabs mb-3" id="mfTabs" role="tablist">
        <?php $pestanas = ['situacion' => ['bi-speedometer2', 'Mi situación'], 'movimientos' => ['bi-list-ul', 'Movimientos'], 'deudas' => ['bi-credit-card', 'Deudas'],
            'simulador' => ['bi-question-circle', '¿Qué pasa si…?'], 'proximos' => ['bi-graph-up', 'Próximos meses']] + ($conEnlaces ? ['enlaces' => ['bi-link-45deg', 'Enlaces']] : []);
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

        <div class="tab-pane fade" id="mfPane-movimientos" role="tabpanel" aria-labelledby="mfTab-movimientos">
            <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="mfFijosCard">
                <div class="card-header bg-white py-2 px-3 fw-bold small"><i class="bi bi-arrow-repeat me-1 text-primary"></i>Se repiten cada mes</div>
                <div class="card-body p-0"><div class="mfin-scroll"><table class="table table-sm table-hover mb-0 small"><tbody id="mfFijos"></tbody></table></div></div>
            </div>
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <input type="search" id="mfBuscar" class="form-control form-control-sm" style="width:240px;" maxlength="200" placeholder="Buscar categoría o descripción" aria-label="Buscar">
                        <select id="mfMes" class="form-select form-select-sm" style="width:155px;" aria-label="Mes"><option value="">Todos los meses</option></select>
                        <select id="mfTipo" class="form-select form-select-sm" style="width:150px;" aria-label="Tipo">
                            <option value="">Todos</option>
                            <?php foreach ($tipos as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                        </select>
                        <div class="btn-group btn-group-sm">
                            <?= PreferenciasHelper::renderDropdownColumnas($columnas, $vistaConfig, $rutaModulo) ?>
                            <a id="mfPdf" href="<?= $e($url) ?>/export-pdf" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                            <a id="mfExcel" href="<?= $e($url) ?>/export-excel" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i></a>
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
                    <table class="table table-hover table-sm mb-0" style="font-size:.85rem;">
                        <thead class="table-light"><tr>
                            <?php foreach ($columnas as $k => $t): ?>
                            <th class="sortable-header text-nowrap<?= $k === 'monto' ? ' text-end pe-3' : '' ?><?= $k === 'fecha' ? ' ps-3' : '' ?>" role="button" data-sort="<?= $k ?>" data-col="<?= $k ?>"><?= $t ?> <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <?php endforeach; ?>
                        </tr></thead>
                        <tbody id="mfFilas"></tbody>
                    </table>
                </div></div>
                <div class="card-footer bg-white small d-flex flex-wrap gap-3 px-3 py-2" id="mfTotales"></div>
            </div>
        </div>

        <div class="tab-pane fade" id="mfPane-deudas" role="tabpanel" aria-labelledby="mfTab-deudas"></div>

        <div class="tab-pane fade" id="mfPane-simulador" role="tabpanel" aria-labelledby="mfTab-simulador">
            <div class="row g-3">
                <div class="col-lg-4">
                    <form id="mfSimForm" class="card border-0 shadow-sm rounded-3" autocomplete="off">
                        <div class="card-body">
                            <p class="small text-muted mb-3">Consulte antes de decidir. Nada se guarda mientras usted no lo confirme.</p>
                            <div class="mb-2">
                                <label class="<?= $lbl ?>" for="mfSimTipo">¿Qué pasa si…?</label>
                                <select id="mfSimTipo" name="tipo" class="form-select form-select-sm">
                                    <?php foreach ($consultas as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2" data-sim="compra prestamo">
                                <label class="<?= $lbl ?>" for="mfSimNombre">¿Qué es?</label>
                                <input id="mfSimNombre" class="form-control form-control-sm" maxlength="80" placeholder="Bicicleta">
                            </div>
                            <div class="mb-2">
                                <label class="<?= $lbl ?>" for="mfSimMonto" id="mfSimMontoLbl">¿Cuánto cuesta?</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfSimMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div>
                            </div>
                            <div class="row g-2 mb-2" data-sim="compra prestamo">
                                <div class="col-6"><label class="<?= $lbl ?>" for="mfSimPlazo">Cuotas (meses)</label>
                                    <input id="mfSimPlazo" name="plazo" type="number" min="1" max="360" value="6" inputmode="numeric" class="form-control form-control-sm"></div>
                                <div class="col-6"><label class="<?= $lbl ?>" for="mfSimTasa">Interés anual %</label>
                                    <input id="mfSimTasa" name="tasa" type="number" step="0.01" min="0" max="100" inputmode="decimal" class="form-control form-control-sm" placeholder="0"></div>
                            </div>
                            <div class="mb-2 d-none" id="mfSimIngresoCaja">
                                <label class="<?= $lbl ?>" for="mfSimIngreso">¿Cuánto gana al mes?</label>
                                <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfSimIngreso" name="ingreso" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control"></div>
                                <div class="form-text">Aún no ha anotado sus ingresos. Se usa solo para esta consulta.</div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm w-100 mt-2"><i class="bi bi-calculator me-1"></i>Ver qué pasaría</button>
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
    <!-- Documentos de un enlace -->
    <div class="modal fade" id="mfModalDocs" tabindex="-1" aria-labelledby="mfDocsTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header py-2"><h6 class="modal-title fw-bold" id="mfDocsTitulo"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="search" id="mfDocsBuscar" class="form-control form-control-sm mb-2" maxlength="100" placeholder="Buscar por nombre o número" aria-label="Buscar documento">
                <div class="mfin-scroll"><table class="table table-sm small mb-0 align-middle"><thead><tr><th>Cuenta</th><th>Fecha</th><th>Documento</th><th class="text-end">Total</th><th>Categoría</th></tr></thead><tbody id="mfDocsFilas"></tbody></table></div>
                <div class="form-text">Se muestran los 60 más recientes. Use el buscador para encontrar otros.</div>
            </div>
        </div></div>
    </div>
    <?php endif; ?>

    <?php if ($puedeGuardar): ?>
    <!-- Ingreso o gasto -->
    <div class="modal fade" id="mfModalMov" tabindex="-1" aria-labelledby="mfMovTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="mfMovForm" autocomplete="off">
            <div class="modal-header py-2"><h6 class="modal-title fw-bold" id="mfMovTitulo"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id"><input type="hidden" name="tipo">
                <div class="row g-2">
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfMovMonto">Valor *</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfMovMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfMovFecha">Fecha *</label>
                        <input id="mfMovFecha" name="fecha" type="date" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" required></div>
                    <div class="col-12"><label class="<?= $lbl ?>" for="mfMovCat" id="mfMovCatLbl"></label>
                        <select id="mfMovCat" name="id_categoria" class="form-select form-select-sm" required></select></div>
                    <div class="col-12 d-none" id="mfCatNueva"><div class="border rounded p-2 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col"><label class="<?= $lbl ?>" for="mfCatNombre">Nombre de la categoría</label><input id="mfCatNombre" class="form-control form-control-sm" maxlength="60"></div>
                            <div class="col" id="mfCatClaseCaja"><label class="<?= $lbl ?>" for="mfCatClase">Este gasto…</label>
                                <select id="mfCatClase" class="form-select form-select-sm"><?php foreach ($clases as $k => $t): ?><option value="<?= $e($k) ?>"<?= $k === 'ajustable' ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
                            <div class="col-auto"><button type="button" class="btn btn-outline-primary btn-sm" data-mf="crear-categoria">Crear</button></div>
                        </div></div></div>
                    <div class="col-12"><label class="<?= $lbl ?>" for="mfMovDesc">Descripción</label>
                        <input id="mfMovDesc" name="descripcion" class="form-control form-control-sm" maxlength="200" placeholder="Opcional"></div>
                    <div class="col-12" id="mfMovTarjetaCaja"><label class="<?= $lbl ?>" for="mfMovTarjeta">¿Con qué lo pagó?</label>
                        <select id="mfMovTarjeta" name="id_tarjeta" class="form-select form-select-sm"></select></div>
                    <div class="col-12" id="mfMovRepetirCaja"><div class="form-check form-switch mt-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="mfMovRepetir" name="repetir" value="1">
                        <label class="form-check-label small" for="mfMovRepetir">Se repite cada mes</label></div></div>
                </div>
            </div>
            <div class="modal-footer py-2 justify-content-between">
                <div><?php if ($perm['eliminar']): ?><button type="button" class="btn btn-outline-danger btn-sm" id="mfMovEliminar" data-mf="eliminar-mov"><i class="bi bi-trash me-1"></i>Eliminar</button><?php endif; ?></div>
                <div class="d-flex gap-2"><button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary btn-sm">Guardar</button></div>
            </div>
        </form></div>
    </div>

    <!-- Confirmar un pendiente o registrar un pago -->
    <div class="modal fade" id="mfModalPago" tabindex="-1" aria-labelledby="mfPagoTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content" id="mfPagoForm" autocomplete="off">
            <div class="modal-header py-2"><h6 class="modal-title fw-bold" id="mfPagoTitulo"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id"><input type="hidden" name="periodo">
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfPagoMonto">Valor *</label>
                    <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfPagoMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                <div><label class="<?= $lbl ?>" for="mfPagoFecha">Fecha *</label><input id="mfPagoFecha" name="fecha" type="date" max="<?= date('Y-m-d') ?>" class="form-control form-control-sm" required></div>
                <div class="form-text" id="mfPagoNota"></div>
            </div>
            <div class="modal-footer py-2 justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="mfPagoOmitir" data-mf="omitir">Este mes no</button>
                <button type="submit" class="btn btn-primary btn-sm ms-auto">Guardar</button>
            </div>
        </form></div>
    </div>

    <!-- Fijo de cada mes -->
    <div class="modal fade" id="mfModalFijo" tabindex="-1" aria-labelledby="mfFijoTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content" id="mfFijoForm" autocomplete="off">
            <div class="modal-header py-2"><h6 class="modal-title fw-bold" id="mfFijoTitulo"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfFijoMonto">Valor de cada mes *</label>
                    <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfFijoMonto" name="monto" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control" required></div></div>
                <div class="mb-2"><label class="<?= $lbl ?>" for="mfFijoDia">Día del mes *</label><input id="mfFijoDia" name="dia" type="number" min="1" max="31" inputmode="numeric" class="form-control form-control-sm" required></div>
                <div><label class="<?= $lbl ?>" for="mfFijoDesc">Descripción</label><input id="mfFijoDesc" name="descripcion" class="form-control form-control-sm" maxlength="200"></div>
            </div>
            <div class="modal-footer py-2 justify-content-between">
                <button type="button" class="btn btn-outline-danger btn-sm" data-mf="terminar-fijo">Ya no se repite</button>
                <button type="submit" class="btn btn-primary btn-sm">Guardar</button>
            </div>
        </form></div>
    </div>

    <!-- Deuda -->
    <div class="modal fade" id="mfModalDeuda" tabindex="-1" aria-labelledby="mfDeudaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="mfDeudaForm" autocomplete="off">
            <div class="modal-header py-2"><h6 class="modal-title fw-bold" id="mfDeudaTitulo"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="row g-2">
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaTipo">Tipo *</label>
                        <select id="mfDeudaTipo" name="tipo" class="form-select form-select-sm"><?php foreach ($tiposDeuda as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaNombre">Nombre *</label><input id="mfDeudaNombre" name="nombre" class="form-control form-control-sm" maxlength="80" placeholder="Banco, tarjeta o almacén" required></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaSaldo">¿Cuánto debe hoy? *</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaSaldo" name="saldo" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" required></div></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaTasa">Interés anual %</label><input id="mfDeudaTasa" name="tasa" type="number" step="0.01" min="0" max="100" inputmode="decimal" class="form-control form-control-sm" placeholder="Si no lo sabe, déjelo vacío"></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaCuota" id="mfDeudaCuotaLbl">Cuota mensual</label>
                        <div class="input-group input-group-sm"><span class="input-group-text">$</span><input id="mfDeudaCuota" name="cuota" type="number" step="0.01" min="0.01" inputmode="decimal" class="form-control"></div></div>
                    <div class="col-6" id="mfDeudaPlazoCaja"><label class="<?= $lbl ?>" for="mfDeudaPlazo">o cuotas que faltan</label><input id="mfDeudaPlazo" name="plazo" type="number" min="1" max="360" inputmode="numeric" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="<?= $lbl ?>" for="mfDeudaPago">Próximo pago *</label><input id="mfDeudaPago" name="proximo_pago" type="date" class="form-control form-control-sm" required></div>
                </div>
                <div class="form-text mt-2" id="mfDeudaNota"></div>
            </div>
            <div class="modal-footer py-2 justify-content-between">
                <div><?php if ($perm['eliminar']): ?><button type="button" class="btn btn-outline-danger btn-sm" id="mfDeudaEliminar" data-mf="eliminar-deuda"><i class="bi bi-trash me-1"></i>Eliminar</button><?php endif; ?></div>
                <div class="d-flex gap-2"><button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary btn-sm">Guardar</button></div>
            </div>
        </form></div>
    </div>
    <?php endif; ?>

    <script>window.MIS_FINANZAS = <?= json_encode([
        'url' => $url, 'hoy' => date('Y-m-d'), 'categorias' => $categorias, 'orden' => json_decode($ordenJson, true),
        'perm' => ['crear' => (bool) $perm['crear'], 'actualizar' => (bool) $perm['actualizar'], 'eliminar' => (bool) $perm['eliminar']],
        'tipos' => $tipos, 'tiposDeuda' => $tiposDeuda, 'enlaces' => $conEnlaces,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
    <script src="<?= $base ?>/js/modulos/mis_finanzas.js?v=<?= asset_ver('/js/modulos/mis_finanzas.js') ?>"></script>
    <?php endif; ?>
</div>
