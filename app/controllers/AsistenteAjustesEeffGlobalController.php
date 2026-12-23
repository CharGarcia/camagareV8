<?php
/**
 * Asistente de ajustes (EEFF) — configuración de CaMaGaRe (/config/asistente-ajustes-eeff).
 * EXCLUSIVO de nivel 3: encendido para todas las empresas, modelo, créditos y límites, y consumo.
 * Lo despacha ConfigController::asistenteAjustesEeff() por ?action=. Diseño: docs/diseno/asistente-ajustes-eeff.md.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Rules\modulos\AjustesEeffRules;
use App\Services\AjustesEeffGlobalService;

class AsistenteAjustesEeffGlobalController extends Controller
{
    private AjustesEeffGlobalService $svc;

    public function __construct()
    {
        parent::__construct();
        $this->svc = AjustesEeffGlobalService::crear();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel3();
        $disponible = $this->svc->disponible();
        $dias = (int) ($_GET['dias'] ?? 30);
        $dias = in_array($dias, [7, 30, 90, 365], true) ? $dias : 30;
        $this->viewWithLayout('layouts.main', 'config.asistente_ajustes_eeff', [
            'titulo'     => 'Asistente de ajustes (EEFF)',
            'disponible' => $disponible,
            'config'     => $disponible ? $this->svc->config() : [],
            'consumo'    => $disponible ? $this->svc->consumo($dias) : [],
            'dias'       => $dias,
            'modelos'    => AjustesEeffRules::MODELOS_GLOBAL,
        ]);
    }

    public function guardarAjax(): void
    {
        $this->requireAuth();
        $this->requireNivel3();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        if (!$this->svc->disponible()) {
            $this->json(['ok' => false, 'mensaje' => 'Falta aplicar el SQL database/2026-12-19_asistente_ajustes_eeff_fase5.sql.']);
        }
        try {
            $this->svc->guardar($_POST, (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => 'Configuración guardada. Rige desde la próxima pregunta.']);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'asistente_ajustes_eeff:guardar']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar. Intente de nuevo.']);
        }
    }

    private function requireNivel3(): void
    {
        if ((int) ($_SESSION['nivel'] ?? 0) >= 3) {
            return;
        }
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Solo el superadministrador administra el asistente.'], 403);
        }
        header('Location: ' . BASE_URL . '/config');
        exit;
    }
}
