<?php
/**
 * Controlador Perfil - Editar datos del usuario actual
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\Usuario;
use App\Services\DatosUsuarioService;
use App\Services\ErrorLogService;

class PerfilController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $idUsuario = (int) $_SESSION['id_usuario'];

        $model = new Usuario();
        $usuario = $model->getPerfil($idUsuario);
        if (!$usuario) {
            $this->redirect(BASE_URL . '/home/index');
        }

        $datos = DatosUsuarioService::crear();

        $this->viewWithLayout('layouts.main', 'perfil.index', [
            'titulo' => 'Mi perfil',
            'usuario' => $usuario,
            'datos' => $datos->disponible() ? $datos->get($idUsuario) : null,
            'error' => $_SESSION['perfil_error'] ?? null,
            'exito' => $_SESSION['perfil_exito'] ?? null,
            'whatsapp' => $this->datosWhatsapp($idUsuario),
        ]);
        unset($_SESSION['perfil_error'], $_SESSION['perfil_exito']);
    }

    public function guardar(): void
    {
        $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . '/perfil');
        }

        $idUsuario = (int) $_SESSION['id_usuario'];
        $nombre = trim($_POST['nombre'] ?? '');
        $cedula = trim($_POST['cedula'] ?? '');
        $mail = trim($_POST['mail'] ?? '');

        $model = new Usuario();
        try {
            $datos = DatosUsuarioService::crear();
            if ($datos->disponible()) {
                $datos->guardar($idUsuario, $_POST, $cedula);
            } else {   // base sin 2027-01-01_usuarios_actualizar_datos.sql
                $model->actualizarPerfil($idUsuario, $nombre, $cedula, $mail);
                $_SESSION['nombre'] = $nombre;
            }
            $_SESSION['perfil_exito'] = 'Datos actualizados correctamente.';
        } catch (\InvalidArgumentException $e) {
            $_SESSION['perfil_error'] = $e->getMessage();
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['accion' => 'perfil:guardar']);
            $_SESSION['perfil_error'] = 'No se pudieron guardar los datos. Intente nuevamente.';
        }

        $this->redirect(BASE_URL . '/perfil');
    }

    // ── Ventana «Actualice sus datos» (partials/datos_usuario_modal.php) ──

    /** POST /perfil/datos-guardar */
    public function datosGuardar(): void
    {
        $this->accionDatos(static fn (DatosUsuarioService $s, int $id) => $s->guardar($id, $_POST), 'Datos actualizados.');
    }

    /** POST /perfil/datos-posponer → «Más tarde»: no se vuelve a pedir en esta sesión. */
    public function datosPosponer(): void
    {
        $this->accionDatos(static fn (DatosUsuarioService $s, int $id) => $s->posponer($id), '');
    }

    private function accionDatos(callable $fn, string $mensaje): void
    {
        $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        try {
            $fn(DatosUsuarioService::crear(), (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => $mensaje]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['accion' => 'perfil:datos']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron guardar los datos. Intente nuevamente.']);
        }
    }

    // ── Asistente por WhatsApp: vincular el celular (docs/diseno/asistente-whatsapp.md §5) ──

    /** null si el asistente no está instalado o el usuario no lo tiene en ninguna empresa (y no vinculó). */
    private function datosWhatsapp(int $idUsuario): ?array
    {
        try {
            $svc = \App\Services\modulos\AsistenteConfigService::crear();
            if (!$svc->disponible()) {
                return null;
            }
            $d = $svc->datosPerfil($idUsuario);
            return ($d['telefono'] !== '' || $d['empresas_central'] || $d['empresas_propio'] || $d['empresas_pendientes']) ? $d : null;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'perfil:whatsapp']);
            return null;
        }
    }

    /** POST /perfil/whatsapp-codigo → código de 6 dígitos para enviar por WhatsApp. */
    public function whatsappCodigo(): void
    {
        $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        try {
            $r = \App\Services\modulos\AsistenteConfigService::crear()->generarCodigo((int) $_SESSION['id_usuario']);
            $this->json(['ok' => true] + $r);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'perfil:whatsapp_codigo']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo generar el código.']);
        }
    }

    /** POST /perfil/whatsapp-desvincular */
    public function whatsappDesvincular(): void
    {
        $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        try {
            \App\Services\modulos\AsistenteConfigService::crear()->desvincular((int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => 'Celular desvinculado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'perfil:whatsapp_desvincular']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo desvincular.']);
        }
    }
}
