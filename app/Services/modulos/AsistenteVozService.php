<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\SecretoGuardado;
use App\repositories\modulos\AsistenteWhatsappRepository;
use App\Rules\modulos\AsistenteWhatsappRules;

/**
 * Asistente por WhatsApp — fase 4: notas de voz. La nota se descarga de Meta y se
 * transcribe con OpenAI (gpt-4o-mini-transcribe). El texto entra al turno como lo que el
 * usuario dijo; un documento NUNCA se confirma por voz (el «SÍ» se escribe).
 *
 * Clave: modo compartido → la de CaMaGaRe (/config/asistente-whatsapp, con la voz
 * activada); modo propio → la que la empresa pone en su pestaña General. Sin clave, las
 * notas de voz no se atienden. El archivo se borra al terminar.
 */
class AsistenteVozService
{
    public const MODELO = 'gpt-4o-mini-transcribe';
    /** Precio de referencia de OpenAI por minuto de audio (USD). */
    public const USD_MINUTO = 0.003;
    /** Una nota de voz de WhatsApp (Opus ~16 kbit/s) pesa unos 120 KB por minuto. */
    private const BYTES_MINUTO = 120_000;
    private const URL = 'https://api.openai.com/v1/audio/transcriptions';

    /** @var callable(string $ruta, string $mime, string $nombre, string $apiKey): array{texto:string} */
    private $transcriptor;

    public function __construct(private AsistenteWhatsappRepository $repo, private AsistenteEnvioService $envio, ?callable $transcriptor = null)
    {
        $this->transcriptor = $transcriptor ?? [self::class, 'transcribirConOpenAi'];
    }

    /** Clave de OpenAI para las notas de voz de la empresa; '' = no están activas. */
    public function clave(string $modo, int $idEmpresa): string
    {
        if ($modo === 'compartido') {
            $g = $this->repo->configGlobal() ?? [];
            if (!in_array($g['voz_activa'] ?? false, [true, 't', 'true', 1, '1'], true)) {
                return '';
            }
            return SecretoGuardado::leer($g['openai_api_key'] ?? '');
        }
        if ($modo === 'propio') {
            return SecretoGuardado::leer($this->repo->configEmpresa($idEmpresa)['voz_api_key'] ?? '');
        }
        return '';
    }

    /**
     * Descarga y transcribe una nota de voz.
     * @return array{ok:bool, texto:string, error:string, costo:float}
     */
    public function transcribir(string $canal, string $mediaId, string $mime, string $apiKey): array
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        $ext = AsistenteWhatsappRules::MIME_AUDIO[$mime] ?? null;
        if ($ext === null) {
            return ['ok' => false, 'texto' => '', 'error' => 'No entiendo ese formato de audio.', 'costo' => 0.0];
        }
        if ($apiKey === '') {
            return ['ok' => false, 'texto' => '', 'error' => 'Las notas de voz no están activas.', 'costo' => 0.0];
        }
        $d = $this->envio->descargarMedio($canal, $mediaId, AsistenteWhatsappRules::MAX_BYTES_AUDIO);
        if (!$d['ok']) {
            return ['ok' => false, 'texto' => '', 'error' => 'No pude descargar la nota de voz (máximo unos 20 minutos).', 'costo' => 0.0];
        }
        $dir = MVC_ROOT . '/storage/tmp/asistente';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $ruta = $dir . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (@file_put_contents($ruta, $d['contenido']) === false) {
            return ['ok' => false, 'texto' => '', 'error' => 'No pude guardar la nota de voz.', 'costo' => 0.0];
        }
        $costo = round(max(1, strlen($d['contenido'])) / self::BYTES_MINUTO * self::USD_MINUTO, 6);
        try {
            $r = ($this->transcriptor)($ruta, $mime, 'nota.' . $ext, $apiKey);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'transcribir']);
            return ['ok' => false, 'texto' => '', 'error' => 'No pude entender la nota de voz.', 'costo' => 0.0];
        } finally {
            @unlink($ruta);
        }
        $texto = trim(mb_substr((string) ($r['texto'] ?? ''), 0, 3000));
        if ($texto === '') {
            return ['ok' => false, 'texto' => '', 'error' => 'No se escuchó nada en la nota de voz.', 'costo' => $costo];
        }
        return ['ok' => true, 'texto' => $texto, 'error' => '', 'costo' => $costo];
    }

    /** Llamada real a OpenAI (multipart). */
    public static function transcribirConOpenAi(string $ruta, string $mime, string $nombre, string $apiKey): array
    {
        $ch = curl_init(self::URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'file'            => new \CURLFile($ruta, $mime, $nombre),
                'model'           => self::MODELO,
                'language'        => 'es',
                'response_format' => 'json',
                'prompt'          => 'Nota de voz de un usuario de un sistema de facturación de Ecuador: clientes, productos, facturas, pedidos, proformas, reportes.',
            ],
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        $cuerpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($cuerpo === false) {
            throw new \RuntimeException('OpenAI: ' . ($err ?: 'error de red'));
        }
        $json = json_decode((string) $cuerpo, true);
        if ($codigo < 200 || $codigo >= 300 || !is_array($json)) {
            throw new \RuntimeException('OpenAI HTTP ' . $codigo . ': ' . mb_substr((string) ($json['error']['message'] ?? $cuerpo), 0, 200));
        }
        return ['texto' => (string) ($json['text'] ?? '')];
    }

    /** Pista de una clave cifrada para mostrar en pantalla (nunca la clave). */
    public static function pista(?string $guardada): string
    {
        return SecretoGuardado::pista(SecretoGuardado::leer($guardada ?? ''));
    }
}
