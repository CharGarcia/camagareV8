<?php
/**
 * Worker CLI — genera el Excel/PDF de un reporte (fase 2) o el PDF / correo de un documento
 * emitido por el asistente (fase 3), para el asistente por WhatsApp.
 *
 * Uso (solo lo lanza AsistenteReportesService):
 *   php scripts/asistente_exportar_reporte.php <archivo-trabajo.json>
 *
 * Reutiliza la exportación EXACTA del reporte (su controlador, sus permisos, registros
 * propios, pestañas/vendedores visibles y «Personalizar»): abre una sesión solo en
 * memoria con el usuario y la empresa del asistente, llena $_GET/$_REQUEST con los
 * filtros ya validados y llama a la acción exportExcel/exportPdf. Lo que la acción
 * imprime se escribe en el archivo de salida. Va en un proceso aparte porque esas
 * acciones terminan con exit.
 *
 * Diseño: docs/diseno/asistente-whatsapp.md §6 (generar_reporte, fase 2).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo se ejecuta por línea de comandos (CLI).\n");
    exit(1);
}

$trabajo = $argv[1] ?? '';
$base = realpath(dirname(__DIR__) . '/storage/tmp');
$real = $trabajo !== '' ? realpath($trabajo) : false;
// Solo trabajos dejados por el asistente en storage/tmp (nada que venga de fuera).
if ($real === false || $base === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !str_ends_with($real, '.json')) {
    fwrite(STDERR, "Trabajo no válido.\n");
    exit(2);
}
$job = json_decode((string) file_get_contents($real), true);
if (!is_array($job) || empty($job['salida']) || empty($job['clase']) || empty($job['accion'])) {
    fwrite(STDERR, "Trabajo incompleto.\n");
    exit(2);
}

@set_time_limit(280);
ini_set('memory_limit', '1024M');
require_once dirname(__DIR__) . '/bootstrap.php';

// Sesión en memoria: nada se guarda ni se comparte con las sesiones web.
session_set_save_handler(new class implements SessionHandlerInterface {
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false { return ''; }
    public function write(string $id, string $data): bool { return true; }
    public function destroy(string $id): bool { return true; }
    public function gc(int $max): int|false { return 0; }
}, true);
session_id('asistente' . bin2hex(random_bytes(8)));
@session_start();
$_SESSION = [
    'id_usuario'  => (int) $job['id_usuario'],
    'id_empresa'  => (int) $job['id_empresa'],
    'nivel'       => (int) $job['nivel'],
    'nombre'      => (string) ($job['nombre'] ?? ''),
    'ruc_empresa' => (string) ($job['ruc_empresa'] ?? ''),
    'origen'      => 'asistente_whatsapp',
];
$params = array_map('strval', (array) ($job['params'] ?? []));
$esPost = ($job['metodo'] ?? 'GET') === 'POST';
$_GET = $esPost ? [] : $params;
$_POST = $esPost ? $params : [];
$_REQUEST = $params;
$_SERVER['REQUEST_METHOD'] = $esPost ? 'POST' : 'GET';

$clase = (string) $job['clase'];
$accion = (string) $job['accion'];
// Lista cerrada: exportaciones de reportes, PDF de un documento y su envío por correo.
$acciones = ['exportExcel', 'exportPdf', 'exportarPdfAjax', 'pdf', 'enviarCorreoAjax', 'reenviarCorreoAjax'];
if (!str_starts_with($clase, 'App\\controllers\\modulos\\') || !in_array($accion, $acciones, true) || !class_exists($clase)) {
    fwrite(STDERR, "Reporte no permitido.\n");
    exit(2);
}

$fh = fopen((string) $job['salida'], 'wb');
if ($fh === false) {
    fwrite(STDERR, "No se pudo abrir la salida.\n");
    exit(3);
}
// Todo lo que imprima la acción va al archivo, en bloques (los Excel grandes no pasan por memoria).
ob_start(static function (string $buf) use ($fh): string {
    if ($buf !== '') {
        fwrite($fh, $buf);
    }
    return '';
}, 65536);

try {
    (new $clase())->$accion();
    ob_end_flush();
} catch (\Throwable $e) {
    ob_end_clean();
    fclose($fh);
    @unlink((string) $job['salida']);
    \App\Services\ErrorLogService::registrar($e, ['ruta' => 'scripts/asistente_exportar_reporte.php', 'accion' => $clase . '::' . $accion]);
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(4);
}
fclose($fh);
exit(0);
