<?php
/**
 * Código de verificación del portal «Mis comprobantes».
 * Variables: $data = [codigo, minutos, nombre, enlace]. Sin enlace (sistema sin URL
 * absoluta) el correo sale solo con el código.
 */
$codigo  = htmlspecialchars((string) ($data['codigo'] ?? ''), ENT_QUOTES, 'UTF-8');
$minutos = (int) ($data['minutos'] ?? 10);
$nombre  = htmlspecialchars((string) ($data['nombre'] ?? ''), ENT_QUOTES, 'UTF-8');
$enlace  = htmlspecialchars((string) ($data['enlace'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#333;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;">
        <tr><td style="background:#21496b;padding:20px 28px;color:#ffffff;">
          <h2 style="margin:0;font-size:19px;">Su código de verificación es <?= $codigo ?></h2>
        </td></tr>
        <tr><td style="padding:26px 28px;">
          <p style="margin:0 0 14px;font-size:14px;">Hola<?= $nombre !== '' ? ' <b>' . $nombre . '</b>' : '' ?>,</p>
<?php if ($enlace !== ''): ?>
          <p style="margin:0 0 18px;font-size:14px;line-height:1.6;">
            Para ver y descargar sus comprobantes electrónicos (facturas, notas de crédito, retenciones y otros), toque el botón:
          </p>
          <table cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 20px;">
            <tr><td align="center" bgcolor="#21496b" style="border-radius:8px;">
              <a href="<?= $enlace ?>" target="_blank" rel="noopener"
                 style="display:inline-block;padding:14px 30px;font-size:16px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">Ver mis comprobantes</a>
            </td></tr>
          </table>
          <p style="margin:0 0 10px;text-align:center;font-size:13px;line-height:1.5;color:#555;">
            O escriba en la página del portal su código de verificación:
          </p>
<?php else: ?>
          <p style="margin:0 0 18px;font-size:14px;line-height:1.6;">
            Use este código para ver y descargar sus comprobantes electrónicos (facturas, notas de crédito, retenciones y otros):
          </p>
<?php endif; ?>
          <p style="margin:0 0 18px;text-align:center;">
            <span style="display:inline-block;font-size:32px;letter-spacing:8px;font-weight:bold;background:#f1f5f9;border:1px solid #d5dee8;border-radius:8px;padding:12px 22px;color:#21496b;-webkit-user-select:all;user-select:all;"><?= $codigo ?></span>
          </p>
          <p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#555;">
            El botón y el código sirven una sola vez y vencen en <?= $minutos ?> minutos.
          </p>
          <p style="margin:0;font-size:12px;line-height:1.6;color:#888;">
            Si usted no lo pidió, ignore este correo: nadie puede ver sus comprobantes sin este código.
            No lo comparta con nadie.
          </p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
