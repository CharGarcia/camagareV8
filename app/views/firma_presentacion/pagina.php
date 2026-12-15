<?php
/**
 * Página pública de firma de la presentación anual (FirmaPresentacionController).
 * Standalone, sin sesión: la autorización es el token del enlace.
 *
 * @var string $vista 'detalle' | 'resultado'
 */
$base = rtrim(defined('BASE_URL') ? BASE_URL : '', '/');
$e = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Firma de estados financieros</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, Segoe UI, Roboto, Arial, sans-serif; background: #eef2f7; color: #1e293b; }
        .wrap { max-width: 640px; margin: 28px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 6px 22px rgba(15,40,80,.10); overflow: hidden; }
        .card-head { background: #1f3864; color: #fff; padding: 20px 24px; }
        .card-head h1 { font-size: 19px; margin: 0; font-weight: 700; }
        .card-head p { margin: 4px 0 0; font-size: 13px; opacity: .85; }
        .card-body { padding: 22px 24px; }
        .meta { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px 20px; margin-bottom: 14px; }
        .meta .lbl { font-size: 11px; color: #64748b; text-transform: uppercase; letter-spacing: .04em; }
        .meta .val { font-size: 15px; font-weight: 600; margin-top: 2px; }
        .docs { list-style: none; padding: 0; margin: 0 0 8px; border: 1px solid #e2e8f0; border-radius: 10px; }
        .docs li { display: flex; justify-content: space-between; align-items: center; padding: 11px 14px; border-bottom: 1px solid #e2e8f0; font-size: 14px; }
        .docs li:last-child { border-bottom: none; }
        .docs a { color: #1f4e79; font-weight: 600; text-decoration: none; font-size: 13px; }
        .tag { font-size: 11px; font-weight: 700; border-radius: 6px; padding: 3px 8px; margin-left: 8px; }
        .tag-ok { background: #dcfce7; color: #166534; }
        .tag-pend { background: #fef3c7; color: #92400e; }
        label { font-size: 13px; font-weight: 600; color: #334155; display: block; margin: 16px 0 6px; }
        input[type=file], input[type=password] { width: 100%; border: 1px solid #cbd5e1; border-radius: 9px; padding: 10px; font-size: 14px; background: #fff; }
        .check { display: flex; gap: 8px; align-items: flex-start; font-weight: 400; font-size: 13px; margin-top: 16px; }
        .btn { border: none; border-radius: 9px; padding: 13px 22px; font-size: 15px; font-weight: 700; cursor: pointer; width: 100%; margin-top: 18px; background: #16a34a; color: #fff; }
        .btn:disabled { opacity: .6; cursor: wait; }
        .aviso { border-radius: 9px; padding: 12px 14px; font-size: 14px; margin-bottom: 14px; }
        .aviso-ok { background: #dcfce7; color: #166534; }
        .aviso-error { background: #fee2e2; color: #991b1b; }
        .note { color: #64748b; font-size: 12px; margin-top: 14px; line-height: 1.5; }
        .result { text-align: center; padding: 16px 0; }
        .result .ico { font-size: 54px; line-height: 1; }
        .result h2 { margin: 14px 0 6px; font-size: 21px; }
        .result p { color: #475569; font-size: 15px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
    <?php if (($vista ?? '') === 'detalle'):
        $pendiente = $f['estado'] === 'pendiente';
        $url = $base . '/firmar-presentacion/' . rawurlencode($token);
    ?>
        <div class="card-head">
            <h1>Firma de estados financieros <?= (int) $f['anio'] ?></h1>
            <p><?= $e($f['empresa_nombre']) ?> · RUC <?= $e($f['empresa_ruc']) ?></p>
        </div>
        <div class="card-body">
            <?php if (!empty($aviso)): ?>
                <div class="aviso aviso-<?= $aviso[0] === 'ok' ? 'ok' : 'error' ?>"><?= $e($aviso[1]) ?></div>
            <?php endif; ?>
            <div class="meta">
                <div><div class="lbl">Firmante</div><div class="val"><?= $e($f['nombre']) ?></div></div>
                <div><div class="lbl">Identificación</div><div class="val"><?= $e($f['identificacion']) ?></div></div>
                <div style="grid-column: 1 / -1"><div class="lbl">En calidad de</div><div class="val"><?= $e($f['cargos']) ?></div></div>
            </div>
            <div class="lbl" style="font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px">Documentos</div>
            <ul class="docs">
                <?php foreach ($f['lista'] as $d): ?>
                <li>
                    <span><?= $e($d['nombre']) ?>
                        <span class="tag <?= $d['firmado'] ? 'tag-ok' : 'tag-pend' ?>"><?= $d['firmado'] ? 'Firmado' : 'Por firmar' ?></span></span>
                    <a href="<?= $e($url . '/pdf?documento=' . rawurlencode($d['documento'])) ?>" target="_blank" rel="noopener">Ver PDF</a>
                </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($pendiente && !$f['bloqueado']): ?>
            <form method="post" action="<?= $e($url . '/firmar') ?>" enctype="multipart/form-data" autocomplete="off"
                  onsubmit="var b=document.getElementById('btn-firmar'); if (b.disabled) return false; b.disabled=true; b.textContent='Firmando…';">
                <label for="firma">Archivo de su firma electrónica (.p12 o .pfx)</label>
                <input type="file" id="firma" name="firma" accept=".p12,.pfx" required>
                <label for="clave">Clave de su firma</label>
                <input type="password" id="clave" name="clave" required autocomplete="off">
                <label class="check"><input type="checkbox" name="acepto" value="1" required>
                    Revisé los documentos y acepto firmarlos electrónicamente.</label>
                <button type="submit" class="btn" id="btn-firmar">Firmar documentos</button>
            </form>
            <p class="note">Su firma electrónica y su clave se usan solo para firmar en este momento: no se guardan.
                El certificado debe estar vigente y ser de <?= $e($f['nombre']) ?> (identificación <?= $e($f['identificacion']) ?>).
                Cada firma se agrega al PDF sin alterar las firmas de las demás personas.</p>
            <?php elseif ($pendiente): ?>
                <div class="aviso aviso-error">Este enlace se bloqueó por demasiados intentos fallidos. Pida a la empresa un nuevo envío.</div>
            <?php else: ?>
                <p class="note">Ya firmó todos sus documentos. Puede descargarlos con «Ver PDF».</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="card-body">
            <div class="result">
                <div class="ico"><?= ($tipo ?? '') === 'ok' ? '✅' : 'ℹ️' ?></div>
                <h2><?= ($tipo ?? '') === 'ok' ? 'Listo' : 'Enlace no disponible' ?></h2>
                <p><?= $e($mensaje ?? '') ?></p>
            </div>
        </div>
    <?php endif; ?>
    </div>
</div>
</body>
</html>
