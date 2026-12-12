<?php

/** @var string $titulo */
/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $rows */
/** @var string $filasHtml */
/** @var int $total */
/** @var int $page */
/** @var int $totalPages */
/** @var int $perPage */
/** @var string $buscar */
/** @var string $ordenCol */
/** @var string $ordenDir */
/** @var array $vistaConfig */

use App\Helpers\PreferenciasHelper;

$base = BASE_URL;
$urlBase = rtrim($base, '/') . '/' . ltrim($rutaModulo, '/');
$vistaConfig = $vistaConfig ?? [];
$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = $total > 0 ? min($page * $perPage, $total) : 0;

?>

<style>
    .marc-header { flex-shrink: 0; }

    .marcaciones-scroll {
        max-height: calc(100dvh - 240px);
        overflow-y: auto;
    }

    .marcaciones-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }
</style>

<?= PreferenciasHelper::renderEstilosColumnasOcultas($vistaConfig) ?>

<div class="marc-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-list-check me-2 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
    <?php if (!empty($perm['actualizar'])): ?>
    <button type="button" class="btn btn-primary btn-sm px-3" onclick="abrirMarcacionManual()">
        <i class="bi bi-plus-lg"></i> Registrar marcación
    </button>
    <?php endif; ?>
</div>

<div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            // Buscador: texto libre sobre las columnas del listado (sin sugerencias) + botón
            // embudo que abre el modal con todos los filtros + chips de los activos.
            // Las claves (key) deben existir en los mapas de MarcacionRepository::getListado().
            // La marcación no tiene tablas hijas: una sola pestaña, sin "Detalles".
            $opcionesPuntoMarc   = array_map(fn($p) => ['v' => (string) $p['id'], 'l' => $p['nombre']], $opcionesFiltro['puntos'] ?? []);
            $opcionesUsuarioMarc = array_map(fn($u) => ['v' => (string) $u['id'], 'l' => $u['nombre']], $opcionesFiltro['usuarios'] ?? []);
            $tM = 'Marcación';
            // Orden pensado en filas de 12 columnas:
            //   Marcación: [Fecha 6][Tipo 3][Estado 3]
            //              [Método 4][Punto de servicio 4][Nombre del punto 4]
            //   Ubicación: [Distancia 3][Fuera del radio 3][Con GPS 3][Dispositivo 3]
            //   Empleado:  [Empleado 3][Identificación 3][Observación 3][Registrada por 3]
            $filtrosMarcaciones = [
                // ── Marcación ──
                ['tab' => $tM, 'key' => 'fecha',    'label' => 'Fecha',             'icon' => 'bi-calendar-date',      'type' => 'date_range', 'grupo' => 'Marcación', 'col' => 6, 'atajos' => true],
                ['tab' => $tM, 'key' => 'tipo',     'label' => 'Tipo',              'icon' => 'bi-box-arrow-in-right', 'type' => 'select',     'grupo' => 'Marcación', 'col' => 3, 'options' => [
                    ['v' => 'entrada',      'l' => 'Entrada'],
                    ['v' => 'salida',       'l' => 'Salida'],
                    ['v' => 'inicio_break', 'l' => 'Inicio break'],
                    ['v' => 'fin_break',    'l' => 'Fin break'],
                ]],
                ['tab' => $tM, 'key' => 'estado',   'label' => 'Estado',            'icon' => 'bi-flag',               'type' => 'select',     'grupo' => 'Marcación', 'col' => 3, 'options' => [
                    ['v' => 'valida',     'l' => 'Válida'],
                    ['v' => 'sospechosa', 'l' => 'Sospechosa'],
                    ['v' => 'anulada',    'l' => 'Anulada'],
                ]],
                ['tab' => $tM, 'key' => 'metodo',   'label' => 'Método',            'icon' => 'bi-phone',              'type' => 'select',     'grupo' => 'Marcación', 'col' => 4, 'options' => [
                    ['v' => 'qr_punto', 'l' => 'QR del punto'],
                    ['v' => 'geo',      'l' => 'Ubicación (GPS)'],
                    ['v' => 'facial',   'l' => 'Reconocimiento facial'],
                    ['v' => 'manual',   'l' => 'Registro manual'],
                ]],
                ['tab' => $tM, 'key' => 'id_punto', 'label' => 'Punto de servicio', 'icon' => 'bi-geo-alt',            'type' => 'select',     'grupo' => 'Marcación', 'col' => 4, 'options' => $opcionesPuntoMarc],
                ['tab' => $tM, 'key' => 'punto',    'label' => 'Nombre del punto',  'icon' => 'bi-geo',                'type' => 'text',       'grupo' => 'Marcación', 'col' => 4],
                // ── Ubicación ──
                ['tab' => $tM, 'key' => 'distancia',   'label' => 'Distancia (m)',   'icon' => 'bi-rulers',             'type' => 'number_range', 'grupo' => 'Ubicación', 'col' => 3],
                ['tab' => $tM, 'key' => 'fuera_radio', 'label' => 'Fuera del radio', 'icon' => 'bi-exclamation-triangle', 'type' => 'select',     'grupo' => 'Ubicación', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Fuera del radio'],
                    ['v' => 'no', 'l' => 'Dentro o sin medir'],
                ]],
                ['tab' => $tM, 'key' => 'con_gps',     'label' => 'Ubicación del celular', 'icon' => 'bi-crosshair',     'type' => 'select',       'grupo' => 'Ubicación', 'col' => 3, 'options' => [
                    ['v' => 'si', 'l' => 'Con GPS'],
                    ['v' => 'no', 'l' => 'Sin GPS'],
                ]],
                ['tab' => $tM, 'key' => 'dispositivo', 'label' => 'Dispositivo',     'icon' => 'bi-phone-vibrate',      'type' => 'text',         'grupo' => 'Ubicación', 'col' => 3],
                // ── Empleado ──
                ['tab' => $tM, 'key' => 'empleado',       'label' => 'Empleado',       'icon' => 'bi-person',         'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tM, 'key' => 'identificacion', 'label' => 'Identificación', 'icon' => 'bi-card-text',      'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tM, 'key' => 'observacion',    'label' => 'Observación',    'icon' => 'bi-chat-left-text', 'type' => 'text',   'grupo' => 'Empleado', 'col' => 3],
                ['tab' => $tM, 'key' => 'usuario',        'label' => 'Registrada por', 'icon' => 'bi-person-gear',    'type' => 'select', 'grupo' => 'Empleado', 'col' => 3, 'options' => $opcionesUsuarioMarc],
            ];
            ?>
            <link rel="stylesheet" href="<?= rtrim(BASE_URL, '/') ?>/css/components/filtros_modal.css?v=<?= asset_ver('/css/components/filtros_modal.css') ?>">
            <script src="<?= rtrim(BASE_URL, '/') ?>/js/components/filtros_modal.js?v=<?= asset_ver('/js/components/filtros_modal.js') ?>"></script>
            <div id="fmBuscadorMARC"></div>
            <input type="hidden" id="buscarMarc" value="<?= htmlspecialchars($buscar) ?>">
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (!window.FiltrosModal) return;
                    new FiltrosModal({
                        // Barra personalizable por usuario: filtros fijados + Año / Mes / Día (filtros_modal.js).
                        estable: true,
                        secciones: true,   // Fecha · Estados · bloques (o solo bloques en catálogos), anchos uniformes
                        fijables: <?= \App\Helpers\PreferenciasHelper::fijablesFiltros('modulos/marcaciones') ?>,
                        containerId: 'fmBuscadorMARC',
                        hiddenInputId: 'buscarMarc',
                        placeholder: 'Buscar en todas las columnas...',
                        titulo: 'Filtros de marcaciones',
                        inputWidth: 420,
                        extraId: 'fmExtraMARC',   // columnas + PDF + Excel, pegados al final del grupo
                        fields: <?= json_encode($filtrosMarcaciones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>,
                        loadingTarget: '#tbodyMarcaciones',   // se atenúa mientras se busca
                        onApply: () => window.cambiarPaginaAjax && window.cambiarPaginaAjax(1),
                    }).init();
                });
            </script>
            <?php // FiltrosModal (extraId) mueve estos botones dentro del input-group del buscador; si el JS no corre, quedan aquí. ?>
            <div id="fmExtraMARC" class="btn-group btn-group-sm">
                <?php
                $columnasTabla = [
                    'empleado'  => 'Empleado',
                    'punto'     => 'Punto',
                    'fecha'     => 'Fecha/Hora',
                    'tipo'      => 'Tipo',
                    'distancia' => 'Distancia',
                    'estado'    => 'Estado',
                ];
                ?>
                <?= PreferenciasHelper::renderDropdownColumnas($columnasTabla, $vistaConfig, $rutaModulo) ?>

                <a id="btnExportPdf" href="<?= $urlBase ?>/export-pdf?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                    class="btn btn-outline-danger" title="Descargar PDF">
                    <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                </a>
                <a id="btnExportExcel" href="<?= $urlBase ?>/export-excel?b=<?= urlencode($buscar) ?>&sort=<?= urlencode($ordenCol) ?>&dir=<?= urlencode($ordenDir) ?>"
                    class="btn btn-outline-success" title="Descargar Excel">
                    <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                </a>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span id="paginationInfo" class="text-muted small fw-medium"><?= $from ?>-<?= $to ?> / <?= $total ?></span>
            <div id="wrapper-pagination" class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" onclick="cambiarPaginaAjax(<?= $page + 1 ?>)" <?= $page >= $totalPages ? 'disabled' : '' ?>><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="marcaciones-scroll w-100">
            <table class="table table-hover table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3 sortable-header" data-sort="empleado" role="button" data-col="empleado">Empleado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" data-sort="punto" role="button" data-col="punto">Punto <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="sortable-header" data-sort="fecha_hora" role="button" data-col="fecha">Fecha/Hora <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center sortable-header" data-sort="tipo" role="button" data-col="tipo">Tipo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center" data-col="distancia">Distancia</th>
                        <th class="text-center sortable-header" data-sort="estado" role="button" data-col="estado">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                        <th class="text-center" style="width: 40px;"></th>
                    </tr>
                </thead>
                <tbody id="tbodyMarcaciones">
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted">No hay marcaciones registradas.</td></tr>
                    <?php else: ?>
                        <?= $filasHtml ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (!empty($perm['actualizar'])): ?>
<!-- Modal: registro manual de marcación (p. ej. la salida que faltó) -->
<div class="modal fade" id="modalMarcManual" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-light py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>Registrar marcación</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Registra una marcación que no se hizo (por ejemplo, la salida que faltó). Al guardar, se recalcula la jornada del día.</p>
                <div class="mb-2 position-relative">
                    <label class="form-label small fw-bold mb-1">Empleado</label>
                    <input type="text" id="mm_empleado_texto" class="form-control form-control-sm" autocomplete="off"
                           placeholder="Escriba nombre o cédula...">
                    <input type="hidden" id="mm_empleado">
                    <div id="mm_empleado_dropdown" class="list-group position-absolute w-100 shadow-sm"
                         style="display:none;z-index:1085;max-height:220px;overflow-y:auto;"></div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold mb-1">Tipo</label>
                    <select id="mm_tipo" class="form-select form-select-sm">
                        <option value="salida">Salida</option>
                        <option value="entrada">Entrada</option>
                        <option value="inicio_break">Inicio break</option>
                        <option value="fin_break">Fin break</option>
                    </select>
                </div>
                <div class="mb-2" id="mm_punto_wrap">
                    <label class="form-label small fw-bold mb-1">Punto de servicio <span class="text-muted fw-normal">(opcional)</span></label>
                    <select id="mm_punto" class="form-select form-select-sm">
                        <option value="">— Sin punto —</option>
                    </select>
                    <div class="form-text small">Indica dónde estaba el empleado. Sin punto, la bitácora no puede mostrar ubicación ni distancia.</div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-bold mb-1">Fecha</label>
                        <input type="date" id="mm_fecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold mb-1">Hora</label>
                        <input type="time" id="mm_hora" class="form-control form-control-sm" step="1">
                    </div>
                </div>
                <div class="mb-1">
                    <label class="form-label small fw-bold mb-1">Observación <span class="text-muted fw-normal">(opcional)</span></label>
                    <input type="text" id="mm_obs" class="form-control form-control-sm" maxlength="255" placeholder="Motivo de la corrección...">
                </div>
                <div id="mm_msg" class="mt-2"></div>
            </div>
            <div class="modal-footer bg-light border-top p-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1"></i>Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-3" id="mmBtnGuardar" onclick="guardarMarcacionManual()"><i class="bi bi-check2-circle me-1"></i>Registrar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>window.MARCACIONES_URL = '<?= $urlBase ?>';</script>
<script>
    (function () {
        'use strict';
        const urlBase = '<?= $urlBase ?>';
        const inputB = document.getElementById('buscarMarc');
        let currentSort = '<?= $ordenCol ?>';
        let currentDir = '<?= $ordenDir ?>';

        window.cambiarPaginaAjax = (p) => cargarListado(p);

        async function cargarListado(page = 1) {
            const b = inputB ? inputB.value.trim() : '';
            const uri = `${urlBase}/searchAjax?b=${encodeURIComponent(b)}&page=${page}&sort=${currentSort}&dir=${currentDir}`;
            // Mismo indicador que el buscador (FiltrosModal): la tabla se atenúa mientras
            // carga, también al paginar u ordenar (que llaman a esta función directo).
            const tbody = document.getElementById('tbodyMarcaciones');
            if (tbody) tbody.classList.add('fm-cargando-target');
            try {
                const resp = await fetch(uri);
                const data = await resp.json();
                if (data.ok) {
                    window.currentPage = page;
                    document.getElementById('tbodyMarcaciones').innerHTML = data.rows;
                    document.getElementById('wrapper-pagination').innerHTML = data.pagination;
                    document.getElementById('paginationInfo').textContent = data.info;
                    // Los enlaces de PDF/Excel siguen al buscador y al orden vigentes:
                    // se exporta lo que el usuario está viendo, no todo el módulo.
                    document.getElementById('btnExportPdf').href = data.pdf_url;
                    document.getElementById('btnExportExcel').href = data.excel_url;
                    document.querySelectorAll('.sortable-header').forEach(th => {
                        const icon = th.querySelector('i');
                        if (!icon) return;
                        if (th.dataset.sort === currentSort) {
                            icon.className = (currentDir.toLowerCase() === 'asc') ? 'bi bi-sort-down-alt text-primary ms-1' : 'bi bi-sort-up text-primary ms-1';
                        } else icon.className = 'bi bi-arrow-down-up small text-muted ms-1';
                    });
                }
            } catch (e) {
                console.error(e);
            } finally {
                if (tbody) tbody.classList.remove('fm-cargando-target');
            }
        }

        window.eliminarMarcacion = function (id) {
            const doDelete = () => {
                const fd = new FormData(); fd.append('id_eliminar', id);
                fetch(`${urlBase}/delete`, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(j => {
                        if (j.ok) { cargarListado(window.currentPage || 1); if (window.Swal) Swal.fire({ icon: 'success', title: j.msg, timer: 1200, showConfirmButton: false }); }
                        else if (window.Swal) Swal.fire({ icon: 'error', title: 'Error', text: j.error });
                        else alert(j.error);
                    });
            };
            if (window.Swal) {
                Swal.fire({ icon: 'warning', title: '¿Eliminar marcación?', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545' })
                    .then(res => { if (res.isConfirmed) doDelete(); });
            } else if (confirm('¿Eliminar esta marcación?')) doDelete();
        };

        if (window.CMG_initSort) {
            window.CMG_initSort('marcaciones', (col, dir) => {
                currentSort = col; currentDir = dir; cargarListado(1);
            }, { col: currentSort, dir: currentDir });
        }

        // ── Registro manual de marcación ────────────────────────────────────
        let mModal = null, empleadosCargados = false, empleadosLista = [], mmTaInit = false;
        const modalManual = () => (mModal = mModal || (typeof bootstrap !== 'undefined' ? new bootstrap.Modal(document.getElementById('modalMarcManual')) : null));

        const escHtml = (s) => (s == null ? '' : String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])));

        window.abrirMarcacionManual = async function () {
            const msg = document.getElementById('mm_msg'); if (msg) msg.innerHTML = '';
            if (!empleadosCargados) {
                try {
                    const resp = await fetch(`${urlBase}/datosManualAjax`);
                    const j = await resp.json();
                    if (!j.ok) { if (window.Swal) Swal.fire('Atención', j.error || 'No se pudieron cargar los empleados.', 'warning'); return; }
                    empleadosLista = j.empleados || [];
                    if (!empleadosLista.length) { if (window.Swal) Swal.fire('Atención', 'No hay empleados activos.', 'warning'); return; }
                    pintarPuntos(j.puntos || []);
                    empleadosCargados = true;
                } catch (e) { if (window.Swal) Swal.fire('Error', 'Error de red al cargar empleados.', 'error'); return; }
            }
            // Limpiar selección previa al reabrir.
            document.getElementById('mm_empleado').value = '';
            document.getElementById('mm_empleado_texto').value = '';
            document.getElementById('mm_empleado_dropdown').style.display = 'none';
            const selPunto = document.getElementById('mm_punto');
            if (selPunto) selPunto.value = '';
            mmInitTypeahead();
            modalManual()?.show();
        };

        // Puntos de servicio de la empresa. Si no hay ninguno configurado se oculta
        // el campo: ofrecer un select vacío solo confunde.
        function pintarPuntos(puntos) {
            const sel = document.getElementById('mm_punto');
            const wrap = document.getElementById('mm_punto_wrap');
            if (!sel || !wrap) return;
            if (!puntos.length) { wrap.style.display = 'none'; return; }
            wrap.style.display = '';
            sel.innerHTML = '<option value="">— Sin punto —</option>'
                + puntos.map(p => `<option value="${p.id}">${escHtml(p.nombre)}</option>`).join('');
        }

        // Buscador de empleados sobre la lista ya cargada (nombre o cédula), estilo
        // "chip": con selección activa, Backspace/Delete limpia todo de una vez.
        function mmInitTypeahead() {
            if (mmTaInit) return;
            mmTaInit = true;
            const input = document.getElementById('mm_empleado_texto');
            const hidden = document.getElementById('mm_empleado');
            const dd = document.getElementById('mm_empleado_dropdown');

            const cerrar = () => { dd.style.display = 'none'; dd.innerHTML = ''; };

            const filtrar = (q) => {
                q = q.trim().toLowerCase();
                const base = q === ''
                    ? empleadosLista
                    : empleadosLista.filter(e =>
                        (e.nombres_apellidos || '').toLowerCase().includes(q) ||
                        (e.identificacion || '').toLowerCase().includes(q));
                return base.slice(0, 50); // no volcar 100+ de golpe
            };

            const pintar = (items) => {
                if (!items.length) { dd.innerHTML = '<span class="list-group-item small text-muted py-1 px-2">Sin coincidencias</span>'; dd.style.display = 'block'; return; }
                dd.innerHTML = items.map(e => {
                    const label = `${e.nombres_apellidos || ''} — ${e.identificacion || ''}`;
                    return `<a href="#" class="list-group-item list-group-item-action py-1 px-2 small" data-id="${e.id}" data-label="${escHtml(label)}">${escHtml(label)}</a>`;
                }).join('');
                dd.style.display = 'block';
            };

            input.addEventListener('keydown', (e) => {
                if ((e.key === 'Backspace' || e.key === 'Delete') && hidden.value !== '') {
                    e.preventDefault(); hidden.value = ''; input.value = ''; cerrar();
                }
            });
            input.addEventListener('input', () => { hidden.value = ''; pintar(filtrar(input.value)); });
            input.addEventListener('focus', () => { if (hidden.value === '') pintar(filtrar(input.value)); });
            dd.addEventListener('click', (e) => {
                const a = e.target.closest('a[data-id]');
                if (!a) return;
                e.preventDefault();
                hidden.value = a.dataset.id;
                input.value = a.dataset.label;
                cerrar();
            });
            document.addEventListener('click', (e) => {
                if (e.target !== input && !dd.contains(e.target)) cerrar();
            });
        }

        window.guardarMarcacionManual = async function () {
            const btn = document.getElementById('mmBtnGuardar');
            const idEmpleado = document.getElementById('mm_empleado').value;
            const tipo = document.getElementById('mm_tipo').value;
            const fecha = document.getElementById('mm_fecha').value;
            const hora = document.getElementById('mm_hora').value;
            const obs = document.getElementById('mm_obs').value;

            if (!idEmpleado) {
                if (window.Swal) Swal.fire('Requerido', 'Busque y seleccione un empleado de la lista.', 'warning');
                return;
            }
            if (!fecha || !hora) {
                if (window.Swal) Swal.fire('Requerido', 'Complete la fecha y la hora.', 'warning');
                return;
            }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';
            try {
                const fd = new FormData();
                fd.append('id_empleado', idEmpleado); fd.append('tipo', tipo);
                fd.append('fecha', fecha); fd.append('hora', hora); fd.append('observacion', obs);
                const punto = document.getElementById('mm_punto');
                if (punto && punto.value) fd.append('id_punto', punto.value);
                const resp = await fetch(`${urlBase}/registrarManualAjax`, { method: 'POST', body: fd });
                const j = await resp.json();
                if (j.ok) {
                    modalManual()?.hide();
                    document.getElementById('mm_obs').value = '';
                    cargarListado(window.currentPage || 1);
                    if (window.Swal) Swal.fire({ icon: 'success', title: j.msg, timer: 1600, showConfirmButton: false });
                } else if (window.Swal) Swal.fire('Atención', j.error || 'No se pudo registrar.', 'error');
                else alert(j.error);
            } catch (e) {
                if (window.Swal) Swal.fire('Error de red', 'No se pudo conectar con el servidor.', 'error');
            }
            btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Registrar';
        };
    })();
</script>
