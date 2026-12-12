<?php $idModulo = basename($rutaModulo); ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .cxc-scroll  { overflow-x:auto; }
    .cxc-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    /* Cabeceras ordenables: el ancho de cada columna ya contempla el ícono de la flecha */
    .cxc-scroll thead th.sortable-header { cursor:pointer; user-select:none; overflow:hidden; }
    .cxc-scroll thead th.sortable-header:hover { background:#eef2f5; }
    .badge-vencida  { background:rgba(220,53,69,.12);  color:#dc3545; border:1px solid rgba(220,53,69,.25); }
    .badge-vigente  { background:rgba(25,135,84,.12);  color:#198754; border:1px solid rgba(25,135,84,.25); }
    .badge-proxima  { background:rgba(255,193,7,.15);  color:#856404; border:1px solid rgba(255,193,7,.35); }
    .badge-pagada   { background:rgba(108,117,125,.12);color:#6c757d; border:1px solid rgba(108,117,125,.25); }
    .badge-afavor   { background:rgba(13,110,253,.12); color:#0d6efd; border:1px solid rgba(13,110,253,.25); }
    /* Vista "Por cliente": arranca plegada (una línea por cliente con sus totales y su
       saldo) y, al desplegar, se lee como el mayor de una cuenta: los documentos del
       cliente y, al final del listado, el TOTAL GENERAL. */
    .cxc-mayor-grp   > td { background:#eafaf1; border-top:1px solid rgba(25,135,84,.45); }
    .cxc-mayor-total > td { background:#dfe3e8; font-weight:800; border-top:2px solid #343a40; }
    .cxc-mayor-gap   > td { height:10px; padding:0; border:0; background:transparent; }
    /* Las filas de sección no son documentos: el hover de Bootstrap las apagaría. */
    .table-hover > tbody > tr.cxc-mayor-grp:hover > td,
    .table-hover > tbody > tr.cxc-mayor-total:hover > td,
    .table-hover > tbody > tr.cxc-mayor-gap:hover > td { --bs-table-accent-bg:transparent; }
    /* Evita que el contenedor de chips (vacío hasta que se elige un cliente) desalinee la fila de filtros */
    #cxc-chips-cliente:empty,
    #cxc-chips-producto:empty { margin-top:0; }
    /* Altura idéntica y explícita para todos los controles de filtros (selects, inputs, buscador y botones),
       para que queden alineados sin depender de que cada variante -sm de Bootstrap renderice igual. */
    #form-filtros-cxc .form-select,
    #form-filtros-cxc .form-control,
    #form-filtros-cxc .input-group-text,
    #form-filtros-cxc .btn { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-cuentas_por_cobrar .cxc-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?php echo $idModulo; ?>">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-2 text-success"></i>Cuentas por Cobrar</h5>
            <?php // Botón «Personalizar» (columnas, filtros y orientación del PDF): cada usuario para sí; niveles 2 y 3 también para la empresa. ?>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-cxc" onsubmit="event.preventDefault(); CXC_cargar();" class="d-flex flex-wrap align-items-start gap-2">

                <!-- Tipo de documento -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_doc') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Documento <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-tipo-doc', 'tipo_doc') ?></label>
                    <select id="cxc-tipo-doc" name="tipo_doc" class="form-select form-select-sm shadow-none border" style="width:128px;"
                            onchange="CXC_recargar()">
                        <option value="TODOS" selected>Todos</option>
                        <option value="FACTURA">Facturas de venta</option>
                        <option value="RECIBO">Recibos de venta</option>
                        <option value="SALDO_INICIAL">Saldos iniciales</option>
                    </select>
                </div>

                <!-- Estado CxC -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'estado') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Estado <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-estado', 'estado') ?></label>
                    <select id="cxc-estado" name="estado" class="form-select form-select-sm shadow-none border" style="width:120px;"
                            onchange="CXC_recargar()">
                        <option value="PENDIENTES" selected>Saldo Pendiente</option>
                        <option value="VENCIDAS">Vencidas</option>
                        <option value="AL_DIA">Al Día</option>
                        <option value="PAGADAS">Pagadas</option>
                        <option value="A_FAVOR">Saldo a favor</option>
                        <option value="TODOS">Todos</option>
                    </select>
                </div>

                <!-- Desde cuándo cuenta como vencido: decide la mora, Vencidas / Al día y la vista Por antigüedad -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vencimiento') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"
                           title="Fecha desde la que un documento cuenta como vencido">Vencimiento según <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-vencimiento', 'vencimiento') ?></label>
                    <select id="cxc-vencimiento" name="vencimiento" class="form-select form-select-sm shadow-none border" style="width:150px;"
                            onchange="CXC_recargar()">
                        <option value="DOCUMENTO" selected title="Días de crédito guardados en cada factura o recibo">Crédito del documento</option>
                        <option value="CLIENTE" title="Plazo configurado en la ficha del cliente, contado desde la emisión">Plazo del cliente</option>
                        <option value="EMISION" title="Sin crédito: vence el mismo día de emisión">Fecha de emisión</option>
                    </select>
                </div>

                <!-- Vendedor (asignado en la factura / recibo; los saldos iniciales no tienen vendedor) -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vendedor') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Vendedor <?php if (empty($vendedorFijo)): ?><?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-vendedor', 'id_vendedor') ?><?php endif; ?></label>
                    <?php if (!empty($vendedorFijo)): ?>
                        <?php // Usuario restringido (§6): solo su propio vendedor; el servidor ignora el filtro. ?>
                        <input type="text" class="form-control form-control-sm shadow-none border bg-light" style="width:135px;" disabled
                               title="<?php echo !empty($vendedores) ? 'Solo puedes consultar los documentos de tu vendedor' : 'No tienes un vendedor vinculado: ves solo lo que registraste'; ?>"
                               value="<?php echo htmlspecialchars($vendedores[0]['nombre'] ?? 'Sin vendedor vinculado'); ?>">
                    <?php else: ?>
                        <select id="cxc-vendedor" name="id_vendedor" class="form-select form-select-sm shadow-none border" style="width:135px;"
                                onchange="CXC_recargar()">
                            <option value="" selected>Todos</option>
                            <?php foreach (($vendedores ?? []) as $v): ?>
                                <option value="<?php echo (int)$v['id']; ?>"><?php echo htmlspecialchars($v['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <?php if (!empty($puedeConsolidar)): ?>
                <!-- Alcance: solo la MATRIZ del grupo RUC puede consolidar (fase 1: solo lectura de las hermanas) -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'alcance') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Establecimientos <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-alcance', 'alcance') ?></label>
                    <select id="cxc-alcance" name="alcance" class="form-select form-select-sm shadow-none border" style="width:150px;"
                            onchange="CXC_recargar()"
                            title="Consolidado por RUC: <?php echo htmlspecialchars(implode(' · ', $establecimientos ?? [])); ?>">
                        <option value="ESTABLECIMIENTO" selected>Solo este (matriz)</option>
                        <option value="CONSOLIDADO">Consolidado (<?php echo count($establecimientos ?? []); ?>)</option>
                    </select>
                </div>
                <?php endif; ?>

                <!-- Fecha Desde -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'fecha_desde') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Desde</label>
                    <input type="date" id="cxc-fecha-desde" name="fecha_desde" onchange="CXC_filtroCambiado()"
                           class="form-control form-control-sm shadow-none border" style="width:110px;">
                </div>

                <!-- Fecha Hasta -->
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'fecha_hasta') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Hasta</label>
                    <input type="date" id="cxc-fecha-hasta" name="fecha_hasta" onchange="CXC_filtroCambiado()"
                           class="form-control form-control-sm shadow-none border" style="width:110px;"
                           value="<?php echo date('Y-m-d'); ?>">
                </div>

                <!-- Cliente + Producto + Botones: un solo ítem flexible que ocupa el resto de la fila.
                     Los dos buscadores reparten el espacio sobrante (flex) con un mínimo, y los
                     botones van pegados a la derecha; así toda la barra cabe en una sola fila. -->
                <div class="d-flex flex-wrap align-items-start gap-2" style="flex:1 1 520px;min-width:0;">
                    <!-- Buscador cliente -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cliente') ?> class="position-relative" style="flex:1 1 180px;min-width:170px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Cliente</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="cxc-search-cliente" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Buscar cliente..." autocomplete="off">
                        </div>
                        <div id="cxc-chips-cliente" class="d-flex flex-wrap gap-1 mt-1"></div>
                        <div id="cxc-dropdown-clientes" class="list-group shadow position-absolute d-none"
                             style="z-index:1050;width:100%;min-width:320px;max-height:220px;overflow-y:auto;margin-top:2px;"></div>
                    </div>

                    <!-- Producto: buscador con lista (nombre o código); filtra por las líneas de facturas y recibos.
                         Los saldos iniciales no tienen líneas y quedan fuera mientras haya un producto elegido o escrito. -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'producto') ?> class="position-relative" style="flex:1 1 180px;min-width:170px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-box-seam"></i></span>
                            <input type="text" id="cxc-search-producto" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Buscar producto..." autocomplete="off">
                        </div>
                        <div id="cxc-chips-producto" class="d-flex flex-wrap gap-1 mt-1"></div>
                        <div id="cxc-dropdown-productos" class="list-group shadow position-absolute d-none"
                             style="z-index:1050;width:100%;min-width:320px;max-height:220px;overflow-y:auto;margin-top:2px;"></div>
                    </div>
                </div>

                <!-- Orden de la tabla: lo fijan las cabeceras (clic) y viaja en las consultas
                     y en las exportaciones, para que el Excel y el PDF salgan con el mismo
                     orden que se ve en pantalla. Vacío = el orden por defecto (cliente A-Z). -->
                <input type="hidden" name="orden_col" id="cxc-orden-col" value="<?= htmlspecialchars($ordenCol ?? '') ?>">
                <input type="hidden" name="orden_dir" id="cxc-orden-dir" value="<?= htmlspecialchars($ordenDir ?? 'ASC') ?>">
            </form>
        </div>
        <!-- Pie: resumen a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros).
             «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats" id="cxc-stats-row">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-receipt bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="cxc-stat-facturas">0</div>
                        <div class="cmg-control-card__stat-label">Documentos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-wallet2 bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-primary">$<span id="cxc-stat-saldo">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Saldo Total</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-exclamation-triangle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger">$<span id="cxc-stat-vencido">0.00</span></div>
                        <div class="cmg-control-card__stat-label"><span id="cxc-stat-fvencidas">0</span> vencidos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-check-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success">$<span id="cxc-stat-aldia">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Al Día</div>
                    </div>
                </div>
                <!-- Solo en la vista consolidada por RUC -->
                <div class="cmg-control-card__stat" id="cxc-stat-estab-wrap" hidden>
                    <i class="bi bi-diagram-3 bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-info" id="cxc-stat-estab">0</div>
                        <div class="cmg-control-card__stat-label">Establecimientos</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="CXC_limpiarFiltros()" title="Limpiar filtros">
                    <i class="bi bi-eraser me-1"></i>Limpiar
                </button>
                <button type="submit" form="form-filtros-cxc" class="btn btn-success btn-sm px-2 shadow-sm" title="Mostrar">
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
                <div class="d-flex align-items-center gap-2">
                    <div class="form-check mb-0 me-1">
                        <input class="form-check-input" type="checkbox" id="cxc-chk-all" onchange="CXC_seleccionarTodos(this.checked)">
                        <label class="form-check-label small text-muted" for="cxc-chk-all">Todos</label>
                    </div>
                    <!-- En el celular estos botones quedan solo con el ícono (el texto se ve desde md) -->
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-danger" onclick="CXC_exportarPDF()" title="Exportar a PDF">
                            <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                        </button>
                        <button type="button" class="btn btn-outline-success" onclick="CXC_exportarExcel()" title="Exportar a Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                        </button>
                        <button type="button" class="btn btn-outline-primary" onclick="CXC_envioMasivoEmail()" title="Envío masivo por email: un correo por cliente con el resumen de sus documentos seleccionados">
                            <i class="bi bi-envelope"></i><span class="d-none d-md-inline"> Envío Masivo Email</span>
                        </button>
                    </div>
                    <?php if (!empty($puedeComprobarContabilidad)): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="CXC_comprobarContabilidad()"
                            title="Comprobar con Contabilidad: compara el saldo de la cartera con el de las cuentas por cobrar">
                        <i class="bi bi-journal-check"></i><span class="d-none d-md-inline"> Comprobar con Contabilidad</span>
                    </button>
                    <?php endif; ?>
                    <div class="btn-group btn-group-sm ms-1" role="group" aria-label="Vista de tabla">
                        <button type="button" id="cxc-btn-detalle" class="btn btn-success" onclick="CXC_setVista('detalle')" title="Ver todas las facturas en lista">
                            <i class="bi bi-list-ul"></i> Detallado
                        </button>
                        <button type="button" id="cxc-btn-agrupado" class="btn btn-outline-success" onclick="CXC_setVista('agrupado')" title="Agrupar facturas por cliente">
                            <i class="bi bi-people"></i> Por cliente
                        </button>
                        <button type="button" id="cxc-btn-producto" class="btn btn-outline-success" onclick="CXC_setVista('producto')" title="Agrupar la cartera por producto: qué documentos pendientes contienen cada producto">
                            <i class="bi bi-box-seam"></i> Por producto
                        </button>
                        <button type="button" id="cxc-btn-antiguedad" class="btn btn-outline-success" onclick="CXC_setVista('antiguedad')" title="Saldo de cada cliente repartido en columnas según los días vencidos">
                            <i class="bi bi-hourglass-split"></i> Por antigüedad
                        </button>
                    </div>
                    <!-- Columnas de la vista Por antigüedad (días vencidos); solo visible en esa vista -->
                    <span id="cxc-tramos-wrap" class="align-items-center" style="display:none;">
                    <select id="cxc-tramos" class="form-select form-select-sm shadow-none border ms-1" style="width:170px;"
                            title="Columnas de días vencidos" onchange="CXC_renderTabla(CXC_filtradoLocal)">
                        <option value="30,60,90" selected>30 · 60 · 90 días</option>
                        <option value="15,30,60,90">15 · 30 · 60 · 90 días</option>
                        <option value="30,60,90,120">30 · 60 · 90 · 120 días</option>
                        <option value="15,30,45,60,90">15 · 30 · 45 · 60 · 90 días</option>
                        <option value="30,60,90,180,360">30 · 60 · 90 · 180 · 360 días</option>
                    </select>
                    <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'cxc-tramos', 'tramos') ?>
                    </span>
                    <!-- Clientes marcados (Por cliente) o de los documentos marcados (Detallado / Por producto) → se pasan al filtro Cliente
                         y se vuelve a consultar, así el PDF y el Excel salen solo con ellos.
                         Solo visible con al menos un cliente marcado (CXC_actualizarSelClientes). -->
                    <span id="cxc-sel-clientes-wrap" class="align-items-center gap-1 ms-1" style="display:none;">
                        <button type="button" class="btn btn-sm btn-success" onclick="CXC_verSoloSeleccionados()"
                                title="Deja en el filtro Cliente solo los clientes marcados (o los de los documentos marcados) y vuelve a consultar: el PDF y el Excel salen con ellos">
                            <i class="bi bi-funnel"></i> Ver solo seleccionados (<span id="cxc-sel-clientes-n">0</span>)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="CXC_quitarMarcas()" title="Quitar las marcas">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <small class="text-muted fw-medium" id="cxc-count-label"></small>
                    <input type="search" class="form-control form-control-sm shadow-none border" style="width:200px;"
                           id="cxc-buscador" placeholder="Filtrar tabla..." oninput="CXC_filtrarTabla(this.value)">
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="cxc-scroll w-100">
                <table class="table table-hover table-sm mb-0 align-middle" id="tabla-cxc" style="table-layout:fixed;min-width:1340px;">
                    <!-- Columnas de la vista Detallado / Por producto. La vista "Por cliente"
                         reemplaza colgroup y thead desde el JS (CXC_renderCabecera), porque
                         dentro de cada cliente el detalle que se necesita es otro. -->
                    <colgroup id="cxc-colgroup">
                        <col style="width:36px;">
                        <col style="width:170px;"><!-- Documento -->
                        <col style="width:120px;"><!-- Origen -->
                        <col><!-- Cliente -->
                        <col style="width:110px;"><!-- F.Emisión -->
                        <col style="width:126px;"><!-- F.Vencimiento -->
                        <col style="width:95px;"><!-- Total -->
                        <col style="width:100px;"><!-- Cobrado -->
                        <col style="width:95px;"><!-- Saldo -->
                        <col style="width:125px;"><!-- Estado -->
                        <col style="width:190px;"><!-- Acciones: PDF, cobro, historial, correo, WhatsApp -->
                    </colgroup>
                    <!-- Cabeceras ordenables: `data-sort` debe existir en la lista blanca de
                         CuentasPorCobrarRepository::ordenColumnas() y en CXC_ORDEN (el JS del
                         módulo); si no, el clic cae al orden por defecto. -->
                    <thead class="table-light" id="cxc-thead">
                        <tr>
                            <th class="text-center p-1"></th>
                            <th class="ps-2 sortable-header" data-sort="numero_factura" role="button" title="Ordenar por documento">Documento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="origen" role="button" title="Ordenar por origen">Origen <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" data-sort="cliente_nombre" role="button" title="Ordenar por cliente">Cliente <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" data-sort="fecha_emision" role="button" title="Ordenar por fecha de emisión">F.Emisión <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="sortable-header" data-sort="fecha_vencimiento" role="button" title="Ordenar por fecha de vencimiento">F.Vencimiento <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" data-sort="total" role="button" title="Ordenar por total">Total <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end sortable-header" data-sort="cobrado" role="button" title="Ordenar por cobrado">Cobrado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-end pe-3 sortable-header" data-sort="saldo" role="button" title="Ordenar por saldo">Saldo <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center sortable-header" data-sort="dias_vencido" role="button" title="Ordenar por días vencidos">Estado <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="cxc-tbody">
                        <tr><td colspan="11" class="text-center py-5 text-muted">
                            <i class="bi bi-wallet2 fs-3 d-block mb-2 text-success opacity-50"></i>
                            Cargando cuentas por cobrar…
                        </td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Registrar Cobro
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalCobro" tabindex="-1" aria-labelledby="modalCobroLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success text-white py-2 px-3">
                <h6 class="modal-title fw-bold" id="modalCobroLabel"><i class="bi bi-cash-coin me-2"></i>Registrar Cobro</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="cobro-id-venta">
                <!-- Consolidado (fase 2): el cobro de un documento de otra sucursal se registra en ESA empresa -->
                <div class="alert alert-info py-1 px-2 mb-2" id="cobro-aviso-establecimiento" style="font-size:.75rem;" hidden></div>
                <div class="p-2 border rounded-3 bg-light mb-3" id="cobro-info-factura">
                    <div class="row g-1">
                        <div class="col-6">
                            <div class="text-muted" style="font-size:.7rem;" id="cobro-doc-label">Documento</div>
                            <div class="fw-bold" id="cobro-nro-factura"></div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted" style="font-size:.7rem;">Cliente</div>
                            <div class="fw-bold" id="cobro-cliente"></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Total Documento</div>
                            <div class="fw-semibold">$<span id="cobro-total-fact"></span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Ya Cobrado</div>
                            <div class="fw-semibold text-success">$<span id="cobro-ya-cobrado"></span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Retención</div>
                            <div class="fw-semibold text-warning">$<span id="cobro-retenido"></span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Nota Crédito</div>
                            <div class="fw-semibold text-info">$<span id="cobro-nc"></span></div>
                        </div>
                        <div class="col-3 mt-1">
                            <div class="text-muted" style="font-size:.7rem;">Nota Débito</div>
                            <div class="fw-semibold text-dark">$<span id="cobro-nd"></span></div>
                        </div>
                        <div class="col-12 mt-1 text-end border-top pt-1">
                            <span class="text-muted" style="font-size:.7rem;">Saldo Pendiente: </span>
                            <span class="fw-bold text-danger fs-5" id="cobro-saldo-pend"></span>
                        </div>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-7">
                        <label class="form-label small fw-bold mb-1">Serie <span class="text-danger">*</span></label>
                        <select id="cobro-punto-emision" class="form-select form-select-sm shadow-none"
                                onchange="CXC_cargarSecuencial(this.value)">
                            <option value="">— Seleccione —</option>
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-bold mb-1">Nº Secuencial</label>
                        <input type="text" id="cobro-secuencial" readonly
                               class="form-control form-control-sm shadow-none bg-light text-center fw-bold font-monospace"
                               placeholder="—" style="font-size:0.8rem;">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold mb-1">Fecha de Cobro <span class="text-danger">*</span></label>
                        <input type="date" id="cobro-fecha" class="form-control form-control-sm shadow-none"
                               value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold mb-1">Concepto <span class="text-danger">*</span></label>
                        <select id="cobro-concepto"
                                class="form-select form-select-sm shadow-none bg-light"
                                style="pointer-events:none;cursor:default;" tabindex="-1"
                                title="El concepto se define automáticamente para cobros de factura de venta.">
                            <option value="">Cargando…</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1 text-danger">Monto a Cobrar ($) <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text fw-bold text-danger border-danger border-opacity-50">$</span>
                            <input type="number" id="cobro-monto" class="form-control shadow-none fw-bold text-danger border-danger border-opacity-50"
                                   step="0.01" min="0.01" placeholder="0.00">
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Forma de Cobro <span class="text-danger">*</span></label>
                        <select id="cobro-forma" class="form-select form-select-sm shadow-none"
                                onchange="CXC_toggleBancoDatos(this.value)">
                            <option value="">Cargando…</option>
                        </select>
                    </div>
                    <!-- Campos bancarios condicionales (visibles cuando tipo = BANCO) -->
                    <div class="col-12 d-none" id="cobro-div-banco">
                        <div class="border border-warning border-opacity-25 rounded-2 p-2 bg-warning bg-opacity-10 row g-2">
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-1">Op. Bancaria</label>
                                <select id="cobro-tipo-op" class="form-select form-select-sm shadow-none">
                                    <option value="TRANSFERENCIA">Transferencia</option>
                                    <option value="DEPOSITO">Depósito</option>
                                    <option value="DEBITO">Débito</option>
                                    <option value="CHEQUE">Cheque</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-1">Nº Referencia / Cheque</label>
                                <input type="text" id="cobro-num-op" class="form-control form-control-sm shadow-none"
                                       placeholder="Nº transf / cheque" maxlength="100">
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Observaciones</label>
                        <input type="text" id="cobro-observaciones" class="form-control form-control-sm shadow-none"
                               placeholder="Opcional..." maxlength="255">
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success btn-sm px-4" id="btn-guardar-cobro" onclick="CXC_guardarCobro()">
                    <i class="bi bi-check-lg me-1"></i>Registrar Cobro
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Historial de Cobros
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalHistorial" tabindex="-1" aria-labelledby="modalHistorialLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold" id="modalHistorialLabel"><i class="bi bi-clock-history me-2"></i>Historial de Cobros</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <p class="text-muted small mb-2" id="historial-subtitulo"></p>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tipo</th>
                                <th>Fecha</th>
                                <th>Documento</th>
                                <th>Detalle</th>
                                <th>Usuario</th>
                                <th class="text-end">Monto</th>
                                <th>Observaciones</th>
                            </tr>
                        </thead>
                        <tbody id="historial-tbody">
                            <tr><td colspan="7" class="text-center text-muted">Cargando…</td></tr>
                        </tbody>
                        <tfoot>
                            <!-- Los cargos (notas de débito) solo se muestran si existen: el JS
                                 quita el atributo hidden cuando el documento tiene alguna. -->
                            <tr id="historial-fila-cargos" hidden>
                                <td colspan="5" class="text-end small text-muted">Cargos (notas de débito):</td>
                                <td class="text-end text-dark">$<span id="historial-cargos"></span></td>
                                <td></td>
                            </tr>
                            <tr class="fw-bold">
                                <td colspan="5" class="text-end small">Total abonado:</td>
                                <td class="text-end text-success">$<span id="historial-total"></span></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="text-muted mb-0 mt-2" style="font-size:.72rem;">
                    Se listan todos los movimientos que afectan el saldo: cobros, retenciones,
                    notas de crédito (abonan) y notas de débito (cargan).
                </p>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Enviar Email
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalEmail" tabindex="-1" aria-labelledby="modalEmailLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-2 px-3" style="background:#0d6efd;">
                <h6 class="modal-title fw-bold text-white" id="modalEmailLabel"><i class="bi bi-envelope me-2"></i>Enviar Recordatorio por Email</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="email-id-venta">
                <p class="text-muted small mb-2" id="email-subtitulo"></p>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Correo Destinatario <span class="text-danger">*</span></label>
                        <input type="email" id="email-destino" class="form-control form-control-sm shadow-none"
                               placeholder="cliente@email.com">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Asunto</label>
                        <input type="text" id="email-asunto" class="form-control form-control-sm shadow-none"
                               placeholder="Se completará automáticamente si se deja vacío">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Mensaje adicional (opcional)</label>
                        <textarea id="email-mensaje" class="form-control form-control-sm shadow-none" rows="4"
                                  placeholder="Puede agregar un mensaje personalizado que se incluirá en el correo..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-4" onclick="CXC_enviarEmail()">
                    <i class="bi bi-send me-1"></i>Enviar Correo
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Envío Masivo Email (revisión de correos por cliente)
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalEmailMasivo" tabindex="-1" aria-labelledby="modalEmailMasivoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-2 px-3" style="background:#0d6efd;">
                <h6 class="modal-title fw-bold text-white" id="modalEmailMasivoLabel">
                    <i class="bi bi-envelope-paper me-2"></i>Envío Masivo de Recordatorios
                </h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <p class="small mb-2" id="em-masivo-resumen"></p>
                <div class="table-responsive border rounded-2" style="max-height:50vh;overflow-y:auto;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light" style="position:sticky;top:0;z-index:5;">
                            <tr>
                                <th class="ps-2">Cliente</th>
                                <th class="text-center" style="width:60px;">Docs</th>
                                <th class="text-end" style="width:100px;">Saldo</th>
                                <th style="width:42%;">Correo destinatario</th>
                            </tr>
                        </thead>
                        <tbody id="em-masivo-tbody"></tbody>
                    </table>
                </div>
                <div class="form-text mt-2">
                    <i class="bi bi-info-circle me-1"></i>Revise y corrija los correos antes de enviar; puede poner
                    varios destinatarios separados por coma. Deje el correo vacío para omitir a ese cliente.
                    Los cambios aplican solo a este envío (no modifican la ficha del cliente).
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm px-4" id="btn-enviar-masivo" onclick="CXC_confirmarEnvioMasivo()">
                    <i class="bi bi-send me-1"></i>Enviar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Enviar WhatsApp
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalWA" tabindex="-1" aria-labelledby="modalWALabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-2 px-3" style="background:#25d366;">
                <h6 class="modal-title fw-bold text-white" id="modalWALabel"><i class="bi bi-whatsapp me-2"></i>Enviar por WhatsApp</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="wa-id-venta">
                <p class="text-muted small mb-2" id="wa-subtitulo"></p>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Número de WhatsApp <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">+</span>
                            <input type="text" id="wa-telefono" class="form-control shadow-none"
                                   placeholder="593987654321 (sin + ni espacios)">
                        </div>
                        <div class="form-text">Incluya el código de país. Ej: 593 para Ecuador.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1 d-flex justify-content-between align-items-center w-100">
                            <span>Plantilla <span class="text-danger">*</span></span>
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('cuentas_por_cobrar', 'wa-plantilla', 'wa_plantilla_default') ?>
                        </label>
                        <select id="wa-plantilla" class="form-select form-select-sm shadow-none" onchange="CXC_waCambioPlantilla()">
                            <option value="">Seleccione una plantilla aprobada…</option>
                        </select>
                    </div>
                    <div class="col-12 d-none" id="wa-bloque-detalle">
                        <label class="form-label small fw-bold mb-1 d-block" for="wa-detalle">Detalle de lo que se cobra</label>
                        <textarea id="wa-detalle" class="form-control form-control-sm shadow-none" rows="2" maxlength="250"
                                  placeholder="Ej.: Mantenimiento mensual de octubre, Hosting anual"
                                  oninput="this.dataset.editado = '1'; CXC_previewWA()"></textarea>
                        <div class="form-text" id="wa-detalle-nota">Se arma con los productos o servicios de la factura, sin repetir. Puede cambiarlo antes de enviar.</div>
                    </div>
                    <div class="col-12 d-none" id="wa-aviso-detalle">
                        <div class="alert alert-warning py-2 px-3 small mb-0">
                            <i class="bi bi-exclamation-triangle me-1"></i>Esta plantilla aún no incluye el <strong>detalle de lo que se cobra</strong>.
                            Edítela en <em>Plantillas de WhatsApp</em> con el texto sugerido y espere la aprobación de Meta.
                        </div>
                    </div>
                    <div class="col-12 d-none" id="wa-bloque-preview">
                        <label class="form-label small fw-bold mb-1 d-block">Mensaje</label>
                        <div id="wa-preview" class="p-2 rounded border small" style="background:#e7f8ee;white-space:pre-wrap;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm px-4 fw-bold" style="background:#25d366;color:#fff;" onclick="CXC_enviarWA()">
                    <i class="bi bi-whatsapp me-1"></i>Enviar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Estado de cuenta del cliente por WhatsApp (vista por cliente)
═══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="modalWAEstado" tabindex="-1" aria-labelledby="modalWAEstadoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:540px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header py-2 px-3" style="background:#25d366;">
                <h6 class="modal-title fw-bold text-white" id="modalWAEstadoLabel"><i class="bi bi-whatsapp me-2"></i>Estado de cuenta por WhatsApp</h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <input type="hidden" id="wae-gkey">
                <p class="text-muted small mb-2" id="wae-subtitulo"></p>
                <div id="wae-aviso-plantilla" class="alert alert-warning py-2 px-3 small d-none">
                    <i class="bi bi-exclamation-triangle me-1"></i>Falta la plantilla <strong>estado_cuenta_cliente</strong> aprobada por Meta.
                    Créela en <em>Plantillas de WhatsApp</em> → plantilla rápida <em>Estado de Cuenta del Cliente</em>.
                </div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1 d-block">Resumen a enviar <span class="text-danger">*</span></label>
                        <div class="d-flex flex-column gap-1">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="wae-tipo" id="wae-tipo-vencido" value="vencido" onchange="CXC_waeCambioTipo()">
                                <label class="form-check-label small" for="wae-tipo-vencido">Resumen vencido: <span id="wae-lbl-vencido"></span></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="wae-tipo" id="wae-tipo-total" value="total" onchange="CXC_waeCambioTipo()">
                                <label class="form-check-label small" for="wae-tipo-total">Resumen total de la deuda: <span id="wae-lbl-total"></span></label>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Número de WhatsApp <span class="text-danger">*</span></label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">+</span>
                            <input type="text" id="wae-telefono" class="form-control shadow-none"
                                   placeholder="593987654321 (sin + ni espacios)">
                        </div>
                        <div class="form-text">Incluya el código de país. Ej: 593 para Ecuador.</div>
                    </div>
                    <div class="col-12 d-none" id="wae-bloque-detalle">
                        <label class="form-label small fw-bold mb-1 d-block" for="wae-detalle">Detalle de lo que se cobra</label>
                        <textarea id="wae-detalle" class="form-control form-control-sm shadow-none" rows="2" maxlength="250"
                                  placeholder="Ej.: Mantenimiento mensual, Hosting anual"
                                  oninput="this.dataset.editado = '1'; CXC_previewWAEstado()"></textarea>
                        <div class="form-text">Se arma con los productos o servicios de los documentos del resumen, sin repetir. Puede cambiarlo antes de enviar.</div>
                    </div>
                    <div class="col-12 d-none" id="wae-aviso-detalle">
                        <div class="alert alert-warning py-2 px-3 small mb-0">
                            <i class="bi bi-exclamation-triangle me-1"></i>La plantilla <strong>estado_cuenta_cliente</strong> aún no incluye el detalle de lo que se cobra.
                            Edítela en <em>Plantillas de WhatsApp</em> con el texto sugerido y espere la aprobación de Meta.
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Mensaje</label>
                        <div id="wae-preview" class="p-2 rounded border small" style="background:#e7f8ee;white-space:pre-wrap;"></div>
                        <div class="form-text" id="wae-nota"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="wae-btn-enviar" class="btn btn-sm px-4 fw-bold" style="background:#25d366;color:#fff;" onclick="CXC_enviarWAEstado()">
                    <i class="bi bi-whatsapp me-1"></i>Enviar
                </button>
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
    const RUTA_MODULO_CXC = "<?php echo $rutaModulo; ?>";
    // Columnas de la vista Detallado según la personalización de la empresa (ColumnasReporte):
    // todas las del catálogo, con `visible` y `defecto`.
    window.CXC_COLUMNAS = <?= json_encode($columnasDetalle ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    // Botones de cada fila: WhatsApp solo con la integración configurada; historial con
    // acceso al Reporte de cartera; cobro con permiso de crear aquí y en Ingresos (en cada
    // fila lo confirma `puede_operar`, que en el consolidado mira la empresa del documento).
    const CXC_TIENE_WA        = <?php echo $tieneWA ? 'true' : 'false'; ?>;
    const CXC_EMPRESA_NOMBRE  = <?php echo json_encode((string) ($nombreEmpresa ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
    const CXC_PUEDE_HISTORIAL = <?php echo !empty($puedeHistorial) ? 'true' : 'false'; ?>;
    const CXC_PUEDE_COBRAR    = <?php echo !empty($puedeCobrar) ? 'true' : 'false'; ?>;
    // Usuario restringido a SU propio vendedor (§6): todo lo que ve es de ese asesor, así que
    // la columna Asesor sobra igual que cuando se elige uno en el filtro (ver CXC_sinAsesor()).
    // Restringido SIN vendedor vinculado (ve sus propios registros) NO entra: ahí los
    // documentos pueden ser de varios asesores.
    const CXC_VENDEDOR_UNICO  = <?php echo (!empty($vendedorFijo) && !empty($vendedores)) ? 'true' : 'false'; ?>;
</script>
<!-- Cédula y RUC del mismo tercero (cédula + '001') se tratan como uno solo -->
<script src="<?php echo BASE_URL; ?>/js/components/identificacion_tercero.js?v=<?= asset_ver('/js/components/identificacion_tercero.js') ?>"></script>
<!-- Ordenamiento de la tabla por las cabeceras (mismas reglas que App\Helpers\OrdenFilas) -->
<script src="<?php echo BASE_URL; ?>/js/components/orden_tabla.js?v=<?= asset_ver('/js/components/orden_tabla.js') ?>"></script>
<?php // Ventana «Personalizar reporte» (vacía si el usuario no es administrador)
echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>
<script src="<?php echo BASE_URL; ?>/js/modulos/cuentas_por_cobrar.js?v=<?= asset_ver('/js/modulos/cuentas_por_cobrar.js') ?>"></script>
