<?php
/** @var array $perm */
/** @var string $rutaModulo */
/** @var array $vistaConfig */
/** @var array $bancos */

// 1. Forzar vistaConfig de empleados
$vistaConfigEmp = \App\Helpers\PreferenciasHelper::getPreferenciasVista('empleados');
echo \App\Helpers\PreferenciasHelper::renderEstilosPestanasOcultas($vistaConfigEmp, 'estiloVistaPestanasEmp');

// 2. Forzar permisos de empleados
// Usar el helper canónico (y no reimplementar la resolución a mano): antes esto
// llamaba a getIdSubmoduloPorRutaMvc() (SINGULAR), que solo mira la PRIMERA fila
// de submodulos_menu con esa ruta. Si "Empleados" cuelga de más de un menú y el
// permiso del usuario quedó asignado en la fila que no es la primera, esto se
// ocultaba aunque el usuario sí tuviera el permiso marcado en
// /config/permisos-modulos. Permisos::porRuta() ya prueba TODAS las filas con
// esa ruta antes de darlo por sin permiso (ver PermisoSubmodulo::getIdsSubmoduloPorRutaMvc()).
$permEmp = $perm ?? [];
if (($rutaModulo ?? '') !== 'modulos/empleados') {
    $permEmp = \App\Helpers\Permisos::porRuta('modulos/empleados');
}

$urlBaseEmpShared = BASE_URL . '/modulos/empleados';

// 3. Pestaña Vacaciones: sus datos y acciones son del módulo Vacaciones (endpoints de
// modulos/vacaciones), así que se rige por los permisos de ESE módulo, no por los de Empleados.
$permVacEmp = \App\Helpers\Permisos::porRuta('modulos/vacaciones');

// Sección "Vacaciones registradas" de esa pestaña. Se define aquí —después de
// $permVacEmp— porque la sección va dentro de la pestaña y su modal al final del
// archivo (fuera de este modal): los dos partials comparten esta configuración.
$vacacionesEmpleado = [
    'id'               => 'empVacRegistradas',
    'puede_crear'      => !empty($permVacEmp['crear']),
    'puede_actualizar' => !empty($permVacEmp['actualizar']),
    'puede_eliminar'   => !empty($permVacEmp['eliminar']),
    'meses'            => \App\models\CatalogoNovedades::MESES,
];

// 4. Pestaña Contable: las cuentas del asiento del rol de ESTE empleado (reglas por empleado de
// Configuración Contable, tipo 'nomina'). Se rige por los permisos de Configuración Contable (sus
// endpoints lo validan igual) y solo aparece si la empresa contabiliza Roles de Pago: a una empresa
// sin contabilidad no le aporta nada.
$empVerContable = false;
if (\App\Helpers\Permisos::puedeVer('modulos/configuracion-contable')) {
    try {
        $empVerContable = \App\Services\modulos\ContabilidadInterruptorService::crear()
            ->contabiliza((int) ($_SESSION['id_empresa'] ?? 0), 'roles_pago');
    } catch (\Throwable $e) {
        $empVerContable = true; // sin la tabla del interruptor, todo contabiliza
    }
}
?>
<style>
    /* Ancho del modal: un poco más angosto que modal-xl, pero suficiente para las pestañas */
    #modalEmpleado .modal-dialog { max-width: 1000px; }

    /* El diálogo NO lleva `modal-dialog-scrollable`: en escritorio se desplaza el
       modal completo (header, cuerpo y pie juntos), como el resto de modales del
       sistema —Factura de Venta, Clientes, Productos—, en vez de scrollear solo
       el interior. En móvil/tablet a pantalla completa, scripts.php agrega esa
       clase por su cuenta para pasar el scroll al cuerpo; eso no se toca. */

    /* Tooltip propio (amarillo). El `title` nativo no se puede colorear.
       El texto se pasa en data-tip; se muestra al pasar el mouse sobre el ícono.
       OJO: el contenedor debe ser un <span>, NO el <i> del ícono: Bootstrap Icons
       dibuja su glifo con ::before y la punta del globo lo dejaría vacío. */
    #modalEmpleado .cmg-tip { position: relative; cursor: help; display: inline-block; }
    /* El ícono va en el mismo amarillo del globo, para que se note dentro de la etiqueta. */
    #modalEmpleado .cmg-tip > i {
        color: #997404;
        background: #fff3cd;
        border: 1px solid #ffda6a;
        border-radius: 50%;
        width: 1.05rem;
        height: 1.05rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.68rem;
        line-height: 1;
        vertical-align: text-bottom;
    }
    #modalEmpleado .cmg-tip:hover > i { background: #ffe69c; }
    #modalEmpleado .cmg-tip::after {
        content: attr(data-tip);
        position: absolute;
        left: 0;
        top: calc(100% + 8px);
        z-index: 1090;
        width: 265px;
        white-space: normal;
        text-align: left;
        font-size: 0.72rem;
        font-weight: 500;
        font-style: normal;
        line-height: 1.3;
        letter-spacing: normal;
        text-transform: none;
        color: #664d03;
        background: #fff3cd;
        border: 1px solid #ffda6a;
        border-left: 4px solid #ffc107;
        border-radius: .375rem;
        padding: .45rem .6rem;
        box-shadow: 0 .3rem .75rem rgba(0, 0, 0, .18);
        opacity: 0;
        visibility: hidden;
        transition: opacity .12s ease-in-out;
        pointer-events: none;
    }
    /* Punta del globo */
    #modalEmpleado .cmg-tip::before {
        content: '';
        position: absolute;
        left: 6px;
        top: calc(100% + 3px);
        z-index: 1091;
        border: 5px solid transparent;
        border-bottom-color: #ffc107;
        opacity: 0;
        visibility: hidden;
        transition: opacity .12s ease-in-out;
        pointer-events: none;
    }
    #modalEmpleado .cmg-tip:hover::after,
    #modalEmpleado .cmg-tip:hover::before { opacity: 1; visibility: visible; }

    /* El ícono parpadea suavemente para llamar la atención. */
    #modalEmpleado .cmg-tip-alerta > i { animation: cmgTipPulso 1.6s ease-in-out infinite; }
    @keyframes cmgTipPulso { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
    /* Grilla estilo "detalle de factura" para Periodos y Rubros Fijos */
    #modalEmpleado .emp-grid th {
        font-size: 0.7rem !important;
        text-transform: uppercase;
        background-color: #f8f9fa;
        padding: 4px 8px !important;
    }
    #modalEmpleado .emp-grid td {
        padding: 0 !important;
        vertical-align: middle;
    }
    #modalEmpleado .input-emp {
        border: none;
        background: transparent;
        height: 30px !important;
        font-size: 0.82rem !important;
        padding: 2px 8px !important;
        border-radius: 0;
        box-shadow: none;
    }
    #modalEmpleado .input-emp:focus {
        background: #fff;
        box-shadow: inset 0 0 0 1px #0d6efd;
        outline: none;
    }
    #modalEmpleado .row-emp:hover {
        background-color: rgba(13, 110, 253, 0.03);
    }
    #modalEmpleado .emp-grid .remove-row {
        color: #dc3545;
        opacity: 0;
        transition: opacity 0.2s;
    }
    #modalEmpleado .emp-grid .row-emp:hover .remove-row {
        opacity: 1;
    }
</style>
<!-- Modal Empleado -->
<div class="modal fade" id="modalEmpleado" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="z-index: 1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <form id="formEmpleado" novalidate onsubmit="return false;">
                <div class="modal-header bg-light py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-badge-fill me-2 text-primary"></i>
                        <span id="tituloModal">Nuevo Empleado</span>
                    </h5>
                    <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="modalAlert" class="alert d-none mx-3 mt-3 mb-0 py-2 small shadow-sm border-0"></div>
                    <input type="hidden" name="id" id="emp_id" value="">

                    <!-- Barra de Acciones Superior -->
                    <div class="d-flex gap-1 align-items-center flex-wrap px-3 py-2 border-bottom bg-white">
                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnEmpPdf" onclick="window.imprimirEmpleadoPdf()" title="Imprimir ficha del empleado (PDF)">
                            <i class="bi bi-file-earmark-pdf"></i>
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm px-2" id="btnEmpExcel" onclick="window.exportarEmpleadoExcel()" title="Exportar Excel">
                            <i class="bi bi-file-earmark-excel"></i>
                        </button>
                    </div>

                    <!-- Pestañas -->
                    <div class="d-flex align-items-center bg-light px-3 pt-2">
                        <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="tabsEmpleado" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active py-2 small" id="tab-general-btn" data-bs-toggle="tab" href="#tab-general" role="tab"><i class="bi bi-person me-1"></i>General</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-laboral-btn" data-bs-toggle="tab" href="#tab-laboral" role="tab"><i class="bi bi-briefcase me-1"></i>Laboral</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-renta-btn" data-bs-toggle="tab" href="#tab-renta" role="tab" onclick="window.empIrCargar && window.empIrCargar()"><i class="bi bi-percent me-1"></i>Imp. Renta</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-puesto-btn" data-bs-toggle="tab" href="#tab-puesto" role="tab"><i class="bi bi-person-workspace me-1"></i>Puesto</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-financiera-btn" data-bs-toggle="tab" href="#tab-financiera" role="tab"><i class="bi bi-bank me-1"></i>Banco</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-periodos-btn" data-bs-toggle="tab" href="#tab-periodos" role="tab"><i class="bi bi-clock-history me-1"></i>Periodos</a>
                            </li>
                            <?php if (!empty($permVacEmp['ver'])): ?>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-vacaciones-btn" data-bs-toggle="tab" href="#tab-vacaciones" role="tab" onclick="window.empVacCargar && window.empVacCargar()"><i class="bi bi-umbrella me-1"></i>Vacaciones</a>
                            </li>
                            <?php endif; ?>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-rubros-btn" data-bs-toggle="tab" href="#tab-rubros" role="tab"><i class="bi bi-calculator me-1"></i>Rubros Fijos</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-horario-btn" data-bs-toggle="tab" href="#tab-horario" role="tab"><i class="bi bi-clock-history me-1"></i>Horario</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-credenciales-btn" data-bs-toggle="tab" href="#tab-credenciales" role="tab" onclick="window.empCredCargar && window.empCredCargar()"><i class="bi bi-person-vcard me-1"></i>Credenciales</a>
                            </li>
                            <?php if ($empVerContable): ?>
                            <li class="nav-item">
                                <a class="nav-link py-2 small" id="tab-contable-btn" data-bs-toggle="tab" data-bs-target="#tab-contable" href="#tab-contable" role="tab" title="Cuentas contables del asiento del rol de este empleado"><i class="bi bi-journal-bookmark me-1"></i>Contable</a>
                            </li>
                            <?php endif; ?>
                            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
                            <?= \App\Helpers\InformacionRegistro::boton('emp', 'py-2 small') ?>
                        </ul>
                        <div class="ms-auto pb-1">
                            <?php
                            $pestanasConfigEmp = [
                                'tab-laboral-btn' => 'Laboral',
                                'tab-renta-btn' => 'Imp. Renta',
                                'tab-puesto-btn' => 'Puesto',
                                'tab-financiera-btn' => 'Bancarios',
                                'tab-periodos-btn' => 'Historial',
                            ];
                            if (!empty($permVacEmp['ver'])) {
                                $pestanasConfigEmp['tab-vacaciones-btn'] = 'Vacaciones';
                            }
                            $pestanasConfigEmp['tab-rubros-btn'] = 'Rubros Fijos';
                            if ($empVerContable) {
                                $pestanasConfigEmp['tab-contable-btn'] = 'Contable';
                            }
                            $pestanasConfigEmp += \App\Helpers\InformacionRegistro::pestanaConfigurable('emp');
                            echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfigEmp, $vistaConfigEmp ?? [], 'empleados');
                            ?>
                        </div>
                    </div>
                    <div class="border-bottom bg-light mb-0"></div>

                    <div class="tab-content border-top px-3 py-3" id="tabsEmpleadoContent" style="overflow: visible !important;">
                        <!-- Pestaña Información (solo lectura) -->
                        <?= \App\Helpers\InformacionRegistro::panel('emp', 'modulos/empleados', 'emp_id') ?>

                        <!-- Panel General -->
                        <div class="tab-pane fade show active" id="tab-general" role="tabpanel">
                            <div class="row g-3">
                                <!-- Fila 1: Tipo ID · Identificación · Sexo · Fecha Nacimiento · Estado -->
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted">Tipo ID * <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_tipo_id', 'tipo_id') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="tipo_id" id="emp_tipo_id" required>
                                        <option value="cedula">Cédula</option>
                                        <option value="pasaporte">Pasaporte</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted d-flex align-items-center gap-1">
                                        Identificación *
                                        <span id="empSriBadge" class="badge d-none" style="font-size:0.6rem;"></span>
                                        <span id="empSriSpinner" class="spinner-border spinner-border-sm text-secondary d-none" style="width:0.75rem;height:0.75rem;" role="status" aria-hidden="true"></span>
                                    </label>
                                    <input type="text" class="form-control form-control-sm shadow-none fw-bold" name="identificacion" id="emp_identificacion" required autocomplete="off">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted d-flex align-items-center">Sexo <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_sexo', 'sexo') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="sexo" id="emp_sexo">
                                        <option value="M">M</option>
                                        <option value="F">F</option>
                                        <option value="O">O</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Fecha Nacimiento</label>
                                    <input type="date" class="form-control form-control-sm shadow-none" name="fecha_nacimiento" id="emp_fecha_nacimiento">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted d-flex align-items-center">Estado <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_estado', 'estado') ?></label>
                                    <!-- El valor real (activo/inactivo) viaja en el oculto: lo leen la
                                         estrella de favorito y el guardado. El interruptor solo lo refleja. -->
                                    <input type="hidden" name="estado" id="emp_estado" value="activo">
                                    <div class="form-check form-switch mb-0 d-flex align-items-center" style="min-height:31px">
                                        <input class="form-check-input" type="checkbox" id="emp_estado_switch" checked>
                                        <label class="form-check-label small fw-semibold ms-2" for="emp_estado_switch">
                                            <i class="bi bi-check-circle text-success me-1"></i>Activo
                                        </label>
                                    </div>
                                </div>
                                <!-- Fila 2: Nombres y Apellidos · Correo · Teléfono -->
                                <div class="col-md-5">
                                    <label class="form-label mb-1 small fw-bold text-muted">Nombres y Apellidos *</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="nombres_apellidos" id="emp_nombres_apellidos" required placeholder="JUAN PEREZ">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1 small fw-bold text-muted">Correo Electrónico</label>
                                    <input type="email" class="form-control form-control-sm shadow-none" name="email" id="emp_email">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Teléfono</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="telefono" id="emp_telefono">
                                </div>
                                <!-- Fila 3: Dirección · Contacto de Emergencia · Cargas familiares · Discapacidad (Sí/No + %) -->
                                <div class="col-md-5">
                                    <label class="form-label mb-1 small fw-bold text-muted">Dirección</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="direccion" id="emp_direccion">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Contacto de Emergencia</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="contacto_emergencia" id="emp_contacto_emergencia" placeholder="Nombre y teléfono">
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label mb-1 small fw-bold text-muted text-nowrap" for="emp_cargas_familiares" title="Cargas familiares">Cargas</label>
                                    <input type="number" class="form-control form-control-sm shadow-none text-center px-1" name="cargas_familiares" id="emp_cargas_familiares" min="0" max="99" step="1" value="0" inputmode="numeric" title="Cargas familiares">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted" for="emp_discapacidad">Discapacidad / %</label>
                                    <div class="input-group input-group-sm">
                                        <select class="form-select shadow-none" style="flex: 1 1 auto; min-width: 70px;" name="discapacidad" id="emp_discapacidad" title="¿Tiene discapacidad?" onchange="window.empToggleDiscapacidad && window.empToggleDiscapacidad()">
                                            <option value="no">No</option>
                                            <option value="si">Sí</option>
                                        </select>
                                        <input type="number" class="form-control shadow-none text-end px-1" style="flex: 0 0 56px; width: 56px;" name="porcentaje_discapacidad" id="emp_porcentaje_discapacidad" min="0" max="100" step="1" value="0" inputmode="numeric" readonly title="Porcentaje de discapacidad del carné">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Laboral -->
                        <div class="tab-pane fade" id="tab-laboral" role="tabpanel">
                            <div class="row g-3">
                                <!-- Fila 1: Fondos de Reserva · Décimo Tercero · Décimo Cuarto · Participa en utilidades -->
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Fondos de Reserva <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_fondos_reserva', 'fondos_reserva') ?><span id="emp_fr_aviso" class="d-none"><i id="emp_fr_aviso_icono" class="bi"></i></span></label>
                                    <select class="form-select form-select-sm shadow-none" name="fondos_reserva" id="emp_fondos_reserva"
                                            onchange="window.frActualizarAviso && window.frActualizarAviso()">
                                        <option value="no_se_paga">No se paga</option>
                                        <option value="rol">En Rol Mensual</option>
                                        <option value="desde_anio">Se paga a partir del año</option>
                                        <option value="planilla">Planilla IESS</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Décimo Tercero <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_decimo_tercero', 'decimo_tercero') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="decimo_tercero" id="emp_decimo_tercero">
                                        <option value="acumula">Acumula</option>
                                        <option value="mensualiza">Mensualiza</option>
                                        <option value="no_recibe">No recibe</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Décimo Cuarto <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_decimo_cuarto', 'decimo_cuarto') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="decimo_cuarto" id="emp_decimo_cuarto">
                                        <option value="acumula">Acumula</option>
                                        <option value="mensualiza">Mensualiza</option>
                                        <option value="no_recibe">No recibe</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Participa en utilidades <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_participa_utilidades', 'participa_utilidades') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="participa_utilidades" id="emp_participa_utilidades" title="No: queda fuera del reparto del 15% (p. ej. el dueño o el representante legal por mandato)">
                                        <option value="si">Sí</option>
                                        <option value="no">No</option>
                                    </select>
                                </div>
                                <!-- Fila 2: Aporta al IESS · Vacaciones · Desahucio · Sueldo Base -->
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Aporta al IESS <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_aporta_iess', 'aporta_iess') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="aporta_iess" id="emp_aporta_iess" onchange="window.toggleIessFields()">
                                        <option value="si">Sí</option>
                                        <option value="no">No</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Vacaciones <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_vacaciones', 'vacaciones') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="vacaciones" id="emp_vacaciones"
                                            title="Provisiona: acumula cada mes 1/24 de la base como pasivo. Mensualiza: paga ese valor en el rol mensual. No se provisiona: no genera gasto ni pasivo.">
                                        <option value="provisiona">Provisiona</option>
                                        <option value="mensualiza">Mensualiza (en rol)</option>
                                        <option value="no_provisiona">No se provisiona</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Desahucio <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_desahucio', 'desahucio') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="desahucio" id="emp_desahucio"
                                            title="Provisiona: acumula cada mes el 25% de la base / 12 como pasivo. Solo se paga al terminar la relación laboral, por eso no se mensualiza.">
                                        <option value="provisiona">Provisiona</option>
                                        <option value="no_provisiona">No se provisiona</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Sueldo Base ($)</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm shadow-none fw-bold" name="sueldo_base" id="emp_sueldo_base">
                                </div>
                                <!-- Fila 3: Aporte Personal · Aporte Patronal (solo si aporta al IESS) · V. Semanal · V. Quincena -->
                                <div class="col-md-3 col-aporte-iess">
                                    <label class="form-label mb-1 small fw-bold text-muted">Aporte Personal (%)</label>
                                    <input type="number" step="0.0001" class="form-control form-control-sm shadow-none iess-field" name="aporte_personal" id="emp_aporte_personal">
                                </div>
                                <div class="col-md-3 col-aporte-iess">
                                    <label class="form-label mb-1 small fw-bold text-muted">Aporte Patronal (%)</label>
                                    <input type="number" step="0.0001" class="form-control form-control-sm shadow-none iess-field" name="aporte_patronal" id="emp_aporte_patronal">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">V. Semanal</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm shadow-none" name="valor_semanal" id="emp_valor_semanal">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">V. Quincena</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm shadow-none" name="valor_quincena" id="emp_valor_quincena">
                                </div>
                            </div>
                        </div>

                        <!-- Panel Imp. Renta -->
                        <div class="tab-pane fade" id="tab-renta" role="tabpanel">
                            <div class="row g-3 mb-2">
                                <div class="col-md-4">
                                    <label class="form-label mb-1 small fw-bold text-muted">Excluir del cálculo de IR</label>
                                    <select class="form-select form-select-sm shadow-none" name="excluir_calculo_ir" id="emp_excluir_calculo_ir" onchange="window.empIrCargar && window.empIrCargar()">
                                        <option value="no">No</option>
                                        <option value="si">Sí</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Proyección de gastos personales presentada por el empleado (form. SRI-GP) -->
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <h6 class="fw-bold small text-uppercase text-muted mb-0">
                                    <i class="bi bi-receipt me-1"></i>Proyección de gastos personales
                                </h6>
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.agregarFilaGasto && window.agregarFilaGasto()">
                                    <i class="bi bi-plus-lg me-1"></i>Agregar año
                                </button>
                            </div>
                            <p class="text-muted small mb-2">
                                Lo que el empleado declara que gastará en el año (formulario SRI-GP). Genera una
                                <strong>rebaja del impuesto causado</strong> equivalente a un porcentaje del menor valor entre
                                lo proyectado y su tope. El tope se fija en canastas familiares básicas según las
                                <strong>cargas familiares</strong> (7 sin cargas … 20 con 5 o más; 100 en caso de discapacidad o
                                enfermedad catastrófica). Sin proyección presentada no hay rebaja.
                            </p>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered align-middle mb-0" id="tablaGastosPersonales" style="font-size:0.78rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:80px;">Año</th>
                                            <th>Vivienda</th>
                                            <th>Salud</th>
                                            <th>Educación</th>
                                            <th>Alimentación</th>
                                            <th>Vestimenta</th>
                                            <th>Turismo</th>
                                            <th style="width:70px;">Cargas</th>
                                            <th style="width:52px;" title="Discapacidad o enfermedad catastrófica, rara u huérfana (100 canastas)">Esp.</th>
                                            <th style="width:100px;">Total</th>
                                            <th style="width:110px;">Tope</th>
                                            <th style="width:36px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                            <input type="hidden" name="gastos_personales_json" id="gastos_personales_json" value="[]">

                            <div class="row g-3">
                                <!-- Izquierda: avisos -->
                                <div class="col-md-7">
                                    <div id="empIrAvisos"></div>
                                    <p class="text-muted small mb-0">
                                        <i class="bi bi-info-circle me-1"></i>Proyección informativa con el sueldo y % de aporte IESS
                                        actuales del formulario (ingreso mensual estable durante el año). El valor que realmente se
                                        retiene se calcula al generar cada rol de pagos mensual.
                                    </p>
                                </div>

                                <!-- Derecha: caja de totales (mismo formato que la factura de venta) -->
                                <div class="col-md-5">
                                    <div class="bg-white border rounded p-2 shadow-sm position-relative" style="font-size:0.75rem;">
                                        <div id="empIrSpinner" class="position-absolute top-0 end-0 m-2 d-none">
                                            <span class="spinner-border spinner-border-sm text-primary"></span>
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center mb-1 fw-bold border-bottom pb-1">
                                            <span class="text-muted">Ingreso gravado anual</span>
                                            <span id="ir-lbl-ingreso">0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">(-) Aporte IESS personal</span>
                                            <span class="fw-bold text-dark" id="ir-lbl-iess">0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1 border-top pt-1 fw-bold">
                                            <span class="text-muted">Base imponible anual</span>
                                            <span id="ir-lbl-base">0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">Impuesto causado</span>
                                            <span class="fw-bold text-dark" id="ir-lbl-causado">0.00</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted">(-) Rebaja gastos personales <span id="ir-lbl-pct" class="text-muted"></span></span>
                                            <span class="fw-bold text-dark" id="ir-lbl-rebaja">0.00</span>
                                        </div>
                                        <div class="text-end text-muted mb-1" id="ir-lbl-gasto-nota" style="font-size:0.68rem;"></div>

                                        <div class="d-flex justify-content-between align-items-center mb-1 border-top pt-1">
                                            <span class="text-muted">Retención anual estimada</span>
                                            <span class="fw-bold text-dark" id="ir-lbl-anual">0.00</span>
                                        </div>

                                        <hr class="my-1 opacity-25">

                                        <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                                            <span class="fw-bold text-dark" style="font-size:0.8rem;">RETENCIÓN MENSUAL</span>
                                            <span class="fw-bold text-dark" style="font-size:1rem;" id="ir-lbl-mensual">0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Puesto -->
                        <div class="tab-pane fade" id="tab-puesto" role="tabpanel">
                            <div class="row g-3">
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted">Región <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_region', 'region') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="region" id="emp_region">
                                        <option value="costa">Costa</option>
                                        <option value="sierra">Sierra</option>
                                        <option value="oriente">Oriente</option>
                                        <option value="insular">Insular</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted">Departamento</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="departamento" id="emp_departamento">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Cargo</label>
                                    <input type="text" class="form-control form-control-sm shadow-none text-uppercase" name="cargo" id="emp_cargo">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small fw-bold text-muted">Lugar de Trabajo</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="lugar_trabajo" id="emp_lugar_trabajo">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1 small fw-bold text-muted">Cód. Sectorial IESS</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="codigo_sectorial_iess" id="emp_codigo_sectorial_iess">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label mb-1 small fw-bold text-muted" for="emp_relacion_trabajo_iess" title="Tal como la reporta el IESS (consulta de rol de empleados)">Relación de Trabajo IESS</label>
                                    <input type="text" class="form-control form-control-sm shadow-none text-uppercase" name="relacion_trabajo_iess" id="emp_relacion_trabajo_iess" maxlength="100" list="emp_relacion_trabajo_iess_lista" placeholder="Ej.: 06-CODIGO DEL TRABAJO - CT">
                                    <datalist id="emp_relacion_trabajo_iess_lista">
                                        <option value="06-CODIGO DEL TRABAJO - CT"></option>
                                        <option value="16-CTTO TIEMPO Y/O JORNADA PARCIAL"></option>
                                    </datalist>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Bancario -->
                        <div class="tab-pane fade" id="tab-financiera" role="tabpanel">
                            <div class="d-flex justify-content-end mb-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-danger" onclick="window.limpiarDatosBancariosEmp()">
                                    <i class="bi bi-x-circle me-1"></i>Limpiar datos bancarios
                                </button>
                            </div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label mb-1 small fw-bold text-muted">Banco <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_id_banco_ecuador', 'id_banco_ecuador') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="id_banco_ecuador" id="emp_id_banco_ecuador">
                                        <option value="0">-- Seleccionar --</option>
                                        <?php foreach ($bancos ?? [] as $b): ?>
                                            <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['nombre_banco']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label mb-1 small fw-bold text-muted">Tipo Cuenta <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('empleados', 'emp_tipo_cuenta', 'tipo_cuenta') ?></label>
                                    <select class="form-select form-select-sm shadow-none" name="tipo_cuenta" id="emp_tipo_cuenta">
                                        <option value="">-- Seleccionar --</option>
                                        <option value="ahorros">Ahorros</option>
                                        <option value="corriente">Corriente</option>
                                        <option value="virtual">Virtual</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label mb-1 small fw-bold text-muted">Número Cuenta</label>
                                    <input type="text" class="form-control form-control-sm shadow-none" name="numero_cuenta" id="emp_numero_cuenta">
                                </div>
                            </div>
                        </div>

                        <!-- Tablas Dinámicas -->
                        <div class="tab-pane fade" id="tab-periodos" role="tabpanel">
                            <div class="border rounded overflow-hidden">
                                <div class="table-responsive" style="max-height: 300px;">
                                    <table class="table table-sm emp-grid mb-0 text-nowrap" id="tablaPeriodos">
                                        <thead>
                                            <tr class="table-light border-bottom">
                                                <th class="ps-3 py-2 small fw-bold text-muted" style="width:30%;">Ingreso</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:30%;">Salida</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:40%;">Motivo</th>
                                                <th style="width:40px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                                <div class="p-2 border-top bg-light">
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="window.agregarFilaPeriodo()">
                                        <i class="bi bi-plus-circle me-1"></i> Agregar periodo
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" name="periodos_json" id="periodos_json">
                        </div>

                        <?php if (!empty($permVacEmp['ver'])): ?>
                        <!-- Panel Vacaciones: sus años de trabajo y los ya tomados o pagados antes del
                             sistema (mismo cuadro que el módulo Vacaciones) -->
                        <div class="tab-pane fade" id="tab-vacaciones" role="tabpanel">
                            <div id="empVacNoGuardado" class="alert alert-secondary small py-2 mb-0 d-none">
                                <i class="bi bi-info-circle me-1"></i> Guarda el empleado primero para ver sus períodos de vacaciones.
                            </div>
                            <div id="empVacContenido" class="d-none">
                                <?php
                                // Solicitudes: enviarle el enlace al empleado y revisar/aprobar lo que envió.
                                $solicitudesCuadro = [
                                    'id'               => 'empVacSolicitudes',
                                    'modo'             => 'empleado',
                                    'puede_crear'      => !empty($permVacEmp['crear']),
                                    'puede_actualizar' => !empty($permVacEmp['actualizar']),
                                ];
                                include MVC_APP . '/views/modulos/vacaciones/_solicitudes.php';
                                ?>
                                <hr class="my-3 opacity-25">
                                <?php
                                // Vacaciones ya registradas del empleado + registrar una nueva
                                // (mismo formulario del módulo Vacaciones, con el empleado fijo).
                                // Su modal se incluye al final del archivo, fuera de este modal.
                                include MVC_APP . '/views/modulos/vacaciones/_vacaciones_empleado.php';
                                ?>
                                <hr class="my-3 opacity-25">
                                <?php
                                $cuadroPeriodos = ['id' => 'empVacCuadro', 'puede_marcar' => !empty($permVacEmp['crear']), 'con_resumen' => true];
                                include MVC_APP . '/views/modulos/vacaciones/_cuadro_periodos.php';
                                ?>
                                <div class="small text-muted mt-2">
                                    <i class="bi bi-info-circle me-1"></i>Se calcula con la fecha de ingreso guardada en la pestaña Periodos: si la cambia, guarde el empleado para ver aquí los períodos corregidos.
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="tab-pane fade" id="tab-rubros" role="tabpanel">
                            <div class="border rounded overflow-hidden">
                                <div class="table-responsive" style="max-height: 300px;">
                                    <table class="table table-sm emp-grid mb-0 text-nowrap" id="tablaRubros">
                                        <thead>
                                            <tr class="table-light border-bottom">
                                                <th class="ps-3 py-2 small fw-bold text-muted" style="width:22%;">Tipo</th>
                                                <th class="py-2 small fw-bold text-muted" style="width:40%;">Nombre</th>
                                                <th class="py-2 small fw-bold text-muted text-end" style="width:18%;">Valor</th>
                                                <th class="py-2 small fw-bold text-muted text-center" style="width:20%;">IESS</th>
                                                <th style="width:40px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                                <div class="p-2 border-top bg-light">
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="window.agregarFilaRubro()">
                                        <i class="bi bi-plus-circle me-1"></i> Agregar rubro
                                    </button>
                                </div>
                            </div>
                            <input type="hidden" name="rubros_json" id="rubros_json">
                        </div>

                        <!-- Panel Horario: tratamiento de atrasos (arriba) + asignación de turno y punto por vigencia -->
                        <div class="tab-pane fade" id="tab-horario" role="tabpanel">
                            <!-- Sección Atrasos: cómo pasan al rol los atrasos que calcula Jornadas -->
                            <h6 class="fw-bold small text-uppercase text-muted mb-2">
                                <i class="bi bi-alarm me-1"></i>Atrasos
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label mb-1 small fw-bold text-muted">Tratamiento de atrasos</label>
                                    <select class="form-select form-select-sm shadow-none" name="atraso_modo" id="emp_atraso_modo">
                                        <option value="descuento">Se descuenta según horas</option>
                                        <option value="no_descuenta" selected>No se descuenta</option>
                                        <option value="informativo_reg">Solo informativo</option>
                                    </select>
                                </div>
                            </div>

                            <div class="accordion accordion-flush border rounded mt-3" id="accAtrasoAyuda">
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed small py-2 fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAtrasoAyuda" aria-expanded="false" aria-controls="collapseAtrasoAyuda">
                                            <i class="bi bi-question-circle me-2 text-primary"></i>Aquí la explicación con ejemplo
                                        </button>
                                    </h2>
                                    <div id="collapseAtrasoAyuda" class="accordion-collapse collapse" data-bs-parent="#accAtrasoAyuda">
                                        <div class="accordion-body small">
                                            <p class="mb-2"><i class="bi bi-info-circle me-1 text-primary"></i><b>¿Qué es?</b> Si el empleado marca su asistencia, el sistema calcula sus jornadas y acumula los <b>minutos de atraso</b> del mes. Al usar «Generar Novedades» (módulo Jornadas), esos atrasos se convierten (o no) en una novedad para el rol según esta regla:</p>
                                            <ul class="mb-2 ps-3">
                                                <li><b>Se descuenta según horas:</b> crea una novedad de <b>Descuento</b> = horas de atraso × (sueldo base ÷ 240). El 240 = horas laborables al mes (8 h × 30 días).</li>
                                                <li><b>No se descuenta:</b> no genera ninguna novedad. El atraso queda visible solo en Jornadas.</li>
                                                <li><b>Solo informativo:</b> genera una novedad de <b>registro con valor $0</b> (no descuenta), para que quede constancia del atraso en el rol.</li>
                                            </ul>
                                            <div class="p-2 bg-white rounded border">
                                                <b class="d-block mb-1"><i class="bi bi-lightbulb me-1 text-warning"></i>Ejemplo</b>
                                                Empleado con sueldo base <b>$480</b> que acumula <b>3 horas</b> de atraso en el mes:
                                                <div class="table-responsive mt-2">
                                                    <table class="table table-sm mb-0">
                                                        <tbody>
                                                            <tr><td style="width:190px;"><b>Se descuenta según horas</b></td><td>3 h × ($480 ÷ 240) = 3 × $2.00 = <b>$6.00</b> → novedad Descuento de $6.00.</td></tr>
                                                            <tr><td><b>No se descuenta</b></td><td>Nada. El atraso solo se ve en Jornadas.</td></tr>
                                                            <tr><td><b>Solo informativo</b></td><td>Novedad de registro por las <b>3 h</b> con valor <b>$0.00</b> (no afecta el pago).</td></tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="mt-2 text-muted"><i class="bi bi-exclamation-circle me-1"></i>Solo aplica si el empleado usa el módulo de asistencia (marca y se generan jornadas).</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Sección Horarios: turno y (opcional) punto de servicio, con vigencia -->
                            <div class="border-top mt-3 pt-3">
                                <h6 class="fw-bold small text-uppercase text-muted mb-2">
                                    <i class="bi bi-calendar-week me-1"></i>Horarios
                                </h6>
                                <p class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Asigna a este empleado su turno y (opcional) su punto de servicio, con vigencia. El motor de Jornadas usa el turno vigente para calcular atrasos, extras y faltas.</p>
                                <div class="border rounded overflow-hidden">
                                    <div class="table-responsive" style="max-height: 300px;">
                                        <table class="table table-sm emp-grid mb-0 text-nowrap" id="tablaAsignaciones">
                                            <thead>
                                                <tr class="table-light border-bottom">
                                                    <th class="ps-3 py-2 small fw-bold text-muted" style="width:32%;">Turno</th>
                                                    <th class="py-2 small fw-bold text-muted" style="width:28%;">Punto de servicio</th>
                                                    <th class="py-2 small fw-bold text-muted" style="width:18%;">Vigente desde</th>
                                                    <th class="py-2 small fw-bold text-muted" style="width:18%;">Vigente hasta</th>
                                                    <th style="width:40px;"></th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                    <div class="p-2 border-top bg-light">
                                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="window.agregarFilaAsignacion()">
                                            <i class="bi bi-plus-circle me-1"></i> Agregar asignación
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="asignaciones_horario_json" id="asignaciones_horario_json" value="[]">
                        </div>

                        <!-- Panel Credenciales: credencial QR personal + rostro -->
                        <div class="tab-pane fade" id="tab-credenciales" role="tabpanel">
                            <div id="empCredNoGuardado" class="alert alert-secondary small py-2 mb-0 d-none">
                                <i class="bi bi-info-circle me-1"></i> Guarda el empleado primero para generar su credencial de asistencia.
                            </div>
                            <div id="empCredContenido" class="row g-3 d-none">
                                <!-- Credencial QR -->
                                <div class="col-md-6">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="fw-bold small"><i class="bi bi-qr-code me-1 text-primary"></i>Credencial personal (QR)</span>
                                            <span id="empCredEstado"></span>
                                        </div>
                                        <p class="text-muted small mb-2">El empleado abre este QR una vez en su celular para vincular su credencial. Luego marca escaneando el QR del punto de servicio.</p>
                                        <div class="text-center">
                                            <div id="empCredSpinner" class="py-4 d-none"><div class="spinner-border spinner-border-sm text-primary"></div></div>
                                            <img id="empCredImg" src="" alt="QR" class="img-fluid rounded-3 border shadow-sm d-none" style="max-width:220px;">
                                            <div id="empCredSinQr" class="py-3 text-muted small">Aún no se ha generado la credencial.</div>
                                        </div>
                                        <div id="empCredLinkWrap" class="mt-2 p-2 bg-light rounded-3 border d-none">
                                            <small class="text-muted d-block mb-1">Enlace personal:</small>
                                            <span id="empCredLink" class="small text-primary text-break"></span>
                                        </div>
                                        <!-- Solo el código: para enviárselo al empleado si no puede escanear y
                                             lo pega a mano en la app. -->
                                        <div id="empCredCodigoWrap" class="mt-2 p-2 bg-light rounded-3 border d-none">
                                            <small class="text-muted d-block mb-1">Código:</small>
                                            <span id="empCredCodigo" class="small fw-bold font-monospace text-break d-block mb-2"></span>
                                            <button type="button" class="btn btn-outline-secondary btn-sm w-100" onclick="window.empCredCopiarCodigo()"><i class="bi bi-clipboard me-1"></i>Copiar código</button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 mt-3">
                                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.empCredGenerar()"><i class="bi bi-qr-code me-1"></i><span id="empCredBtnTxt">Generar QR</span></button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="empCredBtnCopiar" onclick="window.empCredCopiar()"><i class="bi bi-clipboard me-1"></i>Copiar enlace</button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="empCredBtnImprimir" onclick="window.empCredImprimir()"><i class="bi bi-printer me-1"></i>Imprimir</button>
                                            <button type="button" class="btn btn-outline-warning btn-sm d-none" id="empCredBtnRegen" onclick="window.empCredRegenerar()"><i class="bi bi-arrow-repeat me-1"></i>Regenerar</button>
                                        </div>
                                    </div>
                                </div>
                                <!-- Rostro (opcional) -->
                                <div class="col-md-6">
                                    <div class="border rounded-3 p-3 h-100">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="fw-bold small"><i class="bi bi-person-badge me-1 text-info"></i>Rostro (opcional)</span>
                                            <span id="empRostroEstado"></span>
                                        </div>
                                        <p class="text-muted small mb-3">Confirma que quien marca es el empleado. Se guarda un vector facial (no una foto). Requiere consentimiento del empleado (LOPDP).</p>
                                        <div class="d-flex flex-wrap gap-1">
                                            <button type="button" class="btn btn-outline-info btn-sm" id="empRostroBtnAbrir" onclick="window.empAbrirRostro()"><i class="bi bi-camera me-1"></i><span id="empRostroBtnTxt">Registrar rostro</span></button>
                                            <!-- Solo con rostro ya registrado: comprueba que el sistema lo
                                                 reconoce, antes de que el empleado lo descubra en el punto. -->
                                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="empRostroBtnProbar" onclick="window.empProbarRostro()"><i class="bi bi-person-check me-1"></i>Probar reconocimiento</button>
                                        </div>
                                        <!-- Área de captura inline (sin modal anidado) -->
                                        <div id="empRostroCaptura" class="d-none mt-3">
                                            <div style="position:relative;width:100%;max-width:240px;aspect-ratio:3/4;margin:0 auto;background:#000;border-radius:12px;overflow:hidden;">
                                                <video id="empRostroVideo" autoplay playsinline muted style="width:100%;height:100%;object-fit:cover;transform:scaleX(-1);"></video>
                                            </div>
                                            <div id="empRostroMsg" class="small text-muted mt-2" style="min-height:20px;"></div>
                                            <div id="empRostroResultado" class="small mt-1 d-none"></div>
                                            <div class="form-check d-flex align-items-center gap-1 mt-1" id="empRostroConsentWrap">
                                                <input class="form-check-input" type="checkbox" id="empRostroConsent">
                                                <label class="form-check-label small" for="empRostroConsent">El empleado autoriza el registro de su rostro (LOPDP).</label>
                                            </div>
                                            <div class="d-flex gap-1 mt-2">
                                                <button type="button" class="btn btn-info btn-sm text-white" id="empRostroBtnCapturar" onclick="window.empCapturarRostro()"><i class="bi bi-camera me-1"></i>Capturar y guardar</button>
                                                <button type="button" class="btn btn-secondary btn-sm d-none" id="empRostroBtnComparar" onclick="window.empCompararRostro()"><i class="bi bi-person-check me-1"></i>Comparar ahora</button>
                                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.empCerrarRostro()">Cerrar</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if ($empVerContable): ?>
                            <?php
                            // Pestaña CONTABLE: reglas por empleado de Configuración Contable (componente
                            // compartido con clientes y proveedores), con el selector General/Personalizado
                            // y solo los conceptos que aplican a lo elegido en la pestaña Laboral.
                            $fichaContable = [
                                'panel'           => 'tab-contable',
                                'tipo_referencia' => 'empleado',
                                'id_input'        => 'emp_id',
                                'nombre_input'    => 'emp_nombres_apellidos',
                                'modal'           => 'modalEmpleado',
                                'evento'          => 'empleadoGuardado',
                                'entidad'         => 'el empleado',
                                'modo_asiento'    => true,
                                'tipos'           => ['nomina' => 'Nómina (rol de pagos mensual)'],
                                'nomina'          => \App\Helpers\NominaConceptos::paraJs(),
                                'opciones'        => [
                                    'fr'   => 'emp_fondos_reserva',
                                    'dt'   => 'emp_decimo_tercero',
                                    'dc'   => 'emp_decimo_cuarto',
                                    'vac'  => 'emp_vacaciones',
                                    'des'  => 'emp_desahucio',
                                    'iess' => 'emp_aporta_iess',
                                ],
                                'ayuda'           => 'Cuentas del asiento del <b>rol mensual</b> de este empleado. Solo se muestran los conceptos que '
                                    . 'corresponden a lo elegido en la pestaña <b>Laboral</b> (Fondos de Reserva, Décimos, Vacaciones, Desahucio, Aporta al IESS). '
                                    . 'En <b>Personalizado</b>, cada cuenta se guarda al elegirla y al vaciar el campo se quita; lo que quede vacío '
                                    . 'usa la cuenta que se muestra en gris. Los cambios rigen para los roles que se contabilicen desde ahora.',
                            ];
                            include MVC_APP . '/views/partials/ficha_contable.php';
                            ?>
                        <?php endif; ?>

                    </div>
                </div>

                <div class="modal-footer justify-content-between bg-light border-top p-2">
                    <div>
                        <button type="button" class="btn btn-outline-danger btn-sm px-3 d-none" id="btnEliminarModal" onclick="window.eliminarRegistroModal()">
                            <i class="bi bi-trash3 me-1"></i> Eliminar
                        </button>
                    </div>
                    <div>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                            <i class="fa-solid fa-xmark me-1"></i>Cancelar
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm" id="btnGuardar">
                            <i class="bi bi-check2-circle me-1"></i> Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($permVacEmp['ver'])): ?>
    <?php
    // Modal de "Registrar vacación": va AQUÍ, hermano del modal de la ficha y no
    // dentro de él. Anidado heredaría su contexto de apilamiento (.modal tiene
    // z-index 5060 !important en app.css) y su propio backdrop lo taparía: se veía
    // detrás y no se podía usar ni cerrar. Misma convención que los submodales de
    // Proformas, que también se declaran a nivel de la página.
    include MVC_APP . '/views/modulos/vacaciones/_vacaciones_empleado_modal.php';
    ?>
<?php endif; ?>

<?php $urlEmpMod = rtrim(BASE_URL, '/') . '/modulos/empleados'; $baseEmp = rtrim(BASE_URL, '/'); ?>

<!-- Hoja de impresión del QR personal -->
<style>
@media print {
    body.emp-print-cred * { visibility: hidden !important; }
    #empCredHoja, #empCredHoja * { visibility: visible !important; }
    #empCredHoja { position: fixed !important; inset: 0 !important; display: flex !important; margin: 0 !important; }
}
#empCredHoja { display: none; flex-direction: column; align-items: center; justify-content: center; padding: 80px 40px; width: 100%; min-height: 100dvh; font-family: Arial, sans-serif; text-align: center; background: #fff; }
#empCredHoja .n { font-size: 1.6rem; font-weight: 700; margin-bottom: 6px; }
#empCredHoja .s { color: #444; margin-bottom: 28px; }
#empCredHoja img { width: 300px; height: 300px; }
</style>
<div id="empCredHoja">
    <div class="n" id="empCredPrintNombre"></div>
    <div class="s">Abre este QR una sola vez en tu celular para vincular tu credencial</div>
    <img id="empCredPrintImg" src="" alt="QR">
</div>

<?php if (!empty($permVacEmp['ver'])): ?>
<script src="<?= $baseEmp ?>/js/modulos/vacaciones_periodos.js?v=<?= asset_ver('/js/modulos/vacaciones_periodos.js') ?>"></script>
<script src="<?= $baseEmp ?>/js/modulos/vacaciones_solicitudes.js?v=<?= asset_ver('/js/modulos/vacaciones_solicitudes.js') ?>"></script>
<script src="<?= $baseEmp ?>/js/modulos/vacaciones_empleado.js?v=<?= asset_ver('/js/modulos/vacaciones_empleado.js') ?>"></script>
<script>
// Pestaña Vacaciones: los mismos cuadros del módulo Vacaciones (mismos datos,
// permisos y acciones; ver vacaciones_periodos.js, vacaciones_solicitudes.js y
// vacaciones_empleado.js).
(function () {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const raiz = $('empVacCuadro');
    if (!raiz || !window.CuadroPeriodosVacaciones) return;
    const cuadro = new window.CuadroPeriodosVacaciones(raiz);
    const idEmp = () => ($('emp_id') ? $('emp_id').value : '');
    const nombreEmp = () => ($('emp_nombres_apellidos') ? $('emp_nombres_apellidos').value : '');

    // Vacaciones registradas del empleado (registrar / editar / eliminar).
    const raizVacs = $('empVacRegistradas');
    const vacs = (raizVacs && window.CuadroVacacionesEmpleado)
        ? new window.CuadroVacacionesEmpleado(raizVacs, { onCambio: () => refrescarPeriodos() })
        : null;

    // Solicitudes del empleado. Al aprobar una se registra su vacación, así que se
    // recargan el cuadro de períodos (saldo) y la lista de vacaciones.
    const raizSol = $('empVacSolicitudes');
    const solicitudes = (raizSol && window.CuadroSolicitudesVacaciones)
        ? new window.CuadroSolicitudesVacaciones(raizSol, {
            onCambio: () => { refrescarPeriodos(); if (vacs) vacs.recargar(); },
        })
        : null;

    /** Recarga el cuadro de períodos y pasa a la lista el sueldo y el saldo que devuelve. */
    function refrescarPeriodos() {
        const id = idEmp();
        if (!id) return Promise.resolve(null);
        return cuadro.cargar(id).then((d) => {
            if (vacs && d) vacs.empleado = { nombre: nombreEmp(), sueldo: d.sueldo_base, saldo: d.saldo };
            return d;
        });
    }

    // Se carga cada vez que se abre la pestaña, siempre con lo guardado del empleado.
    window.empVacCargar = function () {
        const id = idEmp();
        $('empVacNoGuardado').classList.toggle('d-none', !!id);
        $('empVacContenido').classList.toggle('d-none', !id);
        if (!id) {
            cuadro.limpiar();
            if (vacs) vacs.limpiar();
            if (solicitudes) solicitudes.limpiar();
            return;
        }
        refrescarPeriodos().then((d) => {
            if (vacs) vacs.cargar(id, { nombre: nombreEmp(), sueldo: d ? d.sueldo_base : null, saldo: d ? d.saldo : null });
        });
        if (solicitudes) {
            solicitudes.cargarEmpleado(id, {
                correo: $('emp_email') ? $('emp_email').value : '',
                nombre: nombreEmp(),
            });
        }
    };

    $('tab-vacaciones-btn')?.addEventListener('shown.bs.tab', () => cuadro.scrollAlPrimerPendiente());

    // Guardó el empleado con esta pestaña a la vista (p. ej. corrigió la fecha de ingreso): refrescar.
    window.addEventListener('empleadoGuardado', () => {
        if ($('tab-vacaciones')?.classList.contains('active')) window.empVacCargar();
    });

    // Al cerrar, que el próximo empleado no vea por un instante los datos de este.
    $('modalEmpleado')?.addEventListener('hidden.bs.modal', () => {
        cuadro.limpiar();
        if (vacs) vacs.limpiar();
        if (solicitudes) solicitudes.limpiar();
    });
})();
</script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api/dist/face-api.js"></script>
<script>window.CASIS_FACE_MODELS = window.CASIS_FACE_MODELS || null;</script>
<script src="<?= $baseEmp ?>/js/modulos/face_asistencia.js?v=<?= asset_ver('/js/modulos/face_asistencia.js') ?>"></script>
<script>
(function () {
    'use strict';
    const urlBase = '<?= $urlEmpMod ?>';
    const $ = (id) => document.getElementById(id);
    const swalErr = (m) => window.Swal ? Swal.fire({ icon: 'error', title: 'Error', text: m }) : alert(m);
    let linkActual = null, tokenActual = null, nombreActual = '';
    let stream = null, modelsReady = false, descGuardado = null;

    const empId = () => ($('emp_id') ? $('emp_id').value : '');
    const empNombre = () => ($('emp_nombres_apellidos') ? $('emp_nombres_apellidos').value : ($('emp_identificacion') ? $('emp_identificacion').value : 'Empleado'));

    // Carga el estado de la credencial al abrir la pestaña.
    window.empCredCargar = function () {
        const id = empId();
        const noG = $('empCredNoGuardado'), cont = $('empCredContenido');
        if (!id) { noG.classList.remove('d-none'); cont.classList.add('d-none'); return; }
        noG.classList.add('d-none'); cont.classList.remove('d-none');
        nombreActual = empNombre();
        fetch(`${urlBase}/credencialAjax?id=${id}`).then(r => r.json()).then(j => {
            if (!j.ok) { swalErr(j.error); return; }
            if (j.tiene_credencial) empCredPintar(j.link, j.token); else empCredSinCred();
            empRostroPintar(j.tiene_rostro);
        }).catch(() => swalErr('Error de red.'));
    };

    function empCredSinCred() {
        linkActual = null; tokenActual = null;
        $('empCredEstado').innerHTML = '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Sin credencial</span>';
        $('empCredImg').classList.add('d-none'); $('empCredSinQr').classList.remove('d-none');
        $('empCredLinkWrap').classList.add('d-none');
        $('empCredCodigoWrap').classList.add('d-none');
        $('empCredBtnTxt').textContent = 'Generar QR';
        ['empCredBtnCopiar','empCredBtnImprimir','empCredBtnRegen'].forEach(i => $(i).classList.add('d-none'));
    }

    function empCredPintar(link, token) {
        linkActual = link; tokenActual = token;
        $('empCredEstado').innerHTML = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-check-circle me-1"></i>Vinculada</span>';
        const img = `https://api.qrserver.com/v1/create-qr-code/?data=${encodeURIComponent(link)}&size=260x260&margin=10`;
        const el = $('empCredImg'), sp = $('empCredSpinner');
        $('empCredSinQr').classList.add('d-none');
        sp.classList.remove('d-none'); el.classList.add('d-none');
        el.onload = () => { sp.classList.add('d-none'); el.classList.remove('d-none'); };
        el.src = img;
        $('empCredPrintImg').src = img;
        $('empCredPrintNombre').textContent = nombreActual;
        $('empCredLink').textContent = link;
        $('empCredLinkWrap').classList.remove('d-none');
        $('empCredCodigo').textContent = token || '';
        $('empCredCodigoWrap').classList.remove('d-none');
        $('empCredBtnTxt').textContent = 'Ver QR';
        ['empCredBtnCopiar','empCredBtnImprimir','empCredBtnRegen'].forEach(i => $(i).classList.remove('d-none'));
    }

    function empRostroPintar(tiene) {
        $('empRostroEstado').innerHTML = tiene
            ? '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><i class="bi bi-person-badge me-1"></i>Enrolado</span>'
            : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">—</span>';
        $('empRostroBtnTxt').textContent = tiene ? 'Actualizar rostro' : 'Registrar rostro';
        // Probar solo tiene sentido con un rostro ya guardado contra el cual comparar.
        $('empRostroBtnProbar').classList.toggle('d-none', !tiene);
    }

    window.empCredGenerar = function () {
        const id = empId(); if (!id) return;
        const fd = new FormData(); fd.append('id_empleado', id);
        fetch(`${urlBase}/generarCredencialAjax`, { method: 'POST', body: fd })
            .then(r => r.json()).then(j => { if (!j.ok) { swalErr(j.error); return; } empCredPintar(j.link, j.token); })
            .catch(() => swalErr('Error de red.'));
    };

    window.empCredRegenerar = function () {
        const id = empId(); if (!id) return;
        const run = () => {
            const fd = new FormData(); fd.append('id_empleado', id);
            fetch(`${urlBase}/regenerarCredencialAjax`, { method: 'POST', body: fd })
                .then(r => r.json()).then(j => { if (!j.ok) { swalErr(j.error); return; } empCredPintar(j.link, j.token); window.Swal && Swal.fire({ icon: 'success', title: 'QR regenerado', timer: 1200, showConfirmButton: false }); });
        };
        if (window.Swal) Swal.fire({ icon: 'warning', title: '¿Regenerar credencial?', text: 'El QR anterior dejará de funcionar en el celular del empleado.', showCancelButton: true, confirmButtonText: 'Regenerar', cancelButtonText: 'Cancelar', reverseButtons: true }).then(r => { if (r.isConfirmed) run(); });
        else if (confirm('¿Regenerar credencial?')) run();
    };

    window.empCredCopiar = function () {
        if (linkActual && navigator.clipboard) navigator.clipboard.writeText(linkActual)
            .then(() => window.Swal && Swal.fire({ icon: 'success', title: 'Copiado', timer: 1000, showConfirmButton: false }));
    };

    // Copia solo el código (sin el enlace completo) — para enviárselo al empleado si
    // no puede escanear y lo pega a mano en el campo de la app.
    window.empCredCopiarCodigo = function () {
        if (tokenActual && navigator.clipboard) navigator.clipboard.writeText(tokenActual)
            .then(() => window.Swal && Swal.fire({ icon: 'success', title: 'Código copiado', timer: 1000, showConfirmButton: false }));
    };

    window.empCredImprimir = function () {
        document.body.classList.add('emp-print-cred');
        const cleanup = () => { document.body.classList.remove('emp-print-cred'); window.removeEventListener('afterprint', cleanup); };
        window.addEventListener('afterprint', cleanup);
        window.print();
    };

    // ── Rostro (inline) ──
    // La misma área de cámara sirve para dos cosas: registrar el rostro y probar
    // si el sistema lo reconoce. `modoPrueba` decide qué botones se ven.
    async function empAbrirCamara(modoPrueba) {
        $('empRostroCaptura').classList.remove('d-none');
        $('empRostroResultado').classList.add('d-none');
        $('empRostroResultado').innerHTML = '';
        $('empRostroConsentWrap').classList.toggle('d-none', modoPrueba);
        $('empRostroBtnCapturar').classList.toggle('d-none', modoPrueba);
        $('empRostroBtnComparar').classList.toggle('d-none', !modoPrueba);
        if (!modoPrueba) $('empRostroConsent').checked = false;

        $('empRostroMsg').textContent = 'Cargando modelos faciales...';
        try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false }); $('empRostroVideo').srcObject = stream; }
        catch (e) { $('empRostroMsg').textContent = 'No se pudo abrir la cámara.'; return false; }
        try {
            await window.CASIS_FACE.loadModels();
            modelsReady = true;
            $('empRostroMsg').textContent = modoPrueba
                ? 'Mira a la cámara y presiona «Comparar ahora».'
                : 'Listo. Presiona «Capturar y guardar».';
        } catch (e) {
            modelsReady = false;
            $('empRostroMsg').textContent = 'No se pudieron cargar los modelos faciales (revisa la conexión).';
        }
        return modelsReady;
    }

    window.empAbrirRostro = async function () {
        const id = empId(); if (!id) { swalErr('Guarda el empleado primero.'); return; }
        await empAbrirCamara(false);
    };

    /**
     * Prueba de reconocimiento: trae el descriptor guardado del empleado y lo
     * compara, en el navegador, con lo que ve la cámara — exactamente como lo
     * hará la pantalla de marcación. No guarda nada.
     */
    window.empProbarRostro = async function () {
        const id = empId(); if (!id) { swalErr('Guarda el empleado primero.'); return; }
        descGuardado = null;
        try {
            const r = await fetch(`${urlBase}/descriptorRostroAjax?id=${id}`);
            const j = await r.json();
            if (!j.ok) { swalErr(j.error); return; }
            if (!j.descriptor || !j.descriptor.length) { swalErr('Este empleado todavía no tiene un rostro registrado.'); return; }
            descGuardado = j.descriptor;
        } catch (e) { swalErr('Error de red al leer el rostro registrado.'); return; }
        await empAbrirCamara(true);
    };

    window.empCompararRostro = async function () {
        if (!descGuardado) { swalErr('No se pudo leer el rostro registrado.'); return; }
        if (!modelsReady) { swalErr('Los modelos faciales no están listos.'); return; }

        const btn = $('empRostroBtnComparar'); btn.disabled = true;
        const res = $('empRostroResultado');
        res.classList.add('d-none');
        $('empRostroMsg').textContent = 'Comparando...';

        // Varios intentos: la cámara tarda en enfocar y el primer fotograma casi
        // nunca sirve — mismo criterio que la pantalla de marcación.
        let live = null;
        for (let i = 0; i < 3 && !live; i++) {
            try { live = await window.CASIS_FACE.descriptor($('empRostroVideo')); } catch (e) { live = null; }
            if (!live) await new Promise(r => setTimeout(r, 350));
        }

        $('empRostroMsg').textContent = '';
        btn.disabled = false;
        res.classList.remove('d-none');

        if (!live) {
            res.innerHTML = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">'
                + '<i class="bi bi-exclamation-triangle me-1"></i>No se detectó ningún rostro</span>'
                + '<div class="text-muted mt-1">Acércate a la cámara, de frente y con buena luz.</div>';
            return;
        }

        const dist = window.CASIS_FACE.distancia(descGuardado, live);
        const conf = Math.max(0, Math.min(100, Math.round((1 - dist) * 100)));
        const ok = dist <= window.CASIS_FACE.THRESHOLD;

        res.innerHTML = ok
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">'
                + '<i class="bi bi-check-circle me-1"></i>Reconocido (' + conf + '% de coincidencia)</span>'
                + '<div class="text-muted mt-1">El rostro registrado sirve: la marcación no lo marcará como sospechosa.</div>'
            : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">'
                + '<i class="bi bi-x-circle me-1"></i>No coincide (' + conf + '% de coincidencia)</span>'
                + '<div class="text-muted mt-1">Si es la persona correcta, vuelve a registrar el rostro con mejor luz y sin gorra ni lentes.</div>';
    };

    window.empCerrarRostro = function () {
        if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
        $('empRostroCaptura').classList.add('d-none');
        $('empRostroMsg').textContent = '';
        $('empRostroResultado').classList.add('d-none');
        $('empRostroResultado').innerHTML = '';
        descGuardado = null;
    };

    window.empCapturarRostro = async function () {
        const id = empId(); if (!id) return;
        if (!$('empRostroConsent').checked) { swalErr('Marca el consentimiento del empleado.'); return; }
        if (!modelsReady) { swalErr('Los modelos faciales no están listos.'); return; }
        const btn = $('empRostroBtnCapturar'); btn.disabled = true;
        const video = $('empRostroVideo'); const muestras = [];
        try {
            for (let i = 0; i < 3; i++) {
                $('empRostroMsg').textContent = `Capturando muestra ${i + 1} de 3...`;
                const d = await window.CASIS_FACE.descriptor(video);
                if (d) muestras.push(d);
                await new Promise(r => setTimeout(r, 400));
            }
        } catch (e) {}
        if (muestras.length === 0) { $('empRostroMsg').textContent = ''; btn.disabled = false; swalErr('No se detectó ningún rostro. Acércate a la cámara con buena luz.'); return; }
        const desc = window.CASIS_FACE.promediar(muestras);
        const fd = new FormData();
        fd.append('id_empleado', id); fd.append('descriptor', JSON.stringify(desc)); fd.append('consentimiento', '1');
        try {
            const r = await fetch(`${urlBase}/enrolarRostroAjax`, { method: 'POST', body: fd });
            const j = await r.json(); btn.disabled = false;
            if (j.ok) { window.empCerrarRostro(); empRostroPintar(true); window.Swal && Swal.fire({ icon: 'success', title: j.msg, timer: 1400, showConfirmButton: false }); }
            else swalErr(j.error);
        } catch (e) { btn.disabled = false; swalErr('Error de red al guardar.'); }
    };

    // Al cerrar el modal, apagar la cámara si quedó encendida.
    const modalEl = document.getElementById('modalEmpleado');
    if (modalEl) modalEl.addEventListener('hidden.bs.modal', () => window.empCerrarRostro());
})();
</script>
