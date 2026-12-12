<?php /** @var string $rutaModulo @var array $formas @var array $conceptos @var array $vendedores @var array $anios */ ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .rie-scroll { overflow-x: auto; }
    .rie-scroll thead th { background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; white-space: nowrap; }
    /* Altura idéntica y explícita para todos los controles de filtros */
    #form-filtros-rie .form-select,
    #form-filtros-rie .form-control,
    #form-filtros-rie .btn { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-reporte_ingresos_egresos .rie-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-reporte_ingresos_egresos">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-arrow-down-up me-2 text-primary"></i>Reporte de Ingresos y Egresos</h5>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-rie" onsubmit="return false;">

                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_flujo') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mostrar<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-tipo-flujo', 'tipo_flujo') ?></label>
                        <select id="rie-tipo-flujo" class="form-select form-select-sm shadow-none border" style="width:150px;">
                            <option value="AMBOS">Ingresos y Egresos</option>
                            <option value="INGRESO">Solo Ingresos</option>
                            <option value="EGRESO">Solo Egresos</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Ver por<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-ver-por', 'ver_por') ?></label>
                        <select id="rie-ver-por" class="form-select form-select-sm shadow-none border" style="width:170px;">
                            <option value="COMPROBANTE" selected>Documento (agrupado)</option>
                            <option value="DETALLE">Documento (detalle)</option>
                            <option value="TERCERO">Tercero (resumen)</option>
                            <option value="FORMA">Forma de cobro/pago</option>
                            <option value="FECHA">Fecha (total por día)</option>
                            <option value="MES">Mes</option>
                            <option value="TIEMPO">Tiempo de cobro/pago</option>
                            <option value="ANTICIPOS">Anticipos (saldos)</option>
                        </select>
                    </div>
                    <div id="rie-tramos-wrap" class="d-none" title="Tramos de días desde la emisión del documento hasta su cobro o pago">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tramos<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-tramos', 'tramos') ?></label>
                        <select id="rie-tramos" class="form-select form-select-sm shadow-none border" style="width:170px;">
                            <?php foreach ($tramosOpciones as $valor => $texto): ?>
                                <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($texto) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'estado') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Estado<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-estado', 'estado') ?></label>
                        <select id="rie-estado" class="form-select form-select-sm shadow-none border" style="width:110px;">
                            <option value="VIGENTES" selected>Vigentes</option>
                            <option value="ANULADO">Anulados</option>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'movimientos') ?> title="Solo monetarios: deja fuera lo cobrado o pagado con formas que no mueven dinero (Anticipo, Otros). Solo no monetarios: muestra únicamente eso">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Movimientos<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-movimientos', 'movimientos') ?></label>
                        <select id="rie-movimientos" class="form-select form-select-sm shadow-none border" style="width:140px;">
                            <option value="TODOS" selected>Todos</option>
                            <option value="MONETARIOS">Solo monetarios</option>
                            <option value="NO_MONETARIOS">Solo no monetarios</option>
                        </select>
                    </div>
                    <?php
                    // Año y Mes llenan Desde/Hasta solos (mes elegido: ese mes; «Todo el año»: el año
                    // completo). Si se cambian las fechas a mano, Año y Mes pasan a «—» (rango libre).
                    $rieAnios = array_values(array_unique(array_merge([(int) date('Y')], array_map('intval', $anios ?? []))));
                    rsort($rieAnios);
                    $rieMeses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                    ?>
                    <div title="Al elegir el año (y el mes), las fechas Desde y Hasta se ponen solas">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                        <select id="rie-anio" class="form-select form-select-sm shadow-none border" style="width:85px;">
                            <option value="">—</option>
                            <?php foreach ($rieAnios as $a): ?>
                                <option value="<?= $a ?>"<?= $a === (int) date('Y') ? ' selected' : '' ?>><?= $a ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div title="Elija un mes para ver solo ese mes; «Todo el año» toma el año completo">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mes</label>
                        <select id="rie-mes" class="form-select form-select-sm shadow-none border" style="width:120px;">
                            <option value="">—</option>
                            <option value="0">Todo el año</option>
                            <?php foreach ($rieMeses as $n => $nombre): ?>
                                <option value="<?= $n ?>"<?= $n === (int) date('n') ? ' selected' : '' ?>><?= $nombre ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Desde</label>
                        <input type="date" id="rie-fecha-desde" class="form-control form-control-sm shadow-none border" style="width:115px;" value="<?= date('Y-m-01') ?>">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Hasta</label>
                        <input type="date" id="rie-fecha-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;" value="<?= date('Y-m-t') ?>">
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tercero') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo de tercero<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-tercero-tipo', 'tercero_tipo') ?></label>
                        <select id="rie-tercero-tipo" class="form-select form-select-sm shadow-none border" style="width:130px;">
                            <option value="">Todos</option>
                            <option value="CLIENTE">Cliente</option>
                            <option value="PROVEEDOR">Proveedor</option>
                            <option value="EMPLEADO">Empleado</option>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tercero') ?> class="position-relative" style="flex:1 1 170px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Cliente/Proveedor/Empleado</label>
                        <input type="text" id="rie-tercero-txt" class="form-control form-control-sm shadow-none border" placeholder="Nombre / RUC…" autocomplete="off">
                        <input type="hidden" id="rie-tercero-id">
                        <div id="rie-tercero-drop" class="list-group shadow position-absolute w-100 d-none" style="z-index:1050;max-height:220px;overflow:auto;margin-top:2px;"></div>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vendedor') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Vendedor<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-vendedor', 'vendedor') ?></label>
                        <select id="rie-vendedor" class="form-select form-select-sm shadow-none border" style="width:170px;"
                                title="Cobros de las facturas y recibos de venta de este vendedor. Los egresos no tienen vendedor.">
                            <option value="0">Todos</option>
                            <?php foreach ($vendedores as $vd): ?>
                                <option value="<?= (int)$vd['id'] ?>"><?= htmlspecialchars($vd['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'forma') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Forma de cobro/pago<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-forma', 'forma') ?></label>
                        <select id="rie-forma" class="form-select form-select-sm shadow-none border" style="width:170px;">
                            <option value="0">Todas</option>
                            <?php foreach ($formas as $fp): ?>
                                <option value="<?= (int)$fp['id'] ?>"><?= htmlspecialchars($fp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'operacion_bancaria') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Operación bancaria<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-opbanc', 'opbanc') ?></label>
                        <select id="rie-opbanc" class="form-select form-select-sm shadow-none border" style="width:150px;">
                            <option value="">Todas</option>
                            <option value="TRANSFERENCIA">Transferencia</option>
                            <option value="DEPOSITO">Depósito</option>
                            <option value="DEBITO">Débito</option>
                            <option value="CHEQUE">Cheque</option>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'concepto') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Concepto<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-concepto', 'concepto') ?></label>
                        <select id="rie-concepto" class="form-select form-select-sm shadow-none border" style="width:170px;">
                            <option value="0">Todos</option>
                            <?php foreach ($conceptos as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (!empty($proyectos)): // solo si la empresa tiene proyectos ?>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'proyecto') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Proyecto<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-proyecto', 'proyecto') ?></label>
                        <select id="rie-proyecto" class="form-select form-select-sm shadow-none border" style="width:170px;">
                            <option value="0">Todos</option>
                            <?php foreach ($proyectos as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['nombre'] . ($p['estado'] !== 'activo' ? ' (cerrado)' : '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_documento') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo de documento<?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rie-tipo-doc', 'tipo_doc') ?></label>
                        <select id="rie-tipo-doc" class="form-select form-select-sm shadow-none border" style="width:140px;">
                            <option value="">Todos</option>
                            <option value="FACTURA">Factura</option>
                            <option value="RECIBO">Recibo</option>
                            <option value="COMPRA">Compra</option>
                            <option value="LIQUIDACION">Liquidación</option>
                            <option value="SALDO_INICIAL">Saldo inicial</option>
                            <option value="MANUAL">Manual</option>
                            <option value="OTRO">Otro</option>
                            <option value="ROL">Rol</option>
                        </select>
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'monto_min') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Monto ≥</label>
                        <input type="number" id="rie-monto-min" class="form-control form-control-sm shadow-none border" style="width:90px;" step="0.01" placeholder="0">
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'monto_max') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Monto ≤</label>
                        <input type="number" id="rie-monto-max" class="form-control form-control-sm shadow-none border" style="width:90px;" step="0.01" placeholder="∞">
                    </div>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'buscar') ?> style="flex:1 1 300px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Búsqueda libre</label>
                        <input type="text" id="rie-buscar" class="form-control form-control-sm shadow-none border" placeholder="Número, documento, descripción, observaciones, tercero…">
                    </div>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros). -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat" title="Todo lo cobrado, incluido lo pagado con anticipo (como en el módulo de Ingresos)">
                    <i class="bi bi-arrow-down-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success" id="rie-kpi-ing">$0.00</div>
                        <div class="cmg-control-card__stat-label">Ingresos cobrados <span id="rie-n-ing"></span></div>
                    </div>
                </div>
                <div class="cmg-control-card__stat" title="Todo lo pagado, incluido lo pagado con anticipo (como en el módulo de Egresos)">
                    <i class="bi bi-arrow-up-circle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger" id="rie-kpi-egr">$0.00</div>
                        <div class="cmg-control-card__stat-label">Egresos pagados <span id="rie-n-egr"></span></div>
                    </div>
                </div>
                <div class="cmg-control-card__stat" title="Parte cancelada con formas de tipo Anticipo u Otros: no entra ni sale dinero de caja o bancos">
                    <i class="bi bi-piggy-bank bg-warning bg-opacity-10 text-warning"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-warning-emphasis" id="rie-kpi-ant">$0.00</div>
                        <div class="cmg-control-card__stat-label">No monetario <span id="rie-kpi-ant-det" class="text-muted"></span></div>
                    </div>
                </div>
                <div class="cmg-control-card__stat" title="Cobrado − aplicado con anticipo / pagado − aplicado con anticipo">
                    <i class="bi bi-cash-stack bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-info-emphasis" id="rie-kpi-dinero">$0.00</div>
                        <div class="cmg-control-card__stat-label">Entrada / salida de dinero</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat" title="Entrada de dinero − salida de dinero">
                    <i class="bi bi-calculator bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-primary" id="rie-kpi-neto">$0.00</div>
                        <div class="cmg-control-card__stat-label">Neto (dinero)</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="rieBtnLimpiar" title="Limpiar filtros"><i class="bi bi-eraser me-1"></i>Limpiar</button>
                <button type="button" class="btn btn-primary btn-sm shadow-sm" id="rieBtnGenerar"><i class="bi bi-search me-1"></i>Mostrar</button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Tabla ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-danger" id="rieBtnPdf" disabled><i class="bi bi-file-earmark-pdf"></i> PDF</button>
                    <button type="button" class="btn btn-outline-success" id="rieBtnExcel" disabled><i class="bi bi-file-earmark-spreadsheet"></i> Excel</button>
                </div>
                <span id="rie-nota-anticipos" class="small text-muted d-none">
                    <i class="bi bi-info-circle me-1"></i>Anticipos usa solo las fechas, Mostrar, el cliente/proveedor y la búsqueda.
                    Elija un cliente o proveedor para ver sus movimientos.
                </span>
                <span id="rie-nota-tiempo" class="small text-muted d-none">
                    <i class="bi bi-info-circle me-1"></i>Días desde la emisión de cada factura, recibo, compra o saldo inicial hasta su cobro o pago; el valor va en su tramo.
                </span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="rie-scroll">
                <table id="rie-tabla" class="table table-sm table-hover table-striped mb-0" style="font-size:0.82rem;">
                    <?php // La cabecera la arma el servidor según la vista y las columnas que la empresa
                          // dejó visibles («Personalizar»); los colspan usan ese número de columnas. ?>
                    <thead class="table-light" id="rie-thead"></thead>
                    <tbody id="rie-tbody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const RUTA = '<?= $rutaModulo ?>';
    const BASE = '<?= $base ?>';
    const $ = id => document.getElementById(id);
    const money = n => '$' + (parseFloat(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Columnas de la vista Documento (agrupado) para la cabecera antes de la primera consulta
    // (visible = según «Personalizar»). Después, la cabecera la entrega el servidor con las filas.
    let CAB_INICIO = <?= json_encode($cabInicio, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    let nCols = 1;          // columnas visibles de la tabla: colspan de las filas de aviso
    let hayReporte = false; // ¿hay un reporte en pantalla? (para rehacerlo tras personalizar)

    const filaAviso = html => `<tr><td colspan="${nCols}" class="text-center py-4">${html}</td></tr>`;

    function cabeceraInicio() {
        const cols = CAB_INICIO.filter(c => c.visible);
        nCols = Math.max(1, cols.length);
        $('rie-thead').innerHTML = '<tr>' + cols.map((c, i) => {
            const cls = [c.clase, i === 0 ? 'ps-3' : '', i === cols.length - 1 ? 'pe-3' : ''].filter(Boolean).join(' ');
            return `<th data-col="${esc(c.clave)}"${cls ? ` class="${cls}"` : ''}>${esc(c.titulo)}</th>`;
        }).join('') + '</tr>';
        $('rie-tbody').innerHTML = `<tr><td colspan="${nCols}" class="text-center py-5 text-muted"><i class="bi bi-funnel fs-3 d-block mb-2"></i>Ajuste los filtros y presione <strong>Mostrar</strong>.</td></tr>`;
    }

    function filtros() {
        return {
            tipo_flujo: $('rie-tipo-flujo').value,
            ver_por: $('rie-ver-por').value,
            tramos: $('rie-tramos').value,
            fecha_desde: $('rie-fecha-desde').value,
            fecha_hasta: $('rie-fecha-hasta').value,
            tercero_tipo: $('rie-tercero-tipo').value,
            tercero_id: $('rie-tercero-id').value || 0,
            id_vendedor: $('rie-vendedor').value,
            id_forma: $('rie-forma').value,
            operacion_bancaria: $('rie-opbanc').value,
            id_concepto: $('rie-concepto').value,
            id_proyecto: $('rie-proyecto')?.value || 0,
            estado: $('rie-estado').value,
            movimientos: $('rie-movimientos').value,
            tipo_documento: $('rie-tipo-doc').value,
            monto_min: $('rie-monto-min').value,
            monto_max: $('rie-monto-max').value,
            buscar: $('rie-buscar').value.trim(),
        };
    }

    async function generar() {
        const f = filtros();
        const tbody = $('rie-tbody');
        const vp = f.ver_por;
        $('rie-nota-anticipos').classList.toggle('d-none', vp !== 'ANTICIPOS');
        $('rie-nota-tiempo').classList.toggle('d-none', vp !== 'TIEMPO');
        // Mientras llega la respuesta se conserva la cabecera anterior: el aviso ocupa sus columnas.
        tbody.innerHTML = filaAviso('<span class="text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Generando…</span>');
        $('rieBtnPdf').disabled = true; $('rieBtnExcel').disabled = true;

        try {
            const params = new URLSearchParams(f);
            const res = await fetch(`${BASE}/${RUTA}/generarAjax?${params.toString()}`);
            const json = await res.json();
            if (!json.ok) { tbody.innerHTML = filaAviso(`<span class="text-danger">${esc(json.mensaje || 'Error')}</span>`); return; }

            // Cabecera de la vista (Anticipos: resumen o movimientos de un tercero), con las
            // columnas que la empresa dejó visibles; las filas traen las mismas.
            $('rie-thead').innerHTML = json.head;
            nCols = json.columnas || 1;
            hayReporte = true;
            tbody.innerHTML = json.rows;
            const s = json.stats;
            $('rie-kpi-ing').textContent  = money(s.total_ingresos);
            $('rie-kpi-egr').textContent  = money(s.total_egresos);
            $('rie-n-ing').textContent = '(' + s.n_ingresos + ')';
            $('rie-n-egr').textContent = '(' + s.n_egresos + ')';
            // Anticipo y dinero: el valor del flujo elegido o, con ambos, "ingresos / egresos".
            const par = (ing, egr) => f.tipo_flujo === 'INGRESO' ? money(ing)
                : f.tipo_flujo === 'EGRESO' ? money(egr) : money(ing) + ' / ' + money(egr);
            $('rie-kpi-ant').textContent    = par(s.no_monetario_ingresos, s.no_monetario_egresos);
            $('rie-kpi-dinero').textContent = par(s.caja_ingresos, s.caja_egresos);
            $('rie-kpi-ant-det').textContent = f.tipo_flujo === 'AMBOS' ? '(ing. / egr.)' : '';
            $('rie-kpi-neto').textContent = money(s.neto);
            $('rie-kpi-neto').classList.toggle('text-primary', s.neto >= 0);
            $('rie-kpi-neto').classList.toggle('text-danger', s.neto < 0);

            $('rieBtnPdf').disabled = json.total === 0;
            $('rieBtnExcel').disabled = json.total === 0;
            $('rieBtnPdf').onclick   = () => CMG_descargar(json.pdf_url);
            $('rieBtnExcel').onclick = () => CMG_descargar(json.excel_url);
        } catch (e) {
            tbody.innerHTML = filaAviso('<span class="text-danger">Error de comunicación.</span>');
        }
    }

    // Autocomplete de tercero (según tipo). Requiere elegir un tipo distinto de "Todos".
    let _t = null;
    $('rie-tercero-txt').addEventListener('input', function () {
        const q = this.value.trim();
        $('rie-tercero-id').value = '';
        const tipo = $('rie-tercero-tipo').value;
        const drop = $('rie-tercero-drop');
        if (!tipo) { drop.innerHTML = '<div class="list-group-item small text-muted">Elija primero el tipo de tercero.</div>'; drop.classList.remove('d-none'); return; }
        if (q.length < 2) { drop.classList.add('d-none'); return; }
        clearTimeout(_t);
        _t = setTimeout(async () => {
            const res = await fetch(`${BASE}/${RUTA}/buscarTercerosAjax?tipo=${tipo}&q=${encodeURIComponent(q)}`);
            const json = await res.json();
            drop.innerHTML = '';
            if (!json.data || !json.data.length) { drop.innerHTML = '<div class="list-group-item small text-muted">Sin resultados.</div>'; }
            else json.data.forEach(t => {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'list-group-item list-group-item-action small';
                b.innerHTML = `<strong>${t.nombre}</strong> <span class="text-muted">${t.ident || ''}</span>`;
                b.onclick = () => { $('rie-tercero-txt').value = t.nombre; $('rie-tercero-id').value = t.id; drop.classList.add('d-none'); };
                drop.appendChild(b);
            });
            drop.classList.remove('d-none');
        }, 300);
    });
    document.addEventListener('click', e => { if (!e.target.closest('#rie-tercero-txt') && !e.target.closest('#rie-tercero-drop')) $('rie-tercero-drop').classList.add('d-none'); });
    $('rie-tercero-tipo').addEventListener('change', () => { $('rie-tercero-txt').value = ''; $('rie-tercero-id').value = ''; });

    // Año y Mes → Desde/Hasta: un mes elegido pone del primer al último día de ese mes;
    // «Todo el año», del 1 de enero al 31 de diciembre. Con Año en «—» no se toca nada.
    function fechasDesdeAnioMes() {
        let anio = $('rie-anio').value;
        const mes = $('rie-mes').value;
        if (mes === '') return;                       // rango libre
        if (anio === '') {                            // un mes sin año: el año actual
            anio = String(new Date().getFullYear());
            $('rie-anio').value = anio;
        }
        const dos = n => String(n).padStart(2, '0');
        if (mes === '0') {
            $('rie-fecha-desde').value = `${anio}-01-01`;
            $('rie-fecha-hasta').value = `${anio}-12-31`;
        } else {
            const m = parseInt(mes, 10);
            const ultimo = new Date(parseInt(anio, 10), m, 0).getDate(); // día 0 del mes siguiente
            $('rie-fecha-desde').value = `${anio}-${dos(m)}-01`;
            $('rie-fecha-hasta').value = `${anio}-${dos(m)}-${dos(ultimo)}`;
        }
    }
    $('rie-anio').addEventListener('change', () => {
        // Elegir un año sin mes toma el año completo.
        if ($('rie-anio').value !== '' && $('rie-mes').value === '') $('rie-mes').value = '0';
        if ($('rie-anio').value === '') { $('rie-mes').value = ''; return; }
        fechasDesdeAnioMes();
    });
    $('rie-mes').addEventListener('change', fechasDesdeAnioMes);
    // Fechas cambiadas a mano: Año y Mes ya no las describen → «—».
    ['rie-fecha-desde', 'rie-fecha-hasta'].forEach(id => $(id).addEventListener('change', () => {
        $('rie-anio').value = ''; $('rie-mes').value = '';
    }));

    // El selector de Tramos solo aplica a la vista Tiempo de cobro/pago.
    function mostrarTramos() { $('rie-tramos-wrap').classList.toggle('d-none', $('rie-ver-por').value !== 'TIEMPO'); }
    $('rie-ver-por').addEventListener('change', mostrarTramos);
    mostrarTramos();

    $('rieBtnGenerar').addEventListener('click', generar);
    $('rie-buscar').addEventListener('keydown', e => { if (e.key === 'Enter') generar(); });
    $('rieBtnLimpiar').addEventListener('click', () => {
        ['rie-tercero-txt','rie-tercero-id','rie-monto-min','rie-monto-max','rie-buscar'].forEach(id => $(id).value = '');
        $('rie-anio').value = '<?= date('Y') ?>'; $('rie-mes').value = '<?= date('n') ?>';
        fechasDesdeAnioMes();
        $('rie-tipo-flujo').value = 'AMBOS'; $('rie-ver-por').value = 'COMPROBANTE'; $('rie-tercero-tipo').value = '';
        $('rie-forma').value = '0'; $('rie-opbanc').value = ''; $('rie-concepto').value = '0'; if ($('rie-proyecto')) $('rie-proyecto').value = '0'; $('rie-tipo-doc').value = ''; $('rie-tramos').value = '30,60,90'; $('rie-estado').value = 'VIGENTES'; $('rie-movimientos').value = 'TODOS';
        $('rie-vendedor').value = '0';
        aplicarFavoritos(); // Limpiar vuelve a los valores favoritos del usuario, no a los de fábrica
        vaciar();
    });

    // Favoritos (estrella junto a cada filtro): se aplican al cargar y al limpiar. APP_FAVORITOS
    // lo define partials/scripts.php, que se carga después de esta vista: esperar al DOM.
    function aplicarFavoritos() {
        if (typeof aplicarFavoritosModal === 'function' && typeof APP_FAVORITOS !== 'undefined') {
            aplicarFavoritosModal('#form-filtros-rie');
        }
        mostrarTramos(); // el favorito de «Ver por» puede ser Tiempo de cobro/pago
    }
    document.addEventListener('DOMContentLoaded', aplicarFavoritos);

    // Clic en una fila (Documento agrupado o detalle, o movimientos de Anticipos): panel lateral con el
    // detalle del ingreso/egreso, por el endpoint de este reporte (su propio permiso).
    $('rie-tbody').addEventListener('click', e => {
        const tr = e.target.closest('tr.rie-fila-doc');
        if (!tr || typeof window.CMG_abrirPreviewDoc !== 'function') return;
        window.CMG_abrirPreviewDoc(tr.dataset.id, tr.dataset.flujo, {
            url: `${BASE}/${RUTA}/getComprobanteAjax?flujo=${tr.dataset.flujo}`,
            numero: tr.dataset.numero, sujeto: tr.dataset.tercero,
        });
    });

    // Sin carga automática: el reporte se consulta solo al presionar Mostrar (o Enter
    // en el buscador). Limpiar deja la tabla y los indicadores en blanco.
    function vaciar() {
        hayReporte = false;
        $('rie-nota-anticipos').classList.add('d-none');
        $('rie-nota-tiempo').classList.add('d-none');
        cabeceraInicio();
        ['rie-kpi-ing', 'rie-kpi-egr', 'rie-kpi-ant', 'rie-kpi-dinero', 'rie-kpi-neto'].forEach(id => $(id).textContent = money(0));
        $('rie-kpi-neto').classList.add('text-primary'); $('rie-kpi-neto').classList.remove('text-danger');
        $('rie-n-ing').textContent = ''; $('rie-n-egr').textContent = ''; $('rie-kpi-ant-det').textContent = '';
        $('rieBtnPdf').disabled = true; $('rieBtnExcel').disabled = true;
    }
    cabeceraInicio();

    // Totales flotantes (CMG_cabeceraFija, public/js/app.js): la fila de totales queda pegada al
    // pie de la ventana mientras el final de su grupo no se ve. Con ingresos y egresos (Tiempo
    // de cobro/pago) hay un total por flujo: flota el del grupo que se está leyendo, es decir,
    // el primero cuyo lugar todavía queda debajo del borde inferior de la ventana.
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof window.CMG_cabeceraFija !== 'function') return;
        window.CMG_cabeceraFija($('rie-tabla'), { pie: tabla => {
            const totales = Array.from(tabla.querySelectorAll('tr.rie-fila-total'));
            if (!totales.length) return null;
            return totales.find(tr => tr.getBoundingClientRect().bottom > window.innerHeight) || totales[totales.length - 1];
        } });
    });

    // «Personalizar»: la ventana se abre en la vista que está en pantalla (Anticipos con un
    // cliente/proveedor elegido tiene su propia vista: sus movimientos).
    window.CMG_vistaReporteActual = function () {
        const vp = $('rie-ver-por').value;
        if (vp === 'ANTICIPOS' && $('rie-tercero-id').value && ['CLIENTE', 'PROVEEDOR'].includes($('rie-tercero-tipo').value)) {
            return 'ANTICIPOS_MOV';
        }
        return vp;
    };
    // Tras guardar la personalización: si hay un reporte en pantalla se vuelve a consultar
    // (cabecera y filas las arma el servidor); si no, se rehace la cabecera inicial.
    document.addEventListener('reportePersonalizado', function (e) {
        const vistas = e.detail && e.detail.vistas;
        const comp = Array.isArray(vistas) ? vistas.find(v => v.vista === 'COMPROBANTE') : null;
        if (comp) {
            const vis = Object.fromEntries(comp.columnas.map(c => [c.clave, !!c.pantalla && !(c.no || []).includes('pantalla')]));
            CAB_INICIO = CAB_INICIO.map(c => ({ ...c, visible: vis[c.clave] ?? c.visible }));
        }
        if (hayReporte) generar(); else cabeceraInicio();
    });
})();
</script>

<?php // Panel lateral con el detalle del ingreso/egreso (clic sobre una fila)
require_once MVC_APP . '/views/partials/offcanvas_doc_preview.php'; ?>

<?= \App\Helpers\ColumnasReporte::modal($rutaModulo) ?>
