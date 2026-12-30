<?php
/**
 * Formulario de seguimiento que responde el cliente (standalone, sin login).
 * @var array|null $s     seguimiento
 * @var array|null $d     SeguimientoClientesService::getPublico()
 * @var string     $token
 */
$base = rtrim(BASE_URL ?? '', '/');
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $base . '/encuesta/' . rawurlencode($token);
$preguntas = array_map(static fn (array $p): array => [
    'id' => (int) $p['id'], 'texto' => $p['texto'], 'tipo' => $p['tipo'], 'texto_na' => $p['texto_na'],
    'opciones' => $p['opciones'] ? explode('|', $p['opciones']) : [], 'obligatoria' => (bool) $p['obligatoria']], $d['preguntas'] ?? []);
$modulos = array_map(static fn ($r, $n): array => ['ruta' => $r, 'nombre' => $n], array_keys($d['modulos'] ?? []), array_values($d['modulos'] ?? []));
$sistema = $d['sistema'] ?? true;
$marca = $d['marca'] ?? 'CaMaGaRe';
$logo = $sistema ? url_absoluta('image/logofinal.png') : $d['logo'];
$tituloPag = $sistema ? '¿Cómo le va con CaMaGaRe?' : '¿Cómo le fue con ' . $marca . '?';
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $h($tituloPag) ?></title>
    <meta property="og:title" content="<?= $h($tituloPag) ?>">
    <meta property="og:description" content="Unas pocas preguntas para mejorar el servicio.">
    <?php if ($logo !== ''): ?><meta property="og:image" content="<?= $h($logo) ?>">
    <link rel="shortcut icon" href="<?= $h($logo) ?>"><?php endif; ?>
    <?php require MVC_APP . '/views/partials/csrf.php'; ?>
    <link rel="stylesheet" href="<?= $base ?>/css/components/seguimiento_formulario.css?v=<?= asset_ver('/css/components/seguimiento_formulario.css') ?>">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f4f6f9; color: #1f2937; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; line-height: 1.5; }
        header { background: #fff; border-bottom: 1px solid #dee2e6; padding: 10px 16px; display: flex; align-items: center; gap: 10px; font-weight: 600; }
        header img { height: 34px; }
        main { max-width: 640px; margin: 0 auto; padding: 16px; }
        .caja { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; margin-bottom: 14px; }
        h1 { font-size: 1.3rem; margin: 0 0 6px; } h2 { font-size: 1.05rem; margin: 0 0 8px; } p { margin: 0 0 8px; }
        .gris { color: #5b6472; font-size: .92rem; white-space: pre-line; }
        .btn-p { width: 100%; min-height: 46px; border: 0; border-radius: 10px; background: #0d6efd; color: #fff; font-size: 1rem; font-weight: 600; cursor: pointer; }
        .btn-p:disabled { opacity: .6; }
        .msg { margin-top: 10px; font-size: .92rem; } .msg.mal { color: #b42318; } .msg.bien { color: #157347; }
        .campo { width: 100%; min-height: 42px; border: 1px solid #ced4da; border-radius: 8px; padding: 8px 10px; font: inherit; margin-bottom: 8px; }
        .video { display: block; padding: 10px 12px; border: 1px solid #dee2e6; border-radius: 8px; margin-bottom: 8px; text-decoration: none; color: #0d6efd; font-weight: 500; }
    </style>
</head>
<body>
<header><?php if ($logo !== ''): ?><img src="<?= $h($logo) ?>" alt=""><?php endif; ?><span><?= $h($marca) ?></span></header>
<main>
<?php if ($s === null): ?>
    <div class="caja" style="text-align:center;padding:48px 18px"><h1>Este formulario ya no está disponible</h1><p class="gris">El enlace no es válido o ya venció. Si desea contarnos algo, escriba a quien se lo envió.</p></div>
<?php elseif (!$d['completado']): ?>
    <div class="caja"><h1>Hola, <?= $h($s['contacto_nombre']) ?></h1><p class="gris"><?= $sistema ? 'Cuéntenos cómo le va con el sistema en ' . $h($s['empresa']) : 'Cuéntenos cómo le fue con nosotros' ?>. Son pocas preguntas y sus respuestas solo las ve nuestro equipo.</p></div>
    <div class="caja"><div id="form"></div>
        <button type="button" class="btn-p" id="enviar">Enviar respuestas</button><div class="msg" id="msg" role="alert"></div></div>
    <script src="<?= $base ?>/js/components/seguimiento_formulario.js?v=<?= asset_ver('/js/components/seguimiento_formulario.js') ?>"></script>
    <script>
    (function () {
        var caja = document.getElementById('form'), btn = document.getElementById('enviar'), msg = document.getElementById('msg'), enCurso = false;
        SEG_Formulario.pintar(caja, <?= json_encode($preguntas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode($modulos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, { cliente: true, productos: <?= json_encode($sistema ? null : \App\Helpers\Seguimiento::MOTIVOS_EMPRESA, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?> });
        btn.addEventListener('click', async function () {
            if (enCurso) return;
            enCurso = true; btn.disabled = true; msg.className = 'msg'; msg.textContent = 'Enviando…';
            var ok = false;
            try {
                var r = await fetch(<?= json_encode($url . '/enviar', JSON_HEX_TAG) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ respuestas: SEG_Formulario.leer(caja) }) });
                var j = await r.json();
                ok = !!j.ok;
                if (ok) { location.reload(); return; }
                msg.className = 'msg mal'; msg.textContent = j.mensaje || 'No se pudo enviar.';
            } catch (e) { msg.className = 'msg mal'; msg.textContent = 'No hay conexión. Intente de nuevo.'; }
            finally { if (!ok) { enCurso = false; btn.disabled = false; } }
        });
    })();
    </script>
<?php else: ?>
    <div class="caja"><h1>¡Gracias, <?= $h($s['contacto_nombre']) ?>!</h1><p class="gris">Recibimos sus respuestas. Si nos contó de algún problema, le llamaremos para resolverlo.</p></div>
    <?php if ($d['videos'] !== []): ?>
        <div class="caja"><h2>Estos videos le pueden ayudar</h2>
            <?php foreach ($d['videos'] as $v): ?><a class="video" href="<?= $h($v['url']) ?>" target="_blank" rel="noopener">▶ <?= $h($v['titulo']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($d['oferta']): ?>
        <div class="caja"><h2>¿Conoce a alguien a quien le sirva CaMaGaRe?</h2>
            <p>Si lo recomienda y contrata, usted recibe el <strong><?= $h($d['porcentaje']) ?>%</strong> de comisión.</p>
            <form id="ref" autocomplete="off">
                <input class="campo" name="nombre" placeholder="Nombre de la persona *" aria-label="Nombre" maxlength="200" required>
                <input class="campo" name="empresa_referida" placeholder="Empresa" aria-label="Empresa" maxlength="200">
                <input class="campo" name="telefono" type="tel" placeholder="Teléfono" aria-label="Teléfono" maxlength="30">
                <input class="campo" name="correo" type="email" placeholder="Correo" aria-label="Correo" maxlength="150">
                <label class="gris" style="display:block;margin-bottom:10px"><input type="checkbox" name="acepta_llamada" value="1"> Ya le comenté y acepta que lo llamen</label>
                <button class="btn-p" type="submit">Recomendar</button><div class="msg" id="msg" role="alert"></div>
            </form>
            <details style="margin-top:12px"><summary>Condiciones</summary><p class="gris"><?= $h($d['condiciones']) ?></p></details></div>
        <script>
        (function () {
            var f = document.getElementById('ref'), msg = document.getElementById('msg'), btn = f.querySelector('button'), enCurso = false, token = CMG_nuevoTokenGuardado();
            f.addEventListener('submit', async function (ev) {
                ev.preventDefault();
                if (enCurso) return;
                enCurso = true; btn.disabled = true; msg.className = 'msg'; msg.textContent = 'Enviando…';
                try {
                    var d = Object.fromEntries(new FormData(f)); d.token_guardado = token;
                    var r = await fetch(<?= json_encode($url . '/referido', JSON_HEX_TAG) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(d) });
                    var j = await r.json();
                    msg.className = 'msg ' + (j.ok ? 'bien' : 'mal'); msg.textContent = j.mensaje || 'No se pudo guardar.';
                    if (j.ok) { f.reset(); token = CMG_nuevoTokenGuardado(); }
                } catch (e) { msg.className = 'msg mal'; msg.textContent = 'No hay conexión. Intente de nuevo.'; }
                finally { enCurso = false; btn.disabled = false; }
            });
        })();
        </script>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
