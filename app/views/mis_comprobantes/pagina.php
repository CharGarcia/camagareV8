<?php
/**
 * Portal público «Mis comprobantes» (sin login, todas las empresas). Vista standalone:
 * arma su propio <head>. No lleva partials/csrf.php: el controlador es público y usa
 * su propio token de formulario (_pc).
 *
 * $vista = identificar | elegir | codigo | enlace | listado | resultado
 */
use App\Services\PortalComprobantesService as PCS;

$e = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$error = (string) ($error ?? '');
$aviso = (string) ($aviso ?? '');
$csrfInput = '<input type="hidden" name="_pc" value="' . $e($csrf) . '">';

// Enlace del listado conservando filtros (cambiando solo lo indicado).
$f = $filtros ?? ['tipo' => '', 'id_empresa' => 0, 'desde' => '', 'hasta' => '', 'q' => '', 'pagina' => 1];
$enlace = function (array $cambios) use ($f, $url, $e): string {
    $p = array_merge(['tipo' => $f['tipo'], 'empresa' => $f['id_empresa'] ?: '', 'desde' => $f['desde'], 'hasta' => $f['hasta'], 'q' => $f['q'], 'pagina' => 1], $cambios);
    if ((int) $p['pagina'] <= 1) {
        unset($p['pagina']);
    }
    $p = array_filter($p, fn($v) => $v !== '' && $v !== null && $v !== 0);
    return $e($url() . ($p ? '?' . http_build_query($p) : ''));
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Mis comprobantes electrónicos</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px 10px; background: #f4f6f9; font-family: Arial, Helvetica, sans-serif; color: #222; }
        .caja { max-width: 860px; margin: 0 auto; background: #fff; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.08); overflow: hidden; }
        .caja.angosta { max-width: 460px; }
        .cab { background: #21496b; color: #fff; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .cab h1 { margin: 0; font-size: 19px; }
        .cab p { margin: 4px 0 0; font-size: 13px; opacity: .9; }
        .cab a { color: #fff; font-size: 13px; }
        .cuerpo { padding: 22px; }
        label { display: block; font-size: 13px; font-weight: bold; color: #444; margin: 0 0 5px; }
        input[type="text"], input[type="date"], input[type="search"], select {
            width: 100%; padding: 10px; border: 1px solid #ced4da; border-radius: 6px; font-size: 16px; font-family: inherit; background: #fff; color: #222;
        }
        input:focus, select:focus { outline: none; border-color: #21496b; box-shadow: 0 0 0 3px rgba(33,73,107,.15); }
        .codigo { font-size: 26px; letter-spacing: 8px; text-align: center; font-weight: bold; }
        .fila-codigo { display: flex; gap: 8px; align-items: stretch; }
        .fila-codigo .codigo { flex: 1; min-width: 0; }
        .fila-codigo .btn { white-space: nowrap; padding: 0 14px; font-size: 14px; }
        .ayuda { font-size: 12px; color: #6c757d; margin: 6px 0 0; line-height: 1.5; }
        .aviso { padding: 11px 14px; border-radius: 8px; font-size: 13px; line-height: 1.5; margin-bottom: 16px; }
        .aviso.error { background: #fdecea; border-left: 4px solid #dc3545; color: #842029; }
        .aviso.info { background: #fff8e1; border-left: 4px solid #ffc107; color: #664d03; }
        .btn { display: inline-block; padding: 12px 16px; border-radius: 8px; font-size: 15px; font-weight: bold; cursor: pointer; text-decoration: none; text-align: center; border: 1px solid #21496b; }
        .btn.principal { width: 100%; background: #21496b; color: #fff; margin-top: 10px; }
        .btn.principal[disabled] { opacity: .6; cursor: wait; }
        .btn.sec { background: #fff; color: #21496b; }
        .btn.chico { padding: 6px 10px; font-size: 13px; }
        .enlace { color: #21496b; font-weight: bold; font-size: 14px; text-decoration: none; display: inline-block; margin-top: 14px; }
        .opcion { display: flex; gap: 10px; align-items: center; padding: 12px; border: 1px solid #dee2e6; border-radius: 8px; margin-bottom: 8px; cursor: pointer; font-size: 15px; }
        .opcion input { width: 18px; height: 18px; }
        .chips { display: flex; gap: 6px; flex-wrap: wrap; margin: 0 0 12px; }
        .chip { font-size: 12px; padding: 5px 10px; border-radius: 14px; border: 1px solid #ced4da; color: #333; text-decoration: none; white-space: nowrap; }
        .chip.activo { background: #21496b; border-color: #21496b; color: #fff; }
        .chip.cero { color: #aaa; }
        .filtros { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 14px; }
        .filtros > div { flex: 1 1 140px; }
        .filtros .empresa { flex: 2 1 220px; }
        .filtros select, .filtros input { padding: 8px; font-size: 14px; }
        .doc { display: flex; gap: 10px; align-items: center; border-top: 1px solid #eef0f3; padding: 11px 2px; }
        .doc:first-child { border-top: 0; }
        .doc input[type="checkbox"] { width: 18px; height: 18px; flex: 0 0 auto; }
        .doc .info { flex: 1 1 auto; min-width: 0; }
        .doc .tit { font-weight: bold; font-size: 14px; }
        .doc .sub { font-size: 12px; color: #6c757d; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .doc .monto { font-weight: bold; font-size: 14px; white-space: nowrap; text-align: right; }
        .doc .acc { display: flex; gap: 6px; flex: 0 0 auto; }
        .doc.anulado .tit { text-decoration: line-through; color: #888; }
        .badge-anulado { font-size: 11px; background: #fdecea; color: #b00020; padding: 2px 6px; border-radius: 4px; margin-left: 4px; text-decoration: none; display: inline-block; }
        .barra { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin: 10px 0 4px; font-size: 13px; color: #555; }
        .paginas { display: flex; gap: 6px; align-items: center; }
        .vacio { text-align: center; color: #6c757d; padding: 30px 10px; font-size: 14px; }
        .pie { font-size: 11px; color: #999; text-align: center; margin-top: 14px; line-height: 1.5; }
        @media (max-width: 600px) {
            .cuerpo { padding: 16px; }
            .doc { flex-wrap: wrap; }
            .doc .info { flex: 1 1 calc(100% - 120px); }
            .doc .acc { width: 100%; padding-left: 28px; }
            .doc .acc .btn { flex: 1 1 0; }
        }
    </style>
</head>
<body>
<div class="caja <?= $vista === 'listado' ? '' : 'angosta' ?>">
    <div class="cab">
        <div>
            <h1>Mis comprobantes electrónicos</h1>
            <p>Facturas, notas de crédito, retenciones y más</p>
        </div>
        <?php if ($vista === 'listado'): ?>
            <a href="<?= $e($url('salir')) ?>">Salir</a>
        <?php endif; ?>
    </div>
    <div class="cuerpo">
        <?php if ($error !== ''): ?><div class="aviso error"><?= $e($error) ?></div><?php endif; ?>
        <?php if ($aviso !== ''): ?><div class="aviso info"><?= $e($aviso) ?></div><?php endif; ?>

        <?php if ($vista === 'identificar'): ?>
            <form method="post" action="<?= $e($url('correos')) ?>" onsubmit="this.querySelector('button').disabled=true">
                <?= $csrfInput ?>
                <label for="identificacion">Cédula, RUC o pasaporte</label>
                <input type="text" id="identificacion" name="identificacion" inputmode="text" autocomplete="off" maxlength="20" required autofocus
                       value="<?= $e($identificacion ?? '') ?>" placeholder="1712345678">
                <p class="ayuda">Verá los comprobantes que le emitieron las empresas que usan este sistema. Para proteger su información le enviaremos un código a su correo registrado.</p>
                <button type="submit" class="btn principal">Continuar</button>
            </form>

        <?php elseif ($vista === 'elegir'): ?>
            <form method="post" action="<?= $e($url('codigo')) ?>" onsubmit="this.querySelector('button').disabled=true">
                <?= $csrfInput ?>
                <p style="margin:0 0 12px;font-size:14px;line-height:1.5;">
                    <?= !empty($agregando)
                        ? 'Elija otro correo registrado para ver también los comprobantes de las empresas que lo tienen:'
                        : '¿A qué correo le enviamos el código? Son los correos registrados por las empresas que le emiten comprobantes:' ?>
                </p>
                <?php foreach (($correos ?? []) as $i => $c): ?>
                    <label class="opcion"><input type="radio" name="opcion" value="<?= (int) $i ?>" <?= $i === 0 ? 'checked' : '' ?>> <?= $e($c) ?></label>
                <?php endforeach; ?>
                <p class="ayuda">Solo verá los comprobantes de las empresas que tienen registrado el correo que verifique.</p>
                <button type="submit" class="btn principal">Enviar código</button>
            </form>
            <a class="enlace" href="<?= $e($url()) ?>">← <?= !empty($agregando) ? 'Volver a mis comprobantes' : 'Usar otra identificación' ?></a>

        <?php elseif ($vista === 'codigo'): ?>
            <form method="post" action="<?= $e($url('verificar')) ?>" id="form-codigo" onsubmit="this.querySelector('button[type=submit]').disabled=true">
                <?= $csrfInput ?>
                <p style="margin:0 0 12px;font-size:14px;line-height:1.5;">Enviamos un código de 6 dígitos a <b><?= $e($correo ?? '') ?></b>. Revise también la carpeta de correo no deseado.</p>
                <label for="codigo">Código</label>
                <div class="fila-codigo">
                    <input type="text" id="codigo" name="codigo" class="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus>
                    <button type="button" id="btn-pegar" class="btn sec" hidden>Pegar código</button>
                </div>
                <p class="ayuda">Copie el código del correo y pulse <b>Pegar código</b>, o escríbalo. Vence en 10 minutos.</p>
                <button type="submit" class="btn principal">Ver mis comprobantes</button>
            </form>
            <a class="enlace" href="<?= $e($url()) ?>">← Pedir otro código</a>
            <script>
            (function () {
                const form = document.getElementById('form-codigo');
                const input = document.getElementById('codigo');
                const pegar = document.getElementById('btn-pegar');
                // Deja solo los dígitos (al copiar del correo pueden venir espacios) y envía al completar 6.
                const fijar = (texto) => {
                    const d = String(texto || '').replace(/\D+/g, '').slice(0, 6);
                    input.value = d;
                    if (d.length === 6 && !form.dataset.enviado) {
                        form.dataset.enviado = '1';
                        form.requestSubmit ? form.requestSubmit() : form.submit();
                    }
                };
                input.addEventListener('input', () => fijar(input.value));
                // El portapapeles solo se puede leer en https (o localhost) y si el navegador lo permite.
                if (navigator.clipboard && navigator.clipboard.readText && window.isSecureContext) {
                    pegar.hidden = false;
                    pegar.addEventListener('click', async () => {
                        try {
                            const t = String(await navigator.clipboard.readText());
                            if (t.replace(/\D+/g, '').length >= 6) { fijar(t); return; }
                            alert('No hay un código de 6 dígitos copiado. Cópielo del correo e intente de nuevo.');
                        } catch (e) {
                            alert('Su navegador no permitió leer lo copiado. Mantenga presionado el campo y elija Pegar.');
                        }
                        input.focus();
                    });
                }
            })();
            </script>

        <?php elseif ($vista === 'listado'): ?>
            <p style="margin:0 0 12px;font-size:13px;color:#555;line-height:1.5;">
                Identificación <b><?= $e($identificacion) ?></b> · Correo verificado: <?= $e(implode(', ', $correos)) ?>
                <?php if (!empty($hay_pendientes)): ?>
                    · <a href="<?= $e($url('otro-correo')) ?>" style="color:#21496b;font-weight:bold;">Verificar otro correo</a>
                <?php endif; ?>
            </p>

            <div class="chips">
                <a class="chip <?= $f['tipo'] === '' ? 'activo' : '' ?>" href="<?= $enlace(['tipo' => '']) ?>">Todos <?= array_sum($por_tipo) ?></a>
                <?php foreach (PCS::ETIQUETAS_PLURAL as $t => $nom): if (($por_tipo[$t] ?? 0) === 0 && $f['tipo'] !== $t) continue; ?>
                    <a class="chip <?= $f['tipo'] === $t ? 'activo' : '' ?>" href="<?= $enlace(['tipo' => $t]) ?>"><?= $e($nom) ?> <?= (int) $por_tipo[$t] ?></a>
                <?php endforeach; ?>
            </div>

            <form class="filtros" method="get" action="<?= $e($url()) ?>">
                <input type="hidden" name="tipo" value="<?= $e($f['tipo']) ?>">
                <?php if (count($empresas) > 1): ?>
                <div class="empresa">
                    <label for="empresa">Empresa emisora</label>
                    <select id="empresa" name="empresa" onchange="this.form.submit()">
                        <option value="">Todas (<?= count($empresas) ?>)</option>
                        <?php foreach ($empresas as $id => $em): ?>
                            <option value="<?= (int) $id ?>" <?= $f['id_empresa'] === (int) $id ? 'selected' : '' ?>><?= $e($em['nombre_mostrar']) ?> (<?= (int) ($por_empresa[$id] ?? 0) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div><label for="desde">Desde</label><input type="date" id="desde" name="desde" value="<?= $e($f['desde']) ?>"></div>
                <div><label for="hasta">Hasta</label><input type="date" id="hasta" name="hasta" value="<?= $e($f['hasta']) ?>"></div>
                <div><label for="q">Número</label><input type="search" id="q" name="q" inputmode="numeric" value="<?= $e($f['q']) ?>" placeholder="001-001-123"></div>
                <div style="flex:0 0 auto;"><button type="submit" class="btn sec chico" style="padding:9px 14px;">Mostrar</button></div>
            </form>

            <?php if (!$docs): ?>
                <div class="vacio">No hay comprobantes con estos filtros.</div>
            <?php else: ?>
            <form method="post" action="<?= $e($url('zip')) ?>" id="form-zip">
                <?= $csrfInput ?>
                <div class="barra">
                    <label style="display:flex;gap:6px;align-items:center;margin:0;font-weight:normal;"><input type="checkbox" id="marcar-todos"> Marcar todos</label>
                    <button type="submit" class="btn sec chico" id="btn-zip" disabled>Descargar marcados (ZIP)</button>
                </div>
                <?php foreach ($docs as $d): ?>
                    <?php $q = '?t=' . rawurlencode($d['tipo']) . '&id=' . (int) $d['id']; ?>
                    <div class="doc <?= $d['anulado'] ? 'anulado' : '' ?>">
                        <?php if ($d['anulado']): ?>
                            <span style="width:18px;"></span>
                        <?php else: ?>
                            <input type="checkbox" name="docs[]" value="<?= $e($d['clave']) ?>" class="marca" aria-label="Marcar">
                        <?php endif; ?>
                        <div class="info">
                            <div class="tit"><?= $e($d['etiqueta'] . ' ' . $d['numero']) ?></div>
                            <?php if ($d['anulado']): ?><span class="badge-anulado">Anulado</span><?php endif; ?>
                            <div class="sub"><?= $e($d['fecha']) ?> · <?= $e($d['empresa']) ?></div>
                        </div>
                        <div class="monto"><?= $d['total'] !== '' ? '$ ' . $e($d['total']) : '' ?></div>
                        <div class="acc">
                            <?php if (!$d['anulado']): ?>
                                <a class="btn sec chico" href="<?= $e($url('pdf') . $q . '&ver=1') ?>" target="_blank" rel="noopener">Ver</a>
                                <a class="btn sec chico" href="<?= $e($url('pdf') . $q) ?>">PDF</a>
                                <a class="btn sec chico" href="<?= $e($url('xml') . $q) ?>">XML</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </form>
            <?php endif; ?>

            <div class="barra">
                <span><?= (int) $total ?> comprobante<?= $total === 1 ? '' : 's' ?></span>
                <?php if ($paginas > 1): ?>
                <span class="paginas">
                    <?php if ($f['pagina'] > 1): ?><a class="btn sec chico" href="<?= $enlace(['pagina' => $f['pagina'] - 1]) ?>">‹</a><?php endif; ?>
                    Página <?= (int) $f['pagina'] ?> de <?= (int) $paginas ?>
                    <?php if ($f['pagina'] < $paginas): ?><a class="btn sec chico" href="<?= $enlace(['pagina' => $f['pagina'] + 1]) ?>">›</a><?php endif; ?>
                </span>
                <?php endif; ?>
            </div>

            <script>
            (function () {
                const form = document.getElementById('form-zip');
                if (!form) return;
                const marcas = () => Array.from(form.querySelectorAll('.marca'));
                const btn = document.getElementById('btn-zip');
                const todos = document.getElementById('marcar-todos');
                const MAX = <?= (int) \App\Rules\PortalComprobantesRules::MAX_ZIP ?>;
                const pintar = () => {
                    const n = marcas().filter(m => m.checked).length;
                    btn.disabled = n === 0;
                    btn.textContent = n ? 'Descargar ' + n + ' marcado' + (n === 1 ? '' : 's') + ' (ZIP)' : 'Descargar marcados (ZIP)';
                };
                form.addEventListener('change', (ev) => {
                    if (ev.target === todos) marcas().forEach(m => { m.checked = todos.checked; });
                    pintar();
                });
                form.addEventListener('submit', (ev) => {
                    if (marcas().filter(m => m.checked).length > MAX) {
                        ev.preventDefault();
                        alert('Puede descargar hasta ' + MAX + ' comprobantes a la vez.');
                    }
                });
            })();
            </script>

        <?php elseif ($vista === 'enlace'): ?>
            <form method="post" action="<?= $e($url('entrar')) ?>" id="form-enlace" onsubmit="this.querySelector('button').disabled=true">
                <?= $csrfInput ?>
                <input type="hidden" name="id" id="enlace-id">
                <input type="hidden" name="codigo" id="enlace-codigo">
                <p id="enlace-ok" style="margin:0 0 6px;font-size:15px;line-height:1.5;" hidden>Su código ya está listo. Toque el botón para ver sus comprobantes.</p>
                <button type="submit" class="btn principal" id="btn-entrar" hidden>Ver mis comprobantes</button>
                <div class="aviso info" id="enlace-mal" hidden>El enlace está incompleto. Abra otra vez el botón del correo o escriba el código en la página.</div>
            </form>
            <a class="enlace" href="<?= $e($url()) ?>">← Ingresar con mi cédula o RUC</a>
            <script>
            (function () {
                // #id-codigo: el código no se envía al servidor hasta que la persona toca el botón.
                const m = /^#(\d{1,18})-(\d{6})$/.exec(location.hash);
                if (history.replaceState) history.replaceState(null, '', location.pathname);
                if (!m) { document.getElementById('enlace-mal').hidden = false; return; }
                document.getElementById('enlace-id').value = m[1];
                document.getElementById('enlace-codigo').value = m[2];
                document.getElementById('enlace-ok').hidden = false;
                const b = document.getElementById('btn-entrar');
                b.hidden = false;
                b.focus();
            })();
            </script>

        <?php else: /* resultado */ ?>
            <div class="aviso info"><?= $e($mensaje ?? '') ?></div>
            <a class="enlace" href="<?= $e($url()) ?>">← <?= !empty($volver_listado) ? 'Volver a mis comprobantes' : 'Volver al inicio' ?></a>
        <?php endif; ?>

        <p class="pie">Solo se muestran comprobantes autorizados por el SRI. Si falta alguno, comuníquese con la empresa que lo emitió.<br>No comparta su código de verificación con nadie.</p>
    </div>
</div>
</body>
</html>
