<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Services\PortalComprobantesService;

/**
 * Portal público «Mis comprobantes», SIN login y uno para todas las empresas:
 *   /mis-comprobantes                 identificarse (o el listado si ya verificó)
 *   /mis-comprobantes/correos         (POST) cédula/RUC → correos registrados para elegir
 *   /mis-comprobantes/codigo          (POST) envía el código al correo elegido
 *   /mis-comprobantes/verificar       (POST) valida el código → listado
 *   /mis-comprobantes/enlace          botón «Ver mis comprobantes» del correo (#id-codigo)
 *   /mis-comprobantes/entrar          (POST) entra con el código de ese enlace
 *   /mis-comprobantes/otro-correo     elegir otro correo para sumar empresas
 *   /mis-comprobantes/pdf | xml       (GET t, id) descarga de un comprobante
 *   /mis-comprobantes/zip             (POST docs[]) PDF + XML de los marcados
 *   /mis-comprobantes/salir           cierra la sesión del portal
 *
 * Registrado en $publicControllers (Application): no pasa por AuthMiddleware ni por
 * el CSRF central; usa su propio token de formulario. Todo lo de seguridad (correo
 * verificado, empresa activa, alcance de cada descarga) lo resuelve el Service.
 * Los correos reales nunca viajan al navegador: quedan en la sesión PHP y la página
 * solo muestra la máscara.
 */
class MisComprobantesController extends Controller
{
    private const S = 'portal_comprobantes';
    private PortalComprobantesService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new PortalComprobantesService();
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, max-age=0');
        if (!isset($_SESSION[self::S]) || !is_array($_SESSION[self::S])) {
            $_SESSION[self::S] = [];
        }
        if (empty($_SESSION[self::S]['csrf'])) {
            $_SESSION[self::S]['csrf'] = bin2hex(random_bytes(16));
        }
    }

    public function index(): void
    {
        if (!$this->service->disponible()) {
            $this->resultado('info', 'El portal de comprobantes no está disponible en este momento.');
            return;
        }
        $token = $this->token();
        if ($this->service->sesion($token)) {
            try {
                $this->pagina('listado', $this->service->listado($token, $_GET));
            } catch (\Throwable $e) {
                $this->pagina('identificar', ['error' => $e->getMessage()]);
            }
            return;
        }
        $this->pagina('identificar', ['aviso' => isset($_GET['fin']) ? PortalComprobantesService::ERROR_SESION : '']);
    }

    /** Paso 1 → 2: muestra los correos registrados (enmascarados) para elegir. */
    public function correos(): void
    {
        if (!$this->postValido()) { $this->volver(); }
        $ident = (string) ($_POST['identificacion'] ?? '');
        try {
            $r = $this->service->correosParaIdentificacion($ident, $this->ip());
        } catch (\Throwable $e) {
            $this->pagina('identificar', ['error' => $e->getMessage(), 'identificacion' => $ident]);
            return;
        }
        if (!$r['correos']) {
            // Mismo mensaje si la identificación no existe o no tiene correo registrado.
            $this->resultado('info', 'No encontramos comprobantes con un correo registrado para esa identificación. '
                . 'Pida a la empresa que le emite sus comprobantes que registre su correo electrónico en su ficha.');
            return;
        }
        $_SESSION[self::S]['ident'] = $r['identificacion'];
        $_SESSION[self::S]['correos'] = $r['correos'];
        unset($_SESSION[self::S]['codigo']);
        $this->paginaElegir(false);
    }

    /** Elegir otro correo (ya dentro del portal) para sumar empresas. */
    public function otroCorreo(): void
    {
        $token = $this->token();
        $sesion = $this->service->sesion($token);
        if (!$sesion) { $this->volver(true); }
        $pendientes = $this->service->correosPendientes($token);
        if (!$pendientes) {
            $this->resultado('info', 'Ya verificó todos los correos registrados para su identificación.', true);
            return;
        }
        $_SESSION[self::S]['ident'] = (string) $sesion['identificacion'];
        $_SESSION[self::S]['correos'] = $pendientes;
        unset($_SESSION[self::S]['codigo']);
        $this->paginaElegir(true);
    }

    /** Paso 2 → 3: envía el código al correo elegido. */
    public function codigo(): void
    {
        if (!$this->postValido()) { $this->volver(); }
        $ident = (string) ($_SESSION[self::S]['ident'] ?? '');
        $correos = (array) ($_SESSION[self::S]['correos'] ?? []);
        $op = (int) ($_POST['opcion'] ?? -1);
        if ($ident === '' || !isset($correos[$op])) {
            $this->volver();
        }
        try {
            $id = $this->service->enviarCodigo($ident, (string) $correos[$op], $this->ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $_SESSION[self::S]['codigo'] = ['id' => $id, 'correo' => (string) $correos[$op]];
            $this->pagina('codigo', ['correo' => PortalComprobantesService::enmascararCorreo((string) $correos[$op])]);
        } catch (\Throwable $e) {
            $this->paginaElegir($this->service->sesion($this->token()) !== null, $e->getMessage());
        }
    }

    /** Paso 3: valida el código y abre (o amplía) la sesión del portal. */
    public function verificar(): void
    {
        if (!$this->postValido()) { $this->volver(); }
        $ident = (string) ($_SESSION[self::S]['ident'] ?? '');
        $pend = (array) ($_SESSION[self::S]['codigo'] ?? []);
        if ($ident === '' || empty($pend['id'])) {
            $this->volver();
        }
        try {
            $correo = $this->service->verificarCodigo((int) $pend['id'], (string) ($_POST['codigo'] ?? ''), $ident, (string) $pend['correo']);
            $token = $this->service->abrirSesion($this->token(), $ident, $correo, $this->ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            session_regenerate_id(true);
            $_SESSION[self::S] = ['token' => $token, 'csrf' => bin2hex(random_bytes(16))];
            $this->redirect($this->url());
        } catch (\Throwable $e) {
            $this->pagina('codigo', ['correo' => PortalComprobantesService::enmascararCorreo((string) $pend['correo']), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Botón «Ver mis comprobantes» del correo. El código viaja en el #fragmento, así
     * que esta página no lo recibe: la lee el navegador y la envía al tocar «Entrar».
     * Se pide ese toque a propósito: los antivirus de correo abren los enlaces solos y,
     * si entrara sin tocar, gastarían el código (o abrirían la sesión ellos).
     */
    public function enlace(): void
    {
        if (!$this->service->disponible()) {
            $this->resultado('info', 'El portal de comprobantes no está disponible en este momento.');
            return;
        }
        $this->pagina('enlace');
    }

    public function entrar(): void
    {
        if (!$this->postValido()) { $this->volver(); }
        try {
            [$ident, $correo] = $this->service->verificarEnlace((int) ($_POST['id'] ?? 0), (string) ($_POST['codigo'] ?? ''));
            $token = $this->service->abrirSesion($this->token(), $ident, $correo, $this->ip(), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            session_regenerate_id(true);
            $_SESSION[self::S] = ['token' => $token, 'csrf' => bin2hex(random_bytes(16))];
            $this->redirect($this->url());
        } catch (\Throwable $e) {
            // Si ya había entrado con este mismo enlace, que siga a su listado.
            if ($this->service->sesion($this->token())) {
                $this->redirect($this->url());
            }
            $this->resultado('info', $e->getMessage());
        }
    }

    public function pdf(): void
    {
        try {
            [$bytes, $nombre] = $this->service->pdf($this->token(), (string) ($_GET['t'] ?? ''), (int) ($_GET['id'] ?? 0), $this->ip());
            $verEnPantalla = ($_GET['ver'] ?? '') === '1';
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . ($verEnPantalla ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            exit;
        } catch (\Throwable $e) {
            $this->errorDescarga($e);
        }
    }

    public function xml(): void
    {
        try {
            [$xml, $nombre] = $this->service->xml($this->token(), (string) ($_GET['t'] ?? ''), (int) ($_GET['id'] ?? 0), $this->ip());
            header('Content-Type: application/xml; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            echo $xml;
            exit;
        } catch (\Throwable $e) {
            $this->errorDescarga($e);
        }
    }

    public function zip(): void
    {
        if (!$this->postValido()) { $this->volver(true); }
        try {
            [$ruta, $nombre] = $this->service->zip($this->token(), (array) ($_POST['docs'] ?? []), $this->ip());
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $nombre . '"');
            header('Content-Length: ' . filesize($ruta));
            readfile($ruta);
            @unlink($ruta);
            exit;
        } catch (\Throwable $e) {
            $this->errorDescarga($e);
        }
    }

    public function salir(): void
    {
        $this->service->cerrarSesion($this->token());
        $_SESSION[self::S] = [];
        $this->redirect($this->url());
    }

    // ── Apoyo ───────────────────────────────────────────────────────────────

    private function errorDescarga(\Throwable $e): void
    {
        $msg = $e->getMessage();
        if ($msg === PortalComprobantesService::ERROR_SESION) {
            $this->volver(true);
        }
        $this->resultado('info', $msg !== '' ? $msg : PortalComprobantesService::ERROR_DOCUMENTO, $this->service->sesion($this->token()) !== null);
    }

    private function paginaElegir(bool $agregando, string $error = ''): void
    {
        $this->pagina('elegir', [
            'correos'   => array_map([PortalComprobantesService::class, 'enmascararCorreo'], (array) ($_SESSION[self::S]['correos'] ?? [])),
            'agregando' => $agregando,
            'error'     => $error,
        ]);
    }

    private function token(): ?string
    {
        $t = $_SESSION[self::S]['token'] ?? null;
        return is_string($t) ? $t : null;
    }

    private function postValido(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && hash_equals((string) ($_SESSION[self::S]['csrf'] ?? ''), (string) ($_POST['_pc'] ?? ''));
    }

    private function url(string $accion = ''): string
    {
        return rtrim(defined('BASE_URL') ? BASE_URL : '', '/') . '/mis-comprobantes' . ($accion !== '' ? '/' . $accion : '');
    }

    private function volver(bool $sesionTerminada = false): never
    {
        $this->redirect($this->url() . ($sesionTerminada && !$this->service->sesion($this->token()) ? '?fin=1' : ''));
    }

    private function ip(): string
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

    private function pagina(string $vista, array $extra = []): void
    {
        $this->view('mis_comprobantes.pagina', ['vista' => $vista, 'csrf' => (string) $_SESSION[self::S]['csrf'], 'url' => fn(string $a = '') => $this->url($a)] + $extra);
    }

    private function resultado(string $tipo, string $mensaje, bool $volverAlListado = false): void
    {
        $this->pagina('resultado', ['tipo' => $tipo, 'mensaje' => $mensaje, 'volver_listado' => $volverAlListado]);
    }
}
