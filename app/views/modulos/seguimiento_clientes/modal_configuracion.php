<?php
/**
 * Configuración del seguimiento a clientes: modal con pestañas y, aparte (hermano, no anidado), el de cada pregunta.
 * index.php lo incluye solo para niveles 2 y 3. El contenido llega de configuracionAjax (configuracion.php) al abrirlo.
 */
use App\Helpers\Seguimiento;
?>
<div class="modal fade" id="modalSegConfig" tabindex="-1" aria-labelledby="sc-titulo" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold" id="sc-titulo"><i class="bi bi-gear text-primary me-1"></i>Configuración del seguimiento a clientes</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body" id="sc-cuerpo" style="min-height:55vh"></div>
        <div class="modal-footer bg-white border-top py-2 px-3">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            <?php if (!empty($perm['actualizar'])): ?><button type="button" class="btn btn-sm btn-primary d-none" id="sc-guardar"><i class="bi bi-check-lg me-1"></i>Guardar configuración</button><?php endif; ?>
        </div>
    </div></div>
</div>

<div class="modal fade" id="modalSegPregunta" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content border-0 shadow-lg" id="sq-form">
    <div class="modal-header bg-white border-bottom py-2 px-3"><h6 class="modal-title fw-bold"><i class="bi bi-question-circle text-primary me-1"></i>Pregunta</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <input type="hidden" name="id">
        <label class="form-label small mb-1 d-block" for="sq-texto">Pregunta</label><textarea class="form-control form-control-sm mb-2" id="sq-texto" name="texto" rows="2" maxlength="300" required></textarea>
        <label class="form-label small mb-1 d-block" for="sq-tipo">Tipo de respuesta</label>
        <select class="form-select form-select-sm mb-2" id="sq-tipo" name="tipo"><?php foreach (Seguimiento::TIPOS_PREGUNTA as $k => $t): ?><option value="<?= $k ?>"><?= $h($t) ?></option><?php endforeach; ?></select>
        <div class="mb-2 d-none" id="sq-w-opciones"><label class="form-label small mb-1 d-block" for="sq-opciones">Opciones separadas por |</label><input class="form-control form-control-sm" id="sq-opciones" name="opciones" maxlength="500"></div>
        <div class="mb-2 d-none" id="sq-w-na"><label class="form-label small mb-1 d-block" for="sq-na">Opción «no aplica» (vacío = no se muestra)</label><input class="form-control form-control-sm" id="sq-na" name="texto_na" maxlength="80" placeholder="Ej.: No la ha usado"></div>
        <div class="mb-2"><span class="form-label small mb-1 d-block">Cuándo se hace</span>
            <?php foreach (Seguimiento::etapas($sistema) as $k => $t): ?><label class="form-check form-check-inline small"><input class="form-check-input" type="checkbox" name="etapas[]" value="<?= $k ?>"> <?= $h($t) ?></label><?php endforeach; ?></div>
        <div class="row g-2"><div class="col-4"><label class="form-label small mb-1 d-block" for="sq-orden">Orden</label><input type="number" class="form-control form-control-sm" id="sq-orden" name="orden" min="0" max="9999" value="10"></div>
            <div class="col-4"><label class="form-label small mb-1 d-block" for="sq-estado">Estado</label><select class="form-select form-select-sm" id="sq-estado" name="estado"><option value="activo">Activa</option><option value="inactivo">Inactiva</option></select></div>
            <div class="col-4 d-flex align-items-end"><label class="form-check small"><input class="form-check-input" type="checkbox" name="obligatoria" value="1"> Obligatoria</label></div></div>
    </div>
    <div class="modal-footer bg-white border-top py-2 px-3 d-flex justify-content-between"><button type="button" class="btn btn-sm btn-outline-danger" id="sq-eliminar"><i class="bi bi-trash me-1"></i>Eliminar</button>
        <div class="d-flex gap-2 ms-auto"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button><button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button></div></div>
</form></div></div>
