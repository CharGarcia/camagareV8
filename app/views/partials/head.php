<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="shortcut icon" type="image/png" href="<?= rtrim(BASE_URL ?? '', '/') ?>/image/logofinal.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.1/css/all.min.css" rel="stylesheet">
<?php require MVC_APP . '/views/partials/theme-vars.php'; ?>
<script>
    window.BASE_URL = '<?= rtrim(BASE_URL ?? '', '/') ?>';
    const BASE_URL = window.BASE_URL;
</script>
<!-- Token CSRF + interceptor. Va ANTES que cualquier otro script: envuelve
     fetch/XHR y los formularios para que el token viaje solo. Si se cargara
     después, las peticiones disparadas mientras tanto saldrían sin token. -->
<?php require MVC_APP . '/views/partials/csrf.php'; ?>
<link href="<?= rtrim(BASE_URL ?? '', '/') ?>/css/app.css?v=<?= asset_ver('/css/app.css') ?>" rel="stylesheet">
<link href="<?= rtrim(BASE_URL ?? '', '/') ?>/css/components/pestanas.css?v=<?= asset_ver('/css/components/pestanas.css') ?>" rel="stylesheet">
<link href="<?= rtrim(BASE_URL ?? '', '/') ?>/css/theme.css?v=<?= asset_ver('/css/theme.css') ?>" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
<!-- favoritos.js se carga en <head> para que CMG_initSort/guardarOrdenacionVista estén
     disponibles antes de los scripts inline de las vistas (que se ejecutan al parsear el body).
     Solo define funciones al cargar; su inicialización corre en DOMContentLoaded. -->
<script src="<?= rtrim(BASE_URL ?? '', '/') ?>/js/favoritos.js?v=<?= asset_ver('/js/favoritos.js') ?>"></script>
<!-- CMG_Bloqueo: bloqueo de edición concurrente entre módulos relacionados (genérico). -->
<script src="<?= rtrim(BASE_URL ?? '', '/') ?>/js/bloqueo-edicion.js?v=<?= asset_ver('/js/bloqueo-edicion.js') ?>"></script>
<!-- CMG_Geo: ubicación GPS precisa (muestreo con watchPosition). Clientes, Proveedores, Entregas. -->
<script src="<?= rtrim(BASE_URL ?? '', '/') ?>/js/geo_precisa.js?v=<?= asset_ver('/js/geo_precisa.js') ?>"></script>
<style>
    /* Prevent horizontal scrolling ("floating paper" effect on mobile) */
    html, body {
        overflow-x: hidden;
        width: 100%;
        position: relative;
    }
</style>
