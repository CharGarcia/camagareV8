<?php /** @var string $rutaModulo @var string $base @var array $columnasFlujo */
use App\Helpers\PreferenciasHelper;
use App\Services\modulos\FlujoCajaService;

$idModulo = basename($rutaModulo);
// Gráfico abierto o cerrado: preferencia del usuario (abierto por defecto, como siempre).
$vistaPrefs = PreferenciasHelper::getPreferenciasVista($rutaModulo);
$graficoAbierto = !array_key_exists('__grafico_abierto__', $vistaPrefs) || !empty($vistaPrefs['__grafico_abierto__']);
$anioActual = (int) date('Y');
$meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$lbl = 'form-label small fw-bold mb-1 d-block text-muted text-uppercase';
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .flujocaja-scroll { overflow-x:auto; }
    .flujocaja-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    .flujocaja-tot > td { background:#e9ecef; font-weight:700; border-top:2px solid #adb5bd; }
    /* Altura idéntica y explícita para todos los controles de filtros. */
    #form-filtros-flujocaja .form-select,
    #form-filtros-flujocaja .form-control,
    #form-filtros-flujocaja .input-group-text,
    #form-filtros-flujocaja .btn { height:28px; font-size:.75rem; }
    #fc-grafico-card .form-select { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-<?= $idModulo ?> .flujocaja-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?= $idModulo ?>">

    <!-- ── Tarjeta de control fija (título + filtros + indicadores) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold" title="Histórico real (Conciliación Bancaria) + proyección con CXC/CXP por vencer, roles de pago y cheques posfechados">
                <i class="bi bi-graph-up-arrow me-2 text-primary"></i>Flujo de Caja
            </h5>
            <?php // Botón «Personalizar» (columnas y orientación del PDF, por empresa): solo niveles 2 y 3. ?>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-flujocaja" onsubmit="event.preventDefault(); FC_generar();" class="d-flex flex-wrap align-items-start gap-2">
                <!-- Período: llena Desde/Hasta. Editar las fechas a mano lo pasa a «Personalizado». -->
                <div>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Período <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'fc-periodo', 'periodo') ?></label>
                    <select id="fc-periodo" class="form-select form-select-sm shadow-none border" style="width:170px;">
                        <option value="rango" selected>30 días atrás y adelante</option>
                        <option value="este_mes">Este mes</option>
                        <option value="mes_anterior">Mes anterior</option>
                        <option value="proximo_mes">Próximo mes</option>
                        <option value="este_trimestre">Este trimestre</option>
                        <option value="este_anio">Este año</option>
                        <option value="anio_anterior">Año anterior</option>
                        <option value="anio">Un año…</option>
                        <option value="mes">Un mes…</option>
                        <option value="personalizado">Personalizado</option>
                    </select>
                </div>
                <div id="fc-anio-wrap" hidden>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Año</label>
                    <select id="fc-anio" class="form-select form-select-sm shadow-none border" style="width:90px;">
                        <?php for ($a = $anioActual + 1; $a >= $anioActual - 8; $a--): ?>
                            <option value="<?= $a ?>"<?= $a === $anioActual ? ' selected' : '' ?>><?= $a ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div id="fc-mes-wrap" hidden>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Mes</label>
                    <select id="fc-mes" class="form-select form-select-sm shadow-none border" style="width:120px;">
                        <?php foreach ($meses as $i => $m): ?>
                            <option value="<?= $i + 1 ?>"<?= $i + 1 === (int) date('n') ? ' selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Desde</label>
                    <input type="date" id="fc-desde" class="form-control form-control-sm shadow-none border" style="width:125px;">
                </div>
                <div>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Hasta</label>
                    <input type="date" id="fc-hasta" class="form-control form-control-sm shadow-none border" style="width:125px;">
                </div>
                <div>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Agrupar por <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'fc-agrupacion', 'agrupacion') ?></label>
                    <select id="fc-agrupacion" class="form-select form-select-sm shadow-none border" style="width:110px;">
                        <option value="dia" selected>Día</option>
                        <option value="semana">Semana</option>
                        <option value="mes">Mes</option>
                    </select>
                </div>
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'movimiento') ?>>
                    <label class="<?= $lbl ?>" style="font-size:.65rem;">Movimiento <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'fc-movimiento', 'movimiento') ?></label>
                    <select id="fc-movimiento" class="form-select form-select-sm shadow-none border" style="width:150px;"
                            title="Real: lo registrado hasta hoy. Proyectado: lo que se espera cobrar o pagar desde mañana.">
                        <?php foreach (FlujoCajaService::MOVIMIENTOS as $v => $t): ?>
                            <option value="<?= $v ?>"<?= $v === FlujoCajaService::MOV_TODO ? ' selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat fc-stat-saldo">
                    <i class="bi bi-hourglass-top bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="fc-kpi-saldo-inicial">$0.00</div>
                        <div class="cmg-control-card__stat-label">Saldo inicial del período</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat fc-stat-saldo">
                    <i class="bi bi-wallet2 bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-primary" id="fc-kpi-saldo-actual">$0.00</div>
                        <div class="cmg-control-card__stat-label">Saldo actual (hoy)</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-down-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success" id="fc-kpi-entradas">$0.00</div>
                        <div class="cmg-control-card__stat-label">Entradas del rango</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-up-circle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger" id="fc-kpi-salidas">$0.00</div>
                        <div class="cmg-control-card__stat-label">Salidas del rango</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-plus-slash-minus bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="fc-kpi-neto">$0.00</div>
                        <div class="cmg-control-card__stat-label">Neto del rango</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="FC_limpiar()" title="Limpiar filtros">
                    <i class="bi bi-eraser me-1"></i>Limpiar
                </button>
                <button type="submit" form="form-filtros-flujocaja" class="btn btn-success btn-sm px-2 shadow-sm" title="Mostrar">
                    <i class="bi bi-search me-1"></i>Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <div id="fc-alerta-sin-cuentas" class="alert alert-warning py-2 px-3 small d-none">
        <i class="bi bi-exclamation-triangle me-1"></i>
        La empresa no tiene formas de cobro/pago de efectivo, banco o tarjeta en <strong>Formas de Cobro y Pago</strong>.
        El flujo de caja no puede calcularse sin ellas.
    </div>

    <!-- ── Gráfico: acordeón (el título y la flecha lo abren/cierran; se recuerda por usuario) ── -->
    <div class="card border-0 shadow-sm rounded-3 mb-3" id="fc-grafico-card">
        <div class="card-header bg-white border-bottom-0 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-bold d-flex align-items-center<?= $graficoAbierto ? '' : ' collapsed' ?>"
                    data-bs-toggle="collapse" data-bs-target="#fc-grafico-body" aria-expanded="<?= $graficoAbierto ? 'true' : 'false' ?>" aria-controls="fc-grafico-body"
                    style="font-size:.95rem;">
                <i class="bi bi-graph-up text-primary me-2"></i>Gráfico del flujo
            </button>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'fc-graf-datos', 'grafico_datos') ?>
                <select id="fc-graf-datos" class="form-select form-select-sm shadow-none border" style="width:170px;" title="Qué muestra el gráfico">
                    <option value="auto" selected>Automático</option>
                    <option value="saldo">Saldo</option>
                    <option value="es">Entradas y salidas</option>
                    <option value="neto">Neto por período</option>
                </select>
                <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'fc-graf-tipo', 'grafico_tipo') ?>
                <select id="fc-graf-tipo" class="form-select form-select-sm shadow-none border" style="width:130px;" title="Tipo de gráfico">
                    <option value="auto" selected>Automático</option>
                    <option value="line">Líneas</option>
                    <option value="area">Área</option>
                    <option value="bar">Barras</option>
                    <option value="pie">Pastel</option>
                    <option value="doughnut">Dona</option>
                </select>
                <?php // Flecha del acordeón: abajo = cerrado, arriba = abierto. ?>
                <button type="button" class="btn btn-sm btn-light border<?= $graficoAbierto ? '' : ' collapsed' ?>" title="Mostrar / ocultar el gráfico"
                        data-bs-toggle="collapse" data-bs-target="#fc-grafico-body" aria-expanded="<?= $graficoAbierto ? 'true' : 'false' ?>" aria-controls="fc-grafico-body">
                    <i class="bi <?= $graficoAbierto ? 'bi-chevron-up' : 'bi-chevron-down' ?>" id="fc-grafico-chevron"></i>
                </button>
            </div>
        </div>
        <div class="collapse<?= $graficoAbierto ? ' show' : '' ?>" id="fc-grafico-body">
            <div class="card-body pt-0">
                <div class="small text-muted text-center mb-1" id="fc-grafico-nota"></div>
                <canvas id="fcChart" style="max-height: 280px;"></canvas>
            </div>
        </div>
    </div>

    <!-- ── Tabla ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-danger" id="fcBtnPdf" disabled title="Exportar a PDF">
                        <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                    </button>
                    <button type="button" class="btn btn-outline-success" id="fcBtnExcel" disabled title="Exportar a Excel">
                        <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                    </button>
                </div>
                <small class="text-muted fw-medium" id="fc-count-label"></small>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="flujocaja-scroll w-100">
                <table class="table table-sm table-hover table-striped mb-0" style="font-size:0.82rem;">
                    <thead><tr id="fc-thead"></tr></thead>
                    <tbody id="fc-tbody"></tbody>
                    <tfoot id="fc-tfoot"></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<?php // Ventana «Personalizar reporte» (vacía si el usuario no es administrador)
echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const RUTA = '<?= $rutaModulo ?>';
    const BASE = '<?= $base ?>';
    // Columnas según la personalización de la empresa (ColumnasReporte): todas las del
    // catálogo, con `visible` y `defecto`. Sin personalizar: Período, Tipo, Entradas, Salidas, Saldo.
    const FC_COLS = <?= json_encode($columnasFlujo ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const MESES = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
    const $ = id => document.getElementById(id);
    const money = n => '$' + (parseFloat(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let chart = null;
    let ultimo = null; // { periodos, agrupacion } del último Mostrar, para repintar sin consultar

    const visibles = () => FC_COLS.filter(c => c.visible);
    const conSaldo = () => FC_COLS.some(c => c.clave === 'saldo' && c.visible);

    /* ── Período → Desde/Hasta ─────────────────────────────────────────── */
    const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    function rangoPeriodo(p) {
        const hoy = new Date(); hoy.setHours(0, 0, 0, 0);
        const y = hoy.getFullYear(), m = hoy.getMonth();
        const mesCompleto = (a, mm) => [new Date(a, mm, 1), new Date(a, mm + 1, 0)];
        switch (p) {
            case 'rango': { const d = new Date(hoy), h = new Date(hoy); d.setDate(d.getDate() - 30); h.setDate(h.getDate() + 30); return [d, h]; }
            case 'este_mes': return mesCompleto(y, m);
            case 'mes_anterior': return mesCompleto(y, m - 1);
            case 'proximo_mes': return mesCompleto(y, m + 1);
            case 'este_trimestre': { const t = Math.floor(m / 3) * 3; return [new Date(y, t, 1), new Date(y, t + 3, 0)]; }
            case 'este_anio': return [new Date(y, 0, 1), new Date(y, 11, 31)];
            case 'anio_anterior': return [new Date(y - 1, 0, 1), new Date(y - 1, 11, 31)];
            case 'anio': { const a = parseInt($('fc-anio').value, 10); return [new Date(a, 0, 1), new Date(a, 11, 31)]; }
            case 'mes': return mesCompleto(parseInt($('fc-anio').value, 10), parseInt($('fc-mes').value, 10) - 1);
            default: return null;
        }
    }
    const PERIODOS_ANUALES = ['este_anio', 'anio_anterior', 'anio'];
    function aplicarPeriodo(cambiarAgrupacion) {
        const p = $('fc-periodo').value;
        $('fc-anio-wrap').hidden = !(p === 'anio' || p === 'mes');
        $('fc-mes-wrap').hidden = p !== 'mes';
        const r = rangoPeriodo(p);
        if (!r) return;
        $('fc-desde').value = iso(r[0]);
        $('fc-hasta').value = iso(r[1]);
        // Un año entero se lee por mes; el usuario puede cambiarlo después.
        if (cambiarAgrupacion && PERIODOS_ANUALES.includes(p)) $('fc-agrupacion').value = 'mes';
    }
    function textoPeriodo() {
        const p = $('fc-periodo').value;
        if (p === 'anio') return 'Año ' + $('fc-anio').value;
        if (p === 'mes') return $('fc-mes').selectedOptions[0].text + ' ' + $('fc-anio').value;
        if (p === 'personalizado') return '';
        return $('fc-periodo').selectedOptions[0].text;
    }

    /* ── Tabla ─────────────────────────────────────────────────────────── */
    function etiquetaPeriodo(periodo, agrupacion) {
        if (agrupacion === 'mes') {
            const [a, m] = periodo.split('-');
            return MESES[parseInt(m, 10) - 1] + ' ' + a;
        }
        const [a, m, d] = periodo.split('-');
        return `${d}-${m}-${a}`;
    }

    const pad = (i, n) => i === 0 ? ' ps-3' : (i === n - 1 ? ' pe-3' : '');

    function pintarCabecera() {
        const cols = visibles();
        $('fc-thead').innerHTML = cols.map((c, i) => `<th class="${c.clase}${pad(i, cols.length)}">${c.titulo}</th>`).join('');
    }

    function mensaje(html, clase = 'text-muted') {
        $('fc-tfoot').innerHTML = '';
        $('fc-tbody').innerHTML = `<tr><td colspan="${visibles().length}" class="text-center py-5 ${clase}">${html}</td></tr>`;
    }

    function celda(c, p, agrupacion, extra) {
        switch (c.clave) {
            case 'periodo':
                return `<td class="${c.clase}${extra}">${etiquetaPeriodo(p.periodo, agrupacion)}</td>`;
            case 'tipo': {
                const badge = p.real
                    ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Real</span>'
                    : '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">Proyectado</span>';
                return `<td class="${c.clase}${extra}">${badge}</td>`;
            }
            case 'entradas':
                return `<td class="${c.clase} text-success${extra}">${money(p.entradas)}</td>`;
            case 'salidas':
                return `<td class="${c.clase} text-danger${extra}">${money(p.salidas)}</td>`;
            case 'neto': {
                const neto = CMG_r2(p.entradas - p.salidas);
                return `<td class="${c.clase} ${neto < 0 ? 'text-danger' : 'text-dark'}${extra}">${money(neto)}</td>`;
            }
            case 'saldo':
                return `<td class="${c.clase} fw-bold ${p.saldo < 0 ? 'text-danger' : 'text-dark'}${extra}">${money(p.saldo)}</td>`;
            default:
                return `<td class="${c.clase}${extra}"></td>`;
        }
    }

    function pintarTabla(periodos, agrupacion) {
        pintarCabecera();
        if (!periodos.length) {
            mensaje('<i class="bi bi-inbox fs-3 d-block mb-2"></i>Sin movimientos en el rango seleccionado.');
            return;
        }
        const cols = visibles();
        $('fc-tbody').innerHTML = periodos.map(p => '<tr>' + cols.map((c, i) => celda(c, p, agrupacion, pad(i, cols.length))).join('') + '</tr>').join('');

        // Fila de totales del rango: entradas, salidas y neto (el saldo es acumulado, no se suma).
        const tot = {
            entradas: CMG_r2(periodos.reduce((s, p) => s + p.entradas, 0)),
            salidas: CMG_r2(periodos.reduce((s, p) => s + p.salidas, 0)),
        };
        tot.neto = CMG_r2(tot.entradas - tot.salidas);
        $('fc-tfoot').innerHTML = '<tr class="flujocaja-tot">' + cols.map((c, i) => {
            const cls = c.clase + pad(i, cols.length);
            if (i === 0) return `<td class="${cls}">TOTALES</td>`;
            if (c.clave in tot) return `<td class="${cls} ${tot[c.clave] < 0 ? 'text-danger' : ''}">${money(tot[c.clave])}</td>`;
            return `<td class="${cls}"></td>`;
        }).join('') + '</tr>';
    }

    /* ── Gráfico ───────────────────────────────────────────────────────── */
    // Datos «Automático»: el saldo si la empresa muestra la columna Saldo; si no, entradas y salidas.
    // Tipo «Automático»: área para el saldo, barras para entradas/salidas y neto.
    // Pastel y dona comparan el total de entradas contra el de salidas del rango.
    function pintarGrafico(periodos, agrupacion) {
        if (chart) { chart.destroy(); chart = null; }
        const nota = $('fc-grafico-nota');
        nota.textContent = '';
        if (!periodos.length) return;

        let datos = $('fc-graf-datos').value;
        if (datos === 'auto') datos = conSaldo() ? 'saldo' : 'es';
        let tipo = $('fc-graf-tipo').value;
        if (tipo === 'auto') tipo = datos === 'saldo' ? 'area' : 'bar';

        const labels = periodos.map(p => etiquetaPeriodo(p.periodo, agrupacion));
        const fill = tipo === 'area';
        const tipoChart = tipo === 'area' ? 'line' : tipo;
        let data, opciones = {};

        if (tipo === 'pie' || tipo === 'doughnut') {
            const e = CMG_r2(periodos.reduce((s, p) => s + p.entradas, 0));
            const s = CMG_r2(periodos.reduce((s2, p) => s2 + p.salidas, 0));
            nota.textContent = 'Total de entradas frente a salidas del rango';
            data = { labels: ['Entradas', 'Salidas'], datasets: [{ data: [e, s], backgroundColor: ['rgba(25,135,84,.75)', 'rgba(220,53,69,.75)'] }] };
        } else {
            opciones = { scales: { y: { ticks: { callback: v => '$' + v.toLocaleString('es-EC') } } } };
            let datasets;
            if (datos === 'saldo') {
                const saldos = periodos.map(p => p.saldo);
                const corte = periodos.findIndex(p => !p.real);
                if (tipoChart === 'bar') {
                    datasets = [{ label: 'Saldo', data: saldos, backgroundColor: periodos.map(p => p.real ? 'rgba(13,110,253,.6)' : 'rgba(253,126,20,.6)') }];
                    nota.textContent = 'Azul: saldo real · Naranja: saldo proyectado';
                } else {
                    const real = saldos.map((v, i) => (corte === -1 || i <= corte - 1) ? v : null);
                    const proy = saldos.map((v, i) => (corte !== -1 && i >= corte - 1) ? v : null);
                    datasets = [
                        { label: 'Saldo real', data: real, borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,.1)', fill, tension: 0.25, spanGaps: false },
                        { label: 'Saldo proyectado', data: proy, borderColor: '#fd7e14', borderDash: [6, 4], backgroundColor: 'rgba(253,126,20,.08)', fill, tension: 0.25, spanGaps: false },
                    ];
                }
            } else if (datos === 'neto') {
                const netos = periodos.map(p => CMG_r2(p.entradas - p.salidas));
                datasets = [{ label: 'Neto', data: netos, borderColor: '#0dcaf0', fill, tension: 0.25,
                    backgroundColor: tipoChart === 'bar' ? netos.map(v => v < 0 ? 'rgba(220,53,69,.65)' : 'rgba(25,135,84,.65)') : 'rgba(13,202,240,.15)' }];
            } else {
                datasets = [
                    { label: 'Entradas', data: periodos.map(p => p.entradas), borderColor: '#198754', backgroundColor: tipoChart === 'bar' ? 'rgba(25,135,84,.65)' : 'rgba(25,135,84,.12)', fill, tension: 0.25 },
                    { label: 'Salidas', data: periodos.map(p => p.salidas), borderColor: '#dc3545', backgroundColor: tipoChart === 'bar' ? 'rgba(220,53,69,.65)' : 'rgba(220,53,69,.12)', fill, tension: 0.25 },
                ];
            }
            data = { labels, datasets };
        }

        chart = new Chart($('fcChart').getContext('2d'), {
            type: tipoChart,
            data,
            options: Object.assign({
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: { callbacks: { label: ctx => `${ctx.dataset.label || ctx.label}: ${money(ctx.parsed.y ?? ctx.parsed)}` } },
                },
            }, opciones),
        });
    }

    function repintarGrafico() { if (ultimo) pintarGrafico(ultimo.periodos, ultimo.agrupacion); }

    /* ── Consulta ──────────────────────────────────────────────────────── */
    async function generar() {
        const desde = $('fc-desde').value;
        const hasta = $('fc-hasta').value;
        const agrupacion = $('fc-agrupacion').value;
        const movimiento = $('fc-movimiento').value;
        if (!desde || !hasta) { mensaje('Indique el rango de fechas (Desde y Hasta).', 'text-danger'); return; }
        pintarCabecera();
        mensaje('<span class="spinner-border spinner-border-sm me-2"></span>Generando…');
        $('fcBtnPdf').disabled = true; $('fcBtnExcel').disabled = true;
        $('fc-alerta-sin-cuentas').classList.add('d-none');
        $('fc-count-label').textContent = '';

        try {
            const params = new URLSearchParams({ desde, hasta, agrupacion, movimiento, periodo_txt: textoPeriodo() });
            const res = await fetch(`${BASE}/${RUTA}/getLineaTiempoAjax?${params.toString()}`);
            const json = await res.json();
            if (!json.ok) { mensaje(json.mensaje || 'Error', 'text-danger'); return; }

            if (!json.cuentas_configuradas) {
                $('fc-alerta-sin-cuentas').classList.remove('d-none');
            }

            const periodos = json.periodos || [];
            const totalEntradas = CMG_r2(periodos.reduce((s, p) => s + p.entradas, 0));
            const totalSalidas = CMG_r2(periodos.reduce((s, p) => s + p.salidas, 0));
            const neto = CMG_r2(totalEntradas - totalSalidas);

            $('fc-kpi-saldo-inicial').textContent = money(json.saldo_inicial);
            $('fc-kpi-saldo-actual').textContent = money(json.saldo_actual);
            $('fc-kpi-entradas').textContent = money(totalEntradas);
            $('fc-kpi-salidas').textContent = money(totalSalidas);
            $('fc-kpi-neto').textContent = money(neto);
            $('fc-kpi-neto').className = 'cmg-control-card__stat-value ' + (neto < 0 ? 'text-danger' : 'text-success');
            $('fc-count-label').textContent = periodos.length + (periodos.length === 1 ? ' período' : ' períodos');

            ultimo = { periodos, agrupacion };
            pintarGrafico(periodos, agrupacion);
            pintarTabla(periodos, agrupacion);

            $('fcBtnPdf').disabled = periodos.length === 0;
            $('fcBtnExcel').disabled = periodos.length === 0;
            $('fcBtnPdf').onclick = () => CMG_descargar(`${BASE}/${RUTA}/exportPdf?${params.toString()}`);
            $('fcBtnExcel').onclick = () => CMG_descargar(`${BASE}/${RUTA}/exportExcel?${params.toString()}`);
        } catch (e) {
            mensaje('Error de comunicación.', 'text-danger');
        }
    }

    // Los indicadores de saldo siguen a la columna Saldo: sin ella, el flujo es solo movimiento.
    function aplicarVisibilidadSaldo() {
        document.querySelectorAll('.fc-stat-saldo').forEach(el => { el.hidden = !conSaldo(); });
    }

    // La empresa cambió las columnas con «Personalizar»: repintar sin volver a consultar.
    document.addEventListener('reportePersonalizado', function (e) {
        const vistas = e.detail && e.detail.vistas;
        const vista = Array.isArray(vistas) ? vistas.find(v => v.vista === 'PERIODOS') : null;
        if (!vista) return;
        const vis = {};
        vista.columnas.forEach(c => { vis[c.clave] = !!c.pantalla; });
        FC_COLS.forEach(c => { if (c.clave in vis) c.visible = vis[c.clave]; });
        aplicarVisibilidadSaldo();
        if (ultimo) {
            pintarGrafico(ultimo.periodos, ultimo.agrupacion);
            pintarTabla(ultimo.periodos, ultimo.agrupacion);
        } else {
            pintarCabecera();
        }
    });

    // Pantalla sin datos: el informe solo se consulta al pulsar «Mostrar» (no al entrar ni al limpiar).
    function sinConsultar() {
        ultimo = null;
        pintarCabecera();
        pintarGrafico([], 'dia');
        mensaje('<i class="bi bi-search me-2"></i>Elija el período y pulse <strong>Mostrar</strong>.');
        ['fc-kpi-saldo-inicial', 'fc-kpi-saldo-actual', 'fc-kpi-entradas', 'fc-kpi-salidas', 'fc-kpi-neto']
            .forEach(id => { $(id).textContent = money(0); });
        $('fc-kpi-neto').className = 'cmg-control-card__stat-value';
        $('fc-count-label').textContent = '';
        $('fcBtnPdf').disabled = true; $('fcBtnExcel').disabled = true;
        $('fc-alerta-sin-cuentas').classList.add('d-none');
    }

    window.FC_generar = generar;
    window.FC_limpiar = function () {
        $('fc-periodo').value = 'rango';
        $('fc-agrupacion').value = 'dia';
        $('fc-movimiento').value = '<?= FlujoCajaService::MOV_TODO ?>';
        aplicarPeriodo(false);
        sinConsultar();
    };

    // APP_FAVORITOS llega con partials/scripts.php, después de esta vista: arrancar al cargar.
    document.addEventListener('DOMContentLoaded', function () {
        const fav = (typeof APP_FAVORITOS !== 'undefined' && APP_FAVORITOS) ? APP_FAVORITOS : {};
        const usarFav = (id, campo) => {
            const sel = $(id);
            if (fav[campo] && [...sel.options].some(o => o.value === fav[campo])) sel.value = fav[campo];
        };
        usarFav('fc-periodo', 'periodo');
        usarFav('fc-movimiento', 'movimiento');
        usarFav('fc-graf-datos', 'grafico_datos');
        usarFav('fc-graf-tipo', 'grafico_tipo');
        if ($('fc-periodo').value === 'personalizado') $('fc-periodo').value = 'rango';
        aplicarPeriodo(true);
        usarFav('fc-agrupacion', 'agrupacion'); // la agrupación favorita manda sobre la del período

        $('fc-periodo').addEventListener('change', () => aplicarPeriodo(true));
        $('fc-anio').addEventListener('change', () => aplicarPeriodo(false));
        $('fc-mes').addEventListener('change', () => aplicarPeriodo(false));
        ['fc-desde', 'fc-hasta'].forEach(id => $(id).addEventListener('change', () => {
            $('fc-periodo').value = 'personalizado';
            $('fc-anio-wrap').hidden = true; $('fc-mes-wrap').hidden = true;
        }));
        $('fc-graf-datos').addEventListener('change', repintarGrafico);
        $('fc-graf-tipo').addEventListener('change', repintarGrafico);

        // Acordeón del gráfico: se recuerda abierto/cerrado por usuario. Chart.js no mide un
        // canvas oculto: al abrirse se reajusta al ancho real.
        const cuerpo = $('fc-grafico-body');
        cuerpo.addEventListener('shown.bs.collapse', () => {
            $('fc-grafico-chevron').className = 'bi bi-chevron-up';
            if (chart) chart.resize();
            if (window.CMG_guardarVista) CMG_guardarVista(RUTA, { '__grafico_abierto__': true }, { reload: false });
        });
        cuerpo.addEventListener('hidden.bs.collapse', () => {
            $('fc-grafico-chevron').className = 'bi bi-chevron-down';
            if (window.CMG_guardarVista) CMG_guardarVista(RUTA, { '__grafico_abierto__': false }, { reload: false });
        });

        aplicarVisibilidadSaldo();
        sinConsultar();
    });
})();
</script>
