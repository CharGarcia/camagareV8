<?php
/**
 * Cabecera común de las páginas de la Red Contable (públicas y panel).
 * @var string      $tituloPagina
 * @var string|null $subtitulo
 * @var string|null $barraDerecha  HTML de la barra superior (panel con sesión)
 * @var int|null    $anchoPagina   ancho máximo del contenido en px (760 por defecto; el expediente usa más)
 * @var string|null $cabezaExtra   HTML adicional dentro de <head> (estilos de la página)
 */
$subtitulo    = $subtitulo ?? null;
$barraDerecha = $barraDerecha ?? null;
$anchoPagina  = (int) ($anchoPagina ?? 760);
$cabezaExtra  = $cabezaExtra ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES) ?> — Red Contable CaMaGaRe</title>
    <?php require MVC_APP . '/views/partials/csrf.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); min-height: 100dvh; font-family: 'Segoe UI', sans-serif; }
        .page-header { background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 100%); color: #fff; padding: 1.6rem 1.25rem 1.4rem; }
        .page-top { background: #0f172a; color: #cbd5e1; font-size: .82rem; }
        .page-top a { color: #e2e8f0; text-decoration: none; }
        .page-top a:hover { color: #fff; }
        .form-label { font-size: .82rem; font-weight: 500; color: #374151; margin-bottom: .25rem; }
        .form-control, .form-select { font-size: .95rem; }
        .card { border-radius: 1rem; }
        .red-acuerdo li { margin-bottom: .35rem; }
        .red-trampa { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
    </style>
    <?= $cabezaExtra ?>
</head>
<body>
<?php if ($barraDerecha !== null): ?>
    <div class="page-top">
        <div class="container d-flex justify-content-between align-items-center py-2" style="max-width: <?= $anchoPagina ?>px;">
            <span><i class="bi bi-people me-1"></i>Red Contable CaMaGaRe</span>
            <span class="d-flex gap-3 align-items-center"><?= $barraDerecha ?></span>
        </div>
    </div>
<?php endif; ?>
<div class="page-header text-center">
    <div class="small text-uppercase opacity-75 fw-semibold mb-1" style="letter-spacing:.06em">Red Contable CaMaGaRe</div>
    <h4 class="mb-0 fw-bold"><?= htmlspecialchars($tituloPagina, ENT_QUOTES) ?></h4>
    <?php if ($subtitulo): ?>
        <div class="small opacity-75 mt-1"><?= htmlspecialchars($subtitulo, ENT_QUOTES) ?></div>
    <?php endif; ?>
</div>
<div class="container py-4" style="max-width: <?= $anchoPagina ?>px;">
