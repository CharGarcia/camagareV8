<?php /** @var string $rutaModulo @var string $base @var array $columnasFlujo */
$idModulo = basename($rutaModulo); ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .flujocaja-scroll { overflow-x:auto; }
    .flujocaja-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    /* Altura idéntica y explícita para todos los controles de filtros. */
    #form-filtros-flujocaja .form-select,
    #form-filtros-flujocaja .form-control,
    #form-filtros-flujocaja .input-group-text,
    #form-filtros-flujocaja .btn { height:28px; font-size:.75rem; }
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
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Desde</label>
                    <input type="date" id="fc-desde" class="form-control form-control-sm shadow-none border" style="width:125px;"
                           value="<?= date('Y-m-d', strtotime('-30 days')) ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Hasta</label>
                    <input type="date" id="fc-hasta" class="form-control form-control-sm shadow-none border" style="width:125px;"
                           value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Agrupar por</label>
                    <select id="fc-agrupacion" class="form-select form-select-sm shadow-none border" style="width:130px;">
                        <option value="dia" selected>Día</option>
                        <option value="semana">Semana</option>
                        <option value="mes">Mes</option>
                    </select>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-hourglass-top bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="fc-kpi-saldo-inicial">$0.00</div>
                        <div class="cmg-control-card__stat-label">Saldo inicial del período</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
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
        No hay cuentas de efectivo/banco configuradas con cuenta contable en <strong>Configuración Contable → Formas de Cobro/Pago</strong>.
        El flujo de caja no puede calcularse sin esa configuración.
    </div>

    <!-- ── Gráfico ── -->
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-body">
            <canvas id="fcChart" style="max-height: 260px;"></canvas>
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
    const $ = id => document.getElementById(id);
    const money = n => '$' + (parseFloat(n) || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const DESDE_DEF = $('fc-desde').value, HASTA_DEF = $('fc-hasta').value;
    let chart = null;
    let ultimo = null; // { periodos, agrupacion } del último Mostrar, para repintar al personalizar

    const visibles = () => FC_COLS.filter(c => c.visible);
    const conSaldo = () => FC_COLS.some(c => c.clave === 'saldo' && c.visible);

    function etiquetaPeriodo(periodo, agrupacion) {
        if (agrupacion === 'mes') {
            const [a, m] = periodo.split('-');
            const meses = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
            return meses[parseInt(m, 10) - 1] + ' ' + a;
        }
        const [a, m, d] = periodo.split('-');
        return `${d}-${m}-${a}`;
    }

    function pintarCabecera() {
        $('fc-thead').innerHTML = visibles().map((c, i, arr) => {
            const pad = i === 0 ? ' ps-3' : (i === arr.length - 1 ? ' pe-3' : '');
            return `<th class="${c.clase}${pad}">${c.titulo}</th>`;
        }).join('');
    }

    function mensaje(html, clase = 'text-muted') {
        $('fc-tbody').innerHTML = `<tr><td colspan="${visibles().length}" class="text-center py-5 ${clase}">${html}</td></tr>`;
    }

    // Saldo visible: líneas del saldo real y proyectado (como siempre). Sin la columna Saldo
    // (el flujo SIN historial del saldo): barras de entradas y salidas de cada período.
    function pintarGrafico(periodos, agrupacion) {
        const labels = periodos.map(p => etiquetaPeriodo(p.periodo, agrupacion));
        let datasets;
        let tipo = 'line';
        if (conSaldo()) {
            const saldos = periodos.map(p => p.saldo);
            const cortePos = periodos.findIndex(p => !p.real);
            const saldosReal = saldos.map((v, i) => (cortePos === -1 || i <= cortePos - 1) ? v : null);
            const saldosProy = saldos.map((v, i) => (cortePos !== -1 && i >= cortePos - 1) ? v : null);
            datasets = [
                { label: 'Saldo real', data: saldosReal, borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,.1)', fill: true, tension: 0.25, spanGaps: false },
                { label: 'Saldo proyectado', data: saldosProy, borderColor: '#fd7e14', borderDash: [6, 4], backgroundColor: 'rgba(253,126,20,.08)', fill: true, tension: 0.25, spanGaps: false },
            ];
        } else {
            tipo = 'bar';
            datasets = [
                { label: 'Entradas', data: periodos.map(p => p.entradas), backgroundColor: 'rgba(25,135,84,.65)' },
                { label: 'Salidas', data: periodos.map(p => p.salidas), backgroundColor: 'rgba(220,53,69,.65)' },
            ];
        }

        if (chart) chart.destroy();
        chart = new Chart($('fcChart').getContext('2d'), {
            type: tipo,
            data: { labels, datasets },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'bottom' } },
                scales: { y: { ticks: { callback: v => '$' + v.toLocaleString('es-EC') } } },
            },
        });
    }

    function celda(c, p, agrupacion, pad) {
        switch (c.clave) {
            case 'periodo':
                return `<td class="${c.clase}${pad}">${etiquetaPeriodo(p.periodo, agrupacion)}</td>`;
            case 'tipo': {
                const badge = p.real
                    ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Real</span>'
                    : '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">Proyectado</span>';
                return `<td class="${c.clase}${pad}">${badge}</td>`;
            }
            case 'entradas':
                return `<td class="${c.clase} text-success${pad}">${money(p.entradas)}</td>`;
            case 'salidas':
                return `<td class="${c.clase} text-danger${pad}">${money(p.salidas)}</td>`;
            case 'neto': {
                const neto = CMG_r2(p.entradas - p.salidas);
                return `<td class="${c.clase} ${neto < 0 ? 'text-danger' : 'text-dark'}${pad}">${money(neto)}</td>`;
            }
            case 'saldo':
                return `<td class="${c.clase} fw-bold ${p.saldo < 0 ? 'text-danger' : 'text-dark'}${pad}">${money(p.saldo)}</td>`;
            default:
                return `<td class="${c.clase}${pad}"></td>`;
        }
    }

    function pintarTabla(periodos, agrupacion) {
        pintarCabecera();
        if (!periodos.length) {
            mensaje('<i class="bi bi-inbox fs-3 d-block mb-2"></i>Sin movimientos en el rango seleccionado.');
            return;
        }
        const cols = visibles();
        $('fc-tbody').innerHTML = periodos.map(p => '<tr>' + cols.map((c, i) => {
            const pad = i === 0 ? ' ps-3' : (i === cols.length - 1 ? ' pe-3' : '');
            return celda(c, p, agrupacion, pad);
        }).join('') + '</tr>').join('');
    }

    async function generar() {
        const desde = $('fc-desde').value;
        const hasta = $('fc-hasta').value;
        const agrupacion = $('fc-agrupacion').value;
        pintarCabecera();
        mensaje('<span class="spinner-border spinner-border-sm me-2"></span>Generando…');
        $('fcBtnPdf').disabled = true; $('fcBtnExcel').disabled = true;
        $('fc-alerta-sin-cuentas').classList.add('d-none');
        $('fc-count-label').textContent = '';

        try {
            const params = new URLSearchParams({ desde, hasta, agrupacion });
            const res = await fetch(`${BASE}/${RUTA}/getLineaTiempoAjax?${params.toString()}`);
            const json = await res.json();
            if (!json.ok) { mensaje(json.mensaje || 'Error', 'text-danger'); return; }

            if (!json.cuentas_configuradas) {
                $('fc-alerta-sin-cuentas').classList.remove('d-none');
            }

            const periodos = json.periodos || [];
            let totalEntradas = 0, totalSalidas = 0;
            periodos.forEach(p => { totalEntradas += p.entradas; totalSalidas += p.salidas; });

            $('fc-kpi-saldo-inicial').textContent = money(json.saldo_inicial);
            $('fc-kpi-saldo-actual').textContent = money(json.saldo_actual);
            $('fc-kpi-entradas').textContent = money(CMG_r2(totalEntradas));
            $('fc-kpi-salidas').textContent = money(CMG_r2(totalSalidas));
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

    // La empresa cambió las columnas con «Personalizar»: repintar tabla y gráfico sin volver a consultar.
    document.addEventListener('reportePersonalizado', function (e) {
        const vistas = e.detail && e.detail.vistas;
        const vista = Array.isArray(vistas) ? vistas.find(v => v.vista === 'PERIODOS') : null;
        if (!vista) return;
        const vis = {};
        vista.columnas.forEach(c => { vis[c.clave] = !!c.pantalla; });
        FC_COLS.forEach(c => { if (c.clave in vis) c.visible = vis[c.clave]; });
        if (ultimo) {
            pintarGrafico(ultimo.periodos, ultimo.agrupacion);
            pintarTabla(ultimo.periodos, ultimo.agrupacion);
        } else {
            pintarCabecera();
        }
    });

    window.FC_generar = generar;
    window.FC_limpiar = function () {
        $('fc-desde').value = DESDE_DEF;
        $('fc-hasta').value = HASTA_DEF;
        $('fc-agrupacion').value = 'dia';
        generar();
    };

    generar();
})();
</script>
