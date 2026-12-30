<?php
/**
 * Controlador Auth - Login y recuperación de contraseña
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\Usuario;
use App\Rules\ClaveSeguraRules;
use App\Services\LoginRateLimitService;
use App\Services\SesionActivaService;

class AuthController extends Controller
{
    /**
     * Respuesta única de la recuperación pública de contraseña, exista o no el
     * correo. Decir "ese correo no está registrado" permite averiguar qué cuentas
     * hay en el sistema, que es el primer paso para atacarlas.
     */
    private const MSG_RECUPERACION_GENERICO = 'Si el correo está registrado, recibirá un mensaje con el enlace para restablecer su contraseña. Revise también la carpeta de spam.';

    public function index(): void
    {
        $this->applyLoginDebugMode();
        if (isset($_SESSION['id_usuario'])) {
            $this->redirect(BASE_URL . '/home/index');           
        }
        $this->view('auth.login', ['error' => $_GET['error'] ?? null]);
    }

    public function login(): void
    {
        $this->applyLoginDebugMode();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/');
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $cedula     = trim($_POST['cedula'] ?? '');
        $password   = trim($_POST['password'] ?? '');
        $forceLogin = !empty($_POST['force_login']); // El usuario confirmó cerrar la sesión anterior
        $isAjax     = !empty($_POST['ajax_login']);   // Request desde fetch (JS)

        if ($cedula === '' || $password === '') {
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['error' => 'credenciales', 'msg' => 'Usuario o contraseña incorrectos.']); exit; }
            $this->redirect(BASE_URL . '/?error=1');
        }

        // Freno de fuerza bruta: se comprueba ANTES de tocar la contraseña, así un
        // atacante bloqueado no consume ni una comparación de hash.
        $rateLimit = new LoginRateLimitService();
        $bloqueo   = $rateLimit->bloqueo($cedula);
        if ($bloqueo !== null) {
            $msg = $rateLimit->mensajeBloqueo($bloqueo);
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'bloqueado', 'msg' => $msg], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $this->redirect(BASE_URL . '/?error=3&msg=' . urlencode($msg));
        }

        $model = new Usuario();
        $user  = $model->validaLogin($cedula, $password);

        if (!$user) {
            $rateLimit->registrarFallo($cedula);
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['error' => 'credenciales', 'msg' => 'Usuario o contraseña incorrectos.']); exit; }
            $this->redirect(BASE_URL . '/?error=1');
        }

        // Credenciales correctas: pone el contador de fallos a cero y deja auditoría.
        $rateLimit->registrarExito($cedula);

        // --- Control de sesiones concurrentes ---
        $sesionSvc = new SesionActivaService();
        $sesionActiva = $sesionSvc->obtenerSesionActiva((int) $user['id']);

        if ($sesionActiva && !$forceLogin) {
            // Existe una sesión activa en otro dispositivo; notificar al cliente vía JSON
            $ultimaActividad = $sesionActiva['ultima_actividad'] ?? $sesionActiva['created_at'] ?? '';
            // Formatear fecha
            if ($ultimaActividad) {
                $dt = new \DateTime($ultimaActividad);
                $ultimaActividad = $dt->format('d-m-Y H:i:s');
            }
            header('Content-Type: application/json');
            echo json_encode([
                'sesion_activa'    => true,
                'ip'               => $sesionActiva['ip'] ?? 'desconocida',
                'ultima_actividad' => $ultimaActividad,
                'cedula'           => $cedula,
                'password_hash'    => '', // No enviamos la clave; el frontend la reenvía
            ]);
            exit;
        }

        // Si force_login o no había sesión activa: proceder con el login normal
        // Un modo tarea de la Red Contable que quedó en esta sesión no pasa a la cuenta que entra.
        unset($_SESSION['red_tarea'], $_SESSION['red_previo'], $_SESSION['solo_red']);
        \App\Services\DatosUsuarioService::reiniciarSesion();
        $_SESSION['nivel']      = $user['nivel'];
        $_SESSION['nombre']     = $user['nombre'];
        $_SESSION['id_usuario'] = $user['id'];

        $nivelUsuario = (int) $user['nivel'];

        // Red Contable: una cuenta solo de la Red no tiene empresas (nunca va a
        // empresa_asignada, ver docs/diseno/red-contadores-fase1.md §5.2). Entra sin empresa
        // y directo a su panel; Application::run() la mantiene dentro de /red-contadores.
        if (!empty($user['solo_red'])) {
            unset($_SESSION['id_empresa'], $_SESSION['ruc_empresa']);
            $_SESSION['solo_red'] = true;
            session_regenerate_id(true);
            $_SESSION['session_token'] = $sesionSvc->iniciarSesion((int) $user['id']);
            $redirectUrl = BASE_URL . '/red-contadores';
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'redirect' => $redirectUrl]); exit; }
            $this->redirect($redirectUrl);
        }
        unset($_SESSION['solo_red']);

        // Nivel 3 (superadmin): acceso total, no depende de empresa_asignada.
        if ($nivelUsuario >= 3) {
            $empresasActivas = (new \App\models\Empresa())->getTodasActivas();
            $numEmpresas     = count($empresasActivas);
        } else {
            $empresasLogin = $model->getEmpresasAsignadasParaLogin($_SESSION['id_usuario']);
            $numEmpresas   = (int) ($empresasLogin['numrows'] ?? 0);
        }

        if ($numEmpresas === 0) {
            // Solo SuperAdmin puede entrar sin empresa (crear la primera en Configuración → Empresas)
            if ($nivelUsuario !== 3) {
                unset($_SESSION['id_usuario'], $_SESSION['nivel'], $_SESSION['nombre']);
                if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['error' => 'sin_empresa', 'msg' => 'El usuario no tiene empresas asignadas.']); exit; }
                $this->redirect(BASE_URL . '/?error=2');
            }
            unset($_SESSION['id_empresa'], $_SESSION['ruc_empresa']);
        } else {
            $favId = (int) ($user['id_empresa_favorita'] ?? 0);
            $emp   = null;

            if ($nivelUsuario >= 3) {
                if ($favId > 0) {
                    foreach ($empresasActivas as $e) {
                        if ((int) $e['id_empresa'] === $favId) {
                            $emp = ['id_empresa' => (int) $e['id_empresa'], 'ruc_empresa' => $e['ruc']];
                            break;
                        }
                    }
                }
                if (!$emp) {
                    $primera = $empresasActivas[0];
                    $emp = ['id_empresa' => (int) $primera['id_empresa'], 'ruc_empresa' => $primera['ruc']];
                }
            } else {
                if ($favId > 0) {
                    $emp = $model->getEmpresaAsignadaEspecifica((int) $user['id'], $favId);
                }

                if (!$emp) {
                    $emp = ($numEmpresas === 1)
                        ? ['id_empresa' => $empresasLogin['id_empresa'], 'ruc_empresa' => $empresasLogin['ruc_empresa']]
                        : $model->getPrimeraEmpresaAsignada((int) $user['id']);
                }
            }

            if ($emp) {
                $_SESSION['id_empresa']   = $emp['id_empresa'];
                $_SESSION['ruc_empresa']  = $emp['ruc_empresa'];
            }
        }

        session_regenerate_id(true);

        // Revisar la vigencia de la suscripción del sistema en la primera pantalla
        // (modal si está vencida o por vencer; ver VigenciaSuscripcionService).
        $_SESSION[\App\Services\VigenciaSuscripcionService::CLAVE_SESION] = true;

        // Registrar nueva sesión activa (cierra la anterior si existe)
        $token = $sesionSvc->iniciarSesion((int) $user['id']);
        $_SESSION['session_token'] = $token;

        // Super admin sin ninguna empresa: ir directo a crear la primera (configuración desde cero)
        if ((int) $user['nivel'] === 3 && $numEmpresas === 0) {
            $_SESSION['empresas_msg'] = [
                'info',
                'Bienvenido. Cree su primera empresa aquí; podrá completar datos y asignaciones después. Luego use el menú Configuración para el resto del sistema.',
            ];
            if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'redirect' => BASE_URL . '/config/empresas-sistema']); exit; }
            $this->redirect(BASE_URL . '/config/empresas-sistema');
        }

        $redirectUrl = BASE_URL . '/home/index';
        if (!empty($_SESSION['intended_url'])) {
            $redirectUrl = $_SESSION['intended_url'];
            unset($_SESSION['intended_url']);
        }

        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'redirect' => $redirectUrl]); exit; }
        $this->redirect($redirectUrl);
    }

    /**
     * Cambiar contraseña del usuario actual.
     * Soporta contraseña actual en MD5 o bcrypt; guarda la nueva en bcrypt.
     */
    public function cambiarClave(): void
    {
        $this->requireAuth();
        $idUsuario = (int) $_SESSION['id_usuario'];

        $error = null;
        // Éxito por Post/Redirect/Get: recargar la página de éxito (F5) o volver atrás no
        // reenvía el POST con la clave anterior como "actual" (que ya no lo es).
        $exito = !empty($_SESSION['clave_cambiada']);
        unset($_SESSION['clave_cambiada']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $claveActual = trim($_POST['clave_actual'] ?? '');
            $nuevaClave = trim($_POST['nueva_clave'] ?? '');
            $repetirClave = trim($_POST['repetir_clave'] ?? '');

            $errorSeguridad = (new ClaveSeguraRules())->validar($nuevaClave);
            if ($errorSeguridad !== null) {
                $error = $errorSeguridad;
            } elseif ($nuevaClave !== $repetirClave) {
                $error = 'Las contraseñas nuevas no coinciden.';
            } else {
                $model = new Usuario();
                if ($model->cambiarPassword($idUsuario, $claveActual, $nuevaClave)) {
                    $_SESSION['clave_cambiada'] = true;
                    $this->redirect(rtrim(BASE_URL, '/') . '/auth/cambiar-clave');
                }
                $error = 'La contraseña actual no es correcta. Pulse el ojo para revisar lo escrito: '
                    . 'el navegador puede haber completado una contraseña guardada antigua.';
            }
        }

        $this->viewWithLayout('layouts.main', 'auth.cambiarClave', [
            'titulo' => 'Cambiar contraseña',
            'error' => $error,
            'exito' => $exito,
        ]);
    }

    /**
     * Endpoint AJAX para verificar si la sesión sigue activa.
     * El frontend hace polling cada X segundos para detectar si fue desplazado.
     * GET/POST /auth/verificar-sesion
     */
    public function verificarSesion(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        header('Content-Type: application/json');

        if (!isset($_SESSION['id_usuario'])) {
            echo json_encode(['activa' => false, 'razon' => 'no_sesion']);
            exit;
        }

        if (empty($_SESSION['session_token'])) {
            // Sesión PHP activa pero sin token (usuario que inició sesión antes de esta feature)
            echo json_encode(['activa' => true]);
            exit;
        }

        try {
            $sesionSvc = new SesionActivaService();
            $valido = $sesionSvc->validarToken($_SESSION['session_token']);
            echo json_encode(['activa' => $valido, 'razon' => $valido ? '' : 'desplazado']);
        } catch (\Throwable $e) {
            // Si hay error de BD, no cerrar sesión
            echo json_encode(['activa' => true]);
        }
        exit;
    }

    public function logout(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Desactivar el token en BD antes de destruir la sesión
        if (!empty($_SESSION['session_token'])) {
            try {
                $sesionSvc = new SesionActivaService();
                $sesionSvc->cerrarSesion($_SESSION['session_token']);
            } catch (\Throwable $e) {
                // No interrumpir el logout si falla la BD
            }
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
        $this->redirect(BASE_URL . '/');
    }

    /**
     * Confirmar recuperación de contraseña.
     * URL: /auth/confirmUser/email/token
     * Muestra formulario para nueva contraseña; POST la actualiza.
     */
    public function confirmUser(): void
    {
        $email = trim($_GET['email'] ?? $_POST['email'] ?? '');
        $token = trim($_GET['token'] ?? $_POST['token'] ?? '');

        // Éxito por Post/Redirect/Get: recargar la página de éxito no reenvía el POST con
        // el token ya consumido (mostraría "Enlace inválido o expirado").
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['clave_recuperada'])) {
            unset($_SESSION['clave_recuperada']);
            $this->view('auth.confirmUser', ['exito' => true, 'email' => $email]);
            return;
        }

        if ($email === '' || $token === '') {
            $this->view('auth.confirmUser', ['error' => 'Enlace inválido o expirado.', 'email' => '', 'token' => '']);
            return;
        }

        $model = new Usuario();
        $usuario = $model->getUsuarioPorCorreoYToken($email, $token);

        if (!$usuario) {
            $this->view('auth.confirmUser', ['error' => 'Enlace inválido o expirado.', 'email' => $email, 'token' => $token]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = trim($_POST['password'] ?? '');
            $confirmar = trim($_POST['confirmar_password'] ?? '');
            $errorSeguridad = (new ClaveSeguraRules())->validar($password);
            if ($errorSeguridad !== null) {
                $this->view('auth.confirmUser', ['error' => $errorSeguridad, 'email' => $email, 'token' => $token, 'reintentar' => true]);
                return;
            }
            if ($password !== $confirmar) {
                $this->view('auth.confirmUser', ['error' => 'Las contraseñas no coinciden.', 'email' => $email, 'token' => $token, 'reintentar' => true]);
                return;
            }
            if ($model->actualizarPasswordPorRecuperacion((int) $usuario['id'], $token, $password)) {
                $_SESSION['clave_recuperada'] = true;
                $this->redirect(rtrim(BASE_URL, '/') . '/auth/confirmUser');
            }
            $this->view('auth.confirmUser', ['error' => 'No se pudo actualizar la contraseña.', 'email' => $email, 'token' => $token]);
            return;
        }

        $this->view('auth.confirmUser', ['email' => $email, 'token' => $token]);
    }

    /**
     * Solicitar recuperación de contraseña (AJAX).
     * NO revela si el correo existe ni devuelve el id o el nombre del usuario: el
     * paso siguiente vuelve a resolverlos en el servidor a partir del correo, para
     * que el navegador no pueda elegir a quién ni a dónde se envía.
     * POST: correo
     */
    public function solicitarRecuperar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['status' => 'error', 'message' => 'Método no permitido'], 405);
        }

        $correo = strtolower(trim($_POST['correo'] ?? ''));
        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $this->json(['status' => 'error', 'message' => 'Correo no válido.']);
        }

        // La respuesta es la misma exista o no la cuenta; el envío real (y su
        // comprobación) ocurre en enviarCorreoRecuperar.
        $this->json([
            'status' => 'success',
            'message' => self::MSG_RECUPERACION_GENERICO,
        ]);
    }

    /**
     * Enviar correo de recuperación (AJAX).
     * Requiere configuración en correos_config con codigo recuperar_password.
     *
     * SEGURIDAD: ni el usuario ni la dirección de destino se toman del POST. El
     * enlace de recuperación permite cambiar la contraseña, así que si el navegador
     * pudiera elegir a quién (id_user) y a dónde (correo) se envía, cualquiera
     * pediría el enlace de una cuenta ajena y lo recibiría en su propio buzón. El
     * destinatario es siempre el correo guardado del usuario, que además es el único
     * que valida después /auth/confirmUser (cruza correo + token).
     *
     * POST público (pantalla de login): correo — se resuelve el usuario con él.
     * POST con sesión (config/usuarios-sistema): id_user — solo usuarios que el
     * gestor administra.
     */
    public function enviarCorreoRecuperar(): void
    {
        if (ob_get_length()) ob_clean();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido'], 405);
        }

        $model = new Usuario();
        $idSesion = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivelSesion = (int) ($_SESSION['nivel'] ?? 0);
        // La rama de gestor solo aplica cuando la petición identifica al usuario por
        // id (modal de config/usuarios-sistema). El modal de la pantalla de login manda
        // solo el correo, y ese camino es siempre el público aunque haya sesión abierta.
        $esGestor = $idSesion > 0 && $nivelSesion >= 2 && (int) ($_POST["id_user"] ?? 0) > 0;

        if ($esGestor) {
            $idUser = (int) ($_POST['id_user'] ?? 0);
            if ($idUser <= 0) {
                $this->json(['ok' => false, 'error' => 'Faltan parámetros.']);
            }
            $usuario = $model->getBasicoPorId($idUser);
            if (!$usuario) {
                $this->json(['ok' => false, 'error' => 'El usuario no existe o está inactivo.']);
            }
            // Un administrador solo puede hacerlo con los usuarios que gestiona.
            if ($nivelSesion < 3 && !$model->esGestionablePorAdmin($idUser, $idSesion)) {
                $this->json(['ok' => false, 'error' => 'No tiene permiso para gestionar ese usuario.']);
            }
        } else {
            $correoSolicitado = strtolower(trim($_POST['correo'] ?? ''));
            if ($correoSolicitado === '' || !filter_var($correoSolicitado, FILTER_VALIDATE_EMAIL)) {
                $this->json(['ok' => false, 'error' => 'Correo no válido.']);
            }
            $usuario = $model->getUsuarioActivoPorCorreo($correoSolicitado);
            if (!$usuario) {
                // Sin cuenta no se envía nada, pero se responde como si todo hubiera
                // ido bien: si aquí se devolviera un error, la pantalla de login
                // seguiría delatando qué correos existen.
                $this->json(['ok' => true, 'msg' => self::MSG_RECUPERACION_GENERICO]);
            }
            $idUser = (int) $usuario['id'];
        }

        $correo = strtolower(trim((string) ($usuario['mail'] ?? '')));
        $nombre = (string) ($usuario['nombre'] ?? '');
        if ($correo === '') {
            $this->json(['ok' => false, 'error' => 'El usuario no tiene correo registrado.']);
        }

        $token = token_recuperar();
        $model->actualizarToken($idUser, $token);

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $urlRecovery = $scheme . '://' . $host . rtrim(BASE_URL, '/') . '/auth/confirmUser/' . urlencode($correo) . '/' . $token;

        $ok = enviar_correo_recuperar_clave($nombre, $correo, $urlRecovery);

        if ($ok) {
            try {
                $model->registrarRecuperacion($idUser, $nombre, $correo);
            } catch (\Throwable $e) {
                // El correo ya se envió; el registro es solo auditoría
            }
            // En el flujo público el mensaje es el mismo que cuando la cuenta no
            // existe: si aquí dijera "enviado" y allá otra cosa, la diferencia entre
            // ambas respuestas seguiría delatando qué correos están registrados.
            $this->json(['ok' => true, 'msg' => $esGestor ? 'Correo enviado correctamente' : self::MSG_RECUPERACION_GENERICO]);
        } else {
            $err = $GLOBALS['LAST_EMAIL_ERROR'] ?? 'Error al enviar el correo.';
            $this->logEmailError('recuperar_password', $err);
            // El fallo de envío tampoco se muestra en el flujo público: solo puede
            // ocurrir con cuentas que existen, así que sería otra manera de averiguar
            // cuáles están registradas. Queda en storage/logs/email_errors.log.
            $this->json($esGestor
                ? ['ok' => false, 'error' => $err]
                : ['ok' => true, 'msg' => self::MSG_RECUPERACION_GENERICO]);
        }
    }

    /**
     * Si config show_login_errors es true, muestra notices/warnings en pantalla (solo depuración).
     * Desactivar en producción cuando termine.
     */
    private function applyLoginDebugMode(): void
    {
        if (empty($this->config['show_login_errors'])) {
            return;
        }
        ini_set('display_errors', '1');
        ini_set('display_startup_errors', '1');
        error_reporting(E_ALL);
    }

    private function logEmailError(string $contexto, string $mensaje): void
    {
        $dir = MVC_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/email_errors.log', date('Y-m-d H:i:s') . " [{$contexto}] {$mensaje}\n", FILE_APPEND);
    }
}
