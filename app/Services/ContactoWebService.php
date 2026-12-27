<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\CryptoHelper;
use App\Rules\ContactoWebRules;
use DomainException;
use InvalidArgumentException;
use OverflowException;
use RuntimeException;

/**
 * Mensajes del formulario de contacto de la web de marketing: valida, limita la cantidad
 * por hora y los envía al buzón de CaMaGaRe. No guarda los mensajes en la base de datos.
 */
class ContactoWebService
{
    public const DESTINO    = 'info@camagare.com';
    public const MENSAJE_OK = 'Tu mensaje fue enviado. Nos comunicaremos contigo pronto.';

    /** Topes por hora: por visitante y en total (la IP puede venir falsificada). */
    public const MAX_POR_IP_HORA = 5;
    public const MAX_TOTAL_HORA  = 60;

    /** Clave anti-robots: segundos mínimos desde que se pidió y tiempo que sirve. */
    public const CLAVE_ESPERA = 3;
    public const CLAVE_VIDA   = 7200;

    /** @var callable(array $destinatarios, string $asunto, string $html, string $responderA): bool */
    private $enviarCorreo;
    private string $dirLimites;

    public function __construct(callable $enviarCorreo, string $dirLimites)
    {
        $this->enviarCorreo = $enviarCorreo;
        $this->dirLimites   = $dirLimites;
    }

    public static function crear(): self
    {
        return new self(static function (array $para, string $asunto, string $html, string $responderA): bool {
            require_once MVC_APP . '/helpers/mail.php';
            return enviar_correo_reporte($para, $asunto, $html, [], $responderA);
        }, MVC_ROOT . '/storage/contacto_web');
    }

    /** Clave firmada de un solo uso; la página la pide cuando alguien empieza a escribir. */
    public static function nuevaClave(?int $ahora = null): string
    {
        $datos = ($ahora ?? time()) . '.' . bin2hex(random_bytes(12));
        return $datos . '.' . CryptoHelper::firma('contacto_web', $datos);
    }

    /**
     * @throws InvalidArgumentException datos inválidos (mensaje para el visitante)
     * @throws DomainException          clave anti-robots ausente, falsa, vencida, usada o demasiado reciente
     * @throws OverflowException        demasiados envíos en la última hora
     * @throws RuntimeException         el correo no salió
     */
    public function enviar(array $datos, string $ip, string $clave): void
    {
        $d = ContactoWebRules::validar($datos);
        $this->consumirClave($clave);

        if (!$this->contar('ip-' . hash('sha256', $ip), self::MAX_POR_IP_HORA)
            || !$this->contar('total', self::MAX_TOTAL_HORA)) {
            throw new OverflowException('Recibimos varios mensajes seguidos. Intenta en una hora.');
        }

        $asunto = 'Nuevo mensaje desde la web: ' . $d['nombre'];
        if (!($this->enviarCorreo)([self::DESTINO], $asunto, self::cuerpo($d), $d['correo'])) {
            throw new RuntimeException('Contacto web: no salió el correo. ' . (string) ($GLOBALS['LAST_EMAIL_ERROR'] ?? ''));
        }
    }

    /** Valida la clave anti-robots y la marca como usada. */
    private function consumirClave(string $clave): void
    {
        $error = new DomainException('No pudimos comprobar el envío. Vuelve a intentarlo.');
        if (!preg_match('/^(\d{10})\.([a-f0-9]{24})\.([A-Za-z0-9_-]{43})$/D', $clave, $m)
            || !hash_equals(CryptoHelper::firma('contacto_web', $m[1] . '.' . $m[2]), $m[3])) {
            throw $error;
        }
        $edad = time() - (int) $m[1];
        if ($edad < self::CLAVE_ESPERA || $edad > self::CLAVE_VIDA) {
            throw $error;
        }
        $dir = $this->dirLimites . '/claves';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;   // sin dónde anotarla no se bloquea al visitante
        }
        foreach (glob($dir . '/*.txt') ?: [] as $viejo) {
            if ((int) @filemtime($viejo) < time() - self::CLAVE_VIDA - 60) {
                @unlink($viejo);
            }
        }
        $archivo = $dir . '/' . $m[2] . '.txt';
        $fh = @fopen($archivo, 'x');   // 'x' falla si ya existe: dos envíos a la vez no pasan ambos
        if ($fh === false) {
            if (is_file($archivo)) {
                throw $error;
            }
            return;
        }
        fclose($fh);
    }

    private static function cuerpo(array $d): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div style="font-family:Arial,Helvetica,sans-serif;color:#2d3748;max-width:640px;">'
            . '<h2 style="color:#2b6cb0;">Nuevo mensaje desde la web</h2>'
            . '<p><strong>Nombre:</strong> ' . $e($d['nombre']) . '<br>'
            . '<strong>Correo:</strong> ' . $e($d['correo']) . '<br>'
            . '<strong>Teléfono:</strong> ' . ($d['telefono'] !== '' ? $e($d['telefono']) : '—') . '<br>'
            . '<strong>Fecha:</strong> ' . date('d-m-Y H:i:s') . '</p>'
            . '<p style="padding:12px;background:#f7f8fc;border-left:3px solid #2b6cb0;">' . nl2br($e($d['mensaje'])) . '</p>'
            . '<p style="font-size:12px;color:#718096;">Al responder este correo, le contestas directamente a quien escribió.</p>'
            . '</div>';
    }

    /** Suma un envío a la cuenta de la última hora; false si ya llegó al tope. */
    private function contar(string $clave, int $tope): bool
    {
        if (!is_dir($this->dirLimites) && !@mkdir($this->dirLimites, 0775, true) && !is_dir($this->dirLimites)) {
            return true;   // sin dónde contar no se bloquea al visitante
        }
        $fh = @fopen($this->dirLimites . '/' . $clave . '.txt', 'c+');
        if ($fh === false) {
            return true;
        }
        try {
            flock($fh, LOCK_EX);
            $desde  = time() - 3600;
            $marcas = array_filter(array_map('intval', explode(',', (string) stream_get_contents($fh))), static fn (int $t) => $t > $desde);
            if (count($marcas) >= $tope) {
                return false;
            }
            $marcas[] = time();
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, implode(',', $marcas));
            return true;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
