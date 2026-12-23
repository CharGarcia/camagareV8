<?php
/**
 * Asistente por WhatsApp — configuración de CaMaGaRe (/config/asistente-whatsapp).
 * EXCLUSIVO de nivel 3: número central, IA del modo compartido, planes, modo/plan
 * de cada empresa y créditos extra. Diseño: docs/diseno/asistente-whatsapp.md §11.
 * Lo despacha ConfigController::asistenteWhatsapp() por ?action=.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Rules\modulos\AsistenteWhatsappRules;
use App\Services\modulos\AsistenteConfigService;

class AsistenteWhatsappGlobalController extends Controller
{
    private AsistenteConfigService $svc;

    public function __construct()
    {
        parent::__construct();
        $this->svc = AsistenteConfigService::crear();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel(3);

        $disponible = $this->svc->disponible();
        $this->viewWithLayout('layouts.main', 'config.asistente_whatsapp', [
            'titulo'     => 'Asistente WhatsApp (CaMaGaRe)',
            'disponible' => $disponible,
            'global'     => $disponible ? $this->svc->configGlobalVista() : [],
            'planes'     => $disponible ? $this->svc->planes() : [],
            'consumo'    => $disponible ? $this->svc->consumoGlobal() : [],
            'solicitudes' => $disponible ? $this->svc->solicitudesPendientes() : [],
            'modelos'    => AsistenteWhatsappRules::MODELOS,
            'webhookUrl' => rtrim(BASE_URL, '/') . '/whatsapp-webhook',
        ]);
    }

    public function guardarConfigAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->guardarConfigGlobal($_POST, $u), 'Configuración guardada.');
    }

    public function guardarPlanAjax(): void
    {
        $id = (int) ($_POST['id'] ?? 0) ?: null;
        $this->accion(fn(int $u) => $this->svc->guardarPlan($id, $_POST, $u), 'Plan guardado.');
    }

    public function eliminarPlanAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->eliminarPlan((int) ($_POST['id'] ?? 0), $u), 'Plan eliminado.');
    }

    public function empresasAjax(): void
    {
        $this->requireAuth();
        $this->requireNivel(3);
        try {
            $r = $this->svc->empresas(mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100), (int) ($_GET['pagina'] ?? 1), (int) ($_GET['por_pagina'] ?? 25));
            $this->json(['ok' => true, 'empresas' => $r['filas'], 'total' => $r['total'], 'pagina' => $r['pagina'],
                'paginas' => $r['paginas'], 'por_pagina' => $r['por_pagina']]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'asistente_whatsapp:empresas']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar la lista de empresas.']);
        }
    }

    public function asignarEmpresaAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->asignarEmpresa(
            (int) ($_POST['id_empresa'] ?? 0),
            (string) ($_POST['modo'] ?? ''),
            (int) ($_POST['id_plan'] ?? 0) ?: null,
            $u
        ), 'Empresa actualizada.');
    }

    public function agregarCreditosAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->agregarCreditos(
            (int) ($_POST['id_empresa'] ?? 0),
            (string) ($_POST['tipo'] ?? 'paquete'),
            $_POST['creditos'] ?? null,
            (string) ($_POST['nota'] ?? ''),
            $u
        ), 'Créditos agregados.');
    }

    /** Fase 4: paquetes que pueden solicitar las empresas y atención de solicitudes. */
    public function guardarPaquetesAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->guardarPaquetes((string) ($_POST['paquetes'] ?? ''), $u), 'Paquetes guardados.');
    }

    public function acreditarSolicitudAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->acreditarSolicitud((int) ($_POST['id'] ?? 0), (string) ($_POST['nota'] ?? ''), $u),
            'Créditos acreditados.');
    }

    public function rechazarSolicitudAjax(): void
    {
        $this->accion(fn(int $u) => $this->svc->rechazarSolicitud((int) ($_POST['id'] ?? 0), (string) ($_POST['motivo'] ?? ''), $u),
            'Solicitud rechazada.');
    }

    private function accion(callable $fn, string $ok): void
    {
        $this->requireAuth();
        $this->requireNivel(3);
        if (!$this->svc->disponible()) {
            $this->json(['ok' => false, 'mensaje' => 'Falta aplicar el SQL del asistente (database/2026-12-16_asistente_whatsapp_fase1.sql).']);
        }
        try {
            $fn((int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => $ok]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'asistente_whatsapp:global']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar. Intente de nuevo.']);
        }
    }

    private function requireNivel(int $min): void
    {
        if ((int) ($_SESSION['nivel'] ?? 0) >= $min) {
            return;
        }
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || $_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'No tiene permisos.'], 403);
        }
        $_SESSION['config_msg'] = ['danger', 'No tiene permisos para configurar el asistente de WhatsApp.'];
        header('Location: ' . BASE_URL . '/config');
        exit;
    }
}
