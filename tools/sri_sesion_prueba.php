<?php
/**
 * PRUEBA: ¿acepta el SRI una sesión abierta en el servidor y continuada en el Chrome del
 * usuario? Ingresa al portal con la clave guardada de la empresa e imprime por stdout un JSON
 * con las cookies de esa sesión. El avance va por stderr.
 *
 * ATENCIÓN: ese JSON equivale a tener abierta la cuenta del SRI. No se guarda en ningún lado;
 * no lo redirija a un archivo ni lo comparta. No graba nada en la base de datos.
 *
 * Se ejecuta con tools/sri_sesion_prueba.ps1, que lo llama por SSH. Uso directo:
 *     php tools/sri_sesion_prueba.php --ruc=1790000000001
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use App\core\Database;
use App\models\SriConfigDescarga;
use App\Services\modulos\SriDescargaAutomaticaService;

function terminar(string $mensaje): never
{
    fwrite(STDERR, "\nNo se pudo hacer la prueba: $mensaje\n");
    exit(1);
}

$ruc = (string) (getopt('', ['ruc:'])['ruc'] ?? '');
if (!preg_match('/^\d{13}$/', $ruc)) {
    terminar('indique el RUC de la empresa (13 dígitos): --ruc=1790000000001');
}

$config = null;
try {
    $st = Database::getConnection()->prepare(
        "SELECT id FROM empresas WHERE ruc = ? AND estado = '1' AND eliminado = false ORDER BY id"
    );
    $st->execute([$ruc]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $c = (new SriConfigDescarga())->getPorEmpresaActiva((int) $id);
        if ($c && !empty($c['sri_usuario'])) {
            $config = $c;
            break;
        }
    }
} catch (\Throwable $e) {
    terminar($e->getMessage());
}
if (!$config) {
    terminar('no hay una empresa activa con ese RUC y con la clave del SRI guardada.');
}
if (filter_var($config['login_bloqueado'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
    terminar('el ingreso de esta empresa está bloqueado por una clave incorrecta. Corríjala primero en Descargas SRI.');
}
$clave = SriDescargaAutomaticaService::desencriptarClave((string) ($config['sri_clave'] ?? ''));
if ($clave === '') {
    terminar('no se pudo leer la clave del SRI guardada.');
}

$nodeCmd = 'node ' . escapeshellarg(MVC_ROOT . '/scripts/sri_sesion_prueba.js');
$proc = proc_open(
    PHP_OS_FAMILY === 'Windows' ? $nodeCmd : 'xvfb-run -a ' . $nodeCmd,
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
    $pipes,
    MVC_ROOT . '/scripts'
);
if (!is_resource($proc)) {
    terminar('no se pudo iniciar Node.js.');
}
// La clave viaja por stdin, nunca por argumentos.
fwrite($pipes[0], json_encode([
    'usuario'  => (string) $config['sri_usuario'],
    'clave'    => $clave,
    'debugDir' => MVC_ROOT . '/storage/sri_sesion_prueba',
    'prefijo'  => date('Ymd_His'),
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
fclose($pipes[0]);

$final = null;
while (($linea = fgets($pipes[1])) !== false) {
    $j = json_decode(trim($linea), true);
    if (($j['type'] ?? '') === 'progress') {
        fwrite(STDERR, sprintf("  [%3d%%] %s\n", (int) $j['pct'], (string) $j['message']));
    } elseif (($j['type'] ?? '') === 'finish') {
        $final = $j['data'];
    }
}
fclose($pipes[1]);
proc_close($proc);

if (empty($final['ok'])) {
    if (!empty($final['credenciales'])) {
        terminar('el SRI rechazó el RUC o la clave. NO repita la prueba hasta corregirla: el SRI puede bloquear al usuario. '
            . ($final['error'] ?? ''));
    }
    terminar($final['error'] ?? 'el navegador del servidor terminó sin respuesta.');
}

echo json_encode([
    'cmg_sesion_sri' => 1,
    'creado'         => time(),
    'cookies'        => $final['cookies'],
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
