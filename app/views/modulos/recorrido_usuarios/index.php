<?php
/**
 * Recorrido de usuarios de la app móvil: mapa + lista de paradas en orden de hora.
 * Variables: $rutaModulo, $usuarios, $idUsuario, $tipos, $activa, $acciones, $alertas, $motivos.
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 */
$base = rtrim(BASE_URL, '/');
$h    = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$hoy  = date('Y-m-d');
$unSoloUsuario = count($usuarios) <= 1;
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<link rel="stylesheet" href="<?= $base ?>/vendor/leaflet/leaflet.css">

<style>
    #form-filtros-recorrido .form-select,
    #form-filtros-recorrido .form-control,
    #form-filtros-recorrido .input-group-text,
    #form-filtros-recorrido .btn { height:28px; font-size:.75rem; }
    #rec-mapa { height:calc(100dvh - 330px); min-height:380px; border-radius:0 0 .5rem .5rem; z-index:0; }
    .recorrido-scroll { overflow-x:auto; }
    .recorrido-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; font-size:.72rem; }
    .recorrido-scroll td { font-size:.75rem; vertical-align:middle; }
    .recorrido-scroll tr.rec-activa > td { background:#e7f1ff; }
    .recorrido-scroll tbody tr { cursor:pointer; }
    .rec-num { display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px;
               border-radius:50%; color:#fff; font-size:.68rem; font-weight:700; }
    .rec-marcador { background:transparent; border:0; }
    .rec-marcador span { display:flex; align-items:center; justify-content:center; width:26px; height:26px;
                         border-radius:50%; color:#fff; font-size:.72rem; font-weight:700;
                         border:2px solid #fff; box-shadow:0 1px 4px rgba(0,0,0,.4); }
    .rec-alerta { font-size:.65rem; }
    @media (max-width: 767.98px) {
        #modulo-recorrido-usuarios .recorrido-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
        #rec-mapa { height:320px; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-recorrido-usuarios">

    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-geo-alt me-2 text-primary"></i>Recorrido de usuarios</h5>
        </div>
        <div class="card-body p-3">
            <?php if (!$activa): ?>
                <div class="alert alert-warning py-2 small mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    Esta empresa no registra la ubicación de las acciones de la app. Solo verás entregas y marcaciones de asistencia.
                    Se activa en <b>Configuración de Empresa → pestaña Recorrido de usuarios</b>.
                </div>
            <?php endif; ?>
            <form id="form-filtros-recorrido" onsubmit="event.preventDefault(); REC_cargar();" class="d-flex flex-wrap align-items-start gap-2">
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Usuario</label>
                    <select id="rec-usuario" class="form-select form-select-sm shadow-none border" style="width:240px;" <?= $unSoloUsuario ? 'disabled' : '' ?>>
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) $idUsuario ? 'selected' : '' ?>><?= $h($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Desde</label>
                    <input type="date" id="rec-desde" class="form-control form-control-sm shadow-none border" style="width:125px;" value="<?= $hoy ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Hasta</label>
                    <input type="date" id="rec-hasta" class="form-control form-control-sm shadow-none border" style="width:125px;" value="<?= $hoy ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo</label>
                    <select id="rec-tipo" class="form-select form-select-sm shadow-none border" style="width:170px;">
                        <?php foreach ($tipos as $v => $txt): ?>
                            <option value="<?= $h($v) ?>"><?= $h($txt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div>
                        <label class="form-label small mb-1 d-block" style="font-size:.65rem;">&nbsp;</label>
                        <div class="d-flex gap-1">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Mostrar</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" title="Exportar PDF" onclick="REC_exportar('exportarPdf')"><i class="bi bi-file-earmark-pdf"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-success" title="Exportar Excel" onclick="REC_exportar('exportarExcel')"><i class="bi bi-file-earmark-excel"></i></button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <div class="card-footer bg-white border-top py-2 px-3">
            <div class="cmg-control-card__stats">
                <div class="cmg-control-card__stat">
                    <i class="bi bi-pin-map bg-primary bg-opacity-10 text-primary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="rec-stat-paradas">0</div>
                        <div class="cmg-control-card__stat-label">Paradas</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-geo bg-secondary bg-opacity-10 text-secondary"></i>
                    <div>
                        <div class="cmg-control-card__stat-value" id="rec-stat-sinubic">0</div>
                        <div class="cmg-control-card__stat-label">Sin ubicación</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-exclamation-triangle bg-danger bg-opacity-10 text-danger"></i>
                    <div>
                        <div class="cmg-control-card__stat-value text-danger" id="rec-stat-lejos">0</div>
                        <div class="cmg-control-card__stat-label">Lejos del cliente (&gt; <span id="rec-stat-alerta">200</span> m)</div>
                    </div>
                </div>
                <div class="cmg-control-card__stat">
                    <i class="bi bi-signpost-split bg-success bg-opacity-10 text-success"></i>
                    <div>
                        <div class="cmg-control-card__stat-value"><span id="rec-stat-km">0</span> km</div>
                        <div class="cmg-control-card__stat-label">Distancia aprox. (línea recta)</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 small fw-bold"><i class="bi bi-map me-1"></i>Mapa</div>
                <div id="rec-mapa"></div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 small fw-bold"><i class="bi bi-list-ol me-1"></i>Paradas en orden de hora</div>
                <div class="card-body p-0">
                    <div class="recorrido-scroll">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Hora</th>
                                    <th>Acción</th>
                                    <th>Cliente / proveedor</th>
                                    <th class="text-end">±m</th>
                                </tr>
                            </thead>
                            <tbody id="rec-filas">
                                <tr><td colspan="5" class="text-center text-muted py-4">Elige el usuario y el día y toca «Mostrar».</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    window.REC_CFG = {
        url: <?= json_encode($base . '/' . $rutaModulo) ?>,
        acciones: <?= json_encode($acciones, JSON_UNESCAPED_UNICODE) ?>,
        alertas: <?= json_encode($alertas, JSON_UNESCAPED_UNICODE) ?>,
        motivos: <?= json_encode($motivos, JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="<?= $base ?>/vendor/leaflet/leaflet.js"></script>
<script src="<?= $base ?>/js/modulos/recorrido_usuarios.js?v=<?= asset_ver('/js/modulos/recorrido_usuarios.js') ?>"></script>
