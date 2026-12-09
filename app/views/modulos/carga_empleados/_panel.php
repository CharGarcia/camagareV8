<?php

/**
 * Panel de carga de empleados (archivo del IESS o plantilla). Es el MISMO en la
 * página del módulo Carga de Empleados y en la ventana «Importar» de Empleados:
 * ambos controladores usan CargaEmpleadosTrait.
 *
 * @var array  $perm          permisos del módulo que lo muestra
 * @var string $urlCarga      URL base del controlador (…/modulos/empleados o …/modulos/carga-empleados)
 * @var string $regionDefecto región propuesta a los empleados nuevos
 * @var bool   $soloPropios   sin acceso total: solo sus empleados
 */

$cePuedeEscribir = !empty($perm['crear']) || !empty($perm['actualizar']);
$ceRegiones = ['costa' => 'Costa', 'sierra' => 'Sierra', 'oriente' => 'Oriente', 'insular' => 'Insular'];
?>
<style>
    .ce-paso-num {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: .75rem;
        font-weight: 700;
        flex-shrink: 0;
    }

    .ce-dropzone {
        border: 2px dashed #adb5bd;
        border-radius: .5rem;
        padding: 1.5rem;
        text-align: center;
        cursor: pointer;
        transition: background-color .15s, border-color .15s;
    }

    .ce-dropzone:hover,
    .ce-dropzone.ce-activa {
        border-color: #0d6efd;
        background-color: #f1f6ff;
    }

    .ce-kpi {
        border-radius: .5rem;
        padding: .6rem .9rem;
        min-width: 116px;
    }

    .ce-kpi .ce-kpi-num {
        font-size: 1.35rem;
        font-weight: 700;
        line-height: 1;
    }

    .ce-kpi .ce-kpi-lbl {
        font-size: .68rem;
        text-transform: uppercase;
        letter-spacing: .03em;
    }

    .carga-empleados-scroll {
        max-height: 55vh;
        overflow: auto;
    }

    .carga-empleados-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8f9fa;
        box-shadow: 0 1px 0 #dee2e6;
    }

    .ce-msg {
        font-size: .8rem;
    }

    #ceDetalleBody .form-control,
    #ceDetalleBody .form-select {
        height: 24px;
        padding: 0 4px;
        font-size: .76rem;
    }

    #ceDetalleBody .ce-sin-fecha {
        border-color: #ffc107;
        background-color: #fff8e1;
    }

    .ce-cambio {
        font-size: .76rem;
        white-space: nowrap;
    }

    .ce-cambio .ce-antes {
        color: #dc3545;
        text-decoration: line-through;
    }

    .ce-cambio .ce-despues {
        color: #198754;
        font-weight: 600;
    }
</style>

<div id="ceCargaPanel">
    <div class="row g-3 mx-0">

        <!-- PASO 1: elegir archivo -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex align-items-start gap-2 mb-2">
                        <span class="ce-paso-num bg-primary text-white">1</span>
                        <div>
                            <div class="fw-bold">Consiga el archivo</div>
                            <div class="text-muted small">
                                <strong>Desde el IESS:</strong> en el portal del empleador, consulte el rol de
                                empleados y descárguelo en Excel. Súbalo tal cual.<br>
                                <strong>Con la plantilla:</strong> descárguela, llene una fila por empleado y súbala.
                                Las celdas que deje vacías no borran lo que ya está en la ficha.
                            </div>
                        </div>
                    </div>

                    <a href="<?= $urlCarga ?>/descargarPlantilla" class="btn btn-outline-success btn-sm shadow-sm">
                        <i class="bi bi-download me-1"></i> Descargar plantilla
                    </a>

                    <?php if ($soloPropios): ?>
                        <div class="alert alert-info py-2 px-3 mt-3 mb-0 ce-msg">
                            <i class="bi bi-info-circle me-1"></i>
                            No tiene acceso total: solo se comparan y modifican los empleados que usted registró.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- PASO 2: subir -->
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex align-items-start gap-2 mb-2">
                        <span class="ce-paso-num bg-primary text-white">2</span>
                        <div>
                            <div class="fw-bold">Súbalo para revisarlo</div>
                            <div class="text-muted small">
                                Primero se revisa por completo. No se guarda nada hasta que usted lo confirme.
                            </div>
                        </div>
                    </div>

                    <?php if ($cePuedeEscribir): ?>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <div style="width: 170px;">
                                <label class="form-label d-block mb-1 small fw-bold text-muted" for="ceFechaIngreso"
                                    title="Se propone a los empleados nuevos que no traen fecha. Después la cambia en cada fila.">
                                    Fecha por defecto <i class="bi bi-question-circle"></i>
                                </label>
                                <input type="date" class="form-control form-control-sm shadow-none" id="ceFechaIngreso">
                            </div>
                            <div style="width: 150px;">
                                <label class="form-label d-block mb-1 small fw-bold text-muted" for="ceRegion"
                                    title="Define las fechas del décimo cuarto. Se propone a los empleados nuevos; después la cambia en cada fila.">
                                    Región por defecto <i class="bi bi-question-circle"></i>
                                </label>
                                <select class="form-select form-select-sm shadow-none" id="ceRegion">
                                    <?php foreach ($ceRegiones as $ceV => $ceT): ?>
                                        <option value="<?= $ceV ?>" <?= $ceV === $regionDefecto ? 'selected' : '' ?>><?= $ceT ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="text-muted ce-msg align-self-end" style="max-width: 260px;">
                                Opcional. Al revisar, <strong>cada empleado</strong> tiene su propia fecha de
                                ingreso y región, que puede cambiar antes de aplicar.
                            </div>
                        </div>

                        <div class="ce-dropzone" id="ceDropzone">
                            <i class="bi bi-cloud-arrow-up fs-3 text-secondary d-block mb-1"></i>
                            <div class="small fw-semibold" id="ceNombreArchivo">
                                Arrastre el archivo aquí o haga clic para seleccionarlo
                            </div>
                            <div class="text-muted" style="font-size: .72rem;">Formato .xls o .xlsx — máximo 10 MB</div>
                        </div>
                        <input type="file" id="ceArchivo" accept=".xls,.xlsx" class="d-none">

                        <div class="d-flex gap-2 mt-3">
                            <button type="button" class="btn btn-primary btn-sm shadow-sm" id="ceBtnValidar" disabled>
                                <i class="bi bi-search me-1"></i> Revisar archivo
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="ceBtnLimpiar">
                                Limpiar
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-secondary py-2 px-3 mb-0 ce-msg">
                            No tiene permiso para crear ni modificar empleados en este módulo.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- PASO 3: resultado de la revisión -->
    <div class="card border-0 shadow-sm mt-3 mx-0 d-none" id="cePanelResultado">
        <div class="card-body">

            <div class="d-flex align-items-start gap-2 mb-3">
                <span class="ce-paso-num bg-primary text-white">3</span>
                <div class="flex-grow-1">
                    <div class="fw-bold">Revise, marque y confirme</div>
                    <div class="text-muted small" id="ceSubtituloResultado"></div>
                </div>
            </div>

            <div id="ceErroresGlobales"></div>

            <div class="d-flex flex-wrap gap-2 mb-3" id="ceKpis"></div>

            <div class="d-flex flex-wrap align-items-center gap-2 mb-2" id="ceAcciones">
                <button type="button" class="btn btn-success btn-sm shadow-sm" id="ceBtnAplicar">
                    <i class="bi bi-check2-circle me-1"></i> Aplicar marcados (<span id="ceContador">0</span>)
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="ceBtnCancelar">
                    Cancelar
                </button>
                <div class="vr mx-1"></div>
                <button type="button" class="btn btn-link btn-sm p-0 ce-msg" data-ce-marcar="nuevo">Marcar nuevos</button>
                <button type="button" class="btn btn-link btn-sm p-0 ce-msg" data-ce-marcar="actualizar">Marcar actualizaciones</button>
                <button type="button" class="btn btn-link btn-sm p-0 ce-msg" data-ce-marcar="ninguno">Desmarcar todo</button>
                <div class="ms-auto">
                    <select class="form-select form-select-sm shadow-none" id="ceFiltro" style="width: 190px;">
                        <option value="">Todas las filas</option>
                        <option value="nuevo">Solo nuevos</option>
                        <option value="actualizar">Solo con diferencias</option>
                        <option value="igual">Solo sin cambios</option>
                        <option value="error">Solo con error</option>
                        <option value="sin_fecha">Sin fecha de ingreso</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive carga-empleados-scroll border rounded" id="ceTablaWrap">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 34px;"></th>
                            <th style="width: 60px;">Fila</th>
                            <th style="width: 115px;">Cédula</th>
                            <th style="width: 260px;">Nombre</th>
                            <th style="width: 110px;">Resultado</th>
                            <th style="width: 135px;">Fecha ingreso</th>
                            <th style="width: 110px;">Región</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody id="ceDetalleBody"></tbody>
                </table>
            </div>
            <div class="text-muted mt-2 ce-msg d-none" id="ceRecortado">
                El archivo tiene demasiadas filas: se muestran las primeras 1000.
            </div>

            <div class="mt-3 d-none" id="ceNoEnArchivoWrap">
                <div class="fw-semibold small mb-1 text-warning-emphasis">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Activos en el sistema que no constan en el archivo del IESS
                </div>
                <div class="text-muted ce-msg mb-2">
                    Puede que ya no trabajen en la empresa o que les falte el aviso de entrada. No se cambian
                    desde aquí: revíselos en el módulo Empleados.
                </div>
                <div class="d-flex flex-wrap gap-1" id="ceNoEnArchivo"></div>
            </div>
        </div>
    </div>

    <!-- Resultado de la aplicación -->
    <div class="card border-0 shadow-sm mt-3 mx-0 d-none" id="cePanelAplicado">
        <div class="card-body">
            <div class="fw-bold mb-2"><i class="bi bi-check-circle-fill text-success me-1"></i> Carga aplicada</div>
            <div class="d-flex flex-wrap gap-2 mb-3" id="ceKpisAplicado"></div>
            <div id="ceErroresAplicado"></div>
        </div>
    </div>

</div>

<script>
    window.CE_URL_BASE = '<?= $urlCarga ?>';
</script>
<script src="<?= BASE_URL ?>/js/modulos/carga_empleados.js?v=<?= asset_ver('/js/modulos/carga_empleados.js') ?>"></script>
