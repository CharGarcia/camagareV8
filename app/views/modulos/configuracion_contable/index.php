<?php

/** @var string $titulo */
/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $asientosTipo */

$base = BASE_URL;
?>

<style>
    .config-scroll {
        max-height: calc(100dvh - 300px);
        overflow-y: auto;
    }

    .config-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #f8f9fa;
    }

    .table-interactiva td {
        vertical-align: middle !important;
    }

    /* Forzar que el acordeón y la tabla no corten el autocompletado flotante */
    .table-responsive,
    .accordion,
    .accordion-item,
    .accordion-collapse,
    .accordion-body {
        overflow: visible !important;
    }

    /* Sugerencias flotantes de autocompletado en celdas de tablas */
    .autocomplete-celda {
        position: relative;
    }

    .sugerencias-flotantes {
        position: absolute;
        width: 100%;
        max-height: 180px;
        overflow-y: auto;
        z-index: 2200 !important;
        /* Estar por encima de todo */
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
        border: 1px solid #dee2e6;
        border-radius: 6px;
        background-color: #ffffff !important;
    }

    .sugerencias-flotantes button {
        text-align: left;
        font-size: 0.85rem;
    }

    /* Estilo premium de acordeón */
    .accordion-button:not(.collapsed) {
        background-color: rgba(13, 110, 253, 0.05);
        color: var(--bs-primary);
        box-shadow: none;
    }

    .accordion-button:focus {
        box-shadow: none;
        border-color: rgba(13, 110, 253, 0.25);
    }

    /* Tarjetas plegables de las reglas por entidad (una por fila, ver ASIENTOPROG_tarjetasDim).
       El chevron apunta hacia abajo cuando el panel está abierto y hacia la izquierda al plegarse. */
    [id^="dimCards_"] .card-header .btn .bi-chevron-down {
        transition: transform .2s ease;
    }

    [id^="dimCards_"] .card-header .btn.collapsed .bi-chevron-down {
        transform: rotate(-90deg);
    }

    [id^="dimCards_"] .card-header .btn:hover {
        background-color: rgba(13, 110, 253, 0.04);
    }
</style>

<!-- Cabecera de Página -->
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-sliders me-2 text-primary"></i> <?= htmlspecialchars($titulo) ?></h5>
</div>

<!-- Selector de Concepto y Botón de Acción -->
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-body p-4 bg-light bg-opacity-50">
        <div class="row g-3 align-items-end">
            <div class="col-md-6 col-lg-4">
                <label for="tipoAsientoSelector" class="form-label small fw-bold text-secondary mb-1">Seleccionar Tipo de Asiento</label>
                <select class="form-select form-select-sm border shadow-none" id="tipoAsientoSelector">
                    <option value="" disabled selected>-- Elija un Tipo de Asiento --</option>
                    <?php
                    // Los tipos cuyos módulos están todos apagados en «Módulos que contabilizan» no se
                    // listan; el JS reconstruye el selector al cambiar un interruptor (ASIENTOPROG_TIPOS).
                    $tiposAsientoSelector = [
                        'ventas_factura'             => 'Ventas con Factura',
                        'factura_reembolso'          => 'Factura de Reembolso',
                        'recibos_venta'              => 'Recibos de Venta',
                        'consignacion_venta'         => 'Consignaciones en Ventas',
                        'ajuste_inventario'          => 'Ajustes de Inventario',
                        'adquisiciones_compras'      => 'Adquisiciones de Compras/Servicios',
                        'adquisiciones_importacion'  => 'Importaciones',
                        'retenciones_venta'          => 'Retenciones en Venta',
                        'retenciones_compra'         => 'Retenciones en Compra',
                        'ingresos_egresos'           => 'Ingresos y Egresos',
                        'cobros_pagos'               => 'Cobros y Pagos',
                        'nomina'                     => 'Nómina',
                        'cierre_ejercicio'           => 'Cierre del Ejercicio',
                        'activos_fijos_alta'         => 'Activos Fijos - Alta',
                        'activos_fijos_depreciacion' => 'Activos Fijos - Depreciación',
                        'suscripciones_devengo'      => 'Suscripciones - Devengo',
                        'produccion'                 => 'Producción',
                    ];
                    // Tipos que la empresa no usa (sin registros en su módulo ni cuentas configuradas):
                    // se quitan también de ASIENTOPROG_TIPOS, así el JS no los vuelve a pintar.
                    $tiposAsientoSelector = array_diff_key($tiposAsientoSelector, array_flip($tiposSinUso ?? []));
                    $tiposInactivos = $tiposInactivos ?? [];
                    foreach ($tiposAsientoSelector as $tipoValor => $tipoEtiqueta):
                        if (in_array($tipoValor, $tiposInactivos, true)) { continue; } ?>
                    <option value="<?= htmlspecialchars($tipoValor) ?>"><?= htmlspecialchars($tipoEtiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="button" id="btnConfigurarAsientos" class="btn btn-primary btn-sm px-3 shadow-sm py-2 fw-medium text-nowrap" onclick="ASIENTOPROG_configurar()">
                    <i class="bi bi-sliders me-1"></i> Configurar
                </button>
            </div>
            <?php if (\App\Helpers\Permisos::puedeCrear('modulos/plan-cuentas')): ?>
            <div class="col-auto">
                <button type="button" class="btn btn-outline-primary btn-sm px-3 shadow-sm py-2 fw-medium text-nowrap" onclick="abrirModalCrearCuentaContable()">
                    <i class="bi bi-plus-circle me-1"></i> Crear Cuenta Contable
                </button>
            </div>
            <?php endif; ?>
            <div class="col-auto">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3 shadow-sm py-2 fw-medium text-nowrap" onclick="CONTAB_INT_abrir()"
                        title="Elegir qué módulos generan asientos contables automáticos en esta empresa">
                    <i class="bi bi-toggles me-1"></i> Módulos que contabilizan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Módulos que contabilizan (interruptor por empresa, ver ContabilidadInterruptorService) -->
<div class="modal fade" id="modalInterruptoresContables" tabindex="-1" aria-labelledby="modalInterruptoresContablesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="modalInterruptoresContablesLabel">
                    <i class="bi bi-toggles me-2 text-primary"></i>Módulos que contabilizan
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="text-muted small mb-3" style="line-height:1.5;">
                    Apaga un módulo si esta empresa <b>no quiere asientos automáticos</b> de sus documentos.
                    Los documentos que ya tienen asiento lo conservan y se siguen actualizando; los nuevos quedan sin asiento
                    y no aparecen como pendientes en Balance, Mayores ni Estados Financieros. Al volver a encenderlo, los
                    pendientes se contabilizan solos.
                </div>
                <div id="contabIntLista">
                    <div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php if (\App\Helpers\Permisos::puedeCrear('modulos/plan-cuentas')): ?>
    <?php require_once MVC_APP . '/views/partials/modal_crear_cuenta_contable.php'; ?>
<?php endif; ?>

<!-- Panel de Configuración en Acordeones (Oculto por defecto) -->
<div id="seccionAcordeones" style="display: none;" class="mb-4">

    <div class="mb-3 bg-light p-3 rounded-3 shadow-sm border">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h6 class="fw-bold mb-0 text-dark" id="conceptoSeleccionadoTitulo">
                <i class="bi bi-gear-fill text-primary me-1"></i> Configuración del Concepto
            </h6>
            <?php if (!empty($perm['crear'])): ?>
                <!-- Solo en Recibos de Venta (ASIENTOPROG_copiarFacturaARecibo, configuracion_contable_modal.js) -->
                <button type="button" id="btnCopiarFacturaARecibo" class="btn btn-outline-primary btn-sm ms-auto" style="display:none;"
                        title="Usar en Recibos de Venta las mismas cuentas configuradas en Facturas de Venta"
                        data-puede-igualar="<?= (!empty($perm['actualizar']) && !empty($perm['eliminar'])) ? '1' : '0' ?>"
                        onclick="ASIENTOPROG_copiarFacturaARecibo()">
                    <i class="bi bi-files me-1"></i>Copiar configuración de Facturas de Venta
                </button>
            <?php endif; ?>
        </div>
        <!-- Ayuda «Cómo funciona» propia de cada tipo de asiento (App\Helpers\AyudaConfiguracionContable).
             Se dibujan todas ocultas; ASIENTOPROG_mostrarAyuda() deja visible la del tipo elegido. -->
        <?= \App\Helpers\AyudaConfiguracionContable::paneles() ?>
    </div>

    <!-- Productos/servicios sin categoría o marca cuando el tipo se contabiliza por ellas (ASIENTOPROG_renderSinClasificacion) -->
    <div id="avisoSinClasificacion" class="mb-1" style="display:none"></div>

    <div class="accordion shadow-sm rounded-3 overflow-hidden" id="acordeonConfiguracion">

        <!-- ACORDEÓN 1: CONFIGURACIÓN GENERAL -->
        <div class="accordion-item border-0">
            <h2 class="accordion-header" id="headingGeneral">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseGeneral" aria-expanded="false" aria-controls="collapseGeneral">
                    <i class="bi bi-globe me-2 text-primary"></i> 1. Configuración General (Por Defecto)
                </button>
            </h2>
            <div id="collapseGeneral" class="accordion-collapse collapse" aria-labelledby="headingGeneral" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body p-0 border-top bg-white">
                    <!-- Solo Nómina: cuántos asientos genera el rol mensual (asientos_preferencia_empresa,
                         ASIENTOPROG_cargarMetodoNomina en configuracion_contable_modal.js) -->
                    <div id="metodoAsientoNomina" class="px-3 pt-3 pb-2 border-bottom" style="display:none;">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="small fw-bold text-dark"><i class="bi bi-journal-text me-1 text-primary"></i>Asiento de los empleados con esta configuración General:</span>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Asiento del rol mensual">
                                <input type="radio" class="btn-check" name="metodo_asiento_nomina" id="metodoNominaGeneral" value="general" autocomplete="off"
                                       <?= empty($perm['actualizar']) ? 'disabled' : '' ?>>
                                <label class="btn btn-outline-primary" for="metodoNominaGeneral"><i class="bi bi-file-earmark-text me-1"></i>Un solo asiento para todos</label>
                                <input type="radio" class="btn-check" name="metodo_asiento_nomina" id="metodoNominaPorEmpleado" value="por_empleado" autocomplete="off"
                                       <?= empty($perm['actualizar']) ? 'disabled' : '' ?>>
                                <label class="btn btn-outline-primary" for="metodoNominaPorEmpleado"><i class="bi bi-files me-1"></i>Un asiento por cada empleado</label>
                            </div>
                        </div>
                        <div class="text-muted mt-1" style="font-size:0.72rem;">
                            Aplica solo a los empleados que usan estas cuentas generales. Un empleado con cuentas personalizadas (Reglas por Empleado)
                            siempre genera su propio asiento con sus cuentas, sin importar esta opción. Rige para los roles que se contabilicen desde ahora.
                        </div>
                    </div>
                    <!-- Vista de dos columnas (Debe | Haber): ventas, compras y demás conceptos con naturaleza fija -->
                    <div id="dosColumnasGeneral" class="p-3" style="display:none;">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="border rounded-3 h-100">
                                    <div class="fw-bold small px-3 py-2 d-flex align-items-center gap-2" style="background:#E6F1FB; color:#0C447C; border-top-left-radius:0.45rem; border-top-right-radius:0.45rem;"><i class="bi bi-arrow-down-right"></i> Debe</div>
                                    <div id="colDebeGeneral"></div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="border rounded-3 h-100">
                                    <div class="fw-bold small px-3 py-2 d-flex align-items-center gap-2" style="background:#FAEEDA; color:#633806; border-top-left-radius:0.45rem; border-top-right-radius:0.45rem;"><i class="bi bi-arrow-up-right"></i> Haber</div>
                                    <div id="colHaberGeneral"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Tabla clásica (retenciones en venta y otros conceptos de doble cuenta) -->
                    <div class="table-responsive" id="tablaGeneralWrap">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light" id="theadConfiguracionGeneral">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 15%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 10%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyConfiguracionGeneral">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== DIMENSIONES (FASE A): Cliente (ventas) / Proveedor (compras) / Tarifa IVA (ambos). Visibilidad controlada por JS según el tipo de asiento. ===== -->

        <!-- POR CLIENTE (ventas) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemCliente" style="display:none;">
            <h2 class="accordion-header" id="headingClientes">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseClientes" aria-expanded="false" aria-controls="collapseClientes" onclick="ASIENTOPROG_cargarDim('cliente')">
                    <i class="bi bi-people me-2 text-primary"></i> Reglas por Clientes
                </button>
            </h2>
            <div id="collapseClientes" class="accordion-collapse collapse" aria-labelledby="headingClientes" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de reglas: nombre · cuentas principales · acciones (ASIENTOPROG_cargarTabla). -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_cliente" autocomplete="off" placeholder="Buscar cliente por nombre o identificaci&oacute;n...">
                        </div>
                        <select id="dim_anio_cliente" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de ventas">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <span class="small text-muted ms-auto" id="dimTablaContador_cliente"></span>
                    </div>
                    <div id="dimCards_cliente"></div>
                    <div id="dimTablaPag_cliente" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR EMPLEADO (nómina) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemEmpleado" style="display:none;">
            <h2 class="accordion-header" id="headingEmpleados">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseEmpleados" aria-expanded="false" aria-controls="collapseEmpleados" onclick="ASIENTOPROG_cargarDim('empleado')">
                    <i class="bi bi-person-badge me-2 text-primary"></i> Reglas por Empleado
                </button>
            </h2>
            <div id="collapseEmpleados" class="accordion-collapse collapse" aria-labelledby="headingEmpleados" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'empleado')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-person-plus-fill me-1"></i> Cuentas espec&iacute;ficas por Empleado</h6>
                            <small class="text-muted">Las cuentas asignadas aqu&iacute; sobreescriben las cuentas generales de n&oacute;mina para ese empleado.</small>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Empleado</label>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <div class="position-relative" style="flex:1 1 240px; min-width:220px; max-width:420px;">
                                    <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_empleado" placeholder="Escriba nombre o c&eacute;dula..." autocomplete="off" required>
                                    <input type="hidden" id="dim_id_empleado" required>
                                    <div class="list-group sugerencias-flotantes" id="dim_sug_empleado" style="display: none;"></div>
                                </div>
                                <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" onclick="ASIENTOPROG_abrirModalEntidades('empleado')">
                                    <i class="bi bi-people me-1"></i> Empleados activos
                                </button>
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-center">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-plus-lg me-1"></i> Agregar</button>
                        </div>
                    </form>
                    <div class="row g-2" id="dimCards_empleado"></div>
                </div>
            </div>
        </div>

        <!-- POR PROVEEDOR (compras) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemProveedor" style="display:none;">
            <h2 class="accordion-header" id="headingProveedores">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseProveedores" aria-expanded="false" aria-controls="collapseProveedores" onclick="ASIENTOPROG_cargarDim('proveedor')">
                    <i class="bi bi-truck me-2 text-primary"></i> Reglas por Proveedores
                </button>
            </h2>
            <div id="collapseProveedores" class="accordion-collapse collapse" aria-labelledby="headingProveedores" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de proveedores con compras: nombre · cuenta del Subtotal · acciones.
                         «Personalizar asiento contable» despliega las demás cuentas debajo de la fila.
                         La pinta ASIENTOPROG_tablaProveedores() (configuracion_contable_modal.js). -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_proveedor" autocomplete="off" placeholder="Buscar proveedor por nombre o RUC...">
                        </div>
                        <select id="dim_anio_proveedor" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de compras">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <button type="button" class="btn btn-outline-success btn-sm text-nowrap" onclick="ASIENTOPROG_abrirSugerenciasProveedor()" title="Proveedores sin cuentas que compran lo mismo que un proveedor ya configurado">
                            <i class="bi bi-lightbulb me-1"></i> Sugerencias
                            <span class="badge bg-success ms-1 d-none" id="sugProvContador"></span>
                        </button>
                        <span class="small text-muted ms-auto" id="dimTablaContador_proveedor"></span>
                    </div>
                    <div id="dimCards_proveedor"></div>
                    <div id="dimTablaPag_proveedor" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR PRODUCTO / SERVICIO (ventas y compras) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemProducto" style="display:none;">
            <h2 class="accordion-header" id="headingProductos">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseProductos" aria-expanded="false" aria-controls="collapseProductos" onclick="ASIENTOPROG_cargarDim('producto')">
                    <i class="bi bi-box-seam me-2 text-primary"></i> Reglas por Productos / Servicios
                </button>
            </h2>
            <div id="collapseProductos" class="accordion-collapse collapse" aria-labelledby="headingProductos" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de reglas: nombre · cuentas principales · acciones (ASIENTOPROG_cargarTabla). -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_producto" autocomplete="off" placeholder="Buscar producto o &iacute;tem...">
                        </div>
                        <select id="dim_anio_producto" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de movimientos">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <span class="small text-muted ms-auto" id="dimTablaContador_producto"></span>
                    </div>
                    <div id="dimCards_producto"></div>
                    <div id="dimTablaPag_producto" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR PALABRA CLAVE (solo compras): descripción de la línea con ciertas palabras → cuentas de la regla.
             Diseño: docs/diseno/reglas-palabra-clave.md · JS: configuracion_contable_palabra_clave.js -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemPalabraClave" style="display:none;">
            <h2 class="accordion-header" id="headingPalabraClave">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePalabraClave" aria-expanded="false" aria-controls="collapsePalabraClave" onclick="ASIENTOPROG_cargarDim('palabra_clave')">
                    <i class="bi bi-fonts me-2 text-primary"></i> Reglas por Palabra Clave
                </button>
            </h2>
            <div id="collapsePalabraClave" class="accordion-collapse collapse" aria-labelledby="headingPalabraClave" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <div class="small text-muted mb-2">
                        <i class="bi bi-info-circle me-1"></i>
                        Si la descripci&oacute;n de una l&iacute;nea de compra contiene <b>alguna</b> de las palabras de una regla
                        (palabra completa, sin importar may&uacute;sculas ni tildes), esa l&iacute;nea usa las cuentas de la regla.
                        Orden: &iacute;tem exacto &rarr; palabra clave &rarr; categor&iacute;a &rarr; marca &rarr; General.
                        Una regla <b>con proveedor</b> se aplica aunque ese proveedor tenga cuentas propias.
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_palabra_clave" autocomplete="off" placeholder="Buscar regla o palabra...">
                        </div>
                        <select id="dim_anio_palabra_clave" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de las compras con que se cuenta la cobertura">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <button type="button" class="btn btn-primary btn-sm" onclick="PCLAVE_abrir(0)"><i class="bi bi-plus-lg me-1"></i>Nueva regla</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="PCLAVE_abrirSugerencias()" title="Palabras que se repiten en sus compras y, si las hay, la cuenta a la que ya van"><i class="bi bi-lightbulb me-1"></i>Sugerencias</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="PCLAVE_abrirSinRegla()" title="Descripciones de compras que hoy no toma ninguna regla (van a la cuenta General o quedan sin cuenta)"><i class="bi bi-list-check me-1"></i>&Iacute;tems sin regla</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="PCLAVE_abrirProbar()"><i class="bi bi-chat-square-text me-1"></i>Probar texto</button>
                        <span class="small text-muted ms-auto" id="dimTablaContador_palabra_clave"></span>
                    </div>
                    <div id="dimCards_palabra_clave"></div>
                    <div id="dimTablaPag_palabra_clave" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR CATEGORÍA (ventas y compras) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemCategoria" style="display:none;">
            <h2 class="accordion-header" id="headingCategorias">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCategorias" aria-expanded="false" aria-controls="collapseCategorias" onclick="ASIENTOPROG_cargarDim('categoria')">
                    <i class="bi bi-tags me-2 text-primary"></i> Reglas por Categor&iacute;as
                </button>
            </h2>
            <div id="collapseCategorias" class="accordion-collapse collapse" aria-labelledby="headingCategorias" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de reglas: nombre · cuentas principales · acciones (ASIENTOPROG_cargarTabla). -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_categoria" autocomplete="off" placeholder="Buscar categor&iacute;a...">
                        </div>
                        <select id="dim_anio_categoria" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de movimientos">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <span class="small text-muted ms-auto" id="dimTablaContador_categoria"></span>
                    </div>
                    <div id="dimCards_categoria"></div>
                    <div id="dimTablaPag_categoria" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR MARCA (ventas y compras) -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemMarca" style="display:none;">
            <h2 class="accordion-header" id="headingMarcas">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMarcas" aria-expanded="false" aria-controls="collapseMarcas" onclick="ASIENTOPROG_cargarDim('marca')">
                    <i class="bi bi-bookmark-star me-2 text-primary"></i> Reglas por Marcas
                </button>
            </h2>
            <div id="collapseMarcas" class="accordion-collapse collapse" aria-labelledby="headingMarcas" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de reglas: nombre · cuentas principales · acciones (ASIENTOPROG_cargarTabla). -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="input-group input-group-sm" style="max-width:420px;">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="dimTablaBuscar_marca" autocomplete="off" placeholder="Buscar marca...">
                        </div>
                        <select id="dim_anio_marca" class="form-select form-select-sm" style="width:auto;" title="A&ntilde;o de movimientos">
                            <option value="">Todos los a&ntilde;os</option>
                        </select>
                        <span class="small text-muted ms-auto" id="dimTablaContador_marca"></span>
                    </div>
                    <div id="dimCards_marca"></div>
                    <div id="dimTablaPag_marca" class="d-flex justify-content-center align-items-center gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <!-- POR TIPO DE PRODUCCIÓN (Bien / Servicio) — Ventas con Factura (y Notas de Crédito) y Recibos de Venta -->
        <div class="accordion-item border-0 border-top dim-accordion-fase-a" id="accItemTipoProduccion" style="display:none;">
            <h2 class="accordion-header" id="headingTipoProduccion">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTipoProduccion" aria-expanded="false" aria-controls="collapseTipoProduccion" onclick="ASIENTOPROG_cargarDim('tipo_produccion')">
                    <i class="bi bi-box-seam me-2 text-primary"></i> Reglas por Tipo de Producci&oacute;n (Bien / Servicio)
                </button>
            </h2>
            <div id="collapseTipoProduccion" class="accordion-collapse collapse" aria-labelledby="headingTipoProduccion" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-3">
                    <!-- Tabla de reglas con las dos filas fijas, Bien y Servicio (ASIENTOPROG_cargarTabla). -->
                    <div class="small text-muted mb-2">
                        <i class="bi bi-info-circle me-1"></i>
                        Se aplica seg&uacute;n la clasificaci&oacute;n Bien/Servicio del producto de cada l&iacute;nea. Solo se usa cuando esa l&iacute;nea no resolvi&oacute; cuenta por Producto, Categor&iacute;a ni Marca.
                    </div>
                    <div id="dimCards_tipo_produccion"></div>
                </div>
            </div>
        </div>

        <!--
        ========================================================================
        ACORDEONES DE DIMENSIONES ESPECÍFICAS (DESACTIVADOS TEMPORALMENTE)
        ========================================================================
        ACORDEÓN 2: POR CLIENTES
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingClientes">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseClientes" aria-expanded="false" aria-controls="collapseClientes" onclick="ASIENTOPROG_cargarDim('cliente')">
                    <i class="bi bi-people me-2 text-primary"></i> 2. Reglas por Clientes
                </button>
            </h2>
            <div id="collapseClientes" class="accordion-collapse collapse" aria-labelledby="headingClientes" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'cliente')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-person-plus-fill me-1"></i> Nueva Asociación por Cliente</h6>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Buscar Cliente</label>
                            <div class="position-relative">
                                <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_cliente" placeholder="Escriba nombre o RUC del cliente..." autocomplete="off" required>
                                <input type="hidden" id="dim_id_cliente" required>
                                <div class="list-group sugerencias-flotantes" id="dim_sug_cliente" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="row g-3" id="inputsDinamicos_cliente">
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-save me-1"></i> Guardar Asociación</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2">Cliente</th>
                                    <th class="py-2">Concepto / Referencia</th>
                                    <th class="py-2">Cuenta Contable Asignada</th>
                                    <th class="text-center py-2" style="width: 15%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDim_cliente">
                                <tr><td colspan="4" class="text-center py-3 text-muted">No se han registrado asociaciones para clientes.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        ACORDEÓN 3: POR PRODUCTOS
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingProductos">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseProductos" aria-expanded="false" aria-controls="collapseProductos" onclick="ASIENTOPROG_cargarDim('producto')">
                    <i class="bi bi-box-seam me-2 text-primary"></i> 3. Reglas por Productos
                </button>
            </h2>
            <div id="collapseProductos" class="accordion-collapse collapse" aria-labelledby="headingProductos" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'producto')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Nueva Asociación por Producto</h6>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Buscar Producto</label>
                            <div class="position-relative">
                                <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_producto" placeholder="Escriba código o nombre del producto..." autocomplete="off" required>
                                <input type="hidden" id="dim_id_producto" required>
                                <div class="list-group sugerencias-flotantes" id="dim_sug_producto" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="row g-3" id="inputsDinamicos_producto">
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-save me-1"></i> Guardar Asociación</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2">Producto</th>
                                    <th class="py-2">Concepto / Referencia</th>
                                    <th class="py-2">Cuenta Contable Asignada</th>
                                    <th class="text-center py-2" style="width: 15%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDim_producto">
                                <tr><td colspan="4" class="text-center py-3 text-muted">No se han registrado asociaciones para productos.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        ACORDEÓN 4: POR CATEGORÍAS
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingCategorias">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCategorias" aria-expanded="false" aria-controls="collapseCategorias" onclick="ASIENTOPROG_cargarDim('categoria')">
                    <i class="bi bi-tags me-2 text-primary"></i> 4. Reglas por Categorías
                </button>
            </h2>
            <div id="collapseCategorias" class="accordion-collapse collapse" aria-labelledby="headingCategorias" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'categoria')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-tag-fill me-1"></i> Nueva Asociación por Categoría</h6>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Buscar Categoría</label>
                            <div class="position-relative">
                                <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_categoria" placeholder="Escriba nombre de la categoría..." autocomplete="off" required>
                                <input type="hidden" id="dim_id_categoria" required>
                                <div class="list-group sugerencias-flotantes" id="dim_sug_categoria" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="row g-3" id="inputsDinamicos_categoria">
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-save me-1"></i> Guardar Asociación</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2">Categoría</th>
                                    <th class="py-2">Concepto / Referencia</th>
                                    <th class="py-2">Cuenta Contable Asignada</th>
                                    <th class="text-center py-2" style="width: 15%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDim_categoria">
                                <tr><td colspan="4" class="text-center py-3 text-muted">No se han registrado asociaciones para categorías.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        ACORDEÓN 5: POR MARCAS
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingMarcas">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMarcas" aria-expanded="false" aria-controls="collapseMarcas" onclick="ASIENTOPROG_cargarDim('marca')">
                    <i class="bi bi-bookmark-star me-2 text-primary"></i> 5. Reglas por Marcas
                </button>
            </h2>
            <div id="collapseMarcas" class="accordion-collapse collapse" aria-labelledby="headingMarcas" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'marca')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-bookmark-star-fill me-1"></i> Nueva Asociación por Marca</h6>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Buscar Marca</label>
                            <div class="position-relative">
                                <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_marca" placeholder="Escriba nombre de la marca..." autocomplete="off" required>
                                <input type="hidden" id="dim_id_marca" required>
                                <div class="list-group sugerencias-flotantes" id="dim_sug_marca" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="row g-3" id="inputsDinamicos_marca">
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-save me-1"></i> Guardar Asociación</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2">Marca</th>
                                    <th class="py-2">Concepto / Referencia</th>
                                    <th class="py-2">Cuenta Contable Asignada</th>
                                    <th class="text-center py-2" style="width: 15%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDim_marca">
                                <tr><td colspan="4" class="text-center py-3 text-muted">No se han registrado asociaciones para marcas.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        ACORDEÓN 6: POR TARIFA DE IVA
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingIvas">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseIvas" aria-expanded="false" aria-controls="collapseIvas" onclick="ASIENTOPROG_cargarDim('iva')">
                    <i class="bi bi-percent me-2 text-primary"></i> 6. Reglas por Tarifas de IVA
                </button>
            </h2>
            <div id="collapseIvas" class="accordion-collapse collapse" aria-labelledby="headingIvas" data-bs-parent="#acordeonConfiguracion">
                <div class="accordion-body bg-white p-4">
                    <form onsubmit="ASIENTOPROG_agregarDim(event, 'iva')" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-3 border shadow-sm">
                        <div class="col-12 mb-2 border-bottom pb-2">
                            <h6 class="text-primary mb-0 fw-bold"><i class="bi bi-percent me-1"></i> Nueva Asociación por Tarifa IVA</h6>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label small fw-bold text-muted mb-1"><i class="bi bi-search me-1"></i> Buscar Tarifa IVA</label>
                            <div class="position-relative">
                                <input type="text" class="form-control form-control-sm bg-white text-dark" id="dim_search_iva" placeholder="Escriba nombre de tarifa o porcentaje..." autocomplete="off" required>
                                <input type="hidden" id="dim_id_iva" required>
                                <div class="list-group sugerencias-flotantes" id="dim_sug_iva" style="display: none;"></div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <div class="row g-3" id="inputsDinamicos_iva">
                            </div>
                        </div>
                        <div class="col-12 mt-4 text-end">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm"><i class="bi bi-save me-1"></i> Guardar Asociación</button>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2">Tarifa IVA</th>
                                    <th class="py-2">Concepto / Referencia</th>
                                    <th class="py-2">Cuenta Contable Asignada</th>
                                    <th class="text-center py-2" style="width: 15%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyDim_iva">
                                <tr><td colspan="4" class="text-center py-3 text-muted">No se han registrado asociaciones para tarifas de IVA.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        -->

    </div>

    <!--
    ========================================================================
    ACORDEONES EXCLUSIVOS DE INGRESOS Y EGRESOS
    Se arman desde el módulo "Opciones de Ingreso/Egreso". Solo visibles cuando
    el tipo de asiento seleccionado es "Ingresos y Egresos".
    ========================================================================
    -->
    <div id="acordeonIngresoEgreso" class="accordion shadow-sm rounded-3 overflow-hidden" style="display: none;">

        <!-- ACORDEÓN: INGRESOS -->
        <div class="accordion-item border-0">
            <h2 class="accordion-header" id="headingOpcIngresos">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOpcIngresos" aria-expanded="false" aria-controls="collapseOpcIngresos">
                    <i class="bi bi-arrow-down-left-circle me-2 text-success"></i> Ingresos <span class="badge ms-2" style="background:#FAEEDA; color:#633806; font-weight:500;">Haber</span>
                </button>
            </h2>
            <div id="collapseOpcIngresos" class="accordion-collapse collapse" aria-labelledby="headingOpcIngresos" data-bs-parent="#acordeonIngresoEgreso">
                <div class="accordion-body p-0 border-top bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 20%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 5%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyOpcIngresos">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ACORDEÓN: EGRESOS -->
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingOpcEgresos">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOpcEgresos" aria-expanded="false" aria-controls="collapseOpcEgresos">
                    <i class="bi bi-arrow-up-right-circle me-2 text-danger"></i> Egresos <span class="badge ms-2" style="background:#E6F1FB; color:#0C447C; font-weight:500;">Debe</span>
                </button>
            </h2>
            <div id="collapseOpcEgresos" class="accordion-collapse collapse" aria-labelledby="headingOpcEgresos" data-bs-parent="#acordeonIngresoEgreso">
                <div class="accordion-body p-0 border-top bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 20%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 5%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyOpcEgresos">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!--
    ========================================================================
    ACORDEONES EXCLUSIVOS DE COBROS Y PAGOS
    Se arman desde el módulo "Formas de Cobros y Pagos". Solo visibles cuando
    el tipo de asiento seleccionado es "Cobros y Pagos".
    ========================================================================
    -->
    <div id="acordeonCobroPago" class="accordion shadow-sm rounded-3 overflow-hidden" style="display: none;">

        <!-- ACORDEÓN: COBROS -->
        <div class="accordion-item border-0">
            <h2 class="accordion-header" id="headingFormaCobros">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFormaCobros" aria-expanded="false" aria-controls="collapseFormaCobros">
                    <i class="bi bi-cash-coin me-2 text-success"></i> Cobros <span class="badge ms-2" style="background:#E6F1FB; color:#0C447C; font-weight:500;">Debe</span>
                </button>
            </h2>
            <div id="collapseFormaCobros" class="accordion-collapse collapse" aria-labelledby="headingFormaCobros" data-bs-parent="#acordeonCobroPago">
                <div class="accordion-body p-0 border-top bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 20%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 5%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyFormaCobros">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ACORDEÓN: PAGOS -->
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingFormaPagos">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFormaPagos" aria-expanded="false" aria-controls="collapseFormaPagos">
                    <i class="bi bi-credit-card-2-back me-2 text-danger"></i> Pagos <span class="badge ms-2" style="background:#FAEEDA; color:#633806; font-weight:500;">Haber</span>
                </button>
            </h2>
            <div id="collapseFormaPagos" class="accordion-collapse collapse" aria-labelledby="headingFormaPagos" data-bs-parent="#acordeonCobroPago">
                <div class="accordion-body p-0 border-top bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 20%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 5%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyFormaPagos">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ACORDEÓN: CHEQUES POSFECHADOS (cuentas puente, ChequePosfechadoService) -->
        <div class="accordion-item border-0 border-top">
            <h2 class="accordion-header" id="headingChequesPosfechados">
                <button class="accordion-button collapsed fw-bold py-3 px-4 text-dark bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseChequesPosfechados" aria-expanded="false" aria-controls="collapseChequesPosfechados">
                    <i class="bi bi-calendar2-week me-2 text-warning"></i> Cheques posfechados <span class="badge ms-2 bg-secondary bg-opacity-10 text-secondary fw-normal">Opcional</span>
                </button>
            </h2>
            <div id="collapseChequesPosfechados" class="accordion-collapse collapse" aria-labelledby="headingChequesPosfechados" data-bs-parent="#acordeonCobroPago">
                <div class="accordion-body p-0 border-top bg-white">
                    <div class="small text-muted px-4 py-2 border-bottom" style="line-height:1.5;">
                        Un cheque con fecha posterior a la del ingreso o egreso no va a Bancos: queda en esta cuenta hasta
                        que se registra su <b>Fecha Banco</b> en Conciliación Bancaria, que genera el asiento de cobro.
                        Aplica a los ingresos y egresos con fecha desde el día en que se asigna la cuenta; lo anterior se
                        ajusta con asientos manuales. Sin cuenta, los cheques siguen yendo directo a Bancos.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle table-interactiva">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-2" style="width: 20%">Concepto</th>
                                    <th class="py-2" style="width: 25%">Detalle</th>
                                    <th class="py-2" style="width: 20%">Tipo Cuenta</th>
                                    <th class="text-center py-2" style="width: 10%">Naturaleza</th>
                                    <th class="py-2" style="width: 20%">Cuenta Contable</th>
                                    <th class="text-center py-2" style="width: 5%">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyChequesPosfechados">
                                <!-- Filas dinámicas cargadas por JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Modal: Proveedores con compras -->
<div class="modal fade" id="modalProveedoresCompras" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:540px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0" id="modalEntidadesTitulo"><i class="bi bi-card-list me-1 text-primary"></i> Entidades</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="text" id="modalProvSearch" class="form-control form-control-sm mb-2" placeholder="Filtrar..." autocomplete="off">
                <div class="small text-muted mb-2"><i class="bi bi-check-circle-fill text-success"></i> = ya tiene cuentas asignadas en esta regla.</div>
                <div id="modalProvLista" class="list-group list-group-flush small"></div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Sugerencias de cuentas por proveedor (compran lo mismo que otro ya configurado) -->
<div class="modal fade" id="modalSugerenciasProveedor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:900px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-lightbulb me-1 text-success"></i> Sugerencias de cuentas por proveedor <span id="sugProvAnio"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Proveedores <b>sin cuentas propias</b> que compran los mismos &iacute;tems que un proveedor <b>ya configurado</b>.
                    Cada sugerencia indica <b>por qu&eacute;</b> (qu&eacute; &iacute;tems compran igual y el % de coincidencia) y
                    <b>qu&eacute; cuentas tiene</b> el proveedor de origen. Si otros proveedores tambi&eacute;n coinciden, puede elegir de cu&aacute;l copiar.
                    <b>Asignar</b> copia esas cuentas; despu&eacute;s puede ajustarlas en su tarjeta.
                </div>
                <input type="text" id="sugProvFiltro" class="form-control form-control-sm mb-2" placeholder="Filtrar por proveedor, &iacute;tem o cuenta..." autocomplete="off">
                <div id="sugProvLista" class="list-group list-group-flush small"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-success btn-sm d-none" id="sugProvAsignarTodas"><i class="bi bi-check2-all me-1"></i> Asignar las visibles</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Información de adquisiciones del proveedor -->
<div class="modal fade" id="modalItemsProveedor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:560px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-box-seam me-1 text-primary"></i> Informaci&oacute;n de adquisiciones <span id="modalItemsProvNombre" class="text-muted fw-normal ms-1"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="modalItemsBody"></div>
        </div>
    </div>
</div>

<!-- Modal: Asignar categoría o marca a un producto del aviso de productos sin clasificar
     (ASIENTOPROG_abrirClasificacion, configuracion_contable_modal.js) -->
<div class="modal fade" id="modalClasificacionProducto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-tag me-1 text-primary"></i> <span id="clasifTitulo">Asignar categoría</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="clasifProducto"></div>
                <label for="clasifValor" class="form-label small mb-1 d-block" id="clasifEtiqueta">Categoría</label>
                <select id="clasifValor" class="form-select form-select-sm"></select>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="clasifGuardar"><i class="bi bi-check2 me-1"></i> Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Regla por palabra clave (PCLAVE_abrir, configuracion_contable_palabra_clave.js) -->
<div class="modal fade" id="modalPalabraClave" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:900px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-fonts me-1 text-primary"></i> <span id="pclaveTitulo">Nueva regla por palabra clave</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="pclaveId" value="0">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="pclaveNombre" class="form-label small mb-1 d-block">Nombre <span class="text-danger">*</span></label>
                        <input type="text" id="pclaveNombre" class="form-control form-control-sm" maxlength="120" placeholder="Ej.: Combustibles" autocomplete="off">
                    </div>
                    <div class="col-md-4 position-relative">
                        <label for="pclaveProveedor" class="form-label small mb-1 d-block">Solo para el proveedor (opcional)</label>
                        <input type="text" id="pclaveProveedor" class="form-control form-control-sm" placeholder="Todos los proveedores" autocomplete="off">
                        <input type="hidden" id="pclaveIdProveedor" value="">
                        <div class="list-group sugerencias-flotantes" id="pclaveProveedor_sug" style="display:none;"></div>
                    </div>
                    <div class="col-md-2">
                        <label for="pclavePrioridad" class="form-label small mb-1 d-block" title="Si dos reglas coinciden con la misma línea, gana el número menor">Prioridad</label>
                        <input type="number" id="pclavePrioridad" class="form-control form-control-sm" min="1" max="999" value="100">
                    </div>
                    <div class="col-12">
                        <label for="pclavePalabrasInput" class="form-label small mb-1 d-block">Palabras (coincide si aparece <b>alguna</b>) <span class="text-danger">*</span></label>
                        <div class="form-control form-control-sm d-flex flex-wrap gap-1 align-items-center" id="pclavePalabras" style="min-height:31px;">
                            <input type="text" id="pclavePalabrasInput" class="border-0 flex-grow-1" style="outline:none; min-width:160px; font-size:.8rem;" placeholder="Escriba una palabra o frase y presione Enter o coma" autocomplete="off">
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="pclaveExcluirInput" class="form-label small mb-1 d-block">Excluir (no aplica si aparece alguna)</label>
                        <div class="form-control form-control-sm d-flex flex-wrap gap-1 align-items-center" id="pclaveExcluir" style="min-height:31px;">
                            <input type="text" id="pclaveExcluirInput" class="border-0 flex-grow-1" style="outline:none; min-width:160px; font-size:.8rem;" placeholder="Ej.: aceite" autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-6 position-relative" id="pclaveCuentaCol">
                        <label for="pclaveCuenta" class="form-label small mb-1 d-block">Cuenta de Subtotal / Gasto (opcional)</label>
                        <input type="text" id="pclaveCuenta" class="form-control form-control-sm" placeholder="Las demás cuentas se ponen en la tabla" autocomplete="off">
                        <input type="hidden" id="pclaveIdCuenta" value="">
                        <div class="list-group sugerencias-flotantes" id="pclaveCuenta_sug" style="display:none;"></div>
                    </div>
                </div>
                <hr class="my-2">
                <div class="d-flex align-items-center gap-2 mb-2 border-bottom">
                    <ul class="nav nav-tabs border-0 small" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link active py-1 px-2" id="pclaveTabPrevia" data-bs-toggle="tab" data-bs-target="#pclavePanePrevia" role="tab">
                                <i class="bi bi-eye me-1"></i>Vista previa
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link py-1 px-2" id="pclaveTabSinRegla" data-bs-toggle="tab" data-bs-target="#pclavePaneSinRegla" role="tab"
                                    title="Descripciones de compras que hoy no toma ninguna regla: van a la cuenta General o quedan sin cuenta">
                                <i class="bi bi-list-check me-1"></i>&Iacute;tems sin regla <span class="badge bg-secondary bg-opacity-25 text-dark fw-normal" id="pclaveSinReglaCont"></span>
                            </button>
                        </li>
                    </ul>
                    <button type="button" class="btn btn-outline-info btn-sm py-0 ms-auto mb-1 d-none" id="pclaveVerProv" style="font-size:.75rem;"
                            title="Lista de proveedores de la regla tal como est&aacute; guardada (los cambios sin guardar no se reflejan)">
                        <i class="bi bi-truck me-1"></i>Ver proveedores
                    </button>
                </div>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="pclavePanePrevia" role="tabpanel">
                        <div class="small text-muted mb-1" id="pclavePreviaResumen"></div>
                        <div id="pclavePrevia" class="small"></div>
                    </div>
                    <div class="tab-pane fade" id="pclavePaneSinRegla" role="tabpanel">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <div class="input-group input-group-sm" style="max-width:280px;">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input type="search" class="form-control" id="pclaveSrBuscar" autocomplete="off" placeholder="Buscar en la descripci&oacute;n...">
                            </div>
                            <div class="form-check form-check-inline small mb-0">
                                <input class="form-check-input" type="checkbox" id="pclaveSrSoloPend" checked>
                                <label class="form-check-label" for="pclaveSrSoloPend">Ocultar los que ya toma esta regla</label>
                            </div>
                        </div>
                        <div class="small text-muted mb-1" id="pclaveSrResumen"></div>
                        <div class="small text-muted mb-1" style="font-size:.72rem;">
                            Clic en una palabra: la agrega a <b>Palabras</b>. <i class="bi bi-slash-circle"></i>: la agrega a <b>Excluir</b>.
                            <i class="bi bi-plus-lg"></i> agrega la descripci&oacute;n completa como frase.
                        </div>
                        <div id="pclaveSrLista" class="small"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-danger btn-sm me-auto d-none" id="pclaveEliminar"><i class="bi bi-trash me-1"></i>Eliminar</button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="pclaveGuardar"><i class="bi bi-check2 me-1"></i>Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Sugerencias de reglas por palabra clave (PCLAVE_abrirSugerencias). Solo datos de la empresa actual. -->
<div class="modal fade" id="modalPalabraClaveSugerencias" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:860px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-lightbulb me-1 text-primary"></i> Sugerencias de reglas por palabra clave</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">
                    Palabras que se repiten en sus compras cuyas l&iacute;neas hoy van a la cuenta General.
                    La cuenta probable sale solo de lo que esta empresa ya configur&oacute; o contabiliz&oacute;.
                    <b>Crear regla</b> abre la ventana de la regla ya llena: revise la vista previa antes de guardar.
                </div>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <div class="input-group input-group-sm" style="max-width:280px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="pclaveSugBuscar" autocomplete="off" placeholder="Filtrar palabra...">
                    </div>
                    <span class="small text-muted" id="pclaveSugAnio"></span>
                    <button type="button" class="btn btn-link btn-sm ms-auto d-none" id="pclaveSugMostrarOcultas"></button>
                </div>
                <div id="pclaveSugRes" class="small"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ítems sin regla por palabra clave (PCLAVE_abrirSinRegla). Lo que hoy va a la General o queda sin cuenta. -->
<div class="modal fade" id="modalPalabraClaveSinRegla" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:900px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-list-check me-1 text-primary"></i> &Iacute;tems sin regla</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">
                    Descripciones de sus compras y liquidaciones que hoy <b>no toma ninguna regla</b>: no tienen regla de &iacute;tem,
                    no las toma una regla por palabra clave y su proveedor no tiene cuentas propias, as&iacute; que van a la cuenta General
                    (o quedan sin cuenta). Elija palabras con un clic y pulse <b>Crear regla</b>.
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="input-group input-group-sm" style="max-width:280px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="pclaveSrvBuscar" autocomplete="off" placeholder="Buscar en la descripci&oacute;n...">
                    </div>
                    <span class="small text-muted" id="pclaveSrvResumen"></span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-1 mb-2 p-2 border rounded-2 bg-light" id="pclaveSrvElegidasBox">
                    <span class="small fw-semibold me-1">Palabras elegidas:</span>
                    <span id="pclaveSrvElegidas" class="small text-muted">ninguna</span>
                    <button type="button" class="btn btn-primary btn-sm ms-auto" id="pclaveSrvCrear" disabled><i class="bi bi-plus-lg me-1"></i>Crear regla</button>
                </div>
                <div id="pclaveSrvLista" class="small"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: proveedores a los que se aplica una regla por palabra clave (PCLAVE_verProveedores) -->
<div class="modal fade" id="modalPalabraClaveProveedores" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:980px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-truck me-1 text-primary"></i> <span id="pclaveProvTitulo">Proveedores de la regla</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">
                    Proveedores con l&iacute;neas de compra o liquidaci&oacute;n que tienen alguna de las palabras de la regla,
                    y en cu&aacute;ntas de esas l&iacute;neas la regla pone sus cuentas al contabilizar. Si no se aplica, dice por qu&eacute;.
                </div>
                <div id="pclaveProvVista">
                <div id="pclaveProvResumen" class="small mb-2"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="input-group input-group-sm" style="max-width:300px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="pclaveProvBuscar" autocomplete="off" placeholder="Buscar proveedor o RUC...">
                    </div>
                    <select class="form-select form-select-sm" id="pclaveProvFiltro" style="width:auto;">
                        <option value="">Todos</option>
                        <option value="aplica">Se aplica</option>
                        <option value="parcial">Se aplica en parte</option>
                        <option value="no">No se aplica</option>
                    </select>
                    <span class="small text-muted ms-auto" id="pclaveProvCuenta"></span>
                </div>
                <div id="pclaveProvRes" class="small"></div>
                </div>
                <!-- «Aplicar a compras ya contabilizadas»: vista previa de los asientos que se rehacen -->
                <div id="pclaveAplVista" class="d-none small"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-warning btn-sm me-auto" id="pclaveAplAbrir"
                        title="Rehacer, con la configuración de hoy, el asiento de las compras ya contabilizadas que esta regla toma (antes muestra qué cambia)">
                    <i class="bi bi-arrow-repeat me-1"></i>Aplicar a compras ya contabilizadas
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm me-auto d-none" id="pclaveAplVolver"><i class="bi bi-arrow-left me-1"></i>Volver a proveedores</button>
                <button type="button" class="btn btn-warning btn-sm d-none" id="pclaveAplConfirmar"><i class="bi bi-arrow-repeat me-1"></i>Rehacer asientos</button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Probar texto contra las reglas (PCLAVE_abrirProbar) -->
<div class="modal fade" id="modalPalabraClaveProbar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:640px;">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="bi bi-chat-square-text me-1 text-primary"></i> Probar texto</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">Escriba la descripci&oacute;n de una l&iacute;nea de compra (y, si quiere, el proveedor) para ver qu&eacute; cuenta usar&iacute;a cada concepto y por qu&eacute;.</div>
                <div class="row g-2 mb-2">
                    <div class="col-md-7">
                        <label for="pclaveProbarTexto" class="form-label small mb-1 d-block">Descripci&oacute;n</label>
                        <input type="text" id="pclaveProbarTexto" class="form-control form-control-sm" placeholder="Ej.: GASOLINA EXTRA" autocomplete="off">
                    </div>
                    <div class="col-md-5 position-relative">
                        <label for="pclaveProbarProv" class="form-label small mb-1 d-block">Proveedor (opcional)</label>
                        <input type="text" id="pclaveProbarProv" class="form-control form-control-sm" placeholder="Cualquiera" autocomplete="off">
                        <input type="hidden" id="pclaveProbarIdProv" value="">
                        <div class="list-group sugerencias-flotantes" id="pclaveProbarProv_sug" style="display:none;"></div>
                    </div>
                </div>
                <div id="pclaveProbarRes" class="small"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary btn-sm" id="pclaveProbarBtn"><i class="bi bi-search me-1"></i>Probar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.BASE_URL = '<?= $base ?>';
    // Permiso de actualizar en Productos: habilita «Asignar» en el aviso de productos sin categoría/marca.
    window.ASIENTOPROG_PUEDE_CLASIFICAR = <?= !empty($puedeClasificarProductos) ? 'true' : 'false' ?>;
    // Reglas por palabra clave: solo con el SQL database/2026-12-10_reglas_palabra_clave.sql aplicado.
    window.ASIENTOPROG_PALABRA_CLAVE = <?= !empty($palabraClaveDisponible) ? 'true' : 'false' ?>;
    // Sección a abrir al llegar desde el aviso de asientos pendientes (viaja en sesión, no en la URL).
    window.ASIENTOPROG_ABRIR = <?= json_encode($abrirSeccion ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    // Catálogo completo del selector de tipo de asiento, para reconstruirlo al encender/apagar módulos.
    window.ASIENTOPROG_TIPOS = <?= json_encode($tiposAsientoSelector, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>

<script src="<?= $base ?>/js/modulos/configuracion_contable_modal.js?v=<?= asset_ver('/js/modulos/configuracion_contable_modal.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/configuracion_contable_interruptores.js?v=<?= asset_ver('/js/modulos/configuracion_contable_interruptores.js') ?>"></script>
<script src="<?= $base ?>/js/modulos/configuracion_contable_palabra_clave.js?v=<?= asset_ver('/js/modulos/configuracion_contable_palabra_clave.js') ?>"></script>
