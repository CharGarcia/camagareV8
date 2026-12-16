<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\SecretoGuardado;
use App\models\WhatsappConfig;
use App\repositories\modulos\AsistenteWhatsappRepository;

/**
 * Envío de respuestas del asistente por WhatsApp Cloud API, por el canal en que
 * llegó el mensaje: el número central de CaMaGaRe o el número propio de la empresa.
 * El usuario siempre escribió primero (ventana de 24 h abierta): solo texto libre,
 * sin plantillas.
 */
class AsistenteEnvioService
{
    private const API = 'https://graph.facebook.com/v19.0/';
    public const MAX_TEXTO = 4000;   // WhatsApp admite 4096

    /** @var callable(string $url, string $token, array $payload): array{codigo:int, cuerpo:string} */
    private $http;

    public function __construct(private AsistenteWhatsappRepository $repo, ?callable $http = null)
    {
        $this->http = $http ?? [self::class, 'post'];
    }

    public static function crear(?callable $http = null): self
    {
        return new self(new AsistenteWhatsappRepository(), $http);
    }

    /**
     * Credenciales del canal, ya descifradas.
     * @return array{phone_number_id:string, access_token:string}|null
     */
    public function credenciales(string $canal): ?array
    {
        if ($canal === 'central') {
            $g = $this->repo->configGlobal();
            $token = SecretoGuardado::leer($g['access_token'] ?? '');
            $id = trim((string) ($g['phone_number_id'] ?? ''));
            return ($id !== '' && $token !== '') ? ['phone_number_id' => $id, 'access_token' => $token] : null;
        }
        if (preg_match('/^empresa:(\d+)$/', $canal, $m)) {
            $c = (new WhatsappConfig())->obtenerConfiguracion((int) $m[1]);
            $token = (string) ($c['access_token'] ?? '');
            $id = trim((string) ($c['phone_number_id'] ?? ''));
            return ($id !== '' && $token !== '') ? ['phone_number_id' => $id, 'access_token' => $token] : null;
        }
        return null;
    }

    /** @return array{ok:bool, wamid:string, error:string} */
    public function enviarTexto(string $canal, string $telefono, string $texto): array
    {
        $cred = $this->credenciales($canal);
        if ($cred === null) {
            return ['ok' => false, 'wamid' => '', 'error' => 'El canal de WhatsApp no está configurado.'];
        }
        $texto = trim($texto);
        if (mb_strlen($texto) > self::MAX_TEXTO) {
            $texto = mb_substr($texto, 0, self::MAX_TEXTO - 1) . '…';
        }
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $telefono,
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => $texto],
        ];
        try {
            $r = ($this->http)(self::API . $cred['phone_number_id'] . '/messages', $cred['access_token'], $payload);
        } catch (\Throwable $e) {
            return ['ok' => false, 'wamid' => '', 'error' => 'No se pudo conectar con WhatsApp.'];
        }
        $json = json_decode((string) $r['cuerpo'], true);
        if ($r['codigo'] >= 200 && $r['codigo'] < 300 && !empty($json['messages'][0]['id'])) {
            return ['ok' => true, 'wamid' => (string) $json['messages'][0]['id'], 'error' => ''];
        }
        return ['ok' => false, 'wamid' => '', 'error' => (string) ($json['error']['message'] ?? ('HTTP ' . $r['codigo']))];
    }

    /** @return array{codigo:int, cuerpo:string} */
    public static function post(string $url, string $token, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($cuerpo === false) {
            throw new \RuntimeException($err ?: 'Error de red');
        }
        return ['codigo' => $codigo, 'cuerpo' => (string) $cuerpo];
    }
}
