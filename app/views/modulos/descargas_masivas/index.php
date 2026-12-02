<?php

/**
 * Descargas Masivas: PDF y/o XML de varios documentos de un mismo tipo (año, mes,
 * rango de fechas o rango de números; opcionalmente de un solo cliente/proveedor),
 * en un solo PDF o en un ZIP.
 *
 * Diseño: tarjeta de control fija (CLAUDE.md §9) — encabezado con el título,
 * cuerpo con los filtros y botones Limpiar / Mostrar, pie con los indicadores
 * de la verificación y el botón Descargar.
 *
 * @var string $titulo
 * @var array  $perm           ['ver','crear','actualizar','eliminar','todo']
 * @var string $rutaModulo
 * @var array  $tipos          [clave => etiqueta]
 * @var array  $tiposSinXml    claves de tipos sin XML disponible (solo admiten PDF)
 * @var array  $terceroPorTipo [tipo => 'cliente'|'proveedor'] filtro opcional por tercero
 * @var int    $umbralPdfUnico cantidad máxima para entregar PDF único en vez de ZIP
 */
$base       = rtrim(BASE_URL ?? '', '/');
$inicioMes  = date('Y-m-01'); // Rango de fechas: por defecto el mes actual completo
$finMes     = date('Y-m-t');
$idModulo   = basename($rutaModulo);
$anioActual = (int) date('Y');
$mesActual  = (int) date('n');
$meses      = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
               'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$lbl        = 'form-label small fw-bold mb-1 d-block text-muted text-uppercase';
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<style>
    /* Altura idéntica y explícita para todos los controles de filtros (CLAUDE.md §9). */
    #form-filtros-dm .form-select,
    #form-filtros-dm .form-control,
    #form-filtros-dm .input-group-text,
    #form-filtros-dm .btn { height:28px; font-size:.75rem; }
    #form-filtros-dm label.form-label { font-size:.65rem; }
    #dm-tercero-lista .list-group-item { font-size:.75rem; }
</style>

<div class="container-fluid pt-0 pb-3 px-0 px-md-3" id="modulo-<?= htmlspecialchars($idModulo) ?>">
<div id="dm-app"
     data-base="<?= htmlspecialchars($base) ?>"
     data-ruta="<?= htmlspecialchars($rutaModulo) ?>"
     data-tipos-sin-xml="<?= htmlspecialchars(json_encode(array_values($tiposSinXml))) ?>"
     data-tercero-por-tipo="<?= htmlspecialchars(json_encode($terceroPorTipo)) ?>">

    <!-- ── Tarjeta de control fija (título + filtros + indicadores) ── -->
    <div class="card cmg-control-card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-header bg-white border-bottom py-2 px-3">
            <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-zip me-2 text-primary"></i><?= htmlspecialchars($titulo) ?></h5>
        </div>

        <div class="card-body p-3">
            <form id="form-filtros-dm" onsubmit="event.preventDefault(); DM.verificar();"
                  class="d-flex flex-wrap align-items-start gap-2">

                <!-- Tipo de documento -->
                <div style="width:210px;">
                    <label class="<?= $lbl ?>" for="dm-tipo">Documento</label>
                    <select id="dm-tipo" class="form-select form-select-sm shadow-none border">
                        <?php foreach ($tipos as $clave => $etiqueta): ?>
                            <option value="<?= htmlspecialchars($clave) ?>"><?= htmlspecialchars($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Filtrar por -->
                <div style="width:140px;">
                    <label class="<?= $lbl ?>" for="dm-modo">Filtrar por</label>
                    <select id="dm-modo" class="form-select form-select-sm shadow-none border">
                        <option value="anio">Año</option>
                        <option value="mes" selected>Mes</option>
                        <option value="fecha">Rango de fechas</option>
                        <option value="numero">Número</option>
                    </select>
                </div>

                <!-- Mes (modo Mes) -->
                <div style="width:120px;" data-dm-modo="mes">
                    <label class="<?= $lbl ?>" for="dm-mes">Mes</label>
                    <select id="dm-mes" class="form-select form-select-sm shadow-none border">
                        <?php foreach ($meses as $i => $nombreMes): ?>
                            <option value="<?= $i + 1 ?>" <?= ($i + 1) === $mesActual ? 'selected' : '' ?>><?= $nombreMes ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Año (modos Año y Mes) -->
                <div style="width:85px;" data-dm-modo="anio mes">
                    <label class="<?= $lbl ?>" for="dm-anio">Año</label>
                    <select id="dm-anio" class="form-select form-select-sm shadow-none border">
                        <?php for ($a = $anioActual; $a >= $anioActual - 10; $a--): ?>
                            <option value="<?= $a ?>"><?= $a ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <!-- Rango de fechas -->
                <div style="width:115px;" data-dm-modo="fecha">
                    <label class="<?= $lbl ?>" for="dm-desde">Fecha desde</label>
                    <input type="date" id="dm-desde" class="form-control form-control-sm shadow-none border" value="<?= $inicioMes ?>">
                </div>
                <div style="width:115px;" data-dm-modo="fecha">
                    <label class="<?= $lbl ?>" for="dm-hasta">Fecha hasta</label>
                    <input type="date" id="dm-hasta" class="form-control form-control-sm shadow-none border" value="<?= $finMes ?>">
                </div>

                <!-- Rango de número -->
                <div style="width:105px;" data-dm-modo="numero">
                    <label class="<?= $lbl ?>" for="dm-numero-desde">Número desde</label>
                    <input type="number" min="1" id="dm-numero-desde" class="form-control form-control-sm shadow-none border" placeholder="Ej: 1">
                </div>
                <div style="width:105px;" data-dm-modo="numero">
                    <label class="<?= $lbl ?>" for="dm-numero-hasta">Número hasta</label>
                    <input type="number" min="1" id="dm-numero-hasta" class="form-control form-control-sm shadow-none border" placeholder="Ej: 100">
                </div>

                <!-- Formato -->
                <div style="width:95px;">
                    <label class="<?= $lbl ?>" for="dm-formato">Formato</label>
                    <select id="dm-formato" class="form-select form-select-sm shadow-none border"
                            title="Egresos, Ingresos y Cheques no tienen XML: solo PDF.">
                        <option value="pdf" selected>PDF</option>
                        <option value="xml">XML</option>
                        <option value="ambos">PDF + XML</option>
                    </select>
                </div>

                <!-- Entrega (solo formato PDF) -->
                <div style="width:175px;" id="dm-bloque-entrega">
                    <label class="<?= $lbl ?>" for="dm-entrega">Entrega del PDF</label>
                    <select id="dm-entrega" class="form-select form-select-sm shadow-none border"
                            title="Un solo PDF: une todos los documentos en un archivo si son hasta <?= (int) $umbralPdfUnico ?> (si son más, llegan en un ZIP). Documentos individuales: siempre un ZIP con un PDF por documento.">
                        <option value="unico" selected>Un solo PDF</option>
                        <option value="individual">Documentos individuales</option>
                    </select>
                </div>

                <!-- Cliente/Proveedor + botones: un solo ítem, para que salten juntos de línea -->
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div class="position-relative" style="width:440px;max-width:100%;">
                        <label class="<?= $lbl ?>" for="dm-tercero-texto">
                            <span id="dm-tercero-etiqueta">Cliente</span>
                            <span class="fw-normal text-lowercase">(opcional)</span>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="dm-tercero-texto" class="form-control border-start-0 px-1 shadow-none"
                                   autocomplete="off" placeholder="Todos — escribe nombre o identificación">
                            <button type="button" class="btn btn-outline-secondary" id="dm-tercero-limpiar"
                                    title="Quitar filtro" style="display:none;"><i class="bi bi-x-lg"></i></button>
                        </div>
                        <input type="hidden" id="dm-tercero-id" value="">
                        <div id="dm-tercero-lista" class="list-group shadow position-absolute"
                             style="display:none;z-index:1050;width:100%;max-height:240px;overflow-y:auto;margin-top:2px;"></div>
                    </div>

                    <div>
                        <label class="form-label small fw-bold mb-1 d-block">&nbsp;</label>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm px-2" onclick="DM.limpiar()" title="Limpiar filtros">
                                <i class="bi bi-eraser me-1"></i>Limpiar
                            </button>
                            <button type="submit" class="btn btn-success btn-sm px-2 shadow-sm" id="dm-btn-verificar" title="Mostrar cuántos documentos hay">
                                <i class="bi bi-search me-1"></i>Mostrar
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="card-footer bg-white border-top py-2 px-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="cmg-control-card__stats">
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-files bg-success bg-opacity-10 text-success"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="dm-stat-cantidad">—</div>
                            <div class="cmg-control-card__stat-label">Documentos</div>
                        </div>
                    </div>
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-box-arrow-down bg-primary bg-opacity-10 text-primary"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="dm-stat-salida">—</div>
                            <div class="cmg-control-card__stat-label">Se entrega como</div>
                        </div>
                    </div>
                    <div class="cmg-control-card__stat">
                        <i class="bi bi-speedometer2 bg-warning bg-opacity-10 text-warning"></i>
                        <div>
                            <div class="cmg-control-card__stat-value" id="dm-stat-limite">—</div>
                            <div class="cmg-control-card__stat-label">Máximo por descarga</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Ayuda -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body py-2 px-3 small text-muted">
            <i class="bi bi-info-circle me-1"></i>
            Elige el tipo de documento y el período (año, mes, rango de fechas o rango de número) y presiona
            <strong>Mostrar</strong> para saber cuántos documentos hay; luego <strong>Descargar</strong>.
            Con <strong>Un solo PDF</strong>, si son hasta <strong><?= (int) $umbralPdfUnico ?></strong>
            documentos se unen en un archivo; si son más (o eliges XML), llegan en un <strong>ZIP</strong>.
            <strong>Documentos individuales</strong> entrega siempre un ZIP con un PDF por documento.
            Opcionalmente, limita la descarga a un solo <strong>cliente</strong> o <strong>proveedor</strong>.
            El archivo se genera al momento y no queda guardado en el sistema.
        </div>
    </div>

    <!-- Resumen de la búsqueda: aparece al presionar «Mostrar» -->
    <div class="card border-0 shadow-sm rounded-3 mt-3" id="dm-resultado-card" style="display:none;">
        <div class="card-header bg-white border-bottom py-2 px-3">
            <h6 class="mb-0 fw-bold"><i class="bi bi-clipboard-check me-2 text-success"></i>Resumen de la descarga</h6>
        </div>
        <div class="card-body p-3">
            <div class="row g-3 align-items-center">
                <div class="col-12 col-md-auto text-center px-md-4">
                    <div class="display-6 fw-bold lh-1" id="dm-res-cantidad">0</div>
                    <div class="small text-muted">documentos encontrados</div>
                </div>
                <div class="col">
                    <table class="table table-sm table-borderless small mb-0">
                        <tbody id="dm-res-detalle"></tbody>
                    </table>
                </div>
            </div>
            <div class="alert py-2 small mt-3 mb-0" id="dm-resultado-alert" role="alert" style="display:none;"></div>
        </div>
        <div class="card-footer bg-white border-top py-2 px-3 text-end" id="dm-res-pie" style="display:none;">
            <button type="button" class="btn btn-primary btn-sm px-3" id="dm-btn-descargar" onclick="DM.descargar()">
                <i class="bi bi-download me-1"></i>Descargar
            </button>
        </div>
    </div>
</div>
</div>

<script src="<?= $base ?>/js/modulos/descargas_masivas.js?v=<?= asset_ver('/js/modulos/descargas_masivas.js') ?>"></script>
