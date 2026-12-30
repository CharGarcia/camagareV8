<?php
/** Seguimiento a clientes: ficha de llamada, seguimiento nuevo, pendiente y referido. Variables de index.php. */
use App\Helpers\Seguimiento;
?>
<!-- ═══ Ficha de llamada ═══ -->
<div class="modal fade" id="modalSeguimiento" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-white border-bottom py-2 px-3">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2 flex-wrap"><i class="bi bi-telephone-outbound text-primary"></i><span id="sg-titulo"></span><span id="sg-estado"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body bg-light">
                <div id="sg-avisos"></div>
                <div class="row g-3">
                    <div class="col-lg-4">
                        <div class="seg-caja">
                            <h6><i class="bi bi-person me-1"></i>A quién se llama</h6>
                            <div class="fw-semibold" id="sg-contacto"></div>
                            <div class="small text-muted mb-2" id="sg-empresa"></div>
                            <label class="form-label small mb-1 d-block" for="sg-telefono">Teléfono</label>
                            <div class="input-group input-group-sm mb-2">
                                <input type="tel" class="form-control" id="sg-telefono" maxlength="30">
                                <a class="btn btn-outline-success" id="sg-llamar" title="Llamar"><i class="bi bi-telephone"></i></a>
                            </div>
                            <label class="form-label small mb-1 d-block" for="sg-correo">Correo</label>
                            <input type="email" class="form-control form-control-sm mb-2" id="sg-correo" maxlength="150">
                            <div class="d-flex gap-2 sg-edita">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="sg-btn-contacto">Guardar datos</button>
                            </div>
                        </div>
                        <div class="seg-caja" id="sg-caja-personas"><h6><i class="bi bi-people me-1"></i>Usuarios de la empresa <span class="fw-normal text-muted" id="sg-personas-n"></span></h6><div id="sg-personas"></div></div>
                        <div class="seg-caja"><h6><i class="bi <?= $sistema ? 'bi-activity' : 'bi-bag-check' ?> me-1"></i><?= $sistema ? 'Uso del sistema' : 'Compras' ?></h6><div class="small" id="sg-uso"></div></div>
                        <div class="seg-caja"><h6><i class="bi bi-clock-history me-1"></i>Historial de este cliente</h6><div id="sg-historial"></div></div>
                    </div>
                    <div class="col-lg-8">
                        <div class="seg-caja sg-abierto">
                            <h6><i class="bi bi-chat-quote me-1"></i>Qué decir</h6>
                            <div class="seg-guion" id="sg-guion-presentacion"></div>
                            <div class="d-flex flex-wrap gap-2 sg-edita">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-llamada="no_contesto">No contestó</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-llamada="llamar_despues">Llamar después</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-llamada="equivocado">Número equivocado</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-llamada="no_desea">No desea llamadas</button>
                            </div>
                        </div>
                        <div class="seg-caja sg-abierto">
                            <h6><i class="bi bi-ui-checks me-1"></i>Formulario</h6>
                            <div class="seg-guion" id="sg-guion-modalidad"></div>
                            <div class="d-flex flex-wrap gap-2 mb-3 sg-edita" id="sg-envio">
                                <button type="button" class="btn btn-sm btn-outline-success" data-formulario="whatsapp"><i class="bi bi-whatsapp me-1"></i><span class="sg-envio-txt">Enviar</span> por WhatsApp</button>
                                <button type="button" class="btn btn-sm btn-outline-info" data-formulario="correo"><i class="bi bi-envelope me-1"></i><span class="sg-envio-txt">Enviar</span> por correo</button>
                                <span class="small text-muted align-self-center">o respóndalo ahora con el cliente:</span>
                            </div>
                            <div id="sg-form"></div>
                            <label class="form-label small mt-2 mb-1 d-block" for="sg-notas">Notas internas (el cliente no las ve)</label>
                            <textarea class="form-control form-control-sm" id="sg-notas" rows="2" maxlength="3000"></textarea>
                        </div>
                        <div class="seg-caja" id="sg-caja-respuestas"><h6><i class="bi bi-ui-checks me-1"></i>Respuestas <span class="fw-normal text-muted" id="sg-resumen"></span></h6><div id="sg-respuestas"></div></div>
                        <div class="seg-caja" id="sg-caja-videos">
                            <h6><i class="bi bi-camera-video me-1"></i>Videos de ayuda</h6>
                            <div class="seg-guion" id="sg-guion-video"></div>
                            <div id="sg-videos-enviados"></div>
                            <div class="sg-edita">
                                <input type="search" class="form-control form-control-sm mb-2" id="sg-video-q" placeholder="Buscar otro video…" maxlength="100">
                                <div id="sg-videos" class="mb-2"></div>
                                <button type="button" class="btn btn-sm btn-outline-success" data-video="whatsapp"><i class="bi bi-whatsapp me-1"></i>Enviar por WhatsApp</button>
                                <button type="button" class="btn btn-sm btn-outline-info" data-video="correo"><i class="bi bi-envelope me-1"></i>Enviar por correo</button>
                            </div>
                        </div>
                        <div class="seg-caja border-success" id="sg-caja-oferta">
                            <h6 class="text-success"><i class="bi bi-gift me-1"></i>Ofrecer comisión por referido</h6>
                            <div class="seg-guion" id="sg-guion-referido"></div>
                            <div class="d-flex flex-wrap gap-2 mb-2 sg-edita" id="sg-oferta-botones">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-oferta="llamada">Ya se lo ofrecí</button>
                                <button type="button" class="btn btn-sm btn-outline-success" data-oferta="whatsapp"><i class="bi bi-whatsapp me-1"></i>Enviar condiciones</button>
                                <button type="button" class="btn btn-sm btn-outline-info" data-oferta="correo"><i class="bi bi-envelope me-1"></i>Enviar condiciones</button>
                            </div>
                            <div id="sg-referidos"></div>
                            <form id="sg-form-referido" class="row g-2 sg-edita" autocomplete="off">
                                <div class="col-md-4"><input class="form-control form-control-sm" name="nombre" placeholder="Nombre *" maxlength="200" required></div>
                                <div class="col-md-4"><input class="form-control form-control-sm" name="empresa_referida" placeholder="Empresa" maxlength="200"></div>
                                <div class="col-md-4"><input class="form-control form-control-sm" name="ruc" placeholder="RUC" maxlength="13" inputmode="numeric"></div>
                                <div class="col-md-4"><input class="form-control form-control-sm" name="telefono" placeholder="Teléfono" maxlength="30"></div>
                                <div class="col-md-4"><input class="form-control form-control-sm" type="email" name="correo" placeholder="Correo" maxlength="150"></div>
                                <div class="col-md-4 d-flex align-items-center"><button type="submit" class="btn btn-sm btn-success w-100">Registrar referido</button></div>
                                <div class="col-12"><label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="acepta_llamada" value="1"> Ya le comentó y acepta que lo llamemos</label></div>
                            </form>
                        </div>
                        <div class="seg-guion mb-0 sg-abierto" id="sg-guion-cierre"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-danger d-none" id="sg-btn-eliminar"><i class="bi bi-trash me-1"></i>Eliminar</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="sg-btn-excluir" title="No volver a hacer seguimiento a ninguna persona de este cliente"><i class="bi bi-slash-circle me-1"></i>Excluir cliente</button>
                </div>
                <div class="d-flex gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="button" class="btn btn-sm btn-primary sg-abierto sg-edita" id="sg-btn-guardar"><i class="bi bi-check-lg me-1"></i>Guardar formulario</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══ Seguimiento nuevo ═══ -->
<div class="modal fade" id="modalSegNuevo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold"><i class="bi bi-plus-circle text-primary me-1"></i>Nuevo seguimiento</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <label class="form-label small mb-1 d-block" for="sn-buscar">Cliente</label>
            <input type="text" class="form-control form-control-sm" id="sn-buscar" placeholder="<?= $sistema ? 'Nombre o RUC' : 'Nombre, cédula o RUC' ?>" autocomplete="off">
            <input type="hidden" id="sn-ruc">
            <div class="list-group list-group-flush small mb-3" id="sn-lista" style="max-height:220px;overflow:auto"></div>
            <label class="form-label small mb-1 d-block" for="sn-contacto">A quién se va a llamar</label>
            <select class="form-select form-select-sm" id="sn-contacto" disabled><option value="">Elija primero el cliente</option></select>
        </div>
        <div class="modal-footer bg-white border-top py-2 px-3">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            <button type="button" class="btn btn-sm btn-primary" id="sn-btn"><i class="bi bi-check-lg me-1"></i>Crear</button>
        </div>
    </div></div>
</div>

<!-- ═══ Pendiente ═══ -->
<div class="modal fade" id="modalSegPendiente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold"><i class="bi bi-list-check text-primary me-1"></i><span id="sp-titulo"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <div class="d-flex gap-1 align-items-center flex-wrap border-bottom pb-2 mb-3" id="sp-avisar">
                <span class="small text-muted me-1">Contarle al cliente qué se hizo:</span>
                <button type="button" class="btn btn-sm btn-outline-success" data-avisar="whatsapp" title="WhatsApp"><i class="bi bi-whatsapp"></i></button>
                <button type="button" class="btn btn-sm btn-outline-info" data-avisar="correo" title="Correo"><i class="bi bi-envelope"></i></button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-avisar="llamada">Ya le avisé por teléfono</button>
                <span class="small text-success ms-2" id="sp-avisado"></span>
            </div>
            <p class="small text-muted mb-1" id="sp-datos"></p>
            <div class="border rounded-3 bg-light p-2 mb-3" id="sp-detalle" style="white-space:pre-line"></div>
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label small mb-1 d-block" for="sp-estado">Estado</label>
                    <select class="form-select form-select-sm" id="sp-estado"><?php foreach (Seguimiento::ESTADOS_PENDIENTE as $k => [$t]): ?><option value="<?= $k ?>"><?= $h($t) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-5"><label class="form-label small mb-1 d-block" for="sp-responsable">Responsable</label>
                    <select class="form-select form-select-sm" id="sp-responsable"><option value="0">Sin asignar</option><?php foreach ($asesores as $a): ?><option value="<?= (int) $a['id'] ?>"><?= $h($a['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label small mb-1 d-block" for="sp-limite">Fecha límite</label><input type="date" class="form-control form-control-sm" id="sp-limite"></div>
                <div class="col-12"><label class="form-label small mb-1 d-block" for="sp-solucion">Qué se hizo (este texto se le envía al cliente)</label><textarea class="form-control form-control-sm" id="sp-solucion" rows="3" maxlength="3000"></textarea></div>
                <div class="col-12"><label class="form-check small mb-0"><input type="checkbox" class="form-check-input" id="sp-grave"> <?= $sistema ? 'Es grave (le impide trabajar)' : 'Es grave' ?></label></div>
            </div>
        </div>
        <div class="modal-footer bg-white border-top py-2 px-3">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-ver-seguimiento>Ver la llamada</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            <?php if (!empty($perm['actualizar'])): ?><button type="button" class="btn btn-sm btn-primary" id="sp-btn"><i class="bi bi-check-lg me-1"></i>Guardar</button><?php endif; ?>
        </div>
    </div></div>
</div>

<!-- ═══ Referido ═══ -->
<div class="modal fade" id="modalSegReferido" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold d-flex gap-2 align-items-center"><i class="bi bi-people text-primary"></i><span id="sr-titulo"></span><span id="sr-estado"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <div class="d-flex gap-1 align-items-center flex-wrap border-bottom pb-2 mb-3" id="sr-avisar">
                <span class="small text-muted me-1">Avisar de la comisión a quien recomendó:</span>
                <button type="button" class="btn btn-sm btn-outline-success" data-comision="whatsapp" title="WhatsApp"><i class="bi bi-whatsapp"></i></button>
                <button type="button" class="btn btn-sm btn-outline-info" data-comision="correo" title="Correo"><i class="bi bi-envelope"></i></button>
                <span class="small text-success ms-2" id="sr-avisado"></span>
            </div>
            <dl class="row small mb-2" id="sr-datos"></dl>
            <div class="alert alert-warning small py-2 d-none" id="sr-nollamar">Quien recomienda pidió hablar primero con esta persona: todavía no la llame.</div>
            <div id="sr-pasos"></div>
        </div>
        <div class="modal-footer bg-white border-top py-2 px-3">
            <button type="button" class="btn btn-sm btn-outline-primary d-none" id="sr-btn-crm"><i class="bi bi-kanban me-1"></i>Crear en CRM</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-ver-seguimiento>Ver la llamada</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
        </div>
    </div></div>
</div>
