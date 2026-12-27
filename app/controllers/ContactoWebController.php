<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Services\ContactoWebService;
use App\Services\ErrorLogService;

/**
 * Formulario de contacto de la web de marketing (www.camagare.com.ec).
 *
 * La web es estática y vive en otro servidor sin correo saliente, así que su formulario
 * envía aquí y el sistema manda el correo con su propia configuración SMTP.
 *
 *   GET  /contacto-web/clave    clave anti-robots de un solo uso
 *   POST /contacto-web/enviar   nombre, correo, telefono, mensaje, clave, website (campo trampa)
 *
 * Público ($publicControllers en Application::run()): no lee ni escribe datos de empresas.
 * El destinatario es fijo, no se puede usar para escribir a terceros.
 */
class ContactoWebController extends Controller
{
    /** Únicos sitios cuyo JavaScript puede leer la respuesta. */
    private const ORIGENES = ['https://www.camagare.com.ec', 'https://camagare.com.ec'];

    public function index(): void
    {
        $this->responder(['ok' => false, 'message' => 'Método no permitido.'], 405);
    }

    public function clave(): void
    {
        $this->responder(['ok' => true, 'clave' => ContactoWebService::nuevaClave(), 'espera' => ContactoWebService::CLAVE_ESPERA]);
    }

    public function enviar(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->responder(['ok' => false, 'message' => 'Método no permitido.'], 405);
        }
        // No retener la sesión mientras responde el servidor de correo.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        // Un robot llenó el campo invisible: se responde igual que a una persona, sin enviar.
        if (self::campo('website') !== '') {
            $this->responder(['ok' => true, 'message' => ContactoWebService::MENSAJE_OK]);
        }
        try {
            ContactoWebService::crear()->enviar([
                'nombre'   => self::campo('nombre'),
                'correo'   => self::campo('correo'),
                'telefono' => self::campo('telefono'),
                'mensaje'  => self::campo('mensaje'),
            ], self::ipCliente(), self::campo('clave'));
            $this->responder(['ok' => true, 'message' => ContactoWebService::MENSAJE_OK]);
        } catch (\InvalidArgumentException $e) {
            $this->responder(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            $this->responder(['ok' => false, 'message' => $e->getMessage()], 409);
        } catch (\OverflowException $e) {
            $this->responder(['ok' => false, 'message' => $e->getMessage()], 429);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->responder(['ok' => false, 'message' => 'No pudimos enviar el mensaje en este momento.'], 503);
        }
    }

    private function responder(array $datos, int $codigo = 200): never
    {
        $origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if (in_array($origen, self::ORIGENES, true)) {
            header('Access-Control-Allow-Origin: ' . $origen);
        }
        header('Vary: Origin');
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($codigo);
        echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private static function campo(string $clave): string
    {
        $v = $_POST[$clave] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    private static function ipCliente(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
            if (!empty($_SERVER[$k])) {
                $ip = trim(explode(',', (string) $_SERVER[$k])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }
}
