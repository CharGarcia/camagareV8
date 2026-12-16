<?php
/**
 * Cifra los tokens de acceso (y claves secretas) de WhatsApp que aún estén en claro
 * en empresa_whatsapp_config. Fase 0 del asistente por WhatsApp
 * (docs/diseno/asistente-whatsapp.md §12).
 *
 * Uso (una vez en cada servidor, DESPUÉS de aplicar
 * database/2026-12-16_whatsapp_webhook_seguridad.sql):
 *     php tools/whatsapp_cifrar_tokens.php
 *
 * Idempotente: lo ya cifrado (prefijo enc1:) no se toca. El sistema lee los dos
 * formatos, así que funciona igual antes y después de correrlo.
 * IMPORTANTE: corre con la misma llave de la aplicación (IA_ENCRYPTION_KEY o
 * app key de config) que usa el servidor web; si se cambia la llave, los tokens
 * cifrados dejan de leerse y hay que volver a guardarlos en Configuración → Whatsapp.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use App\models\WhatsappConfig;

// La llave sale de IA_ENCRYPTION_KEY si existe en ESTE proceso. Si en el servidor web
// estuviera definida solo para Apache, aquí se usaría otra llave: se avisa antes.
echo 'Llave de cifrado: ' . (getenv('IA_ENCRYPTION_KEY') ? 'IA_ENCRYPTION_KEY del entorno' : 'la de la aplicación (sin IA_ENCRYPTION_KEY)') . PHP_EOL;
echo 'Después de correrlo, pulse «Probar conexión» en Configuración → Whatsapp de una empresa.' . PHP_EOL;

try {
    $n = (new WhatsappConfig())->cifrarSecretosPendientes();
    echo "Configuraciones de WhatsApp cifradas: {$n}" . PHP_EOL;
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
