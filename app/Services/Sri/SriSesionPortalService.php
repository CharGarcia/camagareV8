<?php

declare(strict_types=1);

namespace App\Services\Sri;

use App\Helpers\Booleano;
use App\models\SriConfigDescarga;
use App\models\Usuario;
use App\repositories\modulos\SriAnulacionRepository;
use App\Services\LogSistemaService;
use App\Services\modulos\SriDescargaAutomaticaService;

/**
 * Ingreso al portal del SRI desde el servidor para continuarlo en el Chrome del usuario
 * (Descargas SRI → «Generar descarga del SRI»): el usuario no ve las pantallas de ingreso.
 *
 *   1. abrir()  la página lo llama: scripts/sri_sesion.js ingresa con la clave guardada y la
 *               sesión queda cifrada en storage/sri_sesiones/, a nombre del usuario.
 *   2. tomar()  la extensión la recoge con el token del usuario: UNA sola vez, máximo 2 minutos
 *               después, y se borra.
 *
 * Las cookies equivalen a tener abierta la cuenta del SRI: no van a logs, a la base ni a la página.
 */
class SriSesionPortalService
{
    private const VIGENCIA_SEG = 120;
    /** Navegadores a la vez en el servidor (la anulación no usa estos cupos). */
    private const CUPOS = 2;
    private const ESPERA_CUPO_SEG = 25;

    public function __construct(
        private SriConfigDescarga $credenciales,
        private Usuario $usuarios,
        private SriAnulacionRepository $candados,
        private string $carpeta
    ) {
    }

    public static function crear(): self
    {
        return new self(
            new SriConfigDescarga(),
            new Usuario(),
            new SriAnulacionRepository(),
            MVC_ROOT . '/storage/sri_sesiones'
        );
    }

    /**
     * @param callable $onProgreso fn(int $pct, string $mensaje)
     * @return array ok, mensaje, respaldo (true = conviene seguir con el ingreso visible en Chrome)
     */
    public function abrir(int $idEmpresa, int $idUsuario, callable $onProgreso): array
    {
        if ($idEmpresa <= 0 || $idUsuario <= 0) {
            return self::fallo('Sesión inválida o sin empresa activa.', false);
        }
        $cfg = $this->credenciales->getPorEmpresaActiva($idEmpresa);
        $clave = $cfg ? SriDescargaAutomaticaService::desencriptarClave((string) ($cfg['sri_clave'] ?? '')) : '';
        if ($clave === '' || trim((string) ($cfg['sri_usuario'] ?? '')) === '') {
            return self::fallo('Esta empresa no tiene guardada la clave del SRI. Un administrador debe registrarla en «Contraseña SRI».', false);
        }
        if (Booleano::es($cfg['login_bloqueado'] ?? false)) {
            return self::fallo(self::avisoClave(), false);
        }

        // Empresa a la que se registrarán los comprobantes que envíe la extensión.
        $this->usuarios->setLoginPendiente($idUsuario, $idEmpresa);

        if (!$this->candados->tomarPortal($idEmpresa)) {
            return self::fallo('Ya hay otra conexión al SRI en curso para esta empresa. Espere un momento y vuelva a intentar.', false);
        }
        $cupo = null;
        try {
            $cupo = $this->esperarCupo($onProgreso);
            if ($cupo === null) {
                return self::fallo('El sistema está atendiendo otros ingresos al SRI.', true);
            }
            $r = $this->ingresar((string) $cfg['sri_usuario'], $clave, $onProgreso);
        } finally {
            if ($cupo !== null) {
                $this->candados->soltarCupoSesion($cupo);
            }
            $this->candados->soltarPortal($idEmpresa);
        }

        if (empty($r['ok'])) {
            if (!empty($r['credenciales'])) {
                $this->credenciales->bloquearLogin($idEmpresa, (string) ($r['error'] ?? 'Clave SRI incorrecta (descargas).'));
                return self::fallo(self::avisoClave(), false);
            }
            error_log('[SRI sesión] empresa ' . $idEmpresa . ': ' . mb_substr((string) ($r['error'] ?? 'sin respuesta'), 0, 500));
            return self::fallo('No se pudo ingresar al SRI desde el sistema.', true);
        }

        $this->guardar($idUsuario, $idEmpresa, $r['cookies']);
        // Se renueva la marca: el ingreso pudo tardar y la extensión la necesita vigente.
        $this->usuarios->setLoginPendiente($idUsuario, $idEmpresa);
        (new LogSistemaService())->registrar(
            $idUsuario, $idEmpresa, 'ABRIR_SESION_SRI', 'sri_config_descarga_auto', (int) $cfg['id'], null,
            ['motivo' => 'Descarga de comprobantes recibidos']
        );
        return ['ok' => true, 'mensaje' => 'Sesión del SRI lista.'];
    }

    /** Entrega (y borra) la sesión lista del usuario. null si no hay, venció o cambió la empresa. */
    public function tomar(int $idUsuario): ?array
    {
        // rename() es atómico: si dos peticiones llegan a la vez, solo una se la lleva.
        $tomado = $this->archivo($idUsuario) . '.' . bin2hex(random_bytes(6));
        if (!@rename($this->archivo($idUsuario), $tomado)) {
            return null;
        }
        $cifrado = (string) @file_get_contents($tomado);
        @unlink($tomado);

        $d = json_decode(SriDescargaAutomaticaService::desencriptarClave($cifrado), true);
        if (!is_array($d) || empty($d['cookies']) || time() - (int) ($d['creado'] ?? 0) > self::VIGENCIA_SEG) {
            return null;
        }
        $idEmpresa = (int) ($d['id_empresa'] ?? 0);
        if ($this->usuarios->getLoginPendiente($idUsuario, 5) !== $idEmpresa
            || $this->credenciales->getPorEmpresaActiva($idEmpresa) === null) {
            return null;
        }
        return $d['cookies'];
    }

    // ── Internos ──────────────────────────────────────────────────────────────

    private function guardar(int $idUsuario, int $idEmpresa, array $cookies): void
    {
        if (!is_dir($this->carpeta) && !@mkdir($this->carpeta, 0700, true) && !is_dir($this->carpeta)) {
            throw new \RuntimeException('No se pudo crear storage/sri_sesiones.');
        }
        // Sesiones que nadie recogió.
        foreach (glob($this->carpeta . '/u*') ?: [] as $viejo) {
            if (time() - (int) @filemtime($viejo) > self::VIGENCIA_SEG) {
                @unlink($viejo);
            }
        }
        $cifrado = SriDescargaAutomaticaService::encriptarClave(json_encode([
            'id_empresa' => $idEmpresa,
            'creado'     => time(),
            'cookies'    => $cookies,
        ], JSON_THROW_ON_ERROR));
        $tmp = $this->archivo($idUsuario) . '.' . bin2hex(random_bytes(6));
        if (file_put_contents($tmp, $cifrado) === false) {
            throw new \RuntimeException('No se pudo guardar la sesión del SRI.');
        }
        @chmod($tmp, 0600);
        @unlink($this->archivo($idUsuario)); // en Windows rename() no siempre reemplaza
        if (!rename($tmp, $this->archivo($idUsuario))) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo guardar la sesión del SRI.');
        }
    }

    private function archivo(int $idUsuario): string
    {
        return $this->carpeta . '/u' . $idUsuario . '.dat';
    }

    private function esperarCupo(callable $onProgreso): ?int
    {
        $fin = time() + self::ESPERA_CUPO_SEG;
        while (($cupo = $this->candados->tomarCupoSesion(self::CUPOS)) === null && time() < $fin) {
            $onProgreso(3, 'Esperando turno para ingresar al SRI...');
            sleep(2);
        }
        return $cupo;
    }

    /** Lanza scripts/sri_sesion.js. La clave viaja por stdin, nunca por argumentos. */
    protected function ingresar(string $usuario, string $clave, callable $onProgreso): array
    {
        $cmd = 'node ' . escapeshellarg(MVC_ROOT . '/scripts/sri_sesion.js');
        if (PHP_OS_FAMILY !== 'Windows') {
            $cmd = 'xvfb-run -a ' . $cmd; // con ventana sobre pantalla virtual, igual que la anulación
        }
        $err = tmpfile();
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $err], $pipes, MVC_ROOT . '/scripts');
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'No se pudo iniciar Node.js en el servidor.'];
        }
        fwrite($pipes[0], json_encode([
            'usuario'  => $usuario,
            'clave'    => $clave,
            'debugDir' => MVC_ROOT . '/storage/sri_sesion_capturas/' . (preg_replace('/\D/', '', $usuario) ?: 'sin-ruc'),
            'prefijo'  => date('Ymd_His'),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        fclose($pipes[0]);

        // El script termina solo a los 120 s; su salida se cierra al acabar.
        $final = null;
        while (($linea = fgets($pipes[1])) !== false) {
            $j = json_decode(trim($linea), true);
            if (($j['type'] ?? '') === 'progress') {
                $onProgreso((int) ($j['pct'] ?? 0), (string) ($j['message'] ?? ''));
            } elseif (($j['type'] ?? '') === 'finish') {
                $final = $j['data'] ?? null;
            }
        }
        fclose($pipes[1]);
        proc_close($proc);
        if (!is_array($final)) {
            rewind($err);
            $final = ['ok' => false, 'error' => 'El navegador terminó sin respuesta. ' . mb_substr((string) stream_get_contents($err), -400)];
        }
        return $final;
    }

    private static function avisoClave(): string
    {
        return 'El SRI rechazó el RUC o la clave guardados. No se volverá a intentar, para que el SRI no bloquee al usuario, '
            . 'hasta que un administrador actualice la clave en «Contraseña SRI».';
    }

    private static function fallo(string $mensaje, bool $respaldo): array
    {
        return ['ok' => false, 'respaldo' => $respaldo, 'mensaje' => $mensaje];
    }
}
