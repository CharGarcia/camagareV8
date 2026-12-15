<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\core\Controller;
use App\repositories\modulos\IngresoRepository;
use App\Services\modulos\IngresoService;
use App\Rules\modulos\IngresoRules;
use App\Services\LogSistemaService;
use App\models\Empresa;

class IngresosController extends BaseModuloController
{
    private IngresoService $service;
    private IngresoRepository $repository;

    protected function getRutaModulo(): string
    {
        return 'modulos/ingresos';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new IngresoRepository();
        $this->service    = new IngresoService(
            $this->repository,
            new IngresoRules(),
            new LogSistemaService()
        );
    }

    /** Buscador predictivo de cuentas contables de movimiento para la grilla manual de ingresos. */
    public function searchCuentasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');

        $repoCta = new \App\repositories\modulos\PlanCuentaRepository();
        $cuentas = $repoCta->searchCuentas($idEmpresa, $q, '', 20);
        echo json_encode(['ok' => true, 'data' => $cuentas]);
        exit;
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        // Orden múltiple (Shift+clic): la vista lo manda como `orden=col:DIR,col:DIR`.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $totalPages = (int) ceil($result['total'] / $perPage);

        $empresaModel = new Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        $puntos = [];
        if (!empty($establecimientos)) {
            $secRepo = new \App\repositories\SecuencialRepository();
            foreach ($empresaModel->getPuntosEmision((int) $establecimientos[0]['id']) as $p) {
                $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Ingresos');
                if (empty($config['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
        }
        // Series REALMENTE usadas en ingresos guardados, para el filtro "Serie"
        // del buscador — a diferencia de $puntos (solo sirve para elegir la
        // serie de un ingreso NUEVO), esto incluye series de cualquier
        // establecimiento y aunque el punto ya no tenga secuencial configurado.
        $seriesFiltro   = $this->repository->getSeriesDistintas($idEmpresa);
        $usuariosFiltro = $this->repository->getUsuariosConIngresos($idEmpresa);

        // Formas de cobro en el "Orden" de Formas de Cobro y Pago, con su saldo solo si la forma
        // tiene "Mostrar saldo" (el de un anticipo se consulta por cliente vía AJAX).
        $formasCobro = (new \App\Services\modulos\FormaPagoService(new \App\repositories\modulos\FormaPagoRepository()))
            ->getFormasConSaldo($idEmpresa, 'INGRESO');

        $conceptos   = $this->service->getConceptosIngreso($idEmpresa);

        // Los botones de concepto ligados a un módulo (Factura de venta/Recibo de
        // venta/Factura reembolso) solo se muestran si hay algún documento pendiente de
        // ese tipo en la empresa; los conceptos sin búsqueda de documentos (GENERAL,
        // Anticipo Cliente) no dependen de esto y siempre se muestran.
        $comportamientosConPendientes = $this->comportamientosConPendientes($idEmpresa);

        // Atajos "crear X" de la barra del modal: solo se muestran si el usuario puede crear en
        // ese módulo (el guard real sigue en el guardar de cada módulo, con requireCrear()).
        $permAtajos = [
            'forma_pago' => $this->permisosModuloPorRuta('modulos/formas_cobros_pagos')['crear'],
            'opcion'     => $this->permisosModuloPorRuta('modulos/opciones_ingreso_egreso')['crear'],
            'cliente'    => $this->permisosModuloPorRuta('modulos/clientes')['crear'],
        ];

        $this->viewWithLayout('layouts.main', 'modulos/ingresos/index', [
            'titulo'            => 'Ingresos',
            'perm'              => $perm,
            'rows'              => $result['rows'],
            'total'             => $result['total'],
            'page'              => $page,
            'totalPages'        => $totalPages,
            'perPage'           => $perPage,
            'from'              => $result['total'] > 0 ? (($page - 1) * $perPage) + 1 : 0,
            'to'                => $result['total'] > 0 ? min($page * $perPage, $result['total']) : 0,
            'buscar'            => $buscar,
            'ordenCol'          => $ordenCol,
            'ordenDir'          => $ordenDir,
            'ordenJson'         => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam'        => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig'       => $prefsVista,
            'base'              => BASE_URL,
            'rutaModulo'        => $this->getRutaModulo(),
            'empresa'           => $empresaData,
            'establecimientos'  => $establecimientos,
            'puntos'            => $puntos,
            'seriesFiltro'      => $seriesFiltro,
            'usuariosFiltro'    => $usuariosFiltro,
            'formasCobro'       => $formasCobro,
            'conceptos'         => $conceptos,
            'proyectos'         => $this->service->getProyectosActivos($idEmpresa),
            // Filtro Proyecto del listado: todos los proyectos (también cerrados), solo si hay activos.
            'proyectosFiltro'   => $this->conProyecto() ? $this->service->getProyectosFiltro($idEmpresa) : [],
            'comportamientosConPendientes' => $comportamientosConPendientes,
            'permAtajos'        => $permAtajos,
            'fullWidth'         => true,
        ]);
    }

    private function getListadoParaExport(): array
    {
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        // El enlace de exportar lleva el orden de pantalla en `orden=`; si se abre sin
        // parámetros, se respeta la preferencia guardada del usuario.
        $orden     = \App\Helpers\OrdenListado::leer(
            \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()),
            'fecha_emision',
            'DESC'
        );
        $ordenCol  = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir  = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        return $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
    }

    /** Exporta a Excel el listado de Ingresos (con los mismos filtros/orden del buscador). */
    private ?bool $conProyecto = null;

    /**
     * ¿La empresa tiene proyectos activos? Solo entonces el listado, sus filtros y sus
     * exportaciones muestran la columna Proyecto. Se resuelve una vez por petición.
     */
    private function conProyecto(): bool
    {
        return $this->conProyecto ??= $this->service->getProyectosActivos((int) $_SESSION['id_empresa']) !== [];
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa     = (int) $_SESSION['id_empresa'];
        $empresaModel  = new Empresa();
        $empresa       = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? '';

        $conProyecto = $this->conProyecto();
        $headers    = ['Nº Ingreso', 'Fecha', 'Tipo', 'Recibo de', 'Cheque', 'Observaciones', 'Monto', 'Estado'];
        if ($conProyecto) {
            array_splice($headers, 6, 0, ['Proyecto']);
        }
        $exportData = [];
        foreach ($rows as $r) {
            $tipoLabel = \App\Helpers\TipoDocumentoHelper::ingresoLabel(
                $r['tipos_detalle'] ?? null,
                $r['tipo_ingreso'] ?? null,
                $r['concepto_nombre'] ?? null
            );
            $fila = [
                (string)($r['numero_ingreso'] ?? ''),
                !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                $tipoLabel,
                (string)($r['recibo_de'] ?? $r['cliente_nombre'] ?? $r['concepto_nombre'] ?? ''),
                \App\Helpers\ChequesListado::texto($r['cheques_json'] ?? null),
                (string)($r['observaciones'] ?? ''),
                (float)($r['monto_total'] ?? 0),
                ucfirst((string)($r['estado'] ?? '')),
            ];
            if ($conProyecto) {
                array_splice($fila, 6, 0, [(string)($r['proyecto_nombre'] ?? '')]);
            }
            $exportData[] = $fila;
        }

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }
            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Ingresos', $headers, $exportData, 'Listado de Ingresos', $nombreEmpresa);
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar Excel: ' . $e->getMessage();
            exit;
        }
    }

    /** Exporta a PDF el listado de Ingresos (con los mismos filtros/orden del buscador). */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa     = (int) $_SESSION['id_empresa'];
        $empresaModel  = new Empresa();
        $empresa       = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE INGRESOS';
        $conProyecto   = $this->conProyecto();

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

            // A4 vertical. Html2Pdf solo respeta el ancho si va en cada celda (th y td).
            $w = $conProyecto
                ? ['num' => 12, 'fecha' => 8, 'tipo' => 11, 'recibo' => 16, 'chq' => 12, 'obs' => 12, 'proy' => 10, 'monto' => 9, 'estado' => 10]
                : ['num' => 12, 'fecha' => 9, 'tipo' => 12, 'recibo' => 19, 'chq' => 14, 'obs' => 15, 'proy' => 0,  'monto' => 9, 'estado' => 10];

            ob_start();
?>
            <style>
                table { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 7pt; table-layout: fixed; }
                th { background: #f2f2f2; border: 1px solid #ccc; padding: 3px; text-align: left; }
                td { border: 1px solid #ccc; padding: 3px; overflow: hidden; word-wrap: break-word; }
                .text-end { text-align: right; }
                .header { text-align: center; margin-bottom: 15px; width: 100%; }
                h1 { margin: 0; font-size: 14pt; color: #333; }
                h2 { margin: 3px 0 0 0; color: #666; font-size: 10pt; text-transform: uppercase; }
            </style>
            <page backtop="10mm" backbottom="10mm" backleft="10mm" backright="10mm">
                <div class="header">
                    <h1><?= htmlspecialchars($nombreEmpresa) ?></h1>
                    <h2>Listado de Ingresos</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: <?= $w['num'] ?>%">Nº Ingreso</th>
                            <th style="width: <?= $w['fecha'] ?>%">Fecha</th>
                            <th style="width: <?= $w['tipo'] ?>%">Tipo</th>
                            <th style="width: <?= $w['recibo'] ?>%">Recibo de</th>
                            <th style="width: <?= $w['chq'] ?>%">Cheque</th>
                            <th style="width: <?= $w['obs'] ?>%">Observaciones</th>
                            <?php if ($conProyecto): ?><th style="width: <?= $w['proy'] ?>%">Proyecto</th><?php endif; ?>
                            <th style="width: <?= $w['monto'] ?>%" class="text-end">Monto</th>
                            <th style="width: <?= $w['estado'] ?>%">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $tipoLabel = \App\Helpers\TipoDocumentoHelper::ingresoLabel(
                                $r['tipos_detalle'] ?? null,
                                $r['tipo_ingreso'] ?? null,
                                $r['concepto_nombre'] ?? null
                            );
                            ?>
                            <tr>
                                <td style="width: <?= $w['num'] ?>%"><?= htmlspecialchars((string)($r['numero_ingreso'] ?? '')) ?></td>
                                <td style="width: <?= $w['fecha'] ?>%"><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td style="width: <?= $w['tipo'] ?>%"><?= htmlspecialchars($tipoLabel) ?></td>
                                <td style="width: <?= $w['recibo'] ?>%"><?= htmlspecialchars((string)($r['recibo_de'] ?? $r['cliente_nombre'] ?? $r['concepto_nombre'] ?? '')) ?></td>
                                <td style="width: <?= $w['chq'] ?>%"><?= htmlspecialchars(\App\Helpers\ChequesListado::texto($r['cheques_json'] ?? null)) ?></td>
                                <td style="width: <?= $w['obs'] ?>%"><?= htmlspecialchars((string)($r['observaciones'] ?? '')) ?></td>
                                <?php if ($conProyecto): ?><td style="width: <?= $w['proy'] ?>%"><?= htmlspecialchars((string)($r['proyecto_nombre'] ?? '')) ?></td><?php endif; ?>
                                <td style="width: <?= $w['monto'] ?>%" class="text-end"><?= number_format((float)($r['monto_total'] ?? 0), 2) ?></td>
                                <td style="width: <?= $w['estado'] ?>%"><?= ucfirst((string)($r['estado'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Ingresos_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar PDF: ' . $e->getMessage();
            exit;
        }
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario esperan en fila.
        $this->liberarSesion();

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar     = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page       = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol   = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir   = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result     = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows       = $result['rows'];
        $total      = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from       = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to         = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="' . ($this->conProyecto() ? 9 : 8) . '" class="text-center py-5 text-muted"><i class="bi bi-wallet2 fs-3 d-block mb-2"></i>No se encontraron ingresos.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo $this->renderFila($r);
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        $prevDisabled = ($page <= 1) ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        echo '<button type="button" class="btn btn-outline-secondary btn-sm" ' . $prevDisabled . ' onclick="window.ING_cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>
              <button type="button" class="btn btn-outline-secondary btn-sm" ' . $nextDisabled . ' onclick="window.ING_cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
        $paginationHtml = ob_get_clean();

        $urlBase = BASE_URL . '/' . $this->getRutaModulo();
        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'       => "$from-$to/$total",
            'total'      => $total,
            'pdf_url'    => $urlBase . '/export-pdf?b='    . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
            'excel_url'  => $urlBase . '/export-excel?b='  . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
        ]);
        exit;
    }

    /**
     * Una fila del listado. El HTML vive en un único partial que incluyen la carga inicial
     * (index.php), el refresco AJAX y la fila del ingreso recién guardado.
     */
    private function renderFila(array $r): string
    {
        $conProyecto = $this->conProyecto();
        ob_start();
        include MVC_APP . '/views/modulos/ingresos/_fila.php';
        return (string) ob_get_clean();
    }

    /**
     * HTML de la fila del ingreso recién guardado (nuevo o editado), con el mismo alcance que
     * el listado (registros propios incluidos). La vista lo usa para actualizar ese registro
     * en el listado sin perder la página, el orden ni los filtros. El ingreso YA se guardó:
     * si algo falla aquí se registra y se devuelve null (la vista igual recarga el listado),
     * nunca un error que haga creer que no se guardó y lleve a registrarlo dos veces.
     */
    private function filaGuardada(int $id): ?string
    {
        $nivelBuffer = ob_get_level();
        try {
            $perm = $this->getPermisos();
            $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;
            $r = $this->service->getFilaListado($id, (int) $_SESSION['id_empresa'], $idUsuarioFiltro);
            return $r ? $this->renderFila($r) : null;
        } catch (\Throwable $e) {
            // Un fallo a mitad del partial dejaría su buffer abierto y ese HTML suelto saldría
            // delante del JSON de la respuesta.
            while (ob_get_level() > $nivelBuffer) {
                ob_end_clean();
            }
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return null;
        }
    }

    /** Saldo de un anticipo de cliente para el cliente seleccionado. */
    public function getSaldoAnticipoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idForma   = (int) ($_GET['id_forma'] ?? 0);
        $idTercero = (int) ($_GET['id_tercero'] ?? 0);

        if ($idForma <= 0 || $idTercero <= 0) {
            echo json_encode(['ok' => false, 'mensaje' => 'Forma y cliente requeridos.']);
            exit;
        }

        $fpService = new \App\Services\modulos\FormaPagoService(new \App\repositories\modulos\FormaPagoRepository());
        $saldo = $fpService->getSaldoAnticipo($idEmpresa, $idForma, $idTercero);
        echo json_encode(['ok' => true, 'saldo' => $saldo]);
        exit;
    }

    public function getIngresoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $ingreso = $this->service->getPorId($id, $idEmpresa);
        if (!$ingreso) {
            echo json_encode(['ok' => false, 'mensaje' => 'Ingreso no encontrado.']);
            exit;
        }

        // El modal decide con esto si abre en solo lectura (periodo contable cerrado).
        $ingreso['periodo_cerrado'] = $this->service->esPeriodoCerrado($ingreso['fecha_emision'] ?? null, $idEmpresa);

        echo json_encode(['ok' => true, 'data' => $ingreso]);
        exit;
    }

    public function getSecuencialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        $tipo    = 'Ingresos'; // Según DOCUMENT_MAP en SecuencialRepository
        // Fecha del documento: solo se usa si este tipo está configurado para numerar por
        // fecha de emisión (Empresa → Secuenciales). El modal la manda al cambiarla, para
        // que el número que se muestra sea el del periodo correcto.
        $fecha   = trim($_GET['fecha'] ?? '') ?: null;

        $secuencialService = new \App\Services\SecuencialService();
        $res = $secuencialService->obtenerSiguienteSecuencial($idPunto, $tipo, $fecha);

        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ClienteRepository();
        // soloActivos = true: excluir clientes inactivos en la selección.
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, true);

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de los ingresos.
     * Devuelve cada línea/pago que coincide y el ingreso al que pertenece.
     */
    public function buscarDetallesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario esperan en fila.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            echo json_encode(['rows' => []]);
            return;
        }

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $rows = [];
        foreach ($this->service->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $esDoc = ($r['origen'] === 'DOCUMENTO');
            $tipo  = $esDoc
                ? (\App\Helpers\TipoDocumentoHelper::ingresoLabel($r['tipo'] ?? null, $r['tipo'] ?? null, null))
                : ($r['tipo'] ?? 'Forma de cobro');
            $rows[] = [
                'origen'         => $esDoc ? 'Documento cobrado' : 'Forma de cobro',
                'tipo'           => $tipo,
                'referencia'     => $r['referencia'] ?? '',
                'descripcion'    => $r['descripcion'] ?? '',
                'monto'          => number_format((float) ($r['monto'] ?? 0), 2),
                'id_ingreso'     => (int) $r['id_ingreso'],
                'numero_ingreso' => $r['numero_ingreso'] ?? '',
                'fecha'          => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                'tercero'        => $r['tercero'] ?? '',
                'estado'         => \App\Helpers\RedContadores::etiquetaEstadoDocumento((string) ($r['estado'] ?? 'registrado')),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Alcance del usuario en el buscador de documentos pendientes (§6): misma regla
     * que Cuentas por Cobrar (App\Helpers\AlcanceRegistros) — niveles 2 y 3 y quien
     * tenga acceso total en Ingresos ven toda la empresa; el nivel 1 sin acceso total
     * ve los documentos de su vendedor o, si no es vendedor, los que él registró.
     * Se resuelve de la sesión y el permiso, nunca de la petición.
     */
    private ?array $alcanceDocsCache = null;

    private function alcanceDocumentosPendientes(int $idEmpresa): array
    {
        return $this->alcanceDocsCache ??= \App\Helpers\AlcanceRegistros::resolver(
            $this->getPermisos(),
            (int) ($_SESSION['id_usuario'] ?? 0),
            [$idEmpresa]
        );
    }

    /**
     * Comportamientos de concepto ligados a un documento (FACTURA_VENTA, RECIBO_VENTA,
     * FACTURA_REEMBOLSO) que tienen hoy al menos un documento pendiente de cobro, con el
     * mismo alcance del usuario que el buscador de documentos.
     */
    private function comportamientosConPendientes(int $idEmpresa): array
    {
        $con = [];
        foreach (['FACTURA' => 'FACTURA_VENTA', 'RECIBO' => 'RECIBO_VENTA', 'FACTURA_REEMBOLSO' => 'FACTURA_REEMBOLSO'] as $tipoDoc => $comportamiento) {
            $chk = $this->repository->buscarDocumentosPendientes(
                $idEmpresa, '', null, $tipoDoc, null, null, null, null,
                $this->alcanceDocumentosPendientes($idEmpresa)
            );
            if (!empty($chk['data'])) {
                $con[] = $comportamiento;
            }
        }
        return $con;
    }

    /**
     * Lo mismo que calcula index() al cargar la página, para que el modal lo vuelva a pedir al
     * abrir un ingreso nuevo: si mientras tanto se cobró el último documento pendiente (o se
     * autorizó uno nuevo), el botón de ese concepto se esconde (o aparece) sin recargar.
     */
    public function conceptosConPendientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        echo json_encode(['ok' => true, 'comportamientos' => $this->comportamientosConPendientes($idEmpresa)]);
        exit;
    }

    public function buscarDocumentosPendientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim($_GET['q'] ?? '');
        $excluirId = isset($_GET['excluir_ingreso_id']) && $_GET['excluir_ingreso_id'] !== ''
                     ? (int) $_GET['excluir_ingreso_id'] : null;
        // 'RECIBO' para Recibo de Venta, 'FACTURA_REEMBOLSO' para Factura de Reembolso, 'FACTURA' por defecto.
        $tipoDocRaw = strtoupper(trim($_GET['tipo'] ?? ''));
        $tipoDoc    = in_array($tipoDocRaw, ['RECIBO', 'FACTURA_REEMBOLSO'], true) ? $tipoDocRaw : 'FACTURA';
        $fechaDesde = trim($_GET['fecha_desde'] ?? '') ?: null;
        $fechaHasta = trim($_GET['fecha_hasta'] ?? '') ?: null;

        $result = $this->repository->buscarDocumentosPendientes(
            $idEmpresa, $q, $excluirId, $tipoDoc, $fechaDesde, $fechaHasta, null, null,
            $this->alcanceDocumentosPendientes($idEmpresa)
        );
        echo json_encode(['ok' => true, 'data' => $result['data'], 'has_more' => $result['has_more']]);
        exit;
    }

    public function getDocumentosPendientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idCliente = (int) ($_GET['id_cliente'] ?? 0);
        $excluirId = isset($_GET['excluir_ingreso_id']) && $_GET['excluir_ingreso_id'] !== '' ? (int)$_GET['excluir_ingreso_id'] : null;

        if (!$idCliente) {
            echo json_encode(['ok' => false, 'data' => [], 'mensaje' => 'Cliente requerido.']);
            exit;
        }

        $docs = $this->service->getFacturasPendientes($idCliente, $idEmpresa, $excluirId);
        echo json_encode(['ok' => true, 'data' => $docs]);
        exit;
    }

    public function guardarAjax(): void
    {
        header('Content-Type: application/json');
        
        try {
            $data = $_POST;
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true);
            }

            // Verificar permisos dinámicamente
            $id = !empty($data['id']) ? (int) $data['id'] : 0;
            if ($id > 0) {
                $this->requireActualizar();
            } else {
                $this->requireCrear();
            }

            $data['id_empresa'] = (int) $_SESSION['id_empresa'];
            $data['id_usuario'] = (int) $_SESSION['id_usuario'];
            
            if ($id > 0) {
                // Edición: conserva el número que ya tiene el documento.
                $est   = str_pad((string)($data['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT);
                $punto = str_pad((string)($data['punto_emision'] ?? '001'), 3, '0', STR_PAD_LEFT);
                $sec   = str_pad((string)($data['secuencial'] ?? ''), 9, '0', STR_PAD_LEFT);
                $data['numero_ingreso'] = "{$est}-{$punto}-{$sec}";
                $this->service->actualizar($id, $data);
                echo json_encode(['ok' => true, 'mensaje' => 'Ingreso actualizado correctamente.', 'id' => $id, 'fila' => $this->filaGuardada($id)]);
            } else {
                // Alta: el número lo asigna el SERVIDOR, no el navegador. El secuencial que llega en
                // el POST lo calculó getSecuencialAjax() al abrir el modal y puede tener minutos de
                // antigüedad: dos usuarios que abren el modal a la vez reciben el mismo número y
                // ambos lo guardan. Se recalcula aquí dentro de la transacción, para que el
                // pg_advisory_xact_lock de obtenerSiguienteSecuencial() lo proteja hasta el INSERT
                // (CLAUDE.md §8: abrir la transacción ANTES de calcular y mantenerla hasta escribir).
                $newId = $this->crearConSecuencialReservado($data);
                echo json_encode(['ok' => true, 'mensaje' => 'Ingreso registrado correctamente.', 'id' => $newId, 'fila' => $this->filaGuardada($newId)]);
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Crea un ingreso reservando su secuencial dentro de la MISMA transacción que lo inserta.
     *
     * El punto de emisión se valida contra la empresa activa y el establecimiento/punto de la
     * serie se toman de ESE punto, no de lo que mande el navegador: así la serie de texto nunca
     * queda desalineada de la FK, que es por donde el generador cuenta los números usados.
     *
     * IngresoService::crear() detecta la transacción abierta y no abre otra ni hace commit,
     * de modo que el lock del secuencial sigue vigente hasta el COMMIT de aquí.
     */
    private function crearConSecuencialReservado(array $data): int
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idPunto   = (int) ($data['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            throw new \Exception('Debe seleccionar la serie (punto de emisión) del ingreso.');
        }

        $punto = (new \App\repositories\SecuencialRepository())->getPuntoEmisionSerie($idPunto, $idEmpresa);
        if (!$punto) {
            throw new \Exception('Punto de emisión no válido.');
        }

        $est    = $punto['establecimiento'];
        $ptoNum = $punto['punto'];

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            // La fecha se toma del propio documento, no de lo que el navegador haya calculado:
            // si este tipo numera por fecha de emisión, el periodo del número lo decide el
            // servidor con el mismo dato que se va a grabar.
            $secRes = (new \App\Services\SecuencialService())
                ->obtenerSiguienteSecuencial($idPunto, 'Ingresos', $data['fecha_emision'] ?? null);

            $data['id_establecimiento'] = $punto['id_establecimiento'] ?: null;
            $data['id_punto_emision']   = $idPunto;
            $data['establecimiento']    = $est;
            $data['punto_emision']      = $ptoNum;
            $data['secuencial']         = $secRes['formateado'];
            $data['numero_ingreso']     = "{$est}-{$ptoNum}-{$secRes['formateado']}";

            $newId = $this->service->crear($data);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        // Asiento contable y recálculo de saldos van FUERA de la transacción (un fallo ahí no
        // debe revertir el ingreso, y dentro de la transacción abortaría el COMMIT). crear() solo
        // los ejecuta cuando él mismo abre la transacción, así que se piden aquí, ya comiteado.
        $this->service->tareasPostCommit($newId, $data);
        return $newId;
    }

    public function getAsientoContableAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $id        = (int) ($_GET['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $asiento   = $this->service->getAsientoContable($id, $idEmpresa);
            echo json_encode(['ok' => true, 'asiento' => $asiento]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña «Asiento contable» de un ingreso SIN asiento: líneas que proponen las reglas
     * contables y si el usuario puede registrarlo a mano (registrarAsientoManualAjax).
     */
    public function getAsientoSugeridoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['ok' => true, 'detalles' => []]);
                exit;
            }
            $puede = !empty($this->getPermisos()['actualizar']) && \App\Helpers\AsientoPestana::puedeEditar();
            echo json_encode($this->service->getAsientoSugerido($id, (int) $_SESSION['id_empresa'], $puede));
        } catch (\Throwable $e) {
            // Falta de configuración contable: texto neutro y sin registrar como error (ver AsientoVistaPrevia).
            echo json_encode(\App\Helpers\AsientoVistaPrevia::respuestaError($e, static::class, __FUNCTION__));
        }
        exit;
    }

    /**
     * Registra a mano el asiento de un ingreso que no tiene asiento. Permisos: actualizar Ingresos
     * y editar el asiento desde la pestaña (ver + actualizar Asientos Contables).
     */
    public function registrarAsientoManualAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new \Exception('Método no permitido.');
            }
            if (!\App\Helpers\AsientoPestana::puedeEditar()) {
                throw new \Exception('No tiene permiso para registrar asientos contables.');
            }
            $id = (int) ($_POST['id'] ?? 0);
            $detalles = json_decode((string) ($_POST['detalles_json'] ?? '[]'), true);
            if ($id <= 0 || !is_array($detalles)) {
                throw new \Exception('Datos del asiento inválidos.');
            }
            $res = $this->service->registrarAsientoManual(
                $id,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                $detalles,
                !empty($_POST['confirmar_descuadre'])
            );
            if (!empty($res['ya_existia'])) {
                $res['msg'] = 'El asiento de este ingreso ya estaba registrado; no se creó otro.';
            } elseif (!empty($res['ok'])) {
                $res['msg'] = 'Asiento registrado a mano y enlazado al ingreso.';
            }
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function verificarPeriodoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $fecha     = trim($_GET['fecha'] ?? '');
            $idEmpresa = (int) $_SESSION['id_empresa'];
            if (!$fecha) {
                echo json_encode(['ok' => false, 'mensaje' => 'Fecha no proporcionada.']);
                exit;
            }
            $this->service->verificarPeriodo($fecha, $idEmpresa);
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function anularAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $this->service->anular($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Ingreso anulado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminarAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $this->service->eliminar($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Ingreso eliminado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getIngresoDependenciesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $db = \App\core\Database::getConnection();

        // 1. Puntos de Emisión. El código del establecimiento vive en empresa_establecimiento
        // (el punto solo guarda el suyo), y `estado` es texto ('activo'), no booleano.
        $sqlP = "SELECT pe.id AS id_punto,
                        LPAD(REGEXP_REPLACE(ee.codigo,          '[^0-9]', '', 'g'), 3, '0') AS estab,
                        LPAD(REGEXP_REPLACE(pe.codigo_punto,    '[^0-9]', '', 'g'), 3, '0') AS punto,
                        pe.id_establecimiento AS id_establecimiento
                 FROM empresa_punto_emision pe
                 INNER JOIN empresa_establecimiento ee ON ee.id = pe.id_establecimiento
                 WHERE ee.id_empresa = ? AND pe.eliminado = false AND ee.eliminado = false
                   AND LOWER(COALESCE(pe.estado, '')) = 'activo'
                 ORDER BY estab, punto";
        $stP = $db->prepare($sqlP);
        $stP->execute([$idEmpresa]);
        $puntos = $stP->fetchAll(\PDO::FETCH_ASSOC);

        // 2. Conceptos de Ingreso
        $sqlC = "SELECT id, nombre, comportamiento
                 FROM empresa_opciones_ingreso_egreso
                 WHERE id_empresa = ? AND aplica_ingresos = TRUE AND UPPER(estado) = 'ACTIVO' AND eliminado = FALSE
                 ORDER BY nombre ASC";
        $stC = $db->prepare($sqlC);
        $stC->execute([$idEmpresa]);
        $conceptos = $stC->fetchAll(\PDO::FETCH_ASSOC);

        // 3. Formas de Cobro
        $sqlF = "SELECT id, nombre, tipo
                 FROM empresa_formas_pago
                 WHERE id_empresa = ? AND eliminado = false AND activo = true
                   AND (aplica_en = 'AMBAS' OR aplica_en = 'INGRESO')
                 ORDER BY nombre ASC";
        $stF = $db->prepare($sqlF);
        $stF->execute([$idEmpresa]);
        $formas = $stF->fetchAll(\PDO::FETCH_ASSOC);

        // 4. Bancos
        $sqlB = "SELECT id, nombre_banco
                 FROM empresa_bancos
                 WHERE id_empresa = ? AND eliminado = false AND estado = true
                 ORDER BY nombre_banco ASC";
        $stB = $db->prepare($sqlB);
        $stB->execute([$idEmpresa]);
        $bancos = $stB->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode([
            'ok'   => true,
            'data' => [
                'puntos'      => $puntos,
                'conceptos'   => $conceptos,
                'formas_cobro'=> $formas,
                'bancos'      => $bancos,
            ]
        ]);
        exit;
    }

    public function registrarCobroRapidoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!$data || empty($data['id_factura'])) {
            echo json_encode(['ok' => false, 'mensaje' => 'Datos inválidos o ID de factura faltante.']);
            exit;
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $db = \App\core\Database::getConnection();

            // 1. Obtener factura con cliente
            $stFact = $db->prepare(
                "SELECT v.*, c.nombre AS cliente_nombre
                 FROM ventas_cabecera v
                 INNER JOIN clientes c ON c.id = v.id_cliente
                 WHERE v.id = ? AND v.id_empresa = ? AND v.eliminado = false"
            );
            $stFact->execute([(int)$data['id_factura'], $idEmpresa]);
            $factura = $stFact->fetch(\PDO::FETCH_ASSOC);

            if (!$factura) {
                throw new \Exception('Factura no encontrada.');
            }

            // 2. Obtener datos del punto de emisión (valida que sea de la empresa activa).
            $punto = (new \App\repositories\SecuencialRepository())
                ->getPuntoEmisionSerie((int) $data['id_punto_emision'], $idEmpresa);

            if (!$punto) {
                throw new \Exception('Punto de emisión no válido.');
            }

            // 3. Obtener siguiente secuencial. Se abre la transacción ANTES de calcularlo y se
            // mantiene hasta el INSERT final (IngresoService::crear()) para que el lock que toma
            // obtenerSiguienteSecuencial() (pg_advisory_xact_lock, se libera solo al COMMIT/ROLLBACK)
            // realmente evite que dos cobros casi simultáneos calculen el mismo secuencial (CLAUDE.md §8).
            $db->beginTransaction();
            $secuencialService = new \App\Services\SecuencialService();
            // Con numeración por fecha de emisión, el cobro numera en el periodo de SU fecha
            // (la del cobro), que no tiene por qué ser la de hoy ni la de la factura.
            $secRes = $secuencialService->obtenerSiguienteSecuencial((int)$data['id_punto_emision'], 'Ingresos', $data['fecha_emision'] ?? null);

            // 4. Calcular saldo anterior = importe_total - cobros previos - retenciones de venta
            //    (mismo criterio que el selector de documentos pendientes).
            $stSaldo = $db->prepare(
                "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
                 FROM ingresos_detalle id2
                 INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
                 WHERE id2.tipo_documento = 'FACTURA'
                   AND id2.id_referencia_documento = ?
                   AND ic2.estado != 'anulado'
                   AND ic2.eliminado = false"
            );
            $stSaldo->execute([(int)$data['id_factura']]);
            $totalCobrado  = (float) $stSaldo->fetchColumn();

            $stRet = $db->prepare(
                "SELECT COALESCE(SUM(total_renta + total_iva + total_isd), 0)
                 FROM retencion_venta_cabecera
                 WHERE id_venta = ? AND id_empresa = ? AND eliminado = false
                   AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)"
            );
            $stRet->execute([(int)$data['id_factura'], $idEmpresa, $idEmpresa]);
            $totalRetenido = (float) $stRet->fetchColumn();

            $saldoAnterior = round((float)$factura['importe_total'] - $totalCobrado - $totalRetenido, 2);
            $montoCobrar   = round((float)$data['monto_cobrar'], 2);

            $numDoc = $factura['establecimiento'] . '-' . $factura['punto_emision'] . '-' . $factura['secuencial'];

            $payload = [
                'id_empresa'          => $idEmpresa,
                'id_establecimiento'  => (int)($punto['id_establecimiento'] ?? 0),
                'id_punto_emision'    => (int)$punto['id'],
                'id_cliente'          => (int)$factura['id_cliente'],
                'id_usuario'          => $idUsuario,
                'fecha_emision'       => $data['fecha_emision'],
                'establecimiento'     => $punto['establecimiento'],
                'punto_emision'       => $punto['punto'],
                'secuencial'          => $secRes['formateado'],
                'numero_ingreso'      => str_pad((string)($punto['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT)
                                         . '-' . str_pad((string)($punto['punto'] ?? '001'), 3, '0', STR_PAD_LEFT)
                                         . '-' . $secRes['formateado'],
                'tipo_ingreso'        => 'FACTURA_VENTA',
                'id_ingreso_concepto' => !empty($data['id_ingreso_concepto']) ? (int)$data['id_ingreso_concepto'] : null,
                'monto_total'         => $montoCobrar,
                'observaciones'       => !empty($data['observaciones']) ? $data['observaciones'] : ('Cobro de factura ' . $numDoc),
                'recibo_de'           => $factura['cliente_nombre'],
                'id_recibo_cliente'   => (int)$factura['id_cliente'],
                'detalles'            => [
                    [
                        'tipo_documento'          => 'FACTURA',
                        'id_referencia_documento' => (int)$data['id_factura'],
                        'numero_documento'        => $numDoc,
                        'descripcion'             => 'Cobro de factura ' . $numDoc,
                        'monto_documento'         => (float)$factura['importe_total'],
                        'saldo_anterior'          => $saldoAnterior,
                        'monto_cobrado'           => $montoCobrar,
                        'saldo_actual'            => max(0, $saldoAnterior - $montoCobrar),
                    ]
                ],
                'pagos' => [
                    [
                        'id_forma_cobro'          => (int)$data['id_forma_cobro'],
                        'monto'                   => $montoCobrar,
                        'referencia'              => $data['referencia'] ?? null,
                        'tipo_operacion_bancaria' => $data['tipo_operacion_bancaria'] ?? null,
                        'numero_cheque'           => $data['numero_operacion'] ?? null,
                        // Fecha en que se podrá cobrar el cheque (control de posfechados)
                        'fecha_cobro'             => !empty($data['fecha_cobro']) ? $data['fecha_cobro'] : null,
                    ]
                ],
            ];

            $idIngreso = $this->service->crear($payload);
            $db->commit();
            // Igual que en el alta normal: crear() no ejecuta las tareas posteriores cuando la
            // transacción la abre el llamador, así que se piden aquí, ya con el COMMIT hecho.
            $this->service->tareasPostCommit($idIngreso, $payload);
            echo json_encode(['ok' => true, 'msg' => 'Cobro registrado con éxito.', 'id_ingreso' => $idIngreso]);
        } catch (\Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Genera el PDF (Comprobante de Ingreso). Si la empresa tiene una plantilla
     * activa para 'ingreso' se usa el diseñador; si no, el modelo general.
     */
    public function pdf(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $ingreso = $this->service->getPorId($id, $idEmpresa);
            if (!$ingreso) { http_response_code(404); echo 'Ingreso no encontrado'; exit; }
            if (\App\Services\modulos\RedRevisionService::esEnRevision($ingreso)) {
                http_response_code(409);
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'mensaje' => 'Este documento lo registró la Red Contable y espera revisión: el comprobante estará disponible cuando se apruebe.']);
                exit;
            }

            $empresa   = $this->cargarEmpresaParaPdf($idEmpresa, $ingreso['id_punto_emision'] ?? null);
            $detalles  = $ingreso['detalles'] ?? [];
            $pagos     = $ingreso['pagos'] ?? [];
            $asiento   = $this->service->getAsientoContable($id, $idEmpresa);

            // Fase 2 (personalización): renderer si hay plantilla activa 'ingreso'.
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'ingreso');
            if ($plantilla) {
                $renderer->generar($plantilla, $ingreso, $detalles, $pagos, [], $empresa, 'D', $asiento);
            } else {
                (new \App\Services\modulos\ComprobanteCajaPdfService())
                    ->generarIngreso($ingreso, $detalles, $pagos, $empresa, 'D', $asiento);
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Exporta a Excel (XLSX) el Comprobante de Ingreso: cabecera, documentos
     * aplicados y formas de cobro. Mismos datos que el PDF
     * (ComprobanteCajaPdfService::generarIngreso).
     */
    public function exportarExcelAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $ingreso = $this->service->getPorId($id, $idEmpresa);
            if (!$ingreso || (int) ($ingreso['id_empresa'] ?? 0) !== $idEmpresa) {
                http_response_code(404); echo 'Ingreso no encontrado'; exit;
            }

            $detalles = $ingreso['detalles'] ?? [];
            $pagos    = $ingreso['pagos'] ?? [];
            $empresa  = $this->cargarEmpresaParaPdf($idEmpresa, $ingreso['id_punto_emision'] ?? null);
            $numero   = (string) ($ingreso['numero_ingreso'] ?? $id);
            $sujeto   = trim((string) ($ingreso['recibo_de'] ?? $ingreso['cliente_nombre'] ?? $ingreso['recibo_cliente_nombre'] ?? ''));

            require_once MVC_ROOT . '/vendor/autoload.php';

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Ingreso');

            $sheet->setCellValue('A1', strtoupper((string) ($empresa['nombre'] ?? '')));
            $sheet->mergeCells('A1:G1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

            $sheet->setCellValue('A2', 'COMPROBANTE DE INGRESO N.° ' . $numero);
            $sheet->mergeCells('A2:G2');
            $sheet->getStyle('A2')->getFont()->setBold(true);

            $fecha = !empty($ingreso['fecha_emision']) ? date('d-m-Y', strtotime((string) $ingreso['fecha_emision'])) : '';
            $sheet->setCellValue('A3', 'Fecha: ' . $fecha);
            $sheet->setCellValue('D3', 'Recibí de: ' . ($sujeto !== '' ? $sujeto : '—'));
            $sheet->setCellValue('A4', 'Identificación: ' . (string) ($ingreso['cliente_ruc'] ?? ''));
            $sheet->setCellValue('D4', 'Estado: ' . ucfirst((string) ($ingreso['estado'] ?? '')));
            $sheet->setCellValue('A5', 'Concepto: ' . (trim((string) ($ingreso['observaciones'] ?? '')) ?: '—'));
            $sheet->mergeCells('A5:G5');

            $headerRow = 7;
            $headers = ['Tipo', 'N.° Documento', 'Descripción', 'Monto Doc.', 'Saldo Anterior', 'Cobrado', 'Saldo Actual'];
            $col = 'A';
            foreach ($headers as $h) {
                $sheet->setCellValue($col . $headerRow, $h);
                $col++;
            }
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '3C465A']],
            ];
            $sheet->getStyle('A' . $headerRow . ':G' . $headerRow)->applyFromArray($headerStyle);

            $row = $headerRow + 1;
            foreach ($detalles as $d) {
                $sheet->setCellValueExplicit('A' . $row, (string) ($d['tipo_documento'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('B' . $row, (string) ($d['numero_documento'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $row, (string) ($d['descripcion'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('D' . $row, (float) ($d['monto_documento'] ?? 0));
                $sheet->setCellValue('E' . $row, (float) ($d['saldo_anterior'] ?? 0));
                $sheet->setCellValue('F' . $row, (float) ($d['monto_cobrado'] ?? 0));
                $sheet->setCellValue('G' . $row, (float) ($d['saldo_actual'] ?? 0));
                $row++;
            }
            if (empty($detalles)) {
                $sheet->setCellValue('A' . $row, 'Sin documentos.');
                $sheet->mergeCells('A' . $row . ':G' . $row);
                $row++;
            }

            if ($row > $headerRow + 1) {
                $sheet->getStyle('D' . ($headerRow + 1) . ':G' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
            }

            $row += 1;
            $sheet->setCellValue('F' . $row, 'TOTAL');
            $sheet->getStyle('F' . $row)->getFont()->setBold(true);
            $sheet->setCellValue('G' . $row, (float) ($ingreso['monto_total'] ?? 0));
            $sheet->getStyle('G' . $row)->getFont()->setBold(true);
            $sheet->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');

            if (!empty($pagos)) {
                $row += 2;
                $sheet->setCellValue('A' . $row, 'Formas de Cobro');
                $sheet->getStyle('A' . $row)->getFont()->setBold(true);
                $row++;
                $sheet->setCellValue('A' . $row, 'Forma');
                $sheet->setCellValue('B' . $row, 'Referencia');
                $sheet->setCellValue('C' . $row, 'Valor');
                $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
                $row++;
                foreach ($pagos as $p) {
                    $ref    = trim((string) ($p['referencia'] ?? ''));
                    $tipoOp = trim((string) ($p['tipo_operacion_bancaria'] ?? ''));
                    if ($tipoOp !== '') {
                        $extra = (strtoupper($tipoOp) === 'CHEQUE' && !empty($p['numero_cheque'])) ? ('CHEQUE #' . $p['numero_cheque']) : $tipoOp;
                        $ref   = $ref !== '' ? ($extra . ' — ' . $ref) : $extra;
                    }
                    $sheet->setCellValueExplicit('A' . $row, (string) ($p['forma_cobro_nombre'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit('B' . $row, $ref, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValue('C' . $row, (float) ($p['monto'] ?? 0));
                    $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                    $row++;
                }
            }

            foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $nombre = 'Ingreso_' . $numero . '.xlsx';

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $nombre . '"');
            header('Cache-Control: max-age=0');
            $writer->save('php://output');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            http_response_code(500); echo 'Error al generar Excel: ' . $e->getMessage();
        }
        exit;
    }

    /** Datos de la empresa (con logo del establecimiento) para el PDF. */
    private function cargarEmpresaParaPdf(int $idEmpresa, $idPuntoEmision = null): array
    {
        $empresaModel = new Empresa();
        $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos[0]['logo_ruta'])) {
            $empresa['logo_ruta'] = $establecimientos[0]['logo_ruta'];
        }
        \App\Helpers\LogoPuntoEmision::aplicar($empresa, $idEmpresa, $idPuntoEmision);
        return $empresa;
    }

    /** Envía por correo el PDF del comprobante de ingreso. */
    public function enviarCorreoAjax(): void
    {
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar y enviar el correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        $this->liberarSesion();
        header('Content-Type: application/json');

        try {
            $id        = (int) ($_POST['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            if (!$id) { echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']); exit; }

            $ingreso = $this->service->getPorId($id, $idEmpresa);
            if (!$ingreso) { echo json_encode(['ok' => false, 'mensaje' => 'Ingreso no encontrado.']); exit; }
            if (\App\Services\modulos\RedRevisionService::esEnRevision($ingreso)) { echo json_encode(['ok' => false, 'mensaje' => 'Este documento lo registró la Red Contable y espera revisión: el comprobante estará disponible cuando se apruebe.']); exit; }

            // Destino: correo del POST o, si viene vacío, el del cliente.
            $correo = trim($_POST['correo'] ?? '');
            if ($correo === '') {
                $idCli = (int) ($ingreso['id_cliente'] ?? $ingreso['id_recibo_cliente'] ?? 0);
                if ($idCli > 0) {
                    $st = \App\core\Database::getConnection()
                        ->prepare("SELECT email FROM clientes WHERE id = ? AND id_empresa = ?");
                    $st->execute([$idCli, $idEmpresa]);
                    $correo = trim((string) $st->fetchColumn());
                }
            }
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'mensaje' => 'Ingrese un correo válido.']);
                exit;
            }

            $empresa    = new Empresa();
            $empresaRow = $empresa->getPorId($idEmpresa) ?? [];
            $num        = (string) ($ingreso['numero_ingreso'] ?? $id);
            $nombreDest = (string) ($ingreso['recibo_de'] ?? $ingreso['cliente_nombre'] ?? 'Cliente');
            $asunto     = 'Comprobante de Ingreso ' . $num;
            $cuerpo     = $this->construirCuerpoCorreoIngreso($ingreso, $empresaRow, $nombreDest);

            // Solo el detalle en el cuerpo (HTML), SIN adjuntar PDF.
            $ok = (new \App\Services\EnvioDocumentosSRIService())->enviarAvisoSimple(
                $idEmpresa, $correo, $nombreDest, $asunto, $cuerpo, (string) ($empresaRow['nombre'] ?? '')
            );

            echo json_encode($ok
                ? ['ok' => true, 'mensaje' => 'Comprobante enviado a ' . $correo]
                : ['ok' => false, 'mensaje' => 'No se pudo enviar. Verifica la configuración de correo de la empresa.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }

    /** Cuerpo HTML del correo con el detalle del ingreso (sin PDF). */
    private function construirCuerpoCorreoIngreso(array $ing, array $empresa, string $nombreDest): string
    {
        $num      = htmlspecialchars((string) ($ing['numero_ingreso'] ?? ''));
        $fecha    = !empty($ing['fecha_emision']) ? date('d/m/Y', strtotime((string) $ing['fecha_emision'])) : '';
        $ident    = htmlspecialchars((string) ($ing['cliente_ruc'] ?? ''));
        $concepto = htmlspecialchars(trim((string) ($ing['observaciones'] ?? ''))) ?: '—';
        $total    = (float) ($ing['monto_total'] ?? 0);
        $letras   = $this->montoEnLetras($total);
        $sujeto   = htmlspecialchars($nombreDest);

        $filasDoc = '';
        foreach (($ing['detalles'] ?? []) as $d) {
            $tipo  = htmlspecialchars((string) ($d['tipo_documento'] ?? ''));
            $ndoc  = htmlspecialchars((string) ($d['numero_documento'] ?? '')) ?: '—';
            $desc  = htmlspecialchars((string) ($d['descripcion'] ?? '')) ?: '—';
            $monto = number_format((float) ($d['monto_cobrado'] ?? 0), 2);
            $filasDoc .= "<tr><td style='border:1px solid #ddd;padding:5px'>$tipo</td><td style='border:1px solid #ddd;padding:5px'>$ndoc</td><td style='border:1px solid #ddd;padding:5px'>$desc</td><td style='border:1px solid #ddd;padding:5px;text-align:right'>\$$monto</td></tr>";
        }

        $filasPago = '';
        foreach (($ing['pagos'] ?? []) as $p) {
            $forma = htmlspecialchars((string) ($p['forma_cobro_nombre'] ?? ''));
            $ref   = trim((string) ($p['referencia'] ?? ''));
            $tipoOp = trim((string) ($p['tipo_operacion_bancaria'] ?? ''));
            if ($tipoOp !== '') { $ref = $ref !== '' ? ($tipoOp . ' — ' . $ref) : $tipoOp; }
            $ref   = htmlspecialchars($ref) ?: '—';
            $monto = number_format((float) ($p['monto'] ?? 0), 2);
            $filasPago .= "<tr><td style='border:1px solid #ddd;padding:5px'>$forma</td><td style='border:1px solid #ddd;padding:5px'>$ref</td><td style='border:1px solid #ddd;padding:5px;text-align:right'>\$$monto</td></tr>";
        }

        $emp = htmlspecialchars((string) ($empresa['nombre'] ?? ''));
        $th  = "style='border:1px solid #ddd;padding:5px;background:#f0f2f5;text-align:left'";

        return "
        <div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#333;max-width:640px'>
            <p>Estimado/a <strong>$sujeto</strong>,</p>
            <p>Le compartimos el detalle de su comprobante de ingreso:</p>
            <table style='border-collapse:collapse;margin-bottom:12px'>
                <tr><td style='padding:3px 8px'><strong>Comprobante N.°</strong></td><td style='padding:3px 8px'>$num</td></tr>
                <tr><td style='padding:3px 8px'><strong>Fecha</strong></td><td style='padding:3px 8px'>$fecha</td></tr>
                <tr><td style='padding:3px 8px'><strong>Recibí de</strong></td><td style='padding:3px 8px'>$sujeto</td></tr>
                " . ($ident !== '' ? "<tr><td style='padding:3px 8px'><strong>Identificación</strong></td><td style='padding:3px 8px'>$ident</td></tr>" : '') . "
                <tr><td style='padding:3px 8px'><strong>Concepto</strong></td><td style='padding:3px 8px'>$concepto</td></tr>
            </table>
            <p style='margin:6px 0'><strong>Documentos cobrados</strong></p>
            <table style='border-collapse:collapse;width:100%;margin-bottom:12px'>
                <tr><th $th>Tipo</th><th $th>N.° Documento</th><th $th>Descripción</th><th $th style='text-align:right'>Monto</th></tr>
                $filasDoc
            </table>
            <p style='margin:6px 0'><strong>Formas de cobro</strong></p>
            <table style='border-collapse:collapse;width:100%;margin-bottom:12px'>
                <tr><th $th>Forma</th><th $th>Referencia</th><th $th style='text-align:right'>Valor</th></tr>
                $filasPago
            </table>
            <p style='font-size:16px'><strong>TOTAL: \$" . number_format($total, 2) . "</strong><br>
               <span style='font-size:12px;color:#666'>Son: $letras dólares</span></p>
            <p style='margin-top:14px'>Agradecemos su pago.</p>
            <hr style='border:none;border-top:1px solid #eee'>
            <p style='font-size:12px;color:#888'>$emp<br>Mensaje informativo generado automáticamente.</p>
        </div>";
    }

    /** Monto en letras (reutiliza el validador global num_letras). */
    private function montoEnLetras(float $monto): string
    {
        require_once \MVC_ROOT . '/app/validadores/numero_letras.php';
        if (function_exists('num_letras')) {
            return trim(preg_replace('/\s+/', ' ', (string) num_letras(number_format($monto, 2, '.', ''))));
        }
        return number_format($monto, 2);
    }

    /** Libera el candado de la sesión PHP (lectura de $_SESSION sigue disponible). */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
