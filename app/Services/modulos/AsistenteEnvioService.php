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

    /**
     * Envía un archivo (Excel/PDF): lo sube a Meta y lo manda como documento.
     * @return array{ok:bool, wamid:string, error:string}
     */
    public function enviarDocumento(string $canal, string $telefono, string $ruta, string $nombre, string $mime, string $leyenda = ''): array
    {
        $cred = $this->credenciales($canal);
        if ($cred === null) {
            return ['ok' => false, 'wamid' => '', 'error' => 'El canal de WhatsApp no está configurado.'];
        }
        if (!is_file($ruta)) {
            return ['ok' => false, 'wamid' => '', 'error' => 'No se encontró el archivo.'];
        }
        try {
            $r = ($this->http)(self::API . $cred['phone_number_id'] . '/media', $cred['access_token'], [
                '__multipart' => true, 'archivo' => $ruta, 'mime' => $mime, 'nombre' => $nombre,
            ]);
            $json = json_decode((string) $r['cuerpo'], true);
            $idMedia = (string) ($json['id'] ?? '');
            if ($r['codigo'] < 200 || $r['codigo'] >= 300 || $idMedia === '') {
                return ['ok' => false, 'wamid' => '', 'error' => (string) ($json['error']['message'] ?? ('Subida HTTP ' . $r['codigo']))];
            }
            $doc = ['id' => $idMedia, 'filename' => $nombre];
            if (trim($leyenda) !== '') {
                $doc['caption'] = mb_substr(trim($leyenda), 0, 1000);
            }
            $r = ($this->http)(self::API . $cred['phone_number_id'] . '/messages', $cred['access_token'], [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $telefono,
                'type' => 'document', 'document' => $doc,
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'wamid' => '', 'error' => 'No se pudo conectar con WhatsApp.'];
        }
        $json = json_decode((string) $r['cuerpo'], true);
        if ($r['codigo'] >= 200 && $r['codigo'] < 300 && !empty($json['messages'][0]['id'])) {
            return ['ok' => true, 'wamid' => (string) $json['messages'][0]['id'], 'error' => ''];
        }
        return ['ok' => false, 'wamid' => '', 'error' => (string) ($json['error']['message'] ?? ('HTTP ' . $r['codigo']))];
    }

    /**
     * Fase 4 (reportes programados): fuera de la ventana de 24 h Meta solo acepta una
     * plantilla aprobada. Se sube el archivo y se manda la plantilla con el archivo como
     * encabezado DOCUMENTO y $variables como {{1}}, {{2}}… del cuerpo.
     * @return array{ok:bool, wamid:string, error:string}
     */
    public function enviarPlantillaDocumento(string $canal, string $telefono, string $plantilla, string $idioma, string $ruta,
        string $nombre, string $mime, array $variables): array
    {
        $cred = $this->credenciales($canal);
        if ($cred === null) {
            return ['ok' => false, 'wamid' => '', 'error' => 'El canal de WhatsApp no está configurado.'];
        }
        if (!is_file($ruta) || $plantilla === '') {
            return ['ok' => false, 'wamid' => '', 'error' => 'Falta el archivo o la plantilla.'];
        }
        try {
            $r = ($this->http)(self::API . $cred['phone_number_id'] . '/media', $cred['access_token'], [
                '__multipart' => true, 'archivo' => $ruta, 'mime' => $mime, 'nombre' => $nombre,
            ]);
            $json = json_decode((string) $r['cuerpo'], true);
            $idMedia = (string) ($json['id'] ?? '');
            if ($r['codigo'] < 200 || $r['codigo'] >= 300 || $idMedia === '') {
                return ['ok' => false, 'wamid' => '', 'error' => (string) ($json['error']['message'] ?? ('Subida HTTP ' . $r['codigo']))];
            }
            $componentes = [['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => $idMedia, 'filename' => $nombre]]]]];
            if ($variables) {
                $componentes[] = ['type' => 'body', 'parameters' => array_map(
                    fn($v) => ['type' => 'text', 'text' => mb_substr(trim((string) $v) !== '' ? (string) $v : '-', 0, 200)],
                    array_values($variables)
                )];
            }
            $r = ($this->http)(self::API . $cred['phone_number_id'] . '/messages', $cred['access_token'], [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $telefono, 'type' => 'template',
                'template' => ['name' => $plantilla, 'language' => ['code' => $idioma !== '' ? $idioma : 'es'], 'components' => $componentes],
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'wamid' => '', 'error' => 'No se pudo conectar con WhatsApp.'];
        }
        $json = json_decode((string) $r['cuerpo'], true);
        if ($r['codigo'] >= 200 && $r['codigo'] < 300 && !empty($json['messages'][0]['id'])) {
            return ['ok' => true, 'wamid' => (string) $json['messages'][0]['id'], 'error' => ''];
        }
        return ['ok' => false, 'wamid' => '', 'error' => (string) ($json['error']['message'] ?? ('HTTP ' . $r['codigo']))];
    }

    /**
     * Fase 3 (fotos): descarga un archivo que el usuario envió. Meta entrega primero la
     * URL temporal (GET /{media_id}) y luego el archivo, ambos con el token del canal.
     * @return array{ok:bool, contenido:string, mime:string, error:string}
     */
    public function descargarMedio(string $canal, string $mediaId, int $maxBytes): array
    {
        $cred = $this->credenciales($canal);
        if ($cred === null || !preg_match('/^[A-Za-z0-9_.-]{1,200}$/', $mediaId)) {
            return ['ok' => false, 'contenido' => '', 'mime' => '', 'error' => 'Canal no configurado o archivo no válido.'];
        }
        try {
            $r = ($this->http)(self::API . $mediaId, $cred['access_token'], ['__get' => true]);
            $json = json_decode((string) $r['cuerpo'], true);
            $url = (string) ($json['url'] ?? '');
            if ($r['codigo'] < 200 || $r['codigo'] >= 300 || !str_starts_with($url, 'https://')) {
                return ['ok' => false, 'contenido' => '', 'mime' => '', 'error' => (string) ($json['error']['message'] ?? 'HTTP ' . $r['codigo'])];
            }
            if ((int) ($json['file_size'] ?? 0) > $maxBytes) {
                return ['ok' => false, 'contenido' => '', 'mime' => '', 'error' => 'La foto es demasiado grande.'];
            }
            $r = ($this->http)($url, $cred['access_token'], ['__get' => true, '__max' => $maxBytes]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'contenido' => '', 'mime' => '', 'error' => 'No se pudo conectar con WhatsApp.'];
        }
        if ($r['codigo'] < 200 || $r['codigo'] >= 300 || $r['cuerpo'] === '' || strlen($r['cuerpo']) > $maxBytes) {
            return ['ok' => false, 'contenido' => '', 'mime' => '', 'error' => 'No se pudo descargar la foto.'];
        }
        return ['ok' => true, 'contenido' => $r['cuerpo'], 'mime' => (string) ($json['mime_type'] ?? ''), 'error' => ''];
    }

    /** @return array{codigo:int, cuerpo:string} */
    public static function post(string $url, string $token, array $payload): array
    {
        $ch = curl_init($url);
        if (!empty($payload['__get'])) {
            // Descarga (fotos): GET con el token, con tope de tamaño.
            $max = (int) ($payload['__max'] ?? 0);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            ]);
            if ($max > 0) {
                curl_setopt($ch, CURLOPT_NOPROGRESS, false);
                curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, fn($c, $dt, $d) => $d > $max ? 1 : 0);
            }
            $cuerpo = curl_exec($ch);
            $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($cuerpo === false) {
                throw new \RuntimeException($err ?: 'Error de red');
            }
            return ['codigo' => $codigo, 'cuerpo' => (string) $cuerpo];
        }
        $multipart = !empty($payload['__multipart']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            // Subida de archivos (/media): multipart con el archivo; lo demás, JSON.
            CURLOPT_POSTFIELDS     => $multipart
                ? ['messaging_product' => 'whatsapp', 'type' => $payload['mime'], 'file' => new \CURLFile($payload['archivo'], $payload['mime'], $payload['nombre'])]
                : json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => $multipart ? ['Authorization: Bearer ' . $token] : ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_TIMEOUT        => $multipart ? 120 : 20,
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
