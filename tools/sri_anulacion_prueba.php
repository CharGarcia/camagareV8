<?php
/**
 * Ensayo de la anulación en el SRI SIN enviarla: entra al portal con la clave de la
 * empresa, abre el formulario «Solicitud de anulación de comprobantes», llena los seis
 * campos con los datos del comprobante, los vuelve a leer y se detiene ANTES de «Solicitar».
 * No graba nada en sri_anulaciones ni anula el documento.
 *
 * Sirve para confirmar, antes de la primera anulación real, que el sistema encuentra los
 * campos y llena exactamente lo que dice el comprobante. Deja capturas (png + html) en
 * storage/sri_anulacion/{ruc}/ con el sufijo _prueba.
 *
 * Uso:
 *     php tools/sri_anulacion_prueba.php --empresa=2 --factura=12345 [--correo=x@y.com] [--ver]
 *     php tools/sri_anulacion_prueba.php --empresa=2 --liquidacion=678   (liquidación de compra)
 *
 *   --correo  solo si el cliente no tiene correo (se usa el primero que se escriba)
 *   --ver     abre el navegador visible (en un PC; en el servidor no hay pantalla)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use App\Services\Sri\SriAnulacionPortalService;
use App\Services\Sri\SriAnulacionService;

$op = getopt('', ['empresa:', 'factura:', 'liquidacion:', 'correo::', 'ver']);
$idEmpresa = (int) ($op['empresa'] ?? 0);
$esLiq = isset($op['liquidacion']);
$idFactura = (int) ($esLiq ? $op['liquidacion'] : ($op['factura'] ?? 0));
if ($idEmpresa <= 0 || $idFactura <= 0) {
    fwrite(STDERR, "Uso: php tools/sri_anulacion_prueba.php --empresa=ID --factura=ID | --liquidacion=ID [--correo=x@y.com] [--ver]\n");
    exit(2);
}
if (isset($op['ver'])) {
    SriAnulacionPortalService::$headless = false;
}

try {
    $r = SriAnulacionService::crear()->probarSinEnviar(
        SriAnulacionService::documento($esLiq ? 'liquidacion_compra' : 'factura_venta'),
        $idFactura,
        $idEmpresa,
        isset($op['correo']) ? (string) $op['correo'] : null,
        static function (int $pct, string $msg): void {
            echo sprintf("  [%3d%%] %s\n", $pct, $msg);
        }
    );
} catch (\Throwable $e) {
    fwrite(STDERR, 'No se pudo ensayar: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\nDatos que se enviarían al SRI:\n";
foreach (($r['datos_enviados'] ?? []) as $k => $v) {
    echo sprintf("  %-24s %s\n", $k, is_scalar($v) ? (string) $v : json_encode($v));
}
if (!empty($r['valores'])) {
    echo "\nLo que quedó escrito en el formulario del portal:\n";
    foreach ($r['valores'] as $k => $v) {
        echo sprintf("  %-24s %s\n", $k, (string) $v);
    }
}
echo "\nResultado: " . ($r['resultado'] ?? '?') . (isset($r['mensaje']) ? ' — ' . $r['mensaje'] : '')
    . (isset($r['error']) ? ' — ' . $r['error'] : '') . "\n";
echo "Capturas en storage/sri_anulacion/ (archivos con _prueba).\n";
$bien = !empty($r['ok']) && ($r['resultado'] ?? '') === 'no_enviada';
echo $bien ? "\nENSAYO OK: el formulario se llenó y NO se envió.\n" : "\nEl ensayo no llegó al final: revise el mensaje y las capturas.\n";
exit($bien ? 0 : 1);
