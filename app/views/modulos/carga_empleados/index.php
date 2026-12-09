<?php

/** @var array $perm */
/** @var string $rutaModulo */
/** @var string $regionDefecto */
/** @var bool $soloPropios */

$urlCarga = rtrim(BASE_URL, '/') . '/' . ltrim($rutaModulo, '/');
?>

<!-- Página con pasos ENCIMA de la tabla de resultados: el app-shell (título +
     una sola tabla a pantalla completa) no aplica. -->
<script>
    document.body.classList.add('cmg-no-app-shell');
</script>

<div class="container-fluid py-3" id="modulo-carga-empleados">
    <div class="mb-3 px-3">
        <h5 class="mb-1 fw-bold">
            <i class="bi bi-person-badge text-success me-2"></i> Carga de Empleados
        </h5>
        <p class="text-muted small mb-0">
            Suba el archivo <strong>Rol de empleados</strong> que descarga del portal del IESS
            (tal como sale, sin modificarlo) o la <strong>plantilla de Excel</strong> de empleados.
            Las cédulas que no existen se <strong>crean</strong>; en las que ya existen se le muestran
            las diferencias y usted marca cuáles actualizar. Nada se guarda hasta que lo confirme,
            y desde aquí no se elimina ningún empleado.
        </p>
    </div>


    <?php require __DIR__ . '/_panel.php'; ?>

</div>
