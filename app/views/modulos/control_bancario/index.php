<?php
/** @var string $titulo */
/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $formas */
/** @var int $idFormaPago */
/** @var array $aniosDisponibles */
/** @var string $fechaInicio */
/** @var string $fechaFin */
/** @var array $resumen */
/** @var array $vistaConfig */
/** @var array $gruposDeCuentas */
/** @var bool $consolidado */

$base = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<?= \App\Helpers\PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig ?? []) ?>

<style>
    /* Tarjeta de control fija (§9): la tabla de abajo no tiene scroll interno, se extiende
       hacia abajo y hace scroll la página. Solo conserva el scroll horizontal. */
    .control-bancario-scroll { overflow-x: auto; }
    .control-bancario-scroll thead th {
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
        white-space: nowrap;
    }
    @media (max-width: 767.98px) {
        #modulo-control_bancario .control-bancario-scroll { max-height: none !important; height: auto !important; overflow-y: visible !important; }
    }
    /* Altura idéntica y explícita para todos los controles de filtros (ver §9). */
    #cb-form-filtros .form-select,
    #cb-form-filtros .form-control,
    #cb-form-filtros .btn { height: 28px; font-size: .75rem; }
    #cb-form-filtros .cb-lbl { font-size: .65rem; }
    #cb-aviso-fuente:empty, #cb-badge-conciliacion:empty { display: none; }
    .cb-row { cursor: pointer; }
    .cb-row:hover { background-color: rgba(0,0,0,.04); }

    /* Comprobación con contabilidad: tablas con el mismo estilo que los listados (Proveedores).
       La lista de partidas no tiene scroll propio: crece hacia abajo y scrollea el modal entero.
       `overflow: clip` (no `hidden`) redondea las esquinas sin crear un contenedor de scroll,
       que rompería el encabezado fijo. */
    .cb-comp-card { overflow: clip; }
    .cb-comp-card thead th {
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
        white-space: nowrap;
    }
    /* El mayor tiene 10 columnas: si no caben, su envoltorio da scroll horizontal (la tarjeta
       con `clip` lo recortaba sin barra). Un contenedor con overflow-x es contenedor de scroll,
       así que el encabezado ya no puede quedar fijo al bajar por el modal. El nombre no lleva
       "-scroll" a propósito: app.css le impondría un alto máximo en el celular. */
    .cb-comp-partidas { overflow: visible; }
    .cb-comp-mayor-wrap { overflow-x: auto; border-radius: inherit; }
    .cb-comp-mayor-wrap > .table { min-width: 100%; width: max-content; }
    .cb-comp-card .cb-comp-total td { background: #f8f9fa; border-top: 2px solid #dee2e6; }
    /* Mayor comparado: columnas de saldo acumulado separadas del detalle, y filtro "solo diferencias". */
    .cb-comp-card .cb-col-saldo { background-color: rgba(13, 110, 253, .04); }
    .cb-comp-card .cb-fila-dif > td:first-child { box-shadow: inset 3px 0 0 #dc3545; }
    .cb-solo-dif tr.cb-fila-ok { display: none; }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-control_bancario">

    <!-- ── Tarjeta de control fija (título + acciones / filtros / KPI del período) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex align-items-center flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-bank me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
            <div id="cb-badge-conciliacion" class="small"></div>
            <!-- ms-auto: aunque la fila se parta en pantallas angostas, los botones quedan a la
                 derecha. En pantallas medianas quedan solo con el ícono (el title lo explica). -->
            <div class="d-flex flex-wrap justify-content-end gap-1 ms-auto">
                <button type="button" class="btn btn-outline-warning btn-sm" onclick="CB_abrirModalPosfechados()" title="Cheques Posfechados">
                    <i class="bi bi-calendar-event"></i><span class="d-none d-xl-inline"> Cheques Posfechados</span>
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="CB_abrirComprobacionContable()" title="Comprobar con Contabilidad: compara el saldo según Ingresos/Egresos con el de la cuenta contable del banco">
                    <i class="bi bi-journal-check"></i><span class="d-none d-xl-inline"> Comprobar con Contabilidad</span>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="CB_abrirModalHistorialConciliaciones()" title="Historial de Conciliaciones">
                    <i class="bi bi-clock-history"></i><span class="d-none d-xl-inline"> Historial</span>
                </button>
                <button type="button" class="btn btn-success btn-sm" id="cb-btn-conciliar" onclick="CB_abrirModalConciliar()">
                    <i class="bi bi-check2-circle"></i><span class="d-none d-md-inline"> Conciliar Período</span>
                </button>
            </div>
        </div>
        <div class="card-body p-3">
            <form id="cb-form-filtros" class="d-flex flex-wrap align-items-start gap-2" onsubmit="event.preventDefault(); window.CB_fetchSearch(1);">
                <div style="width:340px;max-width:100%;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Cuenta Bancaria</label>
                    <select id="cb-forma" class="form-select form-select-sm shadow-none" onchange="window.CB_cambiarCuenta(this.value)">
                        <option value="">— Seleccione —</option>
                        <?php foreach ($formas as $f): ?>
                            <option value="<?= (int) $f['id'] ?>" <?= (int) $f['id'] === $idFormaPago ? 'selected' : '' ?>>
                                <?= htmlspecialchars($f['nombre'] . ($f['nombre_banco'] ? ' — ' . $f['nombre_banco'] : '') . ($f['numero_cuenta'] ? ' (' . $f['numero_cuenta'] . ')' : '')) ?>                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-check form-switch mt-1 mb-0" id="cb-consolidado-wrap" style="display:none;">
                        <input class="form-check-input" type="checkbox" id="cb-consolidado" <?= $consolidado ? 'checked' : '' ?> onchange="window.CB_toggleConsolidado(this.checked)">
                        <label class="form-check-label small" for="cb-consolidado" title="Une los movimientos de todos los establecimientos del mismo RUC que comparten esta cuenta bancaria">Consolidar por RUC</label>
                    </div>
                </div>
                <div style="width:110px;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Flujo</label>
                    <select class="form-select form-select-sm shadow-none" id="cb-flujo" onchange="window.CB_fetchSearch(1)">
                        <option value="TODOS" selected>Todos</option>
                        <option value="INGRESO">Ingresos</option>
                        <option value="EGRESO">Egresos</option>
                    </select>
                </div>
                <div style="width:130px;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Tipo</label>
                    <select class="form-select form-select-sm shadow-none" id="cb-tipo" onchange="window.CB_fetchSearch(1)">
                        <option value="" selected>Todos</option>
                        <option value="TRANSFERENCIA">Transferencia</option>
                        <option value="DEPOSITO">Depósito</option>
                        <option value="DEBITO">Débito</option>
                        <option value="CHEQUE">Cheque</option>
                        <option value="TARJETA">Tarjeta</option>
                        <option value="PAYPHONE">Payphone</option>
                        <option value="OTRO">Otro</option>
                    </select>
                </div>
                <div style="width:130px;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Cheques</label>
                    <select class="form-select form-select-sm shadow-none" id="cb-cheque" onchange="window.CB_fetchSearch(1)">
                        <option value="" selected>Todos</option>
                        <option value="NO_COBRADOS">No cobrados</option>
                        <option value="COBRADOS">Cobrados</option>
                        <option value="POSFECHADOS">Posfechados</option>
                    </select>
                </div>
                <div style="width:90px;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Año</label>
                    <select class="form-select form-select-sm shadow-none" id="cb-anio" onchange="window.CB_actualizarFechas()">
                        <?php foreach ($aniosDisponibles as $anio): ?>
                            <option value="<?= $anio ?>" <?= $anio === (int) date('Y') ? 'selected' : '' ?>><?= $anio ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="width:120px;">
                    <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Mes</label>
                    <select class="form-select form-select-sm shadow-none" id="cb-mes" onchange="window.CB_actualizarFechas()">
                        <option value="0">Todos</option>
                        <?php
                        $meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                        foreach ($meses as $i => $m): ?>
                            <option value="<?= $i + 1 ?>" <?= ($i + 1) === (int) date('n') ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <!-- Fechas juntas: si no caben, saltan de línea las dos a la vez. -->
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div style="width:125px;">
                        <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Fecha Inicio</label>
                        <input type="date" class="form-control form-control-sm shadow-none" id="cb-fecha-inicio" value="<?= htmlspecialchars($fechaInicio) ?>">
                    </div>
                    <div style="width:125px;">
                        <label class="form-label cb-lbl fw-bold text-muted text-uppercase mb-1 d-block">Fecha Fin</label>
                        <input type="date" class="form-control form-control-sm shadow-none" id="cb-fecha-fin" value="<?= htmlspecialchars($fechaFin) ?>">
                    </div>
                </div>
            </form>
            <!-- Aviso de origen de los datos cuando la cuenta no tiene cuenta contable (ver JS). -->
            <div id="cb-aviso-fuente" class="mt-2"></div>
        </div>
        <!-- Pie: indicadores a la izquierda y botón a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-wallet2 bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="cb-stat-saldo-inicial">$<?= number_format($resumen['saldo_inicial'] ?? 0, 2) ?></div>
                        <div class="cmg-control-card__stat-label">Saldo Inicial</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-down-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success" id="cb-stat-creditos">$<?= number_format($resumen['creditos'] ?? 0, 2) ?></div>
                        <div class="cmg-control-card__stat-label">Créditos (entradas)</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-up-circle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger" id="cb-stat-debitos">$<?= number_format($resumen['debitos'] ?? 0, 2) ?></div>
                        <div class="cmg-control-card__stat-label">Débitos (salidas)</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-bank bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-primary" id="cb-stat-saldo-final">$<?= number_format($resumen['saldo_final'] ?? 0, 2) ?></div>
                        <div class="cmg-control-card__stat-label">Saldo Final</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="submit" form="cb-form-filtros" class="btn btn-primary btn-sm shadow-sm px-3"><i class="bi bi-search"></i> Mostrar</button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Tabla Principal ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <?php
                    // Filtros del modal (botón embudo). Actúan DENTRO de la cuenta y el período
                    // elegidos en la tarjeta superior, que siguen mandando sobre los saldos.
                    // Filas de 12 columnas:
                    //   Movimiento: [Fecha 6][Fecha Banco 6]
                    //               [Fecha Cheque 6][Tipo 3][Dirección del cheque 3]
                    //               [Comprobante 3][Nº Cheque 3][Documento Ref. 3][Clasificado 3]
                    //   Valores:    [Debe 4][Haber 4][Saldo 4]
                    //   Tercero:    [Tercero 4][Beneficiario / Cliente 4][Concepto 4]
                    //               [Glosa 6][Observación 6]
                    $tM = 'Movimiento';
                    $filtrosControlBancario = [
                        ['tab' => $tM, 'key' => 'fecha',         'label' => 'Fecha del movimiento', 'icon' => 'bi-calendar-event', 'type' => 'date_range', 'grupo' => 'Movimiento', 'col' => 6, 'atajos' => true],
                        ['tab' => $tM, 'key' => 'fecha_banco',   'label' => 'Fecha Banco',     'icon' => 'bi-calendar-check',   'type' => 'date_range', 'grupo' => 'Movimiento', 'col' => 6],
                        ['tab' => $tM, 'key' => 'fecha_cheque',  'label' => 'Fecha del cheque', 'icon' => 'bi-calendar2-week',  'type' => 'date_range', 'grupo' => 'Movimiento', 'col' => 6],
                        ['tab' => $tM, 'key' => 'tipo',          'label' => 'Tipo',            'icon' => 'bi-tag',              'type' => 'select',     'grupo' => 'Movimiento', 'col' => 3, 'options' => [
                            ['v' => 'deposito',      'l' => 'Depósito'],
                            ['v' => 'transferencia', 'l' => 'Transferencia'],
                            ['v' => 'cheque',        'l' => 'Cheque'],
                            ['v' => 'debito',        'l' => 'Débito'],
                            ['v' => 'nota_debito',   'l' => 'Nota Débito'],
                            ['v' => 'nota_credito',  'l' => 'Nota Crédito'],
                            ['v' => 'tarjeta',       'l' => 'Tarjeta'],
                            ['v' => 'payphone',      'l' => 'Payphone'],
                            ['v' => 'otro',          'l' => 'Otro'],
                        ]],
                        ['tab' => $tM, 'key' => 'direccion',     'label' => 'Dirección (cheque)', 'icon' => 'bi-arrow-left-right', 'type' => 'select', 'grupo' => 'Movimiento', 'col' => 3, 'options' => [
                            ['v' => 'recibido', 'l' => 'Recibido'],
                            ['v' => 'emitido',  'l' => 'Emitido'],
                        ]],
                        ['tab' => $tM, 'key' => 'comprobante',   'label' => 'Comprobante',     'icon' => 'bi-journal-text',     'type' => 'text',       'grupo' => 'Movimiento', 'col' => 3],
                        ['tab' => $tM, 'key' => 'numero_cheque', 'label' => 'Nº Cheque',       'icon' => 'bi-hash',             'type' => 'text',       'grupo' => 'Movimiento', 'col' => 3],
                        ['tab' => $tM, 'key' => 'documento',     'label' => 'Documento Ref.',  'icon' => 'bi-file-text',        'type' => 'text',       'grupo' => 'Movimiento', 'col' => 3],
                        ['tab' => $tM, 'key' => 'clasificado',   'label' => 'Clasificación manual', 'icon' => 'bi-pencil-square', 'type' => 'select',   'grupo' => 'Movimiento', 'col' => 3, 'options' => [
                            ['v' => 'si', 'l' => 'Clasificado / conciliado'],
                            ['v' => 'no', 'l' => 'Sin clasificar'],
                        ]],
                        // Valores
                        ['tab' => $tM, 'key' => 'debe',          'label' => 'Monto Debe',      'icon' => 'bi-currency-dollar',  'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                        ['tab' => $tM, 'key' => 'haber',         'label' => 'Monto Haber',     'icon' => 'bi-currency-dollar',  'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                        ['tab' => $tM, 'key' => 'saldo',         'label' => 'Saldo',           'icon' => 'bi-wallet2',          'type' => 'number_range', 'grupo' => 'Valores', 'col' => 4],
                        // Tercero
                        ['tab' => $tM, 'key' => 'tercero',       'label' => 'Tercero',         'icon' => 'bi-person',           'type' => 'text',       'grupo' => 'Tercero', 'col' => 4],
                        ['tab' => $tM, 'key' => 'beneficiario',  'label' => 'Beneficiario / Cliente', 'icon' => 'bi-person-check', 'type' => 'text',    'grupo' => 'Tercero', 'col' => 4],
                        ['tab' => $tM, 'key' => 'concepto',      'label' => 'Concepto',        'icon' => 'bi-chat-left-text',   'type' => 'text',       'grupo' => 'Tercero', 'col' => 4],
                        ['tab' => $tM, 'key' => 'glosa',         'label' => 'Glosa',           'icon' => 'bi-text-paragraph',   'type' => 'text',       'grupo' => 'Tercero', 'col' => 6],
                        ['tab' => $tM, 'key' => 'observacion',   'label' => 'Observación',     'icon' => 'bi-sticky',           'type' => 'text',       'grupo' => 'Tercero', 'col' => 6],
                    ];
                    ?>
                    <link rel="stylesheet" href="<?= rtrim($base, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
                    <script src="<?= rtrim($base, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
                    <div id="fmBuscadorCB"></div>
                    <input type="hidden" id="cb-buscar" value="">
                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            if (!window.FiltrosModal) return;
                            // Sin pestaña Detalles: un movimiento bancario no tiene tablas hijas.
                            window.CB_filtros = new FiltrosModal({
                                // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                                estable: true,
                                secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                                fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/control_bancario') ?>,
                                containerId: 'fmBuscadorCB',
                                hiddenInputId: 'cb-buscar',
                                placeholder: 'Buscar en todas las columnas...',
                                titulo: 'Filtros de movimientos bancarios',
                                inputWidth: 420,
                                extraId: 'fmExtraCB',   // columnas + PDF + Excel, pegados al final del grupo
                                fields: <?= json_encode($filtrosControlBancario, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                                loadingTarget: '#cb-tbody',   // se atenúa mientras se busca
                                onApply: () => window.CB_fetchSearch && window.CB_fetchSearch(1),
                            });
                            window.CB_filtros.init();
                        });
                    </script>

                    <?php
                    $columnasTabla = [
                        'fecha_asiento' => 'Fecha',
                        'fecha_banco' => 'Fecha Banco',
                        'comprobante' => 'Comprobante',
                        'tipo' => 'Tipo',
                        'cheque' => 'Cheque',
                        'fecha_cheque' => 'Fecha Cheque',
                        'beneficiario_cheque' => 'Beneficiario / Cliente',
                        'documento' => 'Documento Ref.',
                        'tercero' => 'Tercero',
                        'glosa' => 'Glosa',
                        'debe' => 'Debe',
                        'haber' => 'Haber',
                        'saldo' => 'Saldo',
                    ];
                    ?>
                    <?php // FiltrosModal (extraId) mueve estos botones dentro del grupo del buscador; si el JS no corre, quedan aquí. ?>
                    <div id="fmExtraCB" class="btn-group btn-group-sm">
                        <?= \App\Helpers\PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig ?? [], $rutaModulo) ?>
                        <a id="cb-btn-pdf" href="#" class="btn btn-outline-danger" title="Descargar PDF"><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span></a>
                        <a id="cb-btn-excel" href="#" class="btn btn-outline-success" title="Descargar Excel"><i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span></a>
                    </div>
                    <div class="vr mx-1"></div>
                    <div class="btn-group btn-group-sm">
                        <a id="cb-btn-conciliacion-pdf" href="#" class="btn btn-outline-danger" title="Conciliación (PDF)"><i class="bi bi-file-earmark-pdf"></i> Conciliación</a>
                        <a id="cb-btn-conciliacion-excel" href="#" class="btn btn-outline-success" title="Conciliación (Excel)"><i class="bi bi-file-earmark-spreadsheet"></i> Conciliación</a>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <!-- Sin paginación: el listado muestra todo el período; aquí va el total. -->
                    <span id="cb-pagination-info" class="text-muted small fw-medium"></span>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="control-bancario-scroll w-100">
                <table class="table table-hover table-sm mb-0 align-middle" id="cb-tabla">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 sortable-header" role="button" data-sort="fecha_asiento" data-col="fecha_asiento">Fecha <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="fecha_banco" data-col="fecha_banco">Fecha Banco <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="numero_comprobante" data-col="comprobante">Comprobante <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="tipo_transaccion" data-col="tipo">Tipo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="numero_cheque" data-col="cheque">Cheque <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="fecha_cheque" data-col="fecha_cheque">Fecha Cheque <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="beneficiario_cheque" data-col="beneficiario_cheque">Beneficiario / Cliente <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="documento_referencia" data-col="documento">Documento Ref. <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="nombre_entidad" data-col="tercero">Tercero <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" role="button" data-sort="referencia_detalle" data-col="glosa">Glosa <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" role="button" data-sort="debe" data-col="debe">Debe <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" role="button" data-sort="haber" data-col="haber">Haber <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end pe-3 sortable-header" role="button" data-sort="saldo_acumulado" data-col="saldo">Saldo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        </tr>
                    </thead>
                    <tbody id="cb-tbody">
                        <tr><td colspan="13" class="text-center py-5 text-muted"><i class="bi bi-bank fs-3 d-block mb-2"></i>Seleccione una cuenta bancaria.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Clasificación de Movimiento ═══════════════════ -->
<div class="modal fade" id="modalClasificacionCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Clasificar Movimiento</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="cbm-id-asiento-detalle">
                <input type="hidden" id="cbm-id-asiento">
                <!-- Anclaje alternativo al cobro/pago, para cuentas sin cuenta contable (sin asiento). -->
                <input type="hidden" id="cbm-origen-tipo">
                <input type="hidden" id="cbm-origen-id">
                <input type="hidden" id="cbm-id-empresa">
                <input type="hidden" id="cbm-id-forma-pago">
                <!-- ── Encabezado: TODO lo que no se edita aquí ──────────────────────────
                     Los datos del movimiento y, cuando viene de un ingreso/egreso, también su
                     tipo, cheque y glosa: se corrigen en ese documento, no en la conciliación.
                     Abajo solo queda lo que este módulo sí decide. -->
                <div class="p-2 border rounded-3 bg-light mb-3">
                    <div class="row g-1 small">
                        <div class="col-6"><span class="text-muted">Fecha:</span> <span id="cbm-info-fecha" class="fw-bold"></span></div>
                        <div class="col-6"><span class="text-muted">Comprobante:</span> <span id="cbm-info-comprobante" class="fw-bold"></span></div>
                        <div class="col-12" id="cbm-info-establecimiento-wrap" style="display:none;"><span class="text-muted">Establecimiento:</span> <span id="cbm-info-establecimiento" class="fw-bold text-info"></span></div>
                        <div class="col-12"><span class="text-muted">Glosa:</span> <span id="cbm-info-glosa"></span></div>
                        <!-- Cliente que pagó (ingreso) o beneficiario/proveedor/empleado al que se le pagó (egreso). -->
                        <div class="col-12"><span class="text-muted" id="cbm-info-beneficiario-label">Beneficiario / Cliente:</span> <span id="cbm-info-beneficiario" class="fw-bold"></span></div>
                        <div class="col-6"><span class="text-muted">Monto:</span> <span id="cbm-info-monto" class="fw-bold"></span></div>
                        <!-- Solo cuando el movimiento viene de un documento (ver JS). -->
                        <div class="col-6 cbm-info-doc" style="display:none;"><span class="text-muted">Tipo:</span> <span id="cbm-info-tipo" class="fw-bold"></span></div>
                        <div class="col-6 cbm-info-doc" id="cbm-info-cheque-wrap" style="display:none;"><span class="text-muted">Nº Cheque:</span> <span id="cbm-info-numero-cheque" class="fw-bold"></span> <span id="cbm-info-direccion" class="text-muted"></span></div>
                        <div class="col-6 cbm-info-doc" id="cbm-info-fecha-cheque-wrap" style="display:none;"><span class="text-muted">Fecha del cheque:</span> <span id="cbm-info-fecha-cheque" class="fw-bold"></span></div>
                        <div class="col-12 cbm-info-doc" id="cbm-info-observacion-wrap" style="display:none;"><span class="text-muted">Observación:</span> <span id="cbm-info-observacion"></span></div>
                        <!-- Estado de cobro del cheque (solo para movimientos tipo Cheque). -->
                        <div class="col-12 mt-1" id="cbm-info-estado-wrap" style="display:none;">
                            <span class="text-muted">Estado:</span> <span id="cbm-info-estado"></span>
                        </div>
                    </div>
                    <div class="border-top mt-2 pt-1 text-muted d-none" style="font-size:.72rem;" id="cbm-aviso-documento">
                        <i class="bi bi-lock-fill me-1"></i>
                        Datos del <strong>ingreso/egreso</strong> que originó el movimiento: se corrigen en ese documento.
                    </div>
                </div>
                <!-- Cómo marcarlo como cobrado (solo visible en cheques aún en circulación). -->
                <div class="alert alert-warning py-2 px-3 small mb-3 d-none" id="cbm-ayuda-cobro">
                    <i class="bi bi-info-circle me-1"></i>
                    Para marcar este cheque como <strong>cobrado</strong>, registre abajo la
                    <strong>Fecha Banco</strong> (el día en que el banco lo hizo efectivo) y guarde.
                    El egreso mostrará el cheque como cobrado y ya no permitirá cambiarle la fecha ni anularlo.
                </div>

                <!-- ── Editable ────────────────────────────────────────────────────────── -->
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small fw-bold mb-1">Fecha Banco (conciliación)</label>
                        <div class="input-group input-group-sm">
                            <input type="date" id="cbm-fecha-banco" class="form-control form-control-sm shadow-none">
                            <!-- Solo en cheques: copia la fecha de emisión del cheque a la Fecha Banco
                                 (caso común: el banco lo hizo efectivo el mismo día que se giró). -->
                            <button type="button" class="btn btn-outline-secondary d-none" id="cbm-btn-copiar-fecha-cheque"
                                    onclick="window.CB_copiarFechaChequeABanco()"
                                    title="Copiar la fecha de emisión del cheque a la Fecha Banco">
                                <i class="bi bi-calendar2-check"></i>
                            </button>
                        </div>
                        <div class="form-text">Día en que el banco lo hizo efectivo. En un cheque, llenarla lo marca como <strong>cobrado</strong>.</div>
                    </div>
                    <!-- Solo para movimientos SIN documento detrás (asientos manuales): ahí este
                         módulo es el único lugar donde se pueden anotar estos datos. -->
                    <div class="col-6 cbm-editable">
                        <label class="form-label small fw-bold mb-1">Tipo de Transacción <span class="text-danger">*</span></label>
                        <select id="cbm-tipo" class="form-select form-select-sm shadow-none" onchange="window.CB_toggleCampoCheque(this.value)">
                            <option value="DEPOSITO">Depósito</option>
                            <option value="CHEQUE">Cheque</option>
                            <option value="TRANSFERENCIA">Transferencia</option>
                            <option value="NOTA_DEBITO">Nota Débito</option>
                            <option value="NOTA_CREDITO">Nota Crédito</option>
                            <option value="OTRO" selected>Otro</option>
                        </select>
                    </div>
                    <div class="col-12 cbm-editable d-none row g-2" id="cbm-div-cheque">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Dirección del Cheque</label>
                            <select id="cbm-direccion" class="form-select form-select-sm shadow-none bg-light" disabled>
                                <option value="RECIBIDO">Recibido (cobro cliente)</option>
                                <option value="EMITIDO">Emitido (pago proveedor)</option>
                            </select>
                            <div class="form-text">Automática: ingreso = recibido, egreso = emitido.</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Nº Cheque <span class="text-danger">*</span></label>
                            <input type="text" id="cbm-numero-cheque" class="form-control form-control-sm shadow-none" maxlength="50">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Fecha del Cheque</label>
                            <input type="date" id="cbm-fecha-cheque" class="form-control form-control-sm shadow-none">
                            <div class="form-text">Si es futura, aparecerá como "Posfechado".</div>
                        </div>
                    </div>
                    <div class="col-12 cbm-editable">
                        <label class="form-label small fw-bold mb-1">Observación</label>
                        <input type="text" id="cbm-observacion" class="form-control form-control-sm shadow-none" maxlength="255">
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-danger btn-sm" id="cbm-btn-quitar" onclick="window.CB_quitarClasificacion()">
                    <i class="bi bi-trash me-1"></i> Quitar clasificación
                </button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary btn-sm px-4" onclick="window.CB_guardarClasificacion()">
                        <i class="bi bi-check-lg me-1"></i> Guardar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Cheques Posfechados ═══════════════════ -->
<div class="modal fade" id="modalPosfechadosCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-warning py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-calendar-event me-2"></i>Cheques Posfechados</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 position-relative">
                <div id="cb-posf-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Cargando cheques posfechados...</div>
                </div>
                <ul class="nav nav-tabs mb-2" id="cb-tabs-posfechados">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#cb-tab-recibidos" type="button">Recibidos (de clientes)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cb-tab-emitidos" type="button">Emitidos (a proveedores)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cb-tab-emitidos-emp" type="button">Emitidos a Empleados</button></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="cb-tab-recibidos">
                        <div class="table-responsive" style="max-height:400px;overflow-y:auto;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Fecha Cheque</th><th>Nº Cheque</th><th>Cuenta</th><th>Cliente</th><th class="text-end">Monto</th><th class="text-center" style="width:1%"></th></tr></thead>
                                <tbody id="cb-tbody-posf-recibidos"><tr><td colspan="6" class="text-center text-muted py-4">Cargando…</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="cb-tab-emitidos">
                        <div class="table-responsive" style="max-height:400px;overflow-y:auto;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Fecha Cheque</th><th>Nº Cheque</th><th>Cuenta</th><th>Proveedor</th><th class="text-end">Monto</th><th class="text-center" style="width:1%"></th></tr></thead>
                                <tbody id="cb-tbody-posf-emitidos"><tr><td colspan="6"class="text-center text-muted py-4">Cargando…</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="cb-tab-emitidos-emp">
                        <div class="table-responsive" style="max-height:400px;overflow-y:auto;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light"><tr><th>Fecha Cheque</th><th>Nº Cheque</th><th>Cuenta</th><th>Empleado</th><th class="text-end">Monto</th><th class="text-center" style="width:1%"></th></tr></thead>
                                <tbody id="cb-tbody-posf-emitidos-emp"><tr><td colspan="6"class="text-center text-muted py-4">Cargando…</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Conciliar Período ═══════════════════ -->
<div class="modal fade" id="modalConciliarCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-check2-circle me-2"></i>Marcar Período como Conciliado</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="p-2 border rounded-3 bg-light mb-3 small">
                    <div><span class="text-muted">Cuenta:</span> <span id="cbc-info-cuenta" class="fw-bold"></span></div>
                    <div><span class="text-muted">Período:</span> <span id="cbc-info-periodo" class="fw-bold"></span></div>
                    <div><span class="text-muted">Saldo final según el sistema:</span> <span id="cbc-info-saldo-sistema" class="fw-bold"></span></div>
                    <!-- Comprobación rápida contra la contabilidad (se llena por AJAX). -->
                    <div id="cbc-info-contable" class="mt-1"></div>
                </div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Saldo según estado de cuenta del banco (opcional)</label>
                        <input type="number" step="0.01" id="cbc-saldo-banco" class="form-control form-control-sm shadow-none" placeholder="0.00">
                        <div class="form-text">Si lo indicas y no coincide con el saldo del sistema, se te avisará antes de confirmar.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Observaciones</label>
                        <textarea id="cbc-observaciones" class="form-control form-control-sm shadow-none" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success btn-sm px-4" onclick="window.CB_confirmarConciliar()">
                    <i class="bi bi-lock-fill me-1"></i> Conciliar y Bloquear Período
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Comprobación con Contabilidad ═══════════════════ -->
<div class="modal fade" id="modalComprobacionContableCB" tabindex="-1" aria-hidden="true">
    <!-- Más ancho que modal-xl: el mayor comparado tiene 10 columnas. -->
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width:min(1500px, 96vw);">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-journal-check me-2"></i>Comprobación con Contabilidad</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 position-relative">
                <div id="cb-comp-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Comparando con la contabilidad...</div>
                </div>
                <div id="cb-comp-contenido"></div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════ MODAL: Historial de Conciliaciones ═══════════════════ -->
<div class="modal fade" id="modalHistorialConciliacionesCB" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-secondary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-clock-history me-2"></i>Historial de Conciliaciones</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 position-relative">
                <div id="cb-hist-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small text-muted">Cargando historial de conciliaciones...</div>
                </div>
                <div class="table-responsive" style="max-height:420px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Período</th><th class="text-end">Saldo Final</th><th class="text-end">Saldo Banco</th>
                                <th>Usuario</th><th>Estado</th><th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cb-tbody-conciliaciones"><tr><td colspan="6" class="text-center text-muted py-4">Cargando…</td></tr></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    const CB_PERM_ELIMINAR = <?= !empty($perm['eliminar']) ? 'true' : 'false' ?>;
    // Botón «Cobrado» del modal de cheques posfechados (registra la Fecha Banco).
    const CB_PERM_ACTUALIZAR = <?= !empty($perm['actualizar']) ? 'true' : 'false' ?>;
    const RUTA_MODULO_CB = "<?= $rutaModulo ?>";
    const CB_URL_BASE = "<?= $urlBase ?>";
    window.BASE_URL = '<?= $base ?>';
    // Mapa id_forma_pago -> cantidad de establecimientos que comparten esa cuenta real (mismo
    // banco + número de cuenta) dentro del RUC accesible. Solo tiene entradas para cuentas que
    // SÍ tienen con qué consolidar; controla cuándo se muestra el switch "Consolidar por RUC".
    window.CB_GRUPOS_CUENTAS = <?= json_encode(array_map('count', $gruposDeCuentas ?? []), JSON_UNESCAPED_UNICODE) ?>;
    window.CB_CONSOLIDADO_INICIAL = <?= $consolidado ? 'true' : 'false' ?>;
    // Pestaña del modal "Cheques Posfechados" a abrir al entrar desde el aviso del navbar
    // ('recibidos' | 'emitidos' | ''); viene de sesión, así la URL queda limpia.
    window.CB_ABRIR_POSFECHADOS = <?= json_encode(in_array($abrirPosfechados ?? '', ['recibidos', 'emitidos'], true) ? $abrirPosfechados : '') ?>;
    // Todas las cuentas se arman desde los cobros y pagos de Ingresos/Egresos (no desde el
    // mayor contable), así que ya no hay aviso de "cuenta sin contabilidad".
    window.CB_CUENTAS_SIN_CONTABILIDAD = [];
</script>
<?= \App\Helpers\PreferenciasHelper::getJavascriptVariables($rutaModulo) ?>
<?php include __DIR__ . '/../asientos_contables/modal_asiento.php'; ?>
<script src="<?= $base ?>/js/modulos/asientos_contables_modal.js?v=<?= asset_ver('/js/modulos/asientos_contables_modal.js') ?>"></script>
<?php // El buscador del listado (FiltrosModal) se inicializa junto a la tabla, en la cabecera de la tarjeta. ?>
<script src="<?= $base ?>/js/modulos/control_bancario.js?v=<?= asset_ver('/js/modulos/control_bancario.js') ?>"></script>
