<?php
declare(strict_types=1);

namespace App\Traits;

/**
 * Transmisión de un video guardado en storage/videos_ayuda con soporte HTTP Range.
 * La usan el visor con sesión (VideosAyudaController) y el enlace público (VideoPublicoController).
 */
trait TransmiteVideoTrait
{
    /** @param array<string,mixed>|null $video fila de videos_ayuda */
    private function transmitirVideo(?array $video): void
    {
        // Soltar la sesión ANTES de transmitir: si no, queda bloqueada durante toda la
        // reproducción y las demás peticiones del mismo navegador esperan a que termine.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        // basename: el nombre viene de BD, pero blindamos contra path traversal.
        $ruta = MVC_ROOT . '/storage/videos_ayuda/' . basename((string) ($video['archivo'] ?? ''));
        if (empty($video['archivo']) || !is_file($ruta)) {
            http_response_code(404);
            exit;
        }
        $this->enviarConRange($ruta, (string) (($video['mime_type'] ?? '') ?: 'video/mp4'));
    }

    /**
     * Envía un archivo soportando la cabecera Range (206 Partial Content).
     * No usa readfile() completo: transmite por bloques para no agotar la RAM.
     */
    private function enviarConRange(string $ruta, string $mime): void
    {
        // Descartar cualquier buffer de salida previo (el visor no debe recibir HTML).
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $tam = filesize($ruta);
        if ($tam === false) {
            http_response_code(500);
            exit;
        }

        $fp = fopen($ruta, 'rb');
        if ($fp === false) {
            http_response_code(500);
            exit;
        }

        $inicio = 0;
        $fin    = $tam - 1;
        $status = 200;

        $rangeHeader = $_SERVER['HTTP_RANGE'] ?? '';
        if ($rangeHeader !== '' && preg_match('/bytes=(\d*)-(\d*)/', $rangeHeader, $m)) {
            if ($m[1] !== '') {
                $inicio = (int) $m[1];
                if ($m[2] !== '') {
                    $fin = (int) $m[2];
                }
            } elseif ($m[2] !== '') {
                // bytes=-N → últimos N bytes
                $inicio = max(0, $tam - (int) $m[2]);
            }
            if ($inicio > $fin || $inicio >= $tam) {
                header('Content-Range: bytes */' . $tam);
                http_response_code(416); // Range Not Satisfiable
                fclose($fp);
                exit;
            }
            $fin = min($fin, $tam - 1);
            $status = 206;
        }

        $longitud = $fin - $inicio + 1;

        http_response_code($status);
        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $longitud);
        if ($status === 206) {
            header('Content-Range: bytes ' . $inicio . '-' . $fin . '/' . $tam);
        }
        header('Cache-Control: private, max-age=3600');

        if ($inicio > 0) {
            fseek($fp, $inicio);
        }

        $buffer    = 8192;
        $restante  = $longitud;
        while ($restante > 0 && !feof($fp)) {
            $leer = ($restante > $buffer) ? $buffer : $restante;
            $datos = fread($fp, (int) $leer);
            if ($datos === false) {
                break;
            }
            echo $datos;
            flush();
            $restante -= strlen($datos);
        }
        fclose($fp);
        exit;
    }
}
