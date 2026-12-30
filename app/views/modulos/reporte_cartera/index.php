<?php $idModulo = basename($rutaModulo); ?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    /* Altura idéntica y explícita para todos los controles de filtros */
    #form-filtros-reporte .form-select,
    #form-filtros-reporte .form-control,
    #form-filtros-reporte .input-group-text,
    #form-filtros-reporte .btn { height:28px; font-size:.75rem; }
    #rc-chips-entidad:empty { margin-top:0; }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?php echo $idModulo; ?>">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-wallet2 me-2 text-primary"></i>Reporte de Cartera</h5>
            <?php // Botón «Personalizar» (columnas y orientación del PDF, por empresa): solo niveles 2 y 3. ?>
            <?= \App\Helpers\ColumnasReporte::boton($rutaModulo) ?>
        </div>
        <div class="card-body p-3">
            <!-- Pestañas: estado de cuenta o comportamiento de pago (puntualidad de los clientes) -->
            <ul class="nav nav-tabs nav-tabs-cmg w-100 mb-3" id="rc-pestanas" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active" data-vista="ESTADO" onclick="window.RC_cambiarVista('ESTADO')"><i class="bi bi-journal-text me-1"></i>Estado de cuenta</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" data-vista="PUNTUALIDAD" onclick="window.RC_cambiarVista('PUNTUALIDAD')"><i class="bi bi-stopwatch me-1"></i>Comportamiento de pago</button>
                </li>
            </ul>
            <form id="form-filtros-reporte" onsubmit="event.preventDefault(); window.RC_generarReporte();">
                <input type="hidden" name="vista" id="rc-vista" value="ESTADO">

                <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo</label>
                        <select name="tipo" id="rc_tipo" class="form-select form-select-sm shadow-none border" style="width:130px;" onchange="window.RC_cambiarTipo()">
                            <option value="CLIENTE" selected>Cliente</option>
                            <option value="PROVEEDOR">Proveedor</option>
                        </select>
                    </div>

                    <!-- Solo en Comportamiento de pago: desde cuándo cuenta el vencimiento (mismas bases que Cuentas por Cobrar) -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vencimiento') ?> class="d-none" id="rc-campo-vencimiento">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Vencimiento según</label>
                        <select name="vencimiento" id="rc-vencimiento" class="form-select form-select-sm shadow-none border" style="width:200px;" onchange="window.RC_filtrosCambiaron()" title="Fecha desde la que se mide el atraso">
                            <option value="DOCUMENTO" selected>Días de crédito de la factura</option>
                            <option value="CLIENTE">Plazo del cliente</option>
                            <option value="EMISION">Fecha de emisión (sin crédito)</option>
                        </select>
                    </div>

                    <!-- Vendedor de la factura o recibo (las dos pestañas). Solo con clientes: las
                         compras no tienen vendedor. Los saldos iniciales tampoco: quedan fuera. -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'vendedor') ?> id="rc-campo-vendedor">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Vendedor</label>
                        <select name="id_vendedor" id="rc-vendedor" class="form-select form-select-sm shadow-none border" style="width:150px;" onchange="window.RC_filtrosCambiaron()" title="Solo las facturas y recibos de este vendedor, con sus cobros, retenciones y notas de crédito">
                            <option value="">Todos</option>
                            <?php foreach (($vendedores ?? []) as $v): ?>
                                <option value="<?= (int) $v['id'] ?>"><?= htmlspecialchars($v['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Ordenar por</label>
                        <select name="orden" id="rc-orden" class="form-select form-select-sm shadow-none border" style="width:135px;" onchange="window.RC_filtrosCambiaron()" title="Orden de los clientes o proveedores en pantalla, PDF y Excel">
                            <option value="NOMBRE" selected>Nombre</option>
                            <option value="SALDO_DESC">Mayor saldo</option>
                            <option value="SALDO_ASC">Menor saldo</option>
                            <!-- Solo en Comportamiento de pago (RC_cambiarVista las muestra) -->
                            <option value="ATRASO_DESC" data-solo-puntualidad hidden>Mayor atraso</option>
                            <option value="ATRASO_ASC" data-solo-puntualidad hidden>Menor atraso</option>
                        </select>
                    </div>

                    <!-- Solo en Comportamiento de pago: tramos de días del «Cobrado por tramo» -->
                    <div class="d-none" id="rc-campo-tramos">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tramos</label>
                        <select name="tramos" id="rc-tramos" class="form-select form-select-sm shadow-none border" style="width:175px;" onchange="window.RC_filtrosCambiaron()" title="Columnas de lo cobrado según los días transcurridos desde la emisión">
                            <?php foreach (($tramosOpciones ?? []) as $valor => $rotulo): ?>
                                <option value="<?= htmlspecialchars($valor) ?>" <?= $valor === '30,60,90' ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Año</label>
                        <select id="rc-anio" class="form-select form-select-sm shadow-none border" style="width:90px;" onchange="window.RC_cambiarMesAnio()">
                            <option value="TODOS">Todos</option>
                            <?php for ($a = (int) date('Y'); $a >= (int) date('Y') - 5; $a--): ?>
                                <option value="<?= $a ?>" <?= $a == date('Y') ? 'selected' : '' ?>><?= $a ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Mes</label>
                        <?php $mesActual = date('m'); ?>
                        <select id="rc-mes" class="form-select form-select-sm shadow-none border" style="width:110px;">
                            <option value="TODOS">Todos</option>
                            <option value="01" <?= $mesActual === '01' ? 'selected' : '' ?>>Enero</option>
                            <option value="02" <?= $mesActual === '02' ? 'selected' : '' ?>>Febrero</option>
                            <option value="03" <?= $mesActual === '03' ? 'selected' : '' ?>>Marzo</option>
                            <option value="04" <?= $mesActual === '04' ? 'selected' : '' ?>>Abril</option>
                            <option value="05" <?= $mesActual === '05' ? 'selected' : '' ?>>Mayo</option>
                            <option value="06" <?= $mesActual === '06' ? 'selected' : '' ?>>Junio</option>
                            <option value="07" <?= $mesActual === '07' ? 'selected' : '' ?>>Julio</option>
                            <option value="08" <?= $mesActual === '08' ? 'selected' : '' ?>>Agosto</option>
                            <option value="09" <?= $mesActual === '09' ? 'selected' : '' ?>>Septiembre</option>
                            <option value="10" <?= $mesActual === '10' ? 'selected' : '' ?>>Octubre</option>
                            <option value="11" <?= $mesActual === '11' ? 'selected' : '' ?>>Noviembre</option>
                            <option value="12" <?= $mesActual === '12' ? 'selected' : '' ?>>Diciembre</option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Desde</label>
                        <input type="date" name="fecha_desde" id="rc-fecha-desde" class="form-control form-control-sm shadow-none border" style="width:115px;" onchange="window.RC_filtrosCambiaron()">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Hasta</label>
                        <input type="date" name="fecha_hasta" id="rc-fecha-hasta" class="form-control form-control-sm shadow-none border" style="width:115px;" onchange="window.RC_filtrosCambiaron()">
                    </div>

                    <!-- Sin nadie elegido el reporte sale de TODOS los clientes/proveedores (con saldo
                         en el estado de cuenta; con documentos en el período en comportamiento de pago). -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'entidad') ?> class="position-relative" style="flex:1 1 200px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;" id="rc-label-entidad">Cliente(s)</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 px-1 shadow-none" id="rc-search-entidad" placeholder="Todos los clientes · buscar para elegir..." autocomplete="off">
                        </div>
                        <div id="rc-dropdown-entidad" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                    </div>

                    <!-- Documento: se busca entre los documentos del cliente/proveedor seleccionado o,
                         sin ninguno elegido, en toda la empresa (al elegirlo se fija su dueño).
                         Con una selección fija, Backspace/Delete limpia todo el filtro de una vez. -->
                    <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'documento') ?> class="position-relative" style="width:260px;">
                        <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Documento</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-file-earmark-text"></i></span>
                            <input type="text" class="form-control border-start-0 px-1 shadow-none" id="rc-search-documento" placeholder="Nº de documento (opcional)" title="Busque por número. Sin cliente o proveedor elegido busca en toda la empresa y, al elegir el documento, selecciona a su dueño." autocomplete="off">
                        </div>
                        <input type="hidden" name="documento" id="rc-documento" value="">
                        <div id="rc-dropdown-documento" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index:1050;width:100%;max-height:250px;overflow-y:auto;margin-top:2px;"></div>
                    </div>
                </div>
                <?php // Chips de los clientes/proveedores elegidos: parte del filtro «entidad» (se ocultan con él). ?>
                <div<?= \App\Helpers\ColumnasReporte::filtro($rutaModulo, 'entidad') ?> id="rc-chips-entidad" class="d-flex flex-column gap-1 mt-2"></div>
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros). -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
            <div class="cmg-control-card__stats" id="rc-stats-estado">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-people bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="stat-entidades">0</div>
                        <div class="cmg-control-card__stat-label" id="rc-label-stat-entidades">Clientes</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-up-circle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger">$<span id="stat-cargos">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Deuda Generada</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-arrow-down-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-success">$<span id="stat-abonos">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Total Abonos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-cash-stack bg-warning bg-opacity-10 text-warning"></i>
                    <div>
                        <div class="cmg-control-card__stat-value">$<span id="stat-saldo">0.00</span></div>
                        <div class="cmg-control-card__stat-label">Saldo Total</div>
                    </div>
                </div>
            </div>
            <!-- Indicadores de Comportamiento de pago -->
            <div class="cmg-control-card__stats d-none" id="rc-stats-puntualidad">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-people bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="pt-entidades">0</span></div>
                        <div class="cmg-control-card__stat-label" id="pt-label-entidades">Clientes</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-file-earmark-text bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="pt-documentos">0</span></div>
                        <div class="cmg-control-card__stat-label">Documentos</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-check2-circle bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="pt-a-tiempo">0</span></div>
                        <div class="cmg-control-card__stat-label">Pagadas a tiempo</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-calendar-check bg-info bg-opacity-10 text-info"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="pt-dias-pago">0</span></div>
                        <div class="cmg-control-card__stat-label">Prom. días en pagar</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-hourglass-split bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="pt-atraso">0</span></div>
                        <div class="cmg-control-card__stat-label">Prom. días de atraso</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-exclamation-triangle bg-warning bg-opacity-10 text-warning"></i>
                    <div>
                        <div class="cmg-control-card__stat-value">$<span id="pt-vencido">0</span></div>
                        <div class="cmg-control-card__stat-label">Vencido pendiente</div>
                    </div>
                </div>
            </div>
            <div class="cmg-control-card__acciones">
                <!-- Borra todos los filtros sin salir de la pestaña actual -->
                <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" id="btn-limpiar-filtros" onclick="window.RC_limpiarFiltros()" title="Quitar clientes, documento y vendedor, y volver al mes actual">
                    <i class="bi bi-eraser me-1"></i> Limpiar
                </button>
                <button type="submit" form="form-filtros-reporte" class="btn btn-primary btn-sm shadow-sm" id="btn-generar-reporte">
                    <i class="bi bi-search me-1"></i> Mostrar
                </button>
                <!-- Solo mientras se genera: corta la consulta en curso -->
                <button type="button" class="btn btn-outline-danger btn-sm shadow-sm d-none" id="btn-cancelar-reporte" onclick="window.RC_cancelarGeneracion()" title="Detener la generación del reporte">
                    <i class="bi bi-x-circle me-1"></i> Cancelar
                </button>
            </div>
          </div>
        </div>
    </div>

    <!-- Las acciones PDF / Excel / Correo van en el encabezado de cada estado de
         cuenta (renderSeccionScreen), antes del nombre del cliente/proveedor. -->

    <!-- ── Resultados: un estado de cuenta por entidad seleccionada ── -->
    <div id="rc-resultados">
        <div class="text-center text-muted py-5"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>Selecciona uno o varios clientes y haz clic en Mostrar para ver el estado de cuenta.</div>
    </div>
</div>

<!-- ── Modal: Enviar por correo ── -->
<div class="modal fade" id="modalCorreoReporte" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-envelope me-2"></i>Enviar estado de cuenta por correo</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rc-correo-id-entidad" value="">
                <div class="small text-muted mb-2" id="rc-correo-entidad-nombre"></div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Destinatarios</label>
                    <input type="text" id="rc-correo-destinatarios" class="form-control form-control-sm" placeholder="correo1@ejemplo.com, correo2@ejemplo.com">
                    <small class="text-muted">Separe varios correos con coma.</small>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Adjuntar</label>
                    <select id="rc-correo-adjuntar" class="form-select form-select-sm">
                        <option value="pdf" selected>Solo PDF</option>
                        <option value="excel">Solo Excel</option>
                        <option value="ambos">PDF y Excel</option>
                    </select>
                </div>
                <small class="text-muted">Se enviará el estado de cuenta de este cliente/proveedor con el período y el documento filtrados.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="btn-enviar-correo-reporte" onclick="window.RC_enviarCorreo()">
                    <i class="bi bi-send me-1"></i> Enviar
                </button>
            </div>
        </div>
    </div>
</div>

<?php // Ventana «Personalizar reporte» (solo administradores; sale vacía para el resto).
echo \App\Helpers\ColumnasReporte::modal($rutaModulo); ?>

<script>
    const RUTA_MODULO = "<?php echo $rutaModulo; ?>";
</script>
<script src="<?php echo BASE_URL; ?>/js/modulos/reporte_cartera.js?v=<?= asset_ver('/js/modulos/reporte_cartera.js') ?>"></script>
