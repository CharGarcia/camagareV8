<?php
/**
 * Controlador Perfil - Editar datos del usuario actual
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\Usuario;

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

        $this->viewWithLayout('layouts.main', 'perfil.index', [
            'titulo' => 'Mi perfil',
            'usuario' => $usuario,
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
            $model->actualizarPerfil($idUsuario, $nombre, $cedula, $mail);
            $_SESSION['perfil_exito'] = 'Datos actualizados correctamente.';
            $_SESSION['nombre'] = $nombre;
        } catch (\InvalidArgumentException $e) {
            $_SESSION['perfil_error'] = $e->getMessage();
        } catch (\Throwable $e) {
            $_SESSION['perfil_error'] = 'Error al actualizar: ' . $e->getMessage();
        }

        $this->redirect(BASE_URL . '/perfil');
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
