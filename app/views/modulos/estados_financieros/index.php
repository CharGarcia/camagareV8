<?php
/** @var string $titulo */
/** @var string $rutaModulo */
/** @var string $fechaInicio */
/** @var string $fechaFin */
/** @var array $aniosDisponibles */
/** @var array $centrosCosto */
/** @var array $proyectos */
/** @var array $perm */
/** @var bool $hayGrupoRuc */
/** @var array<int,string> $establecimientosRuc id_empresa => "001 - Nombre" (vacío si el RUC tiene uno solo) */
/** @var int $idEmpresaActual */
$establecimientosRuc = $establecimientosRuc ?? [];
$idEmpresaActual = (int) ($idEmpresaActual ?? 0);

$base = BASE_URL;
$urlBaseReporte = rtrim($base, '/') . '/' . ltrim($rutaModulo ?? '', '/');
$urlBaseActivosFijos = rtrim($base, '/') . '/modulos/activos-fijos';
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<style>
    /* Tarjeta de control fija arriba (app.css) y el reporte debajo, libre hacia abajo: hace scroll la
       página, no un contenedor interno. El .ef-scroll solo da el scroll horizontal si no cabe. */
    .ef-scroll { overflow-x: auto; }
    #formFiltros .form-select,
    #formFiltros .form-control,
    #formFiltros .btn { height: 28px; font-size: .75rem; }
    @media (max-width: 767.98px) {
        #modulo-estados-financieros .ef-scroll { max-height: none !important; height: auto !important; overflow-y: visible !important; }
    }
</style>
<div id="ef-depreciacion-warning"></div>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-estados-financieros">

    <!-- ── Tarjeta de control fija (título + filtros + indicadores) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-bar-chart-line me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($esSociedad)): // Datos societarios: base de los documentos de la Superintendencia ?>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="DS_abrir()" title="Datos de la compañía, socios y administradores (documentos de la Superintendencia de Compañías)">
                    <i class="bi bi-people"></i><span class="d-none d-md-inline ms-1">Datos societarios</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="PA_abrir()" title="Paquete anual para la Superintendencia de Compañías: estados comparativos y notas">
                    <i class="bi bi-journal-check"></i><span class="d-none d-md-inline ms-1">Presentación anual</span>
                </button>
                <?php endif; ?>
                <?php if (!empty($permAsientos['crear'])): // Asiento manual de ajuste (origen «Ajuste desde Estados Financieros») ?>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnEfNuevoAsiento" onclick="EF_nuevoAsiento()" title="Registrar un asiento de ajuste a mano, con la fecha final del período">
                    <i class="bi bi-journal-plus"></i><span class="d-none d-md-inline ms-1">Nuevo asiento</span>
                </button>
                <?php endif; ?>
                <?php if (!empty($puedeAsistenteIa)): // Asistente de ajustes con IA (fase 1: diagnóstico, solo lectura) ?>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="EIA_abrir()" title="Pregúntele a la IA por qué un saldo, un descuadre o un control no está bien">
                    <i class="bi bi-stars"></i><span class="d-none d-md-inline ms-1">Asistente IA</span>
                </button>
                <?php endif; ?>
                <?php // «Personalizar»: columnas, orientación del PDF y filtros visibles (usuario y, niveles 2-3, empresa). ?>
                <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
            </div>
        </div>
        <div class="card-body p-3">
            <form id="formFiltros" class="d-flex flex-wrap align-items-start gap-2" onsubmit="event.preventDefault(); generarReporte();">
                <div style="width:250px;">
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo de Reporte</label>
                    <select class="form-select form-select-sm shadow-none border" id="tipo_reporte" name="tipo_reporte" onchange="setTipoReporte(this.value)">
                        <option value="situacion">Estado de Situación Financiera</option>
                        <option value="resultados">Estado de Resultados</option>
                        <option value="situacion_periodos">Estado de Situación Financiera por Periodos</option>
                        <option value="resultados_periodos">Estado de Resultados por Periodos</option>
                        <option value="patente">Patente municipal y 1,5 por mil</option>
                    </select>
                </div>
                <?php if (count($establecimientosRuc) > 1): ?>
                <div style="width:240px;">
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;" for="filtro_establecimiento">Establecimiento</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_establecimiento" onchange="EF_cambiarEstablecimiento()">
                        <?php foreach ($establecimientosRuc as $idEst => $etiquetaEst): ?>
                            <option value="<?= (int) $idEst ?>" <?= (int) $idEst === $idEmpresaActual ? 'selected' : '' ?>><?= htmlspecialchars($etiquetaEst) ?></option>
                        <?php endforeach; ?>
                        <option value="todos">Todos los establecimientos</option>
                    </select>
                </div>
                <?php endif; ?>
                <div style="width:130px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'nivel') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Nivel</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_nivel">
                        <option value="5">Nivel 5 (Todos)</option>
                        <option value="4">Nivel 4</option>
                        <option value="3">Nivel 3</option>
                        <option value="2">Nivel 2</option>
                        <option value="1">Nivel 1</option>
                    </select>
                </div>
                <div style="width:90px;">
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_anio" onchange="CMG_fechasDesdeMeses()">
                        <?php foreach ($aniosDisponibles as $anio): ?>
                            <option value="<?= $anio ?>"><?= $anio ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php
                $mesesDiv = 'style="width:115px;"';
                $mesesLabel = 'class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"';
                require MVC_APP . '/views/partials/periodo_meses.php';
                ?>
                <div style="width:160px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'centro_costo') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">C. Costo</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_centro_costo">
                        <option value="">Todos</option>
                        <?php foreach ($centrosCosto ?? [] as $cc): ?>
                            <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['codigo'] . ' - ' . $cc['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="width:160px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'proyecto') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Proyecto</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_proyecto">
                        <option value="">Todos</option>
                        <?php foreach ($proyectos ?? [] as $py): ?>
                            <option value="<?= $py['id'] ?>"><?= htmlspecialchars($py['codigo'] . ' - ' . $py['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <!-- Fechas juntas: si no caben en la fila, saltan juntas a la siguiente. -->
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div style="width:120px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Inicio</label>
                        <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_inicio" name="fecha_inicio" value="<?= htmlspecialchars($fechaInicio) ?>" required>
                    </div>
                    <div style="width:120px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Fin</label>
                        <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_fin" name="fecha_fin" value="<?= htmlspecialchars($fechaFin) ?>" required>
                    </div>
                </div>
                <!-- Solo en «Patente municipal y 1,5 por mil» (estados_financieros_patente.js). -->
                <div class="d-none flex-wrap align-items-start gap-2" id="ef-patente-campos">
                    <div style="width:140px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;" for="ef-patente-contingentes" title="El sistema no lleva pasivos contingentes: si la empresa los tiene, escriba el valor para restarlo de la base del 1,5 por mil">Pasivos contingentes</label>
                        <input type="number" min="0" step="0.01" class="form-control form-control-sm shadow-none border text-end" id="ef-patente-contingentes" value="0">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">&nbsp;</label>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="EF_patenteTablaAbrir()" title="Tramos de patrimonio de la ordenanza de su cantón"><i class="bi bi-table me-1"></i>Tabla de la patente</button>
                    </div>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores del reporte mostrado a la izquierda (los llena EF_actualizarStats() al
             generar) y el botón a la derecha. «Mostrar» envía el formulario con form="…". -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats" id="ef-stats-row">
                <?php foreach ([['bi-graph-up', 'primary'], ['bi-graph-down', 'danger'], ['bi-bank', 'info'], ['bi-check2-circle', 'success']] as $i => [$icono, $color]): ?>
                <div class="cmg-control-card__stat">
                    <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>" id="ef-stat-icono-<?= $i + 1 ?>"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="ef-stat-valor-<?= $i + 1 ?>">—</div>
                        <div class="cmg-control-card__stat-label" id="ef-stat-label-<?= $i + 1 ?>"><?= ['Activos', 'Pasivos', 'Patrimonio', 'Cuadre'][$i] ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="submit" form="formFiltros" class="btn btn-primary btn-sm px-3 shadow-sm" id="btnGenerar" style="width:110px;">
                    <i class="bi bi-search me-1"></i>Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Reporte ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="btn-group btn-group-sm flex-wrap" id="ef-botones-archivos">
                    <button type="button" class="btn btn-outline-danger" title="Descargar PDF" onclick="exportar('pdf')">
                        <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                    </button>
                    <?php if (!empty($perm['actualizar'])): // Usa la firma electrónica de la empresa ?>
                    <button type="button" class="btn btn-outline-danger" title="Descargar PDF con firma electrónica" onclick="EF_pdfFirmado()">
                        <i class="bi bi-pen"></i><span class="d-none d-md-inline"> PDF firmado</span>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-success" title="Descargar Excel" onclick="exportar('excel')">
                        <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-export-periodo-unico" title="Descargar Formato SRI" onclick="exportar('sri')">
                        <i class="bi bi-file-earmark-code"></i><span class="d-none d-md-inline"> Renta SRI</span>
                    </button>
                    <?php if (!empty($esSociedad)): // Supercias: solo sociedades (según el RUC de la empresa) ?>
                    <button type="button" class="btn btn-outline-info btn-export-periodo-unico" title="Descargar Supercias ESF" onclick="exportar('supercias_esf')">
                        <i class="bi bi-bank"></i><span class="d-none d-md-inline"> Supercias ESF</span>
                    </button>
                    <button type="button" class="btn btn-outline-info btn-export-periodo-unico" title="Descargar Supercias ERI" onclick="exportar('supercias_eri')">
                        <i class="bi bi-bank"></i><span class="d-none d-md-inline"> Supercias ERI</span>
                    </button>
                    <button type="button" class="btn btn-outline-info btn-export-periodo-unico" title="Estado de Cambios en el Patrimonio (Supercias ECP): ver la matriz y descargar el TXT" onclick="verEcp()">
                        <i class="bi bi-grid-3x3"></i><span class="d-none d-md-inline"> Supercias ECP</span>
                    </button>
                    <button type="button" class="btn btn-outline-info btn-export-periodo-unico" title="Estado de Flujos de Efectivo (Supercias EFE): ver el detalle y descargar el TXT" onclick="verEfe()">
                        <i class="bi bi-cash-stack"></i><span class="d-none d-md-inline"> Supercias EFE</span>
                    </button>
                    <button type="button" class="btn btn-outline-warning btn-export-periodo-unico" title="Revisar qué falta configurar para que los archivos Supercias salgan completos y cuadrados" onclick="revisarSupercias()">
                        <i class="bi bi-clipboard2-check"></i><span class="d-none d-md-inline"> Revisar Supercias</span>
                    </button>
                    <?php endif; ?>
                    <!-- «Comparar»: los módulos contra la contabilidad en las fechas de los filtros
                         (estados_financieros_cuadre.js → EF_compararMenu). -->
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false"
                                id="ef-btn-comparar" title="Comparar los módulos (ventas, compras, cartera, bancos, inventario…) con la contabilidad, mes a mes">
                            <i class="bi bi-arrow-left-right"></i><span class="d-none d-md-inline"> Comparar</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm small" id="ef-menu-comparar" style="min-width:280px;">
                            <li id="ef-comparar-aviso" class="d-none"><div class="px-3 py-2 small text-warning" style="max-width:320px; white-space:normal;"></div></li>
                            <li><h6 class="dropdown-header">Estado de Resultados <span class="fw-normal">(movimiento del período)</span></h6></li>
                            <?php foreach ([
                                ['ventas', 'mensual', 'bi-receipt', 'Ventas vs. Ingresos'],
                                ['costo_ventas', 'mensual', 'bi-box-seam', 'Costo de ventas vs. Kardex'],
                                ['gastos_compras', 'mensual', 'bi-cart', 'Compras vs. Gastos'],
                                null,
                                ['bancos', 'saldos', 'bi-bank', 'Bancos'],
                                ['caja', 'saldos', 'bi-cash-coin', 'Caja'],
                                ['tarjetas', 'saldos', 'bi-credit-card', 'Tarjetas por liquidar'],
                                ['cxc', 'saldos', 'bi-person-lines-fill', 'Cuentas por Cobrar'],
                                ['inventario', 'saldos', 'bi-boxes', 'Inventarios'],
                                ['anticipos_proveedores', 'saldos', 'bi-box-arrow-up-right', 'Anticipos a Proveedores'],
                                ['activos_costo', 'saldos', 'bi-building', 'Activos Fijos (costo)'],
                                ['activos_depreciacion', 'saldos', 'bi-graph-down', 'Depreciación acumulada'],
                                ['cxp', 'saldos', 'bi-truck', 'Cuentas por Pagar'],
                                ['anticipos_clientes', 'saldos', 'bi-box-arrow-in-down-left', 'Anticipos de Clientes'],
                            ] as $op): ?>
                                <?php if ($op === null): ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header">Estado de Situación <span class="fw-normal">(saldo al cierre de cada mes)</span></h6></li>
                                <?php else: ?>
                            <li><button type="button" class="dropdown-item" data-ef-comparar="<?= $op[0] ?>" data-ef-tipo="<?= $op[1] ?>"><i class="bi <?= $op[2] ?> me-2 text-muted"></i><?= htmlspecialchars($op[3]) ?></button></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <?php if (!empty($hayGrupoRuc)): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="verConsolidadoRuc()">
                        <i class="bi bi-diagram-3 me-1"></i>Consolidado por RUC
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="ef-scroll w-100 p-3" style="min-height: 400px;">
                <div id="loader-reporte" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="text-muted mt-2 small">Generando reporte...</p>
                </div>
                <div id="content-reporte">
                    <p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Seleccione el rango de fechas y presione Mostrar.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Consolidado por RUC -->
<div class="modal fade" id="modalConsolidadoRuc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-diagram-3 text-primary me-2"></i>Consolidado por RUC</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="loader-consolidado" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                </div>
                <div id="content-consolidado" class="d-none">
                    <div id="aviso-periodos-consolidado"></div>
                    <p class="text-muted small mb-3"><i class="bi bi-info-circle me-1"></i>El <strong>Total General Consolidado</strong> es un solo Estado de Situación Financiera / Resultados para todo el RUC: cada concepto mapeado en <a href="<?= $base ?>/modulos/balances-consolidados" target="_blank">Balances Consolidados</a> aparece una sola vez (sumado, o con un valor único si así se configuró — ej. Capital), y cada cuenta que no está mapeada se lista por su propio establecimiento. Nada se cuenta dos veces.</p>

                    <h6 class="fw-bold small text-uppercase text-muted">Total General Consolidado — Situación Financiera</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered mb-0" id="tabla-tg-situacion">
                            <thead class="table-light"><tr><th>Concepto</th><th>Origen</th><th class="text-end" style="width:140px">Valor</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted">Total General Consolidado — Resultados</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered mb-0" id="tabla-tg-resultados">
                            <thead class="table-light"><tr><th>Concepto</th><th>Origen</th><th class="text-end" style="width:140px">Valor</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted">Detalle de conceptos consolidados (cómo se armó cada valor del Total General)</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered mb-0" id="tabla-consolidado-grupos">
                            <thead class="table-light"><tr><th>Concepto</th><th>Tipo</th><th class="text-end">Saldo</th><th>Detalle por establecimiento</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <h6 class="fw-bold small text-uppercase text-muted">Totales por establecimiento (referencia — sin consolidar)</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="tabla-consolidado-estab">
                            <thead class="table-light"><tr>
                                <th>Establecimiento</th><th class="text-end">Activos</th><th class="text-end">Pasivos</th>
                                <th class="text-end">Patrimonio</th><th class="text-end">Ingresos</th><th class="text-end">Costos</th>
                                <th class="text-end">Gastos</th><th class="text-end">Utilidad Neta</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: vista previa del Estado de Cambios en el Patrimonio (Supercias ECP) -->
<div class="modal fade" id="modalEcp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-ecp modal-fullscreen-xl-down modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-grid-3x3 text-info me-2"></i>Estado de Cambios en el Patrimonio (Supercias ECP)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="loader-ecp" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                </div>
                <div id="content-ecp" class="d-none">
                    <p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i>
                        Cada <strong>columna</strong> es el componente del patrimonio que tiene asignado la cuenta (campo <em>Supercias ECP Columna</em>).
                        <strong>990101</strong> es el saldo de apertura del rango, las filas <strong>9902xx</strong> son los movimientos del año
                        (en la fila fijada en la cuenta o en la fila por defecto de su columna) y <strong>990210</strong> es el resultado del ejercicio del balance.
                        La fila <strong>99</strong> sale de la fórmula del casillero (normalmente el ESF); la fila <em>Diferencia</em> compara 99 con 9901 + 9902 y debe ser cero.
                    </p>
                    <div id="ecp-sin-mapeo" class="alert alert-warning py-2 small d-none"></div>
                    <div class="table-responsive mb-3" id="ecp-matriz-wrap"></div>
                    <h6 class="fw-bold small text-uppercase text-muted">Cuentas que alimentan el ECP</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="tabla-ecp-detalle">
                            <thead class="table-light"><tr>
                                <th>Cuenta</th><th>Nombre</th><th>Columna</th><th>Fila de cambios</th>
                                <th class="text-end">Saldo inicial</th><th class="text-end">Movimiento del año</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="exportar('supercias_ecp')"><i class="bi bi-download me-1"></i> Descargar TXT</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: vista previa del Estado de Flujos de Efectivo (Supercias EFE) -->
<div class="modal fade" id="modalEfe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-ecp modal-fullscreen-xl-down modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-cash-stack text-info me-2"></i>Estado de Flujos de Efectivo (Supercias EFE)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="loader-efe" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                </div>
                <div id="content-efe" class="d-none">
                    <p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i>
                        <strong>Método directo (95xx)</strong>: cada asiento que toca una cuenta de efectivo (ESF 10101) se reparte entre sus contrapartidas y cada una se clasifica por su casillero ESF/ERI. Entradas positivas, salidas negativas.
                        <strong>Conciliación (96 a 9820)</strong>: utilidad antes de impuestos del ERI, más depreciación, participación e impuesto, más la variación de las cuentas de capital de trabajo del ESF.
                        Lo que cae en <em>otros cobros / otros pagos</em> se marca en amarillo: conviene revisarlo.
                    </p>
                    <div id="efe-controles" class="row g-2 mb-3"></div>
                    <div id="efe-alerta" class="alert alert-warning py-2 small d-none"></div>
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <h6 class="fw-bold small text-uppercase text-muted">Casilleros</h6>
                            <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                                <table class="table table-sm table-bordered mb-0" id="tabla-efe-casilleros" style="font-size:.75rem;">
                                    <thead class="table-light"><tr><th>Código</th><th>Concepto</th><th class="text-end" style="width:130px">Valor</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <h6 class="fw-bold small text-uppercase text-muted">Asientos de efectivo y su clasificación</h6>
                            <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                                <table class="table table-sm table-bordered mb-0" id="tabla-efe-asientos" style="font-size:.72rem;">
                                    <thead class="table-light"><tr><th>Fecha</th><th>Asiento</th><th>Contrapartida</th><th>Casillero</th><th class="text-end" style="width:110px">Valor</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="exportar('supercias_efe')"><i class="bi bi-download me-1"></i> Descargar TXT</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: diagnóstico Supercias (qué falta configurar para los TXT) -->
<div class="modal fade" id="modalDiagSupercias" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-ecp modal-fullscreen-xl-down modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold"><i class="bi bi-clipboard2-check text-warning me-2"></i>Revisión Supercias</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="loader-diag" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                    <p class="text-muted small mt-2">Revisando cuentas, mapeos y cuadres del período...</p>
                </div>
                <div id="content-diag" class="d-none">
                    <div id="diag-resumen" class="d-flex flex-wrap gap-2 align-items-center mb-3"></div>
                    <div id="diag-hallazgos"></div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <span class="me-auto small text-muted" id="diag-pie"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="revisarSupercias()"><i class="bi bi-arrow-clockwise me-1"></i> Volver a revisar</button>
                <button type="button" class="btn btn-primary btn-sm d-none" id="btn-diag-descargar"><i class="bi bi-download me-1"></i> Descargar de todos modos</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: asientos que causan el descuadre del balance -->
<div class="modal fade" id="modalDescuadre" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold" id="tituloModalDescuadre"><i class="bi bi-search text-danger me-2"></i>¿Dónde está la diferencia?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="loader-descuadre" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                    <p class="text-muted small mt-2">Buscando los asientos que no cuadran...</p>
                </div>
                <div id="content-descuadre" class="d-none"></div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Libro Mayor Auxiliar -->
<div class="modal fade" id="modalMayor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow">
            <div class="modal-header bg-light py-2">
                <h5 class="modal-title fw-bold" id="tituloModalMayor"><i class="bi bi-journal-text text-primary me-2"></i> Mayor Auxiliar</h5>
                <div class="ms-auto me-2 d-flex gap-1">
                    <?php if (!empty($permAsientos['actualizar'])): // Reemplazar la cuenta en las líneas de este Mayor ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btnMayorReemplazar" onclick="EF_reemplazarCuentaMayor()" title="Cambiar esta cuenta por otra en las líneas de asiento de este Mayor">
                        <i class="bi bi-arrow-left-right"></i><span class="d-none d-md-inline ms-1">Reemplazar cuenta</span>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btnMayorAjustar" onclick="EF_ajustarCuentaMayor()" title="Registrar un asiento de ajuste con esta cuenta">
                        <i class="bi bi-journal-plus"></i><span class="d-none d-md-inline ms-1">Ajustar esta cuenta</span>
                    </button>
                </div>
                <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="loader-mayor" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Cargando...</span></div>
                    <p class="text-muted mt-2 small">Cargando movimientos...</p>
                </div>
                <div class="table-responsive" style="max-height: 65vh; overflow-y: auto;">
                    <table class="table table-sm table-hover table-bordered mb-0" id="tablaMayor" style="font-size: 0.85rem;">
                        <thead class="table-light text-center" style="position: sticky; top: 0; z-index: 1;">
                            <tr>
                                <th>Fecha</th>
                                <th>Asiento</th>
                                <th>Documento Ref.</th>
                                <th>Glosa</th>
                                <th>Debe</th>
                                <th>Haber</th>
                                <th>Saldo</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyMayor">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .tabla-reporte { width: 100%; border-collapse: collapse; font-family: 'Inter', sans-serif; font-size: 0.85rem; }
    .tabla-reporte th { padding: 8px 12px; background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; color: #495057; font-weight: 600; text-transform: uppercase; font-size: 0.75rem; }
    .tabla-reporte td { padding: 6px 12px; border-bottom: 1px solid #e9ecef; color: #212529; }
    .tabla-reporte tr:hover td { background-color: #f8f9fa; }
    /* Anchos: código y entidades de control al mínimo, valores compactos (1%: el ancho lo fija
       el contenido con nowrap), y la columna Cuenta se queda con todo el espacio restante. */
    .tabla-reporte th.th-codigo, .tabla-reporte th.th-ent-control, .tabla-reporte th.th-valor { width: 1%; white-space: nowrap; }
    /* Sin nowrap en la columna Cuenta: con «Personalizar» puede quedar como primera columna. */
    .tabla-reporte td.text-end, .tabla-reporte td.ef-td-codigo, .tabla-reporte tr.tr-total td:first-child, .tabla-reporte tr.tr-total-general td:first-child, .tabla-reporte tr.tr-grupo td:first-child { white-space: nowrap; }
    .tabla-reporte td.td-ent-control { white-space: nowrap; font-size: 0.7rem; }
    /* Modal "Ver ECP": la matriz tiene 18 columnas, ocupa casi todo el ancho de la ventana. */
    @media (min-width: 1200px) {
        .modal-dialog.modal-dialog-ecp { width: calc(100vw - 40px) !important; max-width: calc(100vw - 40px) !important; }
    }
    .tabla-reporte td.td-ent-control .badge { font-size: 0.68rem; padding: 2px 5px; }
    .tr-grupo td { font-weight: bold; background-color: rgba(0,0,0,0.02); }
    .tr-total td { font-weight: bold; background-color: rgba(13, 110, 253, 0.05); color: #0d6efd; border-top: 2px solid #dee2e6; }
    .tr-total-general td { font-weight: 800; background-color: #f8f9fa; border-top: 2px solid #343a40; font-size: 0.95rem; }
    .monto-negativo { color: #dc3545; }
</style>

<script>
    let tipoReporteActivo = 'situacion';
    const urlBase = '<?= $urlBaseReporte ?>';

    // ── Establecimiento del mismo RUC ───────────────────────────────────────────────
    // Con varios establecimientos se puede ver el reporte de otro (validado en el servidor) o
    // el de todos, uno debajo del otro. Centro de costo, proyecto, editar la cuenta y el Cuadre
    // con Módulos son de la empresa activa; los archivos (PDF, Excel, Supercias…) son de un
    // solo establecimiento.
    const EF_EMPRESA_ACTUAL = <?= $idEmpresaActual ?>;
    const EF_ESTABLECIMIENTOS = <?= json_encode((object) $establecimientosRuc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    let EF_empRender = EF_EMPRESA_ACTUAL; // establecimiento de la sección que se está pintando

    /** '' (empresa activa), id de otro establecimiento o 'todos'. */
    function EF_establecimiento() {
        const sel = document.getElementById('filtro_establecimiento');
        if (!sel || sel.value === String(EF_EMPRESA_ACTUAL)) return '';
        return sel.value;
    }

    function EF_cambiarEstablecimiento() {
        const est = EF_establecimiento();
        const propia = est === '';
        ['filtro_centro_costo', 'filtro_proyecto'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            if (!propia) el.value = '';
            el.disabled = !propia;
            el.title = propia ? '' : 'Solo para el establecimiento activo';
        });
        const btnAsiento = document.getElementById('btnEfNuevoAsiento');
        if (btnAsiento) {
            btnAsiento.disabled = !propia;
            btnAsiento.title = propia ? 'Registrar un asiento de ajuste a mano, con la fecha final del período' : 'Los asientos se registran en el establecimiento activo: elíjalo para ajustar';
        }
        document.querySelectorAll('#ef-botones-archivos .btn').forEach(btn => {
            btn.disabled = est === 'todos';
            btn.title = est === 'todos' ? 'Elija un establecimiento para descargar o revisar' : (btn.dataset.titulo || btn.title);
        });
        document.getElementById('content-reporte').innerHTML = '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Presione Mostrar para actualizar el reporte.</p>';
    }
    document.querySelectorAll('#ef-botones-archivos .btn').forEach(btn => { btn.dataset.titulo = btn.title; });
    const urlBaseActivosFijos = '<?= $urlBaseActivosFijos ?>';

    // ── Aviso de asientos pendientes de generar ─────────────────────────────────────
    // Al cargar, se consulta cuántos documentos están sin asiento y se pregunta al usuario
    // si desea generarlos ahora o continuar sin generar. Si genera, se refresca el reporte.
    // Se difiere a DOMContentLoaded porque el helper (asientos_pendientes.js) se carga al
    // final del cuerpo, después de este script inline.
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof window.CMG_verificarAsientosPendientes === 'function') {
            window.CMG_verificarAsientosPendientes({
                urlBase: urlBase,
                bloquear: ['#btnGenerar'],
                onGenerado: () => {
                    if (typeof generarReporte === 'function') generarReporte();
                }
            });
        }
    });

    // ── Aviso de depreciación de activos fijos pendiente ─────────────────────────
    // Solo informativo (sin botón de acceso directo): revisa el año que el usuario
    // tiene seleccionado en el reporte y, si hay activos sin depreciar ese período,
    // lo muestra en #ef-depreciacion-warning. No dispara ninguna generación.
    (function verificarDepreciacionPendiente() {
        const box = document.getElementById('ef-depreciacion-warning');
        if (!box) return;

        const anio = document.getElementById('filtro_anio')?.value;
        if (!anio) return;

        const qs = `anio=${anio}`;

        fetch(`${urlBaseActivosFijos}/periodosPendientesAjax?${qs}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(json => {
                if (!json || !json.ok || !Array.isArray(json.data) || !json.data.length) return;
                const periodos = json.data.map(p => `${p.mes_nombre} ${p.anio}`).join(', ');
                box.innerHTML =
                    `<div class="alert alert-warning d-flex align-items-center shadow-sm mb-3" role="alert">
                        <i class="bi bi-graph-down-arrow me-2"></i>
                        <span>Falta generar la depreciación de activos fijos de: <strong>${periodos}</strong>.</span>
                    </div>`;
            })
            .catch(() => { /* silencioso: es solo un aviso informativo */ });
    })();

    function setTipoReporte(tipo) {
        tipoReporteActivo = tipo;
        document.getElementById('content-reporte').innerHTML = '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Presione Mostrar para actualizar el reporte.</p>';
        // Los indicadores eran del reporte anterior: quedan en blanco con los rótulos del nuevo.
        const rotulos = (tipo === 'situacion' || tipo === 'situacion_periodos')
            ? ['Activos', 'Pasivos', 'Patrimonio', 'Cuadre']
            : ['Ingresos', 'Costos', 'Gastos', 'Resultado del ejercicio'];
        rotulos.forEach((r, i) => {
            document.getElementById(`ef-stat-label-${i + 1}`).textContent = r;
            const v = document.getElementById(`ef-stat-valor-${i + 1}`);
            v.textContent = '—';
            v.className = 'cmg-control-card__stat-value';
        });

        // Renta SRI y Supercias son formatos de un solo corte; no aplican a los reportes por
        // periodos ni a la patente.
        const esPeriodos = tipo === 'resultados_periodos' || tipo === 'situacion_periodos' || tipo === 'patente';
        document.querySelectorAll('.btn-export-periodo-unico').forEach(btn => {
            btn.classList.toggle('d-none', esPeriodos);
        });
        // Patente municipal y 1,5 por mil: sus campos y el balance del año anterior.
        if (typeof EF_patenteTipo === 'function') EF_patenteTipo(tipo === 'patente');
    }

    const EF_esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Aviso de integridad del rango (SincronizadorAsientosService::avisoPeriodosCerrados): documentos
    // sin asiento, asientos descuadrados, repetidos o de documentos anulados, saldos iniciales sin
    // apertura, etc. Una línea por problema; se escapa, nunca es HTML.
    // asientos: los que se pueden abrir para corregirlos aquí mismo; al guardarlos o anularlos el
    // reporte y el aviso se vuelven a cargar (estados_financieros_cuadre.js).
    // saldos: falta el asiento de apertura; el botón «Resolver ahora» está en saldos_iniciales_aviso.js.
    const EF_avisoPeriodosCerrados = (texto, asientos = [], saldos = null) => texto
        ? `<div class="alert alert-warning small py-2 mb-3" style="white-space:pre-line"><i class="bi bi-exclamation-triangle me-1"></i>${EF_esc(texto)}${EF_botonesCorregir(asientos)}${typeof EF_botonSaldosIniciales === 'function' ? EF_botonSaldosIniciales(saldos) : ''}</div>`
        : '';
    const EF_botonesCorregir = (asientos) => (asientos || []).length
        ? '<div class="d-flex flex-wrap align-items-center gap-1 mt-2 ef-aviso-asientos" style="white-space:normal"><span class="fw-semibold me-1">Corregir aquí:</span>'
            + asientos.map(a => `<button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" style="font-size:.75rem;" onclick="ASIENTO_abrirModal(${Number(a.id)})" title="Abrir el asiento para corregirlo o anularlo"><i class="bi bi-pencil-square me-1"></i>${EF_esc(a.numero)} <span class="fw-normal">(${EF_esc(a.detalle)})</span></button>`).join('')
            + '</div>'
        : '';

    // Los controles del rango se piden cuando el reporte ya está en pantalla, para no demorarlo.
    let EF_turnoAviso = 0;
    async function EF_cargarAvisoPeriodos(params) {
        const turno = ++EF_turnoAviso;
        const caja = document.getElementById('ef-aviso-periodos');
        if (!caja) return;
        let html;
        try {
            const json = await fetch(`${urlBase}/avisoPeriodosAjax?${params}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
            if (!json.success) throw new Error(json.error);
            html = EF_avisoPeriodosCerrados(json.avisoPeriodosCerrados, json.asientosPorCorregir, json.saldosIniciales);
        } catch (e) {
            // Sin revisar no es lo mismo que sin problemas: se dice.
            html = EF_avisoPeriodosCerrados('No se pudo revisar si faltan asientos o hay descuadres en estas fechas. Presione Mostrar para intentar de nuevo.');
        }
        if (turno === EF_turnoAviso && caja.isConnected) caja.innerHTML = html;
    }

    const formatMoney = (amount) => {
        // Redondear a centavos antes de mirar el signo: un residuo de coma flotante
        // (-0.0000001) o un -0 se mostraban como "-0.00" en rojo. "+ 0" convierte -0 en 0.
        const num = CMG_r2(amount) + 0;
        const formatted = num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return num < 0 ? `<span class="monto-negativo">${formatted}</span>` : formatted;
    };

    async function verConsolidadoRuc() {
        const modalEl = document.getElementById('modalConsolidadoRuc');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        document.getElementById('loader-consolidado').classList.remove('d-none');
        document.getElementById('content-consolidado').classList.add('d-none');

        const params = new URLSearchParams({
            fecha_inicio: document.getElementById('fecha_inicio').value,
            fecha_fin: document.getElementById('fecha_fin').value,
            nivel: document.getElementById('filtro_nivel').value,
            centro_costo: document.getElementById('filtro_centro_costo').value,
            proyecto: document.getElementById('filtro_proyecto').value,
        });

        try {
            const res = await fetch(`${urlBase}/generarConsolidadoRucAjax?${params.toString()}`).then(r => r.json());
            if (!res.success) { Swal.fire('Error', res.error || 'No se pudo cargar el consolidado.', 'error'); modal.hide(); return; }
            const d = res.data;
            document.getElementById('aviso-periodos-consolidado').innerHTML = EF_avisoPeriodosCerrados(res.avisoPeriodosCerrados);

            const escTG = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const origenTG = (l) => {
                if (l.origen === 'grupo') return '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Grupo consolidado</span>';
                if (l.origen === 'resultado') return '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Resultado del período</span>';
                return `<span class="text-muted small">${escTG(l.establecimiento || '')}</span>`;
            };
            const filaTG = (l) => `<tr>
                <td>${escTG(l.nombre)}${l.codigo ? ` <span class="text-muted small">(${escTG(l.codigo)})</span>` : ''}</td>
                <td>${origenTG(l)}</td>
                <td class="text-end">${formatMoney(l.valor)}</td>
            </tr>`;
            const filaTotalTG = (nombre, valor, clase) => `<tr class="${clase || 'tr-total'}"><td colspan="2">${nombre}</td><td class="text-end">${formatMoney(valor)}</td></tr>`;

            const tg = d.total_general;
            const tbTgSituacion = document.querySelector('#tabla-tg-situacion tbody');
            const tbTgResultados = document.querySelector('#tabla-tg-resultados tbody');
            if (!tg) {
                tbTgSituacion.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">No aplica.</td></tr>';
                tbTgResultados.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">No aplica.</td></tr>';
            } else {
                tbTgSituacion.innerHTML =
                    tg.activo.map(filaTG).join('') + filaTotalTG('TOTAL ACTIVOS', tg.totales.activo) +
                    tg.pasivo.map(filaTG).join('') + filaTotalTG('TOTAL PASIVOS', tg.totales.pasivo) +
                    tg.patrimonio.map(filaTG).join('') + filaTotalTG('TOTAL PATRIMONIO', tg.totales.patrimonio) +
                    filaTotalTG('TOTAL PASIVO + PATRIMONIO', tg.totales.pasivo_patrimonio, 'tr-total-general');

                tbTgResultados.innerHTML =
                    tg.ingreso.map(filaTG).join('') + filaTotalTG('TOTAL INGRESOS', tg.totales.ingreso) +
                    tg.costo.map(filaTG).join('') + filaTotalTG('TOTAL COSTOS', tg.totales.costo) +
                    filaTotalTG('UTILIDAD BRUTA', tg.totales.utilidad_bruta) +
                    tg.gasto.map(filaTG).join('') + filaTotalTG('TOTAL GASTOS', tg.totales.gasto) +
                    filaTotalTG('UTILIDAD NETA', tg.totales.utilidad_neta, 'tr-total-general');
            }

            const tbGrupos = document.querySelector('#tabla-consolidado-grupos tbody');
            if (!d.consolidado || !d.consolidado.length) {
                tbGrupos.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">No hay conceptos consolidados configurados. Ir a <a href="<?= $base ?>/modulos/balances-consolidados" target="_blank">Balances Consolidados</a>.</td></tr>';
            } else {
                tbGrupos.innerHTML = d.consolidado.map(g => {
                    const detalle = (g.detalle || []).map(x => {
                        const linea = `${x.establecimiento}: ${x.codigo} - ${x.nombre} (${formatMoney(x.valor)})`;
                        return x.incluido === false ? `<span class="text-decoration-line-through" title="No se suma: este grupo es de cuenta única (modo UNICA)">${linea}</span>` : linea;
                    }).join('<br>');
                    const badgeUnica = g.modo === 'UNICA' ? ' <span class="badge bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25">Única</span>' : '';
                    return `<tr>
                        <td class="fw-bold">${g.nombre}${badgeUnica}</td>
                        <td>${g.tipo}</td>
                        <td class="text-end fw-bold">${formatMoney(g.saldo)}</td>
                        <td class="small text-muted">${detalle}</td>
                    </tr>`;
                }).join('');
            }

            const tbEstab = document.querySelector('#tabla-consolidado-estab tbody');
            tbEstab.innerHTML = (d.por_establecimiento || []).map(e => {
                const s = e.situacion.totales, r = e.resultados.totales;
                return `<tr>
                    <td class="fw-bold">${e.etiqueta}</td>
                    <td class="text-end">${formatMoney(s.activos)}</td>
                    <td class="text-end">${formatMoney(s.pasivos)}</td>
                    <td class="text-end">${formatMoney(s.patrimonio)}</td>
                    <td class="text-end">${formatMoney(r.ingresos)}</td>
                    <td class="text-end">${formatMoney(r.costos)}</td>
                    <td class="text-end">${formatMoney(r.gastos)}</td>
                    <td class="text-end fw-bold">${formatMoney(r.utilidad_neta)}</td>
                </tr>`;
            }).join('');

            document.getElementById('loader-consolidado').classList.add('d-none');
            document.getElementById('content-consolidado').classList.remove('d-none');
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red o servidor.', 'error');
            modal.hide();
        }
    }

    async function generarReporte() {
        if (window.CMG_asientosPendientesBloqueado && window.CMG_asientosPendientesBloqueado()) return;
        const form = document.getElementById('formFiltros');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        if (tipoReporteActivo === 'patente') {
            EF_patenteMostrar(); // estados_financieros_patente.js
            return;
        }

        const btn = document.getElementById('btnGenerar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Generando...';

        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        const nivel = document.getElementById('filtro_nivel').value;
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;
        
        try {
            document.getElementById('loader-reporte').classList.remove('d-none');
            document.getElementById('content-reporte').innerHTML = '';
            
            const endpoints = {
                resultados: { url: 'generarEstadoResultados', render: renderResultados },
                situacion: { url: 'generarEstadoSituacionFinanciera', render: renderSituacion },
                resultados_periodos: { url: 'generarEstadoResultadosPorPeriodos', render: renderResultadosPeriodos },
                situacion_periodos: { url: 'generarEstadoSituacionFinancieraPorPeriodos', render: renderSituacionPeriodos },
            };
            const ep = endpoints[tipoReporteActivo] || endpoints.situacion;

            const est = EF_establecimiento();
            const params = `fecha_inicio=${fInicio}&fecha_fin=${fFin}&nivel=${nivel}&centro_costo=${centro}&proyecto=${proyecto}&id_establecimiento=${encodeURIComponent(est)}`;
            const resp = await fetch(`${urlBase}/${ep.url}?${params}`);
            const json = await resp.json();
            if (json.success) {
                let html;
                if (est === 'todos') {
                    // Un reporte completo por establecimiento; los indicadores suman los de todos.
                    const secciones = json.data.por_establecimiento || [];
                    html = `<div class="alert alert-info small py-2 mb-3"><i class="bi bi-info-circle me-1"></i>
                        Se muestra el reporte de cada establecimiento por separado. Los indicadores de arriba son la
                        <strong>suma simple</strong> de todos; para un solo balance sin duplicar lo que se repite entre
                        establecimientos (capital, cuentas entre ellos) use <strong>Consolidado por RUC</strong>.</div>`;
                    html += secciones.map(s => {
                        EF_empRender = s.id_empresa;
                        return `<div class="mb-4">
                            <h6 class="fw-bold border-bottom pb-1 mb-2"><i class="bi bi-shop me-2 text-primary"></i>${EF_esc(s.etiqueta)}${s.id_empresa === EF_EMPRESA_ACTUAL ? ' <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-normal">Actual</span>' : ''}</h6>
                            ${ep.render(s.data, nivel)}
                        </div>`;
                    }).join('') || '<p class="text-muted text-center py-5 small">Sin establecimientos.</p>';
                } else {
                    EF_empRender = est === '' ? EF_EMPRESA_ACTUAL : parseInt(est, 10);
                    html = ep.render(json.data, nivel);
                }
                EF_empRender = EF_EMPRESA_ACTUAL;
                document.getElementById('content-reporte').innerHTML = '<div id="ef-aviso-periodos"></div>' + html;
                EF_cargarAvisoPeriodos(params);
                EF_actualizarStats(tipoReporteActivo, json.data.totales || {});
                // Cuadre con módulos: botón en cada cuenta que no cuadra con su módulo (balance:
                // bancos, cartera, inventario…; resultados: ventas y costo de ventas del período).
                // Sin filtro de centro de costo ni proyecto (los módulos no los distinguen).
                if ((tipoReporteActivo === 'situacion' || tipoReporteActivo === 'resultados') && (est === '' || est === 'todos')
                    && !(parseInt(centro) > 0) && !(parseInt(proyecto) > 0) && typeof EF_cuadreMarcar === 'function') {
                    EF_cuadreMarcar(fInicio, fFin, tipoReporteActivo);
                }
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'Error al generar el reporte' });
            }
            document.getElementById('loader-reporte').classList.add('d-none');
        } catch (e) {
            console.error(e);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de red o servidor al generar el reporte.' });
            document.getElementById('loader-reporte').classList.add('d-none');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-search me-1"></i>Mostrar';
        }
    }

    // Indicadores del pie de la tarjeta de control. En los reportes por periodos cada total
    // viene por periodo: se muestra el total (resultados) o el último periodo (situación).
    function EF_actualizarStats(tipo, totales) {
        const valor = (v) => {
            if (v && typeof v === 'object') {
                if (v.total !== undefined) return parseFloat(v.total) || 0;
                const claves = Object.keys(v);
                return parseFloat(v[claves[claves.length - 1]]) || 0;
            }
            return parseFloat(v) || 0;
        };
        const esSituacion = tipo === 'situacion' || tipo === 'situacion_periodos';
        let stats;
        if (esSituacion) {
            const dif = valor(totales.activos) - valor(totales.pasivo_patrimonio);
            const cuadra = Math.abs(dif) < 0.005;
            stats = [
                ['Activos', valor(totales.activos), 'bi-graph-up', 'primary'],
                ['Pasivos', valor(totales.pasivos), 'bi-graph-down', 'danger'],
                ['Patrimonio', valor(totales.patrimonio), 'bi-bank', 'info'],
                [cuadra ? 'Cuadra' : 'Diferencia Activo − (Pasivo + Patrimonio)', dif, cuadra ? 'bi-check2-circle' : 'bi-exclamation-triangle', cuadra ? 'success' : 'danger'],
            ];
        } else {
            const neta = valor(totales.utilidad_neta);
            stats = [
                ['Ingresos', valor(totales.ingresos), 'bi-graph-up', 'primary'],
                ['Costos', valor(totales.costos), 'bi-box-seam', 'secondary'],
                ['Gastos', valor(totales.gastos), 'bi-graph-down', 'danger'],
                [neta >= 0 ? 'Utilidad del ejercicio' : 'Pérdida del ejercicio', neta, neta >= 0 ? 'bi-check2-circle' : 'bi-exclamation-triangle', neta >= 0 ? 'success' : 'danger'],
            ];
        }
        stats.forEach(([label, monto, icono, color], i) => {
            const n = i + 1;
            document.getElementById(`ef-stat-label-${n}`).textContent = label;
            const v = document.getElementById(`ef-stat-valor-${n}`);
            // formatMoney devuelve HTML (<span class="monto-negativo">) para los negativos;
            // con textContent la etiqueta se veía como texto. Solo contiene un número formateado.
            v.innerHTML = formatMoney(monto);
            v.className = `cmg-control-card__stat-value text-${color}`;
            document.getElementById(`ef-stat-icono-${n}`).className = `bi ${icono} bg-${color} bg-opacity-10 text-${color}`;
        });
    }

    // ── Columnas de etiqueta según «Personalizar» (Código y Ent. control se pueden quitar) ──
    // EF_COLS: visibilidad por vista del catálogo (UN_PERIODO / PERIODOS); Cuenta es fija.
    const EF_COLS = <?= json_encode($columnasEf ?? new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.CMG_vistaReporteActual = () => String(tipoReporteActivo).endsWith('_periodos') ? 'PERIODOS' : 'UN_PERIODO';
    function EF_col(clave) {
        const v = EF_COLS[window.CMG_vistaReporteActual()] || {};
        return v[clave] !== false; // sin dato: visible (como siempre)
    }
    function EF_nEtiquetas() { return 1 + (EF_col('codigo') ? 1 : 0) + (EF_col('ent_control') ? 1 : 0); }
    function EF_thEtiquetas() {
        return (EF_col('codigo') ? '<th class="th-codigo">Código</th>' : '')
            + (EF_col('ent_control') ? '<th class="th-ent-control">Ent. control</th>' : '')
            + '<th>Cuenta</th>';
    }
    // Cambió la personalización: repintar el reporte mostrado con las columnas nuevas.
    document.addEventListener('reportePersonalizado', function (e) {
        const vistas = (e.detail && e.detail.vistas) || [];
        vistas.forEach(v => {
            EF_COLS[v.vista] = EF_COLS[v.vista] || {};
            (v.columnas || []).forEach(c => { EF_COLS[v.vista][c.clave] = !!c.pantalla; });
        });
        if (document.querySelector('#content-reporte table') && typeof generarReporte === 'function') generarReporte();
    });

    // Celda del código: en cuentas de nivel 2 a 5 es clicable y abre la ficha de la cuenta
    // (modal reutilizable de Plan de Cuentas). En nivel 5 incluye además los códigos de
    // entidades de control; en niveles 2 a 4 solo nombre y estado. Nivel 1 (grupos raíz) no.
    function celdaCodigo(item, esPadre, fwClass) {
        const nivelItem = parseInt(item.nivel);
        const idCuenta = parseInt(item.id_cuenta || 0);
        // La ficha edita el plan de cuentas de la empresa activa: en otro establecimiento, solo texto.
        if (nivelItem >= 2 && idCuenta > 0 && EF_empRender === EF_EMPRESA_ACTUAL) {
            const titulo = PC_PUEDE_ACTUALIZAR ? 'Ver / editar la cuenta contable' : 'Ver la cuenta contable';
            // Cuenta de movimiento: ícono para registrar un ajuste con ella (estados_financieros_ajuste_manual.js).
            const ajustar = nivelItem === 5 && typeof EF_iconoAjustar === 'function' ? EF_iconoAjustar(item) : '';
            return `<td class="ef-td-codigo ${fwClass}"><a href="javascript:void(0)" class="text-decoration-none fw-medium" onclick="abrirCuentaContable(${idCuenta})" title="${titulo}"><i class="bi bi-pencil-square small me-1 text-muted"></i>${item.codigo}</a>${ajustar}</td>`;
        }
        return `<td class="ef-td-codigo ${fwClass}">${item.codigo}</td>`;
    }

    // Celda con los códigos de entidades de control de la cuenta (SRI, Supercias ESF/ERI/ECP).
    // Solo muestra los que están asignados; en cuentas sin ninguno queda vacía.
    function celdaEntidadesControl(item) {
        const partes = [];
        const add = (lbl, val, cls) => { if (val) partes.push(`<span class="badge ${cls} fw-normal" title="${lbl}">${lbl} ${val}</span>`); };
        add('SRI', item.codigo_sri, 'bg-secondary bg-opacity-10 text-secondary border');
        add('ESF', item.supercias_esf, 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25');
        add('ERI', item.supercias_eri, 'bg-success bg-opacity-10 text-success border border-success border-opacity-25');
        const ecp = item.supercias_ecp_codigo ? item.supercias_ecp_codigo + (item.supercias_ecp_subcodigo ? '.' + item.supercias_ecp_subcodigo : '') : '';
        add('ECP', ecp, 'bg-info bg-opacity-10 text-info border border-info border-opacity-25');
        return `<td class="td-ent-control">${partes.join(' ')}</td>`;
    }

    function generarCabecera(nivelFiltro) {
        const nf = parseInt(nivelFiltro);
        let html = `<thead><tr>${EF_thEtiquetas()}`;
        for (let i = nf; i >= 1; i--) {
            html += `<th class="text-end th-valor">Nivel ${i}</th>`;
        }
        return html + `</tr></thead><tbody>`;
    }

    function generarFila(item, nivelSeleccionado) {
        const nivelItem = parseInt(item.nivel);
        const nivelFiltro = parseInt(nivelSeleccionado);
        const esPadre = nivelItem < nivelFiltro;
        const indent = (nivelItem - 1) * 20; 
        const fwClass = esPadre ? 'fw-bold text-dark' : '';
        const paddingStyle = `padding-left: ${15 + indent}px !important;`;
        
        let cursorClass = '';
        let onclickAttr = '';
        if (nivelItem === 5 && !esPadre) {
            cursorClass = 'text-primary cursor-pointer fw-medium';
            onclickAttr = `onclick="verMayorAuxiliar('${item.codigo}', '${item.nombre}', ${EF_empRender})" style="cursor:pointer; text-decoration: underline;" title="Ver detalle del Mayor"`;
        }

        let tdsNiveles = '';
        for (let i = nivelFiltro; i >= 1; i--) {
            if (i === nivelItem) {
                tdsNiveles += `<td class="text-end ${fwClass}">${formatMoney(item.saldo_final)}</td>`;
            } else {
                tdsNiveles += `<td></td>`;
            }
        }

        // data-ef-cuenta: el Cuadre con módulos (estados_financieros_cuadre.js) pone ahí su botón
        // si la cuenta no cuadra. Solo en el establecimiento activo: el cuadre es de esa empresa.
        const attrCuadre = EF_empRender === EF_EMPRESA_ACTUAL ? ` data-ef-cuenta="${EF_esc(item.codigo)}"` : '';
        return `<tr${attrCuadre}>
            ${EF_col('codigo') ? celdaCodigo(item, esPadre, fwClass) : ''}
            ${EF_col('ent_control') ? celdaEntidadesControl(item) : ''}
            <td style="${paddingStyle}" class="ef-td-nombre ${fwClass} ${cursorClass}" ${onclickAttr}>${item.nombre}</td>
            ${tdsNiveles}
        </tr>`;
    }

    function generarFilaTotal(titulo, monto, nivelFiltro, colorClass = '', esGeneral = false) {
        const nf = parseInt(nivelFiltro);
        let tdsNiveles = '';
        const claseFila = esGeneral ? 'tr-total-general' : 'tr-total';
        for (let i = nf; i >= 1; i--) {
            if (i === 1) {
                tdsNiveles += `<td class="text-end ${colorClass}">${formatMoney(monto)}</td>`;
            } else {
                tdsNiveles += `<td></td>`;
            }
        }
        return `<tr class="${claseFila}"><td colspan="${EF_nEtiquetas()}" class="text-end ${colorClass}">${titulo}</td>${tdsNiveles}</tr>`;
    }


    function generarFilaGrupo(titulo, icono, nivelFiltro) {
        const cols = EF_nEtiquetas() + parseInt(nivelFiltro);
        return `<tr class="tr-grupo"><td colspan="${cols}"><i class="${icono} me-2"></i> ${titulo}</td></tr>`;
    }

    function generarFilaEspacio(nivelFiltro, h = 15) {
        const cols = EF_nEtiquetas() + parseInt(nivelFiltro);
        return `<tr><td colspan="${cols}" style="height:${h}px; border:none;"></td></tr>`;
    }

    function renderResultados(data, nivel) {
        let html = '<table class="tabla-reporte">';
        html += generarCabecera(nivel);
        
        // INGRESOS
        html += generarFilaGrupo('INGRESOS', 'bi bi-arrow-up-right-circle text-success', nivel);
        data.ingresos.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL INGRESOS', data.totales.ingresos, nivel);
        html += generarFilaEspacio(nivel);

        // COSTOS
        html += generarFilaGrupo('COSTOS', 'bi bi-box text-warning', nivel);
        data.costos.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL COSTOS', data.totales.costos, nivel, 'text-dark');
        html += generarFilaEspacio(nivel, 10);

        // UTILIDAD BRUTA
        const lblBruta = data.totales.utilidad_bruta >= 0 ? 'UTILIDAD BRUTA' : 'PÉRDIDA BRUTA';
        html += generarFilaTotal(lblBruta, data.totales.utilidad_bruta, nivel, '', true);
        html += generarFilaEspacio(nivel);

        // GASTOS
        html += generarFilaGrupo('GASTOS', 'bi bi-arrow-down-right-circle text-danger', nivel);
        data.gastos.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL GASTOS', data.totales.gastos, nivel, 'text-danger');
        html += generarFilaEspacio(nivel);

        // UTILIDAD NETA
        const lblNeta = data.totales.utilidad_neta >= 0 ? 'UTILIDAD DEL EJERCICIO' : 'PÉRDIDA DEL EJERCICIO';
        const classNeta = data.totales.utilidad_neta >= 0 ? 'text-success' : 'text-danger';
        html += generarFilaTotal(lblNeta, data.totales.utilidad_neta, nivel, classNeta, true);

        html += '</tbody></table>';
        return html;
    }

    function renderSituacion(data, nivel) {
        const totalActivos = parseFloat(data.totales.activos) || 0;
        const totalPasivoPatrimonio = parseFloat(data.totales.pasivo_patrimonio) || 0;
        const diferencia = totalActivos - totalPasivoPatrimonio;
        const cuadra = Math.abs(diferencia) < 0.01;

        let html = '';
        if (!cuadra) {
            html += `<div class="alert alert-danger d-flex align-items-center shadow-sm mb-3" role="alert">
                <i class="bi bi-exclamation-octagon-fill me-2 fs-5"></i>
                <div>
                    <strong>El balance no cuadra con el principio de partida doble.</strong>
                    Activos (${formatMoney(totalActivos)}) ≠ Pasivo + Patrimonio (${formatMoney(totalPasivoPatrimonio)}) —
                    diferencia de <strong>${formatMoney(Math.abs(diferencia))}</strong>.
                </div>
                ${EF_botonDescuadre(diferencia)}
            </div>`;
        }

        html += '<table class="tabla-reporte">';
        html += generarCabecera(nivel);

        // ACTIVOS
        html += generarFilaGrupo('ACTIVOS', 'bi bi-bank text-primary', nivel);
        data.activos.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL ACTIVOS', data.totales.activos, nivel);
        html += generarFilaEspacio(nivel);

        // PASIVOS
        html += generarFilaGrupo('PASIVOS', 'bi bi-credit-card text-warning', nivel);
        data.pasivos.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL PASIVOS', data.totales.pasivos, nivel, 'text-dark');
        html += generarFilaEspacio(nivel);

        // PATRIMONIO
        html += generarFilaGrupo('PATRIMONIO', 'bi bi-pie-chart text-info', nivel);
        data.patrimonio.forEach(item => { html += generarFila(item, nivel); });
        html += generarFilaTotal('TOTAL PATRIMONIO', data.totales.patrimonio, nivel, 'text-dark');
        html += generarFilaEspacio(nivel);

        // TOTAL PASIVO + PATRIMONIO
        html += generarFilaTotal('TOTAL PASIVO + PATRIMONIO', data.totales.pasivo_patrimonio, nivel, cuadra ? '' : 'text-danger', true);

        html += '</tbody></table>';
        return html;
    }

    // ── "¿Dónde está la diferencia?" del aviso de descuadre ────────────────────────────────
    // El botón guarda el establecimiento de la sección (en "Todos" hay un aviso por cada uno).
    function EF_botonDescuadre(diferencia) {
        return `<button type="button" class="btn btn-sm btn-danger ms-auto text-nowrap"
                    onclick="EF_verDescuadre(${EF_empRender}, ${diferencia})">
                    <i class="bi bi-search me-1"></i>Ver dónde está la diferencia</button>`;
    }

    async function EF_verDescuadre(idEmpresa, diferenciaAviso) {
        const esPropia = idEmpresa === EF_EMPRESA_ACTUAL;
        const etqEst = !esPropia && EF_ESTABLECIMIENTOS[idEmpresa] ? ` <span class="small text-muted fw-normal">(${EF_esc(EF_ESTABLECIMIENTOS[idEmpresa])})</span>` : '';
        document.getElementById('tituloModalDescuadre').innerHTML = `<i class="bi bi-search text-danger me-2"></i>¿Dónde está la diferencia?${etqEst}`;
        const loader = document.getElementById('loader-descuadre');
        const content = document.getElementById('content-descuadre');
        loader.classList.remove('d-none');
        content.classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDescuadre')).show();

        const params = new URLSearchParams({
            fecha_inicio: document.getElementById('fecha_inicio').value,
            fecha_fin: document.getElementById('fecha_fin').value,
            centro_costo: esPropia ? document.getElementById('filtro_centro_costo').value : '',
            proyecto: esPropia ? document.getElementById('filtro_proyecto').value : '',
            id_establecimiento: esPropia ? '' : String(idEmpresa),
        });
        try {
            const res = await fetch(`${urlBase}/diagnosticoDescuadreAjax?${params.toString()}`).then(r => r.json());
            if (!res.success) throw new Error(res.error || 'No se pudo revisar el descuadre.');
            content.innerHTML = EF_renderDescuadre(res.data, diferenciaAviso);
        } catch (e) {
            console.error(e);
            content.innerHTML = `<div class="alert alert-danger small mb-0">${EF_esc(e.message || 'Error de red o servidor.')}</div>`;
        } finally {
            loader.classList.add('d-none');
            content.classList.remove('d-none');
        }
    }

    function EF_renderDescuadre(d, diferenciaAviso) {
        let html = '';
        if (d.con_filtro) {
            html += `<div class="alert alert-warning small py-2"><i class="bi bi-funnel me-1"></i>
                Hay un filtro de <strong>centro de costo o proyecto</strong>: el balance toma solo las líneas de
                ese centro/proyecto, así que un asiento que sí cuadra puede verse descuadrado si sus líneas
                están repartidas. Quite el filtro para revisar el descuadre real.</div>`;
        }
        if (!d.asientos.length) {
            return html + `<p class="text-muted text-center py-4 small mb-0">No se encontraron asientos descuadrados en el rango.
                Vuelva a generar el reporte por si los datos cambiaron.</p>`;
        }
        html += `<p class="small mb-2">Estos asientos (contabilizados, del rango y filtros del reporte) hacen que el balance no cuadre.
            Corrija cada uno desde <strong>Asientos Contables</strong> o desde el documento que lo generó.
            Suman <strong>${formatMoney(d.total)}</strong>${Math.abs(d.total - diferenciaAviso) < 0.01 ? ', igual que la diferencia del aviso.' : ` (el aviso dice ${formatMoney(diferenciaAviso)}).`}</p>`;
        if (d.truncado) {
            html += `<div class="alert alert-info small py-2">Se muestran los ${d.asientos.length} de mayor diferencia.</div>`;
        }
        html += `<div class="table-responsive"><table class="table table-sm table-hover table-bordered mb-0" style="font-size:0.82rem;">
            <thead class="table-light text-center"><tr>
                <th>Fecha</th><th>Asiento</th><th>Concepto</th><th>Debe</th><th>Haber</th><th>Diferencia</th><th>Causa</th>
            </tr></thead><tbody>`;
        d.asientos.forEach(a => {
            const num = EF_esc(a.numero_comprobante || ('#' + a.id_asiento));
            const asiento = d.propia
                ? `<a href="#" onclick="event.preventDefault(); ASIENTO_abrirModal(${a.id_asiento});" class="text-decoration-none fw-bold" title="Ver asiento contable">${num}</a>`
                : `<span class="fw-bold" title="El asiento se abre desde su propio establecimiento">${num}</span>`;
            const origen = a.modulo_origen ? `<div class="text-muted" style="font-size:0.72rem;">${EF_esc(a.modulo_origen)}</div>` : '';
            html += `<tr>
                <td class="text-nowrap">${EF_esc(a.fecha)}</td>
                <td class="text-nowrap">${asiento}${origen}</td>
                <td>${EF_esc(a.concepto || '')}</td>
                <td class="text-end text-nowrap">${formatMoney(a.debe)}</td>
                <td class="text-end text-nowrap">${formatMoney(a.haber)}</td>
                <td class="text-end text-nowrap fw-bold text-danger">${formatMoney(a.diferencia)}</td>
                <td><ul class="mb-0 ps-3">${a.causas.map(c => `<li>${EF_esc(c)}</li>`).join('')}</ul></td>
            </tr>`;
        });
        html += `</tbody><tfoot><tr class="table-light fw-bold"><td colspan="5" class="text-end">Total</td>
            <td class="text-end text-nowrap text-danger">${formatMoney(d.total)}</td><td></td></tr></tfoot></table></div>`;
        return html;
    }

    // ── Reportes horizontales "por periodos" (una columna por mes) ─────────────────────────

    function generarCabeceraPeriodos(periodos, conTotal) {
        let html = `<thead><tr>${EF_thEtiquetas()}`;
        Object.values(periodos).forEach(lbl => { html += `<th class="text-end th-valor">${lbl}</th>`; });
        if (conTotal) html += `<th class="text-end th-valor">Total</th>`;
        return html + `</tr></thead><tbody>`;
    }

    function generarFilaPeriodos(item, periodosClaves, conTotal, nivelSeleccionado) {
        const nivelItem = parseInt(item.nivel);
        const nivelFiltro = parseInt(nivelSeleccionado);
        const esPadre = nivelItem < nivelFiltro;
        const indent = (nivelItem - 1) * 20;
        const fwClass = esPadre ? 'fw-bold text-dark' : '';

        let cursorClass = '';
        let onclickAttr = '';
        if (nivelItem === 5 && !esPadre) {
            cursorClass = 'text-primary cursor-pointer fw-medium';
            onclickAttr = `onclick="verMayorAuxiliar('${item.codigo}', '${item.nombre}', ${EF_empRender})" style="cursor:pointer; text-decoration: underline;" title="Ver detalle del Mayor"`;
        }

        let tds = '';
        periodosClaves.forEach(p => { tds += `<td class="text-end ${fwClass}">${formatMoney(item.valores[p] || 0)}</td>`; });
        if (conTotal) tds += `<td class="text-end fw-bold ${fwClass}">${formatMoney(item.total || 0)}</td>`;

        return `<tr>
            ${EF_col('codigo') ? celdaCodigo(item, esPadre, fwClass) : ''}
            ${EF_col('ent_control') ? celdaEntidadesControl(item) : ''}
            <td style="padding-left: ${15 + indent}px !important;" class="${fwClass} ${cursorClass}" ${onclickAttr}>${item.nombre}</td>
            ${tds}
        </tr>`;
    }

    function generarFilaTotalPeriodos(titulo, porPeriodo, periodosClaves, conTotal, claseFila = 'tr-total', colorClass = '') {
        let tds = '';
        periodosClaves.forEach(p => { tds += `<td class="text-end ${colorClass}">${formatMoney(porPeriodo[p] || 0)}</td>`; });
        if (conTotal) tds += `<td class="text-end ${colorClass}">${formatMoney(porPeriodo.total || 0)}</td>`;
        return `<tr class="${claseFila}"><td colspan="${EF_nEtiquetas()}" class="text-end ${colorClass}">${titulo}</td>${tds}</tr>`;
    }

    function generarFilaGrupoPeriodos(titulo, icono, periodosClaves, conTotal) {
        const cols = EF_nEtiquetas() + periodosClaves.length + (conTotal ? 1 : 0);
        return `<tr class="tr-grupo"><td colspan="${cols}"><i class="${icono} me-2"></i> ${titulo}</td></tr>`;
    }

    function generarFilaEspacioPeriodos(periodosClaves, conTotal, h = 15) {
        const cols = EF_nEtiquetas() + periodosClaves.length + (conTotal ? 1 : 0);
        return `<tr><td colspan="${cols}" style="height:${h}px; border:none;"></td></tr>`;
    }

    function renderResultadosPeriodos(data, nivel) {
        const claves = Object.keys(data.periodos);
        let html = '<table class="tabla-reporte">';
        html += generarCabeceraPeriodos(data.periodos, true);

        html += generarFilaGrupoPeriodos('INGRESOS', 'bi bi-arrow-up-right-circle text-success', claves, true);
        data.ingresos.forEach(item => { html += generarFilaPeriodos(item, claves, true, nivel); });
        html += generarFilaTotalPeriodos('TOTAL INGRESOS', data.totales.ingresos, claves, true);
        html += generarFilaEspacioPeriodos(claves, true);

        html += generarFilaGrupoPeriodos('COSTOS', 'bi bi-box text-warning', claves, true);
        data.costos.forEach(item => { html += generarFilaPeriodos(item, claves, true, nivel); });
        html += generarFilaTotalPeriodos('TOTAL COSTOS', data.totales.costos, claves, true, 'tr-total', 'text-dark');
        html += generarFilaEspacioPeriodos(claves, true, 10);

        const lblBruta = data.totales.utilidad_bruta.total >= 0 ? 'UTILIDAD BRUTA' : 'PÉRDIDA BRUTA';
        html += generarFilaTotalPeriodos(lblBruta, data.totales.utilidad_bruta, claves, true, 'tr-total-general');
        html += generarFilaEspacioPeriodos(claves, true);

        html += generarFilaGrupoPeriodos('GASTOS', 'bi bi-arrow-down-right-circle text-danger', claves, true);
        data.gastos.forEach(item => { html += generarFilaPeriodos(item, claves, true, nivel); });
        html += generarFilaTotalPeriodos('TOTAL GASTOS', data.totales.gastos, claves, true, 'tr-total', 'text-danger');
        html += generarFilaEspacioPeriodos(claves, true);

        const lblNeta = data.totales.utilidad_neta.total >= 0 ? 'UTILIDAD DEL EJERCICIO' : 'PÉRDIDA DEL EJERCICIO';
        const classNeta = data.totales.utilidad_neta.total >= 0 ? 'text-success' : 'text-danger';
        html += generarFilaTotalPeriodos(lblNeta, data.totales.utilidad_neta, claves, true, 'tr-total-general', classNeta);

        html += '</tbody></table>';
        return html;
    }

    function renderSituacionPeriodos(data, nivel) {
        const claves = Object.keys(data.periodos);
        const ultimaClave = claves[claves.length - 1];
        const totalActivos = parseFloat(data.totales.activos[ultimaClave]) || 0;
        const totalPasivoPatrimonio = parseFloat(data.totales.pasivo_patrimonio[ultimaClave]) || 0;
        const diferencia = totalActivos - totalPasivoPatrimonio;
        const cuadra = Math.abs(diferencia) < 0.01;

        let html = '';
        if (!cuadra) {
            html += `<div class="alert alert-danger d-flex align-items-center shadow-sm mb-3" role="alert">
                <i class="bi bi-exclamation-octagon-fill me-2 fs-5"></i>
                <div>
                    <strong>El balance no cuadra con el principio de partida doble (último periodo: ${data.periodos[ultimaClave]}).</strong>
                    Activos (${formatMoney(totalActivos)}) ≠ Pasivo + Patrimonio (${formatMoney(totalPasivoPatrimonio)}) —
                    diferencia de <strong>${formatMoney(Math.abs(diferencia))}</strong>.
                </div>
                ${EF_botonDescuadre(diferencia)}
            </div>`;
        }

        html += '<table class="tabla-reporte">';
        html += generarCabeceraPeriodos(data.periodos, false);

        html += generarFilaGrupoPeriodos('ACTIVOS', 'bi bi-bank text-primary', claves, false);
        data.activos.forEach(item => { html += generarFilaPeriodos(item, claves, false, nivel); });
        html += generarFilaTotalPeriodos('TOTAL ACTIVOS', data.totales.activos, claves, false);
        html += generarFilaEspacioPeriodos(claves, false);

        html += generarFilaGrupoPeriodos('PASIVOS', 'bi bi-credit-card text-warning', claves, false);
        data.pasivos.forEach(item => { html += generarFilaPeriodos(item, claves, false, nivel); });
        html += generarFilaTotalPeriodos('TOTAL PASIVOS', data.totales.pasivos, claves, false, 'tr-total', 'text-dark');
        html += generarFilaEspacioPeriodos(claves, false);

        html += generarFilaGrupoPeriodos('PATRIMONIO', 'bi bi-pie-chart text-info', claves, false);
        data.patrimonio.forEach(item => { html += generarFilaPeriodos(item, claves, false, nivel); });
        html += generarFilaTotalPeriodos('TOTAL PATRIMONIO', data.totales.patrimonio, claves, false, 'tr-total', 'text-dark');
        html += generarFilaEspacioPeriodos(claves, false);

        html += generarFilaTotalPeriodos('TOTAL PASIVO + PATRIMONIO', data.totales.pasivo_patrimonio, claves, false, 'tr-total-general', cuadra ? '' : 'text-danger');

        html += '</tbody></table>';
        return html;
    }

    // Vista previa del ECP (Supercias): matriz fila × columna con los filtros de pantalla.
    async function verEcp() {
        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        if (!fInicio || !fFin) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Por favor seleccione un rango de fechas válido.' });
            return;
        }
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEcp'));
        document.getElementById('loader-ecp').classList.remove('d-none');
        document.getElementById('content-ecp').classList.add('d-none');
        modal.show();

        try {
            const params = new URLSearchParams({ fecha_inicio: fInicio, fecha_fin: fFin, centro_costo: centro, proyecto: proyecto, id_establecimiento: EF_establecimiento() });
            const res = await fetch(`${urlBase}/generarEcpAjax?${params.toString()}`).then(r => r.json());
            if (!res.success) { Swal.fire('Error', res.error || 'No se pudo calcular el ECP.', 'error'); modal.hide(); return; }
            renderEcp(res.data);
            document.getElementById('loader-ecp').classList.add('d-none');
            document.getElementById('content-ecp').classList.remove('d-none');
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red o servidor al calcular el ECP.', 'error');
            modal.hide();
        }
    }

    function renderEcp(d) {
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const cols = Object.keys(d.columnas);
        const filasTotal = ['99', '9901', '9902'];
        const cell = (v, bold) => {
            const n = parseFloat(v) || 0;
            const cls = 'text-end text-nowrap' + (bold ? ' fw-bold' : '') + (n < 0 ? ' text-danger' : '');
            return `<td class="${cls}">${Math.abs(n) < 0.005 ? '' : formatMoney(n)}</td>`;
        };

        let html = '<table class="table table-sm table-bordered mb-0" style="font-size:.75rem;"><thead class="table-light"><tr>';
        html += '<th style="min-width:260px">Concepto</th><th>Código</th>';
        cols.forEach(c => { html += `<th class="text-end" title="${esc(d.columnas[c])}">${esc(c)}<br><span class="fw-normal text-muted" style="font-size:.65rem;">${esc(d.columnas[c])}</span></th>`; });
        html += '<th class="text-end">Total</th></tr></thead><tbody>';

        Object.keys(d.filas).forEach(f => {
            const esTotal = filasTotal.includes(f);
            const indent = f.length === 6 ? 'ps-4' : (f.length === 4 ? 'ps-2' : '');
            html += `<tr class="${esTotal ? 'table-light' : ''}"><td class="${indent} ${esTotal ? 'fw-bold' : ''}">${esc(d.filas[f])}</td><td class="text-muted">${f}</td>`;
            cols.forEach(c => { html += cell(d.valores[f] ? d.valores[f][c] : 0, esTotal); });
            html += cell(d.totales_fila[f], true) + '</tr>';
        });

        let hayDif = false;
        let difRow = '<tr class="table-warning"><td class="fw-bold">Diferencia (99 − 9901 − 9902)</td><td></td>';
        let difTotal = 0;
        cols.forEach(c => { const v = parseFloat(d.diferencias[c]) || 0; difTotal += v; if (Math.abs(v) >= 0.01) hayDif = true; difRow += cell(v, true); });
        difRow += cell(difTotal, true) + '</tr>';
        html += (hayDif ? difRow : difRow.replace('table-warning', 'table-success')) + '</tbody></table>';
        document.getElementById('ecp-matriz-wrap').innerHTML = html;

        // Cuentas de patrimonio con valor que NO entran al ECP (sin columna o columna inválida)
        const alerta = document.getElementById('ecp-sin-mapeo');
        if (d.sin_mapeo && d.sin_mapeo.length > 0) {
            alerta.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i><strong>${d.sin_mapeo.length} cuenta(s) de patrimonio con valor no entran al ECP.</strong>
                Corríjalas en Plan de Cuentas (campo <em>Supercias ECP Columna</em>; columnas válidas: 301, 302, 303, 30401, 30402, 30501-30504, 30601-30607, 30701, 30702):<ul class="mb-0 mt-1">`
                + d.sin_mapeo.map(x => `<li><code>${esc(x.codigo)}</code> ${esc(x.nombre)} — ${esc(x.motivo)}${x.columna ? ' (' + esc(x.columna) + ')' : ''}: saldo inicial ${formatMoney(x.saldo_inicial)}, movimiento ${formatMoney(x.movimiento)}</li>`).join('')
                + '</ul>';
            alerta.classList.remove('d-none');
        } else {
            alerta.classList.add('d-none');
        }

        const tb = document.querySelector('#tabla-ecp-detalle tbody');
        if (!d.detalle || d.detalle.length === 0) {
            tb.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Ninguna cuenta de patrimonio tiene asignada una columna ECP (campo <em>Supercias ECP Columna</em> en Plan de Cuentas).</td></tr>';
            return;
        }
        tb.innerHTML = d.detalle.map(x => `<tr>
            <td class="text-nowrap">${esc(x.codigo)}</td><td>${esc(x.nombre)}</td>
            <td>${esc(x.columna)} <span class="text-muted small">${esc(d.columnas[x.columna] || '')}</span></td>
            <td>${esc(x.fila_cambio)} <span class="text-muted small">${esc(d.filas[x.fila_cambio] || '')}</span></td>
            ${cell(x.saldo_inicial)}${cell(x.movimiento)}
        </tr>`).join('');
    }

    // Vista previa del EFE (Supercias): casilleros, cuadres y asientos de efectivo clasificados.
    async function verEfe() {
        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        if (!fInicio || !fFin) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Por favor seleccione un rango de fechas válido.' });
            return;
        }
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEfe'));
        document.getElementById('loader-efe').classList.remove('d-none');
        document.getElementById('content-efe').classList.add('d-none');
        modal.show();

        try {
            const params = new URLSearchParams({ fecha_inicio: fInicio, fecha_fin: fFin, centro_costo: centro, proyecto: proyecto, id_establecimiento: EF_establecimiento() });
            const res = await fetch(`${urlBase}/generarEfeAjax?${params.toString()}`).then(r => r.json());
            if (!res.success) { Swal.fire('Error', res.error || 'No se pudo calcular el EFE.', 'error'); modal.hide(); return; }
            renderEfe(res.data);
            document.getElementById('loader-efe').classList.add('d-none');
            document.getElementById('content-efe').classList.remove('d-none');
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red o servidor al calcular el EFE.', 'error');
            modal.hide();
        }
    }

    function renderEfe(d) {
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const money = (v) => { const n = parseFloat(v) || 0; return Math.abs(n) < 0.005 ? '' : formatMoney(n); };
        const c = d.controles || {};
        const chip = (titulo, valor, ok) => `<div class="col-md-4"><div class="border rounded p-2 small ${ok ? 'bg-success bg-opacity-10 border-success' : 'bg-warning bg-opacity-10 border-warning'}">
            <div class="text-muted">${titulo}</div><div class="fw-bold ${ok ? 'text-success' : 'text-warning'}">${formatMoney(valor)}</div></div></div>`;
        document.getElementById('efe-controles').innerHTML =
            chip('9507 Efectivo al final − ESF 10101 (debe ser 0)', c.dif_9507_vs_esf, Math.abs(c.dif_9507_vs_esf || 0) < 0.01) +
            chip('9505 Flujo neto − movimiento contable del efectivo (debe ser 0)', c.dif_9505_vs_movimiento, Math.abs(c.dif_9505_vs_movimiento || 0) < 0.01) +
            chip('9820 Conciliación − 9501 Operación (debe ser 0)', c.dif_9820_vs_9501, Math.abs(c.dif_9820_vs_9501 || 0) < 0.01);

        const alerta = document.getElementById('efe-alerta');
        const avisos = [];
        if (d.sin_efectivo) avisos.push('Ninguna cuenta tiene casillero ESF 10101 (Caja / Bancos). Sin eso no hay flujo de efectivo: asigne el ESF a las cuentas de caja y bancos en Plan de Cuentas.');
        if ((d.total_otros || 0) > 0) avisos.push(`Hay ${formatMoney(d.total_otros)} clasificados en <em>otros cobros / otros pagos</em> sin una regla que lo justifique (filas amarillas). Revise esas contrapartidas: les falta el casillero ESF o ERI, o tienen uno que no existe en el formulario.`);
        if (d.sin_conciliar && d.sin_conciliar.length > 0) {
            avisos.push(`<strong>${d.sin_conciliar.length} cuenta(s) con movimiento no entran a la conciliación</strong> (ni al ERI ni a los cambios en activos y pasivos). Asígneles el casillero ESF/ERI correcto:<ul class="mb-0 mt-1">`
                + d.sin_conciliar.map(x => `<li><code>${esc(x.codigo)}</code> ${esc(x.nombre)} — ${esc(x.motivo)}: movimiento ${formatMoney(x.movimiento)}</li>`).join('') + '</ul>');
        }
        if (Math.abs(c.dif_9820_vs_9501 || 0) >= 0.01) avisos.push('La conciliación (9820) no coincide con el flujo de operación (9501). Causas típicas: cuentas listadas arriba sin mapeo, depreciación mapeada a un casillero hijo sin fórmula en su total (revise 9701), asientos de apertura sin tipo <em>apertura</em>, o ajustes sin efectivo (9702 a 9711) que hay que completar con fórmula en /config/supercias.');
        if (avisos.length) { alerta.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>' + avisos.join('<br>'); alerta.classList.remove('d-none'); }
        else alerta.classList.add('d-none');

        const tb1 = document.querySelector('#tabla-efe-casilleros tbody');
        tb1.innerHTML = (d.filas || []).map(f => {
            const bold = f.nivel <= 2 ? 'fw-bold' : '';
            const bg = f.nivel === 1 ? 'table-light' : (f.otros && Math.abs(f.valor) >= 0.005 ? 'table-warning' : '');
            const pad = 'ps-' + Math.min(4, f.nivel);
            const n = parseFloat(f.valor) || 0;
            return `<tr class="${bg}"><td class="text-muted">${esc(f.codigo)}</td><td class="${pad} ${bold}" title="${esc(f.formula ? 'Fórmula: ' + f.formula : '')}">${esc(f.nombre)}${f.formula ? ' <i class="bi bi-calculator text-primary small"></i>' : ''}</td><td class="text-end ${bold} ${n < 0 ? 'text-danger' : ''}">${money(n)}</td></tr>`;
        }).join('');

        const tb2 = document.querySelector('#tabla-efe-asientos tbody');
        if (!d.asientos || d.asientos.length === 0) {
            tb2.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No hay asientos contabilizados que toquen cuentas de efectivo en el rango.</td></tr>';
            return;
        }
        let html = '';
        d.asientos.forEach(a => {
            html += `<tr class="table-light"><td class="text-nowrap">${esc(a.fecha)}</td><td colspan="3"><strong>#${a.id_asiento}</strong> <span class="text-muted">${esc(a.origen)}</span> ${esc(a.concepto).substring(0, 80)}</td><td class="text-end fw-bold ${a.efectivo < 0 ? 'text-danger' : ''}">${money(a.efectivo)}</td></tr>`;
            a.asignaciones.forEach(x => {
                html += `<tr class="${x.otros ? 'table-warning' : ''}"><td></td><td></td><td>${esc(x.codigo)} ${esc(x.nombre)}</td><td title="${esc(x.regla)}">${esc(x.casillero)} <span class="text-muted">${esc(x.regla).substring(0, 40)}</span></td><td class="text-end ${x.valor < 0 ? 'text-danger' : ''}">${money(x.valor)}</td></tr>`;
            });
        });
        tb2.innerHTML = html;
    }

    // ── Diagnóstico Supercias ──────────────────────────────────────────────────────────────
    let diagFormatoPendiente = null; // formato supercias_* que se quiso descargar y quedó a la espera del diagnóstico

    /**
     * Ejecuta la revisión. `silenciosa` = true (antes de una descarga): no abre el modal si no hay
     * hallazgos bloqueantes, para no interponer un paso cuando la empresa ya está en orden.
     * Devuelve true si se puede descargar sin problemas.
     */
    async function revisarSupercias(formatoPendiente = null, silenciosa = false) {
        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        if (!fInicio || !fFin) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Por favor seleccione un rango de fechas válido.' });
            return false;
        }
        diagFormatoPendiente = formatoPendiente;
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDiagSupercias'));
        document.getElementById('loader-diag').classList.remove('d-none');
        document.getElementById('content-diag').classList.add('d-none');
        document.getElementById('btn-diag-descargar').classList.add('d-none');
        if (!silenciosa) modal.show();
        try {
            const params = new URLSearchParams({ fecha_inicio: fInicio, fecha_fin: fFin, centro_costo: centro, proyecto: proyecto, id_establecimiento: EF_establecimiento() });
            const res = await fetch(`${urlBase}/diagnosticoSuperciasAjax?${params.toString()}`).then(r => r.json());
            if (!res.success) {
                if (!silenciosa) { Swal.fire('Error', res.error || 'No se pudo hacer la revisión.', 'error'); modal.hide(); }
                return silenciosa; // si falla la revisión previa, no bloquear la descarga
            }
            const limpio = res.data.resumen.bloqueantes === 0;
            if (silenciosa && limpio) return true; // todo en orden: se descarga sin mostrar nada
            renderDiagSupercias(res.data);
            document.getElementById('loader-diag').classList.add('d-none');
            document.getElementById('content-diag').classList.remove('d-none');
            if (silenciosa) modal.show();
            return limpio;
        } catch (e) {
            console.error(e);
            if (!silenciosa) { Swal.fire('Error', 'Error de red o servidor al hacer la revisión.', 'error'); modal.hide(); }
            return silenciosa;
        }
    }

    function renderDiagSupercias(d) {
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const r = d.resumen;
        const puede = !!d.puede_corregir;
        document.getElementById('diag-resumen').innerHTML =
            `<span class="badge ${r.bloqueantes ? 'bg-danger' : 'bg-success'} fs-6">${r.bloqueantes} por corregir</span>
             <span class="badge ${r.advertencias ? 'bg-warning text-dark' : 'bg-success'} fs-6">${r.advertencias} advertencias</span>
             <span class="badge bg-success bg-opacity-75 fs-6">${r.ok} en orden</span>
             <span class="small text-muted ms-2">${r.bloqueantes === 0 ? 'Los archivos Supercias pueden generarse completos.' : 'Hay valores que no saldrán en los archivos hasta corregir lo marcado en rojo.'}</span>`;
        document.getElementById('diag-pie').textContent = puede ? 'Puede aplicar las sugerencias o abrir cada cuenta para editarla.' : 'No tiene permiso para modificar el Plan de Cuentas: entregue esta lista a quien lo administre.';

        const btnDesc = document.getElementById('btn-diag-descargar');
        if (diagFormatoPendiente) {
            btnDesc.classList.remove('d-none');
            btnDesc.onclick = () => { const f = diagFormatoPendiente; diagFormatoPendiente = null; bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDiagSupercias')).hide(); exportar(f, true); };
        } else {
            btnDesc.classList.add('d-none');
        }

        const sev = { bloqueante: ['danger', 'bi-x-octagon-fill', 'Por corregir'], advertencia: ['warning', 'bi-exclamation-triangle-fill', 'Advertencia'], ok: ['success', 'bi-check-circle-fill', 'En orden'] };
        let html = '';
        d.hallazgos.forEach((h, idx) => {
            const [color, icon, label] = sev[h.severidad] || sev.ok;
            const abierto = h.severidad !== 'ok';
            const conSug = h.items.some(i => i.sugerencia && (i.sugerencia.esf || i.sugerencia.eri || i.sugerencia.ecp_columna));
            html += `<div class="card mb-2 border-${color} border-opacity-50">
                <div class="card-header py-2 px-3 d-flex align-items-center gap-2 bg-${color} bg-opacity-10" style="cursor:pointer" onclick="this.nextElementSibling.classList.toggle('d-none')">
                    <i class="bi ${icon} text-${color}"></i>
                    <strong class="small">${esc(h.titulo)}</strong>
                    <span class="badge bg-${color} bg-opacity-75">${label}${h.items.length ? ' · ' + h.items.length : ''}</span>
                    <span class="ms-auto small text-muted">Afecta: ${h.afecta.join(', ')}</span>
                </div>
                <div class="card-body py-2 px-3 small ${abierto ? '' : 'd-none'}">
                    <p class="text-muted mb-2">${esc(h.descripcion)}</p>`;
            if (h.items.length) {
                html += `<div class="d-flex justify-content-between align-items-center mb-1">
                    <span><i class="bi bi-arrow-right-short"></i> <strong>${esc(h.accion)}</strong>${h.enlace ? ` <a href="${esc(BASE_URL + h.enlace)}" target="_blank" class="ms-1">Abrir <i class="bi bi-box-arrow-up-right"></i></a>` : ''}</span>
                    ${puede && conSug ? `<button class="btn btn-sm btn-outline-primary py-0" onclick="aplicarSugerenciasHallazgo(${idx})"><i class="bi bi-magic me-1"></i>Aplicar todas las sugerencias</button>` : ''}
                </div>
                <div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:.75rem;"><thead class="table-light"><tr>
                    <th>Cuenta</th><th>Nombre</th><th>Problema</th>${conSug ? '<th>Sugerencia</th><th style="width:170px"></th>' : ''}</tr></thead><tbody>`;
                h.items.forEach((it, j) => {
                    const s = it.sugerencia || {};
                    const partes = [];
                    if (s.esf) partes.push(`ESF <code>${esc(s.esf)}</code>`);
                    if (s.eri) partes.push(`ERI <code>${esc(s.eri)}</code>`);
                    if (s.ecp_columna) partes.push(`ECP col. <code>${esc(s.ecp_columna)}</code>`);
                    const sugTxt = partes.length ? partes.join(' · ') + (s.motivo ? `<br><span class="text-muted">${esc(s.motivo)}</span>` : '') : '<span class="text-muted">Sin sugerencia: elija el casillero en la ficha</span>';
                    const idCta = it.id_cuenta ? parseInt(it.id_cuenta) : 0;
                    html += `<tr id="diag-item-${idx}-${j}"><td class="text-nowrap">${esc(it.codigo)}</td><td>${esc(it.nombre)}</td><td>${esc(it.problema || '')}</td>`;
                    if (conSug) {
                        html += `<td>${sugTxt}</td><td class="text-nowrap">`;
                        if (idCta > 0 && puede && partes.length) html += `<button class="btn btn-sm btn-primary py-0 me-1" onclick="aplicarSugerencia(${idx}, ${j})" title="Guardar la sugerencia en la cuenta"><i class="bi bi-check-lg"></i> Aplicar</button>`;
                        if (idCta > 0) html += `<button class="btn btn-sm btn-outline-secondary py-0" onclick="abrirCuentaContable(${idCta})" title="Abrir la ficha de la cuenta"><i class="bi bi-pencil-square"></i></button>`;
                        html += '</td>';
                    }
                    html += '</tr>';
                });
                html += '</tbody></table></div>';
            }
            html += '</div></div>';
        });
        document.getElementById('diag-hallazgos').innerHTML = html;
        window.__diagSupercias = d;
    }

    async function aplicarSugerencia(idx, j, silencioso = false) {
        const d = window.__diagSupercias; if (!d) return false;
        const it = d.hallazgos[idx].items[j]; const s = it.sugerencia || {};
        const body = new URLSearchParams({ id: it.id_cuenta });
        if (s.esf) body.append('supercias_esf', s.esf);
        if (s.eri) body.append('supercias_eri', s.eri);
        if (s.ecp_columna) body.append('supercias_ecp_subcodigo', s.ecp_columna);
        try {
            const res = await fetch(`${urlPlanCuentas}/actualizarCodigosControlAjax`, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
            if (!res.ok) { if (!silencioso) Swal.fire('No se pudo aplicar', res.error || 'Error', 'error'); return false; }
            const tr = document.getElementById(`diag-item-${idx}-${j}`);
            if (tr) { tr.classList.add('table-success'); tr.lastElementChild.innerHTML = '<span class="text-success"><i class="bi bi-check-circle-fill"></i> Aplicado</span>'; }
            return true;
        } catch (e) { console.error(e); if (!silencioso) Swal.fire('Error', 'Error de red al guardar.', 'error'); return false; }
    }

    async function aplicarSugerenciasHallazgo(idx) {
        const d = window.__diagSupercias; if (!d) return;
        const items = d.hallazgos[idx].items;
        const aplicables = items.map((it, j) => ({ it, j })).filter(x => x.it.id_cuenta && x.it.sugerencia && (x.it.sugerencia.esf || x.it.sugerencia.eri || x.it.sugerencia.ecp_columna));
        if (!aplicables.length) return;
        const c = await Swal.fire({ icon: 'question', title: `¿Aplicar ${aplicables.length} sugerencia(s)?`, text: 'Se guardarán los casilleros sugeridos en esas cuentas. Podrá cambiarlos después desde la ficha de cada cuenta.', showCancelButton: true, confirmButtonText: 'Sí, aplicar', cancelButtonText: 'Cancelar' });
        if (!c.isConfirmed) return;
        let ok = 0, fallo = 0;
        for (const x of aplicables) { (await aplicarSugerencia(idx, x.j, true)) ? ok++ : fallo++; }
        Swal.fire({ icon: fallo ? 'warning' : 'success', title: `${ok} aplicada(s)${fallo ? ', ' + fallo + ' con error' : ''}`, timer: 1800, showConfirmButton: false });
        setTimeout(() => revisarSupercias(diagFormatoPendiente), 1900);
    }

    // URL del archivo con los filtros de pantalla; null (con aviso) si faltan las fechas.
    window.EF_urlExportar = function (formato) {
        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        const nivel = document.getElementById('filtro_nivel').value;
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;
        if (!fInicio || !fFin) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Por favor seleccione un rango de fechas válido.' });
            return null;
        }
        let url = `${urlBase}/exportar?tipo=${tipoReporteActivo}&formato=${formato}&fecha_inicio=${fInicio}&fecha_fin=${fFin}&nivel=${nivel}&centro_costo=${centro}&proyecto=${proyecto}&id_establecimiento=${encodeURIComponent(EF_establecimiento())}`;
        if (tipoReporteActivo === 'patente') {
            url += `&contingentes=${encodeURIComponent(document.getElementById('ef-patente-contingentes').value || '0')}`;
        }
        return url;
    };

    async function exportar(formato, omitirRevision = false) {
        if (window.CMG_asientosPendientesBloqueado && window.CMG_asientosPendientesBloqueado()) return;
        const url = EF_urlExportar(formato);
        if (!url) return;
        // Antes de descargar un archivo Supercias se revisa la empresa en silencio: si todo está en
        // orden la descarga sigue sin interrupción; si hay algo que corregir se muestra la revisión
        // y el usuario decide (botón "Descargar de todos modos").
        if (!omitirRevision && formato.startsWith('supercias_')) {
            const limpio = await revisarSupercias(formato, true);
            if (!limpio) return;
            diagFormatoPendiente = null;
        }

        CMG_descargar(url);
    }

    // La columna Documento Ref. es un enlace al documento (factura, compra, egreso…) cuando el
    // asiento tiene uno identificado; si no, queda como texto.
    function docRefHtml(item) {
        const texto = item.documento_referencia || '';
        if (!item.modulo_documento || !item.id_documento) return texto;
        return `<a href="#" onclick="event.preventDefault(); DOCORIGEN_abrirModal('${item.modulo_documento}', ${item.id_documento});"
                   class="text-decoration-none" title="Ver el documento">${texto}</a>`;
    }

    // idEmpresa: establecimiento dueño de la cuenta (en "Todos", el de la sección clicada).
    async function verMayorAuxiliar(codigoCuenta, nombreCuenta, idEmpresa = EF_EMPRESA_ACTUAL) {
        const esPropia = idEmpresa === EF_EMPRESA_ACTUAL;
        const idEst = esPropia ? '' : String(idEmpresa);
        if (typeof EF_mayorAbierto === 'function') EF_mayorAbierto(codigoCuenta, nombreCuenta, idEmpresa);
        // El documento origen se lee del establecimiento del mayor (el servidor lo valida).
        window.DOCORIGEN_URL = `${urlBase}/getDocumentoOrigenAjax` + (idEst ? `?id_establecimiento=${idEst}` : '');
        // Una sola instancia por modal: con `new` cada vez se acumulaban instancias sobre el mismo
        // elemento, cada una con su propio fondo y sus propios manejadores de cierre.
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalMayor'));
        const etqEst = !esPropia && EF_ESTABLECIMIENTOS[idEmpresa] ? ` <span class="small text-muted fw-normal">(${EF_esc(EF_ESTABLECIMIENTOS[idEmpresa])})</span>` : '';
        document.getElementById('tituloModalMayor').innerHTML = `<i class="bi bi-journal-text text-primary me-2"></i> Mayor: ${codigoCuenta} - ${nombreCuenta}${etqEst}`;
        const tbody = document.getElementById('tbodyMayor');
        const loader = document.getElementById('loader-mayor');
        
        tbody.innerHTML = '';
        loader.classList.remove('d-none');
        modal.show();

        const fInicio = document.getElementById('fecha_inicio').value;
        const fFin = document.getElementById('fecha_fin').value;
        const centro = document.getElementById('filtro_centro_costo').value;
        const proyecto = document.getElementById('filtro_proyecto').value;

        try {
            const resp = await fetch(`${urlBase}/generarMayorAuxiliar?codigo_cuenta=${codigoCuenta}&fecha_inicio=${fInicio}&fecha_fin=${fFin}&centro_costo=${esPropia ? centro : ''}&proyecto=${esPropia ? proyecto : ''}&id_establecimiento=${idEst}`);
            const json = await resp.json();
            loader.classList.add('d-none');
            
            if (json.success) {
                // Saldo de la cuenta al día anterior a la fecha inicial (misma regla que Mayores).
                const saldoInicial = parseFloat(json.saldo_inicial) || 0;
                const sinCero = v => (Math.abs(v) < 0.005 ? 0 : v);
                let html = `<tr class="fw-bold fst-italic" style="background-color:#f1f4f8;">
                        <td class="text-center">${fInicio}</td>
                        <td colspan="5" class="text-end" title="Saldo de la cuenta al día anterior a la fecha inicial">SALDO INICIAL</td>
                        <td class="text-end">${formatMoney(sinCero(saldoInicial))}</td>
                    </tr>`;
                if (json.data.length === 0) {
                    html += '<tr><td colspan="7" class="text-center text-muted">No hay movimientos en este rango de fechas.</td></tr>';
                }
                json.data.forEach(item => {
                    const de = parseFloat(item.debe) || 0;
                    const ha = parseFloat(item.haber) || 0;

                    html += `<tr>
                        <td class="text-center">${item.fecha_asiento}</td>
                        <td class="text-center">${esPropia
                            ? `<a href="#" onclick="event.preventDefault(); ASIENTO_abrirModal(${item.id_asiento});" class="text-decoration-none fw-bold" title="Ver asiento contable">${item.numero_comprobante || 'S/N'}</a>`
                            : `<span class="fw-bold" title="El asiento se abre desde su propio establecimiento">${item.numero_comprobante || 'S/N'}</span>`}</td>
                        <td>${docRefHtml(item)}</td>
                        <td><small>${item.referencia_detalle || item.concepto || ''}</small></td>
                        <td class="text-end ${de > 0 ? 'text-dark' : 'text-muted'}">${formatMoney(de)}</td>
                        <td class="text-end ${ha > 0 ? 'text-dark' : 'text-muted'}">${formatMoney(ha)}</td>
                        <td class="text-end fw-bold">${formatMoney(item.saldo_acumulado)}</td>
                    </tr>`;
                });
                // Cierre: totales del rango y saldo de la cuenta a la fecha final (el saldo del
                // último movimiento, que ya parte del saldo inicial).
                const totDe = json.data.reduce((s, it) => s + (parseFloat(it.debe) || 0), 0);
                const totHa = json.data.reduce((s, it) => s + (parseFloat(it.haber) || 0), 0);
                const saldoFinal = json.data.length
                    ? (parseFloat(json.data[json.data.length - 1].saldo_acumulado) || 0)
                    : saldoInicial;
                html += `<tr class="table-light fw-bold">
                        <td colspan="4" class="text-end">TOTALES</td>
                        <td class="text-end">${formatMoney(totDe)}</td>
                        <td class="text-end">${formatMoney(totHa)}</td>
                        <td></td>
                    </tr>
                    <tr class="fw-bold fst-italic" style="background-color:#f1f4f8;">
                        <td class="text-center">${fFin}</td>
                        <td colspan="5" class="text-end" title="Saldo de la cuenta a la fecha final del reporte">SALDO FINAL</td>
                        <td class="text-end">${formatMoney(sinCero(saldoFinal))}</td>
                    </tr>`;
                tbody.innerHTML = html;
                // Saldo final para «Ajustar esta cuenta» (estados_financieros_ajuste_manual.js).
                if (typeof EF_mayorSaldo === 'function') EF_mayorSaldo(codigoCuenta, sinCero(saldoFinal));
            } else {
                tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger">${json.error || 'Error al obtener el mayor'}</td></tr>`;
            }
        } catch (e) {
            console.error(e);
            loader.classList.add('d-none');
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">Error de red o servidor.</td></tr>';
        }
    }
</script>

<!-- Modal del Asiento Contable reutilizado para ver/editar el asiento desde el Mayor -->
<script>
    window.BASE_URL = '<?= $base ?>';
    window.EF_PUEDE_CREAR_ASIENTO = <?= !empty($permAsientos['crear']) ? 'true' : 'false' ?>;
</script>
<?php include __DIR__ . '/../asientos_contables/modal_asiento.php'; ?>
<script src="<?= $base ?>/js/modulos/asientos_contables_modal.js?v=<?= asset_ver('/js/modulos/asientos_contables_modal.js') ?>"></script>
<?php if (!empty($permAsientos['crear'])): // Asiento manual de ajuste desde esta pantalla ?>
<script>window.EF_AVISOS_ASIENTO_URL = '<?= $urlBaseReporte ?>/avisosAsientoManualAjax'; window.EF_USUARIO_ACTUAL = <?= (int) ($_SESSION['id_usuario'] ?? 0) ?>;</script>
<script src="<?= $base ?>/js/modulos/estados_financieros_ajuste_manual.js?v=<?= asset_ver('/js/modulos/estados_financieros_ajuste_manual.js') ?>"></script>
<?php endif; ?>
<?php if (!empty($permAsientos['actualizar'])): // Reemplazar una cuenta por otra desde el Mayor ?>
<script src="<?= $base ?>/js/modulos/estados_financieros_reemplazo_cuenta.js?v=<?= asset_ver('/js/modulos/estados_financieros_reemplazo_cuenta.js') ?>"></script>
<?php endif; ?>
<?php
// Modal común de la Comprobación con Contabilidad (botón de cada cuenta que no cuadra con su módulo).
// El modal de asiento ya está incluido arriba: el partial no debe repetirlo.
$GLOBALS['__cmg_modal_asiento_incluido'] = true;
require MVC_APP . '/views/partials/comprobacion_contable_modal.php';
?>
<script src="<?= $base ?>/js/modulos/estados_financieros_cuadre.js?v=<?= asset_ver('/js/modulos/estados_financieros_cuadre.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/saldos_iniciales_aviso.js?v=<?= asset_ver('/js/modulos/saldos_iniciales_aviso.js') ?>"></script>
<script>window.EF_PATENTE_PUEDE_EDITAR = <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>;</script>
<script src="<?= $base ?>/js/modulos/estados_financieros_patente.js?v=<?= asset_ver('/js/modulos/estados_financieros_patente.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/asientos_pendientes.js?v=<?= asset_ver('/js/modulos/asientos_pendientes.js') ?>"></script>

<!-- Modal reutilizable de Plan de Cuentas: lo abre el código de cada cuenta de nivel 5 del reporte.
     Necesita $centros y $proyectos (los envía el controlador). -->
<?php include __DIR__ . '/../plan_cuentas/modal.php'; ?>
<script>
    const PC_PUEDE_ACTUALIZAR = <?= !empty($permPlanCuentas['actualizar']) ? 'true' : 'false' ?>;
    const urlPlanCuentas = '<?= rtrim($base, '/') ?>/modulos/plan-cuentas';

    // Abre la ficha de la cuenta contable (código, nombre, estado, centro de costo, proyecto y
    // códigos SRI / Supercias). El código y el nivel nunca se editan; el resto solo si el usuario
    // tiene permiso de actualizar en Plan de Cuentas (lo confirma también el servidor).
    async function abrirCuentaContable(idCuenta) {
        try {
            const resp = await fetch(`${urlPlanCuentas}/getCuentaAjax?id=${idCuenta}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await resp.json();
            if (!json.ok) { Swal.fire('Error', json.error || 'No se pudo cargar la cuenta.', 'error'); return; }
            const puedeEditar = PC_PUEDE_ACTUALIZAR && !!(json.permisos && json.permisos.actualizar);
            abrirModalPCGeneral(json.data, { soloLectura: !puedeEditar });
        } catch (e) {
            console.error(e);
            Swal.fire('Error', 'Error de red al cargar la cuenta.', 'error');
        }
    }

    // Tras guardar desde el modal, regenerar el reporte para reflejar el nombre/estado nuevos.
    window.onAccountSaved = function(json) {
        Swal.fire({ icon: 'success', title: 'Cuenta actualizada', text: json.msg || '', timer: 1500, showConfirmButton: false });
        if (document.getElementById('content-reporte').innerHTML.trim() !== '') generarReporte();
    };
</script>

<!-- Modal del documento origen: lo abre la columna Documento Ref. del mayor auxiliar -->
<?php include __DIR__ . '/../documento_origen/modal_documento.php'; ?>
<script>window.DOCORIGEN_URL = '<?= $urlBaseReporte ?>/getDocumentoOrigenAjax';</script>
<script src="<?= $base ?>/js/modulos/documento_origen_modal.js?v=<?= asset_ver('/js/modulos/documento_origen_modal.js') ?>"></script>

<?php // «PDF firmado»: firma electrónica del PDF del reporte. ?>
<?php if (!empty($perm['actualizar'])): ?>
<?php include __DIR__ . '/modal_pdf_firmado.php'; ?>
<script src="<?= $base ?>/js/modulos/estados_financieros_pdf_firmado.js?v=<?= asset_ver('/js/modulos/estados_financieros_pdf_firmado.js') ?>"></script>
<?php endif; ?>

<?php // Datos societarios (Presentación Supercias): compañía, socios y administradores. ?>
<?php if (!empty($esSociedad)): ?>
<?php include __DIR__ . '/modal_datos_societarios.php'; ?>
<script src="<?= $base ?>/js/modulos/estados_financieros_societarios.js?v=<?= asset_ver('/js/modulos/estados_financieros_societarios.js') ?>"></script>
<?php // Presentación anual (Presentación Supercias): 4 estados comparativos y notas explicativas. ?>
<?php include __DIR__ . '/modal_presentacion_anual.php'; ?>
<script src="<?= $base ?>/js/modulos/estados_financieros_presentacion.js?v=<?= asset_ver('/js/modulos/estados_financieros_presentacion.js') ?>"></script>
<?php endif; ?>

<?php // Panel «Asistente IA» (docs/diseno/asistente-ajustes-eeff.md). ?>
<?php if (!empty($puedeAsistenteIa)): ?>
<?php include __DIR__ . '/panel_asistente_ia.php'; ?>
<script src="<?= $base ?>/js/modulos/estados_financieros_asistente_ia.js?v=<?= asset_ver('/js/modulos/estados_financieros_asistente_ia.js') ?>"></script>
<?php endif; ?>

<?php // Ventana «Personalizar» (columnas, orientación del PDF y filtros). ?>
<?php echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>

<script>
    // Apilar cada modal que se abre encima de otro (Comprobación con Contabilidad → Asiento;
    // Mayor → Asiento / Documento / Cuenta) por encima del anterior.
    // app.css fija `.modal { z-index: 5060 !important }` y `.modal-backdrop { 5055 !important }`:
    // un z-index inline normal no le gana, así que va con `important` y partiendo de 5060.
    // Sin esto todos quedan en 5060 y manda el orden en el HTML (el asiento salía por debajo).
    document.addEventListener('show.bs.modal', function (e) {
        const modalEl = e.target;
        if (!modalEl.classList || !modalEl.classList.contains('modal')) return;
        const abiertos = [...document.querySelectorAll('.modal.show')].filter(m => m !== modalEl);
        if (!abiertos.length) { modalEl.style.removeProperty('z-index'); return; }
        const tope = Math.max(...abiertos.map(m => parseInt(getComputedStyle(m).zIndex, 10) || 5060));
        const z = tope + 20;
        modalEl.style.setProperty('z-index', String(z), 'important');
        setTimeout(() => {
            // El fondo oscuro de ESTE modal (el de su instancia), no "el último de la página":
            // subir el fondo de otro modal lo dejaría tapando a su propio modal, sin poder usarlo.
            const inst = bootstrap.Modal.getInstance(modalEl);
            let fondo = inst && inst._backdrop && inst._backdrop._element;
            if (!fondo || !fondo.isConnected) {
                const todos = document.querySelectorAll('.modal-backdrop');
                fondo = todos.length > abiertos.length ? todos[todos.length - 1] : null;
            }
            if (fondo) fondo.style.setProperty('z-index', String(z - 5), 'important');
        }, 0);
    });
    document.addEventListener('hidden.bs.modal', function (e) {
        if (!e.target.classList || !e.target.classList.contains('modal')) return;
        e.target.style.removeProperty('z-index');
        // Bootstrap quita `modal-open` del body al cerrar cualquier modal: si queda otro abierto
        // debajo, se perdería su scroll.
        if (document.querySelector('.modal.show')) { document.body.classList.add('modal-open'); return; }
        // Red de seguridad: ya no queda ningún modal abierto. Si sobró un fondo oscuro (o el
        // bloqueo de scroll del body), la pantalla quedaría inutilizable hasta recargar: se limpia.
        setTimeout(() => {
            if (document.querySelector('.modal.show, .modal[style*="display: block"]')) return;
            document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }, 400);
    });
</script>
