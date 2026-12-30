<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Services\ErrorLogService;
use App\Services\modulos\SeguimientoClientesService;

/**
 * Formulario de seguimiento que responde el cliente desde su enlace. SIN login:
 *   GET  /encuesta/{token}            página
 *   POST /encuesta/{token}/enviar     respuestas (JSON), una sola vez
 *   POST /encuesta/{token}/referido   persona recomendada (después de responder)
 *
 * Público ($publicControllers): el token personal es la única autorización y solo vale con la
 * empresa activa (SeguimientoClientesRepository::getPorToken).
 */
class EncuestaClienteController extends Controller
{
    private SeguimientoClientesService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = SeguimientoClientesService::crear();
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
    }

    public function index(): void
    {
        $s = $datos = null;
        try {
            $s = $this->service->disponible() ? $this->service->porToken($this->token()) : null;
            $datos = $s !== null ? $this->service->getPublico($s) : null;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $s = null;
        }
        if ($s === null) {
            http_response_code(404);
        }
        $this->view('encuesta_cliente.pagina', ['s' => $s, 'd' => $datos, 'token' => $this->token()]);
    }

    public function enviar(): void
    {
        $this->responder(function (array $in): string {
            $r = $in['respuestas'] ?? null;
            $this->service->completar(null, $this->token(), is_array($r) ? $r : [], '', null);
            return 'Respuestas guardadas.';
        });
    }

    public function referido(): void
    {
        $this->responder(fn (array $in): string => $this->service->agregarReferido(null, $this->token(), $in, null));
    }

    private function responder(callable $fn): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        try {
            $cuerpo = (string) file_get_contents('php://input', false, null, 0, 100000);
            $in = json_decode($cuerpo, true);
            $msg = $fn(is_array($in) ? $in : []);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'responder']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar. Intente de nuevo en unos minutos.'], 500);
        }
        $this->json(['ok' => true, 'mensaje' => $msg]);
    }

    private function token(): string
    {
        return is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
    }
}
