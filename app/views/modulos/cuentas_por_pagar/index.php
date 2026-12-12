<?php $idModulo = basename($rutaModulo); ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    /* Tabla principal */
    .cxp-scroll { overflow-x: auto; }
    .cxp-scroll thead th {
        background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6;
        white-space: nowrap;
    }
    /* Cabeceras ordenables: el ancho de cada columna ya contempla el ícono de la flecha */
    .cxp-scroll thead th.sortable-header { cursor: pointer; user-select: none; overflow: hidden; }
    .cxp-scroll thead th.sortable-header:hover { background: #eef2f5; }
    #tabla-cxp td {
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    /* Badges de estado */
    .badge-vencida  { background: rgba(220,53,69,.12);  color: #dc3545; border: 1px solid rgba(220,53,69,.25); }
    .badge-vigente  { background: rgba(13,110,253,.12); color: #0d6efd; border: 1px solid rgba(13,110,253,.25); }
    .badge-proxima  { background: rgba(255,193,7,.15);  color: #856404; border: 1px solid rgba(255,193,7,.35); }
    .badge-pagada   { background: rgba(108,117,125,.12);color: #6c757d; border: 1px solid rgba(108,117,125,.25); }
    /* Badges de tipo documento */
    .badge-liquid   { background: rgba(102,16,242,.1);  color: #6610f2; border: 1px solid rgba(102,16,242,.2); font-size:.6rem; }
    .badge-compra   { background: rgba(13,110,253,.08); color: #0d6efd; border: 1px solid rgba(13,110,253,.2);  font-size:.6rem; }
    .badge-importacion { background: rgba(255,140,0,.1); color: #d2691e; border: 1px solid rgba(255,140,0,.25); font-size:.6rem; }
    /* Vista "Por proveedor": arranca plegada (una línea por proveedor con sus totales y su
       saldo) y, al desplegar, se lee como el mayor de una cuenta: los documentos del
       proveedor y, al final del listado, el TOTAL GENERAL. */
    .cxp-mayor-grp   > td { background:#eaf1fb; border-top:1px solid rgba(13,110,253,.45); }
    .cxp-mayor-total > td { background:#dfe3e8; font-weight:800; border-top:2px solid #343a40; }
    .cxp-mayor-gap   > td { height:10px; padding:0; border:0; background:transparent; }
    /* Las filas de sección no son documentos: el hover de Bootstrap las apagaría. */
    .table-hover > tbody > tr.cxp-mayor-grp:hover > td,
    .table-hover > tbody > tr.cxp-mayor-total:hover > td,
    .table-hover > tbody > tr.cxp-mayor-gap:hover > td { --bs-table-accent-bg:transparent; }
    /* Columna saldo */
    .cxp-saldo-vencido { color: #dc3545 !important; }
    .cxp-saldo-vigente { color: #198754 !important; }
    .cxp-saldo-pagado  { color: #6c757d !important; }
    /* Evita que el contenedor de chips (vacío hasta que se elige un proveedor) desalinee la fila de filtros */
    #cxp-chips-proveedor:empty { margin-top:0; }
    /* Altura idéntica y explícita para todos los controles de filtros (selects, inputs, buscador y botones),
       para que queden alineados sin depender de que cada variante -sm de Bootstrap renderice igual. */
    #form-filtros-cxp .form-select,
    #form-filtros-cxp .form-control,
    #form-filtros-cxp .input-group-text,
    #form-filtros-cxp .btn { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-cuentas_por_pagar .cxp-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?php echo $idModulo; ?>">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-credit-card me-2 text-primary"></i>Cuentas por Pagar</h5>
            <?php // Botón «Personalizar» (columnas y orientación del PDF, por empresa): solo niveles 2 y 3. ?>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-cxp" onsubmit="event.preventDefault(); CXP_cargar();" class="d-flex flex-wrap align-items-start gap-2">

                <!-- Estado -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'estado') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Estado <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxp-estado', 'estado') ?></label>
                    <select id="cxp-estado" name="estado" class="form-select form-select-sm shadow-none border" style="width:130px;"
                            onchange="CXP_recargar()">
                        <option value="PENDIENTES" selected>Saldo Pendiente</option>
                        <option value="VENCIDAS">Vencidas</option>
                        <option value="AL_DIA">Al Día</option>
                        <option value="PAGADAS">Pagadas</option>
                        <option value="TODOS">Todos</option>
                    </select>
                </div>

                <!-- Tipo de documento -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_fuente') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxp-tipo', 'tipo_fuente') ?></label>
                    <select id="cxp-tipo" name="tipo_fuente" class="form-select form-select-sm shadow-none border" style="width:130px;"
                            onchange="CXP_recargar()">
                        <option value="">Todos</option>
                        <option value="COMPRA">Solo Facturas</option>
                        <option value="LIQUIDACION">Solo Liquidaciones</option>
                        <option value="IMPORTACION">Solo Importaciones</option>
                    </select>
                </div>

                <!-- Desde cuándo cuenta como vencido: decide la mora, Vencidas / Al día y la vista Por antigüedad -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vencimiento') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"
                           title="Fecha desde la que un documento cuenta como vencido">Vencimiento según <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxp-vencimiento', 'vencimiento') ?></label>
                    <select id="cxp-vencimiento" name="vencimiento" class="form-select form-select-sm shadow-none border" style="width:150px;"
                            onchange="CXP_recargar()">
                        <option value="DOCUMENTO" selected title="Plazo de las formas de pago registradas en cada documento">Plazo del documento</option>
                        <option value="PROVEEDOR" title="Plazo configurado en la ficha del proveedor, contado desde la emisión">Plazo del proveedor</option>
                        <option value="EMISION" title="Sin crédito: vence el mismo día de emisión">Fecha de emisión</option>
                    </select>
                </div>

                <?php if (!empty($puedeConsolidar)): ?>
                <!-- Alcance: solo la MATRIZ del grupo RUC puede consolidar (fase 1: solo lectura de las hermanas) -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'alcance') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Establecimientos <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxp-alcance', 'alcance') ?></label>
                    <select id="cxp-alcance" name="alcance" class="form-select form-select-sm shadow-none border" style="width:180px;"
                            onchange="CXP_recargar()"
                            title="Consolidado por RUC: <?php echo htmlspecialchars(implode(' · ', $establecimientos ?? [])); ?>">
                        <option value="ESTABLECIMIENTO" selected>Solo este (matriz)</option>
                        <option value="CONSOLIDADO">Consolidado (<?php echo count($establecimientos ?? []); ?> establec.)</option>
                    </select>
                </div>
                <?php endif; ?>

                <!-- Fecha Desde -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'fecha_desde') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Desde</label>
                    <input type="date" id="cxp-fecha-desde" name="fecha_desde" onchange="CXP_filtroCambiado()"
                           class="form-control form-control-sm shadow-none border" style="width:115px;">
                </div>

                <!-- Fecha Hasta -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'fecha_hasta') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Hasta</label>
                    <input type="date" id="cxp-fecha-hasta" name="fecha_hasta" onchange="CXP_filtroCambiado()"
                           class="form-control form-control-sm shadow-none border" style="width:115px;"
                           value="<?php echo date('Y-m-d'); ?>">
                </div>

                <!-- Proveedor (los botones Limpiar/Mostrar están en el pie de la tarjeta) -->
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <!-- Buscador proveedor -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'proveedor') ?> class="position-relative" style="width:440px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Proveedor</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="cxp-search-proveedor" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Buscar proveedor..." autocomplete="off">
                        </div>
                        <div id="cxp-chips-proveedor" class="d-flex flex-wrap gap-1 mt-1"></div>
                        <div id="cxp-dropdown-proveedores" class="list-group shadow position-absolute d-none"
                             style="z-index:1050;width:100%;max-height:220px;overflow-y:auto;margin-top:2px;"></div>
                    </div>
                </div>

                <!-- Orden de la tabla: lo fijan las cabeceras (clic) y viaja en las consultas
                     y en las exportaciones, para que el Excel y el PDF salgan con el mismo
                     orden que se ve en pantalla. Vacío = el orden por defecto (proveedor A-Z). -->
                <input type="hidden" name="orden_col" id="cxp-orden-col" value="<?= htmlspecialchars($ordenCol ?? '') ?>">
                <input type="hidden" name="orden_dir" id="cxp-orden-dir" value="<?= htmlspecialchars($ordenDir ?? 'ASC') ?>">
            </form>
        </div>
        <!-- Pie: resumen a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats" id="cxp-stats-row">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-receipt bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="cxp-stat-docs">0</div>
                        <div class="cmg-control-card__stat-label">Documentos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-credit-card bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger">$<span id="cxp-stat-saldo">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Por Pagar</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-exclamation-triangle bg-warning bg-opacity-10 text-warning"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger">$<span id="cxp-stat-vencido">0.00</span></div>
                        <div class="cmg-control-card__stat-label"><span id="cxp-stat-dvencidos">0</span> vencidos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-check-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success">$<span id="cxp-stat-aldia">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Al Día</div>
                    </div>
                </div>
                <!-- Solo en la vista consolidada por RUC -->
                <div class="cmg-control-card__stat" id="cxp-stat-estab-wrap" hidden>
                    <i class="bi bi-diagram-3 bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-info" id="cxp-stat-estab">0</div>
                        <div class="cmg-control-card__stat-label">Establecimientos</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="CXP_limpiarFiltros()">
                    <i class="bi bi-eraser me-1"></i>Limpiar filtros
                </button>
                <button type="submit" form="form-filtros-cxp" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-search me-1"></i>Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Tabla Principal ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <!-- Izquierda: exportación -->
                <div class="d-flex align-items-center gap-2">
                    <!-- Detallado: marca todos los documentos; sus proveedores pasan con «Ver solo seleccionados». -->
                    <div class="form-check mb-0 me-1" id="cxp-chk-all-wrap">
                        <input class="form-check-input" type="checkbox" id="cxp-chk-all" onchange="CXP_marcarTodosDocs(this.checked)">
                        <label class="form-check-label small text-muted" for="cxp-chk-all">Todos</label>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-danger" onclick="CXP_exportarPDF()" title="Exportar PDF">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn btn-outline-success" onclick="CXP_exportarExcel()" title="Exportar Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                        </button>
                    </div>
                    <?php if (!empty($puedeComprobarContabilidad)): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="CXP_comprobarContabilidad()"
                            title="Comprobar con Contabilidad: compara el saldo por pagar con el de las cuentas por pagar">
                        <i class="bi bi-journal-check"></i><span class="d-none d-md-inline"> Comprobar con Contabilidad</span>
                    </button>
                    <?php endif; ?>
                    <div class="btn-group btn-group-sm ms-1" role="group" aria-label="Vista de tabla">
                        <button type="button" id="cxp-btn-detalle" class="btn btn-primary" onclick="CXP_setVista('detalle')" title="Ver todos los documentos en lista">
                            <i class="bi bi-list-ul"></i> Detallado
                        </button>
                        <button type="button" id="cxp-btn-agrupado" class="btn btn-outline-primary" onclick="CXP_setVista('agrupado')" title="Agrupar documentos por proveedor">
                            <i class="bi bi-people"></i> Por proveedor
                        </button>
                        <button type="button" id="cxp-btn-antiguedad" class="btn btn-outline-primary" onclick="CXP_setVista('antiguedad')" title="Saldo de cada proveedor repartido en columnas según los días vencidos">
                            <i class="bi bi-hourglass-split"></i> Por antigüedad
                        </button>
                    </div>
                    <!-- Columnas de la vista Por antigüedad (días vencidos); solo visible en esa vista -->
                    <span id="cxp-tramos-wrap" class="align-items-center" style="display:none;">
                    <select id="cxp-tramos" class="form-select form-select-sm shadow-none border ms-1" style="width:170px;"
                            title="Columnas de días vencidos" onchange="CXP_renderTabla(CXP_filtradoLocal)">
                        <option value="30,60,90" selected>30 · 60 · 90 días</option>
                        <option value="15,30,60,90">15 · 30 · 60 · 90 días</option>
                        <option value="30,60,90,120">30 · 60 · 90 · 120 días</option>
                        <option value="15,30,45,60,90">15 · 30 · 45 · 60 · 90 días</option>
                        <option value="30,60,90,180,360">30 · 60 · 90 · 180 · 360 días</option>
                    </select>
                    <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxp-tramos', 'tramos') ?>
                    </span>
                    <!-- Proveedores marcados (Por proveedor) o de los documentos marcados (Detallado) → se pasan al filtro
                         Proveedor y se vuelve a consultar, así el PDF y el Excel salen solo con ellos.
                         Solo visible con al menos uno marcado (CXP_actualizarSelProveedores). -->
                    <span id="cxp-sel-proveedores-wrap" class="align-items-center gap-1 ms-1" style="display:none;">
                        <button type="button" class="btn btn-sm btn-primary" onclick="CXP_verSoloSeleccionados()"
                                title="Deja en el filtro Proveedor solo los proveedores marcados (o los de los documentos marcados) y vuelve a consultar: el PDF y el Excel salen con ellos">
                            <i class="bi bi-funnel"></i> Ver solo seleccionados (<span id="cxp-sel-proveedores-n">0</span>)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="CXP_quitarMarcas()" title="Quitar las marcas">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </span>
                </div>

                <!-- Derecha: contador + buscador -->
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border fw-normal" id="cxp-count-label">0 registros</span>
                    <input type="search" class="form-control form-control-sm shadow-none border" style="width:210px;"
                           id="cxp-buscador" placeholder="&#xF52A; Filtrar tabla…" oninput="CXP_filtrarTabla(this.value)">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="cxp-scroll w-100">
                <table class="table table-hover table-sm mb-0 align-middle" id="tabla-cxp"
                       style="table-layout:fixed; min-width:1075px;">
                    <!-- Columnas de la vista Detallado. La vista "Por proveedor" reemplaza
                         colgroup y thead desde el JS (CXP_renderCabecera), porque dentro de
                         cada proveedor el detalle que se necesita es otro. -->
                    <colgroup id="cxp-colgroup">
                        <col style="width:195px;"><!-- Documento (casilla+badge+nro) -->
                        <col style="width:120px;"><!-- Origen -->
                        <col>                    <!-- Proveedor (flex) -->
                        <col style="width:110px;"><!-- F.Emisión -->
                        <col style="width:134px;"><!-- F.Vencimiento -->
                        <col style="width:98px;"><!-- Total -->
                        <col style="width:96px;"><!-- Pagado -->
                        <col style="width:96px;"><!-- NC/Ret. -->
                        <col style="width:102px;"><!-- Saldo -->
                        <col style="width:128px;"><!-- Estado -->
                        <col style="width:80px;"><!-- Acciones -->
                    </colgroup>
                    <!-- Cabeceras ordenables: `data-sort` debe existir en la lista blanca de
                         CuentasPorPagarRepository::ordenColumnas() y en CXP_ORDEN (el JS del
                         módulo); si no, el clic cae al orden por defecto. -->
                    <thead class="table-light" id="cxp-thead">
                        <tr>
                            <th class="ps-2 sortable-header" data-sort="numero_documento" role="button" title="Ordenar por documento">Documento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="tipo_fuente" role="button" title="Ordenar por origen">Origen <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" data-sort="proveedor_nombre" role="button" title="Ordenar por proveedor">Proveedor <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="fecha_emision" role="button" title="Ordenar por fecha de emisión">F.Emisión <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="fecha_vencimiento" role="button" title="Ordenar por fecha de vencimiento">F.Vencimiento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" data-sort="total" role="button" title="Ordenar por total">Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" data-sort="total_pagado" role="button" title="Ordenar por pagado">Pagado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" data-sort="nc_ret" role="button" title="Ordenar por Notas de Crédito / Retenciones">NC/Ret. <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end pe-2 fw-bold sortable-header" data-sort="saldo" role="button" title="Ordenar por saldo">Saldo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="dias_vencido" role="button" title="Ordenar por días vencidos">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="cxp-tbody">
                        <tr><td colspan="11" class="text-center py-5 text-muted">
                            <i class="bi bi-credit-card fs-3 d-block mb-2 text-primary opacity-50"></i>
                            Cargando cuentas por pagar…
                        </td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Registrar Pago
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalPago" tabindex="-1" aria-labelledby="modalPagoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:500px;">
        <div class="modal-content border-0 shadow-lg">

            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold" id="modalPagoLabel">
                    <i class="bi bi-cash-stack me-2"></i>Registrar Pago
                </h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-3">
                <input type="hidden" id="pago-id-doc">
                <input type="hidden" id="pago-tipo-fuente">
                <!-- Consolidado (fase 2): el pago de un documento de otra sucursal se registra en ESA empresa -->
                <div class="alert alert-info py-1 px-2 mb-2" id="pago-aviso-establecimiento" style="font-size:.75rem;" hidden></div>

                <!-- Info del documento -->
                <div class="p-2 border rounded-3 bg-light mb-3">
                    <div class="row g-1">
                        <div class="col-6">
                            <div class="text-muted" style="font-size:.7rem;">Documento</div>
                            <div class="fw-bold" id="pago-nro-doc"></div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted" style="font-size:.7rem;">Proveedor</div>
                            <div class="fw-semibold text-truncate" id="pago-proveedor" style="font-size:.85rem;"></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Total Doc.</div>
                            <div class="fw-semibold">$<span id="pago-total-doc">0.00</span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Ya Pagado</div>
                            <div class="fw-semibold text-success">$<span id="pago-ya-pagado">0.00</span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Retención</div>
                            <div class="fw-semibold text-warning">$<span id="pago-retenido">0.00</span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;" id="pago-nc-nd-label">NC/ND</div>
                            <div class="fw-semibold text-info">$<span id="pago-nc-nd">0.00</span></div>
                        </div>
                        <div class="col-12 mt-1 text-end border-top pt-1">
                            <span class="text-muted" style="font-size:.7rem;">Saldo Pendiente: </span>
                            <span class="fw-bold text-danger fs-5" id="pago-saldo-pend">0.00</span>
                        </div>
                    </div>
                </div>

                <!-- Alerta: documento completamente pagado -->
                <div class="alert alert-success text-center py-3 d-none mb-2" id="pago-alert-pagada">
                    <i class="bi bi-check-circle-fill fs-4 d-block mb-1 text-success"></i>
                    <span class="fw-bold text-success">¡Documento Completamente Pagado!</span>
                </div>

                <!-- Formulario -->
                <div id="pago-form-body">
                    <div class="row g-2">

                        <div class="col-7">
                            <label class="form-label small fw-bold mb-1">Serie <span class="text-danger">*</span></label>
                            <select id="pago-punto-emision" class="form-select form-select-sm shadow-none"
                                    onchange="CXP_cargarSecuencial(this.value)">
                                <option value="">— Seleccione —</option>
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label small fw-bold mb-1">Nº Egreso</label>
                            <input type="text" id="pago-secuencial" readonly
                                   class="form-control form-control-sm shadow-none bg-light text-center fw-bold font-monospace"
                                   placeholder="—" style="font-size:.8rem;">
                        </div>

                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Fecha Emisión <span class="text-danger">*</span></label>
                            <input type="date" id="pago-fecha" class="form-control form-control-sm shadow-none"
                                   value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Concepto de Egreso</label>
                            <select id="pago-concepto" class="form-select form-select-sm shadow-none">
                                <option value="">— Sin concepto —</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1 text-danger">Monto a Pagar ($) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text fw-bold text-danger border-danger border-opacity-50">$</span>
                                <input type="number" id="pago-monto"
                                       class="form-control shadow-none fw-bold text-danger border-danger border-opacity-50"
                                       step="0.01" min="0.01" placeholder="0.00">
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1">Forma de Pago <span class="text-danger">*</span></label>
                            <select id="pago-forma" class="form-select form-select-sm shadow-none"
                                    onchange="CXP_toggleBancoDatos(this.value)">
                                <option value="">— Seleccione —</option>
                            </select>
                        </div>

                        <!-- Campos bancarios condicionales -->
                        <div class="col-12 d-none" id="pago-div-banco">
                            <div class="border border-warning border-opacity-25 rounded-2 p-2 bg-warning bg-opacity-10 row g-2">
                                <div class="col-6">
                                    <label class="form-label small fw-bold mb-1">Op. Bancaria</label>
                                    <select id="pago-tipo-op" class="form-select form-select-sm shadow-none"
                                            onchange="CXP_toggleTipoOp(this.value)">
                                        <option value="TRANSFERENCIA">Transferencia</option>
                                        <option value="DEPOSITO">Depósito</option>
                                        <option value="DEBITO">Débito</option>
                                        <option value="CHEQUE">Cheque</option>
                                    </select>
                                </div>
                                <div class="col-6" id="pago-div-num-op">
                                    <label class="form-label small fw-bold mb-1" id="pago-lbl-num-op">Nº Referencia</label>
                                    <input type="text" id="pago-num-op" class="form-control form-control-sm shadow-none"
                                           placeholder="Nº transf / doc" maxlength="100">
                                </div>
                                <div class="col-6 d-none" id="pago-div-fecha-cobro">
                                    <label class="form-label small fw-bold mb-1">Fecha Cobro</label>
                                    <input type="date" id="pago-fecha-cobro" class="form-control form-control-sm shadow-none" max="<?php echo date('Y-m-d', strtotime('+1 year')); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1">Observaciones</label>
                            <input type="text" id="pago-observaciones" class="form-control form-control-sm shadow-none"
                                   placeholder="Opcional..." maxlength="255">
                        </div>

                        <div class="col-12">
                            <div id="pago-msg-error" class="alert alert-danger py-1 px-2 small d-none mb-0"></div>
                        </div>

                    </div>
                </div>

            </div><!-- /modal-body -->

            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-4" id="btn-guardar-pago"
                        onclick="CXP_guardarPago()">
                    <i class="bi bi-check-lg me-1"></i>Registrar Pago y Generar Egreso
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Historial de Pagos
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalHistorialPagos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-secondary text-white py-2 px-3">
                <div>
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-clock-history me-2"></i>Historial de Pagos</h6>
                    <small class="opacity-75" id="historial-pago-subtitulo"></small>
                </div>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size:.82rem;">
                        <thead class="table-light border-bottom" style="font-size:.75rem;">
                            <tr>
                                <th class="ps-3">Fecha</th>
                                <th>Nº Egreso</th>
                                <th>Forma de Pago</th>
                                <th>Registrado por</th>
                                <th class="text-end">Monto</th>
                                <th>Observaciones</th>
                            </tr>
                        </thead>
                        <tbody id="historial-pagos-tbody">
                            <tr><td colspan="6" class="text-center py-4 text-muted">
                                <div class="spinner-border spinner-border-sm me-2"></div>Cargando…
                            </td></tr>
                        </tbody>
                        <tfoot>
                            <tr class="table-light fw-bold border-top">
                                <td colspan="4" class="text-end pe-2 text-muted ps-3">Total abonado:</td>
                                <td class="text-end text-success fw-bold">$<span id="historial-pagos-total">0.00</span></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Detalle de ajustes (NC / ND / Retenciones)
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalAjustes" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:400px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-secondary text-white py-2 px-3">
                <h6 class="modal-title fw-bold"><i class="bi bi-info-circle me-2"></i>Detalle de Ajustes</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" id="ajustes-body"></div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php // Panel lateral con el detalle del documento (clic sobre una fila)
require_once MVC_APP . '/views/partials/offcanvas_doc_preview.php'; ?>
<?php if (!empty($puedeComprobarContabilidad)) {
    require MVC_APP . '/views/partials/comprobacion_contable_modal.php';
} ?>

<script>
    const RUTA_MODULO_CXP = "<?php echo $rutaModulo; ?>";
    // Columnas de la vista Detallado según la personalización de la empresa (ColumnasReporte):
    // todas las del catálogo, con `visible` y `defecto`.
    window.CXP_COLUMNAS = <?= json_encode($columnasDetalle ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<!-- Cédula y RUC del mismo tercero (cédula + '001') se tratan como uno solo -->
<script src="<?php echo BASE_URL; ?>/js/components/identificacion_tercero.js?v=<?= asset_ver('/js/components/identificacion_tercero.js') ?>"></script>
<!-- Ordenamiento de la tabla por las cabeceras (mismas reglas que App\Helpers\OrdenFilas) -->
<script src="<?php echo BASE_URL; ?>/js/components/orden_tabla.js?v=<?= asset_ver('/js/components/orden_tabla.js') ?>"></script>
<?php // Ventana «Personalizar reporte» (vacía si el usuario no es administrador)
echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>
<script src="<?php echo BASE_URL; ?>/js/modulos/cuentas_por_pagar.js?v=<?= asset_ver('/js/modulos/cuentas_por_pagar.js') ?>"></script>
