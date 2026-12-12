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
    .mayores-scroll { overflow-x:auto; }
    .tabla-reporte { width: 100%; border-collapse: collapse; font-family: 'Inter', sans-serif; font-size: 0.85rem; }
    .tabla-reporte th { padding: 8px 10px; background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; color: #495057; font-weight: 600; text-transform: uppercase; font-size: 0.72rem; }
    .tabla-reporte td { padding: 5px 10px; border-bottom: 1px solid #e9ecef; color: #212529; }
    .tabla-reporte tr:hover td { background-color: #f8f9fa; }
    .tr-grupo td { font-weight: bold; background-color: rgba(0,0,0,0.02); }
    .tr-saldo-inicial td { font-weight: 600; font-style: italic; color:#495057; background-color:#fcfcfd; }
    /* Apertura del Cierre del Ejercicio dentro del rango: reinicia el saldo, no suma en los totales */
    .tabla-reporte tr.fila-apertura td { font-style: italic; background-color:#fff8e1; }
    .tr-total td { font-weight: bold; background-color: rgba(13, 110, 253, 0.05); color: #0d6efd; border-top: 2px solid #dee2e6; }
    .tr-total-general td { font-weight: 800; background-color: #f8f9fa; border-top: 2px solid #343a40; font-size: 0.95rem; }
    .monto-negativo { color: #dc3545; }
    /* Desglose por líneas del documento (ingresos/egresos cuyo asiento suma varias líneas en una cuenta) */
    .btn-desglose { border:0; background:none; padding:0 4px 0 0; color:#0d6efd; line-height:1; vertical-align:baseline; }
    .btn-desglose i { transition: transform .15s; display:inline-block; }
    .fila-mov.abierta .btn-desglose i { transform: rotate(90deg); }
    .fila-mov.abierta td { background-color: rgba(13,110,253,.04); }
    .tabla-reporte tr.fila-desglose td { font-size: .78rem; color:#495057; background-color:#fbfcfe; padding-top:3px; padding-bottom:3px; border-bottom:1px dashed #e9ecef; }
    .tabla-reporte tr.fila-desglose td:first-child { border-left:3px solid rgba(13,110,253,.35); }
    .tabla-reporte tr.fila-desglose.ajuste td { font-style: italic; color:#6c757d; }
    /* Altura idéntica y explícita para todos los controles de filtros (selects, inputs, buscadores y botones),
       para que queden alineados sin depender de que cada variante -sm de Bootstrap renderice igual. */
    #formFiltros .form-select,
    #formFiltros .form-control,
    #formFiltros .input-group-text,
    #formFiltros .btn { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-mayores .mayores-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-mayores">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-journal-text me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="formFiltros" onsubmit="event.preventDefault(); generarReporte();" class="d-flex flex-wrap align-items-start gap-2">

                <!-- Año -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_anio" style="width:85px;" onchange="actualizarFechas()">
                        <?php foreach ($aniosDisponibles as $anio): ?>
                            <option value="<?= $anio ?>"><?= $anio ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Mes -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mes</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_mes" style="width:115px;" onchange="actualizarFechas()">
                        <option value="0">Todos</option>
                        <option value="1">Enero</option>
                        <option value="2">Febrero</option>
                        <option value="3">Marzo</option>
                        <option value="4">Abril</option>
                        <option value="5">Mayo</option>
                        <option value="6">Junio</option>
                        <option value="7">Julio</option>
                        <option value="8">Agosto</option>
                        <option value="9">Septiembre</option>
                        <option value="10">Octubre</option>
                        <option value="11">Noviembre</option>
                        <option value="12">Diciembre</option>
                    </select>
                </div>

                <!-- Fecha Inicio -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Inicio</label>
                    <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_inicio" name="fecha_inicio" style="width:115px;"
                           value="<?= htmlspecialchars($fechaInicio) ?>" required>
                </div>

                <!-- Fecha Fin -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Fin</label>
                    <input type="date" class="form-control form-control-sm shadow-none border" id="fecha_fin" name="fecha_fin" style="width:115px;"
                           value="<?= htmlspecialchars($fechaFin) ?>" required>
                </div>

                <!-- Centro de costo y Proyecto: solo si la empresa tiene alguno activo -->
                <?php if (!empty($centrosCosto)): ?>
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'centro_costo') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">C. Costo</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_centro_costo" style="width:140px;">
                        <option value="">Todos</option>
                        <?php foreach ($centrosCosto ?? [] as $cc): ?>
                            <option value="<?= $cc['id'] ?>"><?= htmlspecialchars($cc['codigo'] . ' - ' . $cc['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <?php if (!empty($proyectos)): ?>
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'proyecto') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Proyecto</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_proyecto" style="width:140px;">
                        <option value="">Todos</option>
                        <?php foreach ($proyectos ?? [] as $py): ?>
                            <option value="<?= $py['id'] ?>"><?= htmlspecialchars($py['codigo'] . ' - ' . $py['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <!-- Tipo de tercero -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tercero') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo Tercero</label>
                    <select class="form-select form-select-sm shadow-none border" id="filtro_tipo_entidad" style="width:115px;" onchange="onTipoEntidadChange()">
                        <option value="">Todos</option>
                        <option value="cliente">Cliente</option>
                        <option value="proveedor">Proveedor</option>
                        <option value="empleado">Empleado</option>
                    </select>
                </div>

                <!-- Cuenta + Tercero + Botones: un solo ítem flexible que ocupa el resto de la fila.
                     Los dos buscadores reparten el espacio sobrante y los botones van al final;
                     si no cabe, el grupo salta junto a la siguiente línea (nunca se separan). -->
                <div class="d-flex flex-wrap align-items-start gap-2" style="flex:1 1 520px;min-width:0;">
                    <!-- Buscador cuenta -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cuenta') ?> class="position-relative" style="flex:1 1 200px;min-width:180px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Cuenta</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 px-1 shadow-none" id="filtro_cuenta_texto"
                                   placeholder="Código o nombre" autocomplete="off">
                        </div>
                        <input type="hidden" id="filtro_cuenta_id" value="">
                        <div id="dropdown_cuenta" class="list-group position-absolute shadow-sm"
                             style="z-index:1050; max-height:220px; overflow:auto; display:none; width:100%; min-width:320px; margin-top:2px;"></div>
                    </div>

                    <!-- Buscador tercero (habilitado al elegir un tipo) -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tercero') ?> class="position-relative" style="flex:1 1 200px;min-width:180px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tercero</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control border-start-0 px-1 shadow-none" id="filtro_tercero_texto"
                                   placeholder="Seleccione un tipo primero" autocomplete="off" disabled>
                        </div>
                        <input type="hidden" id="filtro_tercero_id" value="">
                        <div id="dropdown_tercero" class="list-group position-absolute shadow-sm"
                             style="z-index:1050; max-height:220px; overflow:auto; display:none; width:100%; min-width:320px; margin-top:2px;"></div>
                    </div>
                </div>
            </form>
        </div>
        <!-- Pie: resumen a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-journal-text bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="mayor-stat-cuentas">0</div>
                        <div class="cmg-control-card__stat-label">Cuentas</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-list-ul bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="mayor-stat-movimientos">0</div>
                        <div class="cmg-control-card__stat-label">Movimientos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-down-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success">$<span id="mayor-stat-debe">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Total Debe</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-up-circle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger">$<span id="mayor-stat-haber">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Total Haber</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="limpiarFiltros()" title="Limpiar filtros">
                    <i class="bi bi-eraser me-1"></i>Limpiar
                </button>
                <button type="submit" form="formFiltros" class="btn btn-primary btn-sm px-2 shadow-sm" id="btnGenerar" title="Mostrar el mayor">
                    <i class="bi bi-search me-1"></i> Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Reporte ── -->
    <div class="card border-0 shadow-sm rounded-3">
        <!-- Buscador en pantalla + Exportación -->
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
                <button type="button" class="btn btn-outline-primary btn-sm d-none" id="btnExpandirTodo" onclick="expandirTodoDesglose()"
                        title="Ver las líneas de cada ingreso/egreso que el asiento agrupó en una sola cuenta">
                    <i class="bi bi-arrows-expand"></i><span class="d-none d-md-inline"> Expandir detalle</span>
                </button>
                <input type="search" class="form-control form-control-sm shadow-none border" style="max-width:320px;"
                       id="buscadorMayorTexto" placeholder="Buscar en el reporte (cuenta, tercero, comprobante, glosa...)"
                       autocomplete="off" oninput="filtrarMayorEnPantalla()">
            </div>
        </div>

        <!-- Contenido del reporte -->
        <div class="card-body p-0">
            <div id="loader-reporte" class="text-center py-5 d-none">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Cargando...</span>
                </div>
                <p class="text-muted mt-2 small">Generando reporte...</p>
            </div>
            <div id="content-reporte" class="mayores-scroll w-100">
                <p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Seleccione el rango de fechas y presione Mostrar.</p>
            </div>
        </div>
    </div>
</div>

<script>
    const urlBase = '<?= $urlBaseReporte ?>';

    // ── Columnas de la tabla según «Personalizar» (por empresa) ─────────────────────
    // `visible` viene de App\Helpers\ColumnasReporte; las filas de la cuenta, SALDO INICIAL /
    // FINAL, SUBTOTAL y TOTAL GENERAL se acomodan a las columnas visibles (colspan).
    let MAYOR_COLS = <?= json_encode($columnasMayor, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const MAYOR_ANCHOS = { fecha: '9%', comprobante: '11%', documento: '12%', tercero: '16%', glosa: '24%', debe: '9%', haber: '9%', saldo: '10%' };
    const MAYOR_TEXTO  = ['fecha', 'comprobante', 'documento', 'tercero', 'glosa'];
    let ultimoMayor = null; // último reporte en pantalla, para repintarlo al personalizar

    function mayorVisibles() {
        const v = MAYOR_COLS.filter(c => c.visible).map(c => c.clave);
        return v.length ? v : MAYOR_COLS.map(c => c.clave);
    }
    // Celdas de una fila en el orden de las columnas visibles (celdas: clave => <td>; falta = vacía).
    function mayorCeldas(celdas, vis) {
        return vis.map(k => celdas[k] ?? '<td></td>').join('');
    }
    // Columnas de texto visibles (todo lo que va a la izquierda de los importes).
    function mayorNTexto(vis) {
        return vis.filter(k => MAYOR_TEXTO.includes(k)).length;
    }
    // Fila de saldo (inicial o final): fecha en su columna o en la etiqueta; el saldo en su
    // columna o, si está oculta, junto a la etiqueta.
    function mayorFilaSaldo(vis, fecha, etiqueta, title, valor) {
        const hay = k => vis.includes(k);
        const span = Math.max(1, mayorNTexto(vis) - (hay('fecha') ? 1 : 0));
        const etq = etiqueta + (hay('fecha') ? '' : ' AL ' + (fecha || '')) + (hay('saldo') ? '' : ': ' + formatMoney(valor));
        return '<tr class="tr-saldo-inicial">'
            + (hay('fecha') ? `<td class="text-center text-nowrap">${fecha || ''}</td>` : '')
            + `<td colspan="${span}" class="text-end" title="${title}">${etq}</td>`
            + (hay('debe') ? '<td></td>' : '') + (hay('haber') ? '<td></td>' : '')
            + (hay('saldo') ? `<td class="text-end">${formatMoney(valor)}</td>` : '')
            + '</tr>';
    }
    // Fila de totales (SUBTOTAL / TOTAL GENERAL): etiqueta sobre las columnas de texto.
    function mayorFilaTotal(vis, clase, etiqueta, debe, haber) {
        return `<tr class="${clase}"><td colspan="${mayorNTexto(vis)}" class="text-end">${etiqueta}</td>`
            + (vis.includes('debe') ? `<td class="text-end">${formatMoney(debe)}</td>` : '')
            + (vis.includes('haber') ? `<td class="text-end">${formatMoney(haber)}</td>` : '')
            + (vis.includes('saldo') ? '<td></td>' : '')
            + '</tr>';
    }

    // «Personalizar»: el reporte tiene una sola vista. Tras guardar, se repinta lo que esté
    // en pantalla con las columnas nuevas (Excel y PDF las toman al descargar).
    window.CMG_vistaReporteActual = () => 'MOVIMIENTOS';
    document.addEventListener('reportePersonalizado', function (e) {
        const vistas = e.detail && e.detail.vistas;
        const v = Array.isArray(vistas) ? vistas.find(x => x.vista === 'MOVIMIENTOS') : null;
        if (v) {
            const vis = Object.fromEntries(v.columnas.map(c => [c.clave, !!c.pantalla]));
            MAYOR_COLS = MAYOR_COLS.map(c => ({ ...c, visible: vis[c.clave] ?? c.visible }));
        }
        if (ultimoMayor) renderMayor(ultimoMayor);
    });

    function actualizarFechas() {
        const anio = document.getElementById('filtro_anio').value;
        const mes = parseInt(document.getElementById('filtro_mes').value);

        let fInicio, fFin;

        if (mes === 0) {
            fInicio = `${anio}-01-01`;
            fFin = `${anio}-12-31`;
        } else {
            const mesStr = mes.toString().padStart(2, '0');
            fInicio = `${anio}-${mesStr}-01`;
            const ultimoDia = new Date(anio, mes, 0).getDate();
            const ultimoDiaStr = ultimoDia.toString().padStart(2, '0');
            fFin = `${anio}-${mesStr}-${ultimoDiaStr}`;
        }

        document.getElementById('fecha_inicio').value = fInicio;
        document.getElementById('fecha_fin').value = fFin;
    }

    const formatMoney = (amount) => {
        // Redondear a centavos antes de mirar el signo: un residuo de coma flotante
        // (-0.0000001) o un -0 se mostraban como "-0.00" en rojo. "+ 0" convierte -0 en 0.
        const num = CMG_r2(amount) + 0;
        const formatted = num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return num < 0 ? `<span class="monto-negativo">${formatted}</span>` : formatted;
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

    // ── Typeahead genérico (cuenta / tercero) ───────────────────────────────
    function setupTypeahead(inputEl, dropdownEl, hiddenEl, fetchFn, renderLabel) {
        let debounceTimer;
        // Con una selección activa (hiddenEl con valor), el input muestra una etiqueta fija
        // tipo "código - nombre": Backspace/Delete no debe editarla letra por letra, debe
        // limpiar la selección completa de una vez para volver a buscar desde cero.
        inputEl.addEventListener('keydown', (e) => {
            if ((e.key === 'Backspace' || e.key === 'Delete') && hiddenEl.value !== '') {
                e.preventDefault();
                hiddenEl.value = '';
                inputEl.value = '';
                dropdownEl.style.display = 'none';
                dropdownEl.innerHTML = '';
            }
        });
        inputEl.addEventListener('input', () => {
            hiddenEl.value = '';
            clearTimeout(debounceTimer);
            const q = inputEl.value.trim();
            if (q.length < 1) { dropdownEl.style.display = 'none'; dropdownEl.innerHTML = ''; return; }
            debounceTimer = setTimeout(async () => {
                let items = [];
                try {
                    items = await fetchFn(q);
                } catch (e) {
                    console.error('Error buscando sugerencias:', e);
                    dropdownEl.innerHTML = '<span class="list-group-item text-danger small">Error al buscar. Revise la consola.</span>';
                    dropdownEl.style.display = 'block';
                    return;
                }
                if (!items || !items.length) { dropdownEl.style.display = 'none'; dropdownEl.innerHTML = ''; return; }
                dropdownEl.innerHTML = items.map(it => {
                    const label = renderLabel(it);
                    return `<a href="#" class="list-group-item list-group-item-action py-1 px-2 small" data-id="${it.id}" data-label="${label.replace(/"/g, '&quot;')}">${label}</a>`;
                }).join('');
                dropdownEl.style.display = 'block';
            }, 300);
        });
        dropdownEl.addEventListener('click', (e) => {
            const a = e.target.closest('a[data-id]');
            if (!a) return;
            e.preventDefault();
            hiddenEl.value = a.dataset.id;
            inputEl.value = a.dataset.label;
            dropdownEl.style.display = 'none';
        });
        document.addEventListener('click', (e) => {
            if (e.target !== inputEl && !dropdownEl.contains(e.target)) dropdownEl.style.display = 'none';
        });
    }

    setupTypeahead(
        document.getElementById('filtro_cuenta_texto'),
        document.getElementById('dropdown_cuenta'),
        document.getElementById('filtro_cuenta_id'),
        async (q) => {
            const json = await fetchJson(`${urlBase}/getCuentasAjax?q=${encodeURIComponent(q)}`);
            return json.success ? json.data : [];
        },
        (it) => `${it.codigo} - ${it.nombre}`
    );

    const terceroEndpoints = {
        cliente: 'getClientesAjax',
        proveedor: 'getProveedoresAjax',
        empleado: 'getEmpleadosAjax',
    };

    setupTypeahead(
        document.getElementById('filtro_tercero_texto'),
        document.getElementById('dropdown_tercero'),
        document.getElementById('filtro_tercero_id'),
        async (q) => {
            const tipo = document.getElementById('filtro_tipo_entidad').value;
            if (!tipo) return [];
            const json = await fetchJson(`${urlBase}/${terceroEndpoints[tipo]}?q=${encodeURIComponent(q)}`);
            return json.success ? json.data : [];
        },
        (it) => it.identificacion ? `${it.nombre} (${it.identificacion})` : it.nombre
    );

    function onTipoEntidadChange() {
        const tipo = document.getElementById('filtro_tipo_entidad').value;
        const input = document.getElementById('filtro_tercero_texto');
        document.getElementById('filtro_tercero_id').value = '';
        input.value = '';
        if (tipo) {
            input.disabled = false;
            input.placeholder = 'Buscar...';
        } else {
            input.disabled = true;
            input.placeholder = 'Seleccione un tipo primero';
        }
    }

    function getFiltrosActuales() {
        return {
            fecha_inicio: document.getElementById('fecha_inicio').value,
            fecha_fin: document.getElementById('fecha_fin').value,
            id_cuenta: document.getElementById('filtro_cuenta_id').value,
            tipo_entidad: document.getElementById('filtro_tipo_entidad').value,
            id_entidad: document.getElementById('filtro_tercero_id').value,
            // Estos dos selects solo existen si la empresa tiene centros de costo / proyectos.
            centro_costo: document.getElementById('filtro_centro_costo')?.value || '',
            proyecto: document.getElementById('filtro_proyecto')?.value || '',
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

            const params = new URLSearchParams(getFiltrosActuales());
            const json = await fetchJson(`${urlBase}/generarAjax?${params.toString()}`);
            if (json.success) {
                renderMayor(json.data);
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: json.error || 'Error al generar el reporte' });
            }
        } catch (e) {
            console.error(e);
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de red o servidor al generar el reporte: ' + e.message });
        } finally {
            document.getElementById('loader-reporte').classList.add('d-none');
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-search me-1"></i> Mostrar';
        }
    }

    // La columna Documento Ref. es un enlace al documento (factura, compra, egreso…) cuando el
    // asiento tiene uno identificado; si no, queda como texto.
    function docRefHtml(mov) {
        const texto = mov.documento_referencia || '';
        if (!mov.modulo_documento || !mov.id_documento) return texto;
        return `<a href="#" onclick="event.preventDefault(); DOCORIGEN_abrirModal('${mov.modulo_documento}', ${mov.id_documento});"
                   class="text-decoration-none" title="Ver el documento">${texto}</a>`;
    }

    // KPIs del pie de la tarjeta de control (se ponen en cero al limpiar o sin datos).
    function actualizarStats(data) {
        const cuentas = (data && data.cuentas) || [];
        const movs = cuentas.reduce((n, c) => n + (c.movimientos ? c.movimientos.length : 0), 0);
        const fmt = (v) => (parseFloat(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('mayor-stat-cuentas').textContent = cuentas.length;
        document.getElementById('mayor-stat-movimientos').textContent = movs;
        document.getElementById('mayor-stat-debe').textContent = fmt(data && data.totales ? data.totales.debe : 0);
        document.getElementById('mayor-stat-haber').textContent = fmt(data && data.totales ? data.totales.haber : 0);
    }

    function limpiarFiltros() {
        ultimoMayor = null; // sin reporte en pantalla: «Personalizar» no repinta nada
        const form = document.getElementById('formFiltros');
        form.reset();
        // Los hidden no vuelven a vacío con reset(): su valor por defecto es el atributo, que cambia al asignarlo.
        document.getElementById('filtro_cuenta_id').value = '';
        document.getElementById('dropdown_cuenta').style.display = 'none';
        document.getElementById('dropdown_tercero').style.display = 'none';
        onTipoEntidadChange();
        document.getElementById('buscadorMayorTexto').value = '';
        document.getElementById('btnExpandirTodo').classList.add('d-none');
        document.getElementById('content-reporte').innerHTML =
            '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> Seleccione el rango de fechas y presione Mostrar.</p>';
        actualizarStats(null);
    }

    function renderMayor(data) {
        ultimoMayor = data;
        actualizarStats(data);
        document.getElementById('btnExpandirTodo').classList.add('d-none');
        if (!data.cuentas || !data.cuentas.length) {
            document.getElementById('content-reporte').innerHTML =
                '<p class="text-muted text-center py-5 small"><i class="bi bi-info-circle me-1"></i> No hay movimientos con los filtros seleccionados.</p>';
            return;
        }

        // Columnas visibles («Personalizar»): todas las filas usan su número para los colspan.
        const vis = mayorVisibles();
        const n = vis.length;
        let html = '<table class="tabla-reporte">';
        html += '<thead><tr>' + MAYOR_COLS.filter(c => vis.includes(c.clave)).map(c =>
            `<th width="${MAYOR_ANCHOS[c.clave] || ''}" data-col="${c.clave}"${c.clase === 'text-end' ? ' class="text-end"' : ''}>${c.titulo}</th>`
        ).join('') + '</tr></thead>';

        data.cuentas.forEach(cuenta => {
            // Un <tbody> por cuenta (HTML permite varios) para poder mostrar/ocultar el
            // grupo completo al filtrar con el buscador, sin tocar el <thead>.
            html += `<tbody class="grupo-cuenta">`;
            html += `<tr class="tr-grupo"><td colspan="${n}"><i class="bi bi-journal-text me-2"></i> ${cuenta.codigo} - ${cuenta.nombre}</td></tr>`;
            // Saldo de la cuenta al día anterior a la fecha inicial (parte de la última apertura).
            html += mayorFilaSaldo(vis, data.fecha_saldo_inicial, 'SALDO INICIAL', 'Saldo de la cuenta al día anterior a la fecha inicial', cuenta.saldo_inicial || 0);

            cuenta.movimientos.forEach(mov => {
                const de = parseFloat(mov.debe) || 0;
                const ha = parseFloat(mov.haber) || 0;
                const glosa = mov.referencia_detalle || mov.concepto || '';
                // Flecha ▸: el asiento sumó en esta cuenta varias líneas del ingreso/egreso.
                // Va con la fecha o, si esa columna no se muestra, con el comprobante.
                const flecha = mov.desglosable
                    ? `<button type="button" class="btn-desglose" onclick="toggleDesglose(this)" title="Ver las líneas del documento que forman este valor"><i class="bi bi-caret-right-fill"></i></button>`
                    : '';
                const conFecha = vis.includes('fecha');
                html += `<tr class="fila-mov${mov.apertura ? ' fila-apertura' : ''}" ${mov.desglosable ? `data-linea="${mov.id_linea}" data-lado="${de > 0 ? 'debe' : 'haber'}"` : ''}>`
                    + mayorCeldas({
                        fecha:       `<td class="text-center text-nowrap">${flecha}${mov.fecha_asiento}</td>`,
                        comprobante: `<td class="text-center${conFecha ? '' : ' text-nowrap'}">${conFecha ? '' : flecha}<a href="#" onclick="event.preventDefault(); ASIENTO_abrirModal(${mov.id_asiento});" class="text-decoration-none fw-bold" title="Ver asiento contable">${mov.numero_comprobante || 'S/N'}</a></td>`,
                        documento:   `<td>${docRefHtml(mov)}</td>`,
                        tercero:     `<td>${mov.tercero || ''}</td>`,
                        glosa:       `<td><small>${glosa}</small></td>`,
                        debe:        `<td class="text-end ${de > 0 ? 'text-dark' : 'text-muted'}">${formatMoney(de)}</td>`,
                        haber:       `<td class="text-end ${ha > 0 ? 'text-dark' : 'text-muted'}">${formatMoney(ha)}</td>`,
                        saldo:       `<td class="text-end fw-bold">${formatMoney(mov.saldo_acumulado)}</td>`,
                    }, vis)
                    + '</tr>';
            });

            html += mayorFilaTotal(vis, 'tr-total', `SUBTOTAL ${cuenta.codigo}`, cuenta.subtotal_debe, cuenta.subtotal_haber);
            // Saldo de la cuenta a la fecha final (cierra la cuenta como el SALDO INICIAL la abre).
            html += mayorFilaSaldo(vis, data.fecha_saldo_final, 'SALDO FINAL', 'Saldo de la cuenta a la fecha final', cuenta.saldo_final);
            html += `<tr><td colspan="${n}" style="height:12px; border:none;"></td></tr>`;
            html += '</tbody>';
        });

        html += '<tbody>' + mayorFilaTotal(vis, 'tr-total-general', 'TOTAL GENERAL', data.totales.debe, data.totales.haber) + '</tbody>';

        html += '</table>';
        document.getElementById('content-reporte').innerHTML = html;

        // El botón «Expandir detalle» solo aparece si hay algo que desglosar.
        desgloseCache = {};
        const hayDesglose = data.cuentas.some(c => c.movimientos.some(m => m.desglosable));
        const btnExp = document.getElementById('btnExpandirTodo');
        btnExp.classList.toggle('d-none', !hayDesglose);
        actualizarBotonExpandir();

        // Si ya había texto escrito en el buscador (ej. el usuario generó otro reporte
        // sin borrar la búsqueda), reaplica el filtro sobre el nuevo contenido.
        filtrarMayorEnPantalla();
    }

    // ── Buscador en pantalla: filtra sobre el reporte ya renderizado, sin ir al servidor ──
    function filtrarMayorEnPantalla() {
        const inputEl = document.getElementById('buscadorMayorTexto');
        if (!inputEl) return;
        const q = inputEl.value.trim().toLowerCase();
        const grupos = document.querySelectorAll('#content-reporte tbody.grupo-cuenta');
        let algunGrupoVisible = false;

        grupos.forEach(tbody => {
            if (!q) {
                tbody.style.display = '';
                tbody.querySelectorAll('tr.fila-mov, tr.fila-desglose').forEach(tr => { tr.style.display = ''; });
                algunGrupoVisible = true;
                return;
            }

            const nombreCuenta = (tbody.querySelector('tr.tr-grupo')?.textContent || '').toLowerCase();
            const coincideCuenta = nombreCuenta.includes(q);
            let algunaFilaVisible = false;

            tbody.querySelectorAll('tr.fila-mov').forEach(tr => {
                // También cuenta lo que dice el desglose abierto (p. ej. la descripción de una línea).
                const subs = filasDesglose(tr);
                const texto = (tr.textContent + ' ' + subs.map(s => s.textContent).join(' ')).toLowerCase();
                const visible = coincideCuenta || texto.includes(q);
                tr.style.display = visible ? '' : 'none';
                subs.forEach(s => { s.style.display = visible ? '' : 'none'; });
                if (visible) algunaFilaVisible = true;
            });

            const grupoVisible = coincideCuenta || algunaFilaVisible;
            tbody.style.display = grupoVisible ? '' : 'none';
            if (grupoVisible) algunGrupoVisible = true;
        });

        let msgVacio = document.getElementById('mayorSinResultadosBusqueda');
        if (q && grupos.length && !algunGrupoVisible) {
            if (!msgVacio) {
                msgVacio = document.createElement('p');
                msgVacio.id = 'mayorSinResultadosBusqueda';
                msgVacio.className = 'text-muted text-center py-4 small';
                msgVacio.innerHTML = '<i class="bi bi-search me-1"></i> Ningún movimiento coincide con la búsqueda.';
                document.getElementById('content-reporte').appendChild(msgVacio);
            }
        } else if (msgVacio) {
            msgVacio.remove();
        }
    }

    // ── Desglose por líneas del documento ───────────────────────────────────────────
    // El asiento de un ingreso/egreso suma por cuenta las líneas del documento (varios «otros
    // conceptos» al mismo gasto, varias facturas pagadas). La flecha ▸ abre esas líneas debajo
    // de la fila; solo informa: el saldo sigue siendo el del asiento.
    let desgloseCache = {};
    const LIMITE_DESGLOSE = 1000; // mismo tope que el servidor por petición

    const escDesglose = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Sub-filas de desglose que cuelgan de una fila del mayor (van justo debajo).
    function filasDesglose(tr) {
        const res = [];
        let sig = tr.nextElementSibling;
        while (sig && sig.classList.contains('fila-desglose')) { res.push(sig); sig = sig.nextElementSibling; }
        return res;
    }

    async function cargarDesglose(ids) {
        const faltan = ids.filter(id => !(id in desgloseCache));
        for (let i = 0; i < faltan.length; i += LIMITE_DESGLOSE) {
            const tramo = faltan.slice(i, i + LIMITE_DESGLOSE);
            const resp = await fetch(`${urlBase}/getDesgloseAjax`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ lineas: tramo.join(',') }),
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.error || 'No se pudo cargar el detalle');
            // Las que el servidor no devuelve se guardan vacías para no volver a pedirlas.
            tramo.forEach(id => { desgloseCache[id] = (json.data || {})[id] || null; });
        }
    }

    function htmlDesglose(tr, d) {
        // Mismas columnas visibles que el reporte («Personalizar»).
        const vis = mayorVisibles();
        const n = vis.length;
        const lado = tr.dataset.lado;
        const monto = (v) => lado === 'debe'
            ? { debe: `<td class="text-end">${formatMoney(v)}</td>` }
            : { haber: `<td class="text-end">${formatMoney(v)}</td>` };
        // Nota a lo ancho de la fila: una celda vacía de sangría y el texto en el resto.
        const nota = (texto, spanTexto, montos) => {
            const sangria = n > 1 ? '<td></td>' : '';
            if (spanTexto === null) {
                return `<tr class="fila-desglose ajuste">${sangria}<td colspan="${Math.max(1, n - (n > 1 ? 1 : 0))}"><small>${texto}</small></td></tr>`;
            }
            const nTexto = mayorNTexto(vis);
            const span = Math.max(1, nTexto - (nTexto > 1 ? 1 : 0));
            return `<tr class="fila-desglose ajuste">${nTexto > 1 ? '<td></td>' : ''}<td colspan="${span}"><small>${texto}</small></td>`
                + ['debe', 'haber', 'saldo'].filter(k => vis.includes(k)).map(k => montos[k] ?? '<td></td>').join('') + '</tr>';
        };
        if (!d || (!d.lineas.length && !d.ajuste)) {
            return nota('No se encontraron líneas del documento para esta cuenta.', null);
        }
        let html = '';
        d.lineas.forEach(l => {
            html += '<tr class="fila-desglose">' + mayorCeldas({
                comprobante: `<td class="text-center"><small>${escDesglose(l.tipo)}</small></td>`,
                documento:   `<td><small>${escDesglose(l.numero)}</small></td>`,
                glosa:       `<td><small>${escDesglose(l.descripcion)}</small></td>`,
                ...monto(l.monto),
            }, vis) + '</tr>';
        });
        if (Math.abs(d.ajuste) >= 0.005) {
            const motivo = d.lineas.length
                ? 'Ajuste del asiento (redondeo o valor sin línea propia en el documento)'
                : 'Valor del asiento sin línea identificable en el documento';
            html += nota(motivo, true, monto(d.ajuste));
        }
        if (d.lineas_asiento > 1) {
            html += nota(`Esta cuenta tiene ${d.lineas_asiento} líneas en el mismo asiento: el detalle corresponde al total de la cuenta (${formatMoney(d.total_cuenta)}).`, null);
        }
        return html;
    }

    function abrirFila(tr) {
        if (tr.classList.contains('abierta')) return;
        tr.insertAdjacentHTML('afterend', htmlDesglose(tr, desgloseCache[tr.dataset.linea]));
        tr.classList.add('abierta');
    }

    function cerrarFila(tr) {
        filasDesglose(tr).forEach(s => s.remove());
        tr.classList.remove('abierta');
    }

    async function toggleDesglose(btn) {
        const tr = btn.closest('tr');
        if (tr.classList.contains('abierta')) {
            cerrarFila(tr);
            actualizarBotonExpandir();
            return;
        }
        btn.disabled = true;
        try {
            await cargarDesglose([tr.dataset.linea]);
            abrirFila(tr);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: e.message });
        } finally {
            btn.disabled = false;
            actualizarBotonExpandir();
        }
    }

    function actualizarBotonExpandir() {
        const btn = document.getElementById('btnExpandirTodo');
        const abierta = !!document.querySelector('#content-reporte tr.fila-mov.abierta');
        btn.innerHTML = abierta
            ? '<i class="bi bi-arrows-collapse"></i><span class="d-none d-md-inline"> Contraer detalle</span>'
            : '<i class="bi bi-arrows-expand"></i><span class="d-none d-md-inline"> Expandir detalle</span>';
    }

    // Con alguna fila abierta, contrae todo; si no, abre todas las que tienen desglose.
    async function expandirTodoDesglose() {
        const filas = [...document.querySelectorAll('#content-reporte tr.fila-mov[data-linea]')];
        if (filas.some(tr => tr.classList.contains('abierta'))) {
            filas.forEach(cerrarFila);
            actualizarBotonExpandir();
            return;
        }
        const btn = document.getElementById('btnExpandirTodo');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Cargando...';
        try {
            await cargarDesglose(filas.map(tr => tr.dataset.linea));
            filas.forEach(abrirFila);
            filtrarMayorEnPantalla();
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: e.message });
        } finally {
            btn.disabled = false;
            actualizarBotonExpandir();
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
                if (cont && cont.innerHTML.trim() && typeof generarReporte === 'function') generarReporte();
            }
        });
    });
</script>

<!-- Modal del Asiento Contable reutilizado para ver el detalle del comprobante -->
<script>window.BASE_URL = '<?= $base ?>';</script>
<?php include __DIR__ . '/../asientos_contables/modal_asiento.php'; ?>
<script src="<?= $base ?>/js/modulos/asientos_contables_modal.js?v=<?= asset_ver('/js/modulos/asientos_contables_modal.js') ?>"></script>

<!-- Modal del documento origen: lo abre la columna Documento Ref. -->
<?php include __DIR__ . '/../documento_origen/modal_documento.php'; ?>
<script>window.DOCORIGEN_URL = '<?= $urlBaseReporte ?>/getDocumentoOrigenAjax';</script>
<script src="<?= $base ?>/js/modulos/documento_origen_modal.js?v=<?= asset_ver('/js/modulos/documento_origen_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/asientos_pendientes.js?v=<?= asset_ver('/js/modulos/asientos_pendientes.js') ?>"></script>

<?= \App\Helpers\ColumnasReporte::modal($rutaModulo) ?>
