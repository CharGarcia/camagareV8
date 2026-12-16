<?php $idModulo = basename($rutaModulo); ?>
<?php
// Pestañas visibles para el usuario (ReporteInventariosController::pestanasPermitidas):
// las decide la tarjeta "Pestañas que puede ver" de /config/permisos-modulos; sin
// configuración se ven todas. La definición (orden, ícono, título) sale del catálogo
// App\Helpers\PestanasModulo, el mismo que usa esa tarjeta. La barra solo dibuja las
// visibles y arranca en la primera de ellas; si no hay ninguna, muestra un aviso.
$pestanas       = $pestanas ?? [];
$pestanaInicial = $pestanaInicial ?? "";
$pestanasDef    = \App\Helpers\PestanasModulo::pestanas($rutaModulo);
$riActiva  = static fn(string $t): string => $t === $pestanaInicial ? " active" : "";
$riShow    = static fn(string $t): string => $t === $pestanaInicial ? " show active" : "";
$riNombres = array_map(static fn($k) => mb_strtolower($pestanasDef[$k]["titulo"]), array_keys(array_filter($pestanas)));
$riSubtitulo = count($riNombres) > 1
    ? implode(", ", array_slice($riNombres, 0, -1)) . " y " . end($riNombres)
    : (string) ($riNombres[0] ?? "");
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    .ri-ex-scroll, .ri-mv-scroll, .ri-va-scroll, .ri-cv-scroll, .ri-au-scroll, .ri-mv-resumen-scroll { overflow-x: auto; }
    .ri-mv-resumen-scroll td, .ri-mv-resumen-scroll th { white-space: nowrap; }
    .ri-ex-scroll thead th, .ri-mv-scroll thead th, .ri-va-scroll thead th, .ri-cv-scroll thead th, .ri-au-scroll thead th {
        background: #f8f9fa; box-shadow: 0 1px 0 #dee2e6; white-space: nowrap;
    }
    /* Texto largo: se envuelve dentro de la celda y la fila crece, en vez de
       recortarse con ellipsis (a diferencia del estándar de listados con
       cmg-table-card, que sí usa ellipsis de una línea). */
    .ri-ex-scroll table td, .ri-mv-scroll table td, .ri-va-scroll table td, .ri-cv-scroll table td, .ri-au-scroll table td {
        white-space: normal !important;
        word-break: break-word;
    }
    /* El nombre del producto/cliente seleccionado en los buscadores no debe
       envolver a varias líneas: eso estira la columna y descuadra el resto de
       la fila de filtros (p. ej. el botón "Mostrar" queda desalineado). */
    #riTabsContent small[id$="-seleccionado"] {
        display: block; overflow: hidden; text-overflow: ellipsis;
        white-space: nowrap; max-width: 100%;
    }
    /* Ordenar por columna en pantalla (RI_Orden, reporte_inventarios.js): clic en el encabezado.
       Mismo diseño que Cuentas por Cobrar (orden_tabla.js): ícono bi-arrow-down-up gris en cada
       columna ordenable, bi-sort-alpha-down/up azul en la activa, fondo al pasar el mouse. */
    .ri-ordenable > thead th.ri-th-orden, .ri-ordenable > thead th.sortable-header { cursor: pointer; user-select: none; }
    .ri-ordenable > thead th.ri-th-orden:hover, .ri-ordenable > thead th.sortable-header:hover { background: #eef2f5; }
    .ri-kpi-icon { width: 48px; height: 48px; }
    .ri-nav-tabs .nav-link { font-weight: 600; font-size: .85rem; }
    .ri-nav-tabs .nav-link.active { border-bottom: 3px solid var(--bs-primary); }
    /* Altura idéntica y explícita para todos los controles de filtros (las 5 pestañas) */
    #ri-ex-form .form-select, #ri-ex-form .form-control, #ri-ex-form .input-group-text, #ri-ex-form .btn,
    #ri-mv-form .form-select, #ri-mv-form .form-control, #ri-mv-form .input-group-text, #ri-mv-form .btn,
    #ri-va-form .form-select, #ri-va-form .form-control, #ri-va-form .input-group-text, #ri-va-form .btn,
    #ri-cv-form .form-select, #ri-cv-form .form-control, #ri-cv-form .input-group-text, #ri-cv-form .btn,
    #ri-au-form .form-select, #ri-au-form .form-control, #ri-au-form .input-group-text, #ri-au-form .btn { height:28px; font-size:.75rem; }
    /* Las tablas se extienden libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-reporte_inventarios .ri-ex-scroll, #modulo-reporte_inventarios .ri-mv-scroll,
        #modulo-reporte_inventarios .ri-va-scroll, #modulo-reporte_inventarios .ri-cv-scroll,
        #modulo-reporte_inventarios .ri-au-scroll, #modulo-reporte_inventarios .ri-mv-resumen-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?php echo $idModulo; ?>">
    <!-- ── Cabecera ── -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div>
            <h5 class="mb-0 fw-bold"><i class="bi bi-boxes me-2 text-primary"></i>Reporte de Inventarios</h5>
            <small class="text-muted"><?= $riSubtitulo !== "" ? ucfirst(htmlspecialchars($riSubtitulo)) : "Sin pestañas disponibles" ?></small>
        </div>
    </div>

    <!-- ── Pestañas ── -->
    <?php if ($pestanaInicial !== ""): ?>
    <ul class="nav nav-tabs ri-nav-tabs mb-3" id="riTabs" role="tablist">
        <?php foreach ($pestanasDef as $riClave => $riDef): if (empty($pestanas[$riClave])) continue; ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link<?= $riActiva($riClave) ?>" id="ri-tab-<?= $riClave ?>-btn" data-bs-toggle="tab" data-bs-target="#ri-tab-<?= $riClave ?>" type="button" role="tab">
                <i class="bi <?= $riDef["icono"] ?> me-1"></i><?= $riDef["titulo"] ?>
            </button>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <div class="alert alert-warning shadow-sm rounded-3 mb-3" role="alert">
        <i class="bi bi-lock-fill me-2"></i><strong>No tiene habilitada ninguna pestaña de este reporte.</strong>
        <div class="small mt-1">El administrador decide qué pestañas ve cada usuario en <em>Configuración → Permisos por módulo</em>,
        tarjeta <strong>Pestañas que puede ver</strong>. Pídale que le habilite las que necesita.</div>
    </div>
    <?php endif; ?>

    <div class="tab-content" id="riTabsContent">

        <!-- ════════════════════════════════════════════════════════ -->
        <!-- PESTAÑA 1: EXISTENCIAS -->
        <!-- ════════════════════════════════════════════════════════ -->
        <?php if (!empty($pestanas["existencias"])): ?>
        <div class="tab-pane fade<?= $riShow("existencias") ?>" id="ri-tab-existencias" role="tabpanel">
            <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-box-seam me-2 text-primary"></i>Existencias</h5>
                        <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
                    </div>
                </div>
                <div class="card-body p-3">
                    <form id="ri-ex-form" onsubmit="event.preventDefault(); window.RI_Existencias.generar();">
                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Detalle</label>
                                <select id="ri-ex-desglose" class="form-select form-select-sm shadow-none border" style="width:150px;" onchange="window.RI_Existencias.cambiarDesglose();" title="Hasta qué nivel se desglosa el stock de cada producto. &quot;Lote + consignación&quot; muestra, en su lugar, con qué cliente y documento salió cada lote.">
                                    <option value="GENERAL">En general</option>
                                    <option value="LOTE">Por lotes</option>
                                    <option value="CADUCIDAD">Por caducidad</option>
                                    <option value="LOTE_CADUCIDAD">Lote + caducidad</option>
                                    <?php /* Sirve datos de consignaciones: solo para quien también ve esa pestaña. */ ?>
                                    <?php if (!empty($pestanas["consignaciones"])): ?>
                                    <option value="LOTE_CONSIGNACION">Lote + consignación</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                                <select id="ri-ex-bodega" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($bodegas ?? []) as $b): ?>
                                        <option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Categoría</label>
                                <select id="ri-ex-categoria" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($categorias ?? []) as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Marca</label>
                                <select id="ri-ex-marca" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($marcas ?? []) as $m): ?>
                                        <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Estado</label>
                                <select id="ri-ex-estado" class="form-select form-select-sm shadow-none border" style="width:130px;">
                                    <option value="">Todos</option>
                                    <option value="QUIEBRE">En quiebre</option>
                                    <option value="ALERTA">Bajo mínimo</option>
                                    <option value="NORMAL">Normal</option>
                                    <option value="EXCESO">Sobre máximo</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Consignado</label>
                                <select id="ri-ex-consignado" class="form-select form-select-sm shadow-none border" style="width:130px;">
                                    <option value="">Todos</option>
                                    <option value="CON">Con consignado</option>
                                    <option value="SIN">Sin consignado</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Saldo a fecha</label>
                                <input type="date" id="ri-ex-fecha-corte" class="form-control form-control-sm shadow-none border" style="width:115px;" title="Muestra el saldo que había hasta esta fecha, en vez del saldo de hoy">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Agrupar por</label>
                                <select id="ri-ex-agrupar" class="form-select form-select-sm shadow-none border" style="width:150px;" title="Consolida las filas. Se desactiva cuando el Detalle baja a lote o caducidad, porque ese desglose ya define las filas.">
                                    <option value="NINGUNO">Detallado</option>
                                    <option value="PRODUCTO">Por Producto</option>
                                    <option value="CATEGORIA">Por Categoría</option>
                                    <option value="BODEGA">Por Bodega</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Lote</label>
                                <input type="text" id="ri-ex-lote" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="Nro. lote">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">NUP</label>
                                <input type="text" id="ri-ex-nup" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="NUP">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Vencimiento</label>
                                <select id="ri-ex-vencimiento" class="form-select form-select-sm shadow-none border" style="width:150px;"
                                        title="Se cuenta a la fecha del Saldo al (o a hoy, si no hay fecha de corte)">
                                    <option value="">Todos</option>
                                    <option value="CADUCADOS">Caducados</option>
                                    <option value="POR_VENCER_30">Vencen en 30 días</option>
                                    <option value="POR_VENCER_90">Vencen en 90 días</option>
                                    <option value="VIGENTES">Vigentes (no caducados)</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad desde</label>
                                <input type="date" id="ri-ex-caducidad-desde" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad hasta</label>
                                <input type="date" id="ri-ex-caducidad-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div class="position-relative" style="flex:0 1 640px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-ex-search-producto" placeholder="Buscar producto..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Existencias.limpiarProducto();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-ex-id-producto">
                                <div id="ri-ex-dropdown-producto" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-ex-producto-seleccionado"></small>
                            </div>
                        </div>
                    </form>
                </div>
                <!-- Pie: botones a la derecha (el cuerpo lleva solo los filtros).
                     «Mostrar» envía el formulario de filtros con form="…" aunque esté fuera de él. -->
                <div class="card-footer bg-white border-top py-2 px-3">
                    <div class="cmg-control-card__pie">
                        <div class="cmg-control-card__acciones">
                            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" title="Limpiar todos los filtros" onclick="window.RI_Existencias.limpiarFiltros();"><i class="bi bi-eraser"></i></button>
                            <button type="submit" form="ri-ex-form" class="btn btn-primary btn-sm shadow-sm" style="width:110px;"><i class="bi bi-search me-1"></i>Mostrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" data-ri-accion="ri-ex" class="btn btn-outline-danger" onclick="window.RI_Existencias.exportarPDF()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
                        <button type="button" data-ri-accion="ri-ex" class="btn btn-outline-success" onclick="window.RI_Existencias.exportarExcel()"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="ri-ex-scroll w-100">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead class="table-light" id="ri-ex-thead"></thead>
                            <tbody id="ri-ex-tbody">
                                <tr><td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y genera el reporte.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ════════════════════════════════════════════════════════ -->
        <!-- PESTAÑA 2: MOVIMIENTOS (KARDEX) -->
        <!-- ════════════════════════════════════════════════════════ -->
        <?php if (!empty($pestanas["movimientos"])): ?>
        <div class="tab-pane fade<?= $riShow("movimientos") ?>" id="ri-tab-movimientos" role="tabpanel">
            <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-arrow-left-right me-2 text-primary"></i>Movimientos (Kardex)</h5>
                        <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
                    </div>
                </div>
                <div class="card-body p-3">
                    <form id="ri-mv-form" onsubmit="event.preventDefault(); window.RI_Movimientos.generar();">
                        <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo de movimiento</label>
                                <select id="ri-mv-tipo" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todos</option>
                                    <option value="entrada">Entrada</option><option value="salida">Salida</option>
                                    <option value="ajuste">Ajuste</option><option value="transferencia">Transferencia</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                                <select id="ri-mv-anio" class="form-select form-select-sm shadow-none border" style="width:90px;" onchange="window.RI_Movimientos.cambiarMesAnio();" title="Arranca en el año más reciente con movimientos: sin acotar la fecha, el saldo corrido obliga a recorrer todo el histórico.">
                                    <option value="TODOS">Todos</option>
                                    <?php /* Arranca con el año en curso; los demás años con movimientos los agrega
                                             RI_Movimientos.cargarOpciones() cuando la página ya se mostró. */ ?>
                                    <option value="<?= date('Y') ?>" selected><?= date('Y') ?></option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mes</label>
                                <select id="ri-mv-mes" class="form-select form-select-sm shadow-none border" style="width:110px;" onchange="window.RI_Movimientos.cambiarMesAnio();">
                                    <option value="TODOS" selected>Todos</option>
                                    <option value="01">Enero</option><option value="02">Febrero</option><option value="03">Marzo</option>
                                    <option value="04">Abril</option><option value="05">Mayo</option><option value="06">Junio</option>
                                    <option value="07">Julio</option><option value="08">Agosto</option><option value="09">Septiembre</option>
                                    <option value="10">Octubre</option><option value="11">Noviembre</option><option value="12">Diciembre</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Desde</label>
                                <input type="date" id="ri-mv-fecha-desde" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Hasta</label>
                                <input type="date" id="ri-mv-fecha-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                                <select id="ri-mv-bodega" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($bodegas ?? []) as $b): ?><option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Categoría</label>
                                <select id="ri-mv-categoria" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($categorias ?? []) as $c): ?><option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Marca</label>
                                <select id="ri-mv-marca" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($marcas ?? []) as $m): ?><option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Origen</label>
                                <select id="ri-mv-origen" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todos</option>
                                    <option value="ajuste_manual">Ajuste manual</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Usuario</label>
                                <select id="ri-mv-usuario" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todos</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Agrupar por</label>
                                <select id="ri-mv-agrupar" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="NINGUNO">Detallado</option>
                                    <option value="PRODUCTO">Por Producto</option>
                                    <option value="BODEGA">Por Bodega</option>
                                    <option value="TIPO">Por Tipo</option>
                                    <option value="ORIGEN">Por Origen</option>
                                    <option value="FECHA">Por Fecha</option>
                                    <option value="MES">Por Mes</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Correcciones</label>
                                <select id="ri-mv-correcciones" class="form-select form-select-sm shadow-none border" style="width:170px;" title="Reversos por pasar un documento a Borrador y su nueva entrada al volver a Emitir, documentos creados y eliminados… Si se compensan entre sí no cambian el saldo, y se pueden ocultar. No aplica cuando se elige un Origen.">
                                    <option value="1" selected>Ocultar las que se anulan</option>
                                    <option value="0">Mostrar todas</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Lote</label>
                                <input type="text" id="ri-mv-lote" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="Nro. lote">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">NUP</label>
                                <input type="text" id="ri-mv-nup" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="NUP">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad desde</label>
                                <input type="date" id="ri-mv-caducidad-desde" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad hasta</label>
                                <input type="date" id="ri-mv-caducidad-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div class="position-relative" style="flex:1 1 200px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-mv-search-producto" placeholder="Buscar producto..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Movimientos.limpiarProducto();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-mv-id-producto">
                                <div id="ri-mv-dropdown-producto" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-mv-producto-seleccionado"></small>
                            </div>
                            <div style="flex:1 1 150px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Observaciones</label>
                                <input type="text" id="ri-mv-observaciones" class="form-control form-control-sm shadow-none border" placeholder="Observaciones">
                            </div>
                        </div>
                    </form>
                </div>
                <!-- Pie: botones a la derecha (el cuerpo lleva solo los filtros). -->
                <div class="card-footer bg-white border-top py-2 px-3">
                    <div class="cmg-control-card__pie">
                        <div class="cmg-control-card__acciones">
                            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" title="Limpiar todos los filtros" onclick="window.RI_Movimientos.limpiarFiltros();"><i class="bi bi-eraser"></i></button>
                            <button type="submit" form="ri-mv-form" class="btn btn-primary btn-sm shadow-sm" style="width:110px;"><i class="bi bi-search me-1"></i>Mostrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Resumen de cuadre / avisos sobre el Saldo (lo arma ReporteInventariosController::htmlResumenCuadre) -->
            <div id="ri-mv-resumen"></div>

            <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" data-ri-accion="ri-mv" class="btn btn-outline-danger" onclick="window.RI_Movimientos.exportarPDF()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
                        <button type="button" data-ri-accion="ri-mv" class="btn btn-outline-success" onclick="window.RI_Movimientos.exportarExcel()"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="ri-mv-scroll w-100">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead class="table-light" id="ri-mv-thead"></thead>
                            <tbody id="ri-mv-tbody">
                                <tr><td colspan="13" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y genera el reporte.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ════════════════════════════════════════════════════════ -->
        <!-- PESTAÑA 3: VALORIZACIÓN -->
        <!-- ════════════════════════════════════════════════════════ -->
        <?php if (!empty($pestanas["valorizacion"])): ?>
        <div class="tab-pane fade<?= $riShow("valorizacion") ?>" id="ri-tab-valorizacion" role="tabpanel">
            <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin me-2 text-primary"></i>Valorización</h5>
                        <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
                    </div>
                </div>
                <div class="card-body p-3">
                    <form id="ri-va-form" onsubmit="event.preventDefault(); window.RI_Valorizacion.generar();">
                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                                <select id="ri-va-bodega" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($bodegas ?? []) as $b): ?><option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Categoría</label>
                                <select id="ri-va-categoria" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($categorias ?? []) as $c): ?><option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Marca</label>
                                <select id="ri-va-marca" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($marcas ?? []) as $m): ?><option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Agrupar por</label>
                                <select id="ri-va-agrupar" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="PRODUCTO">Por Producto</option>
                                    <option value="CATEGORIA">Por Categoría</option>
                                    <option value="BODEGA">Por Bodega</option>
                                    <option value="MARCA">Por Marca</option>
                                </select>
                            </div>
                            <div class="position-relative" style="flex:1 1 200px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-va-search-producto" placeholder="Buscar producto..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Valorizacion.limpiarProducto();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-va-id-producto">
                                <div id="ri-va-dropdown-producto" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-va-producto-seleccionado"></small>
                            </div>
                        </div>
                    </form>
                </div>
                <!-- Pie: botones a la derecha (el cuerpo lleva solo los filtros). -->
                <div class="card-footer bg-white border-top py-2 px-3">
                    <div class="cmg-control-card__pie">
                        <div class="cmg-control-card__acciones">
                            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" title="Limpiar todos los filtros" onclick="window.RI_Valorizacion.limpiarFiltros();"><i class="bi bi-eraser"></i></button>
                            <button type="submit" form="ri-va-form" class="btn btn-primary btn-sm shadow-sm" style="width:110px;"><i class="bi bi-search me-1"></i>Mostrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" data-ri-accion="ri-va" class="btn btn-outline-danger" onclick="window.RI_Valorizacion.exportarPDF()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
                        <button type="button" data-ri-accion="ri-va" class="btn btn-outline-success" onclick="window.RI_Valorizacion.exportarExcel()"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="ri-va-scroll w-100">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead class="table-light" id="ri-va-thead">
                                <tr><th>Código</th><th>Producto</th><th class="text-center">Productos</th><th class="text-end">Stock</th><th class="text-end">Costo promedio</th><th class="text-end">Valor total</th></tr>
                            </thead>
                            <tbody id="ri-va-tbody">
                                <tr><td colspan="6" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y genera el reporte.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ════════════════════════════════════════════════════════ -->
        <!-- PESTAÑA 4: CONSIGNACIONES -->
        <!-- ════════════════════════════════════════════════════════ -->
        <?php if (!empty($pestanas["consignaciones"])): ?>
        <div class="tab-pane fade<?= $riShow("consignaciones") ?>" id="ri-tab-consignaciones" role="tabpanel">
            <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-truck me-2 text-primary"></i>Consignaciones</h5>
                        <?php /* «Personalizar» de esta pestaña: abre en sus vistas (CONS_*, ver ColumnasReporte). */ ?>
                        <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
                    </div>
                </div>
                <div class="card-body p-3">
                    <form id="ri-cv-form" onsubmit="event.preventDefault(); window.RI_Consignaciones.generar();">
                        <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_secuencial') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">N° Consignación</label>
                                <input type="text" id="ri-cv-secuencial" class="form-control form-control-sm shadow-none border" style="width:150px;" placeholder="Ej. 000000010">
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_cliente') ?> class="position-relative" style="flex:1 1 180px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Cliente</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-cv-search-cliente" placeholder="Buscar cliente..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Consignaciones.limpiarCliente();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-cv-id-cliente">
                                <div id="ri-cv-dropdown-cliente" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-cv-cliente-seleccionado"></small>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_producto') ?> class="position-relative" style="flex:1 1 180px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-cv-search-producto" placeholder="Buscar producto..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Consignaciones.limpiarProducto();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-cv-id-producto">
                                <div id="ri-cv-dropdown-producto" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-cv-producto-seleccionado"></small>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_bodega') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                                <select id="ri-cv-bodega" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($bodegasConsignaciones ?? $bodegas ?? []) as $b): ?><option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_marca') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Marca</label>
                                <select id="ri-cv-marca" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($marcas ?? []) as $m): ?><option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_vendedor') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Asesor</label>
                                <select id="ri-cv-vendedor" class="form-select form-select-sm shadow-none border" style="width:140px;">
                                    <option value="">Todos</option>
                                    <?php foreach (($vendedores ?? []) as $v): ?><option value="<?= (int) $v['id'] ?>"><?= htmlspecialchars($v['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_responsable') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Responsable traslado</label>
                                <select id="ri-cv-responsable" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todos</option>
                                    <?php foreach (($responsables ?? []) as $r): ?><option value="<?= (int) $r['id'] ?>"><?= htmlspecialchars($r['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Desde</label>
                                <input type="date" id="ri-cv-fecha-desde" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Hasta</label>
                                <input type="date" id="ri-cv-fecha-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_caducidad') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad desde</label>
                                <input type="date" id="ri-cv-caducidad-desde" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_caducidad') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Caducidad hasta</label>
                                <input type="date" id="ri-cv-caducidad-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;">
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_lote') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Lote</label>
                                <input type="text" id="ri-cv-lote" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="Nro. lote">
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_nup') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">NUP</label>
                                <input type="text" id="ri-cv-nup" class="form-control form-control-sm shadow-none border" style="width:110px;" placeholder="NUP">
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_estado') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Estado</label>
                                <select id="ri-cv-estado" class="form-select form-select-sm shadow-none border" style="width:130px;">
                                    <option value="TODOS" selected>Todos</option>
                                    <option value="Entregada">Entregada</option>
                                    <option value="Emitida">Emitida</option>
                                    <option value="Anulada">Anulada</option>
                                </select>
                            </div>
                            <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'cv_saldo') ?>>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Saldo</label>
                                <select id="ri-cv-saldo" class="form-select form-select-sm shadow-none border" style="width:130px;"
                                        title="Con saldo: solo las consignaciones que el cliente aún tiene en su poder (saldo del documento mayor a cero). Sin saldo: las ya liquidadas.">
                                    <option value="" selected>Todas</option>
                                    <option value="CON">Con saldo</option>
                                    <option value="SIN">Sin saldo</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Agrupar por</label>
                                <select id="ri-cv-agrupar" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="NINGUNO">Detallado</option>
                                    <option value="CLIENTE">Por Cliente</option>
                                    <option value="PRODUCTO">Por Producto</option>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
                <!-- Pie: botones a la derecha (el cuerpo lleva solo los filtros). -->
                <div class="card-footer bg-white border-top py-2 px-3">
                    <div class="cmg-control-card__pie">
                        <div class="cmg-control-card__acciones">
                            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" title="Limpiar todos los filtros" onclick="window.RI_Consignaciones.limpiarFiltros();"><i class="bi bi-eraser"></i></button>
                            <button type="submit" form="ri-cv-form" class="btn btn-primary btn-sm shadow-sm" style="width:110px;"><i class="bi bi-search me-1"></i>Mostrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm">
                        <button type="button" data-ri-accion="ri-cv" class="btn btn-outline-danger" onclick="window.RI_Consignaciones.exportarPDF()"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
                        <button type="button" data-ri-accion="ri-cv" class="btn btn-outline-success" onclick="window.RI_Consignaciones.exportarExcel()"><i class="bi bi-file-earmark-spreadsheet"></i> Excel</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="ri-cv-scroll w-100">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead class="table-light" id="ri-cv-thead"></thead>
                            <tbody id="ri-cv-tbody">
                                <tr><td colspan="10" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y genera el reporte.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ════════════════════════════════════════════════════════ -->
        <!-- PESTAÑA 5: AUDITORÍA -->
        <!-- ════════════════════════════════════════════════════════ -->
        <?php if (!empty($pestanas["auditoria"])): ?>
        <div class="tab-pane fade<?= $riShow("auditoria") ?>" id="ri-tab-auditoria" role="tabpanel">
            <div class="alert alert-warning py-2 px-3 small mb-3">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Muestra los productos donde el stock guardado no coincide con la suma real de entradas y salidas del Kardex.
                Antes de corregir, confirma que no falten movimientos por registrar (idealmente con un conteo físico).
            </div>
            <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-shield-check me-2 text-primary"></i>Auditoría</h5>
                        <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
                    </div>
                </div>
                <div class="card-body p-3">
                    <form id="ri-au-form" onsubmit="event.preventDefault(); window.RI_Auditoria.generar();">
                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div>
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                                <select id="ri-au-bodega" class="form-select form-select-sm shadow-none border" style="width:150px;">
                                    <option value="">Todas</option>
                                    <?php foreach (($bodegas ?? []) as $b): ?><option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['nombre']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="position-relative" style="flex:1 1 200px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Producto</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control border-start-0 px-1 shadow-none" id="ri-au-search-producto" placeholder="Buscar producto..." autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary" title="Limpiar" onclick="window.RI_Auditoria.limpiarProducto();"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <input type="hidden" id="ri-au-id-producto">
                                <div id="ri-au-dropdown-producto" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                                <small class="text-muted fst-italic" id="ri-au-producto-seleccionado"></small>
                            </div>
                            <div style="flex:1 1 200px;">
                                <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Buscar</label>
                                <input type="text" id="ri-au-buscar" class="form-control form-control-sm shadow-none border" placeholder="Nombre o código...">
                            </div>
                        </div>
                    </form>
                </div>
                <!-- Pie: botones a la derecha (el cuerpo lleva solo los filtros). -->
                <div class="card-footer bg-white border-top py-2 px-3">
                    <div class="cmg-control-card__pie">
                        <div class="cmg-control-card__acciones">
                            <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" title="Limpiar todos los filtros" onclick="window.RI_Auditoria.limpiarFiltros();"><i class="bi bi-eraser"></i></button>
                            <button type="submit" form="ri-au-form" class="btn btn-primary btn-sm shadow-sm" style="width:110px;"><i class="bi bi-search me-1"></i>Mostrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="text-muted small fw-medium" id="ri-au-info-total">&nbsp;</span>
                    <div class="d-flex align-items-center gap-2">
                        <?php if (!empty($puedeComprobarContabilidad)): ?>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.RI_Auditoria.comprobarContabilidad();"
                                title="Comprobar con Contabilidad: compara el valor del inventario según el kardex con el de las cuentas de inventario">
                            <i class="bi bi-journal-check"></i><span class="d-none d-md-inline"> Comprobar con Contabilidad</span>
                        </button>
                        <?php endif; ?>
                        <button type="button" data-ri-accion="ri-au" class="btn btn-outline-danger btn-sm" id="ri-au-btn-corregir-todo" style="display:none;" onclick="window.RI_Auditoria.corregirTodo();">
                            <i class="bi bi-check2-all me-1"></i>Corregir todo
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="ri-au-scroll w-100">
                        <table class="table table-hover table-sm mb-0 align-middle">
                            <thead class="table-light" id="ri-au-thead">
                                <tr>
                                    <th>Código</th>
                                    <th>Producto</th>
                                    <th>Bodega</th>
                                    <th class="text-end">Guardado</th>
                                    <th class="text-end">Real (Kardex)</th>
                                    <th class="text-end">Diferencia</th>
                                    <th class="text-center ri-no-orden">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="ri-au-tbody">
                                <tr><td colspan="7" class="text-center py-5 text-muted"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Aplica los filtros y genera el reporte.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- MODAL: DETALLE DE PRODUCTOS DE UNA CONSIGNACIÓN -->
<!-- ════════════════════════════════════════════════════════ -->
<div class="modal fade" id="ri-cv-modal-detalle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-truck text-primary me-2"></i>Consignación <span id="ri-cv-modal-secuencial"></span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <!-- Barra de acciones del documento (misma regla que el modal de Facturas de Venta) -->
                <div class="d-flex gap-1 align-items-center flex-wrap border-bottom pb-2 mb-2">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="ri-cv-modal-btn-pdf" disabled
                            title="Descargar PDF del estado de la consignación: cantidades facturadas, devueltas y saldo"
                            onclick="window.RI_Consignaciones.descargarPdf();">
                        <i class="bi bi-file-earmark-pdf"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success" id="ri-cv-modal-btn-excel" disabled
                            title="Descargar Excel del estado de la consignación, con los números de facturas y retornos de cada línea"
                            onclick="window.RI_Consignaciones.descargarExcel();">
                        <i class="bi bi-file-earmark-excel"></i>
                    </button>
                    <span class="small text-muted ms-1">Estado completo (facturado, devuelto y saldo)</span>
                </div>
                <div class="row g-2 mb-3 small">
                    <div class="col-md-3"><span class="text-muted">Fecha:</span> <span id="ri-cv-modal-fecha" class="fw-bold"></span></div>
                    <div class="col-md-4"><span class="text-muted">Cliente:</span> <span id="ri-cv-modal-cliente" class="fw-bold"></span></div>
                    <div class="col-md-2"><span class="text-muted">Asesor:</span> <span id="ri-cv-modal-vendedor" class="fw-bold"></span></div>
                    <div class="col-md-3"><span class="text-muted">Estado:</span> <span id="ri-cv-modal-estado" class="fw-bold"></span></div>
                    <div class="col-md-3"><span class="text-muted">Responsable traslado:</span> <span id="ri-cv-modal-responsable" class="fw-bold"></span></div>
                </div>
                <div id="ri-cv-modal-aviso" class="alert alert-info py-1 px-2 small mb-2 d-none"></div>
                <div class="table-responsive" style="max-height:400px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr class="text-secondary">
                                <th>Código</th><th>Producto</th><th>Bodega</th><th>Lote</th><th>NUP</th>
                                <th class="text-end">Consignado</th><th class="text-end">Retornado</th><th class="text-end">Facturado</th>
                                <th class="text-end" title="Entregado al cliente a cambio de otro producto (Cambios de productos)">A cambio</th>
                                <th class="text-end">Saldo</th>
                            </tr>
                        </thead>
                        <tbody id="ri-cv-modal-tbody">
                            <tr><td colspan="10" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></td></tr>
                        </tbody>
                        <tfoot id="ri-cv-modal-tfoot"></tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- SUB-MODAL: DOCUMENTOS (RETORNO/FACTURA) DE UNA LÍNEA DE CONSIGNACIÓN -->
<!-- Se abre ENCIMA del modal de detalle de consignación (que queda fijo/abierto
     detrás) — mismo patrón de z-index que app/views/modulos/proformas/modal_proforma.php
     (memoria: modales-anidados-zindex-5060). -->
<!-- ════════════════════════════════════════════════════════ -->
<div class="modal fade" id="ri-cv-modal-linea-docs" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-file-earmark-text text-primary me-2"></i><span id="ri-cv-docs-titulo">Documentos</span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive" style="max-height:300px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr class="text-secondary">
                                <th>Fecha</th><th>Documento</th>
                                <th class="text-end">Cantidad</th><th class="text-end">Total</th>
                                <th class="text-center" id="ri-cv-docs-th-pdf">PDF</th>
                            </tr>
                        </thead>
                        <tbody id="ri-cv-docs-tbody">
                            <tr><td colspan="5" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // app.css fuerza globalmente `.modal { z-index:5060 !important }` y
    // `.modal-backdrop { z-index:5055 !important }` — para que este sub-modal se abra
    // ENCIMA del modal de detalle de consignación (que se queda fijo/abierto detrás),
    // hay que subirlo por encima de 5060 con inline !important (única forma de ganarle
    // a la regla global). Ver memoria: modales-anidados-zindex-5060.
    var Z_SUBMODAL = 5080;
    var Z_BACKDROP = 5075;
    document.addEventListener('show.bs.modal', function (ev) {
        if (ev.target.id !== 'ri-cv-modal-linea-docs') return;
        ev.target.style.setProperty('z-index', String(Z_SUBMODAL), 'important');
        setTimeout(function () {
            var bds = document.querySelectorAll('.modal-backdrop');
            if (bds.length) {
                bds[bds.length - 1].style.setProperty('z-index', String(Z_BACKDROP), 'important');
            }
        }, 0);
    });
})();
</script>

<!-- ════════════════════════════════════════════════════════ -->
<!-- MODAL: EDITAR MÍNIMO/MÁXIMO/CATEGORÍA (Existencias) -->
<!-- ════════════════════════════════════════════════════════ -->
<div class="modal fade" id="ri-ex-modal-editar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Editar existencia
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ri-ex-edit-id-producto">
                <input type="hidden" id="ri-ex-edit-id-bodega">
                <div class="mb-3 small">
                    <div><span class="text-muted">Producto:</span> <span id="ri-ex-edit-producto-nombre" class="fw-bold"></span></div>
                    <div><span class="text-muted">Bodega:</span> <span id="ri-ex-edit-bodega-nombre" class="fw-bold"></span></div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Mínimo</label>
                        <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="ri-ex-edit-minimo">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Máximo</label>
                        <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="ri-ex-edit-maximo">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Categoría</label>
                        <select class="form-select form-select-sm" id="ri-ex-edit-categoria"></select>
                    </div>
                </div>

                <hr class="my-3">
                <div class="fw-bold small text-uppercase text-muted mb-2"><i class="bi bi-box-seam me-1"></i>Ajustar inventario</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Bodega</label>
                        <select class="form-select form-select-sm" id="ri-ex-adj-bodega"></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Tipo</label>
                        <select class="form-select form-select-sm" id="ri-ex-adj-tipo">
                            <option value="">— Sin ajuste —</option>
                            <option value="entrada">Entrada</option>
                            <option value="salida">Salida</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Cantidad</label>
                        <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="ri-ex-adj-cantidad">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Costo unitario</label>
                        <input type="number" step="0.0001" min="0" class="form-control form-control-sm" id="ri-ex-adj-costo">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Lote</label>
                        <input type="text" class="form-control form-control-sm" id="ri-ex-adj-lote" placeholder="Opcional">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold mb-1 text-muted text-uppercase" style="font-size:.65rem;">Observaciones</label>
                        <input type="text" class="form-control form-control-sm" id="ri-ex-adj-observaciones" placeholder="Ajuste manual">
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="window.RI_Existencias.confirmarGuardarEdicion()"><i class="bi bi-check-lg me-1"></i>Guardar</button>
            </div>
        </div>
    </div>
</div>

<?php /* ── Seguimiento de un stock negativo ─────────────────────────────────────
       Se abre desde el número rojo de la columna Stock en Existencias. Explica UNA
       fila: los movimientos de kardex que la componen, en orden, con saldo corrido,
       y los demás lotes del mismo producto y bodega (que es donde suele estar la
       contrapartida positiva cuando el negativo viene de un lote mal escrito). */ ?>
<style>
/* Las dos listas del modal de seguimiento. Sus clases NO llevan "-scroll" a propósito:
   esta página tiene un listado cmg-table-card, y app.css le fuerza
   height:100% !important; max-height:none !important a todo [class*="-scroll"] de la
   página —modales incluidos—, con lo que el modal crecería con la lista. */
#ri-seg-modal .ri-seg-lista  { max-height: 42vh; overflow: auto; }
#ri-seg-modal .ri-seg-grupos { max-height: 24vh; overflow: auto; }
#ri-seg-modal .ri-seg-lista thead th,
#ri-seg-modal .ri-seg-grupos thead th { position: sticky; top: 0; z-index: 2; }
/* Todo el detalle visible: ninguna celda se recorta con «…»; el texto largo pasa a la
   línea siguiente (las fechas conservan text-nowrap). */
#ri-seg-modal td { white-space: normal; overflow: visible; text-overflow: clip; overflow-wrap: break-word; }
#ri-seg-modal td.ri-seg-obs { min-width: 260px; }
</style>
<div class="modal fade" id="ri-seg-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title">
                    <i class="bi bi-graph-down-arrow text-danger me-2"></i>Seguimiento del stock negativo
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3">
                <div class="small text-muted mb-2" id="ri-seg-clave"></div>
                <div id="ri-seg-diagnostico"></div>

                <h6 class="small fw-bold text-uppercase text-muted mt-3 mb-1">Movimientos de esta fila</h6>
                <div class="border rounded-3 ri-seg-lista">
                    <table class="table table-sm table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Fecha</th><th>Tipo</th><th>Origen</th><th>Documento</th>
                                <th>Lote</th><th>NUP</th><th>Caducidad</th>
                                <th class="text-end">Cantidad</th><th class="text-end">Saldo</th>
                                <th>Usuario</th><th>Observaciones</th><th class="text-center ri-no-orden">PDF</th>
                            </tr>
                        </thead>
                        <tbody id="ri-seg-tbody"></tbody>
                    </table>
                </div>

                <h6 class="small fw-bold text-uppercase text-muted mt-3 mb-1">
                    <span id="ri-seg-grupos-titulo">Otros lotes del mismo producto y bodega</span>
                    <i class="bi bi-info-circle text-muted" title="Si el negativo viene de un lote escrito de dos formas distintas, aquí se ve el otro con el saldo positivo que le sobra."></i>
                    <div class="fw-normal text-lowercase" style="font-size:.72rem;">Sin los filtros de lote, NUP ni caducidad de la pantalla: esta tabla existe para encontrar el lote gemelo que esos filtros esconderían.</div>
                </h6>
                <div class="border rounded-3 ri-seg-grupos">
                    <table class="table table-sm table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Lote</th><th>NUP</th><th>Caducidad</th>
                                <th class="text-end">Saldo</th><th class="text-end">Movs.</th><th>Último movimiento</th>
                            </tr>
                        </thead>
                        <tbody id="ri-seg-grupos-tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php /* ── Detalle de un movimiento (pestaña Movimientos) ─────────────────────────
       Se abre al pulsar una fila del detalle de Movimientos. Explica cómo se registró esa
       entrada o salida: el movimiento de kardex, el documento que lo generó (cabecera y
       líneas, si el usuario puede ver ese módulo) y los demás movimientos del mismo
       documento. Solo lectura. Clases sin "-scroll" por la misma razón que el seguimiento. */ ?>
<style>
#ri-mvd-modal .ri-mvd-lista { max-height: 32vh; overflow: auto; }
#ri-mvd-modal .ri-mvd-lista thead th { position: sticky; top: 0; z-index: 2; }
#ri-mvd-modal td { white-space: normal; overflow-wrap: break-word; }
#ri-mvd-modal .ri-mvd-dato { font-size: .8rem; }
#ri-mvd-modal .ri-mvd-dato .ri-mvd-et { color: #6c757d; font-size: .7rem; text-transform: uppercase; display: block; }
</style>
<div class="modal fade" id="ri-mvd-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title">
                    <i class="bi bi-arrow-left-right text-primary me-2"></i>Detalle del movimiento
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-3" id="ri-mvd-body"></div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php /* Ventana de «Personalizar» (una para todas las pestañas: abre en la vista de la pestaña activa). */ ?>
<?php if ($pestanaInicial !== "") { echo \App\Helpers\ColumnasReporte::modal($rutaModulo); } ?>

<?php if (!empty($puedeComprobarContabilidad)) {
    require MVC_APP . '/views/partials/comprobacion_contable_modal.php';
} ?>
<script>
    const RUTA_MODULO = "<?php echo $rutaModulo; ?>";
</script>
<script src="<?php echo BASE_URL; ?>/js/modulos/reporte_inventarios.js?v=<?= asset_ver('/js/modulos/reporte_inventarios.js') ?>"></script>
