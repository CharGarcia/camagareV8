<?php
/**
 * Controlador AsignarEmpresas - Asignar empresas a usuarios
 * Super admin: asigna a admins y usuarios. Cualquier empresa.
 * Admin: asigna solo a usuarios finales. Solo empresas que tiene asignadas.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\EmpresaAsignada;

class AsignarEmpresasController extends Controller
{
    private EmpresaAsignada $model;
    private const BASE_PATH = '/config/asignar-empresas';
    private const PER_PAGE = 10;

    public function __construct()
    {
        parent::__construct();
        $this->model = new EmpresaAsignada();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $buscar = trim($_POST['b'] ?? $_GET['b'] ?? '');
        $page = max(1, (int) ($_POST['page'] ?? $_GET['page'] ?? 1));

        $data = $this->model->getUsuariosAsignables($idActual, $nivel, $buscar, $page, self::PER_PAGE);
        $totalPages = (int) ceil($data['total'] / self::PER_PAGE);

        $limiteUsuarios = null;
        $idEmpresaActual = (int) ($_SESSION['id_empresa'] ?? 0);
        if ($idEmpresaActual > 0) {
            $limiteUsuarios = $this->model->getLimiteUsuariosEmpresa($idEmpresaActual);
        }

        $this->viewWithLayout('layouts.main', 'asignarEmpresas.index', [
            'titulo' => 'Asignar empresas a usuarios',
            'rows' => $data['rows'],
            'total' => $data['total'],
            'page' => $page,
            'totalPages' => $totalPages,
            'buscar' => $buscar,
            'nivel' => $nivel,
            'limiteUsuarios' => $limiteUsuarios,
        ]);
    }

    /**
     * AJAX: listado de usuarios asignables (tabla + paginación), para búsqueda en tiempo real
     * sin recargar la página. Mismo patrón que ConfigController::asientosTipoListAjax.
     */
    public function searchAjax(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);
        header('Content-Type: application/json');

        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $buscar = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));

        $data = $this->model->getUsuariosAsignables($idActual, $nivel, $buscar, $page, self::PER_PAGE);
        $rows = $data['rows'];
        $total = $data['total'];
        $totalPages = (int) ceil($total / self::PER_PAGE);

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="4" class="text-center py-5 text-muted"><i class="bi bi-people fs-3 d-block mb-2"></i>No hay usuarios para asignar.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $tipo = (int) ($r['nivel'] ?? 1) >= 2 ? 'Administrador' : 'Usuario';
                echo '<tr class="row-usuario" role="button" tabindex="0" style="cursor:pointer"'
                    . ' data-id="' . (int) ($r['id_usuario'] ?? 0) . '"'
                    . ' data-nombre="' . htmlspecialchars($r['nombre'] ?? '') . '">'
                    . '<td>' . htmlspecialchars($r['nombre'] ?? '') . '</td>'
                    . '<td>' . htmlspecialchars($r['cedula'] ?? '') . '</td>'
                    . '<td><span class="badge bg-' . ($tipo === 'Administrador' ? 'info' : 'secondary') . '">' . $tipo . '</span></td>'
                    . '<td><span class="badge bg-light text-dark">' . (int) ($r['total_empresas'] ?? 0) . '</span></td>'
                    . '</tr>';
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        if ($totalPages > 1) {
            echo '<ul class="pagination pagination-sm mb-0 justify-content-center">';
            for ($i = 1; $i <= $totalPages; $i++) {
                $active = $i === $page ? ' active' : '';
                echo '<li class="page-item' . $active . '"><button type="button" class="page-link" onclick="ASIGEMP_cambiarPagina(' . $i . ')">' . $i . '</button></li>';
            }
            echo '</ul>';
        }
        $paginationHtml = ob_get_clean();

        echo json_encode([
            'ok' => true,
            'rows' => $rowsHtml,
            'pagination' => $paginationHtml,
            'total' => $total,
        ]);
        exit;
    }

    /**
     * AJAX: empresas asignadas a un usuario (retorna JSON)
     */
    public function empresasUsuarioJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idUsuario = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        if ($idUsuario <= 0) {
            $this->json(['error' => 'ID inválido'], 400);
        }

        $idActual = (int) $_SESSION['id_usuario'];
        $nivel = (int) $_SESSION['nivel'];
        $empresas = $this->model->getEmpresasDeUsuario($idUsuario, $idActual, $nivel);
        $bloqueado = $this->bloqueaQuitarEmpresa($idActual, $nivel, $idUsuario);

        $html = '';
        foreach ($empresas as $e) {
            $puedeQuitar = !empty($e['puede_quitar']);
            $html .= '<tr>';
            $html .= '<td>' . htmlspecialchars($e['nombre_comercial'] ?? '') . '</td>';
            $html .= '<td><code>' . htmlspecialchars($e['ruc'] ?? '') . '</code></td>';
            $html .= '<td class="text-end">';
            if ($bloqueado) {
                $html .= '<span class="text-muted small" title="Solo un superadministrador puede quitarle empresas a un administrador."><i class="bi bi-lock-fill"></i> Solo superadministrador</span>';
            } elseif ($puedeQuitar) {
                $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-quitar-empresa cmg-btn-table" data-id="' . (int)($e['id_registro'] ?? 0) . '" title="Quitar"><i class="bi bi-trash"></i></button>';
            } else {
                $html .= '<span class="text-muted small">Asignada por otro</span>';
            }
            $html .= '</td></tr>';
        }

        $this->json(['html' => $html, 'total' => count($empresas)]);
    }

    /**
     * AJAX: empresas disponibles para asignar (retorna JSON)
     */
    public function empresasDisponiblesJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idUsuario = (int) ($_GET['id_usuario'] ?? 0);
        $buscar = trim($_GET['q'] ?? '');
        $idActual = (int) $_SESSION['id_usuario'];
        $nivel = (int) $_SESSION['nivel'];

        if ($idUsuario <= 0) {
            $this->json(['empresas' => []]);
            return;
        }

        $empresas = $this->model->getEmpresasDisponiblesParaAsignar($idActual, $nivel, $idUsuario, $buscar);
        $this->json(['empresas' => $empresas]);
    }

    public function asignar(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $idEmpresa = (int) ($_POST['id_empresa'] ?? 0);
        $idUsuario = (int) ($_POST['id_usuario'] ?? 0);
        $idActual = (int) $_SESSION['id_usuario'];
        $nivel = (int) $_SESSION['nivel'];

        $redirectTo = trim($_POST['redirect'] ?? '');
        $targetUrl = in_array($redirectTo, ['usuarios-sistema', 'asignar-empresas', 'empresas-sistema'], true)
            ? BASE_URL . '/config/' . $redirectTo
            : BASE_URL . self::BASE_PATH;
        $msgKey = match ($redirectTo) {
            'usuarios-sistema' => 'usuarios_msg',
            'empresas-sistema' => 'empresas_msg',
            default => 'asignar_msg',
        };

        if ($idEmpresa <= 0 || $idUsuario <= 0) {
            $_SESSION[$msgKey] = ['danger', 'Datos incompletos.'];
            $this->redirect($targetUrl);
        }

        if (!$this->puedeAsignar($idActual, $nivel, $idUsuario, $idEmpresa)) {
            $_SESSION[$msgKey] = ['danger', 'No tiene permiso para asignar esa empresa.'];
            $this->redirect($targetUrl);
        }

        try {
            if ($this->model->asignar($idEmpresa, $idUsuario, $idActual)) {
                $_SESSION[$msgKey] = ['success', 'Empresa asignada correctamente.'];
            } else {
                $_SESSION[$msgKey] = ['danger', 'La empresa ya estaba asignada.'];
            }
        } catch (\Throwable $e) {
            $_SESSION[$msgKey] = ['danger', 'Error: ' . $e->getMessage()];
        }
        $this->redirect($targetUrl);
    }

    public function quitar(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idRegistro = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        $idActual = (int) $_SESSION['id_usuario'];
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $redirectTo = trim($_GET['redirect'] ?? $_POST['redirect'] ?? '');
        $targetUrl = in_array($redirectTo, ['usuarios-sistema', 'asignar-empresas', 'empresas-sistema'], true)
            ? BASE_URL . '/config/' . $redirectTo
            : BASE_URL . self::BASE_PATH;
        $msgKey = match ($redirectTo) {
            'usuarios-sistema' => 'usuarios_msg',
            'empresas-sistema' => 'empresas_msg',
            default => 'asignar_msg',
        };

        if ($idRegistro <= 0) {
            $_SESSION[$msgKey] = ['danger', 'ID inválido.'];
            $this->redirect($targetUrl);
        }

        // Propietario: sus empresas (y las de otros superadministradores) solo las quita el Propietario.
        $idUsuarioDestino = $this->model->getIdUsuarioDeAsignacion($idRegistro);
        if ($idUsuarioDestino > 0) {
            $motivo = (new \App\Rules\UsuarioPropietarioRules(new \App\models\Usuario()))
                ->motivoNoGestionable($idActual, $idUsuarioDestino);
            if ($motivo !== null) {
                try {
                    (new \App\Services\LogSistemaService())->registrar(
                        $idActual,
                        null,
                        'BLOQUEO_PROPIETARIO',
                        'usuarios',
                        $idUsuarioDestino,
                        null,
                        ['accion' => 'quitar_empresa', 'id_empresa_asignada' => $idRegistro, 'motivo' => $motivo]
                    );
                } catch (\Throwable $e) {
                    // La auditoría no debe impedir el rechazo.
                }
                $_SESSION[$msgKey] = ['danger', $motivo];
                $this->redirect($targetUrl);
            }
            if ($this->bloqueaQuitarEmpresa($idActual, $nivel, $idUsuarioDestino)) {
                $_SESSION[$msgKey] = ['danger', 'Solo un superadministrador puede quitarle empresas a un administrador.'];
                $this->redirect($targetUrl);
            }
        }

        try {
            if ($this->model->quitar($idRegistro, $idActual, $nivel)) {
                $_SESSION[$msgKey] = ['success', 'Empresa quitada correctamente.'];
            } else {
                $_SESSION[$msgKey] = ['danger', 'No puede quitar esa asignación.'];
            }
        } catch (\Throwable $e) {
            $_SESSION[$msgKey] = ['danger', 'Error: ' . $e->getMessage()];
        }
        $this->redirect($targetUrl);
    }

    /** Quitar la empresa borra los permisos: a otro administrador solo se la quita el superadministrador. */
    private function bloqueaQuitarEmpresa(int $idActual, int $nivel, int $idUsuarioDestino): bool
    {
        // getDatosGestion() también encuentra a los inactivos (getUsuarioPorId() no).
        $destino = (new \App\models\Usuario())->getDatosGestion($idUsuarioDestino);
        return (new \App\Rules\PermisosModulosRules())
            ->bloqueaQuitarEmpresa($idActual, $nivel, $idUsuarioDestino, (int) ($destino['nivel'] ?? 0));
    }

    private function puedeAsignar(int $idActual, int $nivel, int $idUsuarioDestino, int $idEmpresa): bool
    {
        if ($nivel >= 3) return true;

        $empresas = $this->model->getEmpresasDisponiblesParaAsignar($idActual, $nivel, $idUsuarioDestino, '');
        foreach ($empresas as $e) {
            if ((int) ($e['id_empresa'] ?? 0) === $idEmpresa) return true;
        }
        return false;
    }

    private function requireNivel(int $min): void
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 0);
        if ($nivel < $min) {
            $_SESSION['asignar_msg'] = ['danger', 'No tiene permisos.'];
            header('Location: ' . BASE_URL . '/config');
            exit;
        }
    }
}
