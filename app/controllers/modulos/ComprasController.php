<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\modulos\ComprasService;
use App\repositories\modulos\ComprasRepository;
use App\models\Empresa;

class ComprasController extends BaseModuloController
{
    // Reasignar la compra a otro establecimiento del mismo RUC desde el modal
    // (endpoints verificarReasignacionEstAjax / reasignarEstablecimientoAjax).
    use \App\Traits\ReasignarEstablecimientoDocTrait;

    private ComprasService    $service;
    private ComprasRepository $repository;

    /**
     * Códigos del catálogo `comprobantes_autorizados` que se ofrecen en el
     * selector "Tipo de Comprobante" del modal de Compras. El catálogo completo
     * trae ~40 códigos (retenciones, guías, RECAP, notas TC, etc.) que no se
     * capturan a mano desde aquí; esta lista acota el modal a los documentos
     * que sí se registran manualmente. La factura (01) se incluye para poder
     * registrar a mano facturas que no llegan por XML del SRI (2026-10-01).
     *
     * Solo afecta a la vista de este módulo: no toca el catálogo ni a los demás
     * módulos que lo leen. Una compra ya registrada con un código fuera de esta
     * lista (p. ej. una factura 01 cargada desde el XML del SRI) conserva su
     * tipo: el JS agrega esa opción al vuelo al abrirla (ver
     * mcAsegurarOpcionComprobante en public/js/modulos/compras.js).
     */
    private const TIPOS_COMPROBANTE_MODAL = ['01', '02', '08', '11', '12', '15', '16', '19', '20', '21'];

    protected function getRutaModulo(): string
    {
        return 'modulos/compras';
    }

    protected function tipoReasignarEst(): string { return 'compras'; }

    protected function nombreDocReasignarEst(): string { return 'compra'; }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new ComprasRepository();
        $rules            = new \App\Rules\modulos\ComprasRules();
        $logService       = new \App\Services\LogSistemaService();
        $this->service    = new ComprasService($this->repository, $rules, $logService);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // APROBACIÓN DE COMPRAS (checkpoint 'aprobacion_compras')
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Badge del estado de la compra. Vive aquí porque lo pintan dos sitios (la
     * carga inicial de la vista y searchAjax) y tienen que coincidir.
     */
    public static function badgeEstado(?string $estado): string
    {
        $estado = $estado ?: 'registrado';

        [$clase, $etiqueta] = match ($estado) {
            ComprasService::ESTADO_PENDIENTE => ['bg-warning bg-opacity-10 text-warning border-warning', 'Pend. aprobación'],
            ComprasService::ESTADO_RECHAZADA => ['bg-danger bg-opacity-10 text-danger border-danger',    'Rechazada'],
            'registrado'                     => ['bg-success bg-opacity-10 text-success border-success', 'Registrado'],
            'anulado'                        => ['bg-danger bg-opacity-10 text-danger border-danger',    'Anulado'],
            'borrador'                       => ['bg-secondary bg-opacity-10 text-secondary border-secondary', 'Borrador'],
            default                          => ['bg-primary bg-opacity-10 text-primary border-primary', ucfirst($estado)],
        };

        return '<span class="badge ' . $clase . ' border border-opacity-25">' . htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /**
     * Corta cualquier acción que dependa de una compra ya autorizada (pagarla,
     * procesar su inventario). Mientras espera aprobación, la compra existe como
     * documento recibido pero no produce efectos.
     */
    private function bloquearSiPendienteAprobacion(int $idCompra, int $idEmpresa, ?array $compra = null): void
    {
        $compra = $compra ?? $this->repository->getPorId($idCompra, $idEmpresa);
        $estado = $compra['estado'] ?? '';

        if ($estado === ComprasService::ESTADO_PENDIENTE) {
            throw new \Exception('La compra está pendiente de aprobación. Debe ser aprobada antes de continuar.');
        }
        if ($estado === ComprasService::ESTADO_RECHAZADA) {
            throw new \Exception('La compra fue rechazada y no puede procesarse.');
        }
    }

    public function aprobarAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel     = (int) ($_SESSION['nivel'] ?? 1);
        $idCompra  = (int) ($_POST['id_compra'] ?? 0);

        try {
            $res = $this->service->aprobarCompra($idCompra, $idEmpresa, $idUsuario, false, $nivel);
            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Compra aprobada.',
                'aviso'   => $res['aviso_asiento'] ?? null,
                // Pago automático retenido por la aprobación: null si no aplica.
                'pago'    => $res['pago'] ?? null,
            ]);
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo aprobar la compra.']);
        }
    }

    public function rechazarAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $nivel     = (int) ($_SESSION['nivel'] ?? 1);
        $idCompra  = (int) ($_POST['id_compra'] ?? 0);
        $motivo    = trim((string) ($_POST['motivo'] ?? ''));

        try {
            $this->service->rechazarCompra($idCompra, $idEmpresa, $idUsuario, $motivo, false, $nivel);
            echo json_encode(['ok' => true, 'mensaje' => 'Compra rechazada.']);
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo rechazar la compra.']);
        }
    }

    /**
     * Actualiza SOLO el Sustento Tributario, incluso en compras migradas (que por
     * lo demás son de solo lectura): el modal las bloquea, pero deja este selector
     * habilitado y lo guarda por acá para poder completar/corregir la clasificación
     * ATS sin abrir el resto del documento histórico a edición.
     */
    /**
     * Guarda solo «Deducible» y el rubro de gasto personal (botón propio del modal cuando la
     * compra es de solo lectura: migrada o período cerrado). Ver
     * ComprasService::actualizarClasificacionGasto.
     */
    public function actualizarClasificacionGastoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $idCompra  = (int) ($_POST['id_compra'] ?? 0);

        if (!$idCompra) {
            echo json_encode(['ok' => false, 'error' => 'Compra no válida.']);
            return;
        }

        try {
            $res = $this->service->actualizarClasificacionGasto(
                $idCompra, $idEmpresa, $idUsuario,
                (string) ($_POST['deducible'] ?? ''),
                $_POST['rubro_gasto_personal'] ?? ''
            );
            echo json_encode(['ok' => true, 'deducible' => $res['deducible'], 'rubro' => $res['rubro'], 'mensaje' => 'Clasificación guardada.']);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la clasificación.']);
        }
    }

    public function actualizarSustentoTributarioAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa  = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario  = (int) ($_SESSION['id_usuario'] ?? 0);
        $idCompra   = (int) ($_POST['id_compra'] ?? 0);
        $idSustento = (int) ($_POST['id_sustento_tributario'] ?? 0);

        if (!$idCompra || !$idSustento) {
            echo json_encode(['ok' => false, 'error' => 'Seleccione un Sustento Tributario.']);
            return;
        }

        try {
            $this->service->actualizarSustentoTributario($idCompra, $idEmpresa, $idUsuario, $idSustento);
            echo json_encode(['ok' => true, 'mensaje' => 'Sustento Tributario actualizado.']);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo actualizar el Sustento Tributario.']);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INDEX
    // ─────────────────────────────────────────────────────────────────────────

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

        $result     = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $total      = $result['total'];
        $totalPages = (int) ceil($total / $perPage);

        $empresaModel = new Empresa();
        $empresaData  = $empresaModel->getPorId($idEmpresa);
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        $puntos = !empty($establecimientos) ? $empresaModel->getPuntosEmision((int)$establecimientos[0]['id']) : [];

        $nivel = (int) ($_SESSION['nivel'] ?? 1);

        // Series del PROVEEDOR realmente usadas en compras guardadas, para el
        // filtro "Serie" del buscador (no confundir con $puntos, que son los
        // puntos de emisión propios de esta empresa, no del proveedor).
        $seriesFiltro = $this->repository->getSeriesDistintas($idEmpresa);

        // Tipos de comprobante REALMENTE registrados en Compras, para el filtro
        // "Tipo comprobante" del buscador (no el catálogo completo ni la lista
        // acotada del selector de creación — ver getTiposComprobanteModal()).
        $tiposComprobanteUsados = $this->repository->getTiposComprobanteUsados($idEmpresa);

        // Usuarios que registraron compras, para el filtro "Usuario" del modal.
        $usuariosFiltro  = $this->repository->getUsuariosConCompras($idEmpresa);
        $sustentosFiltro = $this->repository->getSustentosUsados($idEmpresa);

        // Botón/aviso de reasignar establecimiento (null si el RUC tiene uno solo).
        $reasignarEst = $this->datosReasignarEst($idEmpresa, $perm);

        $this->viewWithLayout('layouts.main', 'modulos/compras/index', [
            'titulo'             => 'Compras',
            'perm'               => $perm,
            // Aprobación de compras (checkpoint 'aprobacion_compras')
            'esAprobador'        => $this->service->esAprobador((int) $_SESSION['id_usuario'], $idEmpresa, $nivel),
            'aprobadoresNombres' => $this->service->getAprobadoresNombres($idEmpresa),
            'pendientesAprob'    => $this->service->contarPendientesAprobacion($idEmpresa),
            'nivelUsuario'       => $nivel,
            'rows'               => $result['rows'],
            'total'              => $total,
            'page'               => $page,
            'totalPages'         => $totalPages,
            'perPage'            => $perPage,
            'from'               => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
            'to'                 => $total > 0 ? min($page * $perPage, $total) : 0,
            'buscar'             => $buscar,
            'ordenCol'           => $ordenCol,
            'ordenDir'           => $ordenDir,
            'ordenJson'          => \App\Helpers\OrdenListado::aJson($orden),
            'ordenParam'         => \App\Helpers\OrdenListado::aCadena($orden),
            'vistaConfig'        => $prefsVista,
            'base'               => BASE_URL,
            'rutaModulo'         => $this->getRutaModulo(),
            'empresa'            => $empresaData,
            'formasPago'         => $this->repository->getFormasPago(),
            'tarifasIva'         => $this->repository->getTarifasIva(),
            'sustentos'          => $this->repository->getSustentosTributarios(),
            'puntos'             => $puntos,
            'seriesFiltro'       => $seriesFiltro,
            'tiposComprobanteUsados' => $tiposComprobanteUsados,
            'usuariosFiltro'     => $usuariosFiltro,
            'sustentosFiltro'    => $sustentosFiltro,
            'reasignarEst'       => $reasignarEst,
            'establecimientos'   => $establecimientos,
            'sucursal_principal' => !empty($establecimientos) ? $establecimientos[0] : null,
            'tiposComprobante'   => $this->getTiposComprobanteModal(),
            // Catálogo completo: solo para poder reconstruir la etiqueta de una
            // compra ya registrada cuyo tipo no esté en la lista acotada.
            'tiposComprobanteTodos' => (new \App\models\ComprobanteAutorizado())->getAll(),
            // Tabla de países del SRI para el bloque <pagoExterior> del ATS.
            'paisesSri'          => \App\Helpers\CatalogoPaisesSri::ordenados(),
            'unidadesMedida'     => (new \App\repositories\modulos\UnidadesMedidaRepository())->getActive($idEmpresa),
            'bodegas'            => (new \App\repositories\modulos\BodegaRepository())->getBodegasPermitidas((int)$_SESSION['id_usuario'], $idEmpresa, (int)$_SESSION['nivel']),
            'fullWidth'          => true,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SEARCH AJAX
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de las compras
     * (productos, formas de pago SRI, información adicional y reembolsos de terceros).
     * Devuelve cada coincidencia y la compra a la que pertenece.
     */
    public function buscarDetallesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION.
        $this->liberarSesion();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q         = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            echo json_encode(['rows' => []]);
            return;
        }

        $perm = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int)$_SESSION['id_usuario'] : null;

        $origenes = [
            'PRODUCTO'  => 'Producto',
            'PAGO'      => 'Forma de pago',
            'ADICIONAL' => 'Info. adicional',
            'REEMBOLSO' => 'Reembolso',
        ];
        $rows = [];
        foreach ($this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, 50) as $r) {
            $rows[] = [
                'origen'      => $origenes[$r['origen']] ?? $r['origen'],
                'tipo'        => $r['tipo'] ?? '',
                'descripcion' => $r['descripcion'] ?? '',
                'cantidad'    => $r['cantidad'] !== null ? rtrim(rtrim(number_format((float) $r['cantidad'], 4, '.', ''), '0'), '.') : '',
                'monto'       => $r['monto'] !== null ? number_format((float) $r['monto'], 2) : '',
                // Datos de la compra: el modal de la vista (abrirModalCompra) los lee
                // del data-row de la fila, así que se devuelven con los mismos nombres.
                'id'                   => (int) $r['id'],
                'establecimiento_prov' => $r['establecimiento_prov'] ?? '',
                'punto_emision_prov'   => $r['punto_emision_prov'] ?? '',
                'secuencial_prov'      => $r['secuencial_prov'] ?? '',
                'proveedor_nombre'     => $r['proveedor'] ?? '',
                'numero'      => ($r['establecimiento_prov'] ?? '') . '-' . ($r['punto_emision_prov'] ?? '') . '-' . ($r['secuencial_prov'] ?? ''),
                'fecha'       => !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                'estado'      => strip_tags(self::badgeEstado($r['estado'] ?? null)),
            ];
        }
        echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: nada de aquí en adelante escribe $_SESSION, y
        // mientras está tomado las demás peticiones del mismo usuario (la búsqueda
        // siguiente al seguir tecleando, el sondeo del navbar) esperan en fila.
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

        $result     = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
        $rows       = $result['rows'];
        $total      = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
        $from       = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to         = $total > 0 ? min($page * $perPage, $total) : 0;

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="12" class="text-center py-5 text-muted"><i class="bi bi-cart fs-3 d-block mb-2"></i>No se encontraron compras.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $rowData     = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                $numero      = htmlspecialchars(($r['establecimiento_prov'] ?? '') . '-' . ($r['punto_emision_prov'] ?? '') . '-' . ($r['secuencial_prov'] ?? ''));
                $fechaEmision = !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '—';
                
                $importeTotal = (float)($r['importe_total'] ?? 0);
                $pagado       = (float)($r['total_pagado'] ?? 0);
                $nc           = (float)($r['total_nc'] ?? 0);
                $retencion    = (float)($r['total_retencion'] ?? 0);
                // Los valores de terceros (bomberos, tasa de basura de las planillas de
                // servicios básicos) no están en importe_total —que es el importe declarado
                // al SRI y el que muestra la columna Total— pero sí se pagan: sin sumarlos
                // aquí, una planilla pagada por completo quedaría con saldo negativo.
                $terceros     = (float)($r['total_terceros'] ?? 0);
                $saldo        = max(0, $importeTotal + $terceros - $pagado - $nc - $retencion);

                if ((string)($r['tipo_comprobante'] ?? '') === '04') {
                    // Las notas de crédito de compra son un crédito a favor: no se pagan → Pagada.
                    $estadoPagoBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Pagada</span>';
                } elseif (round($saldo, 2) <= 0) {
                    $estadoPagoBadge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Pagada</span>';
                } elseif (($pagado + $nc + $retencion) > 0) {
                    $estadoPagoBadge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Abonada</span>';
                } else {
                    $estadoPagoBadge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Pendiente</span>';
                }

                $estadoBadge = self::badgeEstado($r['estado'] ?? null);

                // Celda de Saldo: N/A para notas de crédito; color según pendiente.
                if (($r['tipo_comprobante'] ?? '') === '04') {
                    $saldoCell = '<span class="text-muted" title="Las notas de crédito no tienen saldo por pagar">N/A</span>';
                } else {
                    $saldoCls  = round($saldo, 2) > 0 ? 'text-danger' : 'text-success';
                    $saldoCell = '<span class="' . $saldoCls . '">$' . number_format($saldo, 2) . '</span>';
                }

                echo '<tr class="compra-row" role="button" tabindex="0" data-row=\'' . $rowData . '\' onclick="abrirModalCompra(this)">
                        <td class="ps-3" data-col="secuencial_prov"><code class="text-secondary">' . $numero . '</code></td>
                        <td data-col="fecha_emision">' . $fechaEmision . '</td>
                        <td class="fw-medium text-truncate" style="max-width:220px" data-col="proveedor_nombre">' . htmlspecialchars($r['proveedor_nombre'] ?? '—') . '</td>
                        <td data-col="proveedor_ruc"><small class="text-muted">' . htmlspecialchars($r['proveedor_ruc'] ?? '—') . '</small></td>
                        <td data-col="tipo_comprobante"><small>' . htmlspecialchars($r['tipo_comprobante_nombre'] ?? $r['tipo_comprobante'] ?? '—') . '</small></td>
                        <td data-col="sustento_nombre" class="text-truncate" style="max-width:160px"><small class="text-muted">' . htmlspecialchars($r['sustento_nombre'] ?? '—') . '</small></td>
                        <td class="text-end" data-col="total_sin_impuestos">' . number_format((float)($r['total_sin_impuestos'] ?? 0), 2) . '</td>
                        <td class="text-end" data-col="monto_iva">$' . number_format((float)($r['monto_iva'] ?? 0), 2) . '</td>
                        <td class="text-end fw-bold" data-col="importe_total">$' . number_format((float)($r['importe_total'] ?? 0), 2) . '</td>
                        <td class="text-end fw-bold" data-col="saldo_documento">' . $saldoCell . '</td>
                        <td class="text-center" data-col="estado_pago">' . $estadoPagoBadge . '</td>
                        <td class="text-center pe-3" data-col="estado">' . $estadoBadge . '</td>
                      </tr>';
            }
        }
        $rowsHtml = ob_get_clean();

        $urlBase = BASE_URL . '/' . $this->getRutaModulo();
        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'info'       => "$from-$to/$total",
            'total'      => $total,
            'totalPages' => $totalPages,
            'pdf_url'    => $urlBase . '/export-pdf?b=' . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
            'excel_url'  => $urlBase . '/export-excel?b=' . urlencode($buscar) . '&orden=' . urlencode(\App\Helpers\OrdenListado::aCadena($orden)),
        ]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXPORTAR EXCEL / PDF (LISTADO)
    // ─────────────────────────────────────────────────────────────────────────

    private function estadoPagoTexto(array $r): string
    {
        $importeTotal = (float)($r['importe_total'] ?? 0);
        $pagado       = (float)($r['total_pagado'] ?? 0);
        $nc           = (float)($r['total_nc'] ?? 0);
        $retencion    = (float)($r['total_retencion'] ?? 0);
        // + total_terceros: ver la nota del listado (fila de la tabla).
        $terceros     = (float)($r['total_terceros'] ?? 0);
        $saldo        = max(0, $importeTotal + $terceros - $pagado - $nc - $retencion);

        if ((string)($r['tipo_comprobante'] ?? '') === '04') {
            return 'Pagada';
        }
        if (round($saldo, 2) <= 0) {
            return 'Pagada';
        }
        if (($pagado + $nc + $retencion) > 0) {
            return 'Abonada';
        }
        return 'Pendiente';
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

        return $this->repository->getListado($idEmpresa, $buscar, 1, 0, $ordenCol, $ordenDir, $idUsuarioFiltro, $orden);
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa    = (int) $_SESSION['id_empresa'];
        $empresaModel = new Empresa();
        $empresa      = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? '';

        $headers    = ['Número', 'Fecha Emisión', 'Proveedor', 'RUC', 'Comprobante', 'Sustento', 'Subtotal', 'IVA', 'Total', 'Saldo', 'Estado Pago', 'Estado'];
        $exportData = [];
        foreach ($rows as $r) {
            $numero = ($r['establecimiento_prov'] ?? '') . '-' . ($r['punto_emision_prov'] ?? '') . '-' . ($r['secuencial_prov'] ?? '');
            $importeTotal = (float)($r['importe_total'] ?? 0);
            $pagado       = (float)($r['total_pagado'] ?? 0);
            $nc           = (float)($r['total_nc'] ?? 0);
            $retencion    = (float)($r['total_retencion'] ?? 0);
            // + total_terceros: ver la nota del listado (fila de la tabla).
            $terceros     = (float)($r['total_terceros'] ?? 0);
            $saldo        = ((string)($r['tipo_comprobante'] ?? '') === '04') ? 0 : max(0, $importeTotal + $terceros - $pagado - $nc - $retencion);

            $exportData[] = [
                (string)$numero,
                !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '',
                (string)($r['proveedor_nombre'] ?? ''),
                (string)($r['proveedor_ruc'] ?? ''),
                (string)($r['tipo_comprobante_nombre'] ?? $r['tipo_comprobante'] ?? ''),
                (string)($r['sustento_nombre'] ?? ''),
                (float)($r['total_sin_impuestos'] ?? 0),
                (float)($r['monto_iva'] ?? 0),
                $importeTotal,
                $saldo,
                $this->estadoPagoTexto($r),
                ucfirst((string)($r['estado'] ?? '')),
            ];
        }

        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }
            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Compras', $headers, $exportData, 'Listado Compras', $nombreEmpresa);
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar Excel: ' . $e->getMessage();
            exit;
        }
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $rows = $this->getListadoParaExport()['rows'];

        $idEmpresa    = (int) $_SESSION['id_empresa'];
        $empresaModel = new Empresa();
        $empresa      = $empresaModel->getPorId($idEmpresa);
        $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE COMPRAS';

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
                    <h2>Listado de Compras</h2>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 10%">Número</th>
                            <th style="width: 8%">Fecha</th>
                            <th style="width: 22%">Proveedor</th>
                            <th style="width: 10%">RUC</th>
                            <th style="width: 14%">Comprobante</th>
                            <th style="width: 10%" class="text-end">Subtotal</th>
                            <th style="width: 8%" class="text-end">IVA</th>
                            <th style="width: 10%" class="text-end">Total</th>
                            <th style="width: 8%">Estado Pago</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $numero = ($r['establecimiento_prov'] ?? '') . '-' . ($r['punto_emision_prov'] ?? '') . '-' . ($r['secuencial_prov'] ?? ''); ?>
                            <tr>
                                <td><?= htmlspecialchars((string)$numero) ?></td>
                                <td><?= !empty($r['fecha_emision']) ? date('d-m-Y', strtotime($r['fecha_emision'])) : '-' ?></td>
                                <td><?= htmlspecialchars((string)($r['proveedor_nombre'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['proveedor_ruc'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['tipo_comprobante_nombre'] ?? $r['tipo_comprobante'] ?? '')) ?></td>
                                <td class="text-end"><?= number_format((float)($r['total_sin_impuestos'] ?? 0), 2) ?></td>
                                <td class="text-end"><?= number_format((float)($r['monto_iva'] ?? 0), 2) ?></td>
                                <td class="text-end"><?= number_format((float)($r['importe_total'] ?? 0), 2) ?></td>
                                <td><?= $this->estadoPagoTexto($r) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </page>
<?php
            $content = ob_get_clean();

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $html2pdf->writeHTML($content);
            $html2pdf->output('Compras_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            header('Content-Type: text/html');
            echo 'Error al generar PDF: ' . $e->getMessage();
            exit;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET COMPRA AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getCompraAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $id        = (int) ($_GET['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];

            if (!$id) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID requerido']);
                exit;
            }

            $compra = $this->service->getPorId($id, $idEmpresa);
            if (!$compra) {
                echo json_encode(['ok' => false, 'mensaje' => 'Compra no encontrada']);
                exit;
            }

            // Flags de solo lectura para el modal:
            //  - es_migrado: la compra proviene de una migración.
            //  - periodo_cerrado: la fecha de emisión cae en un período contable cerrado.
            $flags = $this->service->getFlagsSoloLectura($id, $idEmpresa, $compra['fecha_emision'] ?? null);
            $compra['es_migrado']      = $flags['es_migrado'];
            $compra['periodo_cerrado'] = $flags['periodo_cerrado'];

            // Total de notas de crédito que modifican esta compra (para el saldo/pagos).
            $compra['total_nc'] = $this->repository->getTotalNotasCredito($id, $idEmpresa);

            // Nota de crédito atada a la factura que modifica → el modal no ofrece
            // reasignar establecimiento (solo se consulta para las NC, tipo 04).
            $compra['bloqueo_reasignar_est'] = ($compra['tipo_comprobante'] ?? '') === '04'
                ? $this->bloqueoReasignarEst($id, $idEmpresa)
                : null;

            echo json_encode(['ok' => true, 'data' => $compra]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
        exit;
    }

    /** Órdenes de compra del proveedor disponibles para vincular (pestaña "Orden de Compra" del modal). */
    public function buscarOrdenesCompraAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        if (!\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')) {
            echo json_encode(['ok' => false, 'mensaje' => 'No tiene acceso al módulo de Órdenes de Compra.']);
            exit;
        }
        try {
            $idEmpresa   = (int) $_SESSION['id_empresa'];
            $idProveedor = (int) ($_GET['id_proveedor'] ?? 0);
            if (!$idProveedor) {
                echo json_encode(['ok' => false, 'mensaje' => 'Proveedor requerido.']);
                exit;
            }
            $ordenes = $this->service->buscarOrdenesAbiertas($idProveedor, $idEmpresa);
            echo json_encode(['ok' => true, 'data' => $ordenes]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Compara lo pedido en la orden de compra vinculada contra lo facturado en esta compra. */
    public function getComparacionOrdenAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        if (!\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')) {
            echo json_encode(['ok' => false, 'mensaje' => 'No tiene acceso al módulo de Órdenes de Compra.']);
            exit;
        }
        try {
            $id        = (int) ($_GET['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            if (!$id) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
                exit;
            }
            $resultado = $this->service->compararConOrden($id, $idEmpresa);
            echo json_encode(['ok' => true] + $resultado);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function vincularOrdenCompraAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        if (!\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')) {
            echo json_encode(['ok' => false, 'mensaje' => 'No tiene acceso al módulo de Órdenes de Compra.']);
            exit;
        }
        try {
            $idEmpresa      = (int) $_SESSION['id_empresa'];
            $idUsuario      = (int) $_SESSION['id_usuario'];
            $idCompra       = (int) ($_POST['id'] ?? 0);
            $idOrdenCompra  = (int) ($_POST['id_orden_compra'] ?? 0);
            if (!$idCompra || !$idOrdenCompra) {
                echo json_encode(['ok' => false, 'mensaje' => 'Datos incompletos.']);
                exit;
            }
            $this->service->vincularOrden($idCompra, $idEmpresa, $idOrdenCompra, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Orden de compra vinculada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function desvincularOrdenCompraAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        if (!\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')) {
            echo json_encode(['ok' => false, 'mensaje' => 'No tiene acceso al módulo de Órdenes de Compra.']);
            exit;
        }
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $idCompra  = (int) ($_POST['id'] ?? 0);
            if (!$idCompra) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
                exit;
            }
            $this->service->desvincularOrden($idCompra, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Orden de compra desvinculada.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Cierra manualmente una orden en Recibido Parcial (el proveedor no entregará el resto). */
    public function cerrarOrdenCompraAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        if (!\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')) {
            echo json_encode(['ok' => false, 'mensaje' => 'No tiene acceso al módulo de Órdenes de Compra.']);
            exit;
        }
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $idUsuario = (int) $_SESSION['id_usuario'];
            $idCompra  = (int) ($_POST['id'] ?? 0);
            if (!$idCompra) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
                exit;
            }
            $this->service->cerrarOrdenManual($idCompra, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => 'Orden de compra cerrada como recibida.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Vista previa del asiento contable de una compra (pestaña "Asiento contable" del modal).
     * Si la compra ya tiene asiento guardado, devuelve sus líneas; si no, devuelve la sugerencia
     * del builder ('adquisiciones_compras'). Para una compra nueva (id = 0) devuelve vacío.
     */
    public function getAsientoSugeridoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idCompra  = (int) ($_GET['id'] ?? $_GET['id_compra'] ?? 0);

        try {
            if ($idCompra <= 0) {
                echo json_encode(['ok' => true, 'detalles' => [], 'es_guardado' => false]);
                exit;
            }

            $compra = $this->service->getPorId($idCompra, $idEmpresa);
            if (!$compra) {
                echo json_encode(['ok' => true, 'detalles' => []]);
                exit;
            }

            // 1. Si ya existe asiento guardado, devolver sus líneas.
            $idAsiento = (int) ($compra['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                $asientoRepo    = new \App\repositories\modulos\AsientoContableRepository();
                $asientoRules   = new \App\Rules\modulos\AsientoContableRules();
                $asientoService = new \App\Services\modulos\AsientoContableService($asientoRepo, $asientoRules, new \App\Services\LogSistemaService());
                $cab = $asientoService->getDetalleAsiento($idAsiento, $idEmpresa);

                $detalles = [];
                foreach (($cab['detalles'] ?? []) as $det) {
                    $detalles[] = [
                        'id_cuenta_contable'   => (int) $det['id_cuenta_contable'],
                        'cuenta_codigo'        => $det['codigo_cuenta'] ?? $det['cuenta_codigo'] ?? '',
                        'cuenta_nombre'        => $det['nombre_cuenta'] ?? $det['cuenta_nombre'] ?? '',
                        'debe'                 => (float) $det['debe'],
                        'haber'                => (float) $det['haber'],
                        'referencia_detalle'   => $det['referencia_detalle'] ?? '',
                        'documento_referencia' => $det['documento_referencia'] ?? '',
                    ];
                }
                echo json_encode(['ok' => true, 'detalles' => $detalles, 'es_guardado' => true]);
                exit;
            }

            // 2. Sin asiento guardado: sugerencia del builder (lee detalles/impuestos de la compra).
            $builder = new \App\Services\modulos\AsientoBuilderService();
            $detalles = $builder->generarAsientoSugerido($idEmpresa, 'adquisiciones_compras', [
                'id_compra'    => $idCompra,
                'id_empresa'   => $idEmpresa,
                'id_proveedor' => (int)($compra['id_proveedor'] ?? 0),
            ]);
            echo json_encode(['ok' => true, 'detalles' => $detalles, 'es_guardado' => false]);
        } catch (\App\Services\modulos\AsientoDescuadreDocumentoException $e) {
            // El comprobante no cuadra consigo mismo con todas las cuentas configuradas. Si es
            // electrónico (no se puede corregir), la pestaña ofrece registrar el asiento a mano
            // partiendo de las líneas que el builder sí armó.
            $manual = isset($compra) && $compra
                ? $this->service->evaluarAsientoManual($compra, $idEmpresa)
                : ['permitido' => false];
            echo json_encode([
                'ok'             => false,
                'error'          => $e->getMessage(),
                'permite_manual' => !empty($manual['permitido']) && \App\Helpers\AsientoPestana::puedeEditar(),
                'detalles'       => $e->getDetalles(),
                'diferencia'     => $e->getDiferencia(),
            ]);
        } catch (\Throwable $e) {
            // Falta de configuración contable: texto neutro y sin registrar como error (ver AsientoVistaPrevia).
            echo json_encode(\App\Helpers\AsientoVistaPrevia::respuestaError($e, static::class, __FUNCTION__));
        }
        exit;
    }

    /**
     * Registra a mano el asiento de una compra electrónica cuyo comprobante no cuadra (el importe
     * total no es subtotal + IVA + ICE + propina). Las condiciones las decide
     * ComprasService::evaluarAsientoManual(); acá solo permisos y entrada.
     *
     * Permisos: actualizar Compras y editar el asiento desde la pestaña (ver + actualizar
     * Asientos Contables), los mismos que pinta el botón «Guardar asiento».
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

            $idCompra = (int) ($_POST['id'] ?? 0);
            $detalles = json_decode((string) ($_POST['detalles_json'] ?? '[]'), true);
            if ($idCompra <= 0 || !is_array($detalles)) {
                throw new \Exception('Datos del asiento inválidos.');
            }

            $res = $this->service->registrarAsientoManual(
                $idCompra,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                $detalles,
                !empty($_POST['confirmar_descuadre'])
            );
            if (!empty($res['ya_existia'])) {
                $res['msg'] = 'El asiento de esta compra ya estaba registrado; no se creó otro.';
            } elseif (!empty($res['ok'])) {
                $res['msg'] = 'Asiento registrado a mano y enlazado a la compra.';
            }
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DESCARGAR XML AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function descargarXmlAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) {
            http_response_code(400);
            echo 'ID requerido';
            exit;
        }

        $db  = \App\core\Database::getConnection();
        $st  = $db->prepare(
            "SELECT detalle_xml, establecimiento_prov, punto_emision_prov, secuencial_prov
               FROM compras_cabecera
              WHERE id = ? AND id_empresa = ? AND eliminado = false
              LIMIT 1"
        );
        $st->execute([$id, $idEmpresa]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);

        if (!$row || empty($row['detalle_xml'])) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'mensaje' => 'Este documento no tiene XML almacenado.']);
            exit;
        }

        $numero   = ($row['establecimiento_prov'] ?? '000') . '-'
                  . ($row['punto_emision_prov']   ?? '000') . '-'
                  . ($row['secuencial_prov']       ?? $id);
        $filename = 'compra_' . $numero . '.xml';

        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Content-Length: ' . strlen($row['detalle_xml']));

        echo $row['detalle_xml'];
        exit;
    }

    /**
     * Documentos relacionados de una compra:
     *  - factura → sus notas de crédito;  nota de crédito → la factura que modifica.
     */
    public function getDocumentosRelacionadosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $id        = (int) ($_GET['id'] ?? 0);
            $idEmpresa = (int) $_SESSION['id_empresa'];
            if (!$id) {
                echo json_encode(['ok' => false, 'mensaje' => 'ID requerido']);
                exit;
            }
            $rel = $this->repository->getDocumentosRelacionados($id, $idEmpresa);
            echo json_encode(['ok' => true] + $rel);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXPORTAR PDF
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Genera el PDF de la compra a partir del XML del comprobante electrónico
     * (mismo formato del RIDE de Facturas de Venta). Solo aplica a compras con
     * XML almacenado; las compras físicas/manuales no tienen XML.
     */
    /**
     * Pestaña Asiento contable → ícono ⓘ de cada línea: qué líneas de la compra forman cada valor
     * del asiento. Solo lectura; mismo permiso que la pestaña (acceso a Asientos Contables).
     */
    public function getDesgloseAsientoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        if (!\App\Helpers\AsientoPestana::puedeVer()) {
            echo json_encode(['ok' => false, 'error' => 'No tiene acceso a Asientos Contables.']);
            exit;
        }
        $idCompra = (int) ($_GET['id'] ?? 0);
        if ($idCompra <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Compra no indicada.']);
            exit;
        }
        $idEmpresa       = (int) $_SESSION['id_empresa'];
        $perm            = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

        try {
            $lineas = $this->service->desgloseAsiento($idCompra, $idEmpresa, $idUsuarioFiltro);
            echo json_encode($lineas === null
                ? ['ok' => false, 'error' => 'Compra no encontrada.']
                : ['ok' => true, 'data' => $lineas]);
        } catch (\App\Services\modulos\AsientoDescuadreDocumentoException $e) {
            // El comprobante no cuadra consigo mismo: no hay asiento automático que desglosar.
            echo json_encode(['ok' => false, 'error' => 'El asiento de esta compra no sale automático (el comprobante no cuadra): no hay desglose que mostrar.']);
        } catch (\Throwable $e) {
            echo json_encode(\App\Helpers\AsientoVistaPrevia::respuestaError($e, static::class, __FUNCTION__));
        }
        exit;
    }

    public function exportarPdfAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            $compra = $this->service->getPorId($id, $idEmpresa);
            if (!$compra) { http_response_code(404); echo 'Compra no encontrada'; exit; }

            $xmlComprobante = trim((string) ($compra['detalle_xml'] ?? ''));
            if ($xmlComprobante === '') {
                http_response_code(422);
                echo 'Esta compra no tiene XML almacenado. El PDF solo está disponible para comprobantes electrónicos.';
                exit;
            }

            // Datos del documento tomados EXCLUSIVAMENTE del XML.
            $parsed = $this->service->parsearComprobanteXml($xmlComprobante);

            $cabecera = $parsed['cabecera'];
            // Metadatos internos de la compra (no forman parte del documento del proveedor).
            $cabecera['observaciones']  = $compra['observaciones'] ?? '';
            $cabecera['deducible']      = $compra['deducible'] ?? '';
            $cabecera['rubro_gasto_personal'] = $compra['rubro_gasto_personal'] ?? '';
            $cabecera['fecha_registro'] = $compra['fecha_registro'] ?? '';

            // Adquirente (comprador) = datos del receptor tomados del XML.
            // Cantidades y valores del detalle salen tal cual del XML del proveedor
            // (ComprasPdfService::valorXml): la config de decimales de facturación de la
            // empresa es para sus propios documentos, no para los de un tercero.
            $empresa = [
                'nombre'             => $parsed['comprador']['nombre'],
                'ruc'                => $parsed['comprador']['ruc'],
                'direccion'          => $parsed['comprador']['direccion'],
                'tipo_ambiente'      => $cabecera['tipo_ambiente'] ?? '1',
            ];

            // 'D' = forzar descarga del archivo PDF. Los datos vienen siempre del
            // XML del proveedor (documento recibido); la plantilla solo cambia
            // cómo se presenta esa información, no los datos en sí.
            $renderer  = new \App\Services\PlantillasPdfRendererService();
            $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'compras');
            if ($plantilla) {
                $renderer->generar($plantilla, $cabecera, $parsed['detalles'], $parsed['pagos'], $parsed['infoAdicional'], $empresa, 'D');
            } else {
                (new \App\Services\modulos\ComprasPdfService())
                    ->generar($cabecera, $parsed['detalles'], $parsed['pagos'], $parsed['infoAdicional'], $empresa, 'D');
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }

    /** Mapa de tipos de comprobante (código SRI => nombre), igual que ComprasPdfService. */
    private const TIPOS_COMPROBANTE_EXCEL = [
        '01' => 'FACTURA',
        '02' => 'NOTA DE VENTA',
        '03' => 'LIQUIDACIÓN DE COMPRA',
        '04' => 'NOTA DE CRÉDITO',
        '05' => 'NOTA DE DÉBITO',
        '06' => 'GUÍA DE REMISIÓN',
        '07' => 'COMPROBANTE DE RETENCIÓN',
    ];

    public function exportarExcelAjax(): void
    {
        $this->requireLeer();

        $id        = (int) ($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        if (!$id) { http_response_code(400); echo 'ID requerido'; exit; }

        try {
            // A diferencia del PDF (que se arma EXCLUSIVAMENTE desde el XML del
            // comprobante electrónico), el Excel se arma desde las tablas propias
            // de la compra (compras_cabecera/compras_detalle/compras_pagos), así
            // que está disponible para CUALQUIER compra guardada, tenga o no XML
            // adjunto (compras ingresadas manualmente, migradas, etc.).
            $cabecera = $this->repository->getPorId($id, $idEmpresa);
            if (!$cabecera) { http_response_code(404); echo 'Compra no encontrada'; exit; }

            $detalles = $this->repository->getDetalles($id);
            // Impuestos EN LOTE: una sola consulta para todas las líneas, en vez
            // de una por línea. Con la base en un servidor remoto, un documento
            // largo pagaba un viaje de red por cada ítem.
            $impuestosPorDetalle = $this->repository->getImpuestosPorDetalles(array_column($detalles, 'id'));
            foreach ($detalles as &$d) {
                $d['impuestos'] = $impuestosPorDetalle[(int) $d['id']] ?? [];
            }
            unset($d);
            $pagos = $this->repository->getPagos($id);

            $empresaModel = new Empresa();
            $empresaCfg   = $empresaModel->getPorId($idEmpresa) ?? [];

            $tipoCod = (string) ($cabecera['tipo_comprobante'] ?? '01');
            $titulo  = self::TIPOS_COMPROBANTE_EXCEL[$tipoCod] ?? 'DOCUMENTO DE COMPRA';

            $numero = str_pad((string)($cabecera['establecimiento_prov'] ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
                    . str_pad((string)($cabecera['punto_emision_prov']   ?? '001'), 3, '0', STR_PAD_LEFT) . '-'
                    . str_pad((string)($cabecera['secuencial_prov']      ?? ''), 9, '0', STR_PAD_LEFT);

            require_once MVC_ROOT . '/vendor/autoload.php';

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Compra');

            $sheet->setCellValue('A1', strtoupper((string)($empresaCfg['nombre'] ?? '')));
            $sheet->mergeCells('A1:F1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

            $sheet->setCellValue('A2', $titulo . ' N.° ' . $numero);
            $sheet->mergeCells('A2:F2');
            $sheet->getStyle('A2')->getFont()->setBold(true);

            $fecha = !empty($cabecera['fecha_emision']) ? date('d-m-Y', strtotime((string)$cabecera['fecha_emision'])) : '';
            $sheet->setCellValue('A3', 'Fecha: ' . $fecha);
            $sheet->setCellValue('C3', 'Proveedor: ' . (string)($cabecera['proveedor_nombre'] ?? ''));
            $sheet->setCellValue('A4', 'RUC Proveedor: ' . (string)($cabecera['proveedor_ruc'] ?? ''));
            $sheet->setCellValue('C4', 'Autorización: ' . (string)($cabecera['numero_autorizacion'] ?? ''));

            $headerRow = 6;
            $headers = ['Código', 'Descripción', 'Cantidad', 'P. Unitario', 'Descuento', 'Subtotal'];
            $col = 'A';
            foreach ($headers as $h) {
                $sheet->setCellValue($col . $headerRow, $h);
                $col++;
            }
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '3C465A']],
            ];
            $sheet->getStyle('A' . $headerRow . ':F' . $headerRow)->applyFromArray($headerStyle);

            $row = $headerRow + 1;
            $totalIva = 0.0;
            $totalIce = 0.0;
            $totalDescuento = 0.0;
            foreach ($detalles as $d) {
                $sheet->setCellValueExplicit('A' . $row, (string)($d['codigo_principal'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('B' . $row, (string)($d['descripcion'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('C' . $row, (float)($d['cantidad'] ?? 0));
                $sheet->setCellValue('D' . $row, (float)($d['precio_unitario'] ?? 0));
                $sheet->setCellValue('E' . $row, (float)($d['descuento'] ?? 0));
                $sheet->setCellValue('F' . $row, (float)($d['precio_total_sin_impuesto'] ?? 0));
                $row++;

                $totalDescuento += (float)($d['descuento'] ?? 0);
                foreach ($d['impuestos'] ?? [] as $imp) {
                    $codImp = (string)($imp['codigo_impuesto'] ?? '');
                    $valImp = (float)($imp['valor'] ?? 0);
                    if ($codImp === '2') {
                        $totalIva += $valImp;
                    } elseif ($codImp === '3') {
                        $totalIce += $valImp;
                    }
                }
            }

            $sheet->getStyle('C' . ($headerRow + 1) . ':F' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');

            $subtotal = (float)($cabecera['total_sin_impuestos'] ?? 0);
            $propina  = (float)($cabecera['propina'] ?? 0);
            $total    = (float)($cabecera['importe_total'] ?? 0);

            $row += 1;
            $totales = [
                'Subtotal sin impuestos' => $subtotal,
                'Descuento' => $totalDescuento,
                'IVA' => $totalIva,
            ];
            if ($totalIce > 0) $totales['ICE'] = $totalIce;
            if ($propina > 0) $totales['Propina'] = $propina;
            $otrosRubros = (float)($cabecera['otros_rubros_terceros'] ?? 0);
            if ($otrosRubros > 0) $totales['Otros rubros de terceros'] = $otrosRubros;
            $totales['TOTAL'] = $total;

            foreach ($totales as $label => $valor) {
                $sheet->setCellValue('E' . $row, $label);
                $sheet->getStyle('E' . $row)->getFont()->setBold(true);
                $sheet->setCellValue('F' . $row, $valor);
                $sheet->getStyle('F' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }

            if (!empty($pagos)) {
                $row += 1;
                $sheet->setCellValue('A' . $row, 'Forma de pago');
                $sheet->getStyle('A' . $row)->getFont()->setBold(true);
                $row++;
                foreach ($pagos as $p) {
                    $sheet->setCellValue('A' . $row, (string)($p['forma_pago_nombre'] ?? ''));
                    $sheet->setCellValue('C' . $row, (float)($p['total'] ?? 0));
                    $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                    $row++;
                }
            }

            foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $c) {
                $sheet->getColumnDimension($c)->setAutoSize(true);
            }

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $nombre = 'Compra_' . $numero . '.xlsx';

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


    public function getEgresoDependenciesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $db = \App\core\Database::getConnection();
        
        try {
            $repoFP = new \App\repositories\modulos\FormaPagoRepository();
            $formas = $repoFP->getFormasFiltradas($idEmpresa, 'EGRESO');
            
            $sqlC = "SELECT id, nombre, comportamiento FROM empresa_opciones_ingreso_egreso 
                     WHERE id_empresa = ? AND aplica_egresos = TRUE AND eliminado = FALSE ORDER BY nombre ASC";
            $stC = $db->prepare($sqlC);
            $stC->execute([$idEmpresa]);
            $conceptos = $stC->fetchAll(\PDO::FETCH_ASSOC);
            
            // Puntos de emisión activos para reservar secuencial correlativo del egreso
            $puntos = (new \App\repositories\SecuencialRepository())->getPuntosEmisionSerie($idEmpresa, true);
            
            // Obtener también bancos de ecuador si alguna forma de pago requiere banco
            $stBancos = $db->query("SELECT id, nombre_banco FROM bancos_ecuador WHERE status = 1 ORDER BY nombre_banco ASC");
            $bancos = $stBancos->fetchAll(\PDO::FETCH_ASSOC);
            
            echo json_encode([
                'ok' => true,
                'data' => [
                    'formas_pago' => $formas,
                    'conceptos' => $conceptos,
                    'puntos' => $puntos,
                    'bancos' => $bancos
                ]
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function registrarEgresoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        
        try {
            $post = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            
            $idCompra = (int) ($post['id_compra'] ?? 0);
            $montoPagar = (float) ($post['monto_pagar'] ?? 0);
            
            if ($idCompra <= 0) throw new \Exception("ID de compra inválido.");
            if ($montoPagar <= 0) throw new \Exception("El monto a pagar debe ser mayor a cero.");
            
            // Obtener los datos de la compra para pre-armar el egreso
            $compra = $this->repository->getPorId($idCompra, $idEmpresa);
            if (!$compra) throw new \Exception("Compra no encontrada.");

            $this->bloquearSiPendienteAprobacion($idCompra, $idEmpresa, $compra);
            
            // Armar el payload para el EgresoService
            // Necesitamos secuencial correlativo
            $idPunto = (int)($post['id_punto_emision'] ?? 0);
            if ($idPunto <= 0) throw new \Exception("Debe seleccionar un Punto de emisión.");
            
            $db  = \App\core\Database::getConnection();
            $pto = (new \App\repositories\SecuencialRepository())->getPuntoEmisionSerie($idPunto, $idEmpresa);
            if (!$pto) throw new \Exception("El punto de emisión no existe o está inactivo.");
            
            // La fecha se resuelve ANTES de pedir el número: con numeración por fecha de
            // emisión, el número que toca depende del periodo al que pertenece esa fecha.
            $fechaEgreso = !empty($post['fecha_emision']) ? $post['fecha_emision'] : date('Y-m-d');

            // Se abre la transacción ANTES de calcular el secuencial y se mantiene hasta el
            // INSERT final (EgresoService::registrar()): el lock de obtenerSiguienteSecuencial()
            // se libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
            $db->beginTransaction();
            $secuencialService = new \App\Services\SecuencialService();
            $rSec = $secuencialService->obtenerSiguienteSecuencial($idPunto, 'Egresos', $fechaEgreso);
            $secuencial = (string) ($rSec['formateado'] ?? '');

            if (empty($secuencial)) throw new \Exception("Error al reservar correlativo para el Egreso.");

            $est = str_pad((string)($pto['estab'] ?? '001'), 3, '0', STR_PAD_LEFT);
            $ptoCod = str_pad((string)($pto['punto'] ?? '001'), 3, '0', STR_PAD_LEFT);
            $numEgreso = "{$est}-{$ptoCod}-{$secuencial}";

            $idConcepto = (int) ($post['id_egreso_concepto'] ?? 0);
            $idFormaPago = (int) ($post['id_forma_pago'] ?? 0);
            $tipoOp = !empty($post['tipo_operacion_bancaria']) ? trim($post['tipo_operacion_bancaria']) : null;
            $numDoc = "{$compra['establecimiento_prov']}-{$compra['punto_emision_prov']}-{$compra['secuencial_prov']}";
            
            // Total real del documento: importe_total es lo declarado al SRI, pero las
            // planillas de servicios básicos traen además rubros recaudados para terceros
            // (bomberos, tasa de basura) que no están ahí dentro y sí se pagan. El saldo
            // por pagar los incluye, igual que en Egresos y Cuentas por Pagar.
            $totalDocumento = (float)$compra['importe_total'] + (float)($compra['total_terceros'] ?? 0);

            // Validar saldo anterior
            $saldoAnterior = (float)($post['saldo_actual'] ?? $totalDocumento);
            
            $dataEgreso = [
                'id_empresa'         => $idEmpresa,
                'usuario_id'         => $idUsuario,
                'fecha_emision'      => $fechaEgreso,
                'establecimiento'    => $est,
                'punto_emision'      => $ptoCod,
                'secuencial'         => $secuencial,
                'numero_egreso'      => $numEgreso,
                'id_punto_emision'   => $idPunto,
                'id_establecimiento' => (int)$pto['id_estab'],
                'tipo_egreso'        => 'COMPRA',
                'tipo_sujeto'        => 'PROVEEDOR',
                'id_proveedor'       => (int)$compra['id_proveedor'],
                'id_egreso_concepto' => $idConcepto,
                'monto_total'        => $montoPagar,
                'observaciones'      => !empty($post['observaciones']) ? trim($post['observaciones']) : 'Pago factura de compra ' . (ltrim((string)$compra['secuencial_prov'], '0') ?: '0'),
                'estado'             => 'registrado',
                'detalles'           => [
                    [
                        'tipo_documento'           => 'COMPRA',
                        'id_referencia_documento'  => $idCompra,
                        'numero_documento'         => $numDoc,
                        'fecha_documento'          => $compra['fecha_emision'] ?? null,
                        'descripcion'              => \App\Helpers\TiposComprobanteCompra::nombre($compra['tipo_comprobante'] ?? null) . " #{$numDoc}",
                        'monto_documento'          => $totalDocumento,
                        'saldo_anterior'           => $saldoAnterior,
                        'monto_pagado'             => $montoPagar,
                        'saldo_actual'             => max(0.0, $saldoAnterior - $montoPagar)
                    ]
                ],
                'pagos' => [
                    [
                        'id_forma_pago'             => $idFormaPago,
                        'monto'                     => $montoPagar,
                        'fecha_cobro'               => ($tipoOp === 'CHEQUE' && !empty($post['fecha_cobro'])) ? $post['fecha_cobro'] : $fechaEgreso,
                        'tipo_operacion_bancaria'   => $tipoOp,
                        'numero_cheque'             => ($tipoOp === 'CHEQUE') ? (!empty($post['numero_operacion']) ? trim($post['numero_operacion']) : null) : null,
                        'referencia'                => !empty($post['numero_operacion']) ? trim($post['numero_operacion']) : (!empty($post['observaciones']) ? trim($post['observaciones']) : null),
                    ]
                ]
            ];
            
            $egresoRepo = new \App\repositories\modulos\EgresoRepository();
            $egresoRules = new \App\Rules\modulos\EgresoRules();
            $logService = new \App\Services\LogSistemaService();
            $egresoService = new \App\Services\modulos\EgresoService($egresoRepo, $egresoRules, $logService);
            
            $idEgreso = $egresoService->registrar($dataEgreso);
            $db->commit();
            // La transacción es nuestra: el asiento se genera después del COMMIT (ver EgresoService::registrar).
            $egresoService->tareasPostCommit($idEgreso, $dataEgreso);

            echo json_encode([
                'ok' => true,
                'msg' => "Pago registrado y Egreso #{$numEgreso} generado con éxito.",
                'id_egreso' => $idEgreso
            ]);

        } catch (\Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Compras del mismo proveedor que siguen con saldo por pagar (sin contar la compra
     * abierta). Lo consulta la pestaña Pagos después de registrar un egreso, para ofrecer
     * pagarlas con la misma forma de pago. No genera nada.
     */
    public function getPendientesProveedorAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idCompra  = (int) ($_GET['id_compra'] ?? 0);

        try {
            $compra = $idCompra > 0 ? $this->repository->getPorId($idCompra, $idEmpresa) : null;
            if (!$compra || empty($compra['id_proveedor'])) {
                echo json_encode(['ok' => true, 'cantidad' => 0, 'total' => 0, 'detalle' => []]);
                exit;
            }

            $perm = $this->getPermisos();
            $idUsuarioFiltro = empty($perm['todo']) ? (int) $_SESSION['id_usuario'] : null;

            $svc        = new \App\Services\modulos\PagoAutomaticoProveedorService();
            $pendientes = $svc->comprasConSaldo((int) $compra['id_proveedor'], $idEmpresa, $idCompra, $idUsuarioFiltro);

            $total = 0.0;
            foreach ($pendientes as $c) {
                $total += (float) $c['monto_a_pagar'];
            }

            echo json_encode([
                'ok'       => true,
                'cantidad' => count($pendientes),
                'total'    => round($total, 2),
                'detalle'  => array_map(fn($c) => [
                    'numero_documento' => $c['numero_documento'],
                    'fecha_emision'    => date('d-m-Y', strtotime((string) $c['fecha_emision'])),
                    'monto'            => (float) $c['monto_a_pagar'],
                ], array_slice($pendientes, 0, 15)),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Paga el saldo de las demás compras pendientes del proveedor con la misma forma de
     * pago del egreso recién registrado en la pestaña Pagos: un egreso por compra.
     */
    public function pagarPendientesProveedorAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $perm      = $this->getPermisos();
        $idUsuarioFiltro = empty($perm['todo']) ? $idUsuario : null;

        try {
            $post     = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $idCompra = (int) ($post['id_compra'] ?? 0);

            $compra = $idCompra > 0 ? $this->repository->getPorId($idCompra, $idEmpresa) : null;
            if (!$compra || empty($compra['id_proveedor'])) {
                throw new \Exception('Compra no encontrada.');
            }

            // Puede generar varios egresos con su asiento: no retener la sesión mientras tanto.
            $this->liberarSesion();

            $svc = new \App\Services\modulos\PagoAutomaticoProveedorService();
            $res = $svc->generarConFormaElegida(
                [
                    'id_forma_pago'      => (int) ($post['id_forma_pago'] ?? 0),
                    'id_egreso_concepto' => (int) ($post['id_egreso_concepto'] ?? 0),
                    'id_punto_emision'   => (int) ($post['id_punto_emision'] ?? 0),
                    'fecha_egreso'       => (string) ($post['fecha_emision'] ?? ''),
                    // 'DOCUMENTO': cada egreso lleva la fecha de emisión de su propia compra.
                    'fecha_por_documento' => ($post['fecha_modo'] ?? '') === 'DOCUMENTO',
                    'tipo_operacion'     => !empty($post['tipo_operacion_bancaria']) ? trim((string) $post['tipo_operacion_bancaria']) : null,
                    'fecha_cobro'        => !empty($post['fecha_cobro']) ? (string) $post['fecha_cobro'] : null,
                    'referencia'         => !empty($post['numero_operacion']) ? trim((string) $post['numero_operacion']) : null,
                ],
                (int) $compra['id_proveedor'],
                $idEmpresa,
                $idUsuario,
                $idCompra,
                $idUsuarioFiltro
            );

            echo json_encode(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GUARDAR AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function guardarAjax(): void
    {
        header('Content-Type: application/json');

        try {
            $data = $_POST;
            if (isset($_POST['data'])) {
                $data = json_decode($_POST['data'], true) ?? [];
            }

            $data['id_empresa'] = (int) $_SESSION['id_empresa'];
            $data['id_usuario'] = (int) $_SESSION['id_usuario'];

            $idExistente = !empty($data['id']) ? (int)$data['id'] : 0;

            if ($idExistente > 0) {
                $this->requireActualizar();
                $id      = $this->service->actualizar($idExistente, $data);
                $mensaje = 'Compra actualizada exitosamente.';
            } else {
                $this->requireCrear();
                $id      = $this->service->crear($data);
                $mensaje = 'Compra registrada exitosamente.';
            }

            echo json_encode(['ok' => true, 'mensaje' => $mensaje, 'id' => $id]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $db = \App\core\Database::getConnection();
            if ($db->inTransaction()) $db->rollBack();
            error_log("ComprasController::guardarAjax: " . $e->getMessage());
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }



    // ─────────────────────────────────────────────────────────────────────────
    // DOCUMENTO FÍSICO (foto o PDF adjunto) — pestaña «Documento» del modal
    // Ver CompraAdjuntoService. Las compras con XML del SRI no lo necesitan.
    // ─────────────────────────────────────────────────────────────────────────

    /** Lista de archivos adjuntos de la compra. */
    public function getAdjuntosAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idCompra  = (int) ($_GET['id_compra'] ?? 0);

        try {
            $svc    = new \App\Services\modulos\CompraAdjuntoService();
            $compra = $svc->getCompra($idCompra, $idEmpresa);
            if ($compra === null) {
                $this->json(['ok' => false, 'mensaje' => 'Compra no encontrada.'], 404);
            }
            $this->requireRegistroPropio($compra);

            $this->json(['ok' => true, 'adjuntos' => $svc->listar($idCompra, $idEmpresa)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron cargar los archivos adjuntos.'], 500);
        }
    }

    /**
     * Sube la foto o el PDF del documento. Basta permiso de crear O de actualizar:
     * quien solo puede crear compras también adjunta el documento de la que acaba de crear.
     */
    public function subirAdjuntoAjax(): void
    {
        $this->requireLeer();
        $perm = $this->getPermisos();
        if (empty($perm['crear']) && empty($perm['actualizar'])) {
            $this->json(['ok' => false, 'mensaje' => 'No tiene permiso para adjuntar documentos a compras.'], 403);
        }

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idCompra  = (int) ($_POST['id_compra'] ?? 0);

        try {
            $svc    = new \App\Services\modulos\CompraAdjuntoService();
            $compra = $svc->getCompra($idCompra, $idEmpresa);
            if ($compra === null) {
                $this->json(['ok' => false, 'mensaje' => 'Compra no encontrada.'], 404);
            }
            $this->requireRegistroPropio($compra);

            $ids = $svc->subir($idCompra, $idEmpresa, $idUsuario, self::normalizarArchivos($_FILES['archivos'] ?? null));

            $this->json([
                'ok'       => true,
                'mensaje'  => count($ids) === 1 ? 'Archivo adjuntado.' : count($ids) . ' archivos adjuntados.',
                'adjuntos' => $svc->listar($idCompra, $idEmpresa),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar el archivo. Intente nuevamente.'], 500);
        }
    }

    /** Eliminación lógica de un adjunto (el archivo queda en el servidor). */
    public function eliminarAdjuntoAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $id        = (int) ($_POST['id'] ?? 0);

        try {
            $svc = new \App\Services\modulos\CompraAdjuntoService();
            $adj = $svc->getAdjunto($id, $idEmpresa);
            if ($adj === null) {
                $this->json(['ok' => false, 'mensaje' => 'El archivo no existe o ya fue eliminado.'], 404);
            }
            $this->requireRegistroPropio($adj, 'compra_created_by');

            $svc->eliminar($id, $idEmpresa, $idUsuario);
            $this->json(['ok' => true, 'adjuntos' => $svc->listar((int) $adj['id_compra'], $idEmpresa)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo eliminar el archivo.'], 500);
        }
    }

    /**
     * Sirve el archivo con su tipo real (inline: la foto se ve en el visor del modal y
     * el PDF lo abre CMG_pdfDocumento). ?descargar=1 lo fuerza como descarga.
     */
    public function verAdjunto(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id        = (int) ($_GET['id'] ?? 0);

        $svc  = new \App\Services\modulos\CompraAdjuntoService();
        $adj  = $svc->getAdjunto($id, $idEmpresa);
        $this->requireRegistroPropio($adj, 'compra_created_by');
        $ruta = $adj !== null ? $svc->rutaArchivo($adj) : null;

        if ($ruta === null) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'mensaje' => 'El archivo no está disponible.']);
            exit;
        }

        $mime   = (string) $adj['tipo_mime'];
        $nombre = str_replace(['"', "\r", "\n"], '', (string) $adj['nombre_original']);
        $modo   = !empty($_GET['descargar']) ? 'attachment' : 'inline';

        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $modo . '; filename="' . $nombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, no-store');
        readfile($ruta);
        exit;
    }

    /** $_FILES['archivos'] (múltiple o simple) → lista de archivos sueltos. */
    private static function normalizarArchivos(?array $f): array
    {
        if ($f === null || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$f];
        }
        $lista = [];
        foreach ($f['name'] as $i => $nombre) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $lista[] = [
                'name'     => $nombre,
                'type'     => $f['type'][$i] ?? '',
                'tmp_name' => $f['tmp_name'][$i] ?? '',
                'error'    => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $f['size'][$i] ?? 0,
            ];
        }
        return $lista;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ELIMINAR AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function eliminarAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }

        try {
            $db = \App\core\Database::getConnection();
            $db->beginTransaction();

            // 1. Obtener detalles para revertir inventario
            $detalles = $this->repository->getDetalles($id);

            $invRepo = new \App\repositories\modulos\InventarioRepository();
            $invSrv  = new \App\Services\modulos\InventarioService($invRepo, new \App\Services\LogSistemaService());

            foreach ($detalles as $det) {
                // Revertir movimientos asociados a cada ítem (mismos referencia_tipo usados al insertar
                // en procesarInventarioAjax: 'compra' = entrada, 'nota_credito_compra' = salida por NC)
                $invSrv->revertirMovimientosPorReferencia('compra', (int)$det['id'], $idEmpresa, $idUsuario);
                $invSrv->revertirMovimientosPorReferencia('nota_credito_compra', (int)$det['id'], $idEmpresa, $idUsuario);
            }

            // Notas de crédito/débito de compra viven en la misma tabla: el mensaje nombra el documento.
            $tipoDoc = (string) ($this->repository->getPorId($id, $idEmpresa)['tipo_comprobante'] ?? '');
            $etiqueta = match ($tipoDoc) {
                '04'    => 'Nota de crédito eliminada',
                '05'    => 'Nota de débito eliminada',
                default => 'Compra eliminada',
            };

            // 2. Eliminar la compra (lógico) y, si se pidió, agregarla a «Documentos para no
            //    descargar» de Descargas SRI (misma transacción; ver ComprasService::eliminar).
            $this->service->eliminar(
                $id, $idUsuario, $idEmpresa,
                trim((string) ($_POST['no_descargar'] ?? '')) ?: null,
                mb_substr(trim((string) ($_POST['observacion_no_descargar'] ?? '')), 0, 500)
            );
            $aviso = $this->service->getAvisoNoDescargar();

            $db->commit();
            echo json_encode([
                'ok'      => true,
                'mensaje' => $etiqueta . ' correctamente.' . ($aviso ? ' ' . $aviso : ''),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if ($db->inTransaction()) $db->rollBack();
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PROVEEDORES AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? '');

        $db  = \App\core\Database::getConnection();
        // Rubro de gasto personal de la última compra de ese proveedor, para sugerirlo
        // en el modal (si la columna aún no existe en esta BD, no se consulta).
        $ultimoRubro = (new \App\repositories\modulos\ComprasRepository())->tieneRubroGastoPersonal()
            ? "(SELECT c.rubro_gasto_personal FROM compras_cabecera c
                WHERE c.id_proveedor = p.id AND c.id_empresa = p.id_empresa AND c.eliminado = false
                  AND c.rubro_gasto_personal IS NOT NULL
                ORDER BY c.fecha_emision DESC, c.id DESC LIMIT 1)"
            : 'NULL::varchar';
        $sql = "SELECT p.id, p.razon_social AS nombre, p.identificacion,
                       p.tipo_id_proveedor AS tipo_id, p.email, p.plazo,
                       p.direccion, p.telefono,
                       p.relacionado, p.unidad_tiempo,
                       COALESCE(icv.nombre, '') AS tipo_id_nombre,
                       {$ultimoRubro} AS ultimo_rubro
                FROM proveedores p
                LEFT JOIN identificador_comprador_vendedor icv ON icv.codigo = p.tipo_id_proveedor
                WHERE p.id_empresa = ? AND p.eliminado = false
                  AND (p.razon_social ILIKE ? OR p.identificacion ILIKE ?)
                ORDER BY p.razon_social ASC
                LIMIT 20";

        $st = $db->prepare($sql);
        $st->execute([$idEmpresa, "%$buscar%", "%$buscar%"]);
        echo json_encode(['ok' => true, 'data' => $st->fetchAll(\PDO::FETCH_ASSOC)]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRODUCTOS AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getProductosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? '');

        $repo   = new \App\repositories\modulos\ProductoRepository();
        // Filtrar para mostrar solo productos que permiten 'compra'
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, 'compra', true);
        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RETENCIONES AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getRetencionesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $tipoImpuesto = strtoupper(trim($_GET['tipo'] ?? ''));
        $buscar       = trim($_GET['q'] ?? '');

        $data = $this->repository->getRetencionesDisponibles($tipoImpuesto, $buscar);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    /**
     * Catálogo de comprobantes acotado a TIPOS_COMPROBANTE_MODAL, en el orden
     * en que se declara la constante (no el alfabético del catálogo).
     */
    private function getTiposComprobanteModal(): array
    {
        $todos = (new \App\models\ComprobanteAutorizado())->getAll();
        $porCodigo = [];
        foreach ($todos as $t) {
            $porCodigo[(string) $t['codigo_comprobante']] = $t;
        }

        $lista = [];
        foreach (self::TIPOS_COMPROBANTE_MODAL as $cod) {
            if (isset($porCodigo[$cod])) {
                $lista[] = $porCodigo[$cod];
            }
        }
        return $lista;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SUSTENTOS AJAX
    // ─────────────────────────────────────────────────────────────────────────
    public function getSustentosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $tipoComprobante = trim($_GET['tipo'] ?? '');
        $sustentoModel = new \App\models\SustentoTributario();

        if ($tipoComprobante === '') {
            $data = $sustentoModel->getAll();
        } else {
            $data = $sustentoModel->getPorTipoComprobante($tipoComprobante);
        }

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CUENTAS PLAN AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getCuentasPlanAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar    = trim($_GET['q'] ?? '');

        $data = $this->repository->getCuentasPlan($idEmpresa, $buscar);
        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ASIENTO AUTOMÁTICO AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getAsientoAutomaticoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $data = json_decode($_POST['data'] ?? '{}', true) ?? [];
            $data['id_empresa'] = (int) $_SESSION['id_empresa'];
            $data['id_usuario'] = (int) $_SESSION['id_usuario'];

            $asiento = $this->service->generarAsientoAutomatico(0, $data);
            echo json_encode(['ok' => true, 'asiento' => $asiento]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SECUENCIAL RETENCIÓN AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getSecuencialRetencionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        $secuencialService = new \App\Services\SecuencialService();
        $res = $secuencialService->obtenerSiguienteSecuencial($idPunto, 'Retenciones de compras');

        echo json_encode(array_merge(['ok' => true], $res));
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ESTABLECIMEINTOS / PUNTOS AJAX
    // ─────────────────────────────────────────────────────────────────────────

    public function getEstablecimientosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $empresaModel     = new Empresa();
        $establecimientos = $empresaModel->getEstablecimientos((int)$_SESSION['id_empresa']);
        echo json_encode(['ok' => true, 'data' => $establecimientos]);
        exit;
    }

    public function getPuntosEmisionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEst        = (int) ($_GET['id_establecimiento'] ?? 0);
        $empresaModel = new Empresa();
        $puntos       = $empresaModel->getPuntosEmision($idEst);
        echo json_encode(['ok' => true, 'data' => $puntos]);
        exit;
    }

    public function procesarInventarioAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $data = json_decode($_POST['data'] ?? '{}', true) ?? [];
            $idCompra = (int)($data['id_compra'] ?? 0);
            $items    = $data['items'] ?? [];
            $idEmpresa = (int)$_SESSION['id_empresa'];
            $idUsuario = (int)$_SESSION['id_usuario'];

            if (!$idCompra || empty($items)) {
                throw new \Exception('Datos insuficientes para procesar inventario.');
            }

            $this->bloquearSiPendienteAprobacion($idCompra, $idEmpresa);

            // Obtener datos de cabecera para las observaciones
            $db = \App\core\Database::getConnection();
            $sqlCab = "SELECT c.establecimiento_prov, c.punto_emision_prov, c.secuencial_prov, c.tipo_comprobante,
                              p.razon_social AS proveedor_nombre
                       FROM compras_cabecera c
                       JOIN proveedores p ON c.id_proveedor = p.id
                       WHERE c.id = ? AND c.id_empresa = ? AND c.eliminado = false";
            $stCab = $db->prepare($sqlCab);
            $stCab->execute([$idCompra, $idEmpresa]);
            $cab = $stCab->fetch();
            if (!$cab) {
                throw new \Exception('Compra no encontrada.');
            }

            // Nota de crédito de compra (tipo 04): los productos se devuelven al proveedor, así
            // que SALEN del inventario (en vez de entrar) con referencia_tipo 'nota_credito_compra'.
            $esNotaCredito = (string)($cab['tipo_comprobante'] ?? '') === '04';
            $refTipo       = $esNotaCredito ? 'nota_credito_compra' : 'compra';

            $numeroDoc = ($cab['establecimiento_prov'] ?? '000') . '-' . ($cab['punto_emision_prov'] ?? '000') . '-' . ($cab['secuencial_prov'] ?? $idCompra);
            $obsBase = ($esNotaCredito ? "Salida por Nota de Crédito de Compra #" : "Ingreso por Compra #")
                . $numeroDoc . " - " . ($cab['proveedor_nombre'] ?? '');

            $invRepo = new \App\repositories\modulos\InventarioRepository();
            $invSrv  = new \App\Services\modulos\InventarioService($invRepo, new \App\Services\LogSistemaService());

            $db->beginTransaction();
            error_log("INICIO PROCESAR INVENTARIO: Empresa $idEmpresa, Usuario $idUsuario, Compra $idCompra");

            // Guardado único (CLAUDE.md §8): un reintento tras "Error de conexión" (el servidor sí
            // registró, se perdió la respuesta) o un POST repetido traen la misma clave y no
            // vuelven a ingresar la mercadería. Antes cada reintento creaba otra entrada.
            $guardado  = new \App\Services\GuardadoUnicoService();
            $tokenInv  = $_POST['token_guardado'] ?? '';
            if ($guardado->previo($tokenInv, $idEmpresa, 'compras_inventario')) {
                $db->rollBack();
                echo json_encode(['ok' => true, 'mensaje' => 'Ese envío a inventario ya estaba registrado; no se volvió a ingresar.']);
                exit;
            }

            $processedCount = 0;
            foreach ($items as $item) {
                $idDetalle = (int)($item['id_detalle'] ?? 0);
                if ($idDetalle <= 0) {
                    throw new \Exception("ID de detalle de compra inválido.");
                }

                // 1. Obtener datos del detalle de compra
                $sqlDet = "SELECT cd.cantidad, cd.descripcion AS descripcion_original, 
                                  cd.codigo_principal, c.id_proveedor
                           FROM compras_detalle cd
                           JOIN compras_cabecera c ON cd.id_compra = c.id
                           WHERE cd.id = ? AND cd.id_compra = ?";
                $stDet = $db->prepare($sqlDet);
                $stDet->execute([$idDetalle, $idCompra]);
                $det = $stDet->fetch();

                if (!$det) throw new \Exception("Detalle de compra #{$idDetalle} no encontrado.");

                $idProducto = (int)$item['id_producto'];

                if ($idProducto <= 0) {
                    throw new \Exception("El ítem '{$det['descripcion_original']}' debe estar vinculado a un producto del catálogo.");
                }

                // Obtener nombre para mensajes
                $sqlProd = "SELECT nombre, id_medida FROM productos WHERE id = ? AND id_empresa = ?";
                $stProd = $db->prepare($sqlProd);
                $stProd->execute([$idProducto, $idEmpresa]);
                $prodRow = $stProd->fetch(\PDO::FETCH_ASSOC) ?: [];
                $nombreAMostrar = ($prodRow['nombre'] ?? '') ?: $det['descripcion_original'];

                // 2. Validaciones básicas y de configuración
                $cantEnviar = (float)$item['cantidad'];
                if ($cantEnviar <= 0) throw new \Exception("La cantidad para '{$nombreAMostrar}' debe ser mayor a 0.");

                if (empty($item['id_medida'])) throw new \Exception("Debe seleccionar una medida para '{$nombreAMostrar}'.");
                if (empty($item['id_bodega'])) throw new \Exception("Debe seleccionar una bodega para '{$nombreAMostrar}'.");

                // Lote, Caducidad y NUP son OPCIONALES en este flujo (envío a inventario desde
                // una compra). Los switches obligatorio_lotes / obligatorio_caducidad /
                // obligatorio_nup del establecimiento aplican a la FACTURACIÓN (salida), donde el
                // usuario elige de qué lote/serial sale la mercadería; al ingresar la compra el
                // documento del proveedor muchas veces no trae ese dato y exigirlo bloqueaba el
                // ingreso incluso en productos que no manejan lotes ni seriales.

                // 3. Ya NO se valida "no exceder lo comprado": cd.cantidad no distingue unidad de
                // medida (p. ej. "4" puede ser 4 cajas) y compararla en crudo contra lo que se
                // procesa en unidades del producto daba falsos positivos. Queda a criterio del
                // usuario la cantidad que ingresa al procesar el inventario.

                // 3.1 Medida distinta a la del producto (p. ej. 10 CAJA X100 de un producto que
                // se lleva por UNIDAD): entra en la unidad del producto — 1000 unidades — y el
                // costo se reparte para que el total no cambie (15,00 la caja → 0,15 c/u).
                // Misma conversión que la salida por venta (InventarioService).
                $medVal     = !empty($item['id_medida']) ? (int)$item['id_medida'] : null;
                $costoUnit  = (float)$item['costo'];
                $costoTotal = round($cantEnviar * $costoUnit, 2);
                $obsItem    = $obsBase . " (Item: " . $idDetalle . ")";
                $conv = $invSrv->cantidadEnUnidadProducto(
                    $cantEnviar,
                    $medVal,
                    !empty($prodRow['id_medida']) ? (int)$prodRow['id_medida'] : null,
                    $idEmpresa
                );
                if ($conv['convertida']) {
                    $fmt = static fn(float $n): string => rtrim(rtrim(number_format($n, 6, '.', ''), '0'), '.');
                    $obsItem  .= " ({$fmt($cantEnviar)} {$conv['unidad_linea']} = {$fmt($conv['cantidad'])})";
                    $costoUnit = round($costoUnit * $cantEnviar / $conv['cantidad'], 6);
                    $cantEnviar = $conv['cantidad'];
                    $medVal    = (int)$prodRow['id_medida'];
                }

                // 4. Bloquear producto/bodega y calcular stock actual (en vivo, desde el Kardex)
                // para trazabilidad. El lock evita que dos compras procesándose a la vez
                // (o una compra + otro movimiento) del mismo producto/bodega lean el mismo
                // stock de partida y una sobreescriba el resultado de la otra en el caché.
                $idBodegaItem = (int)$item['id_bodega'];
                $invRepo->lockStock($idProducto, $idBodegaItem, $idEmpresa);
                $stockAnt = $invRepo->getStockActual($idProducto, $idBodegaItem, $idEmpresa);
                $stockPost = $esNotaCredito ? $stockAnt - $cantEnviar : $stockAnt + $cantEnviar;

                // No se puede devolver al proveedor lo que no hay en la bodega (el saldo ya
                // se leyó con el candado tomado, así que es el real en este momento).
                if ($esNotaCredito && $stockPost < -0.0001) {
                    throw new \Exception("Stock insuficiente de '{$nombreAMostrar}' en la bodega elegida para registrar la salida. Disponible: {$stockAnt}, requerido: {$cantEnviar}.");
                }

                // 5. Registrar movimiento en Kardex vía el Repository (no SQL directo):
                // tipo_ambiente se toma del ambiente actual de la empresa; el listado
                // del kardex filtra por él y, con el DEFAULT ('1'), las entradas de una
                // empresa en producción ('2') quedaban invisibles en Inventario.
                $loteVal = !empty($item['lote']) ? $item['lote'] : null;
                $cadVal  = !empty($item['caducidad']) ? $item['caducidad'] : null;
                $nupVal  = !empty($item['nup']) ? $item['nup'] : null;

                $idKardex = $invRepo->registrarMovimiento([
                    'id_empresa'      => $idEmpresa,
                    'id_producto'     => $idProducto,
                    'id_bodega'       => $idBodegaItem,
                    'tipo_movimiento' => $esNotaCredito ? 'salida' : 'entrada',
                    'referencia_tipo' => $refTipo,
                    'referencia_id'   => $idDetalle,
                    // Las salidas se guardan en negativo (mismo criterio que la venta).
                    'cantidad'        => $esNotaCredito ? -$cantEnviar : $cantEnviar,
                    'costo_unitario'  => $costoUnit,
                    'costo_total'     => $costoTotal,
                    'stock_anterior'  => $stockAnt,
                    'stock_posterior' => $stockPost,
                    'numero_lote'     => $loteVal,
                    'fecha_caducidad' => $cadVal,
                    'nup'             => $nupVal,
                    'id_medida'       => $medVal,
                    'observaciones'   => $obsItem,
                    'id_usuario'      => $idUsuario,
                ]);
                error_log("KARDEX INSERTADO: ID $idKardex, Producto $idProducto, Cantidad $cantEnviar");

                // 6. Actualizar stock en productos_bodegas (Caché)
                $invRepo->actualizarStock($idProducto, $idBodegaItem, $idEmpresa, $stockPost, $idUsuario);

                // 7. Vincular permanentemente el producto en el detalle de la compra
                $sqlUpd = "UPDATE compras_detalle SET id_producto = ? WHERE id = ?";
                $stUpd = $db->prepare($sqlUpd);
                $stUpd->execute([$idProducto, $idDetalle]);

                // 8. Registro de Auditoría (Log)
                $sqlLog = "INSERT INTO log_sistema (id_usuario, id_empresa, accion, tabla_afectada, id_registro, datos_nuevos, created_at, ip_usuario)
                           VALUES (?, ?, ?, 'inventario_kardex', ?, ?, CURRENT_TIMESTAMP, ?)";
                $stLog = $db->prepare($sqlLog);
                $datosLog = json_encode([
                    'id_producto' => $idProducto,
                    'cantidad'    => $cantEnviar,
                    'bodega'      => (int)$item['id_bodega'],
                    'referencia'  => ($esNotaCredito ? "Nota de crédito de compra #" : "Compra #") . "{$idCompra} - Item {$idDetalle}"
                ]);
                $ipUser = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                $stLog->execute([$idUsuario, $idEmpresa, $esNotaCredito ? 'SALIDA_INVENTARIO_NC_COMPRA' : 'INGRESO_INVENTARIO_COMPRA', $idKardex, $datosLog, $ipUser]);

                // Homologación automática
                if (!empty($det['codigo_principal']) && $idProducto > 0) {
                    $homologModel = new \App\models\ProductoHomologacion();
                    $homologModel->guardarVinculacion($idEmpresa, (int)$det['id_proveedor'], (string)$det['codigo_principal'], $idProducto, $idUsuario, (string)$det['descripcion_original']);
                }
                $processedCount++;
            }

            $guardado->registrar($tokenInv, $idEmpresa, 'compras_inventario', $idCompra, null, $idUsuario);
            $db->commit();
            error_log("COMMIT REALIZADO: Procesados $processedCount");
            
            // Verificar persistencia real sin usar caché de consulta
            if ($processedCount > 0 && isset($idKardex)) {
                $stCheck = $db->prepare("SELECT id, id_empresa, referencia_tipo, referencia_id FROM inventario_kardex WHERE id = ?");
                $stCheck->execute([$idKardex]);
                $check = $stCheck->fetch(\PDO::FETCH_ASSOC);
                error_log("VERIFICACION POST-COMMIT (ID $idKardex): " . json_encode($check));
            }

            if ($processedCount === 0) {
                throw new \Exception("No se seleccionó ningún ítem válido para procesar o todos ya estaban ingresados.");
            }

            echo json_encode([
                'ok' => true,
                'mensaje' => $esNotaCredito
                    ? "Inventario procesado con éxito. Se registraron {$processedCount} salidas por la nota de crédito."
                    : "Inventario procesado con éxito. Se han registrado {$processedCount} movimientos."
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminarMovimientoInventarioAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');
        try {
            $idMov = (int)($_POST['id'] ?? 0);
            $idEmpresa = (int)$_SESSION['id_empresa'];
            $idUsuario = (int)$_SESSION['id_usuario'];

            if (!$idMov) throw new \Exception('ID de movimiento requerido.');

            $invRepo = new \App\repositories\modulos\InventarioRepository();
            $invSrv = new \App\Services\modulos\InventarioService($invRepo, new \App\Services\LogSistemaService());

            // Eliminamos ignorando la restricción manual porque es una acción controlada desde el módulo de origen
            $invSrv->eliminarMovimiento($idMov, $idEmpresa, $idUsuario, true);

            echo json_encode(['ok' => true, 'mensaje' => 'Movimiento eliminado correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getInventarioStatusAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $idCompra = (int)($_GET['id_compra'] ?? 0);
            $idEmpresa = (int)$_SESSION['id_empresa'];

            if (!$idCompra) {
                throw new \Exception('ID de compra requerido.');
            }

            $sql = "SELECT k.*, p.nombre AS producto_nombre, p.codigo AS producto_codigo, 
                           b.nombre AS bodega_nombre, um.abreviatura AS medida_abreviatura
                    FROM inventario_kardex k
                    LEFT JOIN productos p ON k.id_producto = p.id
                    LEFT JOIN bodegas b ON k.id_bodega = b.id
                    LEFT JOIN unidades_medida um ON k.id_medida = um.id
                    JOIN compras_detalle d ON k.referencia_id = d.id AND k.referencia_tipo IN ('compra', 'nota_credito_compra')
                    WHERE d.id_compra = ? AND k.id_empresa = ? AND k.eliminado = false
                    ORDER BY k.id ASC";
            $db = \App\core\Database::getConnection();
            $st = $db->prepare($sql);
            $st->execute([$idCompra, $idEmpresa]);
            $movs = $st->fetchAll(\PDO::FETCH_ASSOC);


            echo json_encode(['ok' => true, 'data' => $movs]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getHomologacionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa  = (int) ($_SESSION['id_empresa'] ?? 0);
            $idProv     = (int) ($_GET['id_proveedor'] ?? 0);
            $codigoProv = trim($_GET['codigo_proveedor'] ?? '');

            if ($idProv <= 0 || $codigoProv === '') {
                echo json_encode(['ok' => true, 'data' => null]);
                exit;
            }

            $homModel = new \App\models\ProductoHomologacion();
            $idProducto = $homModel->getVinculacion($idEmpresa, $idProv, $codigoProv);

            if ($idProducto) {
                // Obtener datos del producto para el frontend
                $db = \App\core\Database::getConnection();
                $sql = "SELECT p.id, p.nombre, p.codigo, p.costo_producto as costo, p.id_medida, um.id_tipo AS id_tipo_medida 
                        FROM productos p 
                        LEFT JOIN unidades_medida um ON um.id = p.id_medida
                        WHERE p.id = ? AND p.eliminado = false";
                $st = $db->prepare($sql);
                $st->execute([$idProducto]);
                $producto = $st->fetch();
                echo json_encode(['ok' => true, 'data' => $producto]);
            } else {
                echo json_encode(['ok' => true, 'data' => null]);
            }
        } catch (\Exception $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }
    public function guardarVinculacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int)$_SESSION['id_empresa'];
            $idUsuario = (int)$_SESSION['id_usuario'];
            $idProv    = (int)($_POST['id_proveedor'] ?? 0);
            $codigoProv = trim($_POST['codigo_proveedor'] ?? '');
            $idProd    = (int)($_POST['id_producto'] ?? 0);
            $desc      = trim($_POST['descripcion'] ?? '');

            if (!$idProv || $codigoProv === '' || !$idProd) {
                throw new \Exception('Datos insuficientes para guardar vinculación.');
            }

            $homologModel = new \App\models\ProductoHomologacion();
            $homologModel->guardarVinculacion($idEmpresa, $idProv, $codigoProv, $idProd, $idUsuario, $desc);

            echo json_encode(['ok' => true, 'mensaje' => 'Vinculación guardada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Quita la vinculación (homologación) de un código de proveedor con un producto del
     * catálogo, para permitir corregirla desde la pestaña Inventario de la compra cuando
     * el usuario se equivocó al vincular. Solo aplica a líneas aún NO procesadas a
     * inventario (esa validación la hace el frontend antes de mostrar el botón); el
     * id_producto ya persistido en compras_detalle/inventario_kardex de líneas procesadas
     * no se toca.
     */
    public function eliminarVinculacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        try {
            $idEmpresa = (int)$_SESSION['id_empresa'];
            $idUsuario = (int)$_SESSION['id_usuario'];
            $idProv    = (int)($_POST['id_proveedor'] ?? 0);
            $codigoProv = trim($_POST['codigo_proveedor'] ?? '');

            if (!$idProv || $codigoProv === '') {
                throw new \Exception('Datos insuficientes para quitar la vinculación.');
            }

            $homologModel = new \App\models\ProductoHomologacion();
            $ok = $homologModel->eliminarVinculacion($idEmpresa, $idProv, $codigoProv, $idUsuario);

            if ($ok) {
                (new \App\Services\LogSistemaService())->registrar(
                    $idUsuario,
                    $idEmpresa,
                    'eliminar',
                    'productos_homologacion',
                    null,
                    ['id_proveedor' => $idProv, 'codigo_proveedor' => $codigoProv],
                    ['eliminado' => true]
                );
            }

            echo json_encode(['ok' => true, 'mensaje' => 'Vinculación eliminada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Libera el candado de la sesión PHP (lectura de $_SESSION sigue disponible). */
    private function liberarSesion(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
