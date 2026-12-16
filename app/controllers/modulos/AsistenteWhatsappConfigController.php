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
