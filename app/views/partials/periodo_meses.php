<?php
/**
 * Selectores «Desde mes» y «Hasta mes» para los filtros de un reporte, junto al de Año (filtro_anio):
 * llenan fecha_inicio y fecha_fin (public/js/components/periodo_meses.js). «—» = fechas a mano.
 *
 * @var string $mesesDiv   Atributos del <div> de cada campo (ancho o columna).
 * @var string $mesesLabel Atributos de cada <label>.
 */
$mesesNombres = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
foreach (['filtro_mes_desde' => ['Desde mes', 1], 'filtro_mes_hasta' => ['Hasta mes', 12]] as $idMes => [$rotuloMes, $mesInicial]): ?>
<div <?= $mesesDiv ?>>
    <label <?= $mesesLabel ?> for="<?= $idMes ?>"><?= $rotuloMes ?></label>
    <select class="form-select form-select-sm shadow-none border" id="<?= $idMes ?>" onchange="CMG_fechasDesdeMeses(this.id)">
        <option value="" hidden>—</option>
        <?php foreach ($mesesNombres as $numMes => $nombreMes): ?>
            <option value="<?= $numMes ?>" <?= $numMes === $mesInicial ? 'selected' : '' ?>><?= $nombreMes ?></option>
        <?php endforeach; ?>
    </select>
</div>
<?php endforeach; ?>
<script src="<?= BASE_URL ?>/js/components/periodo_meses.js?v=<?= asset_ver('/js/components/periodo_meses.js') ?>"></script>
