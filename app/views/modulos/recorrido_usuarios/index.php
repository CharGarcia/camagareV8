<?php
/**
 * Recorrido de usuarios de la app móvil: mapa + lista de paradas en orden de hora.
 * Variables: $rutaModulo, $usuarios, $idUsuario, $veTodos, $maxDias, $tipos, $activa, $acciones, $alertas,
 * $motivos, $columnas (ReportePersonalizacionService::pantallaJs, vista PARADAS).
 * Diseño de reporte estándar (CLAUDE.md §9): tarjeta de control fija (título + Personalizar,
 * filtros, indicadores) y debajo el mapa y la tabla, que crecen con la página.
 * Diseño funcional: docs/diseno/recorrido-usuarios-app-movil.md
 */
use App\Helpers\ColumnasReporte;
use App\Helpers\PreferenciasHelper;

$base = rtrim(BASE_URL, '/');
$h    = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$hoy  = date('Y-m-d');
$unSoloUsuario = !$veTodos;
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>
<link rel="stylesheet" href="<?= $base ?>/vendor/leaflet/leaflet.css">

<style>
    /* Altura idéntica y explícita para todos los controles de filtros. */
    #form-filtros-recorrido .form-select,
    #form-filtros-recorrido .form-control,
    #form-filtros-recorrido .input-group-text,
    #form-filtros-recorrido .btn { height:28px; font-size:.75rem; }
    #rec-mapa { height:320px; z-index:0; }
    .recorrido-scroll { overflow-x:auto; }
    /* Escritorio: mapa (50%) y tabla (50%) lado a lado, llenando el alto de la ventana.
       El alto real lo calcula el JS (--rec-alto); el calc es solo el respaldo. */
    @media (min-width: 992px) {
        .rec-panel { height:var(--rec-alto, calc(100vh - 250px)); min-height:420px; }
        .rec-panel #rec-mapa { flex:1 1 auto; height:auto; min-height:0; }
        .rec-panel .recorrido-scroll { flex:1 1 auto; min-height:0; overflow:auto; }
        .rec-panel .recorrido-scroll thead th { position:sticky; top:0; z-index:2; }
    }
    .recorrido-scroll thead th { background:#f8f9fa; box-shadow:0 1px 0 #dee2e6; white-space:nowrap; }
    .recorrido-scroll td { vertical-align:middle; }
    .recorrido-scroll tbody tr { cursor:pointer; }
    .recorrido-scroll .rec-check { width:32px; text-align:center; }
    .recorrido-scroll .rec-check input { cursor:pointer; }
    .recorrido-scroll tr.rec-activa > td { background:#e7f1ff; }
    .rec-num { display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px;
               border-radius:50%; color:#fff; font-size:.68rem; font-weight:700; }
    .rec-marcador { background:transparent; border:0; }
    .rec-marcador span { display:flex; align-items:center; justify-content:center; width:26px; height:26px;
                         border-radius:50%; color:#fff; font-size:.72rem; font-weight:700;
                         border:2px solid #fff; box-shadow:0 1px 4px rgba(0,0,0,.4); }
    .rec-alerta { font-size:.68rem; font-weight:600; }
    .rec-leyenda { font-size:.72rem; }
    #rec-usuarios-lista { max-height:92px; overflow-y:auto; }
    #rec-usuarios-lista .btn { font-size:.75rem; padding:2px 8px; }
    .rec-leyenda i { font-size:.6rem; }
    /* La tabla se extiende libremente hacia abajo; hace scroll la página, no un contenedor interno */
    @media (max-width: 767.98px) {
        #modulo-recorrido-usuarios .recorrido-scroll { max-height:none !important; height:auto !important; overflow-y:visible !important; }
    }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-recorrido-usuarios">

    <!-- ── Tarjeta de control fija (título + filtros + KPIs) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-geo-alt me-2 text-primary"></i>Recorrido de usuarios</h5>
            <?php // Botón «Personalizar» (columnas y orientación del PDF, por empresa): solo niveles 2 y 3. ?>
            <?= ColumnasReporte::boton($rutaModulo) ?>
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
                        <?php if ($veTodos): ?>
                            <option value="0" selected>Todos (ver quién tiene movimientos)</option>
                        <?php endif; ?>
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= !$veTodos && (int) $u['id'] === (int) $idUsuario ? 'selected' : '' ?>><?= $h($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Desde</label>
                    <input type="date" id="rec-desde" title="Al cambiarla, Fecha Hasta se ajusta sola (máximo <?= (int) $maxDias ?> días)" class="form-control form-control-sm shadow-none border" style="width:125px;" value="<?= $hoy ?>">
                </div>
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Fecha Hasta</label>
                    <input type="date" id="rec-hasta" title="Se consultan máximo <?= (int) $maxDias ?> días seguidos" class="form-control form-control-sm shadow-none border" style="width:125px;" value="<?= $hoy ?>">
                </div>
                <div<?= ColumnasReporte::filtro($rutaModulo, 'tipo') ?>>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Tipo <?= PreferenciasHelper::renderEstrellaFavorito($rutaModulo, 'rec-tipo', 'tipo') ?></label>
                    <select id="rec-tipo" class="form-select form-select-sm shadow-none border" style="width:180px;">
                        <?php foreach ($tipos as $v => $txt): ?>
                            <option value="<?= $h($v) ?>"><?= $h($txt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
        <!-- Pie: indicadores a la izquierda y botones a la derecha (el cuerpo lleva solo los filtros). -->
        <div class="card-footer bg-white border-top py-2 px-3">
          <div class="cmg-control-card__pie">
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
            <div class="cmg-control-card__acciones">
                <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="REC_limpiarFiltros()" title="Limpiar filtros">
                    <i class="bi bi-eraser me-1"></i>Limpiar
                </button>
                <button type="submit" form="form-filtros-recorrido" class="btn btn-primary btn-sm px-2 shadow-sm" title="Mostrar">
                    <i class="bi bi-search me-1"></i>Mostrar
                </button>
            </div>
          </div>
        </div>
    </div>

    <?php if ($veTodos): ?>
    <!-- ── Usuarios con movimientos en el periodo (se llena al pulsar Mostrar) ── -->
    <div class="card border-0 shadow-sm rounded-3 mb-3 d-none" id="rec-usuarios">
        <div class="card-body py-2 px-3 d-flex flex-wrap flex-md-nowrap align-items-start gap-2">
            <span class="small fw-bold text-nowrap pt-1"><i class="bi bi-people me-1 text-primary"></i>Usuarios con movimientos (<span id="rec-usuarios-n">0</span>)</span>
            <div id="rec-usuarios-lista" class="d-flex flex-wrap gap-1"></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── Mapa (izquierda) y tabla (derecha), 50% cada uno; en el celular, uno debajo del otro ── -->
    <div class="row g-3" id="rec-split">
    <div class="col-12 col-lg-6">
    <div class="card border-0 shadow-sm rounded-3 rec-panel d-flex flex-column">
        <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="small fw-bold"><i class="bi bi-map me-1 text-primary"></i>Mapa</span>
                <!-- Las opciones las arma el JS con las paradas en pantalla (pintarMenuGoogle) -->
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle" id="rec-btn-google" disabled
                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                            title="Abrir la ruta en Google Maps o descargarla para Google My Maps">
                        <i class="bi bi-google me-1"></i>Google Maps<span id="rec-google-n"></span>
                    </button>
                    <ul class="dropdown-menu shadow small" id="rec-menu-google" style="max-height:300px;overflow-y:auto;"></ul>
                </div>
            </div>
            <span class="rec-leyenda text-muted d-flex flex-wrap gap-3">
                <span><i class="bi bi-circle-fill" style="color:#0d6efd"></i> Registro</span>
                <span><i class="bi bi-circle-fill" style="color:#198754"></i> Cobro</span>
                <span><i class="bi bi-circle-fill" style="color:#6f42c1"></i> Compra / pago</span>
                <span><i class="bi bi-circle-fill" style="color:#fd7e14"></i> Entrega</span>
                <span><i class="bi bi-circle-fill" style="color:#20c997"></i> Asistencia</span>
                <span><i class="bi bi-circle-fill" style="color:#dc3545"></i> Con alerta</span>
            </span>
        </div>
        <div id="rec-mapa" class="rounded-bottom-3"></div>
    </div>
    </div>

    <!-- ── Tabla de paradas ── -->
    <div class="col-12 col-lg-6">
    <div class="card cmg-table-card w-100 border-0 shadow-sm rounded-3 rec-panel d-flex flex-column">
        <div class="card-header bg-white py-2 px-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h5 class="mb-0 small fw-bold"><i class="bi bi-list-ol me-1 text-primary"></i>Paradas en orden de hora</h5>
                    <!-- En el celular estos botones quedan solo con el ícono (el texto se ve desde md) -->
                    <div class="btn-group btn-group-sm ms-1">
                        <button type="button" class="btn btn-outline-danger" id="rec-btn-pdf" disabled onclick="REC_exportar('pdf')" title="Exportar a PDF">
                            <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline"> PDF</span>
                        </button>
                        <button type="button" class="btn btn-outline-success" id="rec-btn-excel" disabled onclick="REC_exportar('excel')" title="Exportar a Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i><span class="d-none d-md-inline"> Excel</span>
                        </button>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <small class="text-muted fw-medium" id="rec-count-label"></small>
                    <input type="search" class="form-control form-control-sm shadow-none border" style="width:200px;"
                           id="rec-buscador" placeholder="Filtrar tabla..." oninput="REC_filtrarTabla(this.value)">
                </div>
            </div>
        </div>
        <div class="card-body p-0 d-flex flex-column flex-grow-1" style="min-height:0;">
            <div class="recorrido-scroll w-100">
                <table class="table table-hover table-sm mb-0 align-middle small" id="tabla-recorrido">
                    <thead class="table-light" id="rec-thead"></thead>
                    <tbody id="rec-filas">
                        <tr><td class="text-center text-muted py-5">Elija los filtros y presione Mostrar.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>
    </div>
</div>

<?= ColumnasReporte::modal($rutaModulo) ?>

<script>
    window.REC_CFG = {
        url: <?= json_encode($base . '/' . $rutaModulo) ?>,
        hoy: <?= json_encode($hoy) ?>,
        maxDias: <?= (int) $maxDias ?>,
        acciones: <?= json_encode($acciones, JSON_UNESCAPED_UNICODE) ?>,
        alertas: <?= json_encode($alertas, JSON_UNESCAPED_UNICODE) ?>,
        motivos: <?= json_encode($motivos, JSON_UNESCAPED_UNICODE) ?>,
        columnas: <?= json_encode($columnas, JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="<?= $base ?>/vendor/leaflet/leaflet.js"></script>
<script src="<?= $base ?>/js/modulos/recorrido_usuarios.js?v=<?= asset_ver('/js/modulos/recorrido_usuarios.js') ?>"></script>
