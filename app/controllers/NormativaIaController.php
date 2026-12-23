<?php
/**
 * Normativa para la IA (/config/normativa-ia): biblioteca GLOBAL de normas que cita el Asistente IA
 * de Estados Financieros. EXCLUSIVO de nivel 3. Lo despacha ConfigController::normativaIa() por ?action=.
 * Diseño: docs/diseno/asistente-ajustes-eeff.md §6 y §11.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\Rules\NormativaIaRules;
use App\Services\NormativaIaService;

class NormativaIaController extends Controller
{
    private NormativaIaService $svc;

    public function __construct()
    {
        parent::__construct();
        $this->svc = NormativaIaService::crear();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel3();
        $disponible = $this->svc->disponible();
        $this->viewWithLayout('layouts.main', 'config.normativa_ia', [
            'titulo'     => 'Normativa para la IA',
            'disponible' => $disponible,
            'documentos' => $disponible ? $this->svc->listar() : [],
            'marcos'     => NormativaIaRules::MARCOS,
        ]);
    }

    public function guardarAjax(): void
    {
        $this->accion(function (int $u): array {
            $r = $this->svc->guardar($_POST, $_FILES['archivo'] ?? null, $u);
            return ['mensaje' => 'Documento cargado: ' . $r['fragmentos'] . ' fragmentos' . ($r['paginas'] ? ' de ' . $r['paginas'] . ' páginas' : '') . '.'];
        });
    }

    public function bajaAjax(): void
    {
        $this->accion(function (int $u): array {
            $this->svc->darDeBaja((int) ($_POST['id'] ?? 0), $u);
            return ['mensaje' => 'El documento quedó de baja: la IA ya no lo cita.'];
        });
    }

    public function reactivarAjax(): void
    {
        $this->accion(function (int $u): array {
            $this->svc->reactivar((int) ($_POST['id'] ?? 0), $u);
            return ['mensaje' => 'Documento reactivado.'];
        });
    }

    public function eliminarAjax(): void
    {
        $this->accion(function (int $u): array {
            $this->svc->eliminar((int) ($_POST['id'] ?? 0), $u);
            return ['mensaje' => 'Documento eliminado.'];
        });
    }

    /** Vista previa: primeros fragmentos con su referencia detectada. */
    public function fragmentosAjax(): void
    {
        $this->accion(fn (int $u): array => ['fragmentos' => $this->svc->fragmentos((int) ($_GET['id'] ?? 0))], false);
    }

    /** Probar la búsqueda tal como la hará la IA (a una fecha y un marco). */
    public function probarAjax(): void
    {
        $this->accion(function (int $u): array {
            $fecha = (string) ($_GET['fecha'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                $fecha = date('Y-m-d');
            }
            $marco = (string) ($_GET['marco'] ?? '');
            return ['resultados' => $this->svc->buscar((string) ($_GET['q'] ?? ''), $fecha, $marco !== '' ? $marco : null)];
        }, false);
    }

    private function accion(callable $fn, bool $soloPost = true): void
    {
        $this->requireAuth();
        $this->requireNivel3();
        if ($soloPost && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        if (!$this->svc->disponible()) {
            $this->json(['ok' => false, 'mensaje' => 'Falta aplicar el SQL database/2026-12-19_asistente_ajustes_eeff_fase3.sql.']);
        }
        try {
            $this->json(['ok' => true] + $fn((int) $_SESSION['id_usuario']));
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['accion' => 'normativa_ia']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo completar la acción. Intente de nuevo.']);
        }
    }

    private function requireNivel3(): void
    {
        if ((int) ($_SESSION['nivel'] ?? 0) >= 3) {
            return;
        }
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest' || ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Solo el superadministrador administra la normativa.'], 403);
        }
        header('Location: ' . BASE_URL . '/config');
        exit;
    }
}
