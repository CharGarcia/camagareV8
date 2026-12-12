<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ReporteIngresosEgresosRepository;
use App\repositories\modulos\VendedorRepository;
use App\Helpers\ColumnasReporte;
use App\Services\modulos\ReportePersonalizacionService;
use App\Services\modulos\PuntualidadPagoService;

class ReporteIngresosEgresosController extends BaseModuloController
{
    /** Formatos de celda de las hojas del Excel. */
    private const XL_DINERO     = '#,##0.00';
    private const XL_FECHA      = 'dd-mm-yyyy';
    private const XL_FECHA_HORA = 'dd-mm-yyyy hh:mm:ss';

    /** Formas de ver distintas de Documento (detalle). */
    private const VISTAS_RESUMEN = ['TERCERO', 'FORMA', 'FECHA', 'MES', 'ANTICIPOS', 'TIEMPO'];

    private const OPERACIONES =['TRANSFERENCIA' => 'Transferencia', 'DEPOSITO' => 'Depósito', 'DEBITO' => 'Débito', 'CHEQUE' => 'Cheque'];

    private ReporteIngresosEgresosRepository $repository;

    protected function getRutaModulo(): string
    {
        return 'modulos/reporte_ingresos_egresos';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new ReporteIngresosEgresosRepository();
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $this->viewWithLayout('layouts.main', 'modulos/reporte_ingresos_egresos/index', [
            'titulo'      => 'Reporte de Ingresos y Egresos',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'formas'      => $this->repository->getFormasPago($idEmpresa),
            'conceptos'   => $this->repository->getConceptos($idEmpresa),
            'proyectos'   => $this->repository->getProyectos($idEmpresa),
            'vendedores'  => (new VendedorRepository())->getVendedoresActivos($idEmpresa),
            'anios'       => $this->repository->getAnios($idEmpresa),
            'tramosOpciones' => PuntualidadPagoService::TRAMOS_OPCIONES,
            // Cabecera de la vista por defecto (Documento agrupado) antes de la primera consulta:
            // la dibuja el navegador con estas columnas (y la rehace si se personaliza).
            'cabInicio'   => ReportePersonalizacionService::crear()->pantallaJs($idEmpresa, $this->getRutaModulo(), 'COMPROBANTE'),
            'fullWidth'   => true,
            'base'        => BASE_URL,
        ]);
    }

    private function getFiltros(): array
    {
        $filtros = [
            'tipo_flujo'        => strtoupper(trim($_REQUEST['tipo_flujo'] ?? 'AMBOS')),
            'ver_por'           => strtoupper(trim($_REQUEST['ver_por'] ?? 'COMPROBANTE')), // DETALLE | COMPROBANTE | TERCERO | FORMA | FECHA | MES | ANTICIPOS | TIEMPO
            'fecha_desde'       => trim($_REQUEST['fecha_desde'] ?? ''),
            'fecha_hasta'       => trim($_REQUEST['fecha_hasta'] ?? ''),
            'tercero_tipo'      => strtoupper(trim($_REQUEST['tercero_tipo'] ?? '')),
            'tercero_id'        => (int) ($_REQUEST['tercero_id'] ?? 0),
            'id_vendedor'       => (int) ($_REQUEST['id_vendedor'] ?? 0),
            'id_forma'          => (int) ($_REQUEST['id_forma'] ?? 0),
            'operacion_bancaria'=> strtoupper(trim($_REQUEST['operacion_bancaria'] ?? '')),
            'id_concepto'       => (int) ($_REQUEST['id_concepto'] ?? 0),
            'id_proyecto'       => (int) ($_REQUEST['id_proyecto'] ?? 0),
            'estado'            => strtoupper(trim($_REQUEST['estado'] ?? '')) === 'ANULADO' ? 'ANULADO' : 'VIGENTES',
            'tipo_documento'    => strtoupper(trim($_REQUEST['tipo_documento'] ?? '')),
            'monto_min'         => trim($_REQUEST['monto_min'] ?? ''),
            'monto_max'         => trim($_REQUEST['monto_max'] ?? ''),
            'buscar'            => trim($_REQUEST['buscar'] ?? ''),
            // TODOS | MONETARIOS (sin lo cobrado/pagado con formas que no mueven dinero:
            // Anticipo, Otros) | NO_MONETARIOS (solo eso)
            // Vista Tiempo de cobro/pago: límites de los tramos de días («30,60,90»), normalizados.
            'tramos'            => implode(',', PuntualidadPagoService::tramos((string) ($_REQUEST['tramos'] ?? ''))),
            'movimientos'       => in_array($mov = strtoupper(trim($_REQUEST['movimientos'] ?? '')), ['MONETARIOS', 'NO_MONETARIOS'], true) ? $mov : 'TODOS',
        ];
        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro (p. ej. un favorito guardado antes, o el
        // id oculto del tercero). Lo usan la pantalla, el Excel y el PDF.
        return ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);
    }

    public function generarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $f = $this->getFiltros();

            $stats = $this->repository->getEstadisticas($idEmpresa, $f);
            // Columnas de la vista en pantalla, sin las que la empresa ocultó («Personalizar»).
            $vista = $this->vistaPersonalizacion($f);
            if ($vista === 'TIEMPO') {
                $this->rotulosTramo = self::tramosTiempo($f)['rotulos'];
            }
            $oc    = $this->ocultas($vista, 'pantalla');
            $n     = $this->nColumnas($vista, $oc);

            switch ($vista) {
                case 'COMPROBANTE':
                    $rows = $this->repository->getReporteAgrupadoComprobante($idEmpresa, $f);
                    $rowsHtml = $this->renderComprobante($rows, $oc, $n);
                    break;
                case 'TERCERO':
                    $rows = $this->repository->getReporteAgrupadoTercero($idEmpresa, $f);
                    $rowsHtml = $this->renderAgrupado($rows, $oc, $n);
                    break;
                case 'FORMA':
                    $rows = $this->repository->getReporteAgrupadoForma($idEmpresa, $f);
                    $rowsHtml = $this->renderForma($rows, $oc, $n);
                    break;
                case 'FECHA':
                case 'MES':
                    $rows = $vista === 'MES' ? $this->repository->getReporteAgrupadoMes($idEmpresa, $f)
                                             : $this->repository->getReporteAgrupadoFecha($idEmpresa, $f);
                    $rowsHtml = $this->renderPeriodo($rows, $vista, $oc, $n);
                    break;
                case 'ANTICIPOS_MOV':
                    $mov  = $this->repository->getAnticiposMovimientos($idEmpresa, $f);
                    $rows = $mov['movimientos'];
                    $rowsHtml = $this->renderAnticiposMovimientos($mov, $oc, $n);
                    break;
                case 'TIEMPO':
                    $rows = $this->repository->getTiempoCobro($idEmpresa, $f);
                    $rowsHtml = $this->renderTiempo($rows, $f, $oc, $n)
                               . self::avisoSinEmision($this->repository->contarTiempoSinEmision($idEmpresa, $f), $n);
                    break;
                case 'ANTICIPOS':
                    $rows = $this->repository->getAnticiposResumen($idEmpresa, $f);
                    $rowsHtml = $this->renderAnticipos($rows, $oc, $n);
                    break;
                default:
                    $rows = $this->repository->getReporteDetallado($idEmpresa, $f);
                    $rowsHtml = $this->renderDetalle($rows, $oc, $n);
            }

            $urlBase = BASE_URL . '/' . $this->getRutaModulo();
            $qs      = http_build_query($f);
            echo json_encode([
                'ok'        => true,
                'vista'     => $vista,
                'head'      => $this->theadHtml($vista, $oc),
                'columnas'  => $n,
                'rows'      => $rowsHtml,
                'total'     => count($rows),
                'ver_por'   => $f['ver_por'],
                'movimientos_tercero' => $f['ver_por'] === 'ANTICIPOS' && $this->anticiposDeUnTercero($f),
                'stats'     => $stats,
                'excel_url' => $urlBase . '/exportExcel?' . $qs,
                'pdf_url'   => $urlBase . '/exportPdf?' . $qs,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Detalle de un ingreso o egreso para el panel lateral (clic en una fila): cabecera,
     * líneas y formas de cobro/pago. Lo valida el permiso de este reporte, no el de los
     * módulos de Ingresos/Egresos (quien ve el reporte puede no tener acceso a ellos).
     */
    public function getComprobanteAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $flujo = strtoupper(trim($_GET['flujo'] ?? '')) === 'EGRESO' ? 'EGRESO' : 'INGRESO';
        $doc = $this->repository->getComprobante((int) $_SESSION['id_empresa'], $flujo, (int) ($_GET['id'] ?? 0));
        if ($doc === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'No se encontró el ' . ($flujo === 'INGRESO' ? 'ingreso' : 'egreso') . '.']);
            exit;
        }
        echo json_encode(['ok' => true] + $doc);
        exit;
    }

    public function buscarTercerosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo = strtoupper(trim($_GET['tipo'] ?? 'CLIENTE'));
        $q    = trim($_GET['q'] ?? '');
        echo json_encode(['ok' => true, 'data' => $this->repository->buscarTerceros($idEmpresa, $tipo, $q)]);
        exit;
    }

    /**
     * <tr> de una fila que abre, al hacer clic, el detalle de su ingreso o egreso en el
     * panel lateral (partials/offcanvas_doc_preview.php, modo comprobante).
     */
    private static function trComprobante(string $flujo, int $id, string $numero, string $tercero, string $cls = ''): string
    {
        if ($id <= 0) {
            return '<tr class="' . $cls . '">';
        }
        return '<tr class="rie-fila-doc ' . $cls . '" style="cursor:pointer;" title="Ver el detalle del ' . ($flujo === 'INGRESO' ? 'ingreso' : 'egreso') . '"'
             . ' data-flujo="' . ($flujo === 'INGRESO' ? 'INGRESO' : 'EGRESO') . '" data-id="' . $id . '"'
             . ' data-numero="' . htmlspecialchars($numero) . '" data-tercero="' . htmlspecialchars($tercero) . '">';
    }

    /** Vista Anticipos con un cliente o proveedor elegido: se listan sus movimientos. */
    private function anticiposDeUnTercero(array $f): bool
    {
        return $f['tercero_id'] > 0 && in_array($f['tercero_tipo'], ['CLIENTE', 'PROVEEDOR'], true);
    }

    // ── Personalización por empresa (botón «Personalizar») ────────────────────
    // Catálogo: App\Helpers\ColumnasReporte. Cada medio (pantalla, Excel, PDF) conserva sus
    // columnas de siempre y aquí solo se quitan las que la empresa ocultó.

    /** Columnas ocultas por vista y medio ya resueltas en esta petición. */
    private array $ocultasCache = [];

    /** Vista del catálogo que corresponde a los filtros («Ver por» y, en Anticipos, si hay un tercero). */
    private function vistaPersonalizacion(array $f): string
    {
        if ($f['ver_por'] === 'ANTICIPOS' && $this->anticiposDeUnTercero($f)) {
            return 'ANTICIPOS_MOV';
        }
        return isset(ColumnasReporte::vistas($this->getRutaModulo())[$f['ver_por']]) ? $f['ver_por'] : 'DETALLE';
    }

    /** Configuración resuelta de una vista (columnas por medio y orientación). */
    private function personalizacion(string $vista): array
    {
        return ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $vista);
    }

    /** Columnas ocultas de una vista en un medio ('pantalla' | 'excel' | 'pdf'): clave => true. */
    private function ocultas(string $vista, string $medio): array
    {
        if (!isset($this->ocultasCache[$vista])) {
            $res   = $this->personalizacion($vista);
            $todas = ColumnasReporte::columnas($this->getRutaModulo(), $vista);
            foreach (['pantalla', 'excel', 'pdf'] as $m) {
                $this->ocultasCache[$vista][$m] = array_fill_keys(array_keys(array_diff_key($todas, $res[$m])), true);
            }
        }
        return $this->ocultasCache[$vista][$medio];
    }

    /** Columnas de la vista en pantalla (catálogo, en su orden), sin las ocultas. */
    private function columnasPantalla(string $vista, array $ocultas): array
    {
        return array_filter(
            ColumnasReporte::columnas($this->getRutaModulo(), $vista),
            static fn (array $c, string $clave): bool => !isset($ocultas[$clave]) && !in_array('pantalla', $c['no'], true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /** Número de columnas visibles en pantalla (para los colspan de las filas de aviso). */
    private function nColumnas(string $vista, array $ocultas): int
    {
        $cols = $this->columnasPantalla($vista, $ocultas);
        // Tiempo de cobro/pago: «tramos» se abre en una columna por tramo.
        $extra = ($vista === 'TIEMPO' && isset($cols['tramos']) && $this->rotulosTramo) ? count($this->rotulosTramo) - 1 : 0;
        return max(1, count($cols) + $extra);
    }

    /** Fila de encabezado de la tabla en pantalla para la vista. */
    private function theadHtml(string $vista, array $ocultas): string
    {
        $cols  = $this->columnasPantalla($vista, $ocultas);
        $claves = array_keys($cols);
        $html  = '<tr>';
        foreach ($cols as $clave => $c) {
            $cls = trim(ColumnasReporte::claseAlinear($c['alinear'])
                . ($clave === $claves[0] ? ' ps-3' : '')
                . ($clave === end($claves) ? ' pe-3' : ''));
            if ($clave === 'tramos' && $vista === 'TIEMPO' && $this->rotulosTramo) {
                // Una columna por tramo de días (selector «Tramos»).
                $ult = count($this->rotulosTramo) - 1;
                foreach ($this->rotulosTramo as $i => $rotulo) {
                    $html .= '<th data-col="tramos" class="text-end' . ($i === $ult && $clave === end($claves) ? ' pe-3' : '') . '">' . htmlspecialchars($rotulo) . '</th>';
                }
                continue;
            }
            $html .= '<th data-col="' . $clave . '"' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . htmlspecialchars($c['titulo']) . '</th>';
        }
        return $html . '</tr>';
    }

    /** Une las celdas de una fila, sin las columnas ocultas ($celdas: clave => <td>). */
    private static function unirCeldas(array $celdas, array $ocultas): string
    {
        $html = '';
        foreach ($celdas as $clave => $td) {
            if (!isset($ocultas[$clave])) {
                $html .= $td;
            }
        }
        return $html;
    }

    /** Fila de aviso (sin resultados) que ocupa todo el ancho de la tabla. */
    private static function filaVacia(int $n, string $icono, string $texto): string
    {
        return '<tr><td colspan="' . $n . '" class="text-center py-5 text-muted"><i class="bi ' . $icono . ' fs-3 d-block mb-2"></i>' . $texto . '</td></tr>';
    }

    // ── Render de filas ───────────────────────────────────────────────────────

    private function badgeFlujo(string $flujo): string
    {
        return $flujo === 'INGRESO'
            ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Ingreso</span>'
            : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Egreso</span>';
    }

    /** Badge del estado del comprobante (Anulado en rojo; el resto en gris). */
    private static function badgeEstado(?string $estado): string
    {
        $estado = strtolower((string) $estado);
        return $estado === 'anulado'
            ? '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Anulado</span>'
            : '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">' . htmlspecialchars(ucfirst($estado ?: 'registrado')) . '</span>';
    }

    /** Celda de texto recortada con el texto completo en el tooltip. */
    private static function tdRecortado(mixed $texto, int $maxPx, string $extra = '', mixed $title = null, string $prefijoHtml = ''): string
    {
        return '<td class="text-truncate' . ($extra !== '' ? ' ' . $extra : '') . '" style="max-width:' . $maxPx . 'px" title="'
             . htmlspecialchars((string) ($title ?? $texto)) . '">' . $prefijoHtml . htmlspecialchars((string) $texto) . '</td>';
    }

    private function renderDetalle(array $rows, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-search', 'Sin resultados para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $signo = $r['tipo_flujo'] === 'INGRESO' ? 'text-success' : 'text-danger';
            $h .= self::trComprobante($r['tipo_flujo'], (int) $r['id_comprobante'], (string) ($r['numero'] ?? ''), (string) ($r['tercero_nombre'] ?? ''))
                . self::unirCeldas([
                    'flujo'            => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                    'numero'           => '<td><code class="text-secondary">' . htmlspecialchars($r['numero'] ?? '') . '</code></td>',
                    'fecha'            => '<td>' . (!empty($r['fecha']) ? date('d-m-Y', strtotime($r['fecha'])) : '—') . '</td>',
                    'tercero'          => self::tdRecortado($r['tercero_nombre'] ?? '—', 200, '', $r['tercero_nombre'] ?? ''),
                    'asesor'           => self::tdRecortado($r['vendedor'] ?? '', 140),
                    'numero_documento' => '<td><span class="badge bg-light text-dark border">' . htmlspecialchars($r['tipo_documento'] ?? '') . '</span> ' . htmlspecialchars($r['numero_documento'] ?? '') . '</td>',
                    'descripcion'      => self::tdRecortado($r['descripcion'] ?? '', 220, 'text-muted'),
                    'concepto'         => '<td>' . htmlspecialchars($r['concepto'] ?? '') . '</td>',
                    'formas'           => self::tdRecortado($r['formas_nombres'] ?? '', 180, '', $r['formas'] ?? ''),
                    'estado'           => '<td class="text-center">' . self::badgeEstado($r['estado'] ?? '') . '</td>',
                    'monto'           => '<td class="text-end fw-bold ' . $signo . '">$' . number_format((float)($r['monto'] ?? 0), 2)
                        . self::notaNoMonetario((float)($r['monto_anticipo'] ?? 0), (float)($r['monto_otros'] ?? 0)) . '</td>',
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    /**
     * Vista Documento (agrupado): una fila por ingreso/egreso, como se registró; los
     * documentos que cancela van juntos en una sola celda.
     */
    private function renderComprobante(array $rows, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-search', 'Sin resultados para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $signo  = $r['tipo_flujo'] === 'INGRESO' ? 'text-success' : 'text-danger';
            $lineas = (int) ($r['lineas'] ?? 0);
            $h .= self::trComprobante($r['tipo_flujo'], (int) $r['id_comprobante'], (string) ($r['numero'] ?? ''), (string) ($r['tercero_nombre'] ?? ''))
                . self::unirCeldas([
                    'flujo'         => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                    'numero'        => '<td><code class="text-secondary">' . htmlspecialchars($r['numero'] ?? '') . '</code></td>',
                    'fecha'         => '<td>' . (!empty($r['fecha']) ? date('d-m-Y', strtotime($r['fecha'])) : '—') . '</td>',
                    'tercero'       => self::tdRecortado($r['tercero_nombre'] ?? '—', 220, '', $r['tercero_nombre'] ?? ''),
                    'asesor'        => self::tdRecortado($r['asesor'] ?? '', 140),
                    'documentos'    => self::tdRecortado($r['documentos'] ?? '', 320, '', $r['detalle'] ?? '',
                        $lineas > 1 ? '<span class="badge bg-light text-dark border me-1">' . $lineas . ' doc.</span>' : ''),
                    'observaciones' => self::tdRecortado($r['observaciones'] ?? '', 200, 'text-muted'),
                    'concepto'      => '<td>' . htmlspecialchars($r['concepto'] ?? '') . '</td>',
                    'formas'        => self::tdRecortado($r['formas'] ?? '', 220),
                    'estado'        => '<td class="text-center">' . self::badgeEstado($r['estado'] ?? '') . '</td>',
                    'valor'         => '<td class="text-end fw-bold ' . $signo . '">$' . number_format((float)($r['valor'] ?? 0), 2)
                        . self::notaNoMonetario((float)($r['monto_anticipo'] ?? 0), (float)($r['monto_otros'] ?? 0)) . '</td>',
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    /**
     * Marcas de la parte pagada con formas no monetarias: el monto se muestra completo,
     * pero esa parte no es entrada/salida de dinero.
     */
    private static function notaNoMonetario(float $anticipo, float $otros): string
    {
        $badge = static fn (string $texto, string $title): string =>
            '<div><span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25 fw-normal"'
            . ' title="' . $title . '">' . $texto . '</span></div>';
        return ($anticipo > 0.004 ? $badge('Anticipo aplicado $' . number_format($anticipo, 2),
                    'Pagado con un anticipo: el dinero entró (o salió) cuando se registró el anticipo; esta parte no suma en Entrada/Salida de dinero ni en el Neto.') : '')
             . ($otros > 0.004 ? $badge('Otros (no monetario) $' . number_format($otros, 2),
                    'Pagado con una forma de tipo Otros (cruce, compensación…): no es entrada/salida de dinero.') : '');
    }

    /** Celda de "no monetario": guion cuando no hubo. */
    private static function celdaNoMonetario(float $valor): string
    {
        return '<td class="text-end">' . ($valor > 0.004
            ? '<span class="text-warning-emphasis">$' . number_format($valor, 2) . '</span>'
            : '<span class="text-muted">—</span>') . '</td>';
    }

    private function renderAgrupado(array $rows, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-people', 'Sin resultados para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $signo = $r['tipo_flujo'] === 'INGRESO' ? 'text-success' : 'text-danger';
            $tterc = match ($r['tercero_tipo']) { 'PROVEEDOR' => 'Proveedor', 'EMPLEADO' => 'Empleado', default => 'Cliente' };
            $h .= '<tr>'
                . self::unirCeldas([
                    'flujo'        => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                    'tipo'         => '<td><span class="badge bg-light text-dark border">' . $tterc . '</span></td>',
                    'tercero'      => '<td class="fw-medium">' . htmlspecialchars($r['tercero_nombre'] ?? '—') . '<div class="small text-muted">' . htmlspecialchars($r['tercero_ident'] ?? '') . '</div></td>',
                    'comprobantes' => '<td class="text-center">' . (int)($r['comprobantes'] ?? 0) . '</td>',
                    'documentos'   => '<td class="text-center">' . (int)($r['documentos'] ?? 0) . '</td>',
                    'total'        => '<td class="text-end">$' . number_format((float)($r['total'] ?? 0), 2) . '</td>',
                    'no_monetario' => self::celdaNoMonetario((float)($r['no_monetario'] ?? 0)),
                    'dinero'       => '<td class="text-end fw-bold ' . $signo . '">$' . number_format((float)($r['caja'] ?? 0), 2) . '</td>',
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    private function renderForma(array $rows, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-credit-card', 'Sin resultados para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $signo = $r['tipo_flujo'] === 'INGRESO' ? 'text-success' : 'text-danger';
            // Forma no monetaria (anticipo, otros): su total real, marcado como no entrada/salida de dinero.
            $esAnt = !empty($r['es_no_monetario']);
            $total = '$' . number_format((float)($r['total'] ?? 0), 2);
            $celdaTotal = $esAnt
                ? '<td class="text-end fw-bold text-warning-emphasis" title="Forma no monetaria (anticipo u otros): no entra ni sale dinero de caja o bancos.">'
                  . $total . '<div class="small fw-normal text-muted">no es entrada/salida de dinero</div></td>'
                : '<td class="text-end fw-bold ' . $signo . '">' . $total . '</td>';
            $h .= '<tr>'
                . self::unirCeldas([
                    'flujo'        => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                    'forma'        => '<td class="fw-medium">' . htmlspecialchars($r['forma_nombre'] ?? '—') . '</td>',
                    'tipo'         => '<td><span class="badge bg-light text-dark border">' . htmlspecialchars($r['forma_tipo'] ?? '') . '</span></td>',
                    'comprobantes' => '<td class="text-center">' . (int)($r['comprobantes'] ?? 0) . '</td>',
                    'pagos'        => '<td class="text-center">' . (int)($r['pagos_n'] ?? 0) . '</td>',
                    'total'        => $celdaTotal,
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    private function renderPeriodo(array $rows, string $modo, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-calendar3', 'Sin resultados para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $neto = (float)($r['neto'] ?? 0);
            $h .= '<tr>'
                . self::unirCeldas([
                    'periodo'          => '<td class="fw-medium">' . htmlspecialchars(self::etiquetaPeriodo((string)($r['periodo'] ?? ''), $modo)) . '</td>',
                    'ingresos'         => '<td class="text-end text-success">$' . number_format((float)($r['ingresos'] ?? 0), 2) . '</td>',
                    'ing_no_monetario' => self::celdaNoMonetario((float)($r['ingresos_no_monetario'] ?? 0)),
                    'n_ing'            => '<td class="text-center text-muted">' . (int)($r['n_ing'] ?? 0) . '</td>',
                    'egresos'          => '<td class="text-end text-danger">$' . number_format((float)($r['egresos'] ?? 0), 2) . '</td>',
                    'egr_no_monetario' => self::celdaNoMonetario((float)($r['egresos_no_monetario'] ?? 0)),
                    'n_egr'            => '<td class="text-center text-muted">' . (int)($r['n_egr'] ?? 0) . '</td>',
                    'neto'             => '<td class="text-end fw-bold ' . ($neto >= 0 ? 'text-primary' : 'text-danger') . '">$' . number_format($neto, 2) . '</td>',
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    private static function etiquetaPeriodo(string $periodo, string $modo): string
    {
        if ($modo === 'MES') {
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            [$a, $m] = array_pad(explode('-', $periodo), 2, '');
            return ($meses[$m] ?? $m) . ' ' . $a;
        }
        return $periodo !== '' ? date('d-m-Y', strtotime($periodo)) : '—';
    }

    /** Vista Anticipos: saldo por cliente/proveedor. */
    private function renderAnticipos(array $rows, array $oc, int $n): string
    {
        if (empty($rows)) {
            return self::filaVacia($n, 'bi-piggy-bank', 'Sin anticipos para los filtros seleccionados.');
        }
        $h = '';
        foreach ($rows as $r) {
            $fin = (float)($r['saldo_final'] ?? 0);
            $h .= '<tr>'
                . self::unirCeldas([
                    'flujo'          => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                    'tercero'        => '<td class="fw-medium">' . htmlspecialchars($r['tercero_nombre'] ?? '—') . '<div class="small text-muted">' . htmlspecialchars($r['tercero_ident'] ?? '') . '</div></td>',
                    'saldo_anterior' => '<td class="text-end">$' . number_format((float)($r['saldo_anterior'] ?? 0), 2) . '</td>',
                    'recibido'       => '<td class="text-end text-success">$' . number_format((float)($r['recibido'] ?? 0), 2) . '</td>',
                    'aplicado'       => '<td class="text-end text-warning-emphasis">$' . number_format((float)($r['aplicado'] ?? 0), 2) . '</td>',
                    'saldo_final'    => '<td class="text-end fw-bold ' . ($fin < 0 ? 'text-danger' : 'text-primary') . '">$' . number_format($fin, 2) . '</td>',
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    /** Vista Anticipos con un tercero elegido: saldo anterior y cada movimiento con su saldo. */
    private function renderAnticiposMovimientos(array $mov, array $oc, int $n): string
    {
        // Las filas de un ingreso/egreso (recibido, aplicado) abren su detalle al hacer clic.
        $fila = static fn (string $fecha, string $movimiento, string $num, string $forma, string $detalle, string $rec, string $apl, float $saldo, string $cls = '', array $m = []): string =>
            self::trComprobante((string) ($m['tipo_flujo'] ?? ''), (int) ($m['id_doc'] ?? 0), $num, '', $cls)
            . self::unirCeldas([
                'fecha'      => '<td>' . $fecha . '</td>',
                'movimiento' => '<td>' . $movimiento . '</td>',
                'numero'     => '<td><code class="text-secondary">' . htmlspecialchars($num) . '</code></td>',
                'forma'      => '<td>' . htmlspecialchars($forma) . '</td>',
                'detalle'    => self::tdRecortado($detalle, 260, 'text-muted'),
                'recibido'   => '<td class="text-end text-success">' . $rec . '</td>',
                'aplicado'   => '<td class="text-end text-warning-emphasis">' . $apl . '</td>',
                'saldo'      => '<td class="text-end fw-bold ' . ($saldo < 0 ? 'text-danger' : 'text-primary') . '">$' . number_format($saldo, 2) . '</td>',
            ], $oc)
            . '</tr>';
        $h = $fila('', '<span class="fw-medium">Saldo anterior</span>', '', '', 'Saldos iniciales y movimientos antes del periodo', '', '', (float) $mov['saldo_anterior'], 'table-light');
        foreach ($mov['movimientos'] as $m) {
            $esApl = $m['origen'] === 'APLICADO';
            $etq = $esApl
                ? '<span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25">Aplicado</span>'
                : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">' . ($m['tipo_flujo'] === 'INGRESO' ? 'Recibido' : 'Entregado') . '</span>';
            $h .= $fila(
                !empty($m['fecha']) ? date('d-m-Y', strtotime((string) $m['fecha'])) : '—',
                $etq, (string) $m['numero'], (string) $m['forma'], (string) $m['detalle'],
                $esApl ? '' : '$' . number_format((float) $m['recibido'], 2),
                $esApl ? '$' . number_format((float) $m['aplicado'], 2) : '',
                (float) $m['saldo'], '', $m
            );
        }
        if (empty($mov['movimientos'])) {
            $h .= '<tr><td colspan="' . $n . '" class="text-center py-3 text-muted">Sin movimientos de anticipo en el periodo.</td></tr>';
        }
        return $h;
    }

    // ── Exportaciones ─────────────────────────────────────────────────────────

    /**
     * Excel. La primera hoja, "Ingresos y Egresos", es el reporte tal como lo pide
     * el usuario: una fila por comprobante con tipo, número, fecha, tercero, valor,
     * detalle (el cuerpo del comprobante), observaciones y asesor, con los filtros y
     * totales arriba. Si en pantalla hay una vista de resumen (por tercero, forma,
     * día o mes), esa va en la segunda hoja. Luego "Detalle completo" (una fila por
     * línea con todas las columnas) y "Cobros y pagos" (una fila por forma de
     * cobro/pago).
     */
    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();
        $nombreEmpresa = (new \App\models\Empresa())->getPorId($idEmpresa)['nombre'] ?? '';

        try {
            $svc   = new \App\Services\ReportService();
            $stats  = $this->repository->getEstadisticas($idEmpresa, $f);
            $dinero = fn($v) => ((float) $v < 0 ? '-$' : '$') . number_format(abs((float) $v), 2);
            $info   = $this->describirFiltros($idEmpresa, $f) + [
                'Totales'  => sprintf('Ingresos %s (%d)  |  Egresos %s (%d)',
                    $dinero($stats['total_ingresos']), $stats['n_ingresos'],
                    $dinero($stats['total_egresos']), $stats['n_egresos']),
                'No monetario' => sprintf('Ingresos %s (anticipo %s, otros %s)  |  Egresos %s (anticipo %s, otros %s)',
                    $dinero($stats['no_monetario_ingresos']), $dinero($stats['anticipo_ingresos']), $dinero($stats['otros_ingresos']),
                    $dinero($stats['no_monetario_egresos']), $dinero($stats['anticipo_egresos']), $dinero($stats['otros_egresos'])),
                'Dinero' => sprintf('Entrada %s  |  Salida %s  |  Neto %s',
                    $dinero($stats['caja_ingresos']), $dinero($stats['caja_egresos']), $dinero($stats['neto'])),
                'Generado' => date('d-m-Y H:i:s'),
            ];

            if ($this->vistaPersonalizacion($f) === 'TIEMPO') {
                $info['Tramos'] = implode(' · ', self::tramosTiempo($f)['limites']) . ' días (desde la emisión del documento)';
                $sinEmision = $this->repository->contarTiempoSinEmision($idEmpresa, $f);
                if ($sinEmision > 0) {
                    $info['No incluidas'] = $sinEmision . ' línea(s) de documentos no registrados en el sistema (sin fecha de emisión)';
                }
            }
            $resumen = $this->hojaResumen($idEmpresa, $f);
            $libro   = $svc->construirSpreadsheet($resumen['headers'], $resumen['data'], 'Ingresos y Egresos', $nombreEmpresa, $info, $resumen['formatos']);
            // Detalle y Observaciones son textos largos (el detalle trae una línea por
            // renglón): ancho fijo con ajuste de texto en lugar del ancho automático,
            // solo sobre las filas de datos (las últimas count(data) filas de la hoja).
            $hoja   = $libro->getActiveSheet();
            $ultima = $hoja->getHighestRow();
            $primera = $ultima - count($resumen['data']) + 1;
            foreach (['documentos' => 60, 'formas' => 45, 'observaciones' => 40] as $clave => $ancho) {
                foreach ($resumen['pos'][$clave] ?? [] as $col) {
                    $letra = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                    $hoja->getColumnDimension($letra)->setAutoSize(false)->setWidth($ancho);
                    if ($resumen['data']) {
                        $hoja->getStyle("$letra$primera:$letra$ultima")->getAlignment()
                             ->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
                    }
                }
            }

            $vista = $this->vistaPersonalizacion($f);
            if (in_array($vista, [...self::VISTAS_RESUMEN, 'ANTICIPOS_MOV'], true)) {
                $exp = $this->hojaVista($idEmpresa, $f, $vista);
                $hojaModo = match ($vista) {
                    'TERCERO' => 'Por tercero', 'FORMA' => 'Por forma de pago', 'FECHA' => 'Por día',
                    'ANTICIPOS', 'ANTICIPOS_MOV' => 'Anticipos', 'TIEMPO' => 'Tiempo de cobro-pago', default => 'Por mes',
                };
                $svc->agregarHoja($libro, $exp['headers'], $exp['data'], $hojaModo, $exp['formatos']);
            }
            $detalle = $this->hojaDetalle($idEmpresa, $f);
            $svc->agregarHoja($libro, $detalle['headers'], $detalle['data'], 'Detalle completo', $detalle['formatos']);
            $pagos = $this->hojaPagos($idEmpresa, $f);
            $svc->agregarHoja($libro, $pagos['headers'], $pagos['data'], 'Cobros y pagos', $pagos['formatos']);
            $svc->descargarSpreadsheet($libro, 'Ingresos y Egresos');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo 'Error al generar Excel: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Hoja "Ingresos y Egresos": una fila por comprobante (los mismos de la vista
     * Documento, sin tope). Tipo, número, fecha, cliente/proveedor/empleado, valor,
     * detalle (las líneas del cuerpo del comprobante, una por renglón), observaciones
     * y asesor. El asesor es el vendedor de los documentos cobrados o, en las líneas
     * de otros conceptos, el vendedor asignado al cliente.
     */
    private function hojaResumen(int $idEmpresa, array $f): array
    {
        // "Valor" es el comprobante completo; aparte, cuánto se pagó con formas no monetarias
        // (anticipo, otros) y cuánto fue entrada/salida de dinero.
        // Esta hoja sigue la personalización de la vista Documento (agrupado), en cualquier vista.
        return self::hojaExcel([
            ['flujo',         'Tipo',                           null,            static fn ($r) => $r['tipo_flujo'] === 'INGRESO' ? 'Ingreso' : 'Egreso'],
            ['numero',        'N° Ingreso/Egreso',              null,            static fn ($r) => $r['numero']],
            ['fecha',         'Fecha',                          self::XL_FECHA,  static fn ($r) => self::xlFecha($r['fecha'])],
            ['tercero',       'Cliente / Proveedor / Empleado', null,            static fn ($r) => $r['tercero_nombre']],
            ['valor',         'Valor',                          self::XL_DINERO, static fn ($r) => (float) $r['valor']],
            ['no_monetario',  'No monetario',                   self::XL_DINERO, static fn ($r) => self::noMonetarioXl($r['no_monetario'])],
            ['dinero',        'Entrada/salida de dinero',       self::XL_DINERO, static fn ($r) => (float) $r['caja']],
            ['documentos',    'Detalle',                        null,            static fn ($r) => $r['detalle']],
            ['formas',        'Formas de cobro/pago',           null,            static fn ($r) => $r['formas_detalle']],
            ['observaciones', 'Observaciones',                  null,            static fn ($r) => $r['observaciones']],
            ['asesor',        'Asesor',                         null,            static fn ($r) => $r['asesor']],
        ], $this->repository->getResumenExport($idEmpresa, $f), $this->ocultas('COMPROBANTE', 'excel'));
    }

    /**
     * Arma una hoja de Excel desde columnas con clave del catálogo, sin las que la empresa
     * ocultó. $defs: [clave, encabezado, formato|null, fn(fila) => valor] en el orden de la
     * hoja (una clave puede ocupar varias columnas). Devuelve headers, data, formatos
     * (columna 1-based => formato) y pos (clave => columnas 1-based).
     */
    private static function hojaExcel(array $defs, array $rows, array $ocultas): array
    {
        $defs = array_values(array_filter($defs, static fn (array $d): bool => !isset($ocultas[$d[0]])));
        $formatos = [];
        $pos = [];
        foreach ($defs as $i => $d) {
            if ($d[2] !== null) {
                $formatos[$i + 1] = $d[2];
            }
            $pos[$d[0]][] = $i + 1;
        }
        $data = [];
        foreach ($rows as $r) {
            $data[] = array_map(static fn (array $d) => ($d[3])($r), $defs);
        }
        return ['headers' => array_column($defs, 1), 'data' => $data, 'formatos' => $formatos, 'pos' => $pos];
    }

    /**
     * Hoja "Detalle": una fila por línea de cada comprobante (las mismas que la vista
     * Documento, sin tope) con todo lo que se sabe de ella. Ingreso y egreso van en
     * columnas separadas para poder sumarlos directamente.
     */
    private function hojaDetalle(int $idEmpresa, array $f): array
    {
        // Esta hoja sigue la personalización de la vista Documento (detalle), en cualquier vista.
        $ing = static fn ($r): bool => $r['tipo_flujo'] === 'INGRESO';
        return self::hojaExcel([
            ['flujo',             'Flujo',                null,                 static fn ($r) => $ing($r) ? 'Ingreso' : 'Egreso'],
            ['numero',            'N° Comprobante',       null,                 static fn ($r) => $r['numero']],
            ['fecha',             'Fecha',                self::XL_FECHA,       static fn ($r) => self::xlFecha($r['fecha'])],
            ['estado',            'Estado',               null,                 static fn ($r) => ucfirst(strtolower((string) $r['estado']))],
            ['concepto',          'Concepto',             null,                 static fn ($r) => $r['concepto']],
            ['tercero_tipo',      'Tipo tercero',         null,                 static fn ($r) => ucfirst(strtolower((string) $r['tercero_tipo']))],
            ['tercero',           'Tercero',              null,                 static fn ($r) => $r['tercero_nombre']],
            ['identificacion',    'Identificación',       null,                 static fn ($r) => $r['tercero_ident']],
            ['asesor',            'Vendedor',             null,                 static fn ($r) => $r['vendedor']],
            ['tipo_documento',    'Tipo doc.',            null,                 static fn ($r) => $r['tipo_documento']],
            ['numero_documento',  'N° Documento',         null,                 static fn ($r) => $r['numero_documento']],
            ['fecha_documento',   'Fecha doc.',           self::XL_FECHA,       static fn ($r) => self::xlFecha($r['fecha_documento'])],
            ['descripcion',       'Descripción',          null,                 static fn ($r) => $r['descripcion']],
            ['valor_documento',   'Valor doc.',           self::XL_DINERO,      static fn ($r) => self::num($r['monto_documento'])],
            ['saldo_anterior',    'Saldo anterior',       self::XL_DINERO,      static fn ($r) => self::num($r['saldo_anterior'])],
            ['monto',             'Ingreso',              self::XL_DINERO,      static fn ($r) => $ing($r) ? (float) $r['monto'] : null],
            ['monto',             'Egreso',               self::XL_DINERO,      static fn ($r) => $ing($r) ? null : (float) $r['monto']],
            ['no_monetario',      'No monetario',         self::XL_DINERO,      static fn ($r) => self::noMonetarioXl((float) $r['monto_anticipo'] + (float) $r['monto_otros'])],
            ['saldo_actual',      'Saldo actual',         self::XL_DINERO,      static fn ($r) => self::num($r['saldo_actual'])],
            ['total_comprobante', 'Total comprobante',    self::XL_DINERO,      static fn ($r) => (float) $r['monto_comprobante']],
            ['formas',            'Formas de cobro/pago', null,                 static fn ($r) => $r['formas_pago']],
            ['cuenta',            'Cuenta contable',      null,                 static fn ($r) => trim(($r['cuenta_codigo'] ?? '') . ' ' . ($r['cuenta_nombre'] ?? ''))],
            ['observaciones',     'Observaciones',        null,                 static fn ($r) => $r['observaciones']],
            ['registrado_por',    'Registrado por',       null,                 static fn ($r) => $r['registrado_por']],
            ['registrado_el',     'Fecha registro',       self::XL_FECHA_HORA,  static fn ($r) => self::xlFecha($r['registrado_el'])],
        ], $this->repository->getDetalleExport($idEmpresa, $f), $this->ocultas('DETALLE', 'excel'));
    }

    /**
     * Hoja "Cobros y pagos": una fila por cada forma de cobro/pago de los comprobantes
     * (los mismos que la vista Por forma de cobro/pago), con la operación bancaria, el
     * cheque y los documentos que cancela.
     */
    private function hojaPagos(int $idEmpresa, array $f): array
    {
        $headers = ['Flujo', 'N° Comprobante', 'Fecha', 'Estado', 'Concepto', 'Tipo tercero', 'Tercero', 'Identificación',
                    'Vendedor', 'Forma de cobro/pago', 'Tipo de forma', 'Operación bancaria', 'N° Cheque', 'Referencia',
                    'Fecha cobro/pago', 'Beneficiario cheque', 'Ingreso', 'Egreso', 'No monetario', 'Documentos',
                    'Observaciones', 'Registrado por'];
        $data = [];
        foreach ($this->repository->getPagosExport($idEmpresa, $f) as $r) {
            // El cobro/pago con una forma no monetaria (anticipo, otros) va en su propia columna.
            $esAnt = !\App\Helpers\TiposFormaPago::esMonetario((string) ($r['forma_tipo'] ?? ''));
            $esIng = $r['tipo_flujo'] === 'INGRESO';
            $data[] = [
                $esIng ? 'Ingreso' : 'Egreso',
                $r['numero'],
                self::xlFecha($r['fecha']),
                ucfirst(strtolower((string) $r['estado'])),
                $r['concepto'],
                ucfirst(strtolower((string) $r['tercero_tipo'])),
                $r['tercero_nombre'],
                $r['tercero_ident'],
                $r['vendedor'],
                $r['forma_nombre'],
                $r['forma_tipo'],
                $r['operacion_bancaria'],
                $r['numero_cheque'],
                $r['referencia'],
                self::xlFecha($r['fecha_cobro']),
                $r['beneficiario_cheque'],
                $esIng && !$esAnt ? (float) $r['monto'] : null,
                !$esIng && !$esAnt ? (float) $r['monto'] : null,
                $esAnt ? (float) $r['monto'] : null,
                $r['documentos'],
                $r['observaciones'],
                $r['registrado_por'],
            ];
        }
        return [
            'headers'  => $headers,
            'data'     => $data,
            'formatos' => [3 => self::XL_FECHA, 15 => self::XL_FECHA, 17 => self::XL_DINERO, 18 => self::XL_DINERO, 19 => self::XL_DINERO],
        ];
    }

    /** Monto no monetario para el Excel: vacío cuando no hubo (en vez de 0,00 en cada fila). */
    private static function noMonetarioXl(mixed $valor): ?float
    {
        return (float) $valor > 0.004 ? round((float) $valor, 2) : null;
    }

    /**
     * Filtros aplicados en texto (etiqueta => valor), para el encabezado del Excel y
     * del PDF: un reporte descargado o impreso tiene que decir de qué periodo,
     * vendedor, tercero, etc. es.
     */
    private function describirFiltros(int $idEmpresa, array $f): array
    {
        $fecha = fn(string $d) => $d !== '' ? date('d-m-Y', strtotime($d)) : '';
        [$desde, $hasta] = [$fecha($f['fecha_desde']), $fecha($f['fecha_hasta'])];
        $info = [
            'Periodo' => match (true) {
                $desde !== '' && $hasta !== '' => "Del $desde al $hasta",
                $desde !== ''                  => "Desde el $desde",
                $hasta !== ''                  => "Hasta el $hasta",
                default                        => 'Todas las fechas',
            },
            'Mostrar' => match ($f['tipo_flujo']) {
                'INGRESO' => 'Solo ingresos', 'EGRESO' => 'Solo egresos', default => 'Ingresos y egresos',
            },
        ];
        if ($f['id_vendedor'] > 0) {
            $vendedor = (new VendedorRepository())->getDetalleCompleto($f['id_vendedor'], $idEmpresa);
            $info['Vendedor'] = ($vendedor['nombre'] ?? '#' . $f['id_vendedor']) . ' (solo cobros de sus facturas y recibos)';
        }
        if ($f['tercero_id'] > 0 && $f['tercero_tipo'] !== '') {
            $info[ucfirst(strtolower($f['tercero_tipo']))] = $this->repository->getNombreTercero($idEmpresa, $f['tercero_tipo'], $f['tercero_id'])
                ?? '#' . $f['tercero_id'];
        }
        if ($f['id_forma'] > 0) {
            $info['Forma de cobro/pago'] = self::nombreEnCatalogo($this->repository->getFormasPago($idEmpresa), $f['id_forma']);
        }
        if ($f['operacion_bancaria'] !== '') {
            $info['Operación bancaria'] = self::OPERACIONES[$f['operacion_bancaria']] ?? $f['operacion_bancaria'];
        }
        if ($f['id_concepto'] > 0) {
            $info['Concepto'] = self::nombreEnCatalogo($this->repository->getConceptos($idEmpresa), $f['id_concepto']);
        }
        if ($f['id_proyecto'] > 0) {
            $info['Proyecto'] = self::nombreEnCatalogo($this->repository->getProyectos($idEmpresa), $f['id_proyecto']);
        }
        $info['Estado'] = $f['estado'] === 'ANULADO' ? 'Anulados' : 'Vigentes';
        if ($f['movimientos'] !== 'TODOS') {
            $info['Movimientos'] = $f['movimientos'] === 'MONETARIOS'
                ? 'Solo monetarios (sin anticipos ni formas tipo Otros)'
                : 'Solo no monetarios (anticipos y formas tipo Otros)';
        }
        if ($f['tipo_documento'] !== '') {
            $info['Tipo de documento'] = $f['tipo_documento'];
        }
        if ($f['monto_min'] !== '' || $f['monto_max'] !== '') {
            $info['Monto del comprobante'] = trim(
                ($f['monto_min'] !== '' ? 'desde $' . number_format((float) $f['monto_min'], 2) : '')
                . ($f['monto_max'] !== '' ? ' hasta $' . number_format((float) $f['monto_max'], 2) : '')
            );
        }
        if ($f['buscar'] !== '') {
            $info['Búsqueda'] = $f['buscar'];
        }
        return $info;
    }

    private static function nombreEnCatalogo(array $catalogo, int $id): string
    {
        foreach ($catalogo as $item) {
            if ((int) $item['id'] === $id) {
                return (string) $item['nombre'];
            }
        }
        return '#' . $id;
    }

    /** Fecha u hora de la BD como fecha de Excel, para poder ordenar y filtrar por ella. */
    private static function xlFecha(?string $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $excel = \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTime($valor));
        return $excel === false ? null : (float) $excel;
    }

    private static function num(mixed $valor): ?float
    {
        return ($valor === null || $valor === '') ? null : (float) $valor;
    }

    /**
     * Hoja de la vista de resumen que está en pantalla (por tercero, forma, día, mes,
     * anticipos o movimientos de anticipo de un tercero), sin las columnas que la empresa
     * ocultó en el Excel de esa vista.
     */
    private function hojaVista(int $idEmpresa, array $f, string $vista): array
    {
        $fl  = static fn ($r): string => ($r['tipo_flujo'] ?? '') === 'INGRESO' ? 'Ingreso' : 'Egreso';
        $din = static fn (string $campo): \Closure => static fn ($r) => (float) ($r[$campo] ?? 0);
        $ent = static fn (string $campo): \Closure => static fn ($r) => (int) ($r[$campo] ?? 0);
        if ($vista === 'TIEMPO') {
            return $this->hojaTiempo($idEmpresa, $f);
        }
        $oc  = $this->ocultas($vista, 'excel');
        switch ($vista) {
            case 'TERCERO':
                return self::hojaExcel([
                    ['flujo',          'Flujo',                    null,            $fl],
                    ['tipo',           'Tipo',                     null,            static fn ($r) => ucfirst(strtolower((string) ($r['tercero_tipo'] ?? '')))],
                    ['tercero',        'Tercero',                  null,            static fn ($r) => $r['tercero_nombre']],
                    ['identificacion', 'Identificación',           null,            static fn ($r) => $r['tercero_ident']],
                    ['comprobantes',   'Comprobantes',             null,            $ent('comprobantes')],
                    ['documentos',     'Documentos',               null,            $ent('documentos')],
                    ['total',          'Total',                    self::XL_DINERO, $din('total')],
                    ['no_monetario',   'No monetario',             self::XL_DINERO, $din('no_monetario')],
                    ['dinero',         'Entrada/salida de dinero', self::XL_DINERO, $din('caja')],
                ], $this->repository->getReporteAgrupadoTercero($idEmpresa, $f), $oc);
            case 'FORMA':
                return self::hojaExcel([
                    ['flujo',        'Flujo',                    null,            $fl],
                    ['forma',        'Forma',                    null,            static fn ($r) => $r['forma_nombre']],
                    ['tipo',         'Tipo',                     null,            static fn ($r) => $r['forma_tipo']],
                    ['comprobantes', 'Comprobantes',             null,            $ent('comprobantes')],
                    ['pagos',        'Pagos',                    null,            $ent('pagos_n')],
                    ['total',        'Total',                    self::XL_DINERO, $din('total')],
                    ['dinero',       'Entrada/salida de dinero', null,            static fn ($r) => empty($r['es_no_monetario']) ? 'Sí' : 'No (anticipo u otros)'],
                ], $this->repository->getReporteAgrupadoForma($idEmpresa, $f), $oc);
            case 'FECHA':
            case 'MES':
                $esMes = $vista === 'MES';
                $rows  = $esMes ? $this->repository->getReporteAgrupadoMes($idEmpresa, $f)
                                : $this->repository->getReporteAgrupadoFecha($idEmpresa, $f);
                return self::hojaExcel([
                    ['periodo',          $esMes ? 'Mes' : 'Fecha', null,           static fn ($r) => self::etiquetaPeriodo((string) $r['periodo'], $vista)],
                    ['ingresos',         'Ingresos',          self::XL_DINERO, $din('ingresos')],
                    ['ing_no_monetario', 'Ing. no monetario', self::XL_DINERO, $din('ingresos_no_monetario')],
                    ['n_ing',            'N° Ing.',           null,            $ent('n_ing')],
                    ['egresos',          'Egresos',           self::XL_DINERO, $din('egresos')],
                    ['egr_no_monetario', 'Egr. no monetario', self::XL_DINERO, $din('egresos_no_monetario')],
                    ['n_egr',            'N° Egr.',           null,            $ent('n_egr')],
                    ['neto',             'Neto (dinero)',     self::XL_DINERO, $din('neto')],
                ], $rows, $oc);
            case 'ANTICIPOS_MOV':
                // Primero la fila del saldo anterior; luego cada movimiento con su saldo.
                $mov  = $this->repository->getAnticiposMovimientos($idEmpresa, $f);
                $rows = array_merge([['fecha' => null, 'origen' => 'SALDO_ANTERIOR', 'tipo_flujo' => '', 'numero' => '', 'forma' => '',
                    'detalle' => 'Saldos iniciales y movimientos antes del periodo', 'recibido' => null, 'aplicado' => null,
                    'saldo' => $mov['saldo_anterior']]], $mov['movimientos']);
                return self::hojaExcel([
                    ['fecha',      'Fecha',              null,            static fn ($r) => !empty($r['fecha']) ? date('d-m-Y', strtotime((string) $r['fecha'])) : ''],
                    ['movimiento', 'Movimiento',         null,            static fn ($r) => $r['origen'] === 'SALDO_ANTERIOR' ? 'Saldo anterior' : self::nombreMovAnticipo($r)],
                    ['numero',     'N° Comprobante',     null,            static fn ($r) => $r['numero']],
                    ['forma',      'Forma / concepto',   null,            static fn ($r) => $r['forma']],
                    ['detalle',    'Detalle',            null,            static fn ($r) => $r['detalle']],
                    ['recibido',   'Recibido/entregado', self::XL_DINERO, static fn ($r) => in_array($r['origen'], ['APLICADO', 'SALDO_ANTERIOR'], true) ? null : (float) $r['recibido']],
                    ['aplicado',   'Aplicado',           self::XL_DINERO, static fn ($r) => $r['origen'] === 'APLICADO' ? (float) $r['aplicado'] : null],
                    ['saldo',      'Saldo',              self::XL_DINERO, $din('saldo')],
                ], $rows, $oc);
            default: // ANTICIPOS
                return self::hojaExcel([
                    ['flujo',          'Flujo',              null,            $fl],
                    ['tercero',        'Tercero',            null,            static fn ($r) => $r['tercero_nombre']],
                    ['identificacion', 'Identificación',     null,            static fn ($r) => $r['tercero_ident']],
                    ['saldo_anterior', 'Saldo anterior',     self::XL_DINERO, $din('saldo_anterior')],
                    ['recibido',       'Recibido/entregado', self::XL_DINERO, $din('recibido')],
                    ['aplicado',       'Aplicado',           self::XL_DINERO, $din('aplicado')],
                    ['saldo_final',    'Saldo final',        self::XL_DINERO, $din('saldo_final')],
                ], $this->repository->getAnticiposResumen($idEmpresa, $f), $oc);
        }
    }

    /** "Recibido" / "Entregado" / "Aplicado" de un movimiento de anticipo. */
    private static function nombreMovAnticipo(array $m): string
    {
        return $m['origen'] === 'APLICADO' ? 'Aplicado' : ($m['tipo_flujo'] === 'INGRESO' ? 'Recibido' : 'Entregado');
    }

    /**
     * PDF con el formato de los demás reportes (App\Helpers\ReportePdf): encabezado con el
     * logo, caja de filtros, indicadores, listado con anchos por columna y fila de totales.
     * Las columnas cuyo valor queda fijado por un filtro no se repiten en cada fila (el
     * asesor al filtrar por vendedor, el tercero al elegir uno, etc.): ese dato ya va en el
     * encabezado y en la caja de filtros. Con ingresos y egresos juntos, los montos van en
     * dos columnas (Ingreso / Egreso) para que el total de cada una se pueda sumar.
     */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();

        try {
            $modo = in_array($f['ver_por'], [...self::VISTAS_RESUMEN, 'COMPROBANTE'], true) ? $f['ver_por'] : 'DETALLE';
            if ($modo === 'TIEMPO') {
                $this->pdfTiempo($idEmpresa, $f);
                exit;
            }
            if ($modo === 'ANTICIPOS' && $this->anticiposDeUnTercero($f)) {
                // Movimientos de un tercero: primero la fila del saldo anterior.
                $modo  = 'ANTICIPOS_MOV';
                $mov   = $this->repository->getAnticiposMovimientos($idEmpresa, $f);
                $filas = array_merge([['fecha' => null, 'origen' => 'SALDO_ANTERIOR', 'tipo_flujo' => '', 'numero' => '', 'forma' => '',
                    'detalle' => 'Saldos iniciales y movimientos antes del periodo', 'recibido' => 0, 'aplicado' => 0,
                    'saldo' => $mov['saldo_anterior']]], $mov['movimientos']);
            } else {
                $filas = match ($modo) {
                    'TERCERO'   => $this->repository->getReporteAgrupadoTercero($idEmpresa, $f),
                    'FORMA'     => $this->repository->getReporteAgrupadoForma($idEmpresa, $f),
                    'FECHA'     => $this->repository->getReporteAgrupadoFecha($idEmpresa, $f),
                    'MES'       => $this->repository->getReporteAgrupadoMes($idEmpresa, $f),
                    'ANTICIPOS' => $this->repository->getAnticiposResumen($idEmpresa, $f),
                    'COMPROBANTE' => $this->repository->getReporteAgrupadoComprobante($idEmpresa, $f),
                    default     => $this->repository->getReporteDetallado($idEmpresa, $f, 0),
                };
            }
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $indicadores = str_starts_with($modo, 'ANTICIPOS')
                ? $this->indicadoresAnticiposPdf($modo, $filas, $mov ?? null)
                : $this->indicadoresPdf($this->repository->getEstadisticas($idEmpresa, $f), $f['tipo_flujo']);

            // A4 vertical salvo que la empresa elija horizontal («Personalizar»); las vistas de
            // muchas columnas, con letra más pequeña. Sin las columnas que la empresa ocultó en
            // el PDF: su ancho pasa a las columnas descriptivas (`flex`).
            $vista      = $this->vistaPersonalizacion($f);
            $horizontal = (bool) $this->personalizacion($vista)['horizontal'];
            $pt         = in_array($modo, ['DETALLE', 'COMPROBANTE', 'ANTICIPOS_MOV'], true) ? 6.5 : 8.0;
            $ocultasPdf = $this->ocultas($vista, 'pdf');
            $cols       = \App\Helpers\ReportePdf::completarAnchos(array_values(array_filter(
                $this->columnasPdf($modo, $f, $horizontal, $pt),
                static fn (array $c): bool => !isset($ocultasPdf[$c['k']])
            )));

            [$titulo, $subtitulo] = $this->tituloPdf($idEmpresa, $modo, $f);
            $sustantivo = match ($modo) {
                'TERCERO' => ['tercero', 'terceros'], 'FORMA' => ['forma de cobro/pago', 'formas de cobro/pago'],
                'FECHA'   => ['día', 'días'], 'MES' => ['mes', 'meses'],
                'ANTICIPOS' => ['cliente/proveedor', 'clientes/proveedores'], 'ANTICIPOS_MOV' => ['fila', 'filas'],
                'COMPROBANTE' => ['comprobante', 'comprobantes'],
                default => ['línea', 'líneas'],
            };
            $n = count($filas);
            $etiquetaTotal = "TOTALES ({$n} " . ($n === 1 ? $sustantivo[0] : $sustantivo[1]) . ')';

            $cabecera = \App\Helpers\ReportePdf::encabezado($idEmpresa, (string) ($empresa['nombre'] ?? ''), $titulo, $subtitulo)
                . \App\Helpers\ReportePdf::filtros($this->describirFiltros($idEmpresa, $f))
                . \App\Helpers\ReportePdf::indicadores($indicadores);

            $autoload = \MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) require_once $autoload;
            $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
            // Por bloques: con un solo writeHTML el tiempo crece al cuadrado de las filas.
            \App\Helpers\ReportePdf::escribir($pdf, $pt, $cabecera, $cols, $filas, $etiquetaTotal);
            $pdf->output('ReporteIngresosEgresos_' . date('Ymd_His') . '.pdf', 'D');
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    /**
     * Título del PDF según lo que se muestra ("Reporte de Ingresos", "… de Egresos" o
     * "… de Ingresos y Egresos") y la vista; el subtítulo nombra al vendedor o al tercero
     * cuando el reporte es de uno solo.
     */
    private function tituloPdf(int $idEmpresa, string $modo, array $f): array
    {
        $titulo = match ($f['tipo_flujo']) {
            'INGRESO' => 'Reporte de Ingresos', 'EGRESO' => 'Reporte de Egresos', default => 'Reporte de Ingresos y Egresos',
        };
        $titulo .= match ($modo) {
            'COMPROBANTE' => ' · Documentos agrupados',
            'TERCERO' => ' · Por tercero', 'FORMA' => ' · Por forma de cobro/pago',
            'FECHA'   => ' · Por día', 'MES' => ' · Por mes',
            'ANTICIPOS', 'ANTICIPOS_MOV' => ' · Anticipos',
            'TIEMPO'  => match ($f['tipo_flujo']) { 'INGRESO' => ' · Tiempo de cobro', 'EGRESO' => ' · Tiempo de pago', default => ' · Tiempo de cobro/pago' },
            default => '',
        };
        $sub = [];
        if ($f['id_vendedor'] > 0) {
            $v = (new VendedorRepository())->getDetalleCompleto($f['id_vendedor'], $idEmpresa);
            $sub[] = 'Vendedor: ' . ($v['nombre'] ?? '#' . $f['id_vendedor']);
        }
        if ($f['tercero_id'] > 0 && $f['tercero_tipo'] !== '') {
            $sub[] = ucfirst(strtolower($f['tercero_tipo'])) . ': '
                   . ($this->repository->getNombreTercero($idEmpresa, $f['tercero_tipo'], $f['tercero_id']) ?? '#' . $f['tercero_id']);
        }
        return [$titulo, implode(' · ', $sub)];
    }

    /**
     * Banda de indicadores: solo los del flujo que se muestra. Ingresos/egresos son lo
     * cobrado/pagado completo; aparte, lo no monetario (anticipo y otros) y la
     * entrada/salida de dinero, que es con lo que se calcula el neto.
     */
    private function indicadoresPdf(array $stats, string $flujo): array
    {
        $d    = static fn ($v): string => ((float) $v < 0 ? '-$' : '$') . number_format(abs((float) $v), 2);
        $nIng = $stats['n_ingresos'];
        $nEgr = $stats['n_egresos'];
        $ing  = ['INGRESOS (' . $nIng . ' comprob.)', $d($stats['total_ingresos']), false, '#146c43'];
        $egr  = ['EGRESOS (' . $nEgr . ' comprob.)',  $d($stats['total_egresos']),  false, '#b02a37'];
        return match ($flujo) {
            'INGRESO' => [['COMPROBANTES', (string) $nIng], $ing, ['NO MONETARIO', $d($stats['no_monetario_ingresos'])],
                          ['ENTRADA DE DINERO', $d($stats['caja_ingresos']), true]],
            'EGRESO'  => [['COMPROBANTES', (string) $nEgr], $egr, ['NO MONETARIO', $d($stats['no_monetario_egresos'])],
                          ['SALIDA DE DINERO', $d($stats['caja_egresos']), true]],
            default   => [$ing, $egr, ['ENTRADA DE DINERO', $d($stats['caja_ingresos'])], ['SALIDA DE DINERO', $d($stats['caja_egresos'])],
                          ['NETO (DINERO)', $d($stats['neto']), true]],
        };
    }

    /** Indicadores de la vista Anticipos: saldo anterior, recibido, aplicado y saldo final. */
    private function indicadoresAnticiposPdf(string $modo, array $filas, ?array $mov): array
    {
        $d = static fn ($v): string => ((float) $v < 0 ? '-$' : '$') . number_format(abs((float) $v), 2);
        $suma = static fn (string $campo): float => array_sum(array_map(static fn ($r) => (float) ($r[$campo] ?? 0), $filas));
        $anterior = $modo === 'ANTICIPOS_MOV' ? (float) $mov['saldo_anterior'] : $suma('saldo_anterior');
        $final    = $modo === 'ANTICIPOS_MOV' ? (float) $mov['saldo_final']    : $suma('saldo_final');
        return [['SALDO ANTERIOR', $d($anterior)], ['RECIBIDO / ENTREGADO', $d($suma('recibido')), false, '#146c43'],
                ['APLICADO', $d($suma('aplicado')), false, '#997404'], ['SALDO FINAL', $d($final), true]];
    }

    /**
     * Columnas del PDF por vista (ver App\Helpers\ReportePdf). `w` es el ancho base en %;
     * las columnas `flex` (las descriptivas) se quedan con lo que liberan las que se ocultan.
     */
    private function columnasPdf(string $modo, array $f, bool $horizontal, float $pt): array
    {
        $txt   = static fn (string $campo, float $w) => static fn (array $r): string
            => \App\Helpers\ReportePdf::texto((string) ($r[$campo] ?? ''), \App\Helpers\ReportePdf::anchoPt($w, $horizontal), $pt);
        $num   = static fn ($v): string => number_format((float) $v, 2);
        $ent   = static fn ($v): string => number_format((float) $v, 0);
        $sumar = static fn (callable $valor): callable => static fn (array $rows): float => array_sum(array_map($valor, $rows));
        $ambos = !in_array($f['tipo_flujo'], ['INGRESO', 'EGRESO'], true);

        // Monto de la fila en la columna de su flujo (con ambos flujos) o en una sola columna.
        // El monto va completo; lo pagado con formas no monetarias se anota debajo (detalle)
        // o se marca en la forma, y va aparte en las columnas "no monet." y "dinero".
        $celda = static function (array $r, string $campo, bool $negrita) use ($num): string {
            $v    = $num($r[$campo] ?? 0);
            $ant  = (float) ($r['monto_anticipo'] ?? 0);
            $otro = (float) ($r['monto_otros'] ?? 0);
            return ($negrita ? "<b>$v</b>" : $v)
                . (!empty($r['es_no_monetario']) ? '<br><i>no monetario</i>' : '')
                . ($ant > 0.004 ? '<br><i>ant. ' . $num($ant) . '</i>' : '')
                . ($otro > 0.004 ? '<br><i>otros ' . $num($otro) . '</i>' : '');
        };
        $montos = static function (string $campo, float $w, string $sufijo = '', bool $negrita = true, string $k = '') use ($ambos, $f, $sumar, $celda): array {
            if (!$ambos) {
                return [['k' => $k !== '' ? $k : $campo, 'lbl' => ($f['tipo_flujo'] === 'INGRESO' ? 'Ingreso' : 'Egreso') . $sufijo, 'w' => $w * 2, 'cls' => 'text-end',
                         'tot' => $sumar(static fn ($r) => (float) ($r[$campo] ?? 0)),
                         'val' => static fn (array $r): string => $celda($r, $campo, $negrita)]];
            }
            $col = static fn (string $flujo, string $lbl) => ['k' => $k !== '' ? $k : $campo, 'lbl' => $lbl . $sufijo, 'w' => $w, 'cls' => 'text-end',
                'tot' => $sumar(static fn ($r) => ($r['tipo_flujo'] ?? '') === $flujo ? (float) ($r[$campo] ?? 0) : 0.0),
                'val' => static fn (array $r): string => ($r['tipo_flujo'] ?? '') === $flujo ? $celda($r, $campo, $negrita) : ''];
            return [$col('INGRESO', 'Ingreso'), $col('EGRESO', 'Egreso')];
        };
        $dinero = static fn (string $campo, string $lbl, float $w, bool $neg = false, string $k = ''): array => ['k' => $k !== '' ? $k : $campo, 'lbl' => $lbl, 'w' => $w, 'cls' => 'text-end',
            'tot' => $sumar(static fn ($r) => (float) ($r[$campo] ?? 0)),
            'val' => static fn (array $r): string => $neg ? '<b>' . $num($r[$campo] ?? 0) . '</b>' : $num($r[$campo] ?? 0)];

        if ($modo === 'ANTICIPOS') {
            return [
                ['k' => 'flujo', 'lbl' => 'Flujo', 'w' => 9, 'cls' => '',
                 'val' => static fn (array $r): string => ($r['tipo_flujo'] ?? '') === 'INGRESO' ? 'Cliente' : 'Proveedor'],
                ['k' => 'tercero', 'lbl' => 'Cliente / Proveedor', 'w' => 31, 'cls' => '', 'flex' => true, 'val' => $txt('tercero_nombre', 31)],
                ['k' => 'identificacion', 'lbl' => 'Identificación', 'w' => 12, 'cls' => '', 'val' => $txt('tercero_ident', 12)],
                $dinero('saldo_anterior', 'Saldo anterior', 12),
                $dinero('recibido', 'Recibido / entregado', 12),
                $dinero('aplicado', 'Aplicado', 12),
                $dinero('saldo_final', 'Saldo final', 12, true),
            ];
        }

        if ($modo === 'ANTICIPOS_MOV') {
            $saldo = $dinero('saldo', 'Saldo', 9, true);
            unset($saldo['tot']); // el saldo es corrido, no se suma
            return [
                ['k' => 'fecha', 'lbl' => 'Fecha', 'w' => 8, 'cls' => 'text-center',
                 'val' => static fn (array $r): string => !empty($r['fecha']) ? date('d-m-Y', strtotime((string) $r['fecha'])) : ''],
                ['k' => 'movimiento', 'lbl' => 'Movimiento', 'w' => 10, 'cls' => '',
                 'val' => static fn (array $r): string => $r['origen'] === 'SALDO_ANTERIOR' ? '<b>Saldo anterior</b>' : self::nombreMovAnticipo($r)],
                ['k' => 'numero', 'lbl' => 'N° Comprobante', 'w' => 12, 'cls' => '', 'val' => $txt('numero', 12)],
                ['k' => 'forma', 'lbl' => 'Forma / concepto', 'w' => 13, 'cls' => '', 'val' => $txt('forma', 13)],
                ['k' => 'detalle', 'lbl' => 'Detalle', 'w' => 24, 'cls' => '', 'flex' => true, 'val' => $txt('detalle', 24)],
                $dinero('recibido', 'Recibido / entregado', 11),
                $dinero('aplicado', 'Aplicado', 11),
                $saldo,
            ];
        }

        if ($modo === 'TERCERO') {
            return array_merge([
                ['k' => 'tipo', 'lbl' => 'Tipo', 'w' => 8, 'cls' => '',
                 'val' => static fn (array $r): string => htmlspecialchars(ucfirst(strtolower((string) ($r['tercero_tipo'] ?? ''))))],
                ['k' => 'tercero', 'lbl' => 'Tercero', 'w' => 24, 'cls' => '', 'flex' => true, 'val' => $txt('tercero_nombre', 24)],
                ['k' => 'identificacion', 'lbl' => 'Identificación', 'w' => 11, 'cls' => '', 'val' => $txt('tercero_ident', 11)],
                ['k' => 'comprobantes', 'lbl' => 'Comprob.', 'w' => 7, 'cls' => 'text-center', 'fmt' => $ent,
                 'tot' => $sumar(static fn ($r) => (float) ($r['comprobantes'] ?? 0)),
                 'val' => static fn (array $r): string => (string) (int) ($r['comprobantes'] ?? 0)],
                ['k' => 'documentos', 'lbl' => 'Docs.', 'w' => 6, 'cls' => 'text-center', 'fmt' => $ent,
                 'tot' => $sumar(static fn ($r) => (float) ($r['documentos'] ?? 0)),
                 'val' => static fn (array $r): string => (string) (int) ($r['documentos'] ?? 0)],
            ], $montos('total', 7, '', false), $montos('no_monetario', 7, ' no monet.', false), $montos('caja', 7, ' dinero', true, 'dinero'));
        }

        if ($modo === 'FORMA') {
            // Un comprobante puede cobrarse con varias formas: la suma de "Comprobantes" lo
            // contaría varias veces, así que esa columna no totaliza (los pagos sí).
            return array_merge([
                ['k' => 'forma', 'lbl' => 'Forma de cobro/pago', 'w' => 38, 'cls' => '', 'flex' => true, 'val' => $txt('forma_nombre', 38)],
                ['k' => 'tipo', 'lbl' => 'Tipo', 'w' => 16, 'cls' => '', 'val' => $txt('forma_tipo', 16)],
                ['k' => 'comprobantes', 'lbl' => 'Comprobantes', 'w' => 12, 'cls' => 'text-center',
                 'val' => static fn (array $r): string => (string) (int) ($r['comprobantes'] ?? 0)],
                ['k' => 'pagos', 'lbl' => 'Pagos', 'w' => 10, 'cls' => 'text-center', 'fmt' => $ent,
                 'tot' => $sumar(static fn ($r) => (float) ($r['pagos_n'] ?? 0)),
                 'val' => static fn (array $r): string => (string) (int) ($r['pagos_n'] ?? 0)],
            ], $montos('total', 12));
        }

        if ($modo === 'FECHA' || $modo === 'MES') {
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $cols = [['k' => 'periodo', 'lbl' => $modo === 'MES' ? 'Mes' : 'Fecha', 'w' => 22, 'cls' => $modo === 'MES' ? '' : 'text-center', 'flex' => true,
                'val' => static function (array $r) use ($modo, $meses): string {
                    $p = (string) ($r['periodo'] ?? '');
                    if ($modo === 'MES') {
                        [$a, $m] = array_pad(explode('-', $p), 2, '');
                        return '<b>' . htmlspecialchars(($meses[$m] ?? $m) . ' ' . $a) . '</b>';
                    }
                    return '<b>' . ($p !== '' ? date('d-m-Y', strtotime($p)) : '—') . '</b>';
                }]];
            $flujo = static fn (string $campo, string $campoN, string $lbl, string $lblN, string $k) => [
                ['k' => $k === 'ing' ? 'ingresos' : 'egresos', 'lbl' => $lbl, 'w' => 14, 'cls' => 'text-end', 'tot' => $sumar(static fn ($r) => (float) ($r[$campo] ?? 0)),
                 'val' => static fn (array $r): string => $num($r[$campo] ?? 0)],
                ['k' => $k . '_no_monetario', 'lbl' => 'No monet.', 'w' => 11, 'cls' => 'text-end', 'tot' => $sumar(static fn ($r) => (float) ($r[$campo . '_no_monetario'] ?? 0)),
                 'val' => static fn (array $r): string => $num($r[$campo . '_no_monetario'] ?? 0)],
                ['k' => 'n_' . $k, 'lbl' => $lblN, 'w' => 8, 'cls' => 'text-center', 'fmt' => $ent, 'tot' => $sumar(static fn ($r) => (float) ($r[$campoN] ?? 0)),
                 'val' => static fn (array $r): string => (string) (int) ($r[$campoN] ?? 0)],
            ];
            if ($f['tipo_flujo'] !== 'EGRESO') {
                $cols = array_merge($cols, $flujo('ingresos', 'n_ing', 'Ingresos', 'N° Ing.', 'ing'));
            }
            if ($f['tipo_flujo'] !== 'INGRESO') {
                $cols = array_merge($cols, $flujo('egresos', 'n_egr', 'Egresos', 'N° Egr.', 'egr'));
            }
            // Columna de dinero: el neto con ambos flujos; la entrada o salida con uno solo.
            $cols[] = match ($f['tipo_flujo']) {
                'INGRESO' => $dinero('ingresos_caja', 'Entrada de dinero', 14, true, 'neto'),
                'EGRESO'  => $dinero('egresos_caja', 'Salida de dinero', 14, true, 'neto'),
                default   => $dinero('neto', 'Neto (dinero)', 14, true),
            };
            return $cols;
        }

        if ($modo === 'COMPROBANTE') {
            // A4 vertical: una fila por ingreso/egreso; sus documentos juntos en una celda.
            $cols = [
                ['k' => 'numero', 'lbl' => 'Número', 'w' => 12, 'cls' => '', 'val' => $txt('numero', 12)],
                ['k' => 'fecha', 'lbl' => 'Fecha', 'w' => 8, 'cls' => 'text-center',
                 'val' => static fn (array $r): string => !empty($r['fecha']) ? date('d-m-Y', strtotime((string) $r['fecha'])) : '—'],
            ];
            if ($f['tercero_id'] <= 0) {
                $cols[] = ['k' => 'tercero', 'lbl' => 'Cliente / Proveedor / Empleado', 'w' => 15, 'cls' => '', 'flex' => true, 'val' => $txt('tercero_nombre', 15)];
            }
            if ($f['id_vendedor'] <= 0) {
                $cols[] = ['k' => 'asesor', 'lbl' => 'Asesor', 'w' => 10, 'cls' => '', 'val' => $txt('asesor', 10)];
            }
            $cols[] = ['k' => 'documentos', 'lbl' => 'Documentos', 'w' => 14, 'cls' => '', 'flex' => true,
                       'val' => static fn (array $r): string => htmlspecialchars((string) ($r['documentos'] ?? ''))];
            if ($f['id_concepto'] <= 0) {
                $cols[] = ['k' => 'concepto', 'lbl' => 'Concepto', 'w' => 9, 'cls' => '', 'val' => $txt('concepto', 9)];
            }
            $cols[] = ['k' => 'formas', 'lbl' => 'Forma de cobro/pago', 'w' => 14, 'cls' => '', 'val' => $txt('formas', 14)];
            return array_merge($cols, $montos('valor', 8));
        }

        // DETALLE (A4 vertical): una fila por línea del comprobante. Se omiten las
        // columnas que un filtro deja con un único valor.
        $cols = [
            ['k' => 'numero', 'lbl' => 'Número', 'w' => 11, 'cls' => '', 'val' => $txt('numero', 11)],
            ['k' => 'fecha', 'lbl' => 'Fecha', 'w' => 8, 'cls' => 'text-center',
             'val' => static fn (array $r): string => !empty($r['fecha']) ? date('d-m-Y', strtotime((string) $r['fecha'])) : '—'],
        ];
        if ($f['tercero_id'] <= 0) {
            $cols[] = ['k' => 'tercero', 'lbl' => 'Cliente / Proveedor / Empleado', 'w' => 13, 'cls' => '', 'flex' => true, 'val' => $txt('tercero_nombre', 13)];
        }
        if ($f['id_vendedor'] <= 0) {
            $cols[] = ['k' => 'asesor', 'lbl' => 'Asesor', 'w' => 9, 'cls' => '', 'val' => $txt('vendedor', 9)];
        }
        if ($f['tipo_documento'] === '') {
            $cols[] = ['k' => 'tipo_documento', 'lbl' => 'Tipo doc.', 'w' => 6, 'cls' => 'text-center', 'val' => $txt('tipo_documento', 6)];
        }
        $cols[] = ['k' => 'numero_documento', 'lbl' => 'N° Documento', 'w' => 10, 'cls' => '', 'val' => $txt('numero_documento', 10)];
        $cols[] = ['k' => 'descripcion', 'lbl' => 'Descripción', 'w' => 10, 'cls' => '', 'flex' => true, 'val' => $txt('descripcion', 10)];
        if ($f['id_concepto'] <= 0) {
            $cols[] = ['k' => 'concepto', 'lbl' => 'Concepto', 'w' => 8, 'cls' => '', 'val' => $txt('concepto', 8)];
        }
        // Detalle: solo los nombres de las formas (el monto de cada una es del comprobante
        // entero, no de la línea).
        $cols[] = ['k' => 'formas', 'lbl' => 'Forma de cobro/pago', 'w' => 9, 'cls' => '', 'val' => $txt('formas_nombres', 9)];
        return array_merge($cols, $montos('monto', 7.5));
    }

    // ── Tiempo de cobro/pago (vista TIEMPO) ───────────────────────────────────
    // Por cada documento cobrado o pagado (factura, recibo, compra, liquidación, saldo
    // inicial): días desde su emisión hasta la fecha del ingreso/egreso y en qué tramo de
    // días cae ese valor. Los tramos son los del Comportamiento de pago del Reporte de
    // Cartera (PuntualidadPagoService::tramos()): 0–30, 31–60, 61–90 y más de 90, etc.

    /** Rótulos de las columnas por tramo en la petición actual (vacío fuera de TIEMPO). */
    private array $rotulosTramo = [];

    /** Límites de los tramos y sus rótulos («Cobrado 0–30 días»…; con ambos flujos, sin verbo). */
    private static function tramosTiempo(array $f): array
    {
        $limites = PuntualidadPagoService::tramos((string) ($f['tramos'] ?? ''));
        $verbo   = match ($f['tipo_flujo']) { 'INGRESO' => 'Cobrado ', 'EGRESO' => 'Pagado ', default => '' };
        return [
            'limites' => $limites,
            'rotulos' => array_map(static fn (string $r): string => $verbo . $r, PuntualidadPagoService::rotulosTramos($limites)),
        ];
    }

    /** Tramo al que cae un valor cobrado/pagado $dias después de la emisión (antes de emitir: el primero). */
    private static function indiceTramo(int $dias, array $limites): int
    {
        foreach ($limites as $i => $t) {
            if ($dias <= $t) {
                return $i;
            }
        }
        return count($limites);
    }

    /**
     * Agrupa las líneas por flujo (ingresos primero) con sus totales: valor, valor por tramo,
     * porcentaje de cada tramo y días promedio pesados por el valor (lo que se cobró pronto
     * pesa más que un centavo cobrado tarde).
     */
    private static function analizarTiempo(array $rows, array $limites): array
    {
        $nT = count($limites) + 1;
        $grupos = [];
        foreach ($rows as $r) {
            $fl = ($r['tipo_flujo'] ?? '') === 'INGRESO' ? 'INGRESO' : 'EGRESO';
            $r['dias']  = (int) ($r['dias'] ?? 0);
            $r['tramo'] = self::indiceTramo($r['dias'], $limites);
            $m = (float) ($r['monto'] ?? 0);
            $grupos[$fl] ??= ['flujo' => $fl, 'filas' => [], 'monto' => 0.0, 'tramos' => array_fill(0, $nT, 0.0), 'dias_monto' => 0.0];
            $grupos[$fl]['filas'][]               = $r;
            $grupos[$fl]['monto']                += $m;
            $grupos[$fl]['tramos'][$r['tramo']]  += $m;
            $grupos[$fl]['dias_monto']           += $m * $r['dias'];
        }
        foreach ($grupos as &$g) {
            $total = $g['monto'];
            $g['dias_promedio'] = abs($total) > 0.005 ? $g['dias_monto'] / $total : null;
            $g['pct'] = array_map(static fn (float $v): ?float => abs($total) > 0.005 ? $v * 100 / $total : null, $g['tramos']);
            $acum = 0.0;
            $g['pct_acum'] = array_map(static function (?float $p) use (&$acum): ?float {
                if ($p === null) return null;
                $acum += $p;
                return $acum;
            }, $g['pct']);
        }
        unset($g);
        return array_values(array_filter([$grupos['INGRESO'] ?? null, $grupos['EGRESO'] ?? null]));
    }

    /** "60.0%" (o «—» sin valor). */
    private static function pctTxt(?float $p): string
    {
        return $p === null ? '—' : number_format($p, 1) . '%';
    }

    /** Etiqueta de la fila de totales de un grupo. */
    private static function etiquetaTotalTiempo(array $g, bool $porFlujo): string
    {
        $n = count($g['filas']);
        return ($porFlujo ? ($g['flujo'] === 'INGRESO' ? 'TOTAL INGRESOS' : 'TOTAL EGRESOS') : 'TOTALES')
             . " ({$n} " . ($n === 1 ? 'documento' : 'documentos') . ')';
    }

    /** Tipo y número del documento cobrado o pagado. */
    private static function documentoTiempo(array $r): string
    {
        return trim(($r['tipo_documento'] ?? '') . ' ' . ($r['numero_documento'] ?? ''));
    }

    /** Fila de aviso al pie: cobros/pagos de documentos sin fecha de emisión conocida (no entran). */
    private static function avisoSinEmision(int $sinEmision, int $n): string
    {
        if ($sinEmision <= 0) {
            return '';
        }
        return '<tr><td colspan="' . $n . '" class="small text-muted bg-warning bg-opacity-10"><i class="bi bi-exclamation-triangle text-warning me-1"></i>'
             . $sinEmision . ($sinEmision === 1 ? ' línea cobra o paga un documento que no está registrado en el sistema' : ' líneas cobran o pagan documentos que no están registrados en el sistema')
             . ' (sin enlace a la factura, compra o saldo inicial, p. ej. migradas): sin su fecha de emisión no se incluyen aquí.</td></tr>';
    }

    private function renderTiempo(array $rows, array $f, array $oc, int $n): string
    {
        if (!$rows) {
            return self::filaVacia($n, 'bi-hourglass-split', 'Sin facturas, recibos, compras ni saldos iniciales cobrados o pagados con los filtros seleccionados.');
        }
        $tr     = self::tramosTiempo($f);
        $grupos = self::analizarTiempo($rows, $tr['limites']);
        $nT     = count($tr['rotulos']);
        $porFlujo = $f['tipo_flujo'] === 'AMBOS' || count($grupos) > 1;
        $dinero = static fn ($v): string => '$' . number_format((float) $v, 2);
        $fecha  = static fn ($v): string => !empty($v) ? date('d-m-Y', strtotime((string) $v)) : '—';
        // La etiqueta de los totales ocupa las columnas visibles antes de «Días».
        $span = count(array_diff(['flujo', 'numero', 'fecha', 'tercero', 'documento', 'emision', 'valor_documento'], array_keys($oc)));

        $h = '';
        foreach ($grupos as $g) {
            $signo = $g['flujo'] === 'INGRESO' ? 'text-success' : 'text-danger';
            foreach ($g['filas'] as $r) {
                $celdasTramo = '';
                for ($i = 0; $i < $nT; $i++) {
                    $celdasTramo .= '<td class="text-end">' . ($i === $r['tramo'] ? $dinero($r['monto']) : '') . '</td>';
                }
                $h .= self::trComprobante($r['tipo_flujo'], (int) $r['id_comprobante'], (string) ($r['numero'] ?? ''), (string) ($r['tercero_nombre'] ?? ''))
                    . self::unirCeldas([
                        'flujo'           => '<td>' . $this->badgeFlujo($r['tipo_flujo']) . '</td>',
                        'numero'          => '<td><code class="text-secondary">' . htmlspecialchars((string) ($r['numero'] ?? '')) . '</code></td>',
                        'fecha'           => '<td class="text-center">' . $fecha($r['fecha'] ?? null) . '</td>',
                        'tercero'         => self::tdRecortado($r['tercero_nombre'] ?? '—', 200),
                        'documento'       => '<td class="text-nowrap"><span class="badge bg-light text-dark border">' . htmlspecialchars((string) ($r['tipo_documento'] ?? '')) . '</span> '
                                           . htmlspecialchars((string) ($r['numero_documento'] ?? '')) . '</td>',
                        'emision'         => '<td class="text-center">' . $fecha($r['fecha_documento'] ?? null) . '</td>',
                        'valor_documento' => '<td class="text-end text-muted">' . (($r['monto_documento'] ?? null) !== null ? $dinero($r['monto_documento']) : '') . '</td>',
                        'dias'            => '<td class="text-center fw-bold">' . $r['dias'] . '</td>',
                        'monto'           => '<td class="text-end fw-bold ' . $signo . '">' . $dinero($r['monto']) . '</td>',
                        'tramos'          => $celdasTramo,
                    ], $oc)
                    . '</tr>';
            }
            // Una sola fila de totales por flujo, con el % de cada tramo debajo de su valor: así
            // flota completa al pie de la ventana (CMG_cabeceraFija; ver la vista).
            $pct = static fn (string $txt, string $title = ''): string => '<div class="small text-muted fw-normal"' . ($title !== '' ? ' title="' . $title . '"' : '') . '>' . $txt . '</div>';
            $totTramo = '';
            for ($i = 0; $i < $nT; $i++) {
                $totTramo .= '<td class="text-end">' . $dinero($g['tramos'][$i])
                    . $pct(self::pctTxt($g['pct'][$i]), 'Acumulado hasta este tramo: ' . self::pctTxt($g['pct_acum'][$i])) . '</td>';
            }
            $h .= '<tr class="table-light fw-bold rie-fila-total"><td colspan="' . $span . '" class="text-end">' . self::etiquetaTotalTiempo($g, $porFlujo)
                . $pct('% del valor en cada tramo') . '</td>'
                . self::unirCeldas([
                    'dias'   => '<td class="text-center" title="Días promedio pesados por el valor cobrado/pagado">'
                              . ($g['dias_promedio'] === null ? '—' : 'prom. ' . number_format($g['dias_promedio'], 0)) . '</td>',
                    'monto'  => '<td class="text-end ' . $signo . '">' . $dinero($g['monto']) . $pct('100%') . '</td>',
                    'tramos' => $totTramo,
                ], $oc)
                . '</tr>';
        }
        return $h;
    }

    /**
     * Hoja «Tiempo de cobro/pago» del Excel: una fila por documento y, por cada flujo, su fila
     * de totales y la de porcentajes por tramo. Sin las columnas que la empresa ocultó.
     */
    private function hojaTiempo(int $idEmpresa, array $f): array
    {
        $tr     = self::tramosTiempo($f);
        $grupos = self::analizarTiempo($this->repository->getTiempoCobro($idEmpresa, $f), $tr['limites']);
        $porFlujo = $f['tipo_flujo'] === 'AMBOS' || count($grupos) > 1;
        $defs = [
            ['flujo',           'Flujo',               null,            static fn ($r) => ($r['tipo_flujo'] ?? '') === 'INGRESO' ? 'Ingreso' : 'Egreso'],
            ['numero',          'N° Ingreso/Egreso',   null,            static fn ($r) => $r['numero']],
            ['fecha',           'Fecha cobro/pago',    self::XL_FECHA,  static fn ($r) => self::xlFecha($r['fecha'] ?? null)],
            ['tercero',         'Tercero',             null,            static fn ($r) => $r['tercero_nombre']],
            ['documento',       'Documento',           null,            static fn ($r) => self::documentoTiempo($r)],
            ['emision',         'Emisión',             self::XL_FECHA,  static fn ($r) => self::xlFecha($r['fecha_documento'] ?? null)],
            ['valor_documento', 'Valor del documento', self::XL_DINERO, static fn ($r) => self::num($r['monto_documento'] ?? null)],
            ['dias',            'Días',                null,            static fn ($r) => (int) $r['dias']],
            ['monto',           'Cobrado/pagado',      self::XL_DINERO, static fn ($r) => (float) $r['monto']],
        ];
        foreach ($tr['rotulos'] as $i => $rotulo) {
            $defs[] = ['tramos', $rotulo, self::XL_DINERO, static fn ($r) => $r['tramo'] === $i ? (float) $r['monto'] : null];
        }
        $oc   = $this->ocultas('TIEMPO', 'excel');
        $hoja = self::hojaExcel($defs, [], $oc);
        $nCol = count($hoja['headers']);
        $pos  = static fn (string $k): array => $hoja['pos'][$k] ?? [];
        $fila = static function (string $etiqueta, ?string $dias, ?string $monto, array $tramos) use ($nCol, $pos): array {
            $out = array_fill(0, $nCol, null);
            $out[0] = $etiqueta;
            foreach ($pos('dias') as $c)  { $out[$c - 1] = $dias; }
            foreach ($pos('monto') as $c) { $out[$c - 1] = $monto; }
            foreach ($pos('tramos') as $i => $c) { $out[$c - 1] = $tramos[$i] ?? null; }
            return $out;
        };
        foreach ($grupos as $k => $g) {
            if ($k > 0) {
                $hoja['data'][] = array_fill(0, $nCol, null);
            }
            array_push($hoja['data'], ...self::hojaExcel($defs, $g['filas'], $oc)['data']);
            $tot = $fila(self::etiquetaTotalTiempo($g, $porFlujo), null, null, $g['tramos']);
            foreach ($pos('dias') as $c)  { $tot[$c - 1] = $g['dias_promedio'] === null ? null : round($g['dias_promedio'], 1); }
            foreach ($pos('monto') as $c) { $tot[$c - 1] = round($g['monto'], 2); }
            $hoja['data'][] = $tot;
            $hoja['data'][] = $fila('% del valor en cada tramo (acumulado entre paréntesis)', null, '100%',
                array_map(static fn ($p, $a) => self::pctTxt($p) . ' (' . self::pctTxt($a) . ')', $g['pct'], $g['pct_acum']));
        }
        return $hoja;
    }

    /**
     * PDF de la vista Tiempo de cobro/pago: un listado por flujo (ingresos y egresos no se
     * suman entre sí), cada uno con su fila de totales y, debajo, el porcentaje por tramo.
     */
    private function pdfTiempo(int $idEmpresa, array $f): void
    {
        $tr     = self::tramosTiempo($f);
        $grupos = self::analizarTiempo($this->repository->getTiempoCobro($idEmpresa, $f), $tr['limites']);
        $porFlujo = $f['tipo_flujo'] === 'AMBOS' || count($grupos) > 1;
        $vista      = 'TIEMPO';
        $horizontal = (bool) $this->personalizacion($vista)['horizontal'];
        $pt         = 6.5;
        $ocultasPdf = $this->ocultas($vista, 'pdf');
        $empresa    = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
        $d = static fn ($v): string => '$' . number_format((float) $v, 2);

        $indicadores = [];
        foreach ($grupos as $g) {
            $nombre = $g['flujo'] === 'INGRESO' ? 'COBRADO' : 'PAGADO';
            $indicadores[] = [$nombre . ' (' . count($g['filas']) . ' docs.)', $d($g['monto']), false, $g['flujo'] === 'INGRESO' ? '#146c43' : '#b02a37'];
            $indicadores[] = ['DÍAS PROM. (' . strtolower($nombre) . ')', $g['dias_promedio'] === null ? '—' : number_format($g['dias_promedio'], 0)];
            $indicadores[] = ['HASTA ' . $tr['limites'][0] . ' DÍAS (' . strtolower($nombre) . ')', self::pctTxt($g['pct_acum'][0]), true];
        }
        if (!$indicadores) {
            $indicadores = [['DOCUMENTOS', '0']];
        }

        $cols = \App\Helpers\ReportePdf::completarAnchos(array_values(array_filter(
            $this->columnasPdfTiempo($f, $tr['rotulos'], $horizontal, $pt),
            static fn (array $c): bool => !isset($ocultasPdf[$c['k']])
        )));
        [$titulo, $subtitulo] = $this->tituloPdf($idEmpresa, 'TIEMPO', $f);
        $info = $this->describirFiltros($idEmpresa, $f) + ['Tramos' => implode(' · ', $tr['limites']) . ' días (desde la emisión del documento)'];
        $sinEmision = $this->repository->contarTiempoSinEmision($idEmpresa, $f);
        if ($sinEmision > 0) {
            $info['No incluidas'] = $sinEmision . ' línea(s) de documentos no registrados en el sistema (sin fecha de emisión)';
        }
        $cabecera = \App\Helpers\ReportePdf::encabezado($idEmpresa, (string) ($empresa['nombre'] ?? ''), $titulo, $subtitulo)
            . \App\Helpers\ReportePdf::filtros($info)
            . \App\Helpers\ReportePdf::indicadores($indicadores);

        $autoload = \MVC_ROOT . '/vendor/autoload.php';
        if (file_exists($autoload)) require_once $autoload;
        $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
        $inicio = \App\Helpers\ReportePdf::inicio($pt, $cabecera);
        $titulo = static fn (array $g): string => "<div style='font-weight:bold;font-size:8pt;margin:6px 0 2px 0;color:"
            . ($g['flujo'] === 'INGRESO' ? '#146c43' : '#b02a37') . ";'>" . ($g['flujo'] === 'INGRESO' ? 'Ingresos: tiempo de cobro' : 'Egresos: tiempo de pago') . '</div>';
        $pie = static function (array $g) use ($tr): string {
            $partes = [];
            foreach (array_values(PuntualidadPagoService::rotulosTramos($tr['limites'])) as $i => $rotulo) {
                $partes[] = htmlspecialchars($rotulo) . ': <b>' . self::pctTxt($g['pct'][$i]) . '</b>';
            }
            return "<div style='font-size:7pt;margin-top:3px;'>% del valor en cada tramo: " . implode(' · ', $partes)
                 . ' &nbsp;|&nbsp; Días promedio (pesados por el valor): <b>' . ($g['dias_promedio'] === null ? '—' : number_format($g['dias_promedio'], 0)) . '</b></div>';
        };
        if (!$grupos) {
            \App\Helpers\ReportePdf::escribirListado($pdf, $pt, $inicio, $cols, [], 'TOTALES',
                'Sin facturas, recibos, compras ni saldos iniciales cobrados o pagados con los filtros aplicados.');
        }
        foreach ($grupos as $k => $g) {
            $antes = ($k === 0 ? $inicio : '') . ($porFlujo ? $titulo($g) : '');
            \App\Helpers\ReportePdf::escribirListado($pdf, $pt, $antes !== '' ? $antes : ' ', $cols, $g['filas'],
                self::etiquetaTotalTiempo($g, $porFlujo), 'Sin resultados para los filtros aplicados.', $pie($g));
        }
        $pdf->output('ReporteIngresosEgresos_TiempoCobro_' . date('Ymd_His') . '.pdf', 'D');
    }

    /** Columnas del PDF de la vista Tiempo de cobro/pago (ver App\Helpers\ReportePdf). */
    private function columnasPdfTiempo(array $f, array $rotulos, bool $horizontal, float $pt): array
    {
        $txt   = static fn (string $campo, float $w) => static fn (array $r): string
            => \App\Helpers\ReportePdf::texto((string) ($r[$campo] ?? ''), \App\Helpers\ReportePdf::anchoPt($w, $horizontal), $pt);
        $num   = static fn ($v): string => number_format((float) $v, 2);
        $fecha = static fn (string $campo) => static fn (array $r): string => !empty($r[$campo]) ? date('d-m-Y', strtotime((string) $r[$campo])) : '—';
        $suma  = static fn (array $rows): float => array_sum(array_map(static fn ($r) => (float) ($r['monto'] ?? 0), $rows));

        // Sin columna Flujo: ingresos y egresos van en listados separados, cada uno con su título.
        $cols = [];
        $cols[] = ['k' => 'numero', 'lbl' => 'Número', 'w' => 10, 'cls' => '', 'val' => $txt('numero', 10)];
        $cols[] = ['k' => 'fecha', 'lbl' => 'Fecha cobro/pago', 'w' => 7, 'cls' => 'text-center', 'val' => $fecha('fecha')];
        if ($f['tercero_id'] <= 0) {
            $cols[] = ['k' => 'tercero', 'lbl' => 'Cliente / Proveedor', 'w' => 16, 'cls' => '', 'flex' => true, 'val' => $txt('tercero_nombre', 16)];
        }
        $cols[] = ['k' => 'documento', 'lbl' => 'Documento', 'w' => 13, 'cls' => '', 'flex' => true,
                   'val' => static fn (array $r): string => \App\Helpers\ReportePdf::texto(self::documentoTiempo($r), \App\Helpers\ReportePdf::anchoPt(13, $horizontal), $pt)];
        $cols[] = ['k' => 'emision', 'lbl' => 'Emisión', 'w' => 7, 'cls' => 'text-center', 'val' => $fecha('fecha_documento')];
        $cols[] = ['k' => 'valor_documento', 'lbl' => 'Valor doc.', 'w' => 7, 'cls' => 'text-end',
                   'val' => static fn (array $r): string => ($r['monto_documento'] ?? null) !== null ? $num($r['monto_documento']) : ''];
        $cols[] = ['k' => 'dias', 'lbl' => 'Días', 'w' => 5, 'cls' => 'text-center',
                   'fmt' => static fn (float $v): string => 'prom. ' . number_format($v, 0),
                   'tot' => static function (array $rows) use ($suma): float {
                       $total = $suma($rows);
                       return abs($total) > 0.005
                           ? array_sum(array_map(static fn ($r) => (float) ($r['monto'] ?? 0) * (int) ($r['dias'] ?? 0), $rows)) / $total
                           : 0.0;
                   },
                   'val' => static fn (array $r): string => '<b>' . (int) ($r['dias'] ?? 0) . '</b>'];
        $cols[] = ['k' => 'monto', 'lbl' => match ($f['tipo_flujo']) { 'INGRESO' => 'Cobrado', 'EGRESO' => 'Pagado', default => 'Cobrado/pagado' },
                   'w' => 8, 'cls' => 'text-end', 'tot' => $suma,
                   'val' => static fn (array $r): string => '<b>' . $num($r['monto'] ?? 0) . '</b>'];
        foreach ($rotulos as $i => $rotulo) {
            $cols[] = ['k' => 'tramos', 'lbl' => $rotulo, 'w' => 7, 'cls' => 'text-end',
                       'tot' => static fn (array $rows): float => array_sum(array_map(static fn ($r) => ($r['tramo'] ?? -1) === $i ? (float) ($r['monto'] ?? 0) : 0.0, $rows)),
                       'val' => static fn (array $r): string => ($r['tramo'] ?? -1) === $i ? $num($r['monto'] ?? 0) : ''];
        }
        return $cols;
    }
}
