<?php
/** @var string $tipo Clave de PersonalizacionDocumento::TIPOS */
/** @var array $config Diseño vigente */
/** @var bool $disponible */
/** @var array $permisos */
use App\Helpers\PersonalizacionDocumento as P;

$base   = rtrim(BASE_URL, '/');
$ruta   = $base . '/modulos/plantillas-pdf';
$doc    = P::TIPOS[$tipo];
$editar = !empty($permisos['actualizar']) && $disponible;
$e      = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$json   = static fn ($v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<style>
.pf-modelos { display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; }
.pf-modelo { border:2px solid #dee2e6; border-radius:8px; padding:6px; cursor:pointer; text-align:center; font-size:.75rem; display:block; }
.pf-modelo:has(input:checked) { border-color:#0d6efd; background:#f0f6ff; }
.pf-modelo:has(input:focus-visible) { outline:2px solid #86b4f5; }
.pf-modelo input { position:absolute; opacity:0; }
.pf-mini { height:58px; background:#fff; border:1px solid #ced4da; border-radius:3px; padding:5px; margin-bottom:4px; overflow:hidden; }
.pf-mini i { display:block; height:7px; border:1px solid #495057; margin-bottom:3px; }
.pf-mini i:nth-child(2) { background:var(--pf-color, <?= $doc['colores']['clasico'] ?? '#dee2e6' ?>); }
.pf-mini.moderno i { border-width:0 0 1px; border-color:#adb5bd; }
.pf-mini.compacto i { height:4px; margin-bottom:2px; }
.pf-mini.franja { border-top:5px solid var(--pf-color, #1f4e79); }
.pf-color { width:22px; height:22px; border-radius:50%; border:1px solid #adb5bd; padding:0; }
.pf-titulo { font-size:.8rem; font-weight:600; margin-bottom:.5rem; }
#pf-visor { width:100%; height:calc(100dvh - 190px); min-height:420px; border:0; background:#6c757d; }
.pf-previa { position:sticky; top:calc(var(--cmg-sticky-h, 0px) + 8px); }
#pf-columnas td, #pf-columnas th { vertical-align:middle; }
@media (max-width: 575.98px) { .pf-modelos { grid-template-columns:repeat(2, 1fr); } }
@media (max-width: 991.98px) { .pf-previa { position:static; } #pf-visor { height:70vh; } }
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-0"><i class="bi bi-palette text-primary"></i> Personalizar <?= $e(mb_strtolower($doc['titulo'])) ?></h5>
        <p class="text-muted mb-0 small">Cambia cómo se ve el PDF de <?= $e($doc['plural']) ?> de esta empresa.<?= $doc['xml'] ? ' El XML del SRI no cambia.' : '' ?></p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <span id="pf-pendiente" class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning d-none">Cambios sin guardar</span>
        <a href="<?= $ruta ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
        <?php if ($editar): ?>
        <button type="button" id="pf-restablecer" class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-counterclockwise"></i> Restablecer</button>
        <button type="button" id="pf-guardar" class="btn btn-sm btn-success"><i class="bi bi-floppy"></i> Guardar</button>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach (P::TIPOS as $k => $t): ?>
    <li class="nav-item"><a class="nav-link py-1 px-3 small <?= $k === $tipo ? 'active' : '' ?>" href="<?= $ruta . '/' . $e($t['url']) ?>"><?= $e($t['titulo']) ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if (!$disponible): ?>
<div class="alert alert-warning py-2 small">Todavía no se puede guardar: falta ejecutar en la base de datos el SQL <code>2026-12-22_documentos_personalizacion.sql</code>.</div>
<?php elseif (!$editar): ?>
<div class="alert alert-info py-2 small">Puede probar opciones y ver el resultado, pero no tiene permiso para guardar.</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <form id="pf-form" autocomplete="off">
            <div class="card mb-3"><div class="card-body p-3">
                <div class="pf-titulo">Modelo</div>
                <div class="pf-modelos mb-3">
                    <?php foreach (P::MODELOS as $k => $m): ?>
                    <label class="pf-modelo" title="<?= $e($doc['modelos'][$k]) ?>">
                        <input type="radio" name="modelo" value="<?= $e($k) ?>">
                        <span class="pf-mini d-block <?= $e($k) ?>"><i></i><i></i><i></i><i></i></span>
                        <?= $e($m) ?>
                    </label>
                    <?php endforeach; ?>
                </div>
                <label class="form-label small d-block mb-1" for="pf-color">Color de los títulos</label>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
                    <input type="color" id="pf-color" class="form-control form-control-color form-control-sm" value="#1f4e79" title="Elegir color">
                    <?php foreach (['#1f4e79', '#0f766e', '#7a1f1f', '#b45309', '#5b21b6', '#343a40'] as $c): ?>
                    <button type="button" class="pf-color" data-color="<?= $c ?>" style="background:<?= $c ?>" title="<?= $c ?>" aria-label="Usar color <?= $c ?>"></button>
                    <?php endforeach; ?>
                    <button type="button" id="pf-sin-color" class="btn btn-sm btn-outline-secondary py-0">Usar el del modelo</button>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label small d-block mb-1" for="pf-fuente">Letra</label>
                        <select id="pf-fuente" class="form-select form-select-sm">
                            <?php foreach (P::FUENTES as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small d-block mb-1" for="pf-logo-tamano">Tamaño del logo</label>
                        <select id="pf-logo-tamano" class="form-select form-select-sm">
                            <?php foreach (P::LOGO_TAMANOS as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t['titulo']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small d-block mb-1" for="pf-logo-posicion">Posición del logo</label>
                        <select id="pf-logo-posicion" class="form-select form-select-sm">
                            <?php foreach (P::LOGO_POSICIONES as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if (P::avanzado($tipo)): ?>
                <div class="row g-2 mt-0">
                    <div class="col-8">
                        <label class="form-label small d-block mb-1" for="pf-hoja">Tipo de hoja</label>
                        <select id="pf-hoja" class="form-select form-select-sm">
                            <?php foreach (P::HOJAS as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t['titulo']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small d-block mb-1" for="pf-letra">Tamaño de letra</label>
                        <select id="pf-letra" class="form-select form-select-sm">
                            <?php foreach (P::LETRAS as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t['titulo']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                <div class="form-text">El logo se carga en los datos de la empresa (establecimiento o punto de emisión).</div>
            </div></div>

            <?php if (P::avanzado($tipo)): ?>
            <div class="card mb-3"><div class="card-body p-3">
                <div class="pf-titulo">Distribución de los cuadros</div>
                <div class="row g-2 mb-3">
                    <?php foreach ([
                        ['pf-lado-empresa', 'Encabezado', P::LADOS_EMPRESA], ['pf-ancho-encabezado', 'Ancho del encabezado', array_column(array_map(null, array_keys(P::ANCHOS_ENCABEZADO), array_column(P::ANCHOS_ENCABEZADO, 'titulo')), 1, 0)],
                        ['pf-lado-totales', 'Totales', P::LADOS_TOTALES], ['pf-ancho-totales', 'Ancho de los totales', array_column(array_map(null, array_keys(P::ANCHOS_TOTALES), array_column(P::ANCHOS_TOTALES, 'titulo')), 1, 0)],
                    ] as [$idSel, $rotulo, $lista]): ?>
                    <div class="col-6">
                        <label class="form-label small d-block mb-1" for="<?= $idSel ?>"><?= $e($rotulo) ?></label>
                        <select id="<?= $idSel ?>" class="form-select form-select-sm">
                            <?php foreach ($lista as $k => $t): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="row g-2">
                    <?php foreach (['orden_pie' => 'Orden junto a los totales', 'orden_final' => 'Orden al final'] as $k => $t): ?>
                    <div class="col-sm-6">
                        <div class="small mb-1"><?= $e($t) ?></div>
                        <ul class="list-group pf-orden" data-clave="<?= $k ?>" aria-label="<?= $e($t) ?>"></ul>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-text">Los cuadros vacíos no se imprimen.</div>
            </div></div>
            <?php endif; ?>

            <div class="card mb-3"><div class="card-body p-3">
                <div class="pf-titulo">Columnas de los ítems</div>
                <table class="table table-sm mb-1" style="font-size:.8rem">
                    <thead class="table-light"><tr><th style="width:60px">Ver</th><th>Título</th><?php if (P::avanzado($tipo)): ?><th style="width:85px">Ancho mm</th><?php endif; ?><th style="width:80px">Orden</th></tr></thead>
                    <tbody id="pf-columnas"></tbody>
                </table>
                <div class="form-text">El candado marca las columnas obligatorias. <?= $e($doc['nota_columnas']) ?><?php if (P::avanzado($tipo)): ?> Ancho vacío = automático (<?= P::COLUMNA_MIN ?> a <?= P::COLUMNA_MAX ?> mm); la descripción toma el espacio que sobra.<?php endif; ?></div>
            </div></div>

            <div class="card mb-3"><div class="card-body p-3">
                <div class="pf-titulo">Datos que se muestran</div>
                <div class="row g-1">
                    <?php foreach ($doc['datos'] as $k => [$t]): ?>
                    <div class="col-sm-6"><div class="form-check">
                        <input class="form-check-input pf-dato" type="checkbox" id="pf-d-<?= $e($k) ?>" data-clave="<?= $e($k) ?>">
                        <label class="form-check-label small" for="pf-d-<?= $e($k) ?>"><?= $e($t) ?></label>
                    </div></div>
                    <?php endforeach; ?>
                </div>
                <?php if (P::avanzado($tipo)): ?>
                <label class="form-label small d-block mb-1 mt-2" for="pf-ocultar-info">Otros datos de la información adicional que no se imprimen</label>
                <input type="text" id="pf-ocultar-info" class="form-control form-control-sm" maxlength="<?= P::LARGO_OCULTAR ?>" placeholder="Ej.: Correo del cliente, Bodega">
                <div class="form-text">Escriba los nombres como salen en la factura, separados por comas. Siguen viajando en el XML. El RUC Proveedor no se puede quitar.</div>
                <?php endif; ?>
            </div></div>

            <div class="card mb-3"><div class="card-body p-3">
                <div class="pf-titulo">Textos propios al final</div>
                <?php for ($i = 0; $i < P::MAX_TEXTOS; $i++): ?>
                <div class="mb-2 pf-texto">
                    <input type="text" class="form-control form-control-sm mb-1 pf-t-titulo" maxlength="<?= P::LARGO_TITULO ?>" placeholder="<?= ['Título (ej.: Cuentas bancarias)', 'Título (ej.: Condiciones)', 'Título'][$i] ?? 'Título' ?>" aria-label="Título del texto <?= $i + 1 ?>">
                    <textarea class="form-control form-control-sm pf-t-mensaje" rows="2" maxlength="<?= P::LARGO_MENSAJE ?>" placeholder="Contenido" aria-label="Contenido del texto <?= $i + 1 ?>"></textarea>
                </div>
                <?php endfor; ?>
                <div class="pf-titulo mt-3">Código QR</div>
                <input type="text" id="pf-qr" class="form-control form-control-sm mb-1" maxlength="<?= P::LARGO_QR ?>" placeholder="Enlace (ej.: https://www.miempresa.com)" aria-label="Enlace del código QR">
                <input type="text" id="pf-qr-texto" class="form-control form-control-sm" maxlength="<?= P::LARGO_QR_TEXTO ?>" placeholder="Texto junto al QR" aria-label="Texto junto al código QR">
                <div class="pf-titulo mt-3">Firmas</div>
                <select id="pf-firmas" class="form-select form-select-sm" aria-label="Firmas">
                    <?php foreach ($doc['firmas'] as $k => [$t]): ?><option value="<?= $e($k) ?>"><?= $e($t) ?></option><?php endforeach; ?>
                </select>
            </div></div>
        </form>
    </div>

    <div class="col-lg-7">
        <div class="card pf-previa">
            <div class="card-header bg-white py-2 px-3 d-flex align-items-center gap-2">
                <span class="small fw-semibold me-auto"><i class="bi bi-eye"></i> Vista previa <span id="pf-cargando" class="spinner-border spinner-border-sm text-primary d-none" role="status"></span></span>
                <select id="pf-ejemplo" class="form-select form-select-sm w-auto" aria-label="Documento de ejemplo">
                    <option value="">Ejemplo corto</option>
                    <option value="1">Ejemplo largo (45 ítems)</option>
                    <?php if (P::avanzado($tipo)): ?><option value="contado">Ejemplo de contado, sin descuento</option><?php endif; ?>
                </select>
                <a id="pf-abrir" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Abrir</a>
            </div>
            <div id="pf-error" class="alert alert-danger py-2 small m-2 d-none"></div>
            <iframe id="pf-visor" title="Vista previa del documento"></iframe>
        </div>
    </div>
</div>

<script>
window.PF_DATOS = {
    ruta: <?= $json($ruta) ?>,
    tipo: <?= $json($tipo) ?>,
    articulo: <?= $json($doc['articulo']) ?>,
    config: <?= $json($config) ?>,
    columnas: <?= $json($doc['columnas']) ?>,
    ancho: <?= $json(P::avanzado($tipo) ? ['min' => P::COLUMNA_MIN, 'max' => P::COLUMNA_MAX] : null) ?>,
    cuadros: <?= $json(P::avanzado($tipo) ? ['orden_pie' => P::CUADROS_PIE, 'orden_final' => P::CUADROS_FINAL] : (object) []) ?>,
    coloresModelo: <?= $json((object) $doc['colores']) ?>
};
</script>
<script src="<?= $base ?>/js/modulos/personalizar_documento.js?v=<?= asset_ver('/js/modulos/personalizar_documento.js') ?>"></script>
