<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Services\modulos\PresentacionFirmasService;

/**
 * Firma electrónica pública (por el enlace del correo) de los documentos de la presentación
 * anual de estados financieros (Presentación Supercias, Fase 4).
 * Ruta pública SIN login: /firmar-presentacion/{token}[/firmar|/pdf?documento=…].
 *
 * La autorización es el token secreto del correo. El firmante sube su .p12 y su clave: se
 * usan solo para firmar en esta petición; el archivo temporal se borra al terminar y no se
 * guarda nada del certificado salvo los datos públicos (sujeto, emisor, serie) en la bitácora.
 * El token solo vale si la empresa está activa y la presentación sigue cerrada.
 */
class FirmaPresentacionController extends Controller
{
    private PresentacionFirmasService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new PresentacionFirmasService();
    }

    public function index(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        $f = $token !== '' ? $this->service->firmantePorToken($token) : null;
        if ($f === null) {
            $this->resultado('error', 'El enlace no es válido o ya no está disponible.');
            return;
        }
        $this->view('firma_presentacion.pagina', ['vista' => 'detalle', 'f' => $f, 'token' => $token]);
    }

    public function firmar(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . rtrim(BASE_URL, '/') . '/firmar-presentacion/' . rawurlencode($token));
            return;
        }
        $clave = (string) ($_POST['clave'] ?? '');
        $archivo = $_FILES['firma'] ?? null;
        try {
            if (empty($_POST['acepto'])) {
                throw new \InvalidArgumentException('Confirme que revisó los documentos antes de firmar.');
            }
            $f = $this->service->firmarPorToken($token, $archivo, $clave, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->view('firma_presentacion.pagina', ['vista' => 'detalle', 'f' => $f, 'token' => $token,
                'aviso' => ['ok', 'Listo: sus documentos quedaron firmados electrónicamente. ¡Gracias!']]);
        } catch (\InvalidArgumentException $e) {
            $this->mostrarError($token, $e->getMessage());
        } catch (\Throwable $th) {
            \App\Services\ErrorLogService::registrar($th, ['ruta' => static::class, 'accion' => 'firmar']);
            $this->mostrarError($token, 'No se pudo firmar. Intente de nuevo en unos minutos.');
        } finally {
            // El .p12 subido no se conserva.
            if (is_array($archivo) && !empty($archivo['tmp_name']) && is_file($archivo['tmp_name'])) {
                @unlink($archivo['tmp_name']);
            }
            $clave = '';
        }
    }

    /** PDF de uno de los documentos que la persona debe firmar (con las firmas que ya lleve). */
    public function pdf(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        try {
            $a = $this->service->archivoPorToken($token, (string) ($_GET['documento'] ?? ''));
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $a['nombre'] . '"');
            header('Content-Length: ' . strlen($a['contenido']));
            header('Cache-Control: private, no-store');
            echo $a['contenido'];
        } catch (\Throwable $th) {
            http_response_code(404);
            echo 'El documento no está disponible.';
        }
    }

    private function mostrarError(string $token, string $mensaje): void
    {
        $f = $this->service->firmantePorToken($token);
        if ($f === null) {
            $this->resultado('error', $mensaje);
            return;
        }
        $this->view('firma_presentacion.pagina', ['vista' => 'detalle', 'f' => $f, 'token' => $token, 'aviso' => ['error', $mensaje]]);
    }

    private function resultado(string $tipo, string $mensaje): void
    {
        $this->view('firma_presentacion.pagina', ['vista' => 'resultado', 'tipo' => $tipo, 'mensaje' => $mensaje]);
    }
}
