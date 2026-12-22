<?php
/**
 * Controlador UsuariosSistema - Gestión de usuarios del sistema
 * Tabla usuarios. Muestra datos del usuario y empresas asignadas.
 * Usa el modal de crear usuario existente (nombre + correo).
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\Usuario;

class UsuariosSistemaController extends Controller
{
    private Usuario $model;
    private const BASE_PATH = '/config/usuarios-sistema';
    /** Clave de preferencias de vista (columnas, anchos, orden): basename → `usuarios_sistema`. */
    private const RUTA_MODULO = 'config/usuarios-sistema';

    public function __construct()
    {
        parent::__construct();
        $this->model = new Usuario();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $buscar = trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $perPage = \App\Helpers\PreferenciasHelper::porPaginaModulo('usuarios_sistema');

        // Orden de una o varias columnas (Shift+clic): la vista lo manda como
        // `orden=col:DIR,col:DIR`; si no viene, se respeta la preferencia guardada.
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);

        $result = $this->model->getTodosParaListado($idActual, $nivel, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $msg = $_SESSION['usuarios_msg'] ?? null;
        unset($_SESSION['usuarios_msg']);

        // Límite de usuarios para admins
        $limiteUsuarios = null;
        $idEmpresaActual = (int) ($_SESSION['id_empresa'] ?? 0);
        $modelAsignada = new \App\models\EmpresaAsignada();
        if ($idEmpresaActual > 0) {
            $limiteUsuarios = $modelAsignada->getLimiteUsuariosEmpresa($idEmpresaActual);
        }

        // Empresas candidatas para asignar al crear un usuario nuevo: superadmin ve
        // todas las empresas activas, admin solo las que él mismo tiene asignadas.
        $empresasParaCrear = $nivel >= 3
            ? $modelAsignada->getTodasEmpresasParaSelect()
            : $modelAsignada->getEmpresasDeUsuario($idActual);

        $this->viewWithLayout('layouts.main', 'usuariosSistema.index', [
            'titulo' => 'Usuarios del sistema',
            'rows' => $rows,
            'rowsHtml' => $this->renderFilasHtml($rows),
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'perPage' => $perPage,
            'buscar' => $buscar,
            'nivel' => $nivel,
            'puedeOtorgarNivel3' => $nivel >= 3 && !(new \App\Rules\UsuarioPropietarioRules($this->model))->actorRestringido($idActual),
            'ordenCol' => $ordenCol,
            'ordenDir' => $ordenDir,
            'ordenJson' => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam' => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig' => $prefsVista,
            'rutaModulo' => self::RUTA_MODULO,
            'msg' => $msg,
            'limiteUsuarios' => $limiteUsuarios,
            'empresasParaCrear' => $empresasParaCrear,
        ]);
    }

    /** URL de exportación del listado con el buscador y el orden vigentes. */
    private function urlExport(string $sufijo, string $buscar, array $orden): string
    {
        return BASE_URL . self::BASE_PATH . '-' . $sufijo
            . '?b=' . urlencode($buscar)
            . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden));
    }

    /**
     * Filas del listado sin paginar, con el buscador y el orden de pantalla
     * (los enlaces PDF/Excel viajan con `b=` y `orden=`), para exportar.
     */
    private function filasParaExportar(): array
    {
        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $buscar = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $orden = \App\Helpers\OrdenListado::leer(
            \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO),
            'nombre'
        );
        $result = $this->model->getTodosParaListado(
            $idActual,
            $nivel,
            $buscar,
            1,
            0,
            \App\Helpers\OrdenListado::primeraCol($orden, 'nombre'),
            \App\Helpers\OrdenListado::primeraDir($orden),
            $orden
        );
        return $result['rows'];
    }

    private static function textoNivel(int $nivel): string
    {
        return $nivel >= 3 ? 'Super Admin' : ($nivel >= 2 ? 'Administrador' : 'Usuario');
    }

    private static function textoEstado(array $r): string
    {
        $rv = $r['registrado'] ?? false;
        $registrado = ($rv === true || $rv === 't' || $rv === '1' || $rv === 1 || $rv === 'true');
        if (!$registrado) {
            return 'Pendiente registro';
        }
        return (int) ($r['estado'] ?? 1) === 1 ? 'Activo' : 'Inactivo';
    }

    private static function esAppMovil(array $r): bool
    {
        $mv = $r['puede_app_movil'] ?? false;
        return ($mv === true || $mv === 't' || $mv === '1' || $mv === 1 || $mv === 'true');
    }

    /** Exportación PDF del listado (mismo buscador/orden de pantalla). */
    public function exportPdf(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);
        $rows = $this->filasParaExportar();

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            ob_start();
?>
            <style>
                table { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 8pt; table-layout: fixed; }
                th { background: #f2f2f2; border: 1px solid #ccc; padding: 4px; text-align: left; }
                td { border: 1px solid #ccc; padding: 4px; overflow: hidden; word-wrap: break-word; }
                .header { text-align: center; margin-bottom: 15px; width: 100%; }
                h1 { margin: 0; font-size: 14pt; color: #333; }
                h2 { margin: 3px 0 0 0; color: #666; font-size: 10pt; text-transform: uppercase; }
            </style>
            <page backtop="10mm" backbottom="10mm" backleft="10mm" backright="10mm">
                <div class="header">
                    <h1>Usuarios del sistema</h1>
                    <h2>Listado de usuarios (<?= count($rows) ?>)</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 24%">Nombre</th>
                            <th style="width: 12%">Cédula</th>
                            <th style="width: 24%">Correo</th>
                            <th style="width: 11%">Teléfono</th>
                            <th style="width: 10%">Nivel</th>
                            <th style="width: 11%">Estado</th>
                            <th style="width: 4%">App</th>
                            <th style="width: 4%">Emp.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) ($r['nombre'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['cedula'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['mail'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['telefono'] ?? '')) ?></td>
                                <td><?= self::textoNivel((int) ($r['nivel'] ?? 1)) ?></td>
                                <td><?= self::textoEstado($r) ?></td>
                                <td><?= self::esAppMovil($r) ? 'Sí' : 'No' ?></td>
                                <td><?= (int) ($r['empresas_asignadas'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Usuarios_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Error al generar PDF: ' . $e->getMessage()]);
            exit;
        }
    }

    /** Exportación Excel del listado (mismo buscador/orden de pantalla). */
    public function exportExcel(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);
        $rows = $this->filasParaExportar();

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            $headers = ['Nombre', 'Cédula', 'Correo', 'Teléfono', 'Nivel', 'Estado', 'App móvil', 'Empresas', 'Fecha de alta'];
            $exportData = [];
            foreach ($rows as $r) {
                $exportData[] = [
                    (string) ($r['nombre'] ?? ''),
                    (string) ($r['cedula'] ?? ''),
                    (string) ($r['mail'] ?? ''),
                    (string) ($r['telefono'] ?? ''),
                    self::textoNivel((int) ($r['nivel'] ?? 1)),
                    self::textoEstado($r),
                    self::esAppMovil($r) ? 'Sí' : 'No',
                    (string) (int) ($r['empresas_asignadas'] ?? 0),
                    !empty($r['created_at']) ? date('d-m-Y H:i:s', strtotime((string) $r['created_at'])) : '',
                ];
            }

            (new \App\Services\ReportService())->exportToExcel('Usuarios', $headers, $exportData, 'Usuarios del sistema', 'Usuarios del sistema');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Error al generar Excel: ' . $e->getMessage()]);
            exit;
        }
    }

    /**
     * AJAX: listado de usuarios (tabla + paginación), para búsqueda y ordenamiento
     * en tiempo real sin recargar la página. Mismo patrón que
     * ConfigController::asientosTipoListAjax / AsignarEmpresasController::searchAjax.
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
        $perPage = \App\Helpers\PreferenciasHelper::porPaginaModulo('usuarios_sistema');

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);

        $result = $this->model->getTodosParaListado($idActual, $nivel, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = $total > 0 ? min($page * $perPage, $total) : 0;

        $rowsHtml = $this->renderFilasHtml($rows);

        // Mismo marcado que la paginación inicial de la vista (btn-group del card-header).
        $prevDisabled = ($page <= 1) ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        $paginationHtml = '<button type="button" class="btn btn-outline-secondary" ' . $prevDisabled . ' onclick="cambiarPaginaAjax(' . ($page - 1) . ')" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>'
            . '<button type="button" class="btn btn-outline-secondary" ' . $nextDisabled . ' onclick="cambiarPaginaAjax(' . ($page + 1) . ')" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>';

        echo json_encode([
            'ok' => true,
            'rows' => $rowsHtml,
            'pagination' => $paginationHtml,
            'info' => "$from-$to/$total",
            'total' => $total,
            'totalPages' => $totalPages,
            'pdf_url' => $this->urlExport('export-pdf', $buscar, $orden),
            'excel_url' => $this->urlExport('export-excel', $buscar, $orden),
        ]);
        exit;
    }

    /**
     * Renderiza el <tbody> completo (filas o mensaje de "sin resultados").
     * Usado tanto por la carga inicial (vista) como por searchAjax, para no
     * duplicar el marcado.
     */
    private function renderFilasHtml(array $rows): string
    {
        if (empty($rows)) {
            return '<tr><td colspan="8" class="text-center py-5 text-muted"><i class="bi bi-people fs-3 d-block mb-2"></i>No se encontraron usuarios.</td></tr>';
        }
        $html = '';
        foreach ($rows as $r) {
            $html .= $this->renderFilaUsuario($r);
        }
        return $html;
    }

    /**
     * Renderiza una fila <tr> de la tabla de usuarios.
     */
    private function renderFilaUsuario(array $r): string
    {
        $nivelU = (int) ($r['nivel'] ?? 1);
        $estado = (int) ($r['estado'] ?? 1);
        // Empresas asignadas: cuenta calculada en la consulta del listado.
        $nEmpresas = (int) ($r['empresas_asignadas'] ?? count($r['empresas'] ?? []));
        $rv = $r['registrado'] ?? false;
        $registrado = ($rv === true || $rv === 't' || $rv === '1' || $rv === 1 || $rv === 'true');
        $puedeAppMovil = self::esAppMovil($r);
        $nivelTexto = self::textoNivel($nivelU);
        $nivelClase = $nivelU >= 3 ? 'danger' : ($nivelU >= 2 ? 'info' : 'secondary');

        $html = '<tr class="usuario-row" role="button" tabindex="0"'
            . ' data-id="' . (int) ($r['id'] ?? 0) . '"'
            . ' data-nombre="' . htmlspecialchars($r['nombre'] ?? '') . '"'
            . ' data-cedula="' . htmlspecialchars($r['cedula'] ?? '') . '"'
            . ' data-mail="' . htmlspecialchars($r['mail'] ?? '') . '"'
            . ' data-telefono="' . htmlspecialchars($r['telefono'] ?? '') . '"'
            . ' data-nivel="' . $nivelU . '"'
            . ' data-estado="' . $estado . '"'
            . ' data-empresas="' . $nEmpresas . '"'
            . ' data-puede-app-movil="' . ($puedeAppMovil ? '1' : '0') . '"'
            // El token NO se publica en el HTML: sirve para registrarse o para cambiar
            // la contraseña. El modal solo necesita saber si el registro está pendiente.
            . ' data-registrado="' . ($registrado ? '1' : '0') . '">';
        // Cada celda lleva data-col: el usuario oculta columnas y fija anchos desde el
        // dropdown de columnas (PreferenciasHelper), igual que en Proveedores.
        $txt = static fn($v) => ($v === null || trim((string) $v) === '') ? '<span class="text-muted">-</span>' : htmlspecialchars((string) $v);
        $html .= '<td class="ps-3 fw-medium text-truncate" style="max-width:300px" data-col="nombre">' . $txt($r['nombre'] ?? '') . '</td>';
        $html .= '<td data-col="cedula"><code class="text-secondary">' . htmlspecialchars($r['cedula'] ?? '') . '</code></td>';
        $html .= '<td class="text-truncate" style="max-width:260px" data-col="mail">' . $txt($r['mail'] ?? '') . '</td>';
        $pv = $r['es_propietario'] ?? false;
        $badgePropietario = ($pv === true || $pv === 't' || $pv === '1' || $pv === 1 || $pv === 'true')
            ? ' <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="Dueño del sistema: solo el Propietario puede modificarlo"><i class="bi bi-star-fill me-1"></i>Propietario</span>'
            : '';
        $html .= '<td class="text-nowrap" data-col="nivel"><span class="badge bg-' . $nivelClase . ' bg-opacity-10 text-' . $nivelClase . ' border border-' . $nivelClase . ' border-opacity-25">' . $nivelTexto . '</span>' . $badgePropietario . '</td>';
        $html .= '<td data-col="telefono">' . $txt($r['telefono'] ?? '') . '</td>';
        $html .= '<td class="text-nowrap" data-col="estado">';
        if (!$registrado) {
            $html .= '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="El usuario aún no ha completado su registro">'
                . '<i class="bi bi-hourglass-split"></i> Pendiente registro</span>'
                . '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 ms-1"'
                . ' title="Reenviar correo de invitación a ' . htmlspecialchars($r['mail'] ?? '') . '"'
                . ' onclick="event.stopPropagation(); reenviarInvitacionUsuario(' . (int) ($r['id'] ?? 0) . ', this);">'
                . '<i class="bi bi-send"></i></button>';
        } elseif ($estado) {
            $html .= '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>';
        } else {
            $html .= '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Inactivo</span>';
        }
        $html .= '</td>';
        $html .= '<td class="text-center" data-col="puede_app_movil">';
        if ($puedeAppMovil) {
            $html .= '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" title="Puede iniciar sesión en la app móvil"><i class="bi bi-phone"></i> Sí</span>';
        } else {
            $html .= '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">No</span>';
        }
        $html .= '</td>';
        $html .= '<td class="text-center pe-3" data-col="empresas"><span class="badge bg-light text-dark border">' . $nEmpresas . '</span></td>';
        $html .= '</tr>';

        return $html;
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $id = (int) ($_POST['id'] ?? 0);
        $mail = trim($_POST['mail'] ?? '');
        $nivel = (int) ($_POST['nivel'] ?? 1);
        $estado = !empty($_POST['estado']);
        // El nombre lo edita quien gestiona al usuario (típicamente para corregir
        // el de una invitación mal escrita); si no viene en el POST, null le dice
        // al modelo que no lo toque.
        $nombre = array_key_exists('nombre', $_POST) ? trim((string) $_POST['nombre']) : null;
        // La identificación la editan tanto el administrador como el superadmin;
        // si el campo no viene en el POST, null le dice al modelo que no la toque.
        $cedula = array_key_exists('cedula', $_POST) ? trim((string) $_POST['cedula']) : null;
        // Teléfono de contacto: igual, null si el formulario no lo envía.
        $telefono = array_key_exists('telefono', $_POST) ? trim((string) $_POST['telefono']) : null;

        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        $nivelActual = (int) ($_SESSION['nivel'] ?? 1);
        // Un administrador no cambia el nivel de un administrador: se conserva el guardado.
        $destino = $this->model->getDatosGestion($id);
        $nivelDestino = (int) ($destino['nivel'] ?? 0);
        $rules = new \App\Rules\PermisosModulosRules();
        $nivel = $rules->nivelAGuardar($nivelActual, $nivelDestino, $nivel);
        // Tampoco desactiva ni reactiva a otro administrador: se conserva su estado.
        if ($rules->bloqueaDesactivarEliminar((int) ($_SESSION['id_usuario'] ?? 0), $nivelActual, $id, $nivelDestino)) {
            $estado = (int) ($destino['estado'] ?? 0) === 1;
        }
        if ($nivelActual < 3 && $nivel > 1 && $nivel !== $nivelDestino) {
            $this->json(['ok' => false, 'msg' => 'Solo el super administrador puede asignar nivel de administrador.']);
        }

        $this->requireGestionable($id);

        // Solo el Propietario otorga el nivel 3, y el Propietario nunca queda degradado ni inactivo.
        $motivo = (new \App\Rules\UsuarioPropietarioRules($this->model))
            ->motivoCambioNivelEstado((int) ($_SESSION['id_usuario'] ?? 0), $id, $nivel, $estado ? 1 : 0);
        if ($motivo !== null) {
            $this->registrarIntentoBloqueado($id, $motivo);
            $this->json(['ok' => false, 'msg' => $motivo]);
        }

        // El checkbox "Puede usar app móvil" solo se renderiza en el modal cuando
        // quien edita es nivel 3, así que un POST de un admin nivel < 3 nunca lo trae
        // — null le indica al modelo que no toque esa columna (preserva el valor actual).
        $puedeAppMovil = $nivelActual >= 3 ? !empty($_POST['puede_app_movil']) : null;

        try {
            if ($this->model->actualizar($id, $mail, $nivel, $estado ? 1 : 0, $puedeAppMovil, $cedula, $nombre, $telefono)) {
                $this->json(['ok' => true, 'msg' => 'Usuario actualizado correctamente.']);
            } else {
                $this->json(['ok' => false, 'msg' => 'No se realizaron cambios o hubo un error al actualizar.']);
            }
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        }
    }

    public function eliminar(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $id = (int) ($_POST['id'] ?? 0);
        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);

        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID de usuario no válido.']);
        }

        if ($id === $idActual) {
            $this->json(['ok' => false, 'msg' => 'No puede eliminarse a sí mismo.']);
        }

        $this->requireGestionable($id);

        $nivelDestino = (int) ($this->model->getDatosGestion($id)['nivel'] ?? 0);
        if ((new \App\Rules\PermisosModulosRules())->bloqueaDesactivarEliminar($idActual, (int) ($_SESSION['nivel'] ?? 1), $id, $nivelDestino)) {
            $this->json(['ok' => false, 'msg' => 'Solo un superadministrador puede eliminar a un administrador.']);
        }

        try {
            if ($this->model->eliminar($id, $idActual)) {
                $this->json(['ok' => true, 'msg' => 'Usuario eliminado correctamente.']);
            } else {
                $this->json(['ok' => false, 'msg' => 'No se pudo eliminar el usuario.']);
            }
        } catch (\RuntimeException $e) {
            $this->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'msg' => 'Error inesperado: ' . $e->getMessage()]);
        }
    }

    /**
     * AJAX: estado de registro de un usuario, para que el modal decida si mostrar
     * la opción de reenviar la invitación con el dato de AHORA y no con el que
     * traía la fila cuando se pintó la tabla.
     */
    public function estadoRegistro(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        $this->requireGestionable($id);

        $estado = $this->model->getEstadoRegistro($id);
        if ($estado === null) {
            $this->json(['ok' => false, 'msg' => 'Usuario no encontrado.']);
        }

        $mail = trim($estado['mail']);
        $this->json([
            'ok'           => true,
            'registrado'   => $estado['registrado'],
            'mail'         => $mail,
            // Sin correo no hay a dónde enviar la invitación: el modal muestra el
            // bloque pero con el botón inhabilitado y el motivo a la vista.
            'tiene_correo' => ($mail !== '' && $mail !== '-'),
        ]);
    }

    public function reenviarInvitacion(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'msg' => 'Método no permitido']);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        $this->requireGestionable($id);

        $row = $this->model->getDatosInvitacion($id);

        if (!$row) {
            $this->json(['ok' => false, 'msg' => 'Usuario no encontrado.']);
        }

        // Guía por el estado real de registro, no por el token (el token también
        // se usa en recuperación de contraseña de usuarios ya registrados).
        $rv = $row['registrado'] ?? false;
        $registrado = ($rv === true || $rv === 't' || $rv === '1' || $rv === 1 || $rv === 'true');
        if ($registrado) {
            $this->json(['ok' => false, 'msg' => 'El usuario ya completó su registro.']);
        }

        // Usuario pendiente: reutiliza su token de invitación o regenera uno si falta.
        $token = trim((string) ($row['token'] ?? ''));
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
            $this->model->actualizarToken($id, $token);
        }

        $nombre = $row['nombre'];
        $correo = $row['mail'];

        try {
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $urlEmail = urlencode($correo);
            $urlInvite = $scheme . '://' . $host . rtrim(BASE_URL, '/') . '/registro/index/' . $urlEmail . '/' . $token;

            require_once MVC_APP . '/helpers/mail.php';
            if (enviar_correo_nuevo_usuario($nombre, $correo, $urlInvite)) {
                $this->json(['ok' => true, 'msg' => 'Invitación reenviada correctamente a ' . $correo]);
            } else {
                $err = $GLOBALS['LAST_EMAIL_ERROR'] ?? 'Error al enviar el correo.';
                $this->json(['ok' => false, 'msg' => $err]);
            }
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        }
    }

    /**
     * AJAX: asigna una contraseña provisional al usuario. Es la salida cuando el
     * correo de invitación no llega (buzón lleno, dominio que lo rechaza, correo
     * mal escrito): el administrador fija una clave, se la entrega por otro medio
     * y el usuario la cambia después desde su perfil.
     *
     * Al usuario que nunca completó su registro se le pide, en el mismo paso, la
     * identificación con la que va a entrar: la invitación le dejó una provisional
     * (el hash de su correo) que nadie puede teclear, y una contraseña sin un
     * número real con el cual iniciar sesión no le sirve de nada.
     */
    public function claveProvisional(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'msg' => 'Método no permitido.']);
        }

        $id = (int) ($_POST['id'] ?? 0);
        $clave = (string) ($_POST['clave'] ?? '');
        $cedula = trim((string) ($_POST['cedula'] ?? ''));
        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);

        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        // Su propia contraseña se cambia desde el perfil, con la clave actual por
        // delante: no tiene sentido (ni es seguro) hacerlo por esta vía.
        if ($id === $idActual) {
            $this->json(['ok' => false, 'msg' => 'Para cambiar su propia contraseña use la opción de su perfil.']);
        }

        $this->requireGestionable($id);

        $usuario = $this->model->getIdentificacionPorId($id);
        if (!$usuario) {
            $this->json(['ok' => false, 'msg' => 'Usuario no encontrado.']);
        }

        // Identificación: solo se acepta (y se exige) cuando el usuario todavía
        // carga la provisional. Si ya tiene una real, se edita en la ficha, no
        // por aquí.
        $cedulaAFijar = null;
        if ($this->model->tieneCedulaProvisional($id)) {
            if ($cedula === '') {
                $this->json([
                    'ok' => false,
                    'msg' => 'Indique la identificación con la que iniciará sesión: este usuario nunca completó su registro y la que tiene es provisional.',
                ]);
            }
            $cedulaAFijar = $cedula;
        }

        try {
            if (!$this->model->establecerClaveProvisional($id, $clave, $idActual, $cedulaAFijar)) {
                $this->json(['ok' => false, 'msg' => 'No se pudo asignar la contraseña provisional.']);
            }
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        }

        $cedulaFinal = $cedulaAFijar ?? (string) ($usuario['cedula'] ?? '');

        // Auditoría: se registra el hecho, nunca la contraseña ni su hash.
        (new \App\Services\LogSistemaService())->registrar(
            $idActual,
            null,                       // usuarios es una tabla global
            'CLAVE_PROVISIONAL_USUARIO',
            'usuarios',
            $id,
            null,
            [
                'usuario' => $usuario['nombre'] ?? '',
                'identificacion' => $cedulaFinal,
                'detalle' => 'Contraseña provisional asignada por un administrador. El registro queda como completado y el enlace de invitación anterior deja de ser válido.',
            ]
        );

        $this->json([
            'ok' => true,
            'msg' => 'Contraseña provisional asignada. El usuario ingresa con la identificación ' . $cedulaFinal . ' y esta contraseña; pídale que la cambie desde su perfil.',
            'cedula' => $cedulaFinal,
        ]);
    }

    /**
     * AJAX: estado del freno de fuerza bruta para un usuario (cuántos intentos
     * fallidos lleva y si está bloqueado ahora mismo). Solo nivel 3: el bloqueo
     * se calcula sobre `login_intentos`, que es una tabla global de seguridad.
     */
    public function intentosEstado(): void
    {
        $this->requireAuth();
        $this->requireNivel3Json();

        $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        $usuario = $this->model->getIdentificacionPorId($id);
        if (!$usuario) {
            $this->json(['ok' => false, 'msg' => 'Usuario no encontrado.']);
        }

        $cedula = trim((string) ($usuario['cedula'] ?? ''));
        $estado = (new \App\Services\LoginRateLimitService())->estado($cedula);

        $this->json(['ok' => true, 'estado' => $estado]);
    }

    /**
     * AJAX: reinicia los intentos fallidos de un usuario que quedó bloqueado.
     * No borra nada: los intentos se marcan como anulados (siguen en la
     * auditoría de accesos) y dejan de contar para el bloqueo.
     */
    public function reiniciarIntentos(): void
    {
        $this->requireAuth();
        $this->requireNivel3Json();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'msg' => 'Método no permitido.']);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido.']);
        }

        $usuario = $this->model->getIdentificacionPorId($id);
        if (!$usuario) {
            $this->json(['ok' => false, 'msg' => 'Usuario no encontrado.']);
        }

        $cedula = trim((string) ($usuario['cedula'] ?? ''));
        $servicio = new \App\Services\LoginRateLimitService();

        try {
            $antes = $servicio->estado($cedula);
            $anulados = $servicio->reiniciar($cedula, (int) ($_SESSION['id_usuario'] ?? 0));
            $despues = $servicio->estado($cedula);
        } catch (\RuntimeException $e) {
            $this->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'msg' => 'Error: ' . $e->getMessage()]);
        }

        (new \App\Services\LogSistemaService())->registrar(
            (int) ($_SESSION['id_usuario'] ?? 0),
            null,                       // login_intentos es una tabla global
            'REINICIAR_INTENTOS_LOGIN',
            'login_intentos',
            $id,
            ['identificador' => $cedula, 'fallos' => $antes['fallos'], 'bloqueado' => $antes['bloqueado']],
            ['identificador' => $cedula, 'intentos_anulados' => $anulados, 'fallos' => $despues['fallos']]
        );

        $msg = $anulados > 0
            ? 'Intentos reiniciados: ' . $anulados . ($anulados === 1 ? ' intento fallido dejó' : ' intentos fallidos dejaron') . ' de contar. El usuario ya puede iniciar sesión.'
            : 'El usuario no tenía intentos fallidos pendientes.';

        $this->json(['ok' => true, 'msg' => $msg, 'anulados' => $anulados, 'estado' => $despues]);
    }

    /** Corta la petición AJAX con JSON si quien llama no es superadministrador. */
    private function requireNivel3Json(): void
    {
        if ((int) ($_SESSION['nivel'] ?? 0) < 3) {
            $this->json(['ok' => false, 'msg' => 'Solo el super administrador puede gestionar los intentos de acceso.']);
        }
    }

    /**
     * Un administrador (nivel 2) solo puede actuar sobre los usuarios que ve en
     * su listado: los que comparten empresa con él, los que gestiona en
     * `usuario_asignado` y él mismo. El superadministrador gestiona a todos,
     * salvo lo que reservan las reglas del Propietario (UsuarioPropietarioRules).
     * Corta la petición con JSON de error si el id no le corresponde.
     */
    private function requireGestionable(int $idUsuario): void
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 0);
        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        if ($nivel < 3 && !$this->model->esGestionablePorAdmin($idUsuario, $idActual)) {
            $this->json(['ok' => false, 'msg' => 'No tiene permiso para gestionar ese usuario.']);
        }
        // Propietario: ni otro superadministrador puede tocarlo (App\Rules\UsuarioPropietarioRules).
        $motivo = (new \App\Rules\UsuarioPropietarioRules($this->model))->motivoNoGestionable($idActual, $idUsuario);
        if ($motivo !== null) {
            $this->registrarIntentoBloqueado($idUsuario, $motivo);
            $this->json(['ok' => false, 'msg' => $motivo]);
        }
    }

    /** Deja en log_sistema el intento rechazado por las reglas del Propietario. */
    private function registrarIntentoBloqueado(int $idUsuario, string $motivo): void
    {
        try {
            (new \App\Services\LogSistemaService())->registrar(
                (int) ($_SESSION['id_usuario'] ?? 0),
                null,                       // usuarios es una tabla global
                'BLOQUEO_PROPIETARIO',
                'usuarios',
                $idUsuario,
                null,
                ['accion' => $this->accionActual(), 'motivo' => $motivo]
            );
        } catch (\Throwable $e) {
            // La auditoría no debe impedir el rechazo.
        }
    }

    private function accionActual(): string
    {
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        return substr(basename($uri), 0, 60);
    }

    private function requireNivel(int $min): void
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 0);
        if ($nivel < $min) {
            $_SESSION['usuarios_msg'] = ['danger', 'No tiene permisos.'];
            header('Location: ' . BASE_URL . '/config');
            exit;
        }
    }
}
