<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Services\VideoAyudaService;
use App\Traits\TransmiteVideoTrait;

/**
 * Enlace público de un video de ayuda (WhatsApp, correo…). Ruta SIN login:
 *   GET  /video/{token}          página con el video
 *   GET  /video/{token}/archivo  transmisión del archivo
 *   POST /video/{token}/vista    cuenta la reproducción
 *
 * Solo responde si el video está activo y marcado «Se puede compartir». Los videos son
 * globales (sin id_empresa): aquí no hay empresa que validar.
 */
class VideoPublicoController extends Controller
{
    use TransmiteVideoTrait;

    private VideoAyudaService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new VideoAyudaService();
    }

    public function index(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        $token = $this->token();
        $video = $this->service->porTokenPublico($token);
        if ($video === null) {
            http_response_code(404);
        }
        $this->view('video_publico.pagina', ['video' => $video, 'token' => $token]);
    }

    public function archivo(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        $this->transmitirVideo($this->service->porTokenPublico($this->token()));
    }

    public function vista(): void
    {
        $video = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            ? $this->service->porTokenPublico($this->token())
            : null;
        if ($video === null) {
            $this->json(['ok' => false], 404);
        }
        // Una vista por visita: recargar la página no infla el contador.
        $id = (int) $video['id'];
        if (empty($_SESSION['videos_publicos_vistos'][$id])) {
            $_SESSION['videos_publicos_vistos'][$id] = true;
            $this->service->registrarVistaPublica($id);
        }
        $this->json(['ok' => true]);
    }

    private function token(): string
    {
        return is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
    }
}
