<?php $idModulo = basename($rutaModulo); ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .rv-scroll { overflow-x: auto; }
    .rv-scroll thead th { background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; white-space: nowrap; }
    /* Fila de TOTAL (la arma el controlador): más oscura que las filas para que no parezca una más;
       con muchas filas queda pegada al pie de la ventana (CMG_cabeceraFija, app.js). */
    #tabla-reporte-ventas tr.rv-fila-total > td { background-color:#dfe3e8; border-top:2px solid #343a40; }
    /* Evita que el contenedor de chips (vacío hasta que se elige un cliente) desalinee la fila de filtros */
    #rv-chips-cliente:empty { margin-top:0; }
    /* Altura idéntica y explícita para todos los controles de filtros */
    #form-filtros-reporte .form-select,
    #form-filtros-reporte .form-control,
    #form-filtros-reporte .input-group-text,
    #form-filtros-reporte .btn { height:28px; font-size:.75rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-reporte_ventas .rv-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?php echo $idModulo; ?>">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Reporte de Ventas</h5>
            <?php // Botón «Personalizar» (columnas y orientación del PDF, por empresa): solo niveles 2 y 3. ?>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <form id="form-filtros-reporte" onsubmit="event.preventDefault(); window.RV_generarReporte();">

                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_documento') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            Tipo de Documento
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_tipo_documento', 'tipo_documento') ?>
                        </label>
                        <select name="tipo_documento" id="rv_tipo_documento" class="form-select form-select-sm shadow-none border" style="width:200px;" onchange="window.RV_filtrosCambiados()">
                            <option value="FACTURA" selected>Facturas de Venta</option>
                            <option value="RECIBO">Recibos de Venta</option>
                            <option value="NOTA_CREDITO">Notas de Crédito en Ventas</option>
                            <option value="FACTURA_MENOS_NC">Facturas de Ventas − NC Ventas</option>
                            <option value="TODOS">Todos (Facturas + Recibos − NC)</option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            Agrupar Por
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_agrupar_por', 'agrupar_por') ?>
                        </label>
                        <select name="agrupar_por" id="rv_agrupar_por" class="form-select form-select-sm shadow-none border" style="width:160px;" onchange="window.RV_onAgruparChange()">
                            <option value="NINGUNO" selected>Detallado (Ninguno)</option>
                            <option value="CLIENTE">Por Cliente</option>
                            <option value="PRODUCTO">Por Producto</option>
                            <option value="VARIANTE">Por Variante</option>
                            <option value="FECHA">Por Fecha</option>
                            <?php if (empty($vendedorFijo)): ?>
                                <option value="CAJERO">Por Cajero</option>
                            <?php endif; ?>
                            <option value="MES">Por Mes</option>
                            <option value="PRODUCTO_MES">Unidades por Producto / Mes</option>
                            <option value="PRODUCTO_PRECIO">Unidades y Precio Prom. por Producto</option>
                            <option value="CLIENTE_CATEGORIA">Unidades por Cliente / Categoría</option>
                            <?php if (!empty($verRentabilidad)): ?>
                                <?php // Venta sin impuestos − costo de lo vendido. Se ocultan por usuario en permisos-modulos (pestaña «Rentabilidad»). ?>
                                <optgroup label="Rentabilidad (utilidad)">
                                    <option value="RENT_PRODUCTO">Rentabilidad por Producto</option>
                                    <option value="RENT_CATEGORIA">Rentabilidad por Categoría</option>
                                    <option value="RENT_MARCA">Rentabilidad por Marca</option>
                                    <option value="RENT_MES">Rentabilidad por Mes</option>
                                    <option value="RENT_CLIENTE">Rentabilidad por Cliente</option>
                                    <option value="RENT_VENDEDOR">Rentabilidad por Vendedor</option>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'marca') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            <i class="bi bi-tag me-1"></i>Marca
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_id_marca', 'id_marca') ?>
                        </label>
                        <select name="id_marca" id="rv_id_marca" class="form-select form-select-sm shadow-none border" style="width:140px;" onchange="window.RV_filtrosCambiados()">
                            <option value="" selected>Todas</option>
                            <?php foreach (($marcas ?? []) as $mk): ?>
                                <option value="<?= (int)$mk['id'] ?>"><?= htmlspecialchars($mk['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'categoria') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            <i class="bi bi-diagram-3 me-1"></i>Categoría
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_id_categoria', 'id_categoria') ?>
                        </label>
                        <select name="id_categoria" id="rv_id_categoria" class="form-select form-select-sm shadow-none border" style="width:140px;" onchange="window.RV_filtrosCambiados()">
                            <option value="" selected>Todas</option>
                            <?php foreach (($categorias ?? []) as $ct): ?>
                                <option value="<?= (int)$ct['id'] ?>"><?= htmlspecialchars($ct['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'tipo_produccion') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;"
                               title="Tipo de producción de la ficha del producto: bien o servicio">
                            <i class="bi bi-box-seam me-1"></i>Tipo
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_tipo_produccion', 'tipo_produccion') ?>
                        </label>
                        <select name="tipo_produccion" id="rv_tipo_produccion" class="form-select form-select-sm shadow-none border" style="width:130px;" onchange="window.RV_filtrosCambiados()">
                            <option value="" selected>Todos</option>
                            <option value="01">Solo productos</option>
                            <option value="02">Solo servicios</option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                        <select id="rv-anio" class="form-select form-select-sm shadow-none border" style="width:90px;" onchange="window.RV_cambiarMesAnio()">
                            <option value="TODOS">Todos</option>
                            <?php foreach (($anios ?? [date('Y')]) as $a): ?>
                                <option value="<?= htmlspecialchars($a) ?>" <?= $a == date('Y') ? 'selected' : '' ?>><?= htmlspecialchars($a) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mes</label>
                        <select id="rv-mes" class="form-select form-select-sm shadow-none border" style="width:110px;">
                            <option value="TODOS">Todos</option>
                            <option value="01">Enero</option>
                            <option value="02">Febrero</option>
                            <option value="03">Marzo</option>
                            <option value="04">Abril</option>
                            <option value="05">Mayo</option>
                            <option value="06">Junio</option>
                            <option value="07">Julio</option>
                            <option value="08">Agosto</option>
                            <option value="09">Septiembre</option>
                            <option value="10">Octubre</option>
                            <option value="11">Noviembre</option>
                            <option value="12">Diciembre</option>
                        </select>
                    </div>

                    <?php if (!empty($puedeConsolidar)): ?>
                    <!-- Alcance: solo la MATRIZ del grupo RUC puede consolidar (mismo selector que Cuentas por Cobrar/Pagar) -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'alcance') ?>>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Establecimientos</label>
                        <select id="rv-alcance" name="alcance" class="form-select form-select-sm shadow-none border" style="width:180px;"
                                onchange="window.RV_filtrosCambiados()"
                                title="Consolidado por RUC: <?php echo htmlspecialchars(implode(' · ', $establecimientos ?? [])); ?>">
                            <option value="ESTABLECIMIENTO" selected>Solo este (matriz)</option>
                            <option value="CONSOLIDADO">Consolidado (<?php echo count($establecimientos ?? []); ?> establec.)</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Desde</label>
                        <input type="date" name="fecha_desde" id="rv-fecha-desde" class="form-control form-control-sm shadow-none border" style="width:115px;" value="<?php echo date('Y-m-01'); ?>">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Hasta</label>
                        <input type="date" name="fecha_hasta" id="rv-fecha-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;" value="<?php echo date('Y-m-t'); ?>">
                    </div>

                    <?php // Ocupa todo lo que sobra de la fila (flex:1); el min-width bajo evita que salte solo a otra línea. ?>
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cliente') ?> class="position-relative" style="flex:1 1 160px;min-width:160px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Cliente</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 px-1 shadow-none" id="rv-search-cliente" placeholder="Buscar clientes..." autocomplete="off">
                        </div>
                        <div id="rv-chips-cliente" class="d-flex flex-column gap-1 mt-2"></div>
                        <div id="rv-dropdown-clientes" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'borradores') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            <i class="bi bi-pencil-square me-1"></i>Borradores
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_borradores', 'borradores') ?>
                        </label>
                        <select name="borradores" id="rv_borradores" class="form-select form-select-sm shadow-none border" style="width:150px;" onchange="window.RV_filtrosCambiados()"
                                title="Por defecto el reporte solo muestra documentos autorizados (recibos: emitidos). Los borradores aún no son ventas.">
                            <option value="EXCLUIR" selected>Sin borradores</option>
                            <option value="INCLUIR">Con borradores</option>
                            <option value="SOLO">Solo borradores</option>
                        </select>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'anuladas') ?>>
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            <i class="bi bi-x-octagon me-1"></i>Anuladas
                            <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_anuladas', 'anuladas') ?>
                        </label>
                        <select name="anuladas" id="rv_anuladas" class="form-select form-select-sm shadow-none border" style="width:150px;" onchange="window.RV_filtrosCambiados()"
                                title="Por defecto el reporte no muestra documentos anulados. Con «Solo anuladas» y un cliente ves las facturas que se le anularon.">
                            <option value="EXCLUIR" selected>Sin anuladas</option>
                            <option value="INCLUIR">Con anuladas</option>
                            <option value="SOLO">Solo anuladas</option>
                        </select>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vendedor') ?> style="flex:1 1 150px;min-width:0;">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;">
                            <i class="bi bi-person-badge me-1"></i>Vendedor
                            <?php if (empty($vendedorFijo)): ?>
                                <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_id_vendedor', 'id_vendedor') ?>
                            <?php endif; ?>
                        </label>
                        <?php if (!empty($vendedorFijo)): ?>
                            <?php // Usuario restringido (§6): solo su propio vendedor; el servidor ignora el filtro. ?>
                            <input type="text" class="form-control form-control-sm shadow-none border bg-light w-100" disabled
                                   title="<?= !empty($vendedores) ? 'Solo puedes consultar las ventas de tu vendedor' : 'No tienes un vendedor vinculado: ves solo lo que registraste' ?>"
                                   value="<?= htmlspecialchars($vendedores[0]['nombre'] ?? 'Sin vendedor vinculado') ?>">
                        <?php else: ?>
                            <select name="id_vendedor" id="rv_id_vendedor" class="form-select form-select-sm shadow-none border w-100" onchange="window.RV_filtrosCambiados()">
                                <option value="" selected>Todos</option>
                                <?php foreach (($vendedores ?? []) as $vd): ?>
                                    <option value="<?= (int)$vd['id'] ?>"><?= htmlspecialchars($vd['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cajero') ?> style="flex:1 1 150px;min-width:0;">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase d-flex align-items-center" style="font-size:.65rem;"
                               title="Usuario responsable del documento (columna Cajero del detallado)">
                            <i class="bi bi-person-workspace me-1"></i>Cajero
                            <?php if (empty($vendedorFijo)): ?>
                                <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv_id_cajero', 'id_cajero') ?>
                            <?php endif; ?>
                        </label>
                        <?php if (!empty($vendedorFijo)): ?>
                            <?php // Usuario restringido (§6): su alcance ya acota los documentos; el servidor ignora el filtro. ?>
                            <input type="text" class="form-control form-control-sm shadow-none border bg-light w-100" disabled
                                   title="Tu alcance ya limita los documentos que ves" value="Según tu alcance">
                        <?php else: ?>
                            <select name="id_cajero" id="rv_id_cajero" class="form-select form-select-sm shadow-none border w-100" onchange="window.RV_filtrosCambiados()">
                                <option value="" selected>Todos</option>
                                <?php foreach (($cajeros ?? []) as $cj): ?>
                                    <option value="<?= (int)$cj['id'] ?>"><?= htmlspecialchars($cj['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'producto') ?> class="position-relative" style="flex:1 1 180px;min-width:0;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" name="producto_texto" id="rv-producto-texto" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Ej: pelota, servicio..." autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary" title="Limpiar"
                                    onclick="document.getElementById('rv-producto-texto').value=''; window.RV_filtrosCambiados();"><i class="bi bi-x-lg"></i></button>
                        </div>
                        <div id="rv-dropdown-items" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'variante') ?> class="position-relative" style="flex:1 1 180px;min-width:0;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"><i class="bi bi-palette me-1"></i>Variante</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" name="variante_texto" id="rv-variante-texto" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Ej: Rojo, Talla M..." autocomplete="off" onchange="window.RV_filtrosCambiados()">
                            <button type="button" class="btn btn-outline-secondary" title="Limpiar"
                                    onclick="document.getElementById('rv-variante-texto').value=''; window.RV_filtrosCambiados();"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>

                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'info_adicional') ?> class="position-relative" style="flex:1 1 180px;min-width:0;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;"><i class="bi bi-card-text me-1"></i>Info adicional</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-card-text"></i></span>
                            <input type="text" name="buscar_info" id="rv-buscar-info" class="form-control border-start-0 px-1 shadow-none"
                                   placeholder="Ej: placa, referencia..." autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary" title="Limpiar"
                                    onclick="document.getElementById('rv-buscar-info').value=''; window.RV_filtrosCambiados();"><i class="bi bi-x-lg"></i></button>
                        </div>
                        <div id="rv-dropdown-info" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                    </div>
                </div>

                <!-- Orden de la tabla: lo fijan las cabeceras (clic) y viaja dentro del formulario,
                     así el Excel y el PDF —que serializan este mismo formulario— salen con el mismo
                     orden que se ve en pantalla. Vacío = el orden por defecto de cada agrupación. -->
                <input type="hidden" name="orden_col" id="rv_orden_col" value="<?= htmlspecialchars($ordenCol ?? '') ?>">
                <input type="hidden" name="orden_dir" id="rv_orden_dir" value="<?= htmlspecialchars($ordenDir ?? 'DESC') ?>">
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros). -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-receipt bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="stat-documentos">0</div>
                        <div class="cmg-control-card__stat-label">
                            <span id="stat-documentos-label">Doc. Autorizados</span>
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary ms-1" style="font-size:.55rem;">Borr: <span id="stat-borradores">0</span></span>
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger" style="font-size:.55rem;">Anul: <span id="stat-anulados">0</span></span>
                        </div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-calculator bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value">$<span id="stat-subtotal">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Subtotal</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-percent bg-warning bg-opacity-10 text-warning"></i>
                    <div>
                        <div class="cmg-control-card__stat-value">$<span id="stat-iva">0.00</span></div>
                        <div class="cmg-control-card__stat-label">IVA</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-cash-stack bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success">$<span id="stat-total">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Total<span id="stat-total-nota"></span></div>
                    </div>
                </div>
                <?php // Solo en las vistas de rentabilidad: utilidad bruta, margen y costo de lo vendido. ?>
                <div class="cmg-control-card__stat d-none" id="rv-stat-rentabilidad">
                    <i class="bi bi-graph-up-arrow bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="stat-utilidad">$0.00</span> <small class="text-muted fw-normal" style="font-size:.7rem;">(<span id="stat-margen">0.00%</span>)</small></div>
                        <div class="cmg-control-card__stat-label">
                            Utilidad bruta · Costo $<span id="stat-costo">0.00</span> de $<span id="stat-venta-neta">0.00</span>
                            <i class="bi bi-exclamation-triangle-fill text-warning ms-1 d-none" id="stat-rent-aviso"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <button type="submit" form="form-filtros-reporte" class="btn btn-primary btn-sm shadow-sm" id="btn-generar-reporte">
                    <i class="bi bi-search me-1"></i> Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <!-- ── Gráficos: acordeón, cerrado por defecto (el título lo abre/cierra) ── -->
    <div class="card border-0 shadow-sm mb-3" id="chart-container" style="display: none;">
        <div class="card-header bg-white border-bottom-0 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-bold d-flex align-items-center collapsed"
                    data-bs-toggle="collapse" data-bs-target="#rv-grafico-body" aria-expanded="false" aria-controls="rv-grafico-body"
                    id="rv-grafico-toggle" style="font-family: 'Outfit', sans-serif;font-size:.95rem;">
                <i class="bi bi-graph-up text-primary me-2"></i>Gráfico de Ventas
            </button>
            <div class="d-flex align-items-center gap-2">
                <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rv-tipo-grafico', 'tipo_grafico') ?>
                <select id="rv-tipo-grafico" class="form-select form-select-sm shadow-none border" style="width: 140px;" onchange="window.RV_cambiarTipoGrafico()">
                    <option value="auto">Automático</option>
                    <option value="bar">Barras</option>
                    <option value="line">Líneas</option>
                    <option value="pie">Pastel</option>
                    <option value="doughnut">Dona</option>
                </select>
                <?php // Flecha del acordeón, al extremo derecho: abajo = cerrado, arriba = abierto. ?>
                <button type="button" class="btn btn-sm btn-light border collapsed" title="Mostrar / ocultar el gráfico"
                        data-bs-toggle="collapse" data-bs-target="#rv-grafico-body" aria-expanded="false" aria-controls="rv-grafico-body">
                    <i class="bi bi-chevron-down" id="rv-grafico-chevron"></i>
                </button>
            </div>
        </div>
        <div class="collapse" id="rv-grafico-body">
            <div class="card-body pt-0">
                <canvas id="reporteChart" style="max-height: 300px;"></canvas>
            </div>
        </div>
    </div>

    <!-- ── Tarjeta Principal (Tabla) ── -->
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <!-- Buscador rápido en tabla o Exportación -->
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-danger" onclick="window.RV_exportarPDF()" title="Descargar PDF">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn btn-outline-success" onclick="window.RV_exportarExcel()" title="Descargar Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                        </button>
                    </div>
                    <div class="btn-group btn-group-sm ms-1" role="group" aria-label="Vista de tabla">
                        <button type="button" id="rv-btn-detalle" class="btn btn-primary" onclick="window.RV_setVistaAgrupacion('NINGUNO')" title="Ver todas las ventas en lista">
                            <i class="bi bi-list-ul"></i> Detallado
                        </button>
                        <button type="button" id="rv-btn-agrupado" class="btn btn-outline-primary" onclick="window.RV_setVistaAgrupacion('CLIENTE')" title="Agrupar ventas por cliente">
                            <i class="bi bi-people"></i> Por cliente
                        </button>
                    </div>
                </div>
                <!-- Información Paginación (Si aplica) -->
                <div class="d-flex align-items-center gap-3">
                    <span class="text-muted small fw-medium" id="rv-tabla-titulo">Resultados Generados</span>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="rv-scroll w-100">
                <table class="table table-hover table-sm mb-0 align-middle" id="tabla-reporte-ventas">
                    <thead class="table-light" id="rv_thead">
                        <!-- Contenido dinámico desde JS -->
                    </thead>
                    <tbody id="rv_tbody">
                        <tr><td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y haz clic en Mostrar para ver los resultados.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($verRentabilidad)): ?>
<?php // Detalle de una fila de rentabilidad (clic en la fila): documentos que la forman, peor
      // utilidad primero, con el origen del costo y la posible causa. data-bs-focus="false":
      // desde aquí se abre el panel del documento (offcanvas, por encima) y debe poder usarse. ?>
<div class="modal fade" id="rv-modal-rent-detalle" tabindex="-1" aria-labelledby="rv-rent-det-titulo" aria-hidden="true" data-bs-focus="false">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2 px-3 bg-light">
                <h6 class="modal-title fw-bold mb-0" id="rv-rent-det-titulo">
                    <i class="bi bi-search me-2 text-primary"></i><span id="rv-rent-det-nombre">Detalle de la rentabilidad</span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <div class="d-flex flex-wrap gap-3 align-items-center px-3 py-2 border-bottom small" id="rv-rent-det-resumen"></div>
                <div class="px-3 py-2 border-bottom small d-none" id="rv-rent-det-causas"></div>
                <div class="rv-rent-det-cont">
                    <table class="table table-sm table-hover mb-0 align-middle" id="rv-rent-det-tabla" style="font-size:.78rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Fecha</th>
                                <th>Documento</th>
                                <th>Cliente</th>
                                <th>Producto</th>
                                <th class="text-end">Cant.</th>
                                <th class="text-end" title="Precio unitario neto (venta sin IVA ÷ cantidad, ya con el descuento)">P. unit.</th>
                                <th class="text-end">Desc.</th>
                                <th class="text-end">Venta</th>
                                <th class="text-end" title="Costo unitario de esta venta (costo ÷ cantidad)">C. unit.</th>
                                <th class="text-end">Costo</th>
                                <th>Origen del costo</th>
                                <th class="text-end">Utilidad</th>
                                <th class="text-end">Margen</th>
                                <th class="pe-3">Posible causa</th>
                            </tr>
                        </thead>
                        <tbody id="rv-rent-det-tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 small text-muted justify-content-between">
                <span id="rv-rent-det-pie"></span>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<style>
    #rv-rent-det-tabla td, #rv-rent-det-tabla th { white-space: nowrap; }
    #rv-rent-det-tabla td.rv-det-texto { max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
    #rv-rent-det-tabla tr.rv-det-neg > td { background-color: rgba(220, 53, 69, .06); }
    #rv-rent-det-tabla thead th { position: sticky; top: 0; z-index: 1; }
</style>
<?php endif; ?>

<?php // Panel lateral con el detalle del documento (clic sobre una fila del detallado)
require_once MVC_APP . '/views/partials/offcanvas_doc_preview.php'; ?>

<script>
    const RUTA_MODULO = "<?php echo $rutaModulo; ?>";
    // Columnas que la empresa ocultó en pantalla, por agrupación (botón «Personalizar»).
    window.RV_OCULTAS = <?= json_encode($columnasOcultas ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php // Ventana «Personalizar reporte» (vacía si el usuario no es administrador)
echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>
<script src="<?php echo BASE_URL; ?>/js/modulos/reporte_ventas.js?v=<?= asset_ver('/js/modulos/reporte_ventas.js') ?>"></script>
