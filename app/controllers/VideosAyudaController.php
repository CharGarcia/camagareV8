<?php
/**
 * Controlador VideosAyuda - Módulo GLOBAL de videos de ayuda del sistema.
 *
 * Rutas (el Router mapea kebab-case → camelCase):
 *   GET  /videos-ayuda            index()   Visor (ventana aparte) — cualquier usuario
 *   GET  /videos-ayuda/lista      lista()   JSON de videos visibles — cualquier usuario
 *   GET  /videos-ayuda/stream?id= stream()  Reproducción con soporte HTTP Range — cualquier usuario
 *   GET  /videos-ayuda/gestion    gestion() Pantalla de administración — SOLO nivel 3
 *   POST /videos-ayuda/store      store()   Subir video   — SOLO nivel 3
 *   POST /videos-ayuda/update     update()  Editar video  — SOLO nivel 3
 *   POST /videos-ayuda/delete     delete()  Eliminar (lógico) — SOLO nivel 3
 *
 * Es un catálogo global: la tabla videos_ayuda NO lleva id_empresa.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\models\VideoAyuda;
use App\Services\VideoAyudaService;
use App\Traits\TransmiteVideoTrait;

class VideosAyudaController extends Controller
{
    use TransmiteVideoTrait;

    private VideoAyuda $model;
    private VideoAyudaService $service;

    public function __construct()
    {
        parent::__construct();
        $this->model   = new VideoAyuda();
        $this->service = new VideoAyudaService();
    }

    // ────────────────────────────────────────────────────────────────────
    //  Visor (cualquier usuario autenticado) — se abre en ventana aparte
    // ────────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireAuth();
        $preferencias = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
        $this->view('videosAyuda.visor', [
            'titulo'      => 'Videos de ayuda',
            'esSuperadmin' => $this->esSuperadmin(),
            'iconosOcultos' => $preferencias->iconosVideoOcultos((int) ($_SESSION['id_usuario'] ?? 0)),
            'modulosConVideo' => $this->model->getModulosConVideo(),
        ]);
    }

    /** Activa o desactiva, para el usuario en sesión, el ícono de video de un módulo (o de todos, sin «modulo»). */
    public function iconoModulos(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
        $pedido = trim((string) ($_POST['modulo'] ?? ''));
        $ruta = VideoAyudaService::normalizarRuta($pedido);
        if ($pedido !== '' && $ruta === '') {
            $this->json(['ok' => false, 'error' => 'Módulo inválido.']);
        }
        try {
            (new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository()))
                ->guardarIconoVideo((int) ($_SESSION['id_usuario'] ?? 0), ($_POST['mostrar'] ?? '1') === '1', $ruta);
            $this->json(['ok' => true]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => 'No se pudo guardar la preferencia.']);
        }
    }

    /** El usuario en sesión ya vio el globito que presenta el ícono de ayuda. */
    public function avisoVisto(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
        try {
            (new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository()))
                ->marcarAvisoVideoVisto((int) ($_SESSION['id_usuario'] ?? 0));
            $this->json(['ok' => true]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => 'No se pudo guardar la preferencia.']);
        }
    }

    /** JSON con los videos visibles (activos, no eliminados). */
    public function lista(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $buscar = trim($_GET['b'] ?? '');
        $idUsuario = isset($_SESSION['id_usuario']) ? (int) $_SESSION['id_usuario'] : null;
        $rows = $this->model->getVisibles($buscar, $idUsuario);
        $base = rtrim(BASE_URL ?? '', '/');
        $videos = array_map(static function (array $r) use ($base): array {
            return [
                'id'          => (int) $r['id'],
                'titulo'      => (string) $r['titulo'],
                'descripcion' => (string) ($r['descripcion'] ?? ''),
                'categoria'   => (string) ($r['categoria'] ?? ''),
                'etiquetas'   => (string) ($r['etiquetas'] ?? ''),
                'likes'       => (int) ($r['likes'] ?? 0),
                'liked'       => filter_var($r['liked'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'src'         => $base . '/videos-ayuda/stream?id=' . (int) $r['id'],
                'url'         => VideoAyudaService::urlPublica($r),
            ];
        }, $rows);
        $this->json(['ok' => true, 'videos' => $videos]);
    }

    /**
     * Transmite el archivo de video con soporte de HTTP Range (permite buscar/
     * adelantar sin cargar el archivo completo en memoria).
     */
    public function stream(): void
    {
        $this->requireAuth();

        $id = (int) ($_GET['id'] ?? 0);
        $video = $id > 0 ? $this->model->find($id) : null;
        $this->transmitirVideo($video);
    }

    /**
     * Registra una vista del video (se invoca desde el visor al iniciar la
     * reproducción). Cualquier usuario autenticado. Silencioso ante errores.
     */
    public function registrarVista(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID inválido.']);
        }

        $idUsuario = isset($_SESSION['id_usuario']) ? (int) $_SESSION['id_usuario'] : null;
        $idEmpresa = isset($_SESSION['id_empresa']) && (int) $_SESSION['id_empresa'] > 0
            ? (int) $_SESSION['id_empresa']
            : null;
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        $ok = $this->service->registrarVista($id, $idUsuario, $idEmpresa, $ip, $ua);
        $this->json(['ok' => $ok]);
    }

    /**
     * Da/quita "me gusta" al video (toggle) para el usuario actual.
     * Cualquier usuario autenticado.
     */
    public function toggleLike(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID inválido.']);
        }
        try {
            $res = $this->service->toggleLike($id, (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'liked' => $res['liked'], 'likes' => $res['likes']]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Detalle de quién ha visto un video (agrupado por usuario). Solo superadmin.
     */
    public function vistasDetalle(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $this->requireSuperadmin();
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID inválido.']);
        }
        $rows = $this->model->getVistasDetalle($id);
        $vistas = array_map(static function (array $r): array {
            $ultima = $r['ultima'] ?? null;
            $ts = $ultima ? strtotime((string) $ultima) : false;
            return [
                'usuario'        => (string) ($r['usuario'] ?? ''),
                'reproducciones' => (int) ($r['reproducciones'] ?? 0),
                'ultima'         => $ts ? date('d-m-Y H:i:s', $ts) : '',
            ];
        }, $rows);
        $this->json(['ok' => true, 'vistas' => $vistas]);
    }

    // ────────────────────────────────────────────────────────────────────
    //  Gestión (SOLO superadministrador, nivel 3)
    // ────────────────────────────────────────────────────────────────────

    public function gestion(): void
    {
        $this->requireAuth();
        $this->requireSuperadmin();

        $ordenCol = trim($_GET['sort'] ?? 'orden');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? 'asc'));
        $buscar   = trim($_GET['b'] ?? '');
        if (!in_array($ordenCol, VideoAyuda::COLUMNAS_ORDEN, true)) {
            $ordenCol = 'orden';
        }
        if ($ordenDir !== 'ASC' && $ordenDir !== 'DESC') {
            $ordenDir = 'ASC';
        }

        $rows = $this->model->getAll($ordenCol, $ordenDir, $buscar);

        $this->view('videosAyuda.gestion', [
            'titulo'   => 'Gestión de videos de ayuda',
            'rows'     => $rows,
            'rowsHtml' => $this->renderFilasHtml($rows, $buscar),
            'modulos'  => $this->model->getModulosMenu(),
            'ordenCol' => $ordenCol,
            'ordenDir' => $ordenDir,
            'buscar'   => $buscar,
        ]);
    }

    /**
     * AJAX: listado de videos de ayuda (tabla), para búsqueda y ordenamiento
     * en tiempo real sin recargar la página. Mismo patrón que
     * ConfigController::asientosTipoListAjax.
     */
    public function gestionSearch(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $this->requireSuperadmin();

        $ordenCol = trim($_GET['sort'] ?? $_POST['sort'] ?? 'orden');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $_POST['dir'] ?? 'ASC'));
        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        if (!in_array($ordenCol, VideoAyuda::COLUMNAS_ORDEN, true)) {
            $ordenCol = 'orden';
        }
        if ($ordenDir !== 'ASC' && $ordenDir !== 'DESC') {
            $ordenDir = 'ASC';
        }

        $rows = $this->model->getAll($ordenCol, $ordenDir, $buscar);

        $this->json([
            'ok' => true,
            'rows' => $this->renderFilasHtml($rows, $buscar),
        ]);
    }

    private function fmtTamano($bytes): string
    {
        $b = (float) $bytes;
        if ($b <= 0) {
            return '-';
        }
        $u = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($b >= 1024 && $i < count($u) - 1) {
            $b /= 1024;
            $i++;
        }
        return number_format($b, $b < 10 && $i > 0 ? 1 : 0) . ' ' . $u[$i];
    }

    /**
     * Renderiza el <tbody> completo (filas o mensaje de "sin resultados").
     * Usado tanto por la carga inicial (vista) como por gestionSearch.
     */
    private function renderFilasHtml(array $rows, string $buscar = ''): string
    {
        if (empty($rows) && $buscar !== '') {
            return '<tr><td colspan="8" class="text-center text-muted py-5">Ningún video coincide con «' . htmlspecialchars($buscar) . '».</td></tr>';
        }
        if (empty($rows)) {
            return '<tr><td colspan="8" class="text-center text-muted py-5">Aún no hay videos de ayuda. Use "Subir video" para agregar el primero.</td></tr>';
        }
        $html = '';
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $activo = ($r['estado'] ?? 'activo') === 'activo';
            $url = VideoAyudaService::urlPublica($r);
            $nModulos = count(array_filter(explode(',', (string) ($r['modulos'] ?? ''))));
            $html .= '<tr class="vg-row"'
                . ' data-id="' . $id . '"'
                . ' data-titulo="' . htmlspecialchars($r['titulo'] ?? '') . '"'
                . ' data-descripcion="' . htmlspecialchars($r['descripcion'] ?? '') . '"'
                . ' data-categoria="' . htmlspecialchars($r['categoria'] ?? '') . '"'
                . ' data-etiquetas="' . htmlspecialchars($r['etiquetas'] ?? '') . '"'
                . ' data-orden="' . (int) ($r['orden'] ?? 0) . '"'
                . ' data-estado="' . htmlspecialchars($r['estado'] ?? 'activo') . '"'
                . ' data-modulos="' . htmlspecialchars((string) ($r['modulos'] ?? '')) . '"'
                . ' data-compartible="' . (filter_var($r['compartible'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0') . '"'
                . ' data-archivo="' . htmlspecialchars($r['nombre_original'] ?? '') . '">';
            $html .= '<td class="text-center text-muted">' . (int) ($r['orden'] ?? 0) . '</td>';
            $html .= '<td><div class="fw-medium">' . htmlspecialchars($r['titulo'] ?? '') . '</div>';
            if (!empty($r['nombre_original'])) {
                $html .= '<small class="text-muted"><i class="bi bi-film me-1"></i>' . htmlspecialchars($r['nombre_original']) . '</small>';
            }
            if ($nModulos > 0) {
                $html .= ' <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="' . htmlspecialchars(str_replace(['modulos/', ','], ['', ', '], (string) $r['modulos'])) . '"><i class="bi bi-grid me-1"></i>' . $nModulos . ($nModulos === 1 ? ' módulo' : ' módulos') . '</span>';
            }
            $html .= '</td>';
            $html .= '<td>' . ((string) ($r['categoria'] ?? '') !== '' ? htmlspecialchars($r['categoria']) : '<span class="text-muted">—</span>') . '</td>';
            $html .= '<td class="text-center">' . ($activo ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>' : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Inactivo</span>') . '</td>';
            $html .= '<td class="text-center"><button type="button" class="btn btn-sm p-0 border-0 bg-transparent vg-ver-vistas" title="Ver quién ha visto"><span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25"><i class="bi bi-eye me-1"></i>' . (int) ($r['vistas'] ?? 0) . '</span></button>'
                . ' <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" title="Vistas desde el enlace compartido"><i class="bi bi-share me-1"></i>' . (int) ($r['vistas_publicas'] ?? 0) . '</span></td>';
            $html .= '<td class="text-center"><span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" title="Me gusta"><i class="bi bi-heart-fill me-1"></i>' . (int) ($r['likes'] ?? 0) . '</span></td>';
            $html .= '<td class="text-end text-muted small">' . $this->fmtTamano($r['tamano_bytes'] ?? 0) . '</td>';
            $html .= '<td class="text-end text-nowrap">'
                . ($url !== '' ? '<span class="vg-compartir" data-url="' . htmlspecialchars($url) . '"></span> ' : '')
                . '<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 vg-editar" title="Editar"><i class="bi bi-pencil"></i></button> '
                . '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 vg-eliminar" title="Eliminar"><i class="bi bi-trash"></i></button>'
                . '</td>';
            $html .= '</tr>';
        }
        return $html;
    }

    public function store(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $this->requireSuperadmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
        if ($this->postExcedido()) {
            $this->json(['ok' => false, 'error' => $this->mensajePostExcedido()]);
        }

        try {
            $id = $this->service->crear(
                $this->metaDesdePost(),
                $_FILES['archivo'] ?? [],
                (int) $_SESSION['id_usuario']
            );
            $this->json(['ok' => true, 'msg' => 'Video subido correctamente.', 'id' => $id]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function update(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $this->requireSuperadmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
        if ($this->postExcedido()) {
            $this->json(['ok' => false, 'error' => $this->mensajePostExcedido()]);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID inválido.']);
        }

        // El archivo es opcional en la edición (null = conservar el actual).
        $file = isset($_FILES['archivo']) && !empty($_FILES['archivo']['name'])
            ? $_FILES['archivo']
            : null;

        try {
            $this->service->actualizar($id, $this->metaDesdePost(), $file, (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'msg' => 'Video actualizado correctamente.']);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function delete(): void
    {
        $this->prepararJson();
        $this->requireAuth();
        $this->requireSuperadmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID inválido.']);
        }

        try {
            $this->service->eliminar($id, (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'msg' => 'Video eliminado correctamente.']);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    // ────────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function metaDesdePost(): array
    {
        return [
            'titulo'      => $_POST['titulo'] ?? '',
            'descripcion' => $_POST['descripcion'] ?? '',
            'categoria'   => $_POST['categoria'] ?? '',
            'etiquetas'   => $_POST['etiquetas'] ?? '',
            'orden'       => (int) ($_POST['orden'] ?? 0),
            'estado'      => $_POST['estado'] ?? 'activo',
            'compartible' => !empty($_POST['compartible']),
            'modulos'     => (array) ($_POST['modulos'] ?? []),
        ];
    }

    private function esSuperadmin(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 0) >= 3;
    }

    /**
     * Deja la salida lista para responder JSON limpio: descarta cualquier warning
     * de PHP que pudiera estar en el búfer (p. ej. "POST Content-Length exceeds")
     * y evita que nuevos warnings contaminen la respuesta.
     */
    private function prepararJson(): void
    {
        if (ob_get_level() > 0) {
            @ob_clean();
        }
        // Los errores siguen registrándose en el log; solo no se imprimen (romperían el JSON).
        ini_set('display_errors', '0');
    }

    /**
     * Detecta cuando el cuerpo POST superó post_max_size: el navegador envió datos
     * (CONTENT_LENGTH) pero PHP descartó $_POST y $_FILES.
     */
    private function postExcedido(): bool
    {
        $cl = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && $cl > 0
            && empty($_POST)
            && empty($_FILES);
    }

    private function mensajePostExcedido(): string
    {
        return 'El video supera el tamaño máximo que acepta el servidor (post_max_size = '
            . ini_get('post_max_size') . ', upload_max_filesize = ' . ini_get('upload_max_filesize')
            . '). Suba un archivo más pequeño o aumente estos límites en php.ini y reinicie Apache.';
    }

    private function requireSuperadmin(): void
    {
        if (!$this->esSuperadmin()) {
            $esAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => 'Solo el superadministrador puede gestionar los videos de ayuda.'], 403);
            }
            http_response_code(403);
            echo 'Acceso restringido al superadministrador.';
            exit;
        }
    }
}
