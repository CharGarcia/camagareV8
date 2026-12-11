<?php

/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $vistaConfig */

// 1. Forzar vistaConfig de proveedores para ocultar pestañas correctamente
$vistaConfigProv = \App\Helpers\PreferenciasHelper::getPreferenciasVista('proveedores');
// Renderizar estilos específicos de proveedores con ID único
echo \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfigProv, 'estiloVistaPestanasProv');

// 2. Forzar permisos de proveedores para las insignias de Información
// Usar el helper canónico (y no reimplementar la resolución a mano): antes esto
// llamaba a getIdSubmoduloPorRutaMvc() (SINGULAR), que solo mira la PRIMERA fila
// de submodulos_menu con esa ruta. Si "Proveedores" cuelga de más de un menú y
// el permiso del usuario quedó asignado en la fila que no es la primera, esto
// se ocultaba aunque el usuario sí tuviera el permiso marcado en
// /config/permisos-modulos. Permisos::porRuta() ya prueba TODAS las filas con
// esa ruta antes de darlo por sin permiso (ver PermisoSubmodulo::getIdsSubmoduloPorRutaMvc()).
$permProv = $perm ?? [];
if (($rutaModulo ?? '') !== 'modulos/proveedores') {
    $permProv = \App\Helpers\Permisos::porRuta('modulos/proveedores');
}

$urlBaseProvShared = BASE_URL . '/modulos/proveedores';

// Pestañas de consulta (Transacciones / Estado de cuenta / Anticipos): se pintan solo
// si el usuario puede ver el módulo de donde salen esos datos. Las rutas viven en el
// controlador, que valida lo mismo en cada endpoint. Además, al abrir la ficha el
// componente oculta las que ESE proveedor no tenga (consultasDisponiblesAjax).
$provVerTransacciones = \App\Helpers\Permisos::puedeVerAlguna(\App\controllers\modulos\ProveedoresController::RUTAS_TRANSACCIONES);
$provVerEstadoCuenta  = \App\Helpers\Permisos::puedeVerAlguna(\App\controllers\modulos\ProveedoresController::RUTAS_ESTADO_CUENTA);
$provVerAnticipos     = \App\Helpers\Permisos::puedeVerAlguna(\App\controllers\modulos\ProveedoresController::RUTAS_ANTICIPOS);

// Pestaña «Contable»: las reglas por proveedor de Configuración Contable, editadas desde la
// ficha. Se pinta solo si el usuario puede ver ese módulo; guardar/quitar cuentas exige además
// crear/eliminar allí (los endpoints de configuracion-contable lo validan igual).
$provVerContable = \App\Helpers\Permisos::puedeVer('modulos/configuracion-contable');

// Cargar Leaflet solo una vez (evitar duplicado si ya lo cargó modal_cliente)
if (!defined('LEAFLET_LOADED')) {
    define('LEAFLET_LOADED', true);
    echo '<link rel="stylesheet" href="' . rtrim(BASE_URL, '/') . '/vendor/leaflet/leaflet.css">';
    echo '<script src="' . rtrim(BASE_URL, '/') . '/vendor/leaflet/leaflet.js"></script>';
}
?>
<!-- Modal Proveedor -->
<div class="modal fade" id="modalProveedor" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="z-index: 1060;">
    <?php // Sin modal-dialog-scrollable a propósito: así el cuerpo no lleva barra vertical
          // propia. Si el contenido no cabe en la pantalla, scrollea el modal completo, igual
          // que en Facturas de Venta, Compras o Empleados. ?>
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <form method="POST" action="<?= $urlBaseProvShared ?>/store" id="prov_formProveedor" novalidate>
                <div class="modal-header bg-light py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-truck text-primary me-2"></i>
                        <span id="prov_tituloModal">Nuevo Proveedor</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-0">
                    <input type="hidden" name="id" id="prov_id" value="">

                    <!-- Pestañas -->
                    <style>
                        #tabsProveedor .nav-link {
                            padding: 6px 9px;
                            font-size: 0.8rem;
                            white-space: nowrap;
                        }
                        #tabsProveedor .nav-link i {
                            font-size: 0.85rem;
                        }
                    </style>
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 flex-nowrap tab-pestaña" id="tabsProveedor" role="tablist">
                            <li class="nav-item" role="presentation">
                                <a class="nav-link active" id="prov-tab-general-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-general" href="#prov-tab-general" role="tab" title="General"><i class="bi bi-person-vcard me-1"></i> General</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-comercial-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-comercial" href="#prov-tab-comercial" role="tab" title="Comercial"><i class="bi bi-shop me-1"></i> Comercial</a>
                            </li>
                            <?php if ($provVerTransacciones): ?>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link" id="prov-tab-transacciones-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-transacciones" href="#prov-tab-transacciones" role="tab" title="Productos y servicios comprados a este proveedor"><i class="bi bi-cart3 me-1"></i> Transacciones</a>
                                </li>
                            <?php endif; ?>
                            <?php if ($provVerEstadoCuenta): ?>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link" id="prov-tab-estado-cuenta-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-estado-cuenta" href="#prov-tab-estado-cuenta" role="tab" title="Estado de cuenta e historial de pagos"><i class="bi bi-journal-text me-1"></i> Estado de cuenta</a>
                                </li>
                            <?php endif; ?>
                            <?php if ($provVerAnticipos): ?>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link" id="prov-tab-anticipos-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-anticipos" href="#prov-tab-anticipos" role="tab" title="Anticipos entregados y saldo a favor"><i class="bi bi-wallet2 me-1"></i> Anticipos</a>
                                </li>
                            <?php endif; ?>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-banco-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-banco" href="#prov-tab-banco" role="tab" title="Banco"><i class="bi bi-bank me-1"></i> Banco</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-retenciones-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-retenciones" href="#prov-tab-retenciones" role="tab" title="Retenciones"><i class="bi bi-percent me-1"></i> Retenciones</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-pagos-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-pagos" href="#prov-tab-pagos" role="tab" title="Pagos"><i class="bi bi-cash-coin me-1"></i> Pagos</a>
                            </li>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-sri-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-sri" href="#prov-tab-sri" role="tab" title="SRI"><i class="bi bi-file-earmark-text me-1"></i> SRI</a>
                            </li>
                            <?php if ($provVerContable): ?>
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link" id="prov-tab-contable-btn" data-bs-toggle="tab" data-bs-target="#prov-tab-contable" href="#prov-tab-contable" role="tab" title="Cuentas contables del asiento de este proveedor"><i class="bi bi-journal-bookmark me-1"></i> Contable</a>
                                </li>
                            <?php endif; ?>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" id="prov-tab-ubicacion-btn" data-bs-toggle="tab" data-bs-target="#prov-pane-ubicacion" href="#prov-pane-ubicacion" role="tab" title="Ubicación"><i class="bi bi-geo-alt-fill me-1"></i> Ubicación</a>
                            </li>
                            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                            <?= \App\Helpers\InformacionRegistro::boton('prov') ?>
                        </ul>
                        <div class="pb-1 flex-shrink-0">
                            <?php
                            $pestanasConfigProv = ['prov-tab-comercial' => 'Comercial'];
                            if ($provVerTransacciones) {
                                $pestanasConfigProv['prov-tab-transacciones'] = 'Transacciones';
                            }
                            if ($provVerEstadoCuenta) {
                                $pestanasConfigProv['prov-tab-estado-cuenta'] = 'Estado de cuenta';
                            }
                            if ($provVerAnticipos) {
                                $pestanasConfigProv['prov-tab-anticipos'] = 'Anticipos';
                            }
                            $pestanasConfigProv += [
                                'prov-tab-banco'      => 'Banco',
                                'prov-tab-retenciones'=> 'Retenciones',
                                'prov-tab-pagos'      => 'Pagos',
                                'prov-tab-sri'        => 'SRI',
                            ];
                            if ($provVerContable) {
                                $pestanasConfigProv['prov-tab-contable'] = 'Contable';
                            }
                            $pestanasConfigProv['prov-pane-ubicacion'] = 'Ubicación';
                            $pestanasConfigProv += \App\Helpers\InformacionRegistro::pestanaConfigurable('prov');
                            echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfigProv, $vistaConfigProv ?? [], 'proveedores');
                            ?>
                        </div>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top px-3 py-3" id="tabsProveedorContent" style="overflow: visible !important;">
                        <!-- Pestaña Información (solo lectura) -->
                        <?= \App\Helpers\InformacionRegistro::panel('prov', 'modulos/proveedores', 'prov_id') ?>

                        <!-- Pestaña General -->
                        <div class="tab-pane fade show active" id="prov-tab-general" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold d-flex align-items-center">Tipo ID * <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('proveedores', 'prov_tipo_id', 'tipo_id_proveedor') ?></label>
                                    <select class="form-select form-select-sm" name="tipo_id_proveedor" id="prov_tipo_id" required>
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label for="prov_identificacion" class="form-label small fw-bold d-flex justify-content-between align-items-center" style="margin-bottom: 0.5rem;">
                                        <span>Identificación *</span>
                                        <span id="prov_sriBadge" class="badge d-none"></span>
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control form-control-sm" name="identificacion" id="prov_identificacion" required maxlength="30" autocomplete="off" placeholder="RUC/Cédula">
                                        <span class="input-group-text bg-white px-2 d-none" id="prov_sriSpinnerWrap">
                                            <div class="spinner-border spinner-border-sm text-primary" role="status">
                                                <span class="visually-hidden">Consultando...</span>
                                            </div>
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold d-flex align-items-center">Estado <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('proveedores', 'prov_status', 'status') ?></label>
                                    <!-- El valor real (1/0) viaja en el oculto: lo leen la estrella de
                                         favorito y el guardado. El interruptor solo lo refleja. -->
                                    <input type="hidden" name="status" id="prov_status" value="1">
                                    <div class="form-check form-switch mb-0 d-flex align-items-center" style="min-height:31px">
                                        <input class="form-check-input" type="checkbox" id="prov_status_switch" checked>
                                        <label class="form-check-label small fw-semibold ms-2" for="prov_status_switch">
                                            <i class="bi bi-check-circle text-success me-1"></i>Activo
                                        </label>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-bold">Razón Social *</label>
                                    <input type="text" class="form-control form-control-sm" name="razon_social" id="prov_razon" required maxlength="200" autocomplete="off">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-bold">Nombre Comercial</label>
                                    <input type="text" class="form-control form-control-sm" name="nombre_comercial" id="prov_nombre_comercial" maxlength="200" autocomplete="off">
                                </div>
                                <div class="col-md-9">
                                    <label for="prov_email" class="form-label small fw-bold">Correo Electrónico <small class="text-muted fw-normal">(separados por coma)</small></label>
                                    <input type="text" class="form-control form-control-sm" name="email" id="prov_email" maxlength="150" autocomplete="off" placeholder="Ej: info@proveedor.com, ventas@proveedor.com">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Teléfono/Celular</label>
                                    <input type="text" class="form-control form-control-sm" name="telefono" id="prov_telefono" maxlength="50" autocomplete="off">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-bold">Dirección</label>
                                    <input type="text" class="form-control form-control-sm" name="direccion" id="prov_direccion" maxlength="255" autocomplete="off">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold d-flex align-items-center">Tipo de Empresa <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('proveedores', 'prov_tipo_empresa', 'tipo_empresa') ?></label>
                                    <select class="form-select form-select-sm" name="tipo_empresa" id="prov_tipo_empresa"></select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold d-flex align-items-center">Provincia <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('proveedores', 'prov_provincia', 'provincia') ?></label>
                                    <select class="form-select form-select-sm" name="provincia" id="prov_provincia">
                                        <option value="">-- Seleccione --</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Ciudad</label>
                                    <select class="form-select form-select-sm" name="ciudad" id="prov_ciudad">
                                        <option value="">-- Seleccione Provincia --</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Pestaña Comercial -->
                        <div class="tab-pane fade" id="prov-tab-comercial" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Días de Crédito / Plazo</label>
                                    <input type="number" step="1" min="0" max="<?= \App\Helpers\PlazoCredito::MAX_DIAS ?>" title="Máximo <?= \App\Helpers\PlazoCredito::MAX_DIAS ?> días (10 años)" class="form-control form-control-sm" name="plazo" id="prov_plazo" value="0">
                                </div>

                                <!-- Resumen Comercial (Lectura) -->
                                <div class="col-12 mt-4">
                                    <h6 class="small fw-bold text-primary mb-3 border-bottom pb-2">
                                        <i class="bi bi-graph-up me-2"></i>Resumen Comercial
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 fw-normal ms-1">Solo lectura</span>
                                    </h6>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Documentos Recibidos</label>
                                    <input type="text" class="form-control form-control-sm fw-medium text-end bg-light" id="stat_documentos" readonly tabindex="-1" value="0">
                                    <div class="form-text text-muted" style="font-size: 10px;">Compras, notas de crédito/débito y liquidaciones.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Total Compras</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light">$</span>
                                        <input type="text" class="form-control form-control-sm fw-medium text-end bg-light" id="stat_total" readonly tabindex="-1" value="0.00">
                                    </div>
                                    <div class="form-text text-muted" style="font-size: 10px;">Neto: facturas y liquidaciones − NC + ND.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Por Pagar</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light">$</span>
                                        <input type="text" class="form-control form-control-sm fw-medium text-end text-danger bg-light" id="stat_por_pagar" readonly tabindex="-1" value="0.00">
                                    </div>
                                    <div class="form-text text-muted" style="font-size: 10px;">Saldo pendiente (incluye saldos iniciales).</div>
                                </div>
                            </div>
                        </div>

                        <?php if ($provVerTransacciones || $provVerEstadoCuenta || $provVerAnticipos): ?>
                            <?php
                            // Pestañas Transacciones, Estado de cuenta y Anticipos: HTML compartido con la ficha de clientes
                            $fichaConsultas = [
                                'prefijo'       => 'prov',
                                'transacciones' => $provVerTransacciones ? 'prov-tab-transacciones' : null,
                                'estado_cuenta' => $provVerEstadoCuenta ? 'prov-tab-estado-cuenta' : null,
                                'anticipos'     => $provVerAnticipos ? 'prov-tab-anticipos' : null,
                                'vista_documento' => true, // botón «Por documento» (detalle del documento con un clic)
                                'textos'        => [
                                    'sin_guardar_trx' => 'Guarde el proveedor para ver los productos y servicios que se le han comprado.',
                                    'sin_guardar_ec'  => 'Guarde el proveedor para ver su estado de cuenta.',
                                    'sin_guardar_ant' => 'Guarde el proveedor para ver sus anticipos.',
                                    'ant_generado'    => 'ENTREGADO',
                                    'ant_aplicado'    => 'APLICADO A PAGOS',
                                    'ant_saldo'       => 'SALDO A FAVOR',
                                    'ant_nota'        => 'Saldo a favor = anticipos entregados menos lo ya aplicado a pagos.',
                                    'nota_trx'        => 'Compras y liquidaciones de compra; las notas de crédito restan.',
                                    'cargos'          => 'COMPRAS Y CARGOS',
                                    'pagos'           => 'PAGOS (EGRESOS)',
                                    'otros'           => 'RETENCIONES Y NC',
                                    'saldo'           => 'SALDO POR PAGAR',
                                    'filtro_pagos'    => 'Historial de pagos',
                                    'ayuda_pago'      => 'Haga clic en un pago para ver su egreso.',
                                ],
                            ];
                            include MVC_APP . '/views/partials/ficha_consultas.php';
                            ?>
                        <?php endif; ?>

                        <!-- Pestaña Banco -->
                        <div class="tab-pane fade" id="prov-tab-banco" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Banco</label>
                                    <select class="form-select form-select-sm" name="id_banco" id="prov_banco"></select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Tipo Cuenta</label>
                                    <select class="form-select form-select-sm" name="tipo_cta" id="prov_tipo_cta">
                                        <option value="">-- Seleccione --</option>
                                        <option value="1">Ahorros</option>
                                        <option value="2">Corriente</option>
                                        <option value="3">Virtual</option>
                                        <option value="4">Otro</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Número de Cuenta</label>
                                    <input type="text" class="form-control form-control-sm" name="numero_cta" id="prov_numero_cta" maxlength="50" autocomplete="off">
                                </div>
                            </div>
                        </div>



                        <!-- Pestaña Pagos -->
                        <div class="tab-pane fade" id="prov-tab-pagos" role="tabpanel">
                            <div class="alert alert-secondary bg-light border-0 small mb-3">
                                <i class="bi bi-info-circle me-1"></i> Determine la forma de pago por defecto y el rango de monto para auto generar pagos al registrar compras.
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Forma de pago predeterminada</label>
                                    <select class="form-select form-select-sm" name="id_forma_pago_predeterminada" id="prov_forma_pago">
                                        <option value="">- Seleccione forma de pago -</option>
                                    </select>
                                </div>
                                <div class="col-md-6 d-none" id="prov_div_op_bancaria">
                                    <label class="form-label small fw-bold text-dark"><i class="bi bi-bank me-1"></i>Operación bancaria predeterminada</label>
                                    <select class="form-select form-select-sm bg-warning bg-opacity-10 border-warning border-opacity-25" name="tipo_operacion_bancaria_predeterminada" id="prov_tipo_operacion_bancaria">
                                        <option value="">- Seleccione -</option>
                                        <option value="TRANSFERENCIA">Transferencia</option>
                                        <option value="DEPOSITO">Depósito</option>
                                        <option value="DEBITO">Débito</option>
                                        <option value="CHEQUE">Cheque</option>
                                    </select>
                                </div>

                                <!-- Rango de monto para auto generar el pago -->
                                <div class="col-12">
                                    <label class="form-label small fw-bold mb-1"><i class="bi bi-rulers me-1"></i>Rango de monto para auto generar pago</label>
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light border-secondary-subtle" style="min-width:118px;">Mayor o igual a</span>
                                                <span class="input-group-text bg-light border-secondary-subtle">$</span>
                                                <input type="number" step="0.01" min="0" class="form-control form-control-sm border-secondary-subtle" name="monto_minimo_auto_pago" id="prov_monto_minimo" placeholder="0.00" autocomplete="off">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light border-secondary-subtle" style="min-width:118px;">Menor o igual a</span>
                                                <span class="input-group-text bg-light border-secondary-subtle">$</span>
                                                <input type="number" step="0.01" min="0" class="form-control form-control-sm border-secondary-subtle" name="monto_maximo_auto_pago" id="prov_monto_maximo" placeholder="0.00" autocomplete="off">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-text text-muted" style="font-size: 10px;">
                                        Deje un campo vacío (o en 0) para no aplicar ese límite. El pago automático solo se genera si el total del documento cae dentro del rango.
                                    </div>
                                </div>

                                <!-- Información del pago con cheque (solo cuando la operación bancaria es CHEQUE) -->
                                <div class="col-12 d-none" id="prov_div_cheque">
                                    <div class="p-2 bg-white border rounded shadow-sm">
                                        <div class="small fw-bold text-primary mb-2"><i class="bi bi-card-checklist me-1"></i>Pago con cheque</div>
                                        <ul class="small text-muted mb-0 ps-3">
                                            <li>
                                                <span class="fw-bold">N° de cheque:</span>
                                                se asignará automáticamente el consecutivo siguiente al último cheque emitido con esta forma de pago.
                                            </li>
                                            <li>
                                                <span class="fw-bold">Fecha de cobro:</span>
                                                fecha de emisión del documento de compra + los <em>Días de Crédito</em> de la pestaña Comercial
                                                <span id="prov_cheque_plazo_txt" class="fw-bold text-dark"></span>.
                                            </li>
                                        </ul>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-bold"><i class="bi bi-tags me-1"></i>Concepto de egreso predeterminado</label>
                                    <select class="form-select form-select-sm bg-light" id="prov_id_egreso_concepto" disabled>
                                        <option value="">-- Seleccione --</option>
                                    </select>
                                    <input type="hidden" name="id_egreso_concepto_predeterminado" id="prov_id_egreso_concepto_hidden">
                                    <div class="form-text text-muted" style="font-size: 10px;">Concepto utilizado para generar el egreso.</div>
                                </div>

                                <?php if (\App\Helpers\Permisos::puedeCrear('modulos/egresos')): ?>
                                    <!-- Generación retroactiva de pagos (solo con forma de pago configurada) -->
                                    <div class="col-12 d-none" id="prov_div_pagos_pendientes">
                                        <div class="border-top pt-3">
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="prov_btnGenerarPagos" onclick="provGenerarPagosPendientes()">
                                                <i class="bi bi-cash-stack me-1"></i> Generar pagos pendientes
                                            </button>
                                            <div class="form-text text-muted" style="font-size: 10px;">
                                                Genera los egresos de las compras de este proveedor emitidas hasta hoy que aún no tienen pago registrado.
                                                Se te mostrará cuántos son antes de confirmar.
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Pestaña Retenciones -->
                        <div class="tab-pane fade" id="prov-tab-retenciones" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <div class="alert alert-info bg-opacity-10 border-0 py-2 small">
                                        <i class="bi bi-info-circle me-1"></i> Configure las retenciones predeterminadas para este proveedor. Se aplicarán automáticamente en las compras.
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Retención en la Fuente (Renta)</label>
                                    <div class="input-group input-group-sm mb-1 position-relative">
                                        <span class="input-group-text bg-light border-secondary-subtle"><i class="bi bi-search"></i></span>
                                        <input type="text" id="busqueda_retencion_renta" class="form-control shadow-none border-secondary-subtle" placeholder="Buscar retención renta..." autocomplete="off" oninput="buscarRetencionSRI(this, 'RENTA')" onkeydown="teclaRetencionSRI(event, 'RENTA')">
                                        <button type="button" class="btn btn-outline-danger" id="btn_quitar_retencion_renta" title="Quitar concepto de renta" onclick="quitarRetencionSRI('RENTA')"><i class="bi bi-x-lg"></i></button>
                                        <input type="hidden" name="id_retencion_renta" id="prov_id_retencion_renta">
                                        <div id="results_retencion_renta" class="ac-results d-none position-absolute w-100 bg-white border shadow-lg rounded-bottom" style="top: 100%; left: 0; z-index: 2000; max-height: 200px; overflow-y: auto;"></div>
                                    </div>
                                    <div class="form-text extra-small">Configuración de renta predeterminada. Use la <i class="bi bi-x-lg"></i> para quitarla.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold text-muted">Retención de IVA</label>
                                    <div class="input-group input-group-sm mb-1 position-relative">
                                        <span class="input-group-text bg-light border-secondary-subtle"><i class="bi bi-search"></i></span>
                                        <input type="text" id="busqueda_retencion_iva" class="form-control shadow-none border-secondary-subtle" placeholder="Buscar retención IVA..." autocomplete="off" oninput="buscarRetencionSRI(this, 'IVA')" onkeydown="teclaRetencionSRI(event, 'IVA')">
                                        <button type="button" class="btn btn-outline-danger" id="btn_quitar_retencion_iva" title="Quitar concepto de IVA" onclick="quitarRetencionSRI('IVA')"><i class="bi bi-x-lg"></i></button>
                                        <input type="hidden" name="id_retencion_iva" id="prov_id_retencion_iva">
                                        <div id="results_retencion_iva" class="ac-results d-none position-absolute w-100 bg-white border shadow-lg rounded-bottom" style="top: 100%; left: 0; z-index: 2000; max-height: 200px; overflow-y: auto;"></div>
                                    </div>
                                    <div class="form-text extra-small">Configuración de IVA predeterminada. Use la <i class="bi bi-x-lg"></i> para quitarla.</div>
                                </div>
                                <div class="col-md-6" id="prov_div_serie_retencion">
                                    <label class="form-label small fw-bold text-muted" for="prov_id_punto_emision_retencion">Serie de la retención</label>
                                    <select name="id_punto_emision_retencion" id="prov_id_punto_emision_retencion" class="form-select form-select-sm border-secondary-subtle">
                                        <option value="">— Primera serie con retenciones —</option>
                                    </select>
                                    <div class="form-text extra-small">Serie (establecimiento-punto) de la que sale la retención automática; su consecutivo es el de esa serie. Solo aparecen las series con el secuencial de «Retenciones de compras» configurado.</div>
                                </div>
                            </div>
                        </div>

                        <!-- Pestaña SRI -->
                        <div class="tab-pane fade" id="prov-tab-sri" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <div class="alert alert-light border py-2 small">
                                        <i class="bi bi-info-circle text-primary me-1"></i> Configure los parámetros de reporte del SRI para este proveedor.
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small fw-bold text-muted">Sustento Tributario Predeterminado</label>
                                    <select name="id_sustento_tributario" id="prov_id_sustento_tributario" class="form-select form-select-sm shadow-none border-secondary-subtle">
                                        <option value="">-- Seleccione Sustento --</option>
                                    </select>
                                    <div class="form-text extra-small">Este sustento se asignará por defecto al registrar compras de este proveedor.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold text-muted">Parte Relacionada</label>
                                    <select class="form-select form-select-sm shadow-none border-secondary-subtle" name="relacionado" id="prov_relacionado">
                                        <option value="0">No Relacionada</option>
                                        <option value="1">Sí (Parte Relacionada SRI)</option>
                                    </select>
                                    <div class="form-text extra-small">Se reporta en el anexo transaccional (ATS).</div>
                                </div>
                            </div>
                        </div>

                        <?php if ($provVerContable): ?>
                            <?php
                            // Pestaña CONTABLE: reglas por proveedor de Configuración Contable (componente compartido con clientes)
                            $fichaContable = [
                                'panel'           => 'prov-tab-contable',
                                'tipo_referencia' => 'proveedor',
                                'id_input'        => 'prov_id',
                                'nombre_input'    => 'prov_razon',
                                'modal'           => 'modalProveedor',
                                'evento'          => 'proveedorGuardado',
                                'entidad'         => 'el proveedor',
                                'sin_barra'       => true,
                                'rehacer'         => true,
                                'tipos'           => [
                                    'adquisiciones_compras' => 'Adquisiciones de Compras/Servicios (compras y liquidaciones)',
                                ],
                            ];
                            include MVC_APP . '/views/partials/ficha_contable.php';
                            ?>
                        <?php endif; ?>

                        <!-- Pestaña UBICACIÓN -->
                        <div class="tab-pane fade" id="prov-pane-ubicacion" role="tabpanel">
                            <!-- Inputs ocultos enviados con el formulario -->
                            <input type="hidden" name="latitud"  id="prov_latitud">
                            <input type="hidden" name="longitud" id="prov_longitud">

                            <div class="row g-2">
                                <!-- Estado de coordenadas -->
                                <div class="col-12 d-flex align-items-center gap-2 flex-wrap">
                                    <div id="prov_geo_coords_display" class="d-none small">
                                        <i class="bi bi-pin-map-fill text-success me-1"></i>
                                        <span id="prov_geo_lat_txt"></span>, <span id="prov_geo_lng_txt"></span>
                                        <span id="prov_geo_fecha_txt" class="text-muted ms-2" style="font-size:0.7rem;"></span>
                                    </div>
                                    <div id="prov_geo_no_coords" class="small text-muted">
                                        <i class="bi bi-geo-alt me-1"></i> Sin coordenadas registradas.
                                    </div>
                                </div>

                                <!-- Botones -->
                                <div class="col-12 d-flex gap-2 flex-wrap">
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="prov_btnGeocodificar" onclick="provGeocodificarDesdeAPI()">
                                        <i class="bi bi-search me-1"></i> Obtener desde dirección
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="prov_btnUsarGps" onclick="provUsarGps()">
                                        <i class="bi bi-crosshair2 me-1"></i> Usar mi ubicación (GPS)
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm d-none" id="prov_btnLimpiarCoordenadas" onclick="provLimpiarCoordenadas()">
                                        <i class="bi bi-x-circle me-1"></i> Limpiar
                                    </button>
                                </div>

                                <div class="col-12">
                                    <div id="prov_geo_alert" class="alert d-none py-1 px-2 small border-0 mb-0"></div>
                                </div>

                                <!-- Mapa -->
                                <div class="col-12">
                                    <div id="prov_mapa_proveedor" style="height:300px; border-radius:8px; border:1px solid #dee2e6; background:#f8f9fa; position:relative;">
                                        <div id="prov_mapa_placeholder" class="d-flex align-items-center justify-content-center h-100 text-muted small flex-column">
                                            <i class="bi bi-map fs-3 mb-1"></i>
                                            Use los botones para obtener la ubicación
                                        </div>
                                    </div>
                                    <div class="text-muted mt-1" style="font-size:0.7rem;">
                                        <i class="bi bi-info-circle me-1"></i> Puede arrastrar el marcador para ajustar la posición exacta.
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Replicar en otras empresas del usuario (solo si tiene 2+ empresas) -->
                    <div class="d-none border-top px-3 py-2 bg-light" id="prov_replicar_wrap">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="prov_replicar_toggle">
                            <label class="form-check-label small fw-bold" for="prov_replicar_toggle">
                                <i class="bi bi-building-fill-check me-1"></i>Aplicar también en otras empresas
                            </label>
                        </div>
                        <div class="d-none mt-2" id="prov_replicar_lista_wrap">
                            <div class="small text-muted mb-1">
                                Busque y agregue las empresas donde aplicar este proveedor. Si ya existe allí (misma identificación), no se duplica ni se sobrescribe.
                            </div>
                            <select class="form-select form-select-sm" id="prov_replicar_select" name="ids_empresa_destino[]" multiple></select>
                        </div>
                    </div>
                </div>

                <div class="modal-footer justify-content-between bg-light border-top p-2">
                    <div>
                        <?php if ($permProv['eliminar'] ?? true): ?>
                            <button type="button" class="btn btn-outline-danger btn-sm px-3 d-none" id="prov_btnEliminar" onclick="eliminarProveedor()">
                                <i class="bi bi-trash3 me-1"></i> Eliminar
                            </button>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                            <i class="fa-solid fa-xmark me-1"></i>Cerrar
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm px-4" id="prov_btnGuardar">
                            <i class="bi bi-check2-circle me-1"></i> Guardar
                        </button>
                    </div>
                </div>
            </form>

            <?php if ($permProv['eliminar'] ?? true): ?>
                <form id="formEliminar" method="POST" action="<?= $urlBaseProvShared ?>/delete" class="d-none">
                    <input type="hidden" name="id_eliminar" id="id_eliminar_input">
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
