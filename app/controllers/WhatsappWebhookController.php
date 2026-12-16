<?php

namespace App\controllers;

use App\core\Controller;
use App\models\WhatsappConfig;
use App\Services\modulos\WhatsappWebhookService;

/**
 * Webhook PÚBLICO de WhatsApp Cloud API (URL: /whatsapp-webhook, registrado en
 * $publicControllers de Application).
 *
 *  GET  → verificación de Meta: hub.verify_token contra las empresas activas.
 *  POST → WhatsappWebhookService: firma X-Hub-Signature-256, empresa activa y
 *         mensajes sin duplicar (docs/diseno/asistente-whatsapp.md §12).
 */
class WhatsappWebhookController extends Controller
{
    public function index(): void
    {
        $metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($metodo === 'GET') {
            $this->verifyWebhook();
        } elseif ($metodo === 'POST') {
            $this->handleWebhookEvent();
        }
        http_response_code(405);
        header('Allow: GET, POST');
        echo 'Method Not Allowed';
        exit;
    }

    /**
     * Verificación del Webhook: Meta envía hub.mode, hub.challenge y hub.verify_token
     * (PHP convierte los puntos en guiones bajos).
     */
    private function verifyWebhook(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        $mode      = (string) ($_GET['hub_mode'] ?? '');
        $token     = (string) ($_GET['hub_verify_token'] ?? '');
        $challenge = (string) ($_GET['hub_challenge'] ?? '');

        if ($mode !== 'subscribe' || $token === '' || $challenge === ''
            || !((new WhatsappConfig())->verificarWebhookToken($token) || self::tokenCentral($token))) {
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }

        // Meta manda un número; se filtra para no reflejar nada más.
        echo preg_replace('/[^A-Za-z0-9_\-]/', '', $challenge);
        exit;
    }

    /** Token de verificación del número central del asistente (sin el SQL de la fase 1: false). */
    private static function tokenCentral(string $token): bool
    {
        try {
            return \App\Services\modulos\AsistenteWhatsappService::crear()->tokenVerificacionValido($token);
        } catch (\Throwable) {
            return false;
        }
    }

    private function handleWebhookEvent(): never
    {
        $cuerpo = (string) file_get_contents('php://input');
        $firma  = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');

        try {
            $res = WhatsappWebhookService::crear()->recibir($cuerpo, $firma);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'recibir']);
            http_response_code(500);   // Meta reintentará; lo ya guardado no se duplica
            exit;
        }

        header('Content-Type: text/plain; charset=utf-8');
        http_response_code($res['codigo']);
        echo match ($res['codigo']) {
            400     => 'Invalid payload',
            403     => 'Invalid signature',
            default => 'EVENT_RECEIVED',
        };
        exit;
    }
}
