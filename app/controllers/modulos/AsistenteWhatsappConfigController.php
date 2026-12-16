<?php
/**
 * Asistente por WhatsApp — configuración de la empresa (Configuración → Asistente WhatsApp).
 * Pestañas: General · Usuarios · Consumo. Diseño: docs/diseno/asistente-whatsapp.md §11.
 * Sin lógica de negocio: todo pasa por AsistenteConfigService.
 */

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\AsistenteConfigService;

class AsistenteWhatsappConfigController extends BaseModuloController
{
    private AsistenteConfigService $svc;

    public function __construct()
    {
        parent::__construct();
        $this->svc = AsistenteConfigService::crear();
    }

    protected function getRutaModulo(): string
    {
        return 'modulos/asistente-whatsapp-config';
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $disponible = $this->svc->disponible();

        $this->viewWithLayout('layouts.main', 'modulos.asistente_whatsapp_config.index', [
            'titulo'     => 'Asistente WhatsApp',
            'permisos'   => $this->getPermisos(),
            'disponible' => $disponible,
            'datos'      => $disponible ? $this->svc->datosEmpresa($idEmpresa) : [],
        ]);
    }

    public function guardarAjax(): void
    {
        $this->requireActualizar();
        $this->ejecutar(fn(int $e, int $u) => $this->svc->guardarConfigEmpresa($e, $_POST, $u), 'Configuración guardada.');
    }

    public function usuarioAjax(): void
    {
        $this->requireActualizar();
        $this->ejecutar(fn(int $e, int $u) => $this->svc->habilitarUsuario(
            $e,
            (int) ($_POST['id_usuario'] ?? 0),
            filter_var($_POST['habilitado'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $u
        ), 'Listo.');
    }

    /** Fase 4: pedir a CaMaGaRe un paquete de créditos (modo compartido). Solo administradores (niveles 2 y 3). */
    public function solicitarPaqueteAjax(): void
    {
        $this->requireActualizar();
        $this->soloAdministrador();
        $this->ejecutar(fn(int $e, int $u) => $this->svc->solicitarPaquete($e, $_POST['creditos'] ?? 0, (string) ($_POST['nota'] ?? ''), $u),
            'Solicitud enviada a CaMaGaRe. Los créditos se suman cuando la acrediten.');
    }

    public function cancelarSolicitudAjax(): void
    {
        $this->requireActualizar();
        $this->soloAdministrador();
        $this->ejecutar(fn(int $e, int $u) => $this->svc->cancelarSolicitud($e, (int) ($_POST['id'] ?? 0), $u), 'Solicitud cancelada.');
    }

    private function soloAdministrador(): void
    {
        if ((int) ($_SESSION['nivel'] ?? 0) < 2) {
            $this->json(['ok' => false, 'mensaje' => 'Solo un administrador de la empresa puede solicitar paquetes.'], 403);
        }
    }

    /**
     * Pestaña Probar: conversa con el asistente como el usuario en sesión, sin WhatsApp.
     * Usa la IA real (consume créditos); el historial de la prueba lo manda el navegador.
     */
    public function probarAjax(): void
    {
        $this->requireLeer();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        if (!$this->svc->disponible()) {
            $this->json(['ok' => false, 'mensaje' => 'El asistente aún no está instalado en el sistema.']);
        }
        session_write_close();   // la IA puede tardar: no retener la sesión
        $historial = json_decode((string) ($_POST['historial'] ?? '[]'), true);
        try {
            $r = \App\Services\modulos\AsistenteWhatsappService::crear()->probar(
                ['id' => (int) $_SESSION['id_usuario'], 'nivel' => (int) ($_SESSION['nivel'] ?? 1), 'nombre' => (string) ($_SESSION['nombre'] ?? '')],
                (int) $_SESSION['id_empresa'],
                (string) ($_POST['texto'] ?? ''),
                is_array($historial) ? $historial : []
            );
            $this->json(['ok' => true] + $r);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => $this->getRutaModulo(), 'accion' => 'probar']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo procesar la prueba. Intente de nuevo.']);
        }
    }

    private function ejecutar(callable $fn, string $ok): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        if (!$this->svc->disponible()) {
            $this->json(['ok' => false, 'mensaje' => 'El asistente aún no está instalado en el sistema.']);
        }
        try {
            $fn((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => $ok]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => $this->getRutaModulo(), 'accion' => 'guardar']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar. Intente de nuevo.']);
        }
    }
}
