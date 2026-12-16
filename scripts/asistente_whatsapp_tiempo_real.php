<?php
/**
 * Worker CLI — Asistente interno por WhatsApp «en vivo».
 *
 * Uso:
 *   php scripts/asistente_whatsapp_tiempo_real.php
 *
 * Lo lanza el webhook de WhatsApp en segundo plano cuando un mensaje para el
 * asistente queda en cola: responde apenas vence la espera para agrupar
 * (AsistenteWhatsappService::SEGUNDOS_AGRUPAR), sin esperar al cron de cada minuto,
 * que sigue de respaldo. Un solo worker a la vez (candado de archivo); la cola se
 * toma con SKIP LOCKED, así que nunca responde dos veces lo mismo.
 * Diseño: docs/diseno/asistente-whatsapp.md §4.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo se ejecuta por línea de comandos (CLI).\n");
    exit(1);
}

@set_time_limit(0);
ignore_user_abort(true);

require_once dirname(__DIR__) . '/bootstrap.php';

$candado = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sistema_asistente_whatsapp_vivo.lock';
$svc = \App\Services\modulos\AsistenteWhatsappService::crear();

try {
    for ($ronda = 0; $ronda < 3; $ronda++) {
        $fh = @fopen($candado, 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            exit(0);   // otro worker está trabajando
        }
        $r = $svc->atenderEnVivo(90, 20.0);
        flock($fh, LOCK_UN);
        fclose($fh);
        if ($r['respondidas'] || $r['errores']) {
            fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] Asistente WhatsApp en vivo: {$r['respondidas']} respuesta(s), {$r['errores']} con error.\n");
        }
        if (!$svc->hayEnCola(20.0)) {
            break;
        }
    }
    exit(0);
} catch (\Throwable $e) {
    error_log('[asistente_whatsapp_tiempo_real] ' . $e->getMessage());
    \App\Services\ErrorLogService::registrar($e, ['ruta' => 'scripts/asistente_whatsapp_tiempo_real.php', 'accion' => 'atenderEnVivo']);
    exit(1);
}
