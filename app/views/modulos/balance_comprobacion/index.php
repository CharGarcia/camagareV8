<?php
/** @var string $titulo */
/** @var string $rutaModulo */
/** @var string $fechaInicio */
/** @var string $fechaFin */
/** @var array $aniosDisponibles */
/** @var array $centrosCosto */
/** @var array $proyectos */
/** @var array $perm */

$base = BASE_URL;
$urlBaseReporte = rtrim($base, '/') . '/' . ltrim($rutaModulo ?? '', '/');
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<style>
    /* Tarjeta de control fija arriba (app.css) y el reporte debajo, libre hacia abajo: hace scroll la
       página. El .balance-scroll solo da el scroll horizontal si la tabla no cabe. */
    .balance-scroll { overflow-x: auto; }
    #formFiltros .form-select,
    #formFiltros .form-control { height: 28px; font-size: .75rem; }
    @media (max-width: 767.98px) {
        #modulo-balance-comprobacion .balance-scroll { max-height: none !important; height: auto !important; overflow-y: visible !important; }
    }
    .tabla-reporte { width: 100%; border-collapse: collapse; font-family: 'Inter', sans-serif; font-size: 0.85rem; }
    .tabla-reporte th { padding: 8px 10px; background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; color: #495057; font-weight: 600; text-transform: uppercase; font-size: 0.72rem; }
    .tabla-reporte td { padding: 5px 10px; border-bottom: 1px solid #e9ecef; color: #212529; }
    .tabla-reporte td.text-end { white-space: nowrap; }
    .tabla-reporte tr:hover td { background-color: #f8f9fa; }
    .tr-total-general td { font-weight: 800; background-color: #f8f9fa; border-top: 2px solid #343a40; font-size: 0.95rem; }
</style>
<?php $attrLabel = 'class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"'; ?>
<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-balance-comprobacion">

    <!-- ── Tarjeta de control fija (título + filtros + indicadores) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-calculator me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="formFiltros" class="d-flex flex-wrap align-items-start gap-2" onsubmit="event.preventDefault(); generarReporte();">
                <div style="width:130px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'nivel') ?>>
                    <label <?= $attrLabel ?> for="filtro_nivel">Nivel</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_nivel">
                        <option value="5" selected>5 - Detalle</option>
                        <option value="4">4</option>
                        <option value="3">3</option>
                        <option value="2">2</option>
                        <option value="1">1 - Mayor</option>
                    </select>
                </div>
                <div style="width:90px;">
                    <label <?= $attrLabel ?> for="filtro_anio">Año</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_anio" onchange="CMG_fechasDesdeMeses()">
                        <?php foreach ($aniosDisponibles as $anio): ?>
                            <option value="<?= $anio ?>"><?= $anio ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php
                $mesesDiv = 'style="width:115px;"';
                $mesesLabel = $attrLabel;
                require MVC_APP . '/views/partials/periodo_meses.php';
                ?>
                <!-- Fechas juntas: si no caben en la fila, saltan juntas a la siguiente. -->
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div style="width:120px;">
                        <label <?= $attrLabel ?> for="fecha_inicio">Fecha Inicio</label>
                        <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_inicio" name="fecha_inicio" value="<?= htmlspecialchars($fechaInicio) ?>" required>
                    </div>
                    <div style="width:120px;">
                        <label <?= $attrLabel ?> for="fecha_fin">Fecha Fin</label>
                        <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_fin" name="fecha_fin" value="<?= htmlspecialchars($fechaFin) ?>" required>
                    </div>
                </div>
                <div style="width:160px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'centro_costo') ?>>
                    <label <?= $attrLabel ?> for="filtro_centro_costo">C. Costo</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_centro_costo">
                        <option value="">Todos</option>
                        <?php foreach ($centrosCosto ?? [] as $cc): ?>
                            <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['codigo'] . ' - ' . $cc['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="width:160px;"<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'proyecto') ?>>
                    <label <?= $attrLabel ?> for="filtro_proyecto">Proyecto</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_proyecto">
                        <option value="">Todos</option>
                        <?php foreach ($proyectos ?? [] as $py): ?>
                            <option value="<?= $py['id'] ?>"><?= htmlspecialchars($py['codigo'] . ' - ' . $py['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores del balance mostrado (los llena pintarIndicadores) y los botones. -->
        <div class="card-footer bg-white border-top py-2 px-3">
            <div class="cmg-control-card__pie">
                <div class="cmg-control-card__stats">
                    <?php foreach ([
                        'cuentas' => ['bi-list-ol', 'secondary', 'Cuentas'],
                        'debe'    => ['bi-arrow-down-left', 'primary', 'Total Debe'],
                        'haber'   => ['bi-arrow-up-right', 'info', 'Total Haber'],
                        'cuadre'  => ['bi-check2-circle', 'success', 'Cuadre'],
                    ] as $claveInd => [$icono, $color, $rotulo]): ?>
                    <div class="cmg-control-card__stat">
                        <i class="bi <?= $icono ?> bg-<?= $color ?> bg-opacity-10 text-<?= $color ?>" id="ind-icono-<?= $claveInd ?>"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="ind-<?= $claveInd ?>">—</div>
                            <div class="cmg-control-card__stat-label" id="ind-rotulo-<?= $claveInd ?>"><?= $rotulo ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="cmg-control-card__acciones">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="limpiarFiltros()">
                        <i class="bi bi-eraser me-1"></i>Limpiar
                    </button>
                    <button type="submit" form="formFiltros" class="btn btn-primary btn-sm px-3 shadow-sm" id="btnGenerar">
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
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-danger" title="Descargar PDF" onclick="exportar('pdf')">
                        <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                    </button>
                    <button type="button" class="btn btn-outline-success" title="Descargar Excel" onclick="exportar('excel')">
                        <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                    </button>
                </div>
                <div class="position-relative" style="max-width: 320px; width: 100%;">
                    <i class="bi bi-search position-absolute text-muted" style="left: 10px; top: 50%; transform: translateY(-50%); font-size: 0.8rem; pointer-events: none;"></i>
                    <input type="text" class="form-control form-control-sm shadow-none ps-4" id="buscadorTexto"
                           placeholder="Buscar en el reporte (código o nombre de cuenta...)"
                           autocomplete="off" oninput="filtrarEnPantalla()">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="balance-scroll w-100 p-3" style="min-height: 400px;">
                <div id="loader-reporte" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="text-muted mt-2 small">Generando reporte...</p>
                </div>
                <div id="alerta-cuadre" class="alert alert-warning py-2 px-3 small mb-3 d-none"><i class="bi bi-exclamation-triangle me-1"></i> El balance no cuadra (Debe ≠ Haber). Revise si hay asientos pendientes de generar, el rango de fechas o asientos descuadrados.</div>
                <div id="alerta-periodos-cerrados" class="alert alert-warning py-2 px-3 small mb-3 d-none"></div>
                <div id="content-reporte">
                    <p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Seleccione el rango de fechas y presione Mostrar.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const urlBase = '<?= $urlBaseReporte ?>';

    // Columnas del balance (catálogo ColumnasReporte); `visible` según «Personalizar».
    const columnasBalance = <?= json_encode($columnasBalance, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    let balanceMostrado = null; // último balance en pantalla, para repintarlo sin volver a calcularlo

    document.addEventListener('reportePersonalizado', e => {
        const vista = ((e.detail && e.detail.vistas) || []).find(v => v.vista === 'BALANCE');
        if (!vista) return;
        vista.columnas.forEach(c => {
            const col = columnasBalance.find(x => x.clave === c.clave);
            if (col) col.visible = !!c.pantalla;
        });
        if (balanceMostrado) renderBalance(balanceMostrado);
    });

    const escHtml = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Los controles del rango se piden cuando el balance ya está en pantalla, para no demorarlo.
    let turnoAviso = 0;
    async function cargarAvisoPeriodos(params) {
        const turno = ++turnoAviso;
        const caja = document.getElementById('alerta-periodos-cerrados');
        let texto, saldos = null;
        try {
            const json = await fetchJson(`${urlBase}/avisoPeriodosAjax?${params}`);
            if (!json.success) throw new Error(json.error);
            texto = json.avisoPeriodosCerrados;
            saldos = json.saldosIniciales;
        } catch (e) {
            // Sin revisar no es lo mismo que sin problemas: se dice.
            texto = 'No se pudo revisar si faltan asientos o hay descuadres en estas fechas. Presione Mostrar para intentar de nuevo.';
        }
        if (turno !== turnoAviso || !texto) return;
        caja.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i>';
        caja.style.whiteSpace = 'pre-line'; // una línea por problema
        caja.append(texto);
        // «Resolver ahora» si faltan los saldos iniciales (saldos_iniciales_aviso.js).
        if (typeof EF_botonSaldosIniciales === 'function') caja.insertAdjacentHTML('beforeend', EF_botonSaldosIniciales(saldos));
        caja.classList.remove('d-none');
    }

    const formatMoney = (amount) => {
        const num = parseFloat(amount) || 0;
        return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    // Fetch con el header que el backend usa para detectar peticiones AJAX (ver
    // PermisoModuloTrait::esAjaxRequest) y validación explícita de la respuesta,
    // para que un 403/redirect no falle en silencio como un JSON.parse roto.
    async function fetchJson(url) {
        const resp = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const contentType = resp.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
            throw new Error(`Respuesta no-JSON (HTTP ${resp.status}) de ${url}`);
        }
        return resp.json();
    }

    function getFiltrosActuales() {
        return {
            fecha_inicio: document.getElementById('fecha_inicio').value,
            fecha_fin: document.getElementById('fecha_fin').value,
            nivel: document.getElementById('filtro_nivel').value,
            centro_costo: document.getElementById('filtro_centro_costo').value,
            proyecto: document.getElementById('filtro_proyecto').value,
        };
    }

    async function generarReporte() {
        if (window.CMG_asientosPendientesBloqueado && window.CMG_asientosPendientesBloqueado()) return;
        const form = document.getElementById('formFiltros');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const btn = document.getElementById('btnGenerar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Generando...';

        try {
            document.getElementById('loader-reporte').classList.remove('d-none');
            document.getElementById('content-reporte').innerHTML = '';
            balanceMostrado = null;
            pintarIndicadores(null);
            document.getElementById('alerta-cuadre').classList.add('d-none');
            turnoAviso++; // descarta el aviso pendiente del balance anterior
            document.getElementById('alerta-periodos-cerrados').classList.add('d-none');

            const params = new URLSearchParams(getFiltrosActuales());
            const json = await fetchJson(`${urlBase}/generarAjax?${params.toString()}`);
            if (json.success) {
                renderBalance(json.data);
                cargarAvisoPeriodos(params.toString());
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'Error al generar el reporte' });
            }
        } catch (e) {
            console.error(e);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de red o servidor al generar el reporte: ' + e.message });
        } finally {
            document.getElementById('loader-reporte').classList.add('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-search me-1"></i>Mostrar';
        }
    }

    // Indicadores del pie de la tarjeta de control. Sin datos (null) quedan en blanco.
    function pintarIndicadores(data) {
        const poner = (clave, texto) => { document.getElementById('ind-' + clave).textContent = texto; };
        const cuadra = !data || data.cuadrado;
        poner('cuentas', data ? (data.cuentas || []).length : '—');
        poner('debe', data ? formatMoney(data.totales.debe) : '—');
        poner('haber', data ? formatMoney(data.totales.haber) : '—');
        poner('cuadre', data ? formatMoney(data.totales.debe - data.totales.haber) : '—');
        document.getElementById('ind-rotulo-cuadre').textContent = !data ? 'Cuadre' : (cuadra ? 'Cuadra' : 'Diferencia Debe − Haber');
        const color = cuadra ? 'success' : 'danger';
        document.getElementById('ind-icono-cuadre').className = `bi ${cuadra ? 'bi-check2-circle' : 'bi-exclamation-triangle'} bg-${color} bg-opacity-10 text-${color}`;
    }

    // Filtros como al abrir la pantalla; el balance mostrado se quita porque ya no les corresponde.
    function limpiarFiltros() {
        turnoAviso++;
        document.getElementById('formFiltros').reset();
        document.getElementById('buscadorTexto').value = '';
        document.getElementById('alerta-cuadre').classList.add('d-none');
        document.getElementById('alerta-periodos-cerrados').classList.add('d-none');
        document.getElementById('content-reporte').innerHTML =
            '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Seleccione el rango de fechas y presione Mostrar.</p>';
        balanceMostrado = null;
        pintarIndicadores(null);
    }

    function renderBalance(data) {
        document.getElementById('alerta-cuadre').classList.toggle('d-none', data.cuadrado);
        balanceMostrado = data;
        pintarIndicadores(data);

        if (!data.cuentas || !data.cuentas.length) {
            document.getElementById('content-reporte').innerHTML =
                '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> No hay movimientos con los filtros seleccionados.</p>';
            return;
        }

        const columnas = columnasBalance.filter(c => c.visible);
        const textos = columnas.filter(c => !c.valor).length;
        const peso = columnas.reduce((suma, c) => suma + c.ancho, 0);

        let html = '<table class="tabla-reporte"><thead><tr>'
            + columnas.map(c => `<th width="${(c.ancho / peso * 100).toFixed(2)}%"${c.valor ? ' class="text-end"' : ''}>${escHtml(c.titulo)}</th>`).join('')
            + '</tr></thead><tbody id="filas-balance">';

        data.cuentas.forEach(cuenta => {
            html += `<tr class="fila-cuenta" data-texto="${escHtml((cuenta.codigo + ' ' + cuenta.nombre).toLowerCase())}">`
                + columnas.map(c => c.valor
                    ? `<td class="text-end">${formatMoney(cuenta[c.clave])}</td>`
                    : `<td>${escHtml(cuenta[c.clave])}</td>`).join('')
                + '</tr>';
        });

        html += `</tbody><tfoot><tr class="tr-total-general"><td colspan="${textos}" class="text-end">TOTALES</td>`
            + columnas.filter(c => c.valor).map(c => `<td class="text-end">${formatMoney(data.totales[c.clave])}</td>`).join('')
            + '</tr></tfoot></table>';
        document.getElementById('content-reporte').innerHTML = html;

        // Si ya había texto escrito en el buscador (ej. el usuario generó otro reporte
        // sin borrar la búsqueda), reaplica el filtro sobre el nuevo contenido.
        filtrarEnPantalla();
    }

    // ── Buscador en pantalla: filtra sobre el reporte ya renderizado, sin ir al servidor ──
    function filtrarEnPantalla() {
        const inputEl = document.getElementById('buscadorTexto');
        if (!inputEl) return;
        const q = inputEl.value.trim().toLowerCase();
        const filas = document.querySelectorAll('#filas-balance tr.fila-cuenta');
        let algunaVisible = false;

        filas.forEach(tr => {
            const visible = !q || tr.dataset.texto.includes(q);
            tr.style.display = visible ? '' : 'none';
            if (visible) algunaVisible = true;
        });

        let msgVacio = document.getElementById('balanceSinResultadosBusqueda');
        if (q && filas.length && !algunaVisible) {
            if (!msgVacio) {
                msgVacio = document.createElement('p');
                msgVacio.id = 'balanceSinResultadosBusqueda';
                msgVacio.className = 'text-muted text-center py-4 small';
                msgVacio.innerHTML = '<i class="bi bi-search me-1"></i> Ninguna cuenta coincide con la búsqueda.';
                document.getElementById('content-reporte').appendChild(msgVacio);
            }
        } else if (msgVacio) {
            msgVacio.remove();
        }
    }

    function exportar(formato) {
        if (window.CMG_asientosPendientesBloqueado && window.CMG_asientosPendientesBloqueado()) return;
        const filtros = getFiltrosActuales();
        if (!filtros.fecha_inicio || !filtros.fecha_fin) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Por favor seleccione un rango de fechas válido.' });
            return;
        }
        const params = new URLSearchParams(filtros);
        const accion = formato === 'pdf' ? 'exportPdf' : 'exportExcel';
        CMG_descargar(`${urlBase}/${accion}?${params.toString()}`);
    }

    // ── Aviso de asientos pendientes de generar ─────────────────────────────────────
    // Al abrir el módulo se consulta cuántos documentos están sin asiento y se pregunta al
    // usuario si desea generarlos ahora o continuar sin generar. Si genera y ya había un
    // reporte en pantalla, se vuelve a generar para reflejar los asientos nuevos. Se difiere
    // a DOMContentLoaded porque el helper (asientos_pendientes.js) se carga al final del cuerpo.
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof window.CMG_verificarAsientosPendientes !== 'function') return;
        window.CMG_verificarAsientosPendientes({
            urlBase: urlBase,
            bloquear: ['#btnGenerar'],
            onGenerado: () => {
                const cont = document.getElementById('content-reporte');
                if (cont && cont.querySelector('table') && typeof generarReporte === 'function') generarReporte();
            }
        });
    });
</script>

<?php // Ventana «Personalizar» (columnas, orientación del PDF y filtros). ?>
<?php echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>

<script>window.BASE_URL = '<?= $base ?>';</script>
<script src="<?= $base ?>/js/modulos/saldos_iniciales_aviso.js?v=<?= asset_ver('/js/modulos/saldos_iniciales_aviso.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/asientos_pendientes.js?v=<?= asset_ver('/js/modulos/asientos_pendientes.js') ?>"></script>
