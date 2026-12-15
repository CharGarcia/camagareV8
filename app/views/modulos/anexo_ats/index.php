<?php
/** @var string $titulo */
/** @var array  $perm */
/** @var array  $empresa */
/** @var int    $anioActual */
/** @var string $mesSugerido  Mes anterior al actual (01-12) */
/** @var int    $anioSugerido Año del mes anterior (en enero, el año pasado) */
/** @var string $rutaModulo */

$base     = BASE_URL;
$urlBase  = $base . '/' . $rutaModulo;
$idModulo = basename($rutaModulo);

$meses = [
    '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
    '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
    '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
];
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    /* Altura idéntica y explícita para todos los controles de la tarjeta de control */
    #form-ats .form-select,
    #form-ats .form-control,
    #form-ats .btn { height:28px; font-size:.75rem; }
    /* Las casillas van en una caja del mismo alto que los selects, para que la fila quede alineada */
    #form-ats .ats-opcion {
        height:28px; display:flex; align-items:center; gap:.35rem;
        padding:0 .6rem; border:1px solid #dee2e6; border-radius:.25rem;
        font-size:.75rem; background:#fff; white-space:nowrap;
    }
    #form-ats .ats-opcion .form-check-input { margin:0; }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?= htmlspecialchars($idModulo) ?>">

    <!-- ── Tarjeta de control fija (título + periodo + resumen) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-code me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
        </div>

        <div class="card-body p-3">
            <form id="form-ats" class="d-flex flex-wrap align-items-start gap-2"
                  data-mes-sugerido="<?= htmlspecialchars($mesSugerido) ?>"
                  data-anio-sugerido="<?= (int) $anioSugerido ?>">

                <!-- Mes (por defecto, el mes pasado: el ATS se presenta al mes siguiente) -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;" for="ats-mes">Mes</label>
                    <select class="form-select form-select-sm shadow-none border" name="mes" id="ats-mes" style="width:140px;">
                        <?php foreach ($meses as $cod => $nom):
                            // PHP convierte las claves '10', '11' y '12' en enteros: sin
                            // normalizar, esos meses nunca quedaban seleccionados y se veía Enero.
                            $cod = sprintf('%02d', (int) $cod); ?>
                            <option value="<?= $cod ?>" <?= $cod === (string) $mesSugerido ? 'selected' : '' ?>><?= $nom ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Año -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;" for="ats-anio">Año</label>
                    <select class="form-select form-select-sm shadow-none border" name="anio" id="ats-anio" style="width:100px;">
                        <?php for ($a = $anioActual; $a >= $anioActual - 5; $a--): ?>
                            <option value="<?= $a ?>" <?= $a === (int) $anioSugerido ? 'selected' : '' ?>><?= $a ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <!-- Reportar ventas es opcional: hay contribuyentes que presentan el anexo
                     solo con compras, liquidaciones y retenciones. -->
                <div>
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">Ventas</label>
                    <label class="ats-opcion" for="ats-ventas"
                           title="Desactívelo para generar el anexo solo con compras, liquidaciones y retenciones. Los comprobantes anulados se reportan igual.">
                        <input class="form-check-input" type="checkbox" value="1" id="ats-ventas" name="ventas">
                        Incluir el módulo de ventas
                    </label>
                </div>

                <!-- Semestral RIMPE: solo en junio y diciembre -->
                <div id="ats-semestral-wrap" style="display:none;">
                    <label class="form-label small fw-bold mb-1 d-block text-muted text-uppercase" style="font-size:.65rem;">RIMPE</label>
                    <label class="ats-opcion" for="ats-semestral">
                        <input class="form-check-input" type="checkbox" value="1" id="ats-semestral" name="semestral">
                        Declarar semestral
                    </label>
                </div>
            </form>
        </div>

        <!-- Pie: resumen del último anexo a la izquierda y botones a la derecha.
             «Generar» envía el formulario con form="…" aunque esté fuera de él. -->
        <div class="card-footer bg-white border-top py-2 px-3">
            <div class="cmg-control-card__pie">
                <div class="cmg-control-card__stats">
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-calendar3 bg-primary bg-opacity-10 text-primary"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="ats-stat-periodo">—</div>
                            <div class="cmg-control-card__stat-label">Periodo</div>
                        </div>
                    </div>
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-cart3 bg-success bg-opacity-10 text-success"></i>
                        <div>
                            <div class="cmg-control-card__stat-value text-success" id="ats-stat-compras">—</div>
                            <div class="cmg-control-card__stat-label">Compras</div>
                        </div>
                    </div>
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-receipt bg-info bg-opacity-10 text-info"></i>
                        <div>
                            <div class="cmg-control-card__stat-value text-info" id="ats-stat-ventas">—</div>
                            <div class="cmg-control-card__stat-label">Ventas</div>
                        </div>
                    </div>
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-exclamation-triangle bg-danger bg-opacity-10 text-danger"></i>
                        <div>
                            <div class="cmg-control-card__stat-value text-danger" id="ats-stat-errores">—</div>
                            <div class="cmg-control-card__stat-label">Errores</div>
                        </div>
                    </div>
                </div>
                <div class="cmg-control-card__acciones">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-2" id="ats-limpiar" title="Volver al mes pasado">
                        <i class="bi bi-eraser me-1"></i>Limpiar
                    </button>
                    <button type="submit" form="form-ats" class="btn btn-success btn-sm px-2 shadow-sm" id="ats-generar" title="Revisar y generar el anexo">
                        <i class="bi bi-gear me-1"></i>Generar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Aviso del periodo elegido: ya generado / descargado / presentado en el SRI ── -->
    <div id="ats-aviso-periodo" class="mb-3" hidden></div>

    <!-- ── Resultado de la revisión / generación ── -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-3" id="ats-resultado">
            <p class="text-muted small mb-0">
                Genera el archivo <code>ATmmaaaa.xml</code> del período a partir de las
                <strong>compras</strong>, <strong>liquidaciones de compra</strong> y sus
                <strong>retenciones</strong> registradas. El comprobante se reporta en el
                período de su fecha de registro contable. Elija el periodo y pulse
                <strong>Generar</strong>: primero se revisa y, si no hay errores, se genera.
            </p>
        </div>
    </div>
</div>

<script>
  window.BASE_URL   = '<?= $base ?>';
  window.R_MODULO   = '<?= $rutaModulo ?>';
  window.ID_EMPRESA = <?= (int) ($_SESSION['id_empresa'] ?? 0) ?>;
  // Marcar como presentado = crear; quitar la marca = eliminar.
  window.ATS_PERM   = { crear: <?= !empty($perm['crear']) ? 'true' : 'false' ?>, eliminar: <?= !empty($perm['eliminar']) ? 'true' : 'false' ?> };
</script>
<script src="<?= $base ?>/js/modulos/anexo_ats.js?v=<?= asset_ver('/js/modulos/anexo_ats.js') ?>"></script>
