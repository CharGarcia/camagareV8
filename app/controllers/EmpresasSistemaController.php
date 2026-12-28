<?php
/**
 * Controlador EmpresasSistema - Gestión de empresas del sistema
 * Tabla empresas. Crear empresas, ver ficha con General, Usuarios asignados, Cobro/Vigencia.
 */

declare(strict_types=1);

namespace App\controllers;

use App\core\Controller;
use App\core\Database;
use App\models\Empresa;
use App\models\EmpresaAsignada;
use App\models\EmpresaDocumento;
use App\models\Provincia;
use App\models\Ciudad;
use App\Services\SriIdentificationService;
use PDO;

class EmpresasSistemaController extends Controller
{
    private Empresa $model;
    private const BASE_PATH = '/config/empresas-sistema';
    /** Clave de preferencias de vista (columnas, anchos, orden): basename → `empresas_sistema`. */
    private const RUTA_MODULO = 'config/empresas-sistema';

    public function __construct()
    {
        parent::__construct();
        $this->model = new Empresa();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idActual = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        $buscar = trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? '');
        // Filtro que dejó el aviso del navbar (sin controladora / sin suscripción) vía
        // /contadores/filtroAvisoAjax: se aplica UNA vez, al llegar con la URL limpia.
        $filtroAviso = (string) ($_SESSION['aviso_filtro'][self::RUTA_MODULO] ?? '');
        unset($_SESSION['aviso_filtro'][self::RUTA_MODULO]);
        if ($buscar === '' && $filtroAviso !== '') {
            $buscar = $filtroAviso;
        }
        $page = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $perPage = \App\Helpers\PreferenciasHelper::porPaginaModulo('empresas_sistema');

        // Orden de una o varias columnas (Shift+clic): la vista lo manda como
        // `orden=col:DIR,col:DIR`; si no viene, se respeta la preferencia guardada.
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre_comercial');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre_comercial');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);

        $result = $this->model->getTodosParaListado($idActual, $nivel, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $empresasLista = $this->model->getListaParaSelect();
        // Al crear, la controladora viene con la de la última empresa creada.
        $idControladoraSugerida = $this->model->getIdControladoraUltimaEmpresa();
        $estadoDocs = (new \App\Services\DocumentosLegalesService())->getEstadoPorEmpresa();

        $this->viewWithLayout('layouts.main', 'empresasSistema.index', [
            'titulo' => 'Empresas del sistema',
            'fullWidth' => true,
            'rutaModulo' => self::RUTA_MODULO,
            'estadoDocs' => $estadoDocs,
            'combosSubmodulos' => (new \App\models\ComboSubmodulo())->getActivos(),
            'rows' => $rows,
            'rowsHtml' => $this->renderFilasHtml($rows, $estadoDocs, $nivel),
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'perPage' => $perPage,
            'buscar' => $buscar,
            'nivel' => $nivel,
            'ordenCol' => $ordenCol,
            'ordenDir' => $ordenDir,
            'ordenJson' => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam' => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig' => $prefsVista,
            // Selects del modal de filtros: solo valores que usan las empresas visibles.
            'opcionesFiltro' => $this->model->getOpcionesFiltroListado($idActual, $nivel),
            'empresasLista' => $empresasLista,
            'idControladoraSugerida' => $idControladoraSugerida,
        ]);
    }

    /** URL de exportación del listado con el buscador y el orden vigentes. */
    private function urlExport(string $accion, string $buscar, array $orden): string
    {
        return BASE_URL . self::BASE_PATH . '?action=' . $accion
            . '&b=' . urlencode($buscar)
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
            'nombre_comercial'
        );
        $result = $this->model->getTodosParaListado(
            $idActual,
            $nivel,
            $buscar,
            1,
            0,
            \App\Helpers\OrdenListado::primeraCol($orden, 'nombre_comercial'),
            \App\Helpers\OrdenListado::primeraDir($orden),
            $orden
        );
        return $result['rows'];
    }

    private static function textoDocumentos(?string $docEstado): string
    {
        return match ($docEstado) {
            'aceptado'  => 'Aceptado',
            'pendiente' => 'Pendiente',
            default     => 'Sin enviar',
        };
    }

    /**
     * Datos del plan contratado (cupo, cobro, vigencia y suscripción): solo los cambia el
     * superadministrador. Un administrador (nivel 2) puede editar su empresa, pero no esto.
     */
    private const CAMPOS_SOLO_SUPERADMIN = [
        'max_usuarios', 'valor_cobro', 'estado_pago', 'periodo_vigencia_desde', 'periodo_vigencia_hasta',
        'id_empresa_suscripciones', 'es_administradora_suscripciones', 'id_cliente_facturado', 'id_suscripcion',
    ];

    /** «activos/permitidos»; solo los activos si aún no hay cupo (falta el SQL). */
    private static function textoEmpleados(array $r): string
    {
        $activos = (int) ($r['empleados_activos'] ?? 0);
        return isset($r['max_empleados']) ? $activos . '/' . (int) $r['max_empleados'] : (string) $activos;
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
            <page backtop="10mm" backbottom="10mm" backleft="10mm" backright="10mm" orientation="landscape">
                <div class="header">
                    <h1>Empresas del sistema</h1>
                    <h2>Listado de empresas (<?= count($rows) ?>)</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 17%">Razón social</th>
                            <th style="width: 13%">Nombre comercial</th>
                            <th style="width: 10%">RUC</th>
                            <th style="width: 4%">Est.</th>
                            <th style="width: 12%">Teléfono / Correo</th>
                            <th style="width: 9%">Provincia</th>
                            <th style="width: 9%">Ciudad</th>
                            <th style="width: 6%">Estado</th>
                            <th style="width: 6%">Usuarios</th>
                            <th style="width: 6%">Empl.</th>
                            <th style="width: 8%">Documentos</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) ($r['nombre'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['nombre_comercial'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['ruc'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['establecimiento'] ?? '')) ?></td>
                                <td><?= htmlspecialchars(trim((string) ($r['telefono'] ?? '') . ' ' . (string) ($r['mail'] ?? ''))) ?></td>
                                <td><?= htmlspecialchars((string) ($r['nombre_provincia'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string) ($r['nombre_ciudad'] ?? '')) ?></td>
                                <td><?= (($r['estado'] ?? '1') === '1') ? 'Activo' : 'Inactivo' ?></td>
                                <td><?= count($r['usuarios'] ?? []) ?>/<?= (int) ($r['max_usuarios'] ?? 3) ?></td>
                                <td><?= self::textoEmpleados($r) ?></td>
                                <td><?= self::textoDocumentos($r['doc_estado'] ?? null) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Empresas_' . date('Ymd_His') . '.pdf', 'D');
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

            $headers = ['Razón social', 'Nombre comercial', 'RUC', 'Est.', 'Dirección', 'Teléfono', 'Correo', 'Provincia', 'Ciudad', 'Estado', 'Usuarios', 'Máx. usuarios', 'Empleados activos', 'Máx. empleados', 'Empleados excedidos', 'Documentos legales'];
            $exportData = [];
            foreach ($rows as $r) {
                $exportData[] = [
                    (string) ($r['nombre'] ?? ''),
                    (string) ($r['nombre_comercial'] ?? ''),
                    (string) ($r['ruc'] ?? ''),
                    (string) ($r['establecimiento'] ?? ''),
                    (string) ($r['direccion'] ?? ''),
                    (string) ($r['telefono'] ?? ''),
                    (string) ($r['mail'] ?? ''),
                    (string) ($r['nombre_provincia'] ?? ''),
                    (string) ($r['nombre_ciudad'] ?? ''),
                    (($r['estado'] ?? '1') === '1') ? 'Activo' : 'Inactivo',
                    (string) count($r['usuarios'] ?? []),
                    (string) (int) ($r['max_usuarios'] ?? 3),
                    (string) (int) ($r['empleados_activos'] ?? 0),
                    isset($r['max_empleados']) ? (string) (int) $r['max_empleados'] : '',
                    isset($r['max_empleados']) ? (string) max(0, (int) $r['empleados_activos'] - (int) $r['max_empleados']) : '',
                    self::textoDocumentos($r['doc_estado'] ?? null),
                ];
            }

            (new \App\Services\ReportService())->exportToExcel('Empresas', $headers, $exportData, 'Empresas del sistema', 'Empresas del sistema');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Error al generar Excel: ' . $e->getMessage()]);
            exit;
        }
    }

    /**
     * AJAX: listado de empresas (tabla + paginación), para búsqueda y ordenamiento
     * en tiempo real sin recargar la página. Mismo patrón que
     * ConfigController::asientosTipoListAjax / UsuariosSistemaController::searchAjax.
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
        $perPage = \App\Helpers\PreferenciasHelper::porPaginaModulo('empresas_sistema');

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'nombre_comercial');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'nombre_comercial');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden);

        $result = $this->model->getTodosParaListado($idActual, $nivel, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden);
        $rows = $result['rows'];
        $total = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = $total > 0 ? min($page * $perPage, $total) : 0;

        $estadoDocs = (new \App\Services\DocumentosLegalesService())->getEstadoPorEmpresa();
        $rowsHtml = $this->renderFilasHtml($rows, $estadoDocs, $nivel);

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
    private function renderFilasHtml(array $rows, array $estadoDocs, int $nivel): string
    {
        $colspan = $nivel >= 3 ? 14 : 13;
        if (empty($rows)) {
            return '<tr><td colspan="' . $colspan . '" class="text-center py-5 text-muted"><i class="bi bi-building fs-3 d-block mb-2"></i>No se encontraron empresas.</td></tr>';
        }
        $html = '';
        foreach ($rows as $r) {
            $html .= $this->renderFilaEmpresa($r, $estadoDocs, $nivel);
        }
        return $html;
    }

    /**
     * Renderiza una fila <tr> de la tabla de empresas.
     */
    private function renderFilaEmpresa(array $r, array $estadoDocs, int $nivel): string
    {
        $usuarios = $r['usuarios'] ?? [];
        $estado = $r['estado'] ?? '1';
        $id = (int) ($r['id'] ?? 0);

        $html = '<tr class="empresa-row" role="button" tabindex="0"'
            . ' data-id="' . $id . '"'
            . ' data-nombre="' . htmlspecialchars($r['nombre'] ?? '') . '"'
            . ' data-nombre-comercial="' . htmlspecialchars($r['nombre_comercial'] ?? '') . '"'
            . ' data-ruc="' . htmlspecialchars($r['ruc'] ?? '') . '"'
            . ' data-establecimiento="' . htmlspecialchars($r['establecimiento'] ?? '') . '"'
            . ' data-direccion="' . htmlspecialchars($r['direccion'] ?? '') . '"'
            . ' data-telefono="' . htmlspecialchars($r['telefono'] ?? '') . '"'
            . ' data-mail="' . htmlspecialchars($r['mail'] ?? '') . '"'
            . ' data-nom-rep-legal="' . htmlspecialchars($r['nom_rep_legal'] ?? '') . '"'
            . ' data-ced-rep-legal="' . htmlspecialchars($r['ced_rep_legal'] ?? '') . '"'
            . ' data-cod-prov="' . htmlspecialchars($r['cod_prov'] ?? '') . '"'
            . ' data-cod-ciudad="' . htmlspecialchars($r['cod_ciudad'] ?? '') . '"'
            . ' data-nombre-contador="' . htmlspecialchars($r['nombre_contador'] ?? '') . '"'
            . ' data-ruc-contador="' . htmlspecialchars($r['ruc_contador'] ?? '') . '"'
            . ' data-estado="' . htmlspecialchars($estado) . '"'
            . ' data-valor-cobro="' . htmlspecialchars((string) ($r['valor_cobro'] ?? '')) . '"'
            . ' data-periodo-vigencia-desde="' . htmlspecialchars($r['periodo_vigencia_desde'] ?? '') . '"'
            . ' data-periodo-vigencia-hasta="' . htmlspecialchars($r['periodo_vigencia_hasta'] ?? '') . '"'
            . ' data-estado-pago="' . htmlspecialchars($r['estado_pago'] ?? 'pendiente') . '"'
            . ' data-obligado-contabilidad="' . htmlspecialchars($r['obligado_contabilidad'] ?? 'NO') . '"'
            . ' data-operadora-transporte="' . ((($r['factura_operadora_transporte'] ?? 'false') === 'true' || ($r['factura_operadora_transporte'] ?? false) === true) ? 'true' : 'false') . '"'
            . ' data-prestador-turistico="' . ((($r['es_prestador_turistico'] ?? 'false') === 'true' || ($r['es_prestador_turistico'] ?? false) === true) ? 'true' : 'false') . '"'
            . ' data-max-usuarios="' . (int) ($r['max_usuarios'] ?? 3) . '"'
            . ' data-max-empleados="' . (int) ($r['max_empleados'] ?? Empresa::MAX_EMPLEADOS_DEFECTO) . '"'
            // Vínculo a una controladora borrada/inexistente (ctrl_nombre vacío): se manda 0
            // para que el campo se vea vacío y, al guardar, el vínculo colgado se limpie.
            . ' data-id-empresa-suscripciones="' . (($r['ctrl_nombre'] ?? null) !== null ? (int) ($r['id_empresa_suscripciones'] ?? 0) : 0) . '"'
            . ' data-sin-cobro="' . (!empty($r['sin_cobro_suscripcion']) ? '1' : '0') . '"'
            . ' data-sin-cobro-motivo="' . htmlspecialchars((string) ($r['sin_cobro_motivo'] ?? '')) . '"'
            . ' data-sin-cobro-hasta="' . htmlspecialchars((string) ($r['sin_cobro_hasta'] ?? '')) . '"'
            . ' data-id-cliente-facturado="' . (int) ($r['id_cliente_facturado'] ?? 0) . '"'
            . ' data-id-suscripcion="' . (int) ($r['id_suscripcion'] ?? 0) . '"'
            . ' data-ctrl-label="' . htmlspecialchars(trim(($r['ctrl_nombre'] ?? '') . (!empty($r['ctrl_ruc']) ? ' — ' . $r['ctrl_ruc'] . ' (' . ($r['ctrl_estab'] ?? '') . ')' : ''))) . '"'
            . ' data-fact-label="' . htmlspecialchars(trim(($r['cli_nombre'] ?? '') . (!empty($r['cli_identificacion']) ? ' — ' . $r['cli_identificacion'] : ''))) . '"'
            . ' data-usuarios="' . count($usuarios) . '">';

        // Cada celda lleva data-col: el usuario oculta columnas y fija anchos desde el
        // dropdown de columnas (PreferenciasHelper), igual que en Proveedores.
        $txt = static fn($v) => ($v === null || trim((string) $v) === '') ? '<span class="text-muted">-</span>' : htmlspecialchars((string) $v);
        $badgeAdmin = '';
        if (!empty($r['sin_cobro_suscripcion'])) {
            $hastaReg = !empty($r['sin_cobro_hasta']) ? date('d-m-Y', strtotime((string) $r['sin_cobro_hasta'])) : 'indefinida';
            $titReg   = 'Sin cobro de suscripción (regalía) hasta ' . $hastaReg
                . (!empty($r['sin_cobro_motivo']) ? ' — Motivo: ' . $r['sin_cobro_motivo'] : '');
            $badgeAdmin .= ($r['regalia_vigente'] ?? 'no') === 'si'
                ? ' <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" title="' . htmlspecialchars($titReg) . '">Regalía</span>'
                : ' <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" title="' . htmlspecialchars($titReg) . ' (ya terminó)">Regalía vencida</span>';
        }
        $html .= '<td class="ps-3 fw-medium text-truncate" style="max-width:300px" data-col="nombre">' . $txt($r['nombre'] ?? '') . $badgeAdmin . '</td>';
        $html .= '<td class="text-truncate" style="max-width:200px" data-col="nombre_comercial">' . $txt($r['nombre_comercial'] ?? '') . '</td>';
        $html .= '<td data-col="ruc"><code class="text-secondary">' . htmlspecialchars($r['ruc'] ?? '') . '</code></td>';
        $html .= '<td class="text-center" data-col="establecimiento"><code class="text-secondary">' . htmlspecialchars($r['establecimiento'] ?? '001') . '</code></td>';
        $html .= '<td class="text-truncate" style="max-width:200px" data-col="direccion">' . $txt($r['direccion'] ?? '') . '</td>';
        $html .= '<td data-col="telefono">' . $txt($r['telefono'] ?? '') . '</td>';
        $html .= '<td data-col="mail">' . $txt($r['mail'] ?? '') . '</td>';
        $html .= '<td data-col="nombre_provincia">' . $txt($r['nombre_provincia'] ?? '') . '</td>';
        $html .= '<td data-col="nombre_ciudad">' . $txt($r['nombre_ciudad'] ?? '') . '</td>';
        $html .= '<td class="text-center" data-col="estado">' . ($estado === '1'
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>'
            : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Inactivo</span>') . '</td>';

        $maxUsu = (int) ($r['max_usuarios'] ?? 3);
        $cntUsu = count($usuarios);
        $clsUsu = $cntUsu >= $maxUsu
            ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25'
            : 'bg-light text-dark border';
        $html .= '<td class="text-center" data-col="usuarios"><span class="badge ' . $clsUsu . '" title="' . $cntUsu . ' de ' . $maxUsu . ' permitidos">' . $cntUsu . '/' . $maxUsu . '</span></td>';

        // Rojo = excedido; amarillo = cupo justo; una empresa sin empleados no se resalta.
        $cntEmp = (int) ($r['empleados_activos'] ?? 0);
        $maxEmp = isset($r['max_empleados']) ? (int) $r['max_empleados'] : null;
        $clsEmp = match (true) {
            $maxEmp !== null && $cntEmp > $maxEmp                  => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            $maxEmp !== null && $cntEmp > 0 && $cntEmp === $maxEmp => 'bg-warning bg-opacity-10 text-dark border border-warning',
            default                                               => 'bg-light text-dark border',
        };
        $titEmp = $cntEmp . ' empleados activos' . ($maxEmp !== null ? ' de ' . $maxEmp . ' permitidos' : '');
        $html .= '<td class="text-center" data-col="empleados"><span class="badge ' . $clsEmp . '" title="' . $titEmp . '">' . self::textoEmpleados($r) . '</span></td>';

        $ed = $estadoDocs[$id] ?? null;
        if ($ed === null) {
            $docTit = 'No se han enviado los documentos legales a esta empresa.';
            $docBadge = 'bg-danger';
            $docTxt = 'Sin enviar';
            $docIco = 'x-circle-fill';
            $docBtn = 'btn-danger';
        } elseif (($ed['estado'] ?? '') === 'aceptado') {
            $docTit = 'Documentos ACEPTADOS el ' . date('d-m-Y H:i:s', strtotime((string) $ed['aceptado_at']));
            $docBadge = 'bg-success';
            $docTxt = 'Aceptado';
            $docIco = 'check-circle-fill';
            $docBtn = 'btn-success';
        } else {
            $docTit = 'Enviados el ' . date('d-m-Y H:i:s', strtotime((string) $ed['enviado_at'])) . ', pendientes de aceptación.';
            $docBadge = 'bg-warning text-dark';
            $docTxt = 'Pendiente';
            $docIco = 'hourglass-split';
            $docBtn = 'btn-warning';
        }
        $html .= '<td class="text-center' . ($nivel >= 3 ? '' : ' pe-3') . '" data-col="documentos"><span class="badge ' . $docBadge . '" title="' . htmlspecialchars($docTit) . '" style="font-size:.72rem;"><i class="bi bi-' . $docIco . ' me-1"></i>' . $docTxt . '</span></td>';

        if ($nivel >= 3) {
            $accion = $ed === null ? 'enviar' : 'reenviar';
            $html .= '<td class="text-center pe-3 text-nowrap" onclick="event.stopPropagation()">'
                . '<button class="btn btn-sm ' . $docBtn . '" title="' . htmlspecialchars($docTit) . ' Clic para ' . $accion . '." onclick="enviarDocumentosLegales(' . $id . ', this)"><i class="bi bi-envelope-fill"></i></button> '
                . '<button class="btn btn-sm btn-outline-danger" onclick="eliminarEmpresa(' . $id . ')" title="Eliminar empresa"><i class="bi bi-trash"></i></button>'
                . '</td>';
        }

        $html .= '</tr>';

        return $html;
    }

    public function store(): void
    {
        $this->requireAuth();
        $this->requireNivel(3);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $data = [
            'nombre' => trim($_POST['nombre'] ?? ''),
            'nombre_comercial' => trim($_POST['nombre_comercial'] ?? ''),
            'ruc' => trim($_POST['ruc'] ?? ''),
            'establecimiento' => trim($_POST['establecimiento'] ?? ''),
            'direccion' => trim($_POST['direccion'] ?? ''),
            'telefono' => trim($_POST['telefono'] ?? ''),
            'tipo' => trim($_POST['tipo'] ?? '1'),
            'nom_rep_legal' => trim($_POST['nom_rep_legal'] ?? ''),
            'ced_rep_legal' => trim($_POST['ced_rep_legal'] ?? ''),
            'mail' => trim($_POST['mail'] ?? ''),
            'cod_prov' => trim($_POST['cod_prov'] ?? ''),
            'cod_ciudad' => trim($_POST['cod_ciudad'] ?? ''),
            'nombre_contador' => trim($_POST['nombre_contador'] ?? ''),
            'ruc_contador' => trim($_POST['ruc_contador'] ?? ''),
            'estado' => trim($_POST['estado'] ?? '1'),
            'obligado_contabilidad' => strtoupper(trim($_POST['obligado_contabilidad'] ?? 'NO')) === 'SI' ? 'SI' : 'NO',
            // Operadora de transporte comercial (Ficha SRI v2.34, Anexo 25): placa obligatoria en factura.
            'factura_operadora_transporte' => !empty($_POST['factura_operadora_transporte']) && $_POST['factura_operadora_transporte'] !== 'false' ? 'true' : 'false',
            // Prestador de servicios turísticos: habilita el cambio temporal de IVA (8% en feriados) en Productos.
            'es_prestador_turistico' => !empty($_POST['es_prestador_turistico']) && $_POST['es_prestador_turistico'] !== 'false' ? 'true' : 'false',
            'id_usuario' => (string) $idUsuario,
            'valor_cobro' => $_POST['valor_cobro'] ?? null,
            'periodo_vigencia_desde' => trim($_POST['periodo_vigencia_desde'] ?? ''),
            'periodo_vigencia_hasta' => trim($_POST['periodo_vigencia_hasta'] ?? ''),
            'estado_pago' => trim($_POST['estado_pago'] ?? 'pendiente'),
            'max_usuarios' => (int) ($_POST['max_usuarios'] ?? 3),
            'max_empleados' => $_POST['max_empleados'] ?? Empresa::MAX_EMPLEADOS_DEFECTO,
            'id_empresa_suscripciones' => $_POST['id_empresa_suscripciones'] ?? null,
            'id_cliente_facturado' => $_POST['id_cliente_facturado'] ?? null,
        ];

        $esAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

        // Toda empresa nueva debe quedar con su controladora de suscripciones (decisión del
        // usuario, 09-10-2026).
        if ((int) ($data['id_empresa_suscripciones'] ?? 0) <= 0) {
            $msg = 'Seleccione la empresa que controla las suscripciones.';
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => $msg]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', $msg];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        try {
            $id = $this->model->crear($data);
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            if ($data['es_prestador_turistico'] === 'true') {
                $this->auditarPrestadorTuristico($id, $idUsuario, false);
            }
            if ($idUsuario > 0) {
                $ea = new EmpresaAsignada();
                $ea->asignar($id, $idUsuario, $idUsuario);
            }
            $empCreada = $this->model->getPorId($id);
            if ($empCreada) {
                $_SESSION['id_empresa'] = $id;
                $_SESSION['ruc_empresa'] = $empCreada['ruc'] ?? '';
            }
            (new \App\Services\EmpresaInicializadorService())->inicializar($id, $idUsuario);

            // Crear usuario administrador (opcional, por check) + asignar combo de
            // submódulos + enviarle la invitación. No interrumpe la creación.
            $crearUsuario = !empty($_POST['crear_usuario_admin']);
            $idCombo      = (int) ($_POST['id_combo_submodulos'] ?? 0);
            $msgUsuario   = '';
            $usuarioOk    = true;
            if ($crearUsuario) {
                $res = $this->crearUsuarioAdminParaEmpresa($id, $data, $idUsuario, $idCombo);
                $msgUsuario = ' ' . $res['msg'];
                $usuarioOk  = $res['ok'];
            }

            // Los documentos legales (acuerdo de datos + contrato de uso) ya NO se
            // envían automáticamente al crear la empresa: quedan en estado "Sin
            // enviar" en el listado (getEstadoPorEmpresa devuelve null porque no
            // hay fila en empresas_documentos_envios) hasta que se envíen
            // manualmente con el botón de sobre, igual que a cualquier empresa
            // existente que aún no los tiene enviados.
            // Registrarla como cliente de la empresa que controla sus suscripciones
            // (para poder facturarle). No interrumpe la creación.
            $resCliente = $this->registrarComoClienteDeControladora(
                $empCreada ?? [],
                (int) $data['id_empresa_suscripciones'],
                $idUsuario
            );
            $usuarioOk = $usuarioOk && $resCliente['ok'];

            $msgOk = 'Empresa creada correctamente. Los documentos legales quedan pendientes de envío.';
            $msgOk .= $msgUsuario . ' ' . $resCliente['msg'];

            // Por AJAX el aviso lo da la vista (sin recargar); en sesión solo para el envío clásico.
            if ($esAjax) {
                $this->json(['ok' => true, 'id' => (int) $id, 'tipo' => $usuarioOk ? 'success' : 'warning', 'msg' => $msgOk]);
                return;
            }
            $_SESSION['empresas_msg'] = [$usuarioOk ? 'success' : 'warning', $msgOk];
        } catch (\InvalidArgumentException $e) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => $e->getMessage()]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', $e->getMessage()];
        } catch (\Throwable $e) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => 'Error al crear: ' . $e->getMessage()]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', 'Error al crear: ' . $e->getMessage()];
        }

        $this->redirect(BASE_URL . self::BASE_PATH);
    }

    /**
     * Registra la empresa recién creada en Clientes de su empresa controladora de
     * suscripciones. Es NO fatal: un fallo (sin correo, RUC inválido…) se avisa pero
     * no revierte la creación de la empresa.
     *
     * @return array{ok:bool, msg:string}
     */
    private function registrarComoClienteDeControladora(array $empresa, int $idControladora, int $idUsuario): array
    {
        if ($idControladora <= 0 || empty($empresa)) {
            return ['ok' => true, 'msg' => ''];
        }
        try {
            $service = new \App\Services\modulos\ClienteService(
                new \App\repositories\modulos\ClienteRepository(),
                new \App\Rules\modulos\ClienteRules(),
                new \App\Services\LogSistemaService()
            );
            $res = $service->registrarEmpresaComoCliente($empresa, $idControladora, $idUsuario);
            $msg = match ($res['estado']) {
                'creado'     => 'Se registró como cliente de la empresa controladora.',
                'reactivado' => 'Se reactivó su registro en clientes de la empresa controladora.',
                default      => 'Ya estaba registrada como cliente de la empresa controladora.',
            };
            return ['ok' => true, 'msg' => $msg];
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return ['ok' => false, 'msg' => 'No se pudo registrar como cliente: ' . $e->getMessage()];
        }
    }

    /**
     * Crea el usuario administrador de una empresa recién creada, lo asigna a la
     * empresa, le aplica el combo de submódulos elegido y le envía la invitación
     * de registro. Es NO fatal: cualquier fallo se reporta pero no revierte la
     * creación de la empresa.
     *
     * @return array{ok:bool, msg:string}
     */
    private function crearUsuarioAdminParaEmpresa(int $idEmpresa, array $data, int $idAdmin, int $idCombo): array
    {
        $correo = trim((string) ($data['mail'] ?? ''));
        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'msg' => 'No se creó el usuario administrador: la empresa no tiene un correo válido.'];
        }

        // Nombre del usuario: representante legal, o el nombre (comercial) de la empresa.
        $nombreUsuario = trim((string) ($data['nom_rep_legal'] ?? ''));
        if ($nombreUsuario === '') {
            $nombreUsuario = trim((string) ($data['nombre_comercial'] ?? $data['nombre'] ?? 'Administrador'));
        }

        try {
            $modelUsuario = new \App\models\Usuario();

            // Nivel 2 = Administrador de la empresa.
            $resultado = $modelUsuario->crearPorCorreo($nombreUsuario, $correo, $idAdmin, 2);
            $idNuevo   = (int) $resultado['id'];
            $token     = (string) $resultado['token'];

            // Asignar la empresa al nuevo usuario.
            (new EmpresaAsignada())->asignar($idEmpresa, $idNuevo, $idAdmin);

            // Aplicar el combo de submódulos (permisos totales) si se eligió uno.
            $msgCombo = '';
            if ($idCombo > 0) {
                $resCombo = (new \App\models\ComboSubmodulo())->aplicarAUsuario($idCombo, $idNuevo, $idEmpresa, $idAdmin);
                $msgCombo = !empty($resCombo['ok'])
                    ? ' Se asignaron ' . (int) $resCombo['aplicados'] . ' submódulos del combo «' . ($resCombo['combo']['nombre'] ?? '') . '».'
                    : ' (No se pudo aplicar el combo de submódulos).';
            }

            // Enviar la invitación de registro al usuario.
            $correoOk = false;
            if ($token !== '') {
                $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $urlInvite = $scheme . '://' . $host . rtrim(BASE_URL, '/') . '/registro/index/' . urlencode($correo) . '/' . $token;

                require_once MVC_APP . '/helpers/mail.php';
                $correoOk = enviar_correo_nuevo_usuario($nombreUsuario, $correo, $urlInvite);
            }

            $msgCorreo = $correoOk
                ? ' Se envió la invitación de registro a ' . $correo . '.'
                : ' (Usuario creado, pero no se pudo enviar la invitación por correo).';

            return ['ok' => true, 'msg' => 'Usuario administrador creado.' . $msgCombo . $msgCorreo];
        } catch (\InvalidArgumentException $e) {
            // Caso típico: el correo ya pertenece a otro usuario.
            return ['ok' => false, 'msg' => 'No se creó el usuario administrador: ' . $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => 'No se creó el usuario administrador: ' . $e->getMessage()];
        }
    }

    public function update(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $esAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => 'ID inválido.']);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', 'ID inválido.'];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        if ($nivel < 3) {
            $empAsignada = new EmpresaAsignada();
            $misEmpresas = $empAsignada->getEmpresasDeUsuario((int) $_SESSION['id_usuario']);
            $ids = array_column($misEmpresas, 'id_empresa');
            if (!in_array($id, $ids)) {
                if ($esAjax) {
                    $this->json(['ok' => false, 'error' => 'No tiene permiso para editar esta empresa.']);
                    return;
                }
                $_SESSION['empresas_msg'] = ['danger', 'No tiene permiso para editar esta empresa.'];
                $this->redirect(BASE_URL . self::BASE_PATH);
            }
        }

        $allKeys = ['nombre', 'nombre_comercial', 'ruc', 'establecimiento', 'direccion', 'telefono', 'mail', 'nom_rep_legal', 'ced_rep_legal', 'cod_prov', 'cod_ciudad', 'nombre_contador', 'ruc_contador', 'estado', 'valor_cobro', 'periodo_vigencia_desde', 'periodo_vigencia_hasta', 'estado_pago', 'obligado_contabilidad', 'max_usuarios', 'id_empresa_suscripciones', 'es_administradora_suscripciones', 'id_cliente_facturado', 'id_suscripcion', 'factura_operadora_transporte'];
        if ($nivel < 3) {
            $allKeys = array_values(array_diff($allKeys, self::CAMPOS_SOLO_SUPERADMIN));
        }
        // El checkbox del switch se normaliza a 'true'/'false' (el hidden del form
        // garantiza que la clave siempre llegue, también cuando está desmarcado).
        if (array_key_exists('factura_operadora_transporte', $_POST)) {
            $_POST['factura_operadora_transporte'] =
                (!empty($_POST['factura_operadora_transporte']) && $_POST['factura_operadora_transporte'] !== 'false') ? 'true' : 'false';
        }
        // Prestador de servicios turísticos: solo el superadmin la marca o desmarca. Un admin (nivel 2)
        // que edita su propia empresa no puede habilitarse el IVA reducido por su cuenta.
        $prestadorAntes = null;
        if (array_key_exists('es_prestador_turistico', $_POST) && $nivel >= 3) {
            $allKeys[] = 'es_prestador_turistico';
            $_POST['es_prestador_turistico'] =
                (!empty($_POST['es_prestador_turistico']) && $_POST['es_prestador_turistico'] !== 'false') ? 'true' : 'false';
            $prestadorAntes = $this->model->esPrestadorTuristico($id);
        }
        // Cupo de empleados activos: es parte del plan contratado, solo lo cambia el superadmin.
        $maxEmpleadosAntes = null;
        if (array_key_exists('max_empleados', $_POST) && $nivel >= 3) {
            $allKeys[] = 'max_empleados';
            $maxEmpleadosAntes = $this->model->getMaxEmpleados($id);
        }
        $data = [];
        foreach ($allKeys as $k) {
            if (array_key_exists($k, $_POST)) {
                if ($k === 'valor_cobro') {
                    $data[$k] = $_POST[$k] === '' ? null : (float) $_POST[$k];
                } else {
                    $data[$k] = trim($_POST[$k] ?? '');
                }
                if ($k === 'estado' && $data[$k] === '') {
                    $data[$k] = '1';
                }
                if ($k === 'estado_pago' && $data[$k] === '') {
                    $data[$k] = 'pendiente';
                }
            }
        }

        // Regalía (sin cobro de suscripción): solo nivel 3, motivo obligatorio y auditada.
        $regaliaAntes = null;
        if (array_key_exists('sin_cobro_suscripcion', $_POST) && (int) ($_SESSION['nivel'] ?? 1) >= 3) {
            $sinCobro = !empty($_POST['sin_cobro_suscripcion']) && $_POST['sin_cobro_suscripcion'] !== '0';
            $motivo   = trim((string) ($_POST['sin_cobro_motivo'] ?? ''));
            if ($sinCobro && $motivo === '') {
                $msg = 'Indique el motivo de la regalía (sin cobro de suscripción).';
                if ($esAjax) {
                    $this->json(['ok' => false, 'error' => $msg]);
                    return;
                }
                $_SESSION['empresas_msg'] = ['danger', $msg];
                $this->redirect(BASE_URL . self::BASE_PATH);
            }
            $data['sin_cobro_suscripcion'] = $sinCobro ? '1' : '0';
            $data['sin_cobro_motivo']      = $sinCobro ? $motivo : '';
            $data['sin_cobro_hasta']       = $sinCobro ? trim((string) ($_POST['sin_cobro_hasta'] ?? '')) : '';
            $regaliaAntes = $this->model->getRegalia($id);
        }

        try {
            if ($this->model->actualizar($id, $data)) {
                $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
                if ($regaliaAntes !== null) {
                    $this->auditarRegalia($id, $idUsuario, $regaliaAntes);
                    \App\Services\VigenciaSuscripcionService::invalidar($id);
                }
                if ($prestadorAntes !== null) {
                    $this->auditarPrestadorTuristico($id, $idUsuario, $prestadorAntes);
                }
                if ($maxEmpleadosAntes !== null) {
                    $this->auditarMaxEmpleados($id, $idUsuario, $maxEmpleadosAntes);
                }
                (new \App\Services\EmpresaInicializadorService())->inicializar($id, $idUsuario);

                // Empresas registradas por la migración quedan con notificación
                // pendiente: al primer "guardar" del superadmin se envían la
                // invitación del usuario administrador y los documentos legales,
                // y se limpia la marca (una sola vez).
                $msgNotif = $this->enviarNotificacionesPendientes($id, $idUsuario);

                // Por AJAX el aviso lo da la vista (el modal queda abierto, sin recargar): el mensaje
                // va solo en la respuesta. En sesión solo para el envío clásico, que sí recarga.
                if ($esAjax) {
                    $this->json(['ok' => true, 'msg' => 'Empresa actualizada correctamente.' . $msgNotif]);
                    return;
                }
                $_SESSION['empresas_msg'] = ['success', 'Empresa actualizada correctamente.' . $msgNotif];
            } else {
                if ($esAjax) {
                    $this->json(['ok' => false, 'error' => 'Error al actualizar.']);
                    return;
                }
                $_SESSION['empresas_msg'] = ['danger', 'Error al actualizar.'];
            }
        } catch (\InvalidArgumentException $e) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => $e->getMessage()]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', $e->getMessage()];
        } catch (\Throwable $e) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => 'Error: ' . $e->getMessage()]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', 'Error: ' . $e->getMessage()];
        }

        $this->redirect(BASE_URL . self::BASE_PATH);
    }

    /**
     * Si la empresa quedó marcada `notificacion_pendiente` (registrada por la
     * migración desde el sistema anterior), envía —una sola vez, al actualizarla—
     * la invitación de registro al usuario administrador y los documentos legales,
     * y limpia la marca. No es fatal: cualquier fallo se reporta pero no revierte
     * la actualización.
     *
     * @return string Texto para adjuntar al mensaje de éxito (vacío si no aplica).
     */
    private function enviarNotificacionesPendientes(int $idEmpresa, int $idUsuario): string
    {
        $db = Database::getConnection();
        // Asegura la columna (compatibilidad con instalaciones sin la migración aplicada).
        try {
            \App\Services\MigracionMysql\MigracionMysqlService::asegurarColumnaNotificacion($db);
        } catch (\Throwable $e) {
            return ''; // sin la columna no hay nada pendiente que enviar
        }

        $st = $db->prepare("SELECT mail, notificacion_pendiente FROM empresas WHERE id = :id LIMIT 1");
        $st->execute([':id' => $idEmpresa]);
        $emp = $st->fetch(PDO::FETCH_ASSOC);
        if (!$emp) { return ''; }
        $pendiente = in_array($emp['notificacion_pendiente'], [true, 't', '1', 1], true);
        if (!$pendiente) { return ''; }

        $partes = [];

        // 1) Invitación del usuario administrador: nivel 2, asignado a la empresa,
        //    aún sin registrarse (conserva token). Se busca por el correo de la empresa.
        $correoEmp = trim((string) ($emp['mail'] ?? ''));
        try {
            $su = $db->prepare(
                "SELECT u.id, u.nombre, u.mail, u.token
                   FROM usuarios u
                   JOIN empresa_asignada ea ON ea.id_usuario = u.id
                  WHERE ea.id_empresa = :e
                    AND u.nivel = 2
                    AND COALESCE(u.token,'') <> ''
                    AND (:mail = '' OR LOWER(u.mail) = LOWER(:mail))
                  ORDER BY u.id DESC
                  LIMIT 1"
            );
            $su->execute([':e' => $idEmpresa, ':mail' => $correoEmp]);
            $usr = $su->fetch(PDO::FETCH_ASSOC);
            if ($usr && trim((string) $usr['mail']) !== '' && trim((string) $usr['token']) !== '') {
                $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $urlInvite = $scheme . '://' . $host . rtrim(BASE_URL, '/') . '/registro/index/' . urlencode((string) $usr['mail']) . '/' . (string) $usr['token'];
                require_once MVC_APP . '/helpers/mail.php';
                $ok = enviar_correo_nuevo_usuario((string) $usr['nombre'], (string) $usr['mail'], $urlInvite);
                $partes[] = $ok
                    ? 'Se envió la invitación de registro a ' . $usr['mail'] . '.'
                    : 'No se pudo enviar la invitación de registro al usuario.';
            }
        } catch (\Throwable $e) {
            $partes[] = 'No se pudo enviar la invitación de registro: ' . $e->getMessage();
        }

        // 2) Documentos legales (acuerdo de datos + contrato de uso).
        $errDocs = (new \App\Services\DocumentosLegalesService())->enviarAEmpresaSinFallar($idEmpresa, $idUsuario);
        $partes[] = $errDocs === null
            ? 'Se enviaron los documentos legales.'
            : 'No se pudieron enviar los documentos legales: ' . $errDocs;

        // 3) Limpiar la marca (aunque algún envío falle, para no reintentar en cada guardado).
        $db->prepare("UPDATE empresas SET notificacion_pendiente = false WHERE id = :id")
           ->execute([':id' => $idEmpresa]);

        return ' ' . implode(' ', $partes);
    }

    /**
     * AJAX: buscador de empresas (para "Empresa que controla las suscripciones").
     * GET: q → [{id, label}]
     */
    public function buscarEmpresasJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $q = trim($_GET['q'] ?? '');

        // Todas las palabras escritas, en cualquier orden y sin distinguir tildes.
        $params    = [];
        $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['nombre', 'nombre_comercial', 'ruc'], $q, $params, 'ac'
        );
        $filtro = $condicion !== '' ? "AND {$condicion}" : '';

        $db = Database::getConnection();
        $st = $db->prepare(
            "SELECT id, COALESCE(NULLIF(nombre_comercial,''), nombre) AS nombre, ruc, establecimiento
             FROM empresas
             WHERE eliminado = false
               {$filtro}
             ORDER BY nombre_comercial, nombre
             LIMIT 20"
        );
        $st->execute($params);

        $data = array_map(static fn($r) => [
            'id'    => (int) $r['id'],
            'label' => $r['nombre'] . ' — ' . $r['ruc'] . ' (' . $r['establecimiento'] . ')',
        ], $st->fetchAll(PDO::FETCH_ASSOC));

        $this->json(['ok' => true, 'data' => $data]);
    }

    /**
     * AJAX: buscador de clientes de la empresa controladora
     * (para "Empresa a la que facturamos / reventa").
     * GET: q, id_empresa (controladora) → [{id, label}]
     */
    /**
     * Suscripciones de un cliente en la controladora, para elegir cuál cubre a
     * esta empresa (reventa donde el cliente tiene varias suscripciones).
     */
    public function suscripcionesClienteJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idControladora = (int) ($_GET['id_controladora'] ?? 0);
        $idCliente      = (int) ($_GET['id_cliente'] ?? 0);

        if ($idControladora <= 0 || $idCliente <= 0) {
            $this->json(['ok' => true, 'data' => []]);
            return;
        }

        try {
            $repo = new \App\repositories\modulos\SuscripcionesRepository();
            $this->json(['ok' => true, 'data' => $repo->getListaPorCliente($idControladora, $idCliente)]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage(), 'data' => []]);
        }
    }

    /**
     * Reenvía los documentos legales (acuerdo de datos + contrato de uso) al
     * correo de una empresa ya existente.
     */
    public function enviarDocumentosLegales(): void
    {
        $this->requireAuth();
        $this->requireNivel(3);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.']);
            return;
        }

        $idEmpresa = (int) ($_POST['id'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['ok' => false, 'error' => 'Empresa no válida.']);
            return;
        }

        try {
            $res = (new \App\Services\DocumentosLegalesService())
                ->enviarAEmpresa($idEmpresa, (int) ($_SESSION['id_usuario'] ?? 0));
            $this->json(['ok' => true, 'msg' => 'Documentos enviados a ' . $res['correo'] . '.']);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /** Historial de envíos/aceptaciones de documentos legales de una empresa. */
    public function historialDocumentosLegalesJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['ok' => false, 'error' => 'Empresa no válida.', 'data' => []]);
            return;
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        $rows = (new \App\Services\DocumentosLegalesService())->getEnviosDeEmpresa($idEmpresa);
        $this->json(['ok' => true, 'data' => $rows, 'puede_enviar' => (int) ($_SESSION['nivel'] ?? 1) >= 3]);
    }

    /**
     * Descarga/visualiza el PDF de un documento legal de una empresa
     * (con la versión que realmente se le envió).
     */
    public function descargarDocumentoLegal(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id'] ?? 0);
        $tipo      = trim($_GET['tipo'] ?? 'acuerdo_datos');

        if ($idEmpresa <= 0) {
            http_response_code(400);
            echo 'Empresa no válida.';
            return;
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        try {
            $res = (new \App\Services\DocumentosLegalesService())->generarPdfParaEmpresa($idEmpresa, $tipo);

            // Descarga directa del archivo (no visualización en el navegador).
            if (ob_get_length()) {
                ob_end_clean();
            }
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $res['nombre'] . '"');
            header('Content-Length: ' . strlen($res['bin']));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            echo $res['bin'];
        } catch (\Throwable $e) {
            http_response_code(404);
            echo htmlspecialchars($e->getMessage());
        }
    }

    /**
     * Auditoría de la regalía (sin cobro de suscripción): exonerar a una empresa de pagar
     * no puede quedar sin rastro. Solo registra si cambió algo; un fallo aquí no revierte
     * el guardado ya hecho.
     */
    private function auditarRegalia(int $idEmpresa, int $idUsuario, array $antes): void
    {
        try {
            $despues = $this->model->getRegalia($idEmpresa);
            if ($despues === [] || $despues == $antes) {
                return;
            }
            $accion = !empty($despues['sin_cobro_suscripcion']) && empty($antes['sin_cobro_suscripcion'])
                ? 'REGALIA_ACTIVAR'
                : (empty($despues['sin_cobro_suscripcion']) && !empty($antes['sin_cobro_suscripcion'])
                    ? 'REGALIA_QUITAR' : 'REGALIA_MODIFICAR');
            (new \App\Services\LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, $accion, 'empresas', $idEmpresa, $antes, $despues
            );
        } catch (\Throwable $e) {
            error_log('EmpresasSistemaController::auditarRegalia ' . $e->getMessage());
        }
    }

    /**
     * Auditoría de la marca "prestador de servicios turísticos": habilita a la empresa a bajar el IVA
     * de sus productos (8% en feriados), así que debe quedar quién la cambió y cuándo.
     * Solo registra si cambió; un fallo aquí no revierte el guardado ya hecho.
     */
    private function auditarPrestadorTuristico(int $idEmpresa, int $idUsuario, bool $antes): void
    {
        try {
            $despues = $this->model->esPrestadorTuristico($idEmpresa);
            if ($despues === $antes) {
                return;
            }
            (new \App\Services\LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, $despues ? 'PRESTADOR_TURISTICO_ACTIVAR' : 'PRESTADOR_TURISTICO_QUITAR', 'empresas', $idEmpresa,
                ['es_prestador_turistico' => $antes ? 'true' : 'false'],
                ['es_prestador_turistico' => $despues ? 'true' : 'false']
            );
        } catch (\Throwable $e) {
            error_log('EmpresasSistemaController::auditarPrestadorTuristico ' . $e->getMessage());
        }
    }

    /** Auditoría del cupo de empleados activos. Solo si cambió; un fallo aquí no revierte el guardado. */
    private function auditarMaxEmpleados(int $idEmpresa, int $idUsuario, int $antes): void
    {
        try {
            $despues = $this->model->getMaxEmpleados($idEmpresa);
            if ($despues === null || $despues === $antes) {
                return;
            }
            (new \App\Services\LogSistemaService())->registrar(
                $idUsuario, $idEmpresa, 'CUPO_EMPLEADOS', 'empresas', $idEmpresa,
                ['max_empleados' => $antes], ['max_empleados' => $despues]
            );
        } catch (\Throwable $e) {
            error_log('EmpresasSistemaController::auditarMaxEmpleados ' . $e->getMessage());
        }
    }

    public function buscarClientesJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $q = trim($_GET['q'] ?? '');
        $idEmpresa = (int) ($_GET['id_empresa'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['ok' => false, 'error' => 'Seleccione primero la empresa que controla las suscripciones.', 'data' => []]);
            return;
        }

        // Clientes de todos los establecimientos de la controladora (mismo RUC).
        $data = (new \App\repositories\modulos\SuscripcionesRepository())->buscarClientesControladora($idEmpresa, $q);

        $this->json(['ok' => true, 'data' => $data]);
    }

    /**
     * AJAX: provincias (retorna JSON)
     */
    public function provinciasJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);
        $model = new Provincia();
        $this->json(['provincias' => $model->getTodas()]);
    }

    /**
     * AJAX: ciudades por provincia (retorna JSON). GET: cod_prov
     */
    public function ciudadesJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);
        $codProv = trim($_GET['cod_prov'] ?? '');
        $model = new Ciudad();
        $ciudades = $codProv !== '' ? $model->getPorProvincia($codProv) : [];
        $this->json(['ciudades' => $ciudades]);
    }

    /**
     * AJAX: consulta identificación (RUC/cédula) al SRI. GET: numero
     */
    public function sriIdentificacionJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $numero = trim($_GET['numero'] ?? $_POST['numero'] ?? '');
        if ($numero === '') {
            $this->json(['ok' => false, 'error' => 'Ingrese el número de identificación.']);
            return;
        }

        // Soltar el candado de la sesión antes de esperar al SRI: si no, las demás peticiones
        // del usuario hacen fila hasta que responda.
        session_write_close();

        $service = new SriIdentificationService();
        $resultado = $service->consultar($numero);
        $this->json($resultado);
    }

    /**
     * AJAX: usuarios asignados a una empresa (retorna JSON)
     */
    public function usuariosEmpresaJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['usuarios' => []]);
            return;
        }

        $model = new EmpresaAsignada();
        // Sin super admin: no ocupan cupo y tienen acceso a todas las empresas.
        $usuarios = $model->getUsuariosDeEmpresa($idEmpresa, true);

        $idActual = (int) $_SESSION['id_usuario'];
        $html = '';
        foreach ($usuarios as $u) {
            $nivel = (int) ($u['nivel'] ?? 1);
            $badge = $nivel >= 3 ? 'danger' : ($nivel >= 2 ? 'info' : 'secondary');
            $nivelTxt = $nivel >= 3 ? 'Super Admin' : ($nivel >= 2 ? 'Admin' : 'Usuario');
            $puedeQuitar = (int) ($u['usu_asignador'] ?? 0) === $idActual
                && !(new \App\Rules\PermisosModulosRules())->bloqueaQuitarEmpresa(
                    $idActual,
                    (int) ($_SESSION['nivel'] ?? 1),
                    (int) ($u['id_usuario'] ?? 0),
                    $nivel
                );
            $html .= '<tr><td>' . htmlspecialchars($u['nombre'] ?? '') . '</td>';
            $html .= '<td><code>' . htmlspecialchars($u['cedula'] ?? '') . '</code></td>';
            $html .= '<td>' . htmlspecialchars($u['mail'] ?? '—') . '</td>';
            $html .= '<td><span class="badge bg-' . $badge . '">' . htmlspecialchars($nivelTxt) . '</span></td>';
            $html .= '<td class="text-end">';
            if ($puedeQuitar) {
                $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-quitar-usuario-empresa" data-id="' . (int)($u['id_registro'] ?? 0) . '" title="Quitar"><i class="bi bi-trash"></i></button>';
            } else {
                $html .= '<span class="text-muted small">Asignado por otro</span>';
            }
            $html .= '</td></tr>';
        }

        $this->json(['html' => $html, 'usuarios' => $usuarios]);
    }

    /**
     * AJAX: usuarios disponibles para asignar a una empresa (retorna JSON)
     */
    public function usuariosDisponiblesEmpresaJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id_empresa'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['usuarios' => []]);
            return;
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        $buscar = trim($_GET['q'] ?? '');
        $idActual = (int) $_SESSION['id_usuario'];
        $nivel = (int) $_SESSION['nivel'];

        $model = new EmpresaAsignada();
        $usuarios = $model->getUsuariosDisponiblesParaEmpresa($idEmpresa, $idActual, $nivel, $buscar);

        $this->json(['usuarios' => $usuarios]);
    }

    /**
     * AJAX: documentos de una empresa (retorna JSON)
     */
    public function documentosEmpresaJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['documentos' => [], 'html' => '']);
            return;
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        $model = new EmpresaDocumento();
        $docs = $model->getPorEmpresa($idEmpresa);

        $base = rtrim(BASE_URL, '/');
        $html = '';
        foreach ($docs as $d) {
            $tipo = $d['tipo_documento'] ?? 'otro';
            $tipoTxt = match ($tipo) {
                'contrato' => 'Contrato',
                'ruc' => 'RUC',
                'licencia' => 'Licencia',
                'poder' => 'Poder',
                default => 'Otro',
            };
            $desc = htmlspecialchars($d['descripcion'] ?? $d['nombre_original'] ?? '');
            $urlDescarga = $base . '/config/empresas-sistema?action=descargarDocumento&id=' . (int) $d['id'];
            $html .= '<tr><td><span class="badge bg-secondary">' . $tipoTxt . '</span></td>';
            $html .= '<td>' . htmlspecialchars($d['nombre_original'] ?? '') . '</td>';
            $html .= '<td class="small text-muted">' . $desc . '</td>';
            $html .= '<td class="text-end"><a href="' . htmlspecialchars($urlDescarga) . '" class="btn btn-sm btn-outline-primary" target="_blank"><i class="bi bi-download"></i></a> ';
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-doc" data-id="' . (int) $d['id'] . '" title="Eliminar"><i class="bi bi-trash"></i></button></td></tr>';
        }

        $this->json(['documentos' => $docs, 'html' => $html]);
    }

    /**
     * Obtener establecimientos de una empresa en JSON/HTML
     */
    public function establecimientosEmpresaJson(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_GET['id'] ?? 0);
        if ($idEmpresa <= 0) {
            $this->json(['establecimientos' => [], 'html' => '']);
            return;
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        $establecimientos = $this->model->getEstablecimientos($idEmpresa);
        $html = '';
        foreach ($establecimientos as $e) {
            $json = htmlspecialchars(json_encode($e), ENT_QUOTES, 'UTF-8');
            $tipoTxt = htmlspecialchars($e['tipo'] ?? 'Sucursal');
            $estadoTxt = (strtolower($e['estado'] ?? '') === 'activo') ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-danger">Inactivo</span>';
            $html .= '<tr>';
            $html .= '<td class="fw-bold"><code>' . htmlspecialchars($e['codigo'] ?? '') . '</code></td>';
            $html .= '<td>' . htmlspecialchars($e['nombre'] ?? '') . '</td>';
            $html .= '<td><span class="badge bg-info bg-opacity-10 text-info border border-info">' . $tipoTxt . '</span></td>';
            $html .= '<td>' . $estadoTxt . '</td>';
            $html .= '<td class="text-end">';
            $html .= '<button type="button" class="btn btn-sm btn-outline-primary btn-edit-est" data-est=\'' . $json . '\' title="Editar"><i class="bi bi-pencil"></i></button> ';
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-eliminar-est" data-id="' . (int) $e['id'] . '" title="Eliminar"><i class="bi bi-trash"></i></button>';
            $html .= '</td>';
            $html .= '</tr>';
        }

        $this->json(['establecimientos' => $establecimientos, 'html' => $html]);
    }

    /**
     * Actualizar un establecimiento (desde el sistema)
     */
    public function updateEstablecimiento(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID de establecimiento inválido.']);
            return;
        }

        try {
            $res = $this->model->actualizarEstablecimiento($id, $_POST);
            $this->json(['ok' => $res, 'msg' => $res ? 'Establecimiento actualizado.' : 'No se realizaron cambios.']);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Eliminar un establecimiento de una empresa. Bloqueado si es el matriz, si es
     * el único establecimiento activo de la empresa, o si alguno de sus puntos de
     * emisión ya tiene documentos emitidos (ver Empresa::deleteEstablecimiento()).
     * Alternativa cuando no se puede eliminar: marcarlo "inactivo" con
     * updateEstablecimiento (campo estado) en vez de borrarlo.
     */
    public function deleteEstablecimiento(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Método no permitido.']);
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'ID de establecimiento inválido.']);
            return;
        }

        $est = $this->model->getEstablecimientoById($id);
        if ($est === null) {
            $this->json(['ok' => false, 'error' => 'Establecimiento no encontrado.']);
            return;
        }

        $this->verificarAccesoEmpresa((int) $est['id_empresa']);

        try {
            $res = $this->model->deleteEstablecimiento($id, (int) $est['id_empresa']);
            $this->json(['ok' => $res, 'msg' => $res ? 'Establecimiento eliminado.' : 'No se pudo eliminar.']);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Subir documento para una empresa
     */
    public function uploadDocumento(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $idEmpresa = (int) ($_POST['id_empresa'] ?? 0);
        if ($idEmpresa <= 0) {
            $_SESSION['empresas_msg'] = ['danger', 'Empresa inválida.'];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $this->verificarAccesoEmpresa($idEmpresa);

        if (empty($_FILES['archivo']['name']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['empresas_msg'] = ['danger', 'Seleccione un archivo válido.'];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $extPermitidas = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'xls', 'xlsx'];
        $nomOrig = $_FILES['archivo']['name'];
        $ext = strtolower(pathinfo($nomOrig, PATHINFO_EXTENSION));
        if (!in_array($ext, $extPermitidas, true)) {
            $_SESSION['empresas_msg'] = ['danger', 'Tipo de archivo no permitido. Use: ' . implode(', ', $extPermitidas)];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $dir = MVC_ROOT . '/storage/empresa_documentos';
        $nomGuardado = $idEmpresa . '_' . uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $nomOrig);
        $ruta = $dir . '/' . $nomGuardado;

        if (!move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta)) {
            $_SESSION['empresas_msg'] = ['danger', 'Error al guardar el archivo.'];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $tipoDoc = trim($_POST['tipo_documento'] ?? 'otro');
        $descripcion = trim($_POST['descripcion'] ?? '');

        try {
            $model = new EmpresaDocumento();
            $model->crear($idEmpresa, $tipoDoc, $nomGuardado, $nomOrig, $descripcion !== '' ? $descripcion : null);
            $_SESSION['empresas_msg'] = ['success', 'Documento subido correctamente.'];
        } catch (\Throwable $e) {
            @unlink($ruta);
            $_SESSION['empresas_msg'] = ['danger', 'Error: ' . $e->getMessage()];
        }

        $this->redirect(BASE_URL . self::BASE_PATH);
    }

    /**
     * Eliminar documento
     */
    public function deleteDocumento(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->json(['ok' => false, 'msg' => 'ID inválido']);
            return;
        }

        $model = new EmpresaDocumento();
        $doc = $model->getPorId($id);
        if ($doc === null) {
            $this->json(['ok' => false, 'msg' => 'Documento no encontrado']);
            return;
        }

        $this->verificarAccesoEmpresa((int) $doc['id_empresa']);

        $ruta = MVC_ROOT . '/storage/empresa_documentos/' . ($doc['nombre_archivo'] ?? '');
        if (file_exists($ruta)) {
            @unlink($ruta);
        }
        $model->eliminar($id);
        $this->json(['ok' => true]);
    }

    /**
     * Descargar documento
     */
    public function descargarDocumento(): void
    {
        $this->requireAuth();
        $this->requireNivel(2);

        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        $model = new EmpresaDocumento();
        $doc = $model->getPorId($id);
        if ($doc === null) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        $this->verificarAccesoEmpresa((int) $doc['id_empresa']);

        $ruta = MVC_ROOT . '/storage/empresa_documentos/' . ($doc['nombre_archivo'] ?? '');
        if (!file_exists($ruta)) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        $nomOrig = $doc['nombre_original'] ?? 'documento';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($nomOrig) . '"');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    private function verificarAccesoEmpresa(int $idEmpresa): void
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        if ($nivel >= 3) return;

        $empAsignada = new EmpresaAsignada();
        $misEmpresas = $empAsignada->getEmpresasDeUsuario((int) $_SESSION['id_usuario']);
        $ids = array_column($misEmpresas, 'id_empresa');
        if (!in_array($idEmpresa, array_map('intval', $ids))) {
            if ($this->isAjax()) {
                $this->json(['ok' => false, 'msg' => 'Sin permiso'], 403);
            }
            $_SESSION['empresas_msg'] = ['danger', 'No tiene permiso para esta empresa.'];
            header('Location: ' . BASE_URL . self::BASE_PATH);
            exit;
        }
    }

    private function isAjax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    private function requireNivel(int $min): void
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 0);
        if ($nivel < $min) {
            $_SESSION['empresas_msg'] = ['danger', 'No tiene permisos.'];
            header('Location: ' . BASE_URL . '/config');
            exit;
        }
    }

    public function delete(): void
    {
        $this->requireAuth();
        $this->requireNivel(3);

        $id = (int) ($_POST['id'] ?? 0);
        $esAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

        if ($id <= 0) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => 'ID de empresa inválido.']);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', 'ID de empresa inválido.'];
            $this->redirect(BASE_URL . self::BASE_PATH);
        }

        try {
            $idUsuario = (int) $_SESSION['id_usuario'];
            if ($this->model->eliminar($id, $idUsuario)) {
                if ($esAjax) {
                    $this->json(['ok' => true, 'msg' => 'Empresa eliminada correctamente.']);
                    return;
                }
                $_SESSION['empresas_msg'] = ['success', 'Empresa eliminada correctamente.'];
            }
        } catch (\Throwable $e) {
            if ($esAjax) {
                $this->json(['ok' => false, 'error' => $e->getMessage()]);
                return;
            }
            $_SESSION['empresas_msg'] = ['danger', $e->getMessage()];
        }

        $this->redirect(BASE_URL . self::BASE_PATH);
    }
}
