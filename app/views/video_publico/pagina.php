<?php
/**
 * Página pública de un video de ayuda compartido (standalone, sin login).
 *
 * @var array<string,mixed>|null $video
 * @var string $token
 */
$base    = rtrim(BASE_URL ?? '', '/');
$titulo  = $video ? (string) $video['titulo'] : 'Video no disponible';
$descrip = $video ? trim((string) ($video['descripcion'] ?? '')) : '';
$urlBase = $base . '/video/' . rawurlencode($token);
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $h($titulo) ?> | CaMaGaRe</title>
    <?php if ($video): ?>
    <!-- Vista previa del enlace en WhatsApp -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="CaMaGaRe ERP">
    <meta property="og:title" content="<?= $h($titulo) ?>">
    <meta property="og:description" content="<?= $h($descrip !== '' ? $descrip : 'Video de ayuda de CaMaGaRe ERP') ?>">
    <meta property="og:url" content="<?= $h(url_absoluta('video/' . rawurlencode($token))) ?>">
    <meta property="og:image" content="<?= $h(url_absoluta('image/logofinal.png')) ?>">
    <?php endif; ?>
    <link rel="shortcut icon" type="image/png" href="<?= $base ?>/image/logofinal.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f4f6f9; color: #1f2937; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .vp-cab { background: #fff; border-bottom: 1px solid #dee2e6; padding: 10px 16px; display: flex; align-items: center; gap: 10px; font-weight: 600; }
        .vp-cab img { height: 34px; width: auto; }
        .vp-cont { max-width: 960px; margin: 0 auto; padding: 16px; }
        .vp-video { width: 100%; max-height: 75vh; display: block; background: #000; border-radius: 10px; aspect-ratio: 16 / 9; }
        h1 { font-size: 1.35rem; margin: 16px 0 6px; }
        p { margin: 0; color: #5b6472; line-height: 1.5; white-space: pre-line; }
        .vp-vacio { text-align: center; padding: 64px 16px; }
    </style>
</head>
<body>
    <header class="vp-cab"><img src="<?= $base ?>/image/logofinal.png" alt=""><span>CaMaGaRe ERP</span></header>
    <main class="vp-cont">
    <?php if ($video): ?>
        <video class="vp-video" id="vp-video" src="<?= $h($urlBase) ?>/archivo" controls playsinline preload="metadata"></video>
        <h1><?= $h($titulo) ?></h1>
        <?php if ($descrip !== ''): ?><p><?= $h($descrip) ?></p><?php endif; ?>
        <script>
        document.getElementById('vp-video').addEventListener('play', function () {
            fetch('<?= $h($urlBase) ?>/vista', { method: 'POST', credentials: 'same-origin' }).catch(function () { /* solo cuenta */ });
        }, { once: true });
        </script>
    <?php else: ?>
        <div class="vp-vacio">
            <h1>Este video ya no está disponible</h1>
            <p>El enlace no es válido o dejó de compartirse. Pida uno nuevo a la persona que se lo envió.</p>
        </div>
    <?php endif; ?>
    </main>
</body>
</html>
