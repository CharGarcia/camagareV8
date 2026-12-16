<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\SecretoGuardado;
use App\repositories\modulos\WhatsappMensajeRepository;

/**
 * Procesa los eventos POST del webhook de WhatsApp Cloud API (Meta).
 * Diseño: docs/diseno/asistente-whatsapp.md §12 (fase 0).
 *
 *  - Firma: X-Hub-Signature-256 = "sha256=" + HMAC-SHA256(cuerpo crudo, App Secret).
 *    Se valida con la «Clave secreta de la app» de la empresa dueña del número.
 *    Si la empresa aún no la registró, el evento se acepta mientras
 *    security.whatsapp_firma sea 'si_hay_clave' (transición); con 'obligatoria'
 *    se rechaza.
 *  - Empresa activa: un número de una empresa inactiva/eliminada se ignora como
 *    si no estuviera configurado (§6, endpoints públicos).
 *  - Deduplicación: cada mensaje entrante se guarda una sola vez por wamid, bajo
 *    candado transaccional (Meta reintenta el mismo evento si no recibe 200 a tiempo).
 *  - Asistente interno (fase 1): los mensajes al número central de CaMaGaRe van al
 *    asistente (firma siempre obligatoria); en el número propio de una empresa, los
 *    códigos «VINCULAR ######» y los usuarios vinculados con el asistente en modo
 *    propio también, y el resto sigue al Chat de WhatsApp de siempre.
 *  - Número compartido: si el número central es también el de una empresa (la que
 *    administra el sistema), los códigos «VINCULAR ######» y los usuarios vinculados con
 *    alguna empresa en modo compartido van al asistente; los demás (clientes) y los
 *    estados de los mensajes van al Chat de WhatsApp de esa empresa.
 */
class WhatsappWebhookService
{
    public const FIRMA_SI_HAY_CLAVE = 'si_hay_clave';
    public const FIRMA_OBLIGATORIA  = 'obligatoria';

    private const EXTRACTOS = [
        'image'    => '📷 Imagen',
        'document' => '📄 Documento',
        'audio'    => '🎵 Audio',
        'video'    => '🎬 Video',
        'sticker'  => '🖼️ Sticker',
        'location' => '📍 Ubicación',
        'contacts' => '👤 Contacto',
    ];
    private const TIPOS_MEDIA = ['image', 'document', 'audio', 'video', 'sticker'];

    /** @var callable(int $idEmpresa, string $mediaId, string $savePath): array */
    private $descargarMedia;

    /** @var array<string, array{id_empresa:int, app_secret_cifrado:string}|null> */
    private array $configs = [];

    /** @var callable(): void lanza el proceso en vivo del asistente */
    private $lanzarAsistente;
    private bool $asistenteEncolado = false;

    /**
     * @param callable|null $descargarMedia Solo pruebas: reemplaza la descarga de Meta.
     */
    public function __construct(
        private WhatsappMensajeRepository $repo,
        private string $modoFirma = self::FIRMA_SI_HAY_CLAVE,
        ?callable $descargarMedia = null,
        private ?AsistenteWhatsappService $asistente = null,
        ?callable $lanzarAsistente = null
    ) {
        $this->lanzarAsistente = $lanzarAsistente ?? static function (): void {
            \App\Helpers\ProcesoSegundoPlano::lanzar('asistente_whatsapp_tiempo_real.php');
        };
        $this->descargarMedia = $descargarMedia ?? static function (int $idEmpresa, string $mediaId, string $savePath): array {
            return (new \App\services\WhatsappService())->downloadMedia($idEmpresa, $mediaId, $savePath);
        };
    }

    public static function crear(): self
    {
        $cfg = is_file(MVC_CONFIG . '/app.php') ? require MVC_CONFIG . '/app.php' : [];
        $modo = (string) ($cfg['security']['whatsapp_firma'] ?? self::FIRMA_SI_HAY_CLAVE);
        if (!in_array($modo, [self::FIRMA_SI_HAY_CLAVE, self::FIRMA_OBLIGATORIA], true)) {
            $modo = self::FIRMA_SI_HAY_CLAVE;
        }
        $asistente = null;
        try {
            $a = AsistenteWhatsappService::crear();
            $asistente = $a->disponible() ? $a : null;
        } catch (\Throwable) {
            $asistente = null;   // sin el SQL de la fase 1: el webhook sigue como siempre
        }
        return new self(new WhatsappMensajeRepository(), $modo, null, $asistente);
    }

    public static function firmaValida(string $cuerpo, string $cabecera, string $secreto): bool
    {
        if ($secreto === '' || !str_starts_with($cabecera, 'sha256=')) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $cuerpo, $secreto), substr($cabecera, 7));
    }

    /**
     * @return array{codigo:int, aceptados:int, rechazados:int, duplicados:int, guardados:int}
     */
    public function recibir(string $cuerpo, string $cabeceraFirma): array
    {
        $res = ['codigo' => 200, 'aceptados' => 0, 'rechazados' => 0, 'duplicados' => 0, 'guardados' => 0];

        $payload = json_decode($cuerpo, true);
        if (!is_array($payload) || ($payload['object'] ?? '') !== 'whatsapp_business_account') {
            $res['codigo'] = 400;
            return $res;
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }
                $value = (array) ($change['value'] ?? []);
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($phoneNumberId === '') {
                    continue;
                }

                if ($this->asistente && $phoneNumberId === $this->asistente->phoneNumberIdCentral()) {
                    // Número central de CaMaGaRe: firma siempre obligatoria.
                    if (!self::firmaValida($cuerpo, $cabeceraFirma, $this->asistente->appSecretCentral())) {
                        $this->anotar('Firma inválida o sin clave secreta en el número central del asistente.');
                        $res['rechazados']++;
                        continue;
                    }
                    $res['aceptados']++;
                    $empresa = $this->config($phoneNumberId);   // ¿es también el número de una empresa?
                    if ($empresa !== null) {
                        $this->procesarNumeroCompartido($empresa['id_empresa'], $value, $res);
                        continue;
                    }
                    foreach ((array) ($value['messages'] ?? []) as $message) {
                        if (is_array($message)) {
                            $this->alAsistente('central', $message, $res);
                        }
                    }
                    continue;
                }

                $cfg = $this->config($phoneNumberId);
                if ($cfg === null) {
                    continue; // número no configurado o empresa inactiva
                }

                if (!$this->autorizado($cfg, $cuerpo, $cabeceraFirma, $phoneNumberId)) {
                    $res['rechazados']++;
                    continue;
                }
                $res['aceptados']++;

                $this->procesarCambio($cfg['id_empresa'], $value, $res);
            }
        }

        if ($this->asistenteEncolado) {
            try {
                ($this->lanzarAsistente)();
            } catch (\Throwable) {
                // el cron atiende la cola de respaldo
            }
        }

        // Solo se rechaza a Meta cuando nada del evento era auténtico.
        if ($res['rechazados'] > 0 && $res['aceptados'] === 0) {
            $res['codigo'] = 403;
        }
        return $res;
    }

    private function config(string $phoneNumberId): ?array
    {
        if (!array_key_exists($phoneNumberId, $this->configs)) {
            $this->configs[$phoneNumberId] = $this->repo->getConfigWebhook($phoneNumberId);
        }
        return $this->configs[$phoneNumberId];
    }

    private function autorizado(array $cfg, string $cuerpo, string $cabecera, string $phoneNumberId): bool
    {
        $secreto = SecretoGuardado::leer($cfg['app_secret_cifrado'] ?? '');
        if ($secreto !== '') {
            if (self::firmaValida($cuerpo, $cabecera, $secreto)) {
                return true;
            }
            $this->anotar('Firma inválida en el webhook de WhatsApp (empresa ' . $cfg['id_empresa'] . ', número ' . $phoneNumberId . ').');
            return false;
        }
        if ($this->modoFirma === self::FIRMA_OBLIGATORIA) {
            $this->anotar('Webhook de WhatsApp rechazado: la empresa ' . $cfg['id_empresa'] . ' no tiene registrada la clave secreta de la app y la firma es obligatoria.');
            return false;
        }
        return true; // transición: empresa sin clave secreta registrada
    }

    private function procesarCambio(int $idEmpresa, array $value, array &$res): void
    {
        // 1. Estados de mensajes salientes (sent, delivered, read, failed): idempotentes.
        foreach ((array) ($value['statuses'] ?? []) as $status) {
            $metaMessageId = (string) ($status['id'] ?? '');
            $statusName    = (string) ($status['status'] ?? '');
            $errorMsg = isset($status['errors']) ? json_encode($status['errors'], JSON_UNESCAPED_UNICODE) : null;
            if ($metaMessageId !== '' && $statusName !== '') {
                $this->repo->updateMessageStatus($metaMessageId, $statusName, $errorMsg);
            }
        }

        // 2. Mensajes entrantes.
        $contactName = (string) ($value['contacts'][0]['profile']['name'] ?? '');
        foreach ((array) ($value['messages'] ?? []) as $message) {
            if (!is_array($message)) {
                continue;
            }
            if ($this->asistente && $this->asistente->esParaAsistente($idEmpresa, $message)) {
                $this->alAsistente('empresa:' . $idEmpresa, $message, $res);
                continue;
            }
            $this->guardarEntrante($idEmpresa, $message, $contactName, $res);
        }
    }

    /**
     * Número central que es también el de una empresa: los usuarios del asistente van al
     * asistente y el resto al Chat de WhatsApp de la empresa, como cualquier número propio.
     */
    private function procesarNumeroCompartido(int $idEmpresa, array $value, array &$res): void
    {
        $this->procesarCambio($idEmpresa, ['statuses' => $value['statuses'] ?? []], $res);
        $contactName = (string) ($value['contacts'][0]['profile']['name'] ?? '');
        foreach ((array) ($value['messages'] ?? []) as $message) {
            if (!is_array($message)) {
                continue;
            }
            if ($this->asistente->esParaCentral($message)) {
                $this->alAsistente('central', $message, $res);
            } else {
                $this->guardarEntrante($idEmpresa, $message, $contactName, $res);
            }
        }
    }

    private function guardarEntrante(int $idEmpresa, array $message, string $contactName, array &$res): void
    {
        $metaMessageId = (string) ($message['id'] ?? '');
        $fromPhone     = (string) ($message['from'] ?? '');
        $type          = (string) ($message['type'] ?? 'text');

        $this->repo->beginTransaction();
        try {
            if ($metaMessageId !== '') {
                $this->repo->bloquearMensajeEntrante($idEmpresa, $metaMessageId);
                if ($this->repo->existeMensajeEntrante($idEmpresa, $metaMessageId)) {
                    $this->repo->rollBack();
                    $res['duplicados']++;
                    return;
                }
            }

            $extracto = $type === 'text'
                ? mb_substr((string) ($message['text']['body'] ?? ''), 0, 80)
                : (self::EXTRACTOS[$type] ?? $type);

            if (in_array($type, self::TIPOS_MEDIA, true)) {
                $message = $this->descargarAdjunto($idEmpresa, $type, $message);
            }

            $idChat = $this->repo->getOrCreateChat($idEmpresa, $fromPhone, $contactName, $extracto, true);
            $this->repo->saveMessage($idEmpresa, $idChat, 'IN', $fromPhone, $type, $message, $metaMessageId, 'received');

            $this->repo->commit();
            $res['guardados']++;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    private function alAsistente(string $canal, array $message, array &$res): void
    {
        $r = $this->asistente->recibir($canal, $message);
        if ($r === 'duplicado') {
            $res['duplicados']++;
            return;
        }
        $res['asistente'] = ($res['asistente'] ?? 0) + 1;
        if ($r === 'encolado') {
            $this->asistenteEncolado = true;
        }
    }

    private function descargarAdjunto(int $idEmpresa, string $type, array $message): array
    {
        $mediaId  = (string) ($message[$type]['id'] ?? '');
        $mimeType = (string) ($message[$type]['mime_type'] ?? '');
        if ($mediaId === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $mediaId)) {
            return $message;
        }

        $fileName = $mediaId . '.' . self::extension($mimeType, $type);
        $saveDir  = MVC_ROOT . '/public/storage/whatsapp_media/' . $idEmpresa;
        if (!is_dir($saveDir)) {
            mkdir($saveDir, 0755, true);
        }

        $result = ($this->descargarMedia)($idEmpresa, $mediaId, $saveDir . '/' . $fileName);
        if (!empty($result['success'])) {
            $message['local_path'] = 'storage/whatsapp_media/' . $idEmpresa . '/' . $fileName;
            $message['mime_type']  = $result['mime_type'] ?? $mimeType;
        }
        return $message;
    }

    /** Extensión de archivo a partir del MIME type (adjuntos recibidos). */
    public static function extension(string $mimeType, string $fallbackType): string
    {
        $mimeBase = strtolower(trim(explode(';', $mimeType)[0]));
        $map = [
            'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif',
            'image/webp' => 'webp', 'image/bmp' => 'bmp',
            'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac',
            'audio/amr' => 'amr', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav',
            'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'text/plain' => 'txt',
            'application/zip' => 'zip',
        ];
        if (isset($map[$mimeBase])) {
            return $map[$mimeBase];
        }
        $defaults = ['image' => 'jpg', 'audio' => 'ogg', 'video' => 'mp4', 'document' => 'pdf', 'sticker' => 'webp'];
        return $defaults[$fallbackType] ?? 'bin';
    }

    private function anotar(string $mensaje): void
    {
        try {
            \App\Services\ErrorLogService::registrarManual($mensaje, [
                'ruta' => 'whatsapp-webhook', 'accion' => 'firma', 'tipo' => 'seguridad',
            ]);
        } catch (\Throwable) {
            error_log($mensaje);
        }
    }
}
