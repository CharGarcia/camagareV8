<?php
declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Helpers\Csrf;
use App\Helpers\RedContadores;
use App\Helpers\RedTarea;
use App\Services\ErrorLogService;
use App\Services\modulos\RedContadorService;
use App\Services\modulos\RedModoTareaService;

/**
 * Red Contable — área del contador (solo web).
 *
 * Públicas (sin sesión; $publicActions en Application::run()):
 *   GET  /red-contadores/registro   formulario de postulación (enlazado desde la web de CaMaGaRe)
 *   POST /red-contadores/registrar  guarda la postulación y envía el enlace de verificación
 *   GET  /red-contadores/verificar  ?t= confirma el correo del postulante
 *
 * Con sesión:
 *   GET  /red-contadores            panel del contador; «Unirme a la Red» si aún no es miembro
 *   POST /red-contadores/unirme     postulación de un usuario del sistema
 *
 * Las cuentas solo de la Red (usuarios.solo_red) no pueden salir de este controlador
 * (lista blanca en Application::run()).
 *
 * Diseño: docs/diseno/red-contadores-fase1.md §5 y §10
 * Manual: docs/manual/guias/red-contable.md
 */
class RedContadoresController extends Controller
{
    /** Campo trampa: invisible para personas; un robot que lo llena no guarda nada. */
    private const CAMPO_TRAMPA = 'sitio_web';

    private RedContadorService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = RedContadorService::crear();
    }

    // ─── Público ────────────────────────────────────────────────────────────────

    public function registro(): void
    {
        if (!empty($_SESSION['id_usuario'])) {
            $this->redirect(rtrim(BASE_URL, '/') . '/red-contadores');
        }
        $this->publica('registro', ['form' => [], 'error' => null]);
    }

    public function registrar(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect(rtrim(BASE_URL, '/') . '/red-contadores/registro');
        }
        $form = self::formDePost();
        if (!Csrf::validar(Csrf::tokenDePeticion())) {
            $this->publica('registro', ['form' => $form, 'error' => 'La página estuvo abierta demasiado tiempo. Revisa tus datos y vuelve a enviar.']);
            return;
        }
        // Un robot llenó el campo invisible: se responde igual que a una persona, sin guardar.
        if (trim((string) ($_POST[self::CAMPO_TRAMPA] ?? '')) !== '') {
            $this->publica('enviado', ['correo' => '']);
            return;
        }
        try {
            $this->service->postularWeb($form, self::ipCliente());
            $this->publica('enviado', ['correo' => (string) ($form['correo'] ?? '')]);
        } catch (\InvalidArgumentException $e) {
            $this->publica('registro', ['form' => $form, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->publica('registro', ['form' => $form, 'error' => 'Ocurrió un error al enviar tu postulación. Intenta de nuevo en unos minutos.']);
        }
    }

    /**
     * POST /red-contadores/consultar-ruc — llena el formulario con los datos del SRI.
     * Pública (la usa también «Unirme a la Red»), limitada por IP y con CSRF.
     */
    public function consultarRuc(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Csrf::validar(Csrf::tokenDePeticion())) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Recarga la página e intenta de nuevo.']);
            exit;
        }
        // No retener la sesión mientras responde el SRI.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $r = $this->service->consultarRucPublico((string) ($_POST['ruc'] ?? ''), self::ipCliente());
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $r = ['ok' => false, 'error' => 'No pudimos consultar el SRI ahora. Escribe tus datos a mano.'];
        }
        echo json_encode($r, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function verificar(): void
    {
        try {
            $nombres = $this->service->verificarCorreo((string) ($_GET['t'] ?? ''));
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $nombres = null;
        }
        $this->publica('verificado', ['nombres' => $nombres]);
    }

    // ─── Con sesión ─────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->panel(null, null, []);
    }

    public function unirme(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect(rtrim(BASE_URL, '/') . '/red-contadores');
        }
        $idUsuario = (int) $_SESSION['id_usuario'];
        $form = self::formDePost();
        try {
            $this->service->postularDesdeSistema($idUsuario, $form, self::ipCliente());
            $this->panel('Recibimos tu postulación. El equipo de CMG la revisará y te avisará por correo.', null, []);
        } catch (\InvalidArgumentException $e) {
            $this->panel(null, $e->getMessage(), $form);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->panel(null, 'Ocurrió un error al enviar tu postulación. Intenta de nuevo en unos minutos.', $form);
        }
    }

    /**
     * POST /red-contadores/trabajar — entra al MODO TAREA: la sesión pasa a la empresa de
     * la tarea (con su seudónimo) y solo puede usar el módulo de ese trabajo.
     */
    public function trabajar(): void
    {
        $panel = rtrim(BASE_URL, '/') . '/red-contadores';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect($panel);
        }
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idTarea = (int) ($_POST['id'] ?? 0);
        try {
            $previa = RedTarea::datos();
            $t = RedModoTareaService::crear()->entrar($idUsuario, $idTarea);
            if ($previa !== null && (int) $previa['id'] !== $idTarea) {
                RedModoTareaService::crear()->registrarSalida($idUsuario, $previa, 'cambio_tarea');
            }
            RedTarea::iniciar($t);
            $this->redirect(RedTarea::urlInicio());
        } catch (\InvalidArgumentException $e) {
            $_SESSION['red_aviso'] = ['tipo' => 'danger', 'msg' => $e->getMessage()];
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $_SESSION['red_aviso'] = ['tipo' => 'danger', 'msg' => 'No se pudo abrir la tarea. Intenta de nuevo en unos minutos.'];
        }
        $this->redirect($panel);
    }

    /** /red-contadores/salir-tarea — vuelve a la empresa y nivel que tenía antes de entrar. */
    public function salirTarea(): void
    {
        $d = RedTarea::datos();
        if ($d !== null) {
            try {
                RedModoTareaService::crear()->registrarSalida((int) $_SESSION['id_usuario'], $d, 'manual');
            } catch (\Throwable $e) {
                ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            }
            RedTarea::terminar();
            $_SESSION['red_aviso'] = ['tipo' => 'success', 'msg' => 'Saliste de la tarea #' . (int) $d['id'] . '.'];
        }
        $this->redirect(rtrim(BASE_URL, '/') . '/red-contadores');
    }

    // ─── Apoyo ──────────────────────────────────────────────────────────────────

    private function panel(?string $exito, ?string $error, array $form): void
    {
        $idUsuario = (int) $_SESSION['id_usuario'];
        if ($exito === null && $error === null && isset($_SESSION['red_aviso'])) {
            $aviso = $_SESSION['red_aviso'];
            unset($_SESSION['red_aviso']);
            if (($aviso['tipo'] ?? '') === 'success') {
                $exito = (string) $aviso['msg'];
            } else {
                $error = (string) ($aviso['msg'] ?? '');
            }
        }
        $miembro = $this->service->getPorUsuario($idUsuario);
        $datos = [
            'miembro'  => $miembro,
            // Solo un miembro activo ve sus trabajos (con seudónimo, nunca la empresa real).
            'tareas'   => ($miembro['estado'] ?? '') === 'aprobado'
                ? \App\Services\modulos\RedSupervisionService::crear()->getTareasDeMiembro((int) $miembro['id'])
                : [],
            'cuenta'   => $this->service->getCuenta($idUsuario) ?? [],
            'soloRed'  => !empty($_SESSION['solo_red']),
            'exito'    => $exito,
            'error'    => $error,
            'form'     => $form,
        ];
        extract($datos);
        require MVC_APP . '/views/red_contadores/panel.php';
    }

    private function publica(string $vista, array $datos): void
    {
        extract($datos);
        $campoTrampa = self::CAMPO_TRAMPA;
        require MVC_APP . '/views/publica/red-contadores/' . $vista . '.php';
    }

    /** Campos de la postulación tal como llegan (los normaliza RedContadorRules). */
    private static function formDePost(): array
    {
        $form = [];
        foreach (['ruc', 'nombres', 'correo', 'telefono', 'ciudad', 'titulo', 'registro_profesional',
                  'anios_experiencia', 'nivel_solicitado', 'experiencia', 'acuerdo_version'] as $k) {
            $form[$k] = is_string($_POST[$k] ?? null) ? (string) $_POST[$k] : '';
        }
        $form['especialidades'] = RedContadores::normalizarEspecialidades($_POST['especialidades'] ?? []);
        $form['conoce_camagare'] = !empty($_POST['conoce_camagare']);
        $form['acepta_acuerdo']  = !empty($_POST['acepta_acuerdo']);
        return $form;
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
