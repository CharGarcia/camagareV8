<?php
declare(strict_types=1);

namespace App\middleware;

use App\Helpers\RedTarea;
use App\Services\ErrorLogService;
use App\Services\modulos\RedModoTareaService;

/**
 * Red Contable — guardia del MODO TAREA (diseño §6.2).
 *
 * Mientras la sesión tiene una tarea activa (App\Helpers\RedTarea), Application::run() lo
 * llama en cada petición web con sesión, ANTES de AuthMiddleware:
 *
 *   1. Cada MODO_TAREA_REVALIDAR_SEG vuelve a comprobar que la tarea siga valiendo (estado,
 *      acceso, empresa y Red activas, miembro activo). Si ya no, sale del modo tarea con
 *      aviso y lo manda a su panel: nunca cierra la sesión del miembro por algo del cliente.
 *   2. Lista blanca: solo pasan los controladores comunes (panel, Auth, preferencias) y las
 *      acciones del módulo de la tarea. Lo demás responde 403 (AJAX) o vuelve al módulo.
 *
 * Los permisos dentro del módulo los resuelve Permisos::porRutaEnEmpresa() con
 * RedTarea::permisosRuta(): la lista blanca no reemplaza a los permisos, se suma.
 */
final class RedTareaGuard
{
    public static function handle(string $controlador, string $accion): void
    {
        if (!RedTarea::activa()) {
            return;
        }
        $base = rtrim(defined('BASE_URL') ? BASE_URL : '', '/');

        if (RedTarea::debeRevalidar()) {
            $d = RedTarea::datos();
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            try {
                $svc = RedModoTareaService::crear();
                if (!$svc->sigueVigente($idUsuario, (int) $d['id'])) {
                    $svc->registrarSalida($idUsuario, $d, 'vencida');
                    RedTarea::terminar();
                    $_SESSION['red_aviso'] = ['tipo' => 'warning', 'msg' => 'La tarea #' . (int) $d['id'] . ' ya no está disponible (se cerró, venció tu acceso o la empresa pausó la Red). Saliste del modo tarea.'];
                    self::responder($base . '/red-contadores', 'La tarea ya no está disponible. Vuelve a tu panel de la Red Contable.');
                }
                RedTarea::marcarValidada();
            } catch (\Throwable $e) {
                // Error de BD: se deja pasar y se vuelve a intentar en la próxima petición
                // (no se marca como validada). La lista blanca de abajo sigue aplicando.
                ErrorLogService::registrar($e, ['ruta' => self::class, 'accion' => 'revalidar']);
            }
        }

        if (RedTarea::permitePeticion($controlador, $accion)) {
            return;
        }
        self::responder(RedTarea::urlInicio(), 'Durante una tarea de la Red Contable solo puedes usar el módulo de esa tarea.');
    }

    private static function responder(string $url, string $mensaje): never
    {
        $ajax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || !in_array(strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate')), ['navigate', ''], true);
        if ($ajax) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'success' => false, 'error' => $mensaje, 'mensaje' => $mensaje], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . $url);
        exit;
    }
}
