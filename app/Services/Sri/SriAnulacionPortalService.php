<?php

declare(strict_types=1);

namespace App\Services\Sri;

use Exception;

/**
 * Lanza scripts/sri_anulacion.js (Node + Playwright) y lee su salida línea a línea.
 * Solo transporte: no decide estados ni toca la base (eso es SriAnulacionService).
 *
 * La clave del SRI viaja por stdin; nunca por argumentos, variables de entorno ni logs.
 * Las capturas de diagnóstico quedan en storage/sri_anulacion/{ruc}/ (fuera de public/).
 */
class SriAnulacionPortalService
{
    public const TIMEOUT_MS = 150000;

    /** @var string[] stderr del script (sin la clave), para diagnóstico */
    private array $debugLog = [];

    /**
     * null = lo decide el script (Linux: con ventana sobre xvfb; Windows: sin ventana).
     * false = ventana visible: tools/sri_anulacion_prueba.php --ver, en un PC con pantalla.
     */
    public static ?bool $headless = null;

    /**
     * @param array $solicitud tipoComprobante, fechaAutorizacion (d/m/Y), claveAcceso,
     *                         numeroAutorizacion, identificacionReceptor, correoReceptor
     * @param bool  $enviar    false = prueba: llena el formulario y no pulsa «Solicitar»
     * @param callable|null $onProgreso fn(int $pct, string $mensaje)
     * @return array El 'finish' del script: ok, resultado, enviado, mensaje, error, valores…
     */
    public function ejecutar(string $usuario, string $clave, array $solicitud, bool $enviar, ?callable $onProgreso = null): array
    {
        $script = MVC_ROOT . '/scripts/sri_anulacion.js';
        if (!is_file($script)) {
            throw new Exception('No se encontró scripts/sri_anulacion.js.');
        }
        $ruc = preg_replace('/\D/', '', $usuario) ?: 'sin-ruc';
        $config = array_merge($solicitud, [
            'usuario'   => $usuario,
            'clave'     => $clave,
            'enviar'    => $enviar,
            'timeoutMs' => self::TIMEOUT_MS,
            'debugDir'  => MVC_ROOT . '/storage/sri_anulacion/' . $ruc,
            'prefijo'   => date('Ymd_His') . '_' . substr((string) ($solicitud['claveAcceso'] ?? ''), -9) . ($enviar ? '' : '_prueba'),
        ]);
        if (self::$headless !== null) {
            $config['headless'] = self::$headless;
        }

        // En Linux el navegador va con ventana sobre una pantalla virtual (xvfb-run), igual que la
        // descarga del SRI (SriDescargaAutomaticaService): headless, el portal se queda colgado.
        $nodeCmd = 'node ' . escapeshellarg($script);
        $cmd = (PHP_OS_FAMILY === 'Windows') ? $nodeCmd : ('xvfb-run -a ' . $nodeCmd);
        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, MVC_ROOT . '/scripts');
        if (!is_resource($proc)) {
            throw new Exception('No se pudo iniciar Node.js en el servidor.');
        }
        fwrite($pipes[0], json_encode($config, JSON_UNESCAPED_UNICODE));
        fclose($pipes[0]);
        unset($config['clave']);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $final = null;
        $buffer = '';
        $fin = microtime(true) + self::TIMEOUT_MS / 1000 + 20;

        $procesarLinea = function (string $linea) use (&$final, $onProgreso): void {
            $linea = trim($linea);
            if ($linea === '') {
                return;
            }
            $json = json_decode($linea, true);
            if (!is_array($json)) {
                $this->debugLog[] = 'stdout: ' . mb_substr($linea, 0, 300);
                return;
            }
            if (($json['type'] ?? '') === 'progress' && $onProgreso) {
                $onProgreso((int) ($json['pct'] ?? 0), (string) ($json['message'] ?? ''));
            } elseif (($json['type'] ?? '') === 'finish') {
                $final = is_array($json['data'] ?? null) ? $json['data'] : [];
            }
        };

        while (true) {
            if (microtime(true) > $fin) {
                proc_terminate($proc);
                break;
            }
            $read = [$pipes[1], $pipes[2]];
            $w = $e = null;
            if (@stream_select($read, $w, $e, 1) > 0) {
                foreach ($read as $s) {
                    $chunk = fread($s, 8192);
                    if ($chunk === false || $chunk === '') {
                        continue;
                    }
                    if ($s === $pipes[1]) {
                        $buffer .= $chunk;
                        while (($p = strpos($buffer, "\n")) !== false) {
                            $procesarLinea(substr($buffer, 0, $p));
                            $buffer = substr($buffer, $p + 1);
                        }
                    } else {
                        foreach (preg_split('/\R/', $chunk) as $l) {
                            if (trim($l) !== '') {
                                $this->debugLog[] = mb_substr(trim($l), 0, 300);
                            }
                        }
                    }
                }
            }
            if (!proc_get_status($proc)['running']) {
                break;
            }
        }
        $resto = stream_get_contents($pipes[1]);
        if ($resto !== false) {
            $buffer .= $resto;
        }
        foreach (explode("\n", $buffer) as $l) {
            $procesarLinea($l);
        }
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        @proc_close($proc);

        if ($final === null) {
            // El script murió sin decir nada: no sabemos si llegó a pulsar «Solicitar».
            return [
                'ok'        => false,
                'resultado' => 'indeterminado',
                'enviado'   => $enviar, // conservador: si se iba a enviar, pudo haberse enviado
                'error'     => 'El proceso del portal SRI terminó sin respuesta. ' . implode(' | ', array_slice($this->debugLog, -3)),
            ];
        }
        return $final;
    }

    public function getDebugLog(): array
    {
        return $this->debugLog;
    }
}
