<?php
/**
 * Asistente IA de Estados Financieros — configuración de CaMaGaRe (/config/asistente-ajustes-eeff).
 * EXCLUSIVO de nivel 3: encendido para todas las empresas, modelo, créditos y límites, y consumo.
 * Lo despacha ConfigController::asistenteAjustesEeff() por ?action=. Diseño: docs/diseno/asistente-ajustes-eeff.md.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Rules\modulos\AjustesEeffRules;
use App\Services\AjustesEeffGlobalService;
use App\Services\modulos\AjustesEeffIaEmpresaService;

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
        $ia = AjustesEeffIaEmpresaService::crear();
        $porEmpresa = $disponible && $ia->disponible();
        $dias = (int) ($_GET['dias'] ?? 30);
        $dias = in_array($dias, [7, 30, 90, 365], true) ? $dias : 30;
        $this->viewWithLayout('layouts.main', 'config.asistente_ajustes_eeff', [
            'titulo'     => 'Asistente IA de Estados Financieros',
            'disponible' => $disponible,
            'config'     => $disponible ? $this->svc->config() : [],
            'consumo'    => $disponible ? $this->svc->consumo($dias) : [],
            'dias'       => $dias,
            'modelos'    => AjustesEeffRules::MODELOS_GLOBAL,
            'porEmpresa' => $porEmpresa,
            'planes'     => $porEmpresa ? $ia->planesActivos() : [],
            'costoMes'   => $porEmpresa ? $ia->costoMes() : 0.0,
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

    public function empresasAjax(): void
    {
        $this->accionEmpresas(fn (AjustesEeffIaEmpresaService $s) => $s->empresas(
            trim((string) ($_GET['q'] ?? '')), (int) ($_GET['pagina'] ?? 1), (int) ($_GET['por_pagina'] ?? 25)
        ), 'empresas', false);
    }

    public function asignarEmpresaAjax(): void
    {
        $this->accionEmpresas(function (AjustesEeffIaEmpresaService $s): array {
            $s->asignar((int) ($_POST['id_empresa'] ?? 0), (string) ($_POST['ia_origen'] ?? ''),
                (int) ($_POST['id_plan'] ?? 0) ?: null, (int) $_SESSION['id_usuario']);
            return ['mensaje' => 'Asignación guardada. Rige desde la próxima pregunta.'];
        }, 'asignar_empresa');
    }

    public function agregarCreditosAjax(): void
    {
        $this->accionEmpresas(function (AjustesEeffIaEmpresaService $s): array {
            $s->agregarCreditos((int) ($_POST['id_empresa'] ?? 0), (string) ($_POST['tipo'] ?? ''),
                $_POST['creditos'] ?? '', (string) ($_POST['nota'] ?? ''), (int) $_SESSION['id_usuario']);
            return ['mensaje' => 'Créditos agregados.'];
        }, 'agregar_creditos');
    }

    /** Acción AJAX de la sección Empresas: nivel 3, método, SQL aplicado y errores en un solo lugar. */
    private function accionEmpresas(callable $fn, string $accion, bool $post = true): void
    {
        $this->requireAuth();
        $this->requireNivel3();
        if ($post && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        try {
            $s = AjustesEeffIaEmpresaService::crear();
            if (!$s->disponible()) {
                throw new \InvalidArgumentException('Falta aplicar el SQL database/2026-12-23_asistente_ajustes_eeff_ia_empresas.sql.');
            }
            $r = ['ok' => true] + $fn($s);
        } catch (\InvalidArgumentException $e) {
            $r = ['ok' => false, 'mensaje' => $e->getMessage()];
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'asistente_ajustes_eeff:' . $accion]);
            $r = ['ok' => false, 'mensaje' => 'No se pudo completar. Intente de nuevo.'];
        }
        $this->json($r);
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
