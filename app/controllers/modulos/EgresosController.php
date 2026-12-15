<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\EgresoRepository;
use App\Services\modulos\EgresoService;
use App\Rules\modulos\EgresoRules;
use App\Services\LogSistemaService;
use App\models\Empresa;

class EgresosController extends BaseModuloController
{
    private EgresoService $service;
    private EgresoRepository $repository;

    protected function getRutaModulo(): string
    {
        return 'modulos/egresos';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new EgresoRepository();
        $this->service    = new EgresoService(
            $this->repository,
            new EgresoRules(),
            new LogSistemaService()
        );
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        // Orden múltiple (Shift+clic): la vista lo manda como `orden=col:DIR,col:DIR`.
        $orden    = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        // Registros propios (CLAUDE.md §6): sin acceso total, solo los egresos que creó.
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden, $idUsuarioFiltro);
        $totalPages = (int) ceil($result['total'] / $perPage);

        $empresaModel = new Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        $puntos = [];
        if (!empty($establecimientos)) {
            $secRepo = new \App\repositories\SecuencialRepository();
            foreach ($empresaModel->getPuntosEmision((int) $establecimientos[0]['id']) as $p) {
                $config = $secRepo->getConfigSecuencial((int) $p['id'], 'Egresos');
                if (empty($config['id'])) {
                    continue;
                }
                $puntos[] = $p;
            }
        }
        // Series REALMENTE usadas en egresos guardados, para el filtro "Serie"
        // del buscador — a diferencia de $puntos (solo sirve para elegir la
        // serie de un egreso NUEVO), esto incluye series de cualquier
        // establecimiento y aunque el punto ya no tenga secuencial configurado.
        $seriesFiltro   = $this->repository->getSeriesDistintas($idEmpresa);
        $tiposFiltro    = $this->repository->getTiposEgresoDistintos($idEmpresa);
        $usuariosFiltro = $this->repository->getUsuariosConEgresos($idEmpresa);

        // Formas de pago en el "Orden" de Formas de Cobro y Pago, con su saldo solo si la forma
        // tiene "Mostrar saldo" (el de un anticipo se consulta por proveedor vía AJAX).
        $formasPago = (new \App\Services\modulos\FormaPagoService(new \App\repositories\modulos\FormaPagoRepository()))
            ->getFormasConSaldo($idEmpresa, 'EGRESO');

        $conceptos  = $this->service->getConceptosEgreso($idEmpresa);

        // Los botones de concepto ligados a un módulo (Compra/Liquidación/Nómina) solo se
        // muestran si hay algún documento pendiente de ese tipo en la empresa; los conceptos
        // sin módulo (GENERAL) y sin búsqueda de documentos (p. ej. Anticipo Proveedor) no
        // dependen de esto y siempre se muestran.
        $comportamientosConPendientes = [];
        foreach (['COMPRA', 'LIQUIDACION', 'ROL'] as $tipoDoc) {
            $chk = $this->repository->buscarDocumentosPendientesEgreso($idEmpresa, '', $tipoDoc);
            if (!empty($chk['data'])) {
                $comportamientosConPendientes[] = $tipoDoc;
            }
        }

        // Atajos "crear X" de la barra del modal: solo se muestran si el usuario puede crear en
        // ese módulo (el guard real sigue en el guardar de cada módulo, con requireCrear()).
        $permAtajos = [
            'forma_pago' => $this->permisosModuloPorRuta('modulos/formas_cobros_pagos')['crear'],
            'opcion'     => $this->permisosModuloPorRuta('modulos/opciones_ingreso_egreso')['crear'],
            'proveedor'  => $this->permisosModuloPorRuta('modulos/proveedores')['crear'],
            'empleado'   => $this->permisosModuloPorRuta('modulos/empleados')['crear'],
        ];

        $this->viewWithLayout('layouts.main', 'modulos/egresos/index', [
            'titulo'            => 'Egresos',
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
            'rutaModulo'        => $this->getRutaModulo(),
            'empresa'           => $empresaData,
            'establecimientos'  => $establecimientos,
            'puntos'            => $puntos,
            'seriesFiltro'      => $seriesFiltro,
            'tiposFiltro'       => $tiposFiltro,
            'usuariosFiltro'    => $usuariosFiltro,
            'formasPago'        => $formasPago,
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

        // PDF/Excel exportan lo mismo que ve el usuario: sin acceso total, solo lo suyo.
        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        return $this->service->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $orden, $idUsuarioFiltro);
    }

    private ?bool $conProyecto = null;

    /**
     * ¿La empresa tiene proyectos activos? Solo entonces el listado, sus filtros y sus
     * exportaciones muestran la columna Proyecto. Se resuelve una vez por petición.
     */
    private function conProyecto(): bool
    {
        return $this->conProyecto ??= $this->service->getProyectosActivos((int) $_SESSION['id_empresa']) !== [];
    }

    /** Exporta a Excel el listado de Egresos (con los mismos filtros/orden del buscador). */
    public function exportExcel(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa     = (int) $_SESSION['id_empresa'];
        $empresaModel  = new Empresa();
        $empresa       = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? '';

        $conProyecto = $this->conProyecto();
        $headers    = ['Nº Egreso', 'Fecha', 'Tipo', 'Beneficiario', 'Cheque', 'Observaciones', 'Monto', 'Estado'];
        if ($conProyecto) {
            array_splice($headers, 6, 0, ['Proyecto']);
        }
        $exportData = [];
        foreach ($rows as $r) {
            $tipoLabel = \App\Helpers\TipoDocumentoHelper::egresoLabel(
                $r['tipos_detalle'] ?? null,
                $r['tipo_egreso'] ?? null,
                $r['concepto_nombre'] ?? null
            );
            $fila = [
                (string)($r['numero_egreso'] ?? ''),
                !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                $tipoLabel,
                (string)($r['sujeto_nombre'] ?? ''),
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
            $reportService->exportToExcel('Egresos', $headers, $exportData, 'Listado de Egresos', $nombreEmpresa);
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar Excel: ' . $e->getMessage();
            exit;
        }
    }

    /** Exporta a PDF el listado de Egresos (con los mismos filtros/orden del buscador). */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa     = (int) $_SESSION['id_empresa'];
        $empresaModel  = new Empresa();
        $empresa       = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE EGRESOS';
        $conProyecto   = $this->conProyecto();

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }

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
                    <h2>Listado de Egresos</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 12%">Nº Egreso</th>
                            <th style="width: 8%">Fecha</th>
                            <th style="width: 14%">Tipo</th>
                            <th style="width: 17%">Beneficiario</th>
                            <th style="width: 12%">Cheque</th>
                            <th style="width: <?= $conProyecto ? 9 : 17 ?>%">Observaciones</th>
                            <?php if ($conProyecto): ?><th style="width: 8%">Proyecto</th><?php endif; ?>
                            <th style="width: 10%" class="text-end">Monto</th>
                            <th style="width: 10%">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $tipoLabel = \App\Helpers\TipoDocumentoHelper::egresoLabel(
                                $r['tipos_detalle'] ?? null,
                                $r['tipo_egreso'] ?? null,
                                $r['concepto_nombre'] ?? null
                            );
                            ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($r['numero_egreso'] ?? '')) ?></td>
                                <td><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td><?= htmlspecialchars($tipoLabel) ?></td>
                                <td><?= htmlspecialchars((string)($r['sujeto_nombre'] ?? '')) ?></td>
                                <td><?= htmlspecialchars(\App\Helpers\ChequesListado::texto($r['cheques_json'] ?? null)) ?></td>
                                <td><?= htmlspecialchars((string)($r['observaciones'] ?? '')) ?></td>
                                <?php if ($conProyecto): ?><td><?= htmlspecialchars((string)($r['proyecto_nombre'] ?? '')) ?></td><?php endif; ?>
                                <td class="text-end"><?= number_format((float)($r['monto_total'] ?? 0), 2) ?></td>
                                <td><?= ucfirst((string)($r['estado'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Egresos_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar PDF: ' . $e->getMessage();
            exit;
        }
    }

    /** Buscador predictivo de cuentas contables de movimiento para la grilla manual de egresos. */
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

    /** Saldo de un anticipo a proveedor para el proveedor seleccionado. */
    public function getSaldoAnticipoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idForma   = (int) ($_GET['id_forma'] ?? 0);
        $idTercero = (int) ($_GET['id_tercero'] ?? 0);

        if ($idForma <= 0 || $idTercero <= 0) {
            echo json_encode(['ok' => false, 'mensaje' => 'Forma y proveedor requeridos.']);
            exit;
        }

        $fpService = new \App\Services\modulos\FormaPagoService(new \App\repositories\modulos\FormaPagoRepository());
        $saldo = $fpService->getSaldoAnticipo($idEmpresa, $idForma, $idTercero);
        echo json_encode(['ok' => true, 'saldo' => $saldo]);
        exit;
    }

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de los egresos.
     * Devuelve cada documento pagado / forma de pago que coincide y el egreso al que
     * pertenece.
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
            $rows[] = [
                'origen'        => $esDoc ? 'Documento pagado' : 'Forma de pago',
                'tipo'          => $esDoc
                    ? \App\Helpers\TipoDocumentoHelper::egresoLabel($r['tipo'] ?? null, $r['tipo'] ?? null, null)
                    : ($r['tipo'] ?? 'Forma de pago'),
                'referencia'    => $r['referencia'] ?? '',
                'descripcion'   => $r['descripcion'] ?? '',
                'monto'         => number_format((float) ($r['monto'] ?? 0), 2),
                'id_egreso'     => (int) $r['id_egreso'],
                'numero_egreso' => $r['numero_egreso'] ?? '',
                'fecha'         => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                'beneficiario'  => $r['beneficiario'] ?? '',
                'estado'        => \App\Helpers\RedContadores::etiquetaEstadoDocumento((string) ($r['estado'] ?? 'registrado')),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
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
        $page       = max(1, (int) ($_GET['page'] ?? 1));
        $orden      = \App\Helpers\OrdenListado::leer($prefsVista, 'fecha_emision', 'DESC');
        $ordenCol   = \App\Helpers\OrdenListado::primeraCol($orden, 'fecha_emision');
        $ordenDir   = \App\Helpers\OrdenListado::primeraDir($orden, 'DESC');
        $perPage = $this->porPagina();

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $result     = $this->service->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $orden, $idUsuarioFiltro);
        $rows       = $result['rows'];
        $total      = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from       = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to         = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="' . ($this->conProyecto() ? 9 : 8) . '" class="text-center py-5 text-muted"><i class="bi bi-cash-stack fs-3 d-block mb-2"></i>No se encontraron egresos.</td></tr>';
        } else {
            foreach ($rows as $r) {
                echo $this->renderFila($r);
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        $prevDis = ($page <= 1) ? 'disabled' : '';
        $nextDis = ($page >= $totalPages) ? 'disabled' : '';
        echo '<button type="button" class="btn btn-outline-secondary btn-sm" ' . $prevDis . ' onclick="window.EGR_cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>
              <button type="button" class="btn btn-outline-secondary btn-sm" ' . $nextDis . ' onclick="window.EGR_cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
        $paginationHtml = ob_get_clean();

        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'       => "$from-$to/$total"
        ]);
        exit;
    }

    /**
     * Una fila del listado. El HTML vive en un único partial que incluyen la carga inicial
     * (index.php), el refresco AJAX y la fila del egreso recién guardado.
     */
    private function renderFila(array $r): string
    {
        $conProyecto = $this->conProyecto();
        ob_start();
        include MVC_APP . '/views/modulos/egresos/_fila.php';
        return (string) ob_get_clean();
    }

    /**
     * HTML de la fila del egreso recién guardado (nuevo o editado), con el mismo alcance que
     * el listado (registros propios incluidos). La vista lo usa para actualizar ese registro
     * en el listado sin perder la página, el orden ni los filtros. El egreso YA se guardó:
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

    public function getEgresoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $egreso = $this->service->getPorId($id, $idEmpresa);
        if (!$egreso) {
            echo json_encode(['ok' => false, 'mensaje' => 'Egreso no encontrado.']);
            exit;
        }

        // El modal decide con esto si abre en solo lectura (periodo contable cerrado).
        $egreso['periodo_cerrado'] = $this->service->esPeriodoCerrado($egreso['fecha_emision'] ?? null, $idEmpresa);

        echo json_encode(['ok' => true, 'data' => $egreso]);
        exit;
    }

    public function getSecuencialAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        $tipo    = 'Egresos'; // Map valid definition needed in SecuencialRepository map, assumes same fallback strategy.
        // Fecha del documento: solo se usa si este tipo está configurado para numerar por
        // fecha de emisión (Empresa → Secuenciales). El modal la manda al cambiarla, para
        // que el número que se muestra sea el del periodo correcto.
        $fecha   = trim($_GET['fecha'] ?? '') ?: null;

        $secService = new \App\Services\SecuencialService();
        $res = $secService->obtenerSiguienteSecuencial($idPunto, $tipo, $fecha);

        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ProveedorRepository();
        $result = $repo->getListado($idEmpresa, $q, 1, 15, 'razon_social', 'ASC');

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getEmpleadosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\EmpleadoRepository();
        $result = $repo->getListado($idEmpresa, $q, 1, 15, 'nombres_apellidos', 'ASC');

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function getDocumentosPendientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $sujetoTipo = trim($_GET['tipo_sujeto'] ?? 'PROVEEDOR');
        $sujetoId   = (int) ($_GET['sujeto_id'] ?? 0);

        if ($sujetoId <= 0) {
            echo json_encode(['ok' => true, 'data' => []]);
            exit;
        }

        $docs = [];
        if ($sujetoTipo === 'PROVEEDOR') {
            $docs = $this->service->getDocumentosPendientesProveedor($sujetoId, $idEmpresa);
        } else if ($sujetoTipo === 'EMPLEADO') {
            $docs = $this->service->getDocumentosPendientesEmpleado($sujetoId, $idEmpresa);
        }

        echo json_encode(['ok' => true, 'data' => $docs]);
        exit;
    }

    public function guardarAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $data = $_POST;
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true);
            }

            $data['id_empresa'] = (int) $_SESSION['id_empresa'];
            $data['usuario_id'] = (int) $_SESSION['id_usuario'];

            // El número lo asigna el SERVIDOR, no el navegador: el secuencial que llega en el POST
            // lo calculó getSecuencialAjax() al abrir el modal y puede tener minutos de antigüedad
            // (dos usuarios que abren el modal a la vez reciben el mismo). Se recalcula dentro de la
            // transacción para que el pg_advisory_xact_lock lo proteja hasta el INSERT (CLAUDE.md §8).
            $id = $this->registrarConSecuencialReservado($data);

            echo json_encode(['ok' => true, 'mensaje' => 'Egreso registrado satisfactoriamente.', 'id' => $id, 'fila' => $this->filaGuardada($id)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Registra un egreso reservando su secuencial dentro de la MISMA transacción que lo inserta.
     *
     * El punto de emisión se valida contra la empresa activa y la serie de texto se toma de ESE
     * punto, no de lo que mande el navegador: así nunca queda desalineada de la FK, que es por
     * donde el generador cuenta los números ya usados.
     *
     * EgresoService::registrar() detecta la transacción abierta y no abre otra ni hace commit, de
     * modo que el lock del secuencial sigue vigente hasta el COMMIT de aquí.
     */
    private function registrarConSecuencialReservado(array $data): int
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idPunto   = (int) ($data['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            throw new \Exception('Debe seleccionar la serie (punto de emisión) del egreso.');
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
                ->obtenerSiguienteSecuencial($idPunto, 'Egresos', $data['fecha_emision'] ?? null);

            $data['id_establecimiento'] = $punto['id_establecimiento'] ?: null;
            $data['id_punto_emision']   = $idPunto;
            $data['establecimiento']    = $est;
            $data['punto_emision']      = $ptoNum;
            $data['secuencial']         = $secRes['formateado'];
            $data['numero_egreso']      = "{$est}-{$ptoNum}-{$secRes['formateado']}";

            $id = $this->service->registrar($data);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        // Asiento contable y sincronización de nómina van FUERA de la transacción (un fallo ahí no
        // debe revertir el egreso, y dentro de la transacción abortaría el COMMIT). registrar() solo
        // los ejecuta cuando él mismo abre la transacción, así que se piden aquí, ya comiteado.
        $this->service->tareasPostCommit($id, $data);
        return $id;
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
     * Pestaña «Asiento contable» de un egreso SIN asiento: líneas que proponen las reglas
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
     * Registra a mano el asiento de un egreso que no tiene asiento. Permisos: actualizar Egresos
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
                $res['msg'] = 'El asiento de este egreso ya estaba registrado; no se creó otro.';
            } elseif (!empty($res['ok'])) {
                $res['msg'] = 'Asiento registrado a mano y enlazado al egreso.';
            }
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarPagosAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        try {
            $data = $_POST;
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true);
            }

            $id = (int)($data['id'] ?? 0);
            if ($id <= 0) {
                throw new \Exception("ID de egreso no válido.");
            }

            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $pagos = $data['pagos'] ?? [];
            $fechaEmision = $data['fecha_emision'] ?? null;

            $this->service->actualizarPagos($id, $pagos, $idEmpresa, $idUsuario, $fechaEmision, $data);

            echo json_encode(['ok' => true, 'mensaje' => 'Egreso actualizado correctamente.', 'id' => $id, 'fila' => $this->filaGuardada($id)]);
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

        try {
            $id = (int) ($_POST['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];

            $this->service->anular($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Egreso anulado con éxito.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function buscarDocumentosPendientesEgresoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $q         = trim($_GET['q'] ?? '');
            $tipo      = strtoupper(trim($_GET['tipo'] ?? 'COMPRA'));
            $excluirId = isset($_GET['excluir_egreso_id']) && $_GET['excluir_egreso_id'] !== ''
                         ? (int) $_GET['excluir_egreso_id'] : null;
            $fechaDesde = trim($_GET['fecha_desde'] ?? '') ?: null;
            $fechaHasta = trim($_GET['fecha_hasta'] ?? '') ?: null;

            if (!in_array($tipo, ['COMPRA', 'LIQUIDACION', 'ROL'])) {
                $tipo = 'COMPRA';
            }

            $result = $this->repository->buscarDocumentosPendientesEgreso($idEmpresa, $q, $tipo, $excluirId, $fechaDesde, $fechaHasta);
            echo json_encode(['ok' => true, 'data' => $result['data'], 'has_more' => $result['has_more']]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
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

    public function getUltimoChequeAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idForma = (int) ($_GET['id_forma_pago'] ?? 0);
        if ($idForma <= 0) {
            echo json_encode(['ok' => false, 'mensaje' => 'Forma de pago inválida']);
            exit;
        }

        $ultimo = $this->service->getUltimoNumeroCheque($idForma);
        
        // Tentar autoincrementar el número si es numérico
        $siguiente = '';
        if ($ultimo && preg_match('/^(\d+)$/', $ultimo, $matches)) {
            $siguiente = str_pad((string)((int)$matches[1] + 1), strlen($ultimo), '0', STR_PAD_LEFT);
        }

        echo json_encode([
            'ok' => true,
            'ultimo' => $ultimo,
            'siguiente' => $siguiente
        ]);
        exit;
    }

    /**
     * Genera el PDF (Comprobante de Egreso). Si la empresa tiene una plantilla
     * activa para 'egreso' se usa el diseñador; si no, el modelo general.
     */
    public function pdf(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $egreso = $this->service->getPorId($id, $idEmpresa);
            if (!$egreso) { http_response_code(404); echo 'Egreso no encontrado'; exit; }
            if (\App\Services\modulos\RedRevisionService::esEnRevision($egreso)) {
                http_response_code(409);
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'mensaje' => 'Este documento lo registró la Red Contable y espera revisión: el comprobante estará disponible cuando se apruebe.']);
                exit;
            }

            $empresa  = $this->cargarEmpresaParaPdf($idEmpresa, $egreso['id_punto_emision'] ?? null);
            $detalles = $egreso['detalles'] ?? [];
            $pagos    = $egreso['pagos'] ?? [];
            $asiento  = $this->service->getAsientoContable($id, $idEmpresa);

            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'egreso');
            if ($plantilla) {
                $renderer->generar($plantilla, $egreso, $detalles, $pagos, [], $empresa, 'D', $asiento);
            } else {
                (new \App\Services\modulos\ComprobanteCajaPdfService())
                    ->generarEgreso($egreso, $detalles, $pagos, $empresa, 'D', $asiento);
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    // ── Impresión de cheques ────────────────────────────────────────────────────

    /** Estado de impresión de uno o varios pagos-cheque (JSON). */
    public function estadoChequesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $ids = $this->parseIdsCheque($_GET['ids'] ?? ($_GET['id'] ?? ''));
            $estados = (new \App\Services\modulos\ChequeImpresionService())->estado($idEmpresa, $ids);
            echo json_encode(['ok' => true, 'estados' => $estados]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage(), 'estados' => []]);
        }
        exit;
    }

    /** Lista de cheques por imprimir para el modal masivo (JSON). */
    public function chequesPorImprimirAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros = [
                'id_forma_pago'   => (int) ($_GET['id_forma_pago'] ?? 0),
                'desde'           => trim($_GET['desde'] ?? ''),
                'hasta'           => trim($_GET['hasta'] ?? ''),
                'buscar'          => trim($_GET['b'] ?? ''),
                'solo_pendientes' => (($_GET['solo_pendientes'] ?? '1') === '1'),
            ];
            $rows = (new \App\Services\modulos\ChequeImpresionService())->listarPorImprimir($idEmpresa, $filtros);
            echo json_encode(['ok' => true, 'cheques' => $rows]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage(), 'cheques' => []]);
        }
        exit;
    }

    /** Genera y envía el PDF de los cheques indicados; registra la impresión. */
    public function imprimirCheque(): void
    {
        $this->requireLeer();
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            $ids = $this->parseIdsCheque($_GET['ids'] ?? ($_GET['id'] ?? ''));
            if (empty($ids)) { http_response_code(400); echo 'Sin cheques seleccionados.'; exit; }

            $pdf = (new \App\Services\modulos\ChequeImpresionService())
                ->imprimirLote($idEmpresa, $ids, $idUsuario);

            $nombre = (count($ids) === 1) ? ('Cheque_' . $ids[0] . '.pdf') : 'Cheques.pdf';
            // dl=1 → descarga (attachment); por defecto inline para imprimir directo.
            $dispo = (($_GET['dl'] ?? '') === '1') ? 'attachment' : 'inline';
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . $dispo . '; filename="' . $nombre . '"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al imprimir cheque: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Resuelve (o crea) la plantilla de impresión de cheque del banco de la forma
     * de pago indicada, y devuelve la URL del diseñador visual para configurarla.
     * Afecta a TODOS los cheques de ese banco (no solo al pago actual).
     */
    public function configurarImpresionChequeAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idEmpresa    = (int) $_SESSION['id_empresa'];
            $idUsuario    = (int) ($_SESSION['id_usuario'] ?? 0);
            $idFormaPago  = (int) ($_GET['id_forma_pago'] ?? 0);
            if ($idFormaPago <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Selecciona una cuenta/banco específico.']);
                exit;
            }

            $forma = (new \App\repositories\modulos\FormaPagoRepository())->getPorId($idFormaPago, $idEmpresa);
            if (!$forma) {
                echo json_encode(['ok' => false, 'mensaje' => 'Forma de pago no encontrada.']);
                exit;
            }
            $idBanco = (int) ($forma['id_banco'] ?? 0);
            if ($idBanco <= 0) {
                echo json_encode(['ok' => false, 'mensaje' => 'Esta forma de pago no tiene un banco asociado.']);
                exit;
            }

            $id  = (new \App\Services\modulos\ChequeImpresionService())
                ->resolverConfiguracionImpresion($idEmpresa, $idBanco, $idUsuario, (string) ($forma['banco_nombre'] ?? ''));
            $url = BASE_URL . '/modulos/plantillas-pdf?action=disenador&id=' . $id;
            echo json_encode(['ok' => true, 'id' => $id, 'url' => $url]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Actualiza la fecha de cobro de un cheque (si no está reportado como cobrado). */
    public function actualizarFechaCobroChequeAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            $idPago    = (int) ($_POST['id_pago'] ?? 0);
            $fecha     = trim($_POST['fecha_cobro'] ?? '');
            if (!$idPago || $fecha === '') {
                echo json_encode(['ok' => false, 'mensaje' => 'Datos incompletos.']); exit;
            }
            $this->service->actualizarFechaCobroCheque($idEmpresa, $idPago, $fecha, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Fecha de cobro actualizada.', 'fecha_cobro' => $fecha]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Cambia el nombre a imprimir en el cheque (sin cambiar el beneficiario del egreso). */
    public function actualizarBeneficiarioChequeAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            $idPago    = (int) ($_POST['id_pago'] ?? 0);
            $nombre    = trim($_POST['nombre'] ?? '');
            if (!$idPago) { echo json_encode(['ok' => false, 'mensaje' => 'Pago no indicado.']); exit; }
            $this->service->actualizarBeneficiarioCheque($idEmpresa, $idPago, $nombre, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Nombre del cheque actualizado.', 'nombre' => $nombre]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Normaliza el parámetro ids ("1,2,3") a un array de enteros. */
    private function parseIdsCheque($raw): array
    {
        $raw = is_array($raw) ? implode(',', $raw) : (string) $raw;
        $ids = array_filter(array_map('intval', explode(',', $raw)));
        return array_values(array_unique($ids));
    }

    /**
     * Exporta a Excel (XLSX) el Comprobante de Egreso: cabecera, documentos
     * aplicados y formas de pago. Mismos datos que el PDF
     * (ComprobanteCajaPdfService::generarEgreso).
     */
    public function exportarExcelAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $egreso = $this->service->getPorId($id, $idEmpresa);
            if (!$egreso || (int) ($egreso['id_empresa'] ?? 0) !== $idEmpresa) {
                http_response_code(404); echo 'Egreso no encontrado'; exit;
            }

            $detalles = $egreso['detalles'] ?? [];
            $pagos    = $egreso['pagos'] ?? [];
            $empresa  = $this->cargarEmpresaParaPdf($idEmpresa, $egreso['id_punto_emision'] ?? null);
            $numero   = (string) ($egreso['numero_egreso'] ?? $id);
            $sujeto   = trim((string) ($egreso['sujeto_nombre'] ?? ''));

            require_once MVC_ROOT . '/vendor/autoload.php';

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Egreso');

            $sheet->setCellValue('A1', strtoupper((string) ($empresa['nombre'] ?? '')));
            $sheet->mergeCells('A1:G1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

            $sheet->setCellValue('A2', 'COMPROBANTE DE EGRESO N.° ' . $numero);
            $sheet->mergeCells('A2:G2');
            $sheet->getStyle('A2')->getFont()->setBold(true);

            $fecha = !empty($egreso['fecha_emision']) ? date('d-m-Y', strtotime((string) $egreso['fecha_emision'])) : '';
            $sheet->setCellValue('A3', 'Fecha: ' . $fecha);
            $sheet->setCellValue('D3', 'Pagado a: ' . ($sujeto !== '' ? $sujeto : '—'));
            $sheet->setCellValue('A4', 'Identificación: ' . (string) ($egreso['sujeto_ruc'] ?? ''));
            $sheet->setCellValue('D4', 'Estado: ' . ucfirst((string) ($egreso['estado'] ?? '')));
            $sheet->setCellValue('A5', 'Concepto: ' . (trim((string) ($egreso['observaciones'] ?? '')) ?: '—'));
            $sheet->mergeCells('A5:G5');

            $headerRow = 7;
            $headers = ['Tipo', 'N.° Documento', 'Descripción', 'Monto Doc.', 'Saldo Anterior', 'Pagado', 'Saldo Actual'];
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
                $sheet->setCellValue('F' . $row, (float) ($d['monto_pagado'] ?? 0));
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
            $sheet->setCellValue('G' . $row, (float) ($egreso['monto_total'] ?? 0));
            $sheet->getStyle('G' . $row)->getFont()->setBold(true);
            $sheet->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');

            if (!empty($pagos)) {
                $row += 2;
                $sheet->setCellValue('A' . $row, 'Formas de Pago');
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
                    $sheet->setCellValueExplicit('A' . $row, (string) ($p['forma_pago_nombre'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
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
            $nombre = 'Egreso_' . $numero . '.xlsx';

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

    /** Envía por correo el PDF del comprobante de egreso. */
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

            $egreso = $this->service->getPorId($id, $idEmpresa);
            if (!$egreso) { echo json_encode(['ok' => false, 'mensaje' => 'Egreso no encontrado.']); exit; }
            if (\App\Services\modulos\RedRevisionService::esEnRevision($egreso)) { echo json_encode(['ok' => false, 'mensaje' => 'Este documento lo registró la Red Contable y espera revisión: el comprobante estará disponible cuando se apruebe.']); exit; }

            // Destino: correo del POST o, si viene vacío, el del proveedor/empleado.
            $correo = trim($_POST['correo'] ?? '');
            if ($correo === '') {
                $db = \App\core\Database::getConnection();
                if (!empty($egreso['id_proveedor'])) {
                    $st = $db->prepare("SELECT email FROM proveedores WHERE id = ? AND id_empresa = ?");
                    $st->execute([(int) $egreso['id_proveedor'], $idEmpresa]);
                    $correo = trim((string) $st->fetchColumn());
                } elseif (!empty($egreso['id_empleado'])) {
                    $st = $db->prepare("SELECT email FROM empleados WHERE id = ? AND id_empresa = ?");
                    $st->execute([(int) $egreso['id_empleado'], $idEmpresa]);
                    $correo = trim((string) $st->fetchColumn());
                }
            }
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'mensaje' => 'Ingrese un correo válido.']);
                exit;
            }

            $empresa    = new Empresa();
            $empresaRow = $empresa->getPorId($idEmpresa) ?? [];
            $num        = (string) ($egreso['numero_egreso'] ?? $id);
            $nombreDest = (string) ($egreso['sujeto_nombre'] ?? 'Beneficiario');
            $asunto     = 'Comprobante de Egreso ' . $num;
            $cuerpo     = $this->construirCuerpoCorreoEgreso($egreso, $empresaRow, $nombreDest);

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

    /** Cuerpo HTML del correo con el detalle del egreso (sin PDF). */
    private function construirCuerpoCorreoEgreso(array $eg, array $empresa, string $nombreDest): string
    {
        $num      = htmlspecialchars((string) ($eg['numero_egreso'] ?? ''));
        $fecha    = !empty($eg['fecha_emision']) ? date('d/m/Y', strtotime((string) $eg['fecha_emision'])) : '';
        $ident    = htmlspecialchars((string) ($eg['sujeto_ruc'] ?? ''));
        $concepto = htmlspecialchars(trim((string) ($eg['observaciones'] ?? ''))) ?: '—';
        $total    = (float) ($eg['monto_total'] ?? 0);
        $letras   = $this->montoEnLetras($total);
        $sujeto   = htmlspecialchars($nombreDest);

        $filasDoc = '';
        foreach (($eg['detalles'] ?? []) as $d) {
            $tipo  = htmlspecialchars((string) ($d['tipo_documento'] ?? ''));
            $ndoc  = htmlspecialchars((string) ($d['numero_documento'] ?? '')) ?: '—';
            $desc  = htmlspecialchars((string) ($d['descripcion'] ?? '')) ?: '—';
            $monto = number_format((float) ($d['monto_pagado'] ?? 0), 2);
            $filasDoc .= "<tr><td style='border:1px solid #ddd;padding:5px'>$tipo</td><td style='border:1px solid #ddd;padding:5px'>$ndoc</td><td style='border:1px solid #ddd;padding:5px'>$desc</td><td style='border:1px solid #ddd;padding:5px;text-align:right'>\$$monto</td></tr>";
        }

        $filasPago = '';
        foreach (($eg['pagos'] ?? []) as $p) {
            $forma = htmlspecialchars((string) ($p['forma_pago_nombre'] ?? ''));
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
            <p>Le compartimos el detalle de su comprobante de egreso:</p>
            <table style='border-collapse:collapse;margin-bottom:12px'>
                <tr><td style='padding:3px 8px'><strong>Comprobante N.°</strong></td><td style='padding:3px 8px'>$num</td></tr>
                <tr><td style='padding:3px 8px'><strong>Fecha</strong></td><td style='padding:3px 8px'>$fecha</td></tr>
                <tr><td style='padding:3px 8px'><strong>Pagado a</strong></td><td style='padding:3px 8px'>$sujeto</td></tr>
                " . ($ident !== '' ? "<tr><td style='padding:3px 8px'><strong>Identificación</strong></td><td style='padding:3px 8px'>$ident</td></tr>" : '') . "
                <tr><td style='padding:3px 8px'><strong>Concepto</strong></td><td style='padding:3px 8px'>$concepto</td></tr>
            </table>
            <p style='margin:6px 0'><strong>Documentos pagados</strong></p>
            <table style='border-collapse:collapse;width:100%;margin-bottom:12px'>
                <tr><th $th>Tipo</th><th $th>N.° Documento</th><th $th>Descripción</th><th $th style='text-align:right'>Monto</th></tr>
                $filasDoc
            </table>
            <p style='margin:6px 0'><strong>Formas de pago</strong></p>
            <table style='border-collapse:collapse;width:100%;margin-bottom:12px'>
                <tr><th $th>Forma</th><th $th>Referencia</th><th $th style='text-align:right'>Valor</th></tr>
                $filasPago
            </table>
            <p style='font-size:16px'><strong>TOTAL: \$" . number_format($total, 2) . "</strong><br>
               <span style='font-size:12px;color:#666'>Son: $letras dólares</span></p>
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
