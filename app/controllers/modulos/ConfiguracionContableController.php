<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\AsientoProgramadoRepository;
use App\repositories\modulos\OpcionIngresoEgresoRepository;
use App\repositories\modulos\FormaPagoRepository;
use App\Services\modulos\AsientoProgramadoService;
use App\Services\modulos\AsientosTipoService;
use App\core\Database;
use PDO;

class ConfiguracionContableController extends BaseModuloController
{
    private AsientoProgramadoRepository $repository;
    private AsientoProgramadoService $service;
    private ?\App\Services\modulos\FormaPagoService $formaPagoService = null;
    private ?\App\Services\modulos\OpcionIngresoEgresoService $opcionService = null;
    private const RUTA_MODULO = 'modulos/configuracion-contable';

    public function __construct()
    {
        parent::__construct();
        $this->repository = new AsientoProgramadoRepository();
        $this->service = new AsientoProgramadoService();
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    /**
     * Las cuentas de Producción se configuran solo si la empresa tiene el módulo (algún submódulo
     * asignado) y el usuario puede ver alguno de sus submódulos (nivel 3: basta con la empresa).
     */
    private function tieneAccesoProduccion(): bool
    {
        // Nivel 3 siempre (no necesita modulos_asignados); si la empresa no usa Producción, ya lo
        // quita tiposAsientoSinUso().
        if ((int) ($_SESSION['nivel'] ?? 1) >= 3) {
            return true;
        }
        $rutas = \App\Services\modulos\ProduccionConfiguracionService::RUTAS;
        if (!$this->repository->empresaTieneRutas((int) $_SESSION['id_empresa'], $rutas)) {
            return false;
        }
        foreach ($rutas as $ruta) {
            if (!empty(\App\Helpers\Permisos::porRuta($ruta)['ver'])) {
                return true;
            }
        }
        return false;
    }

    /** Tipos de asiento del selector de la pantalla y secciones que se pueden abrir desde un enlace. */
    private const TIPOS_ABRIR = [
        'ventas_factura', 'factura_reembolso', 'recibos_venta', 'consignacion_venta', 'adquisiciones_compras',
        'adquisiciones_importacion', 'retenciones_venta', 'retenciones_compra', 'ingresos_egresos', 'cobros_pagos',
        'nomina', 'cierre_ejercicio', 'activos_fijos_alta', 'activos_fijos_depreciacion', 'suscripciones_devengo',
        'ajuste_inventario', 'produccion',
    ];
    private const SECCIONES_ABRIR = ['general', 'cliente', 'proveedor', 'empleado', 'ingresos', 'egresos', 'cobros', 'pagos'];

    /**
     * Entrada con destino (p. ej. desde Configuración de Producción): deja en sesión qué tipo de asiento y
     * qué sección abrir, y el JS navega a la URL limpia (`modulos/configuracion-contable`, sin
     * parámetros). index() lo lee y lo borra. Mismo patrón que TallerTableroController::entrarAjax().
     */
    public function entrarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json; charset=utf-8');

        $tipo    = trim((string) ($_POST['tipo'] ?? ''));
        $seccion = trim((string) ($_POST['seccion'] ?? 'general'));
        if (!in_array($tipo, self::TIPOS_ABRIR, true)) {
            echo json_encode(['ok' => false, 'error' => 'Tipo de asiento no válido.']);
            exit;
        }
        if (!in_array($seccion, self::SECCIONES_ABRIR, true)) {
            $seccion = 'general';
        }

        $_SESSION['config_contable_abrir'] = ['tipo' => $tipo, 'seccion' => $seccion];
        echo json_encode(['ok' => true]);
        exit;
    }

    public function index(): void
    {
        $this->requireLeer();

        $perm      = $this->getPermisos();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);

        $buscar   = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $ordenCol = trim($_GET['sort'] ?? $_POST['sort'] ?? $prefsVista['__ordenCol__'] ?? 'id');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $_POST['dir'] ?? $prefsVista['__ordenDir__'] ?? 'ASC'));
        $perPage = $this->porPagina();

        $result = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir);
        $rows   = $result['rows'];
        $total  = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        // Cargar los asientos tipo base de manera global
        $asientoTipoService = new AsientosTipoService();
        $asientosTipo = $asientoTipoService->getListado('', 1, 200, 'codigo', 'ASC')['rows'];

        // Sección a abrir al llegar desde el aviso de asientos pendientes (ver entrarAjax()). Es de
        // un solo uso: se borra al leerla para que recargar la página no la vuelva a abrir.
        $abrirSeccion = $_SESSION['config_contable_abrir'] ?? null;
        unset($_SESSION['config_contable_abrir']);

        // Tipos de asiento cuyos módulos están todos apagados en «Módulos que contabilizan»: no se
        // listan en el selector (no generan asientos, no hay nada que configurar).
        try {
            $tiposInactivos = \App\Services\modulos\ContabilidadInterruptorService::crear()->tiposAsientoInactivos($idEmpresa);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $tiposInactivos = [];
        }

        // Tipos de asiento que la empresa no usa (sin registros en su módulo y sin cuentas): no
        // se listan en el selector. El que se pide abrir desde el aviso se muestra igual.
        try {
            $tiposSinUso = $this->service->tiposAsientoSinUso($idEmpresa);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $tiposSinUso = [];
        }
        if (is_array($abrirSeccion) && !empty($abrirSeccion['tipo'])) {
            $tiposSinUso = array_values(array_diff($tiposSinUso, [$abrirSeccion['tipo']]));
        }
        // «Producción» solo para quien tiene acceso a algún submódulo de Producción (nivel 3 siempre).
        if (!$this->tieneAccesoProduccion()) {
            $tiposSinUso[] = 'produccion';
        }

        $this->viewWithLayout('layouts.main', 'modulos.configuracion_contable.index', [
            'abrirSeccion' => is_array($abrirSeccion) ? $abrirSeccion : null,
            'tiposInactivos' => $tiposInactivos,
            'tiposSinUso'    => $tiposSinUso,
            'titulo'       => 'Configuración Contable',
            'perm'         => $perm,
            'rutaModulo'   => self::RUTA_MODULO,
            'rows'         => $rows,
            'total'        => $total,
            'page'         => $page,
            'totalPages'   => $totalPages,
            'perPage'      => $perPage,
            'buscar'       => $buscar,
            'ordenCol'     => $ordenCol,
            'ordenDir'     => $ordenDir,
            'vistaConfig'  => $prefsVista,
            'asientosTipo' => $asientosTipo,
            // Asignar categoría/marca desde el aviso de productos sin clasificar: es un cambio al
            // producto, así que lo decide el permiso de actualizar de Productos.
            'puedeClasificarProductos' => !empty(\App\Helpers\Permisos::porRuta('modulos/productos')['actualizar']),
            // Reglas por palabra clave (compras): el acordeón solo aparece con el SQL aplicado.
            'palabraClaveDisponible'   => (new \App\Services\modulos\ReglaPalabraClaveService())->disponible(),
            'fullWidth'    => true,
        ]);
    }

    /** Categorías o marcas de la empresa para el modal «Asignar categoría/marca» (?dimension=). */
    public function opcionesClasificacionAjax(): void
    {
        $this->requireLeer();
        $this->requirePermisoModulo('modulos/productos', 'u');
        try {
            $dimension = (string) ($_GET['dimension'] ?? '');
            $this->json(['ok' => true, 'opciones' => \App\Services\modulos\ProductoClasificacionService::crear()
                ->opciones((int) $_SESSION['id_empresa'], $dimension)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Asigna la categoría o marca a un producto del aviso de productos sin clasificar
     * (POST id_producto, dimension, id_valor). Respeta los registros propios de Productos.
     */
    public function cambiarClasificacionProductoAjax(): void
    {
        $this->requireLeer();
        $this->requirePermisoModulo('modulos/productos', 'u');
        try {
            $permProd = \App\Helpers\Permisos::porRuta('modulos/productos');
            $idUsuario = (int) $_SESSION['id_usuario'];
            $res = \App\Services\modulos\ProductoClasificacionService::crear()->cambiar(
                (int) $_SESSION['id_empresa'],
                $idUsuario,
                empty($permProd['todo']) ? $idUsuario : null,
                (int) ($_POST['id_producto'] ?? 0),
                (string) ($_POST['dimension'] ?? ''),
                (int) ($_POST['id_valor'] ?? 0)
            );
            $this->json(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista(self::RUTA_MODULO);
        $buscar    = trim($_GET['b'] ?? $_POST['b'] ?? '');
        $page      = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
        $ordenCol  = trim($_GET['sort'] ?? $_POST['sort'] ?? $prefsVista['__ordenCol__'] ?? 'id');
        $ordenDir  = strtoupper(trim($_GET['dir'] ?? $_POST['dir'] ?? $prefsVista['__ordenDir__'] ?? 'ASC'));
        $perPage = $this->porPagina();

        $result = $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir);
        $rows   = $result['rows'];
        $total  = $result['total'];
        $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to   = $total > 0 ? min($page * $perPage, $total) : 0;

        $tiposTextos = [
            'ventas_factura' => 'Ventas con Factura',
            'factura_reembolso' => 'Factura de Reembolso',
            'recibos_venta' => 'Ventas con Recibo',
            'consignacion_venta' => 'Consignaciones en Ventas',
            'ajuste_inventario' => 'Ajustes de Inventario',
            'adquisiciones_compras' => 'Adquisiciones de Compras/Servicios',
            'adquisiciones_importacion' => 'Importaciones',
            'retenciones_venta' => 'Retenciones en Venta',
            'retenciones_compra' => 'Retenciones en Compra',
            'ingresos_egresos' => 'Ingresos y Egresos',
            'cobros_pagos' => 'Cobros y Pagos',
            'nomina' => 'Nómina',
            'cierre_ejercicio' => 'Cierre del Ejercicio',
            'declaracion_iva' => 'Declaración de IVA',
            'declaracion_retenciones' => 'Declaración de Retenciones',
            'activos_fijos_alta' => 'Activos Fijos - Alta',
            'activos_fijos_depreciacion' => 'Activos Fijos - Depreciación',
            'suscripciones_devengo' => 'Suscripciones - Devengo',
            'produccion' => 'Producción',
        ];

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="5" class="text-center py-5 text-muted"><i class="bi bi-sliders fs-3 d-block mb-2 text-muted"></i> No se encontraron configuraciones contables.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $conceptoText = $tiposTextos[$r['asiento_tipo_concepto']] ?? ucwords(str_replace('_', ' ', $r['asiento_tipo_concepto']));
                
                $refNombre = 'General (Toda la Empresa)';
                if ($r['tipo_referencia'] === 'cliente' && !empty($r['cliente_nombre'])) {
                    $refNombre = '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 small me-1">Cliente</span> ' . htmlspecialchars($r['cliente_nombre']);
                } elseif ($r['tipo_referencia'] === 'proveedor' && !empty($r['proveedor_nombre'])) {
                    $refNombre = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 small me-1">Proveedor</span> ' . htmlspecialchars($r['proveedor_nombre']);
                } elseif ($r['tipo_referencia'] === 'item_compra' && !empty($r['referencia_texto'])) {
                    $refNombre = '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 small me-1">Ítem compra</span> ' . htmlspecialchars($r['referencia_texto']);
                }

                echo '<tr class="asiento-programado-row" role="button" onclick="ASIENTOPROG_editar(' . $r['id'] . ')">
                        <td class="ps-3 fw-bold" data-col="codigo">' . htmlspecialchars($r['asiento_tipo_codigo']) . '</td>
                        <td data-col="concepto">' . htmlspecialchars($conceptoText) . ' - ' . htmlspecialchars($r['asiento_tipo_referencia']) . '</td>
                        <td data-col="cuenta">' . htmlspecialchars($r['cuenta_codigo']) . ' - ' . htmlspecialchars($r['cuenta_nombre']) . '</td>
                        <td data-col="entidad">' . $refNombre . '</td>
                        <td class="text-center" onclick="event.stopPropagation()">
                            <button type="button" class="btn btn-link text-danger p-0 border-0" onclick="ASIENTOPROG_eliminar(' . $r['id'] . ')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                      </tr>';
            }
        }
        $rowsHtml = ob_get_clean();

        ob_start();
        $prevDisabled = ($page <= 1) ? 'disabled' : '';
        $nextDisabled = ($page >= $totalPages) ? 'disabled' : '';
        echo '<div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" ' . $prevDisabled . ' onclick="cambiarPaginaAjax(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="btn btn-outline-secondary" ' . $nextDisabled . ' onclick="cambiarPaginaAjax(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>
              </div>';
        $paginationHtml = ob_get_clean();

        echo json_encode([
            'ok'         => true,
            'rows'       => $rowsHtml,
            'pagination' => $paginationHtml,
            'info'       => "$from-$to/$total"
        ]);
        exit;
    }

    public function getDetalleAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $id = (int)($_GET['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $data = $this->repository->findByIdAndEmpresa($id, $idEmpresa);

        if (!$data) {
            echo json_encode(['ok' => false, 'error' => 'No se encontró la configuración contable.']);
        } else {
            $entidadNombre = '';
            if (!empty($data['id_referencia']) && !empty($data['tipo_referencia'])) {
                $db = Database::getConnection();
                if ($data['tipo_referencia'] === 'cliente') {
                    $st = $db->prepare("SELECT nombre FROM clientes WHERE id = ? LIMIT 1");
                    $st->execute([$data['id_referencia']]);
                    $entidadNombre = $st->fetchColumn() ?: '';
                } elseif ($data['tipo_referencia'] === 'proveedor') {
                    $st = $db->prepare("SELECT razon_social FROM proveedores WHERE id = ? LIMIT 1");
                    $st->execute([$data['id_referencia']]);
                    $entidadNombre = $st->fetchColumn() ?: '';
                }
            }

            $data['entidad_nombre'] = $entidadNombre;
            echo json_encode(['ok' => true, 'data' => $data]);
        }
        exit;
    }

    public function store(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $data = [
            'id_asiento_tipo'  => (int) ($_POST['id_asiento_tipo'] ?? 0),
            'id_cuenta'        => (int) ($_POST['id_cuenta'] ?? 0),
            'id_referencia'    => !empty($_POST['id_referencia']) ? (int) $_POST['id_referencia'] : null,
            'tipo_referencia'  => !empty($_POST['tipo_referencia']) ? trim($_POST['tipo_referencia']) : null
        ];

        try {
            $id = $this->service->registrar($data, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Configuración contable registrada correctamente.', 'id' => $id]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function update(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id = (int)($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $data = [
            'id_asiento_tipo'  => (int) ($_POST['id_asiento_tipo'] ?? 0),
            'id_cuenta'        => (int) ($_POST['id_cuenta'] ?? 0),
            'id_referencia'    => !empty($_POST['id_referencia']) ? (int) $_POST['id_referencia'] : null,
            'tipo_referencia'  => !empty($_POST['tipo_referencia']) ? trim($_POST['tipo_referencia']) : null
        ];

        try {
            if ($id <= 0) {
                throw new \Exception('ID de configuración inválido.');
            }
            $this->service->actualizar($id, $data, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Configuración contable actualizada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function delete(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id = (int)($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            if ($id <= 0) {
                throw new \Exception('ID de configuración inválido.');
            }
            $this->service->eliminar($id, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Configuración contable eliminada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Obtiene todas las reglas de homologación general asociadas a un tipo de asiento
     */
    public function cargarConfiguracionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipoAsiento = trim($_GET['tipo_asiento'] ?? $_POST['tipo_asiento'] ?? '');

        if ($tipoAsiento === '') {
            echo json_encode(['ok' => false, 'error' => 'Tipo de asiento no especificado.']);
            exit;
        }
        if ($tipoAsiento === 'produccion' && !$this->tieneAccesoProduccion()) {
            echo json_encode(['ok' => false, 'error' => 'No tiene acceso al módulo Producción.']);
            exit;
        }

        try {
            // Caso especial: Ingresos y Egresos se arma desde el módulo Opciones de Ingreso/Egreso,
            // separado en dos bloques (ingresos = Haber, egresos = Debe).
            if ($tipoAsiento === 'ingresos_egresos') {
                $ingresos = $this->repository->getReglasOpcionesIngresoEgreso($idEmpresa, 'ingreso');
                $egresos  = $this->repository->getReglasOpcionesIngresoEgreso($idEmpresa, 'egreso');
                $metodo   = $this->repository->getMetodoPreferencia($idEmpresa, $tipoAsiento);
                echo json_encode([
                    'ok'       => true,
                    'modo'     => 'ingresos_egresos',
                    'ingresos' => $ingresos,
                    'egresos'  => $egresos,
                    'metodo'   => $metodo
                ]);
                exit;
            }

            // Caso especial: Cobros y Pagos se arma desde el módulo Formas de Cobros/Pagos,
            // separado en dos bloques (cobros = Debe, pagos = Haber).
            if ($tipoAsiento === 'cobros_pagos') {
                $cobros = $this->repository->getReglasFormasCobrosPagos($idEmpresa, 'cobro');
                $pagos  = $this->repository->getReglasFormasCobrosPagos($idEmpresa, 'pago');
                $metodo = $this->repository->getMetodoPreferencia($idEmpresa, $tipoAsiento);
                // Cuentas puente de cheques posfechados (conceptos de asientos_tipo 'cobros_pagos').
                $cheques = $this->repository->getReglasGeneralesPorConcepto($idEmpresa, 'cobros_pagos');
                echo json_encode([
                    'ok'      => true,
                    'modo'    => 'cobros_pagos',
                    'cobros'  => $cobros,
                    'pagos'   => $pagos,
                    'cheques' => $cheques,
                    'metodo'  => $metodo
                ]);
                exit;
            }

            if ($tipoAsiento === 'retenciones_venta') {
                $reglas = $this->repository->getReglasRetencionesVenta($idEmpresa);
            } elseif ($tipoAsiento === 'retenciones_compra') {
                $reglas = $this->repository->getReglasRetencionesCompra($idEmpresa);
            } else {
                $reglas = $this->repository->anotarConceptosOpcionales(
                    $this->repository->getReglasGeneralesPorConcepto($idEmpresa, $tipoAsiento)
                );

                // Aumentar reglas específicas para las tarifas de IVA por concepto
                if ($tipoAsiento === 'ventas_factura') {
                    $reglasIva = $this->repository->getReglasIvaVentas($idEmpresa);
                    $reglas = array_merge($reglas, $reglasIva);
                } elseif ($tipoAsiento === 'adquisiciones_compras') {
                    // IVA crédito tributario por tarifa (espejo de ventas, cuenta de activo)
                    $reglasIva = $this->repository->getReglasIvaCompras($idEmpresa);
                    $reglas = array_merge($reglas, $reglasIva);
                } elseif ($tipoAsiento === 'recibos_venta') {
                    // Catálogo de IVA propio de Recibos de Venta (independiente de ventas_factura)
                    $reglasIva = $this->repository->getReglasIvaRecibosVenta($idEmpresa);
                    $reglas = array_merge($reglas, $reglasIva);
                }
            }

            $metodo = $this->repository->getMetodoPreferencia($idEmpresa, $tipoAsiento);
            $resp = ['ok' => true, 'data' => $reglas, 'metodo' => $metodo];
            // Si este tipo se contabiliza por categoría o por marca: productos/servicios sin ella asignada.
            $resp['sin_clasificacion'] = $this->repository->getProductosSinClasificacion($idEmpresa, $tipoAsiento, 100);
            echo json_encode($resp);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Registra o actualiza al vuelo una regla general de cuenta contable
     */
    public function guardarReglaGeneralAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idAsientoTipo = (int) ($_POST['id_asiento_tipo'] ?? 0);
        $idCuenta = (int) ($_POST['id_cuenta'] ?? 0);
        
        $tipoReferencia = trim($_POST['tipo_referencia'] ?? '');
        $idReferencia = (int) ($_POST['id_referencia'] ?? 0);

        if ($idCuenta <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Parámetro incompleto o cuenta contable inválida.']);
            exit;
        }

        try {
            if ($tipoReferencia === 'iva_ventas_factura' || $tipoReferencia === 'iva_compras_factura' || $tipoReferencia === 'iva_recibos_venta') {
                if ($idReferencia <= 0) {
                    echo json_encode(['ok' => false, 'error' => 'ID de referencia de tarifa inválido.']);
                    exit;
                }
                // Verificar si ya existe una regla para este IVA (ventas o compras) según tarifa
                $db = Database::getConnection();
                $stCheck = $db->prepare("SELECT id FROM asientos_programados
                                         WHERE id_empresa = ? AND id_referencia = ? AND tipo_referencia = ? AND eliminado = false LIMIT 1");
                $stCheck->execute([$idEmpresa, $idReferencia, $tipoReferencia]);
                $idExistente = $stCheck->fetchColumn();

                if ($idExistente) {
                    $dataUpdate = [
                        'id_asiento_tipo' => 0,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idReferencia,
                        'tipo_referencia' => $tipoReferencia,
                        'updated_by'      => $idUsuario
                    ];
                    $this->service->actualizar((int)$idExistente, $dataUpdate, $idEmpresa, $idUsuario);
                    $idProgramado = (int)$idExistente;
                    $msg = 'Configuración contable actualizada correctamente.';
                } else {
                    $dataInsert = [
                        'id_asiento_tipo' => 0,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idReferencia,
                        'tipo_referencia' => $tipoReferencia
                    ];
                    $idProgramado = $this->service->registrar($dataInsert, $idEmpresa, $idUsuario);
                    $msg = 'Configuración contable registrada correctamente.';
                }
            } elseif (in_array($tipoReferencia, ['retenciones_venta_debe', 'retenciones_venta_haber', 'retenciones_compra_debe', 'retenciones_compra_haber'], true)) {
                if ($idReferencia <= 0) {
                    echo json_encode(['ok' => false, 'error' => 'ID de referencia de retención SRI inválido.']);
                    exit;
                }
                // Verificar si ya existe una regla para esta retención (venta/compra, según tipo Debe o Haber)
                $db = Database::getConnection();
                $stCheck = $db->prepare("SELECT id FROM asientos_programados 
                                         WHERE id_empresa = ? AND id_referencia = ? AND tipo_referencia = ? AND eliminado = false");
                $stCheck->execute([$idEmpresa, $idReferencia, $tipoReferencia]);
                $idProgramado = $stCheck->fetchColumn();

                if ($idProgramado) {
                    $dataUpdate = [
                        'id_asiento_tipo' => 0,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idReferencia,
                        'tipo_referencia' => $tipoReferencia,
                        'updated_by'      => $idUsuario
                    ];
                    $this->service->actualizar((int)$idProgramado, $dataUpdate, $idEmpresa, $idUsuario);
                    $idProgramado = (int)$idProgramado;
                    $msg = 'Configuración contable de retención actualizada.';
                } else {
                    $dataInsert = [
                        'id_asiento_tipo' => 0,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idReferencia,
                        'tipo_referencia' => $tipoReferencia
                    ];
                    $idProgramado = $this->service->registrar($dataInsert, $idEmpresa, $idUsuario);
                    $msg = 'Configuración contable de retención registrada.';
                }
            } else {
                if ($idAsientoTipo <= 0) {
                    echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos o cuenta contable inválida.']);
                    exit;
                }
                // Verificar si ya existe una regla general para este id_asiento_tipo
                $reglaExistente = $this->repository->getReglaGeneralPorAsientoTipo($idEmpresa, $idAsientoTipo);

                if ($reglaExistente) {
                    // Actualizar
                    $dataUpdate = [
                        'id_asiento_tipo' => $idAsientoTipo,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idAsientoTipo,
                        'tipo_referencia' => 'asientos tipo',
                        'updated_by'      => $idUsuario
                    ];
                    $this->service->actualizar((int)$reglaExistente['id'], $dataUpdate, $idEmpresa, $idUsuario);
                    $idProgramado = $reglaExistente['id'];
                    $msg = 'Configuración contable actualizada correctamente.';
                } else {
                    // Crear nueva
                    $dataInsert = [
                        'id_asiento_tipo' => $idAsientoTipo,
                        'id_cuenta'       => $idCuenta,
                        'id_referencia'   => $idAsientoTipo,
                        'tipo_referencia' => 'asientos tipo'
                    ];
                    $idProgramado = $this->service->registrar($dataInsert, $idEmpresa, $idUsuario);
                    $msg = 'Configuración contable registrada correctamente.';
                }
            }

            echo json_encode(['ok' => true, 'msg' => $msg, 'id_programado' => $idProgramado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Elimina lógicamente una regla de cuenta contable general al vuelo
     */
    public function eliminarReglaGeneralAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idAsientoTipo = (int) ($_POST['id_asiento_tipo'] ?? 0);
        $tipoReferencia = trim($_POST['tipo_referencia'] ?? '');
        $idReferencia = (int) ($_POST['id_referencia'] ?? 0);

        try {
            if ($tipoReferencia === 'iva_ventas_factura' || $tipoReferencia === 'iva_compras_factura' || $tipoReferencia === 'iva_recibos_venta') {
                $db = Database::getConnection();
                $stCheck = $db->prepare("SELECT id FROM asientos_programados
                                         WHERE id_empresa = ? AND id_referencia = ? AND tipo_referencia = ? AND eliminado = false LIMIT 1");
                $stCheck->execute([$idEmpresa, $idReferencia, $tipoReferencia]);
                $reglaExistente = $stCheck->fetch(PDO::FETCH_ASSOC) ?: null;
            } elseif (in_array($tipoReferencia, ['retenciones_venta_debe', 'retenciones_venta_haber', 'retenciones_compra_debe', 'retenciones_compra_haber'], true)) {
                $db = Database::getConnection();
                $stCheck = $db->prepare("SELECT id FROM asientos_programados
                                         WHERE id_empresa = ? AND id_referencia = ? AND tipo_referencia = ? AND eliminado = false LIMIT 1");
                $stCheck->execute([$idEmpresa, $idReferencia, $tipoReferencia]);
                $reglaExistente = $stCheck->fetch(PDO::FETCH_ASSOC) ?: null;
            } else {
                if ($idAsientoTipo <= 0) {
                    echo json_encode(['ok' => false, 'error' => 'Parámetro de regla inválido.']);
                    exit;
                }
                $reglaExistente = $this->repository->getReglaGeneralPorAsientoTipo($idEmpresa, $idAsientoTipo);
            }
            
            if ($reglaExistente) {
                $this->service->eliminar((int)$reglaExistente['id'], $idEmpresa, $idUsuario);
                echo json_encode(['ok' => true, 'msg' => 'Configuración contable eliminada correctamente.']);
            } else {
                echo json_encode(['ok' => true, 'msg' => 'No había ninguna cuenta configurada para esta regla.']);
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Asigna al vuelo la cuenta contable a una opción de Ingreso/Egreso.
     * Se guarda en dos lugares: el módulo de Opciones (id_cuenta_contable) y en asientos_programados.
     */
    public function guardarReglaOpcionAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idOpcion   = (int) ($_POST['id_opcion'] ?? 0);
        $idCuenta   = (int) ($_POST['id_cuenta'] ?? 0);
        $naturaleza = trim($_POST['naturaleza'] ?? '');

        if ($idOpcion <= 0 || $idCuenta <= 0 || !in_array($naturaleza, ['ingreso', 'egreso'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos o inválidos.']);
            exit;
        }

        $tipoReferencia = $naturaleza === 'ingreso' ? 'opcion_ingreso' : 'opcion_egreso';

        // Bandera que envía el propio modal cuando este guardado NACE de aceptar una sugerencia:
        // así el bloque contrario no vuelve a sugerir hacia atrás (evita el ida y vuelta infinito).
        $omitirSugerencia  = !empty($_POST['sin_sugerencia']);
        $naturalezaOpuesta = $naturaleza === 'ingreso' ? 'egreso' : 'ingreso';

        try {
            $opcRepo = new OpcionIngresoEgresoRepository();

            // Conceptos atados a un módulo con contabilización propia (COMPRA, LIQUIDACION,
            // FACTURA_VENTA, RECIBO_VENTA, ROL) ya no aceptan una cuenta propia aquí: su cuenta
            // real se configura en la sección de Adquisiciones/Ventas/Recibos/Nómina de este mismo
            // módulo (ver egresos-compras-cxp-contrapartida-faltante).
            $opcionActual = $opcRepo->getById($idOpcion, $idEmpresa);
            $comportamientoActual = (string) ($opcionActual['comportamiento'] ?? '');
            if ($this->repository->tieneCuentaOficialPorComportamiento($comportamientoActual)) {
                echo json_encode(['ok' => false, 'error' => 'Este concepto toma su cuenta directamente de la configuración del módulo (Adquisiciones/Ventas/Recibos/Nómina) — no se puede asignar una cuenta aparte aquí.']);
                exit;
            }

            // Estado del bloque contrario ANTES de escribir nada: guardar aquí también toca
            // o.id_cuenta_contable, que es la cuenta que el otro bloque muestra por COALESCE,
            // así que después ya no se podría saber qué tenía.
            $contraparteAntes = $omitirSugerencia
                ? null
                : $this->repository->getCuentaVigenteOpcion($idEmpresa, $idOpcion, $naturalezaOpuesta);

            // 1 y 2. Sincronizar la cuenta en los dos lugares donde vive (módulo de Opciones y
            // asiento programado de la naturaleza). La lógica es la misma que aplica el propio
            // módulo de Opciones al guardar, así que vive en su Service.
            $reglaExistente = $this->repository->getReglaPorReferencia($idEmpresa, $idOpcion, $tipoReferencia);
            $this->getOpcionService()->sincronizarCuentaNaturaleza($idEmpresa, $idUsuario, $idOpcion, $naturaleza, $idCuenta);
            $msg = $reglaExistente
                ? 'Cuenta contable actualizada correctamente.'
                : 'Cuenta contable asignada correctamente.';

            // 3. Si la opción es de anticipo (cliente/proveedor), propagar la misma cuenta a la
            //    forma de Cobro/Pago de anticipo correspondiente, si aún no tiene cuenta asignada.
            if ($comportamientoActual !== '') {
                $this->propagarCuentaAnticipoAFormas($idEmpresa, $idUsuario, $comportamientoActual, $idCuenta);
            }

            // 4. Si la MISMA opción también aparece en el bloque contrario (marcada a la vez en
            //    Ingresos y en Egresos) y allí la cuenta no coincide, se propone replicarla.
            $sugerencia = $this->destinosReplicaOpcion($contraparteAntes, $idCuenta, $idOpcion, $naturalezaOpuesta);

            echo json_encode(['ok' => true, 'msg' => $msg, 'sugerencia' => $sugerencia]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Propaga la cuenta de una OPCIÓN de anticipo (Ingresos/Egresos) a la FORMA de anticipo
     * correspondiente (Cobros/Pagos), SOLO si esa forma aún no tiene cuenta contable asignada:
     *   - comportamiento ANTICIPO_CLIENTE  (ingreso) → forma ANTICIPO de cobro (aplica_en INGRESO/AMBAS).
     *   - comportamiento ANTICIPO_PROVEEDOR (egreso)  → forma ANTICIPO de pago  (aplica_en EGRESO/AMBAS).
     * Se guarda en los dos lugares (módulo de Formas + asiento programado), igual que guardarReglaFormaAjax.
     */
    private function propagarCuentaAnticipoAFormas(int $idEmpresa, int $idUsuario, string $comportamiento, int $idCuenta): void
    {
        // La propagación vive en el Service del módulo de Opciones, que también la aplica cuando
        // la cuenta del anticipo se asigna desde su propia pantalla.
        $this->getOpcionService()->propagarCuentaAnticipoAFormas($idEmpresa, $idUsuario, $comportamiento, $idCuenta);
    }

    /**
     * Service del módulo de Formas de Cobros/Pagos: es el dueño de la regla "la cuenta de una
     * forma vive en dos sitios" (cuenta base del módulo + asiento programado del flujo), y
     * este módulo la reutiliza para que ambos lados no puedan divergir.
     */
    private function getFormaPagoService(): \App\Services\modulos\FormaPagoService
    {
        return $this->formaPagoService ??= new \App\Services\modulos\FormaPagoService(new FormaPagoRepository());
    }

    /**
     * Service del módulo de Opciones de Ingreso/Egreso: dueño de la misma regla para los
     * conceptos (cuenta del módulo + asiento programado de la naturaleza).
     */
    private function getOpcionService(): \App\Services\modulos\OpcionIngresoEgresoService
    {
        return $this->opcionService ??= new \App\Services\modulos\OpcionIngresoEgresoService();
    }

    /**
     * Quita la cuenta contable de una opción de Ingreso/Egreso (en ambos lugares).
     */
    public function eliminarReglaOpcionAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idOpcion   = (int) ($_POST['id_opcion'] ?? 0);
        $naturaleza = trim($_POST['naturaleza'] ?? '');

        if ($idOpcion <= 0 || !in_array($naturaleza, ['ingreso', 'egreso'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos o inválidos.']);
            exit;
        }

        try {
            // Limpia la cuenta en los dos lugares: el módulo de Opciones y el asiento programado
            // de la naturaleza (que se elimina lógicamente si existía).
            $this->getOpcionService()->sincronizarCuentaNaturaleza($idEmpresa, $idUsuario, $idOpcion, $naturaleza, null);

            echo json_encode(['ok' => true, 'msg' => 'Cuenta contable desvinculada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Asigna al vuelo la cuenta contable a una forma de Cobro/Pago.
     * Se guarda en dos lugares: el módulo de Formas (id_cuenta_contable) y en asientos_programados.
     */
    public function guardarReglaFormaAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idForma  = (int) ($_POST['id_forma'] ?? 0);
        $idCuenta = (int) ($_POST['id_cuenta'] ?? 0);
        $flujo    = trim($_POST['flujo'] ?? '');

        if ($idForma <= 0 || $idCuenta <= 0 || !in_array($flujo, ['cobro', 'pago'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos o inválidos.']);
            exit;
        }

        $tipoReferencia = $flujo === 'cobro' ? 'forma_cobro' : 'forma_pago';

        // Igual que en Ingresos/Egresos: cuando el guardado nace de aceptar una sugerencia,
        // el bloque contrario no vuelve a sugerir hacia atrás.
        $omitirSugerencia = !empty($_POST['sin_sugerencia']);

        try {
            // Estado ANTES de escribir nada de todas las filas sobre las que tendría sentido
            // replicar esta cuenta: la propia forma en el bloque contrario y las formas hermanas
            // que son la misma cuenta bancaria (ver nota en guardarReglaOpcionAjax).
            $relacionadasAntes = $omitirSugerencia
                ? []
                : $this->repository->getDestinosReplicaForma($idEmpresa, $idForma);

            // 1 y 2. Sincronizar la cuenta en los dos lugares donde vive (módulo de Formas y
            // asiento programado del flujo). La lógica es la misma que aplica el propio módulo
            // de Formas de Cobros/Pagos al guardar, así que vive en su Service.
            $reglaExistente = $this->repository->getReglaPorReferencia($idEmpresa, $idForma, $tipoReferencia);
            $this->getFormaPagoService()->sincronizarCuentaFlujo($idEmpresa, $idUsuario, $idForma, $flujo, $idCuenta);
            $msg = $reglaExistente
                ? 'Cuenta contable actualizada correctamente.'
                : 'Cuenta contable asignada correctamente.';

            // 3. Proponer replicar la cuenta en las demás filas del mismo dinero: la propia forma
            //    en el bloque contrario (aplica_en = AMBAS) y las formas hermanas de la misma
            //    cuenta bancaria, en los dos bloques.
            $sugerencia = $this->destinosReplicaForma($relacionadasAntes, $idForma, $flujo, $idCuenta);

            echo json_encode(['ok' => true, 'msg' => $msg, 'sugerencia' => $sugerencia]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Filas de Cobros/Pagos donde tendría sentido replicar la cuenta recién asignada: la propia
     * forma en el bloque contrario (aplica_en = 'AMBAS') y las formas hermanas que son la misma
     * cuenta bancaria, en los dos bloques. Se descartan la fila que se acaba de guardar y las que
     * ya tienen exactamente esa cuenta, así que una lista vacía significa "no hay nada que sugerir".
     *
     * @param array  $relacionadas Salida de getDestinosReplicaForma(), leída ANTES de guardar.
     * @param int    $idFormaOrigen Forma sobre la que se acaba de asignar la cuenta.
     * @param string $flujoOrigen   'cobro' | 'pago' — la fila que ya quedó guardada.
     * @param int    $idCuenta      Cuenta recién asignada.
     */
    private function destinosReplicaForma(array $relacionadas, int $idFormaOrigen, string $flujoOrigen, int $idCuenta): array
    {
        $destinos = [];

        foreach ($relacionadas as $forma) {
            $idFormaDestino = (int) $forma['id_forma'];
            $aplicaEn       = (string) ($forma['aplica_en'] ?? '');

            foreach (['cobro', 'pago'] as $flujo) {
                // Una forma solo se lista en el bloque que le corresponde por su "Aplica en".
                $seLista = $flujo === 'cobro'
                    ? in_array($aplicaEn, ['INGRESO', 'AMBAS'], true)
                    : in_array($aplicaEn, ['EGRESO', 'AMBAS'], true);
                if (!$seLista) {
                    continue;
                }
                // La fila que originó el guardado ya quedó con la cuenta.
                if ($idFormaDestino === $idFormaOrigen && $flujo === $flujoOrigen) {
                    continue;
                }

                $idCuentaActual = (int) ($flujo === 'cobro' ? ($forma['id_cuenta_cobro'] ?? 0) : ($forma['id_cuenta_pago'] ?? 0));
                if ($idCuentaActual === $idCuenta) {
                    continue; // Ya tiene exactamente la misma cuenta.
                }

                $codigo = $flujo === 'cobro' ? ($forma['cobro_codigo'] ?? null) : ($forma['pago_codigo'] ?? null);
                $nombre = $flujo === 'cobro' ? ($forma['cobro_nombre'] ?? null) : ($forma['pago_nombre'] ?? null);

                $destinos[] = [
                    'id_referencia'   => $idFormaDestino,
                    'selector_valor'  => $flujo,
                    'prefijo'         => $flujo === 'cobro' ? 'forma_cobro' : 'forma_pago',
                    'bloque'          => $flujo === 'cobro' ? 'Cobros' : 'Pagos',
                    'concepto'        => (string) ($forma['concepto'] ?? ''),
                    'cuenta_actual'   => ($idCuentaActual > 0 && $codigo) ? ($codigo . ' - ' . $nombre) : null,
                    'es_misma_forma'  => $idFormaDestino === $idFormaOrigen,
                ];
            }
        }

        return $destinos;
    }

    /**
     * Equivalente para Ingresos/Egresos: la misma opción marcada a la vez en Ingresos y en
     * Egresos. Aquí no hay "hermanas" — las opciones no representan una cuenta bancaria, así que
     * la lista tiene como mucho un destino: la misma opción en el bloque contrario.
     *
     * @param array|null $contraparte Estado del bloque contrario ANTES de guardar.
     */
    private function destinosReplicaOpcion(?array $contraparte, int $idCuenta, int $idOpcion, string $naturalezaOpuesta): array
    {
        if ($contraparte === null || (int) ($contraparte['aplica_ambos'] ?? 0) !== 1) {
            return [];
        }
        if ((int) ($contraparte['activo'] ?? 0) !== 1) {
            return []; // Inactiva: no se lista en el otro bloque.
        }

        $idCuentaActual = (int) ($contraparte['id_cuenta'] ?? 0);
        if ($idCuentaActual === $idCuenta) {
            return []; // Ya tiene exactamente la misma cuenta.
        }

        $cuentaActual = null;
        if ($idCuentaActual > 0 && !empty($contraparte['cuenta_codigo'])) {
            $cuentaActual = $contraparte['cuenta_codigo'] . ' - ' . $contraparte['cuenta_nombre'];
        }

        return [[
            'id_referencia'  => $idOpcion,
            'selector_valor' => $naturalezaOpuesta,
            'prefijo'        => $naturalezaOpuesta === 'ingreso' ? 'opc_ingreso' : 'opc_egreso',
            'bloque'         => $naturalezaOpuesta === 'ingreso' ? 'Ingresos'    : 'Egresos',
            'concepto'       => (string) ($contraparte['concepto'] ?? ''),
            'cuenta_actual'  => $cuentaActual,
            'es_misma_forma' => true,
        ]];
    }

    /**
     * Quita la cuenta contable de una forma de Cobro/Pago (en ambos lugares).
     */
    public function eliminarReglaFormaAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $idForma = (int) ($_POST['id_forma'] ?? 0);
        $flujo   = trim($_POST['flujo'] ?? '');

        if ($idForma <= 0 || !in_array($flujo, ['cobro', 'pago'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos o inválidos.']);
            exit;
        }

        try {
            // Limpia la cuenta en los dos lugares: el módulo de Formas y el asiento programado
            // del flujo (que se elimina lógicamente si existía).
            $this->getFormaPagoService()->sincronizarCuentaFlujo($idEmpresa, $idUsuario, $idForma, $flujo, null);

            echo json_encode(['ok' => true, 'msg' => 'Cuenta contable desvinculada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Busca clientes o proveedores para el autocompletado en el formulario.
     *
     * El texto pasa por FiltrosBusqueda::condicionTexto(), la forma estándar del
     * sistema: todas las palabras escritas, en cualquier orden y sin distinguir
     * tildes. Antes cada rama repetía su propio `ILIKE '%frase%'` con marcadores
     * posicionales, que solo acertaba con la frase pegada y exacta.
     */
    public function searchEntidadesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo      = trim($_GET['tipo'] ?? '');
        $q         = trim($_GET['q'] ?? '');

        if ($q === '') {
            echo json_encode([]);
            exit;
        }

        // tipo => [tabla, columna mostrada como "text", columnas donde se busca,
        //          columnas extra del SELECT]
        $dimensiones = [
            'cliente'   => ['clientes',    'nombre',            ['nombre', 'identificacion'],            ', identificacion'],
            'proveedor' => ['proveedores', 'razon_social',      ['razon_social', 'identificacion'],      ', identificacion'],
            'producto'  => ['productos',   'nombre',            ['nombre', 'codigo'],                    ', codigo'],
            'categoria' => ['categorias',  'nombre',            ['nombre'],                              ''],
            'marca'     => ['marcas',      'nombre',            ['nombre'],                              ''],
            'empleado'  => ['empleados',   'nombres_apellidos', ['nombres_apellidos', 'identificacion'], ', identificacion'],
        ];

        if ($tipo === 'iva') {
            // Catálogo global: no lleva id_empresa ni eliminado.
            $params    = [];
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                ['tarifa', 'porcentaje_iva::text', 'codigo'],
                $q,
                $params,
                'ac'
            );
            $sql = "SELECT codigo::integer AS id, tarifa AS text FROM tarifa_iva
                    WHERE {$condicion}
                    ORDER BY tarifa ASC LIMIT 10";
        } elseif (isset($dimensiones[$tipo])) {
            [$tabla, $colTexto, $colsBusqueda, $extra] = $dimensiones[$tipo];
            $params    = [':e' => $idEmpresa];
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto($colsBusqueda, $q, $params, 'ac');
            $sql = "SELECT id, {$colTexto} AS text{$extra}
                    FROM {$tabla}
                    WHERE id_empresa = :e AND eliminado = false AND {$condicion}
                    ORDER BY {$colTexto} ASC LIMIT 10";
        } else {
            echo json_encode([]);
            exit;
        }

        if ($condicion === '') {
            echo json_encode([]);
            exit;
        }

        $st = Database::getConnection()->prepare($sql);
        $st->execute($params);
        echo json_encode($st->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    /**
     * Lista las entidades de una dimensión (cliente/proveedor/producto/categoría/marca) relevantes para
     * configurar reglas, marcando con "configurado" las que ya tienen cuentas asignadas en esa regla.
     * Proveedor: con compras · Cliente: con ventas · Producto: con movimientos · Categoría/Marca: todas.
     * Acepta `anio` (opcional): restringe el movimiento que hace relevante a la entidad al año elegido
     * en el selector de la vista (proveedor → compras, cliente → ventas, producto → ventas).
     */
    public function getEntidadesDimensionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo   = trim($_GET['tipo'] ?? '');
        $q      = trim($_GET['q'] ?? '');
        $modulo = trim($_GET['modulo'] ?? '');
        $anio   = trim($_GET['anio'] ?? '');
        $anio   = ctype_digit($anio) ? $anio : '';

        if (!in_array($tipo, ['cliente', 'proveedor', 'producto', 'categoria', 'marca', 'empleado'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Tipo de dimensión no válido.']);
            exit;
        }

        try {
            $db = Database::getConnection();
            $cfg = "(EXISTS (SELECT 1 FROM asientos_programados ap
                             WHERE ap.id_empresa = :e AND ap.tipo_referencia = :tref
                               AND ap.id_referencia = ent.id AND ap.eliminado = false))::int AS configurado";
            $params = [':e' => $idEmpresa, ':tref' => $tipo];
            // Columnas donde busca el texto escrito; la condición la arma
            // FiltrosBusqueda::condicionTexto() más abajo (multi-palabra, sin tildes).
            $colsBusqueda = [];

            // Filtro de año sobre la fecha del documento que hace relevante a la entidad. Se agrega
            // dentro del EXISTS del movimiento; si no se envía año, la consulta queda igual que antes.
            $filtroAnio = '';
            $usaAnio    = false;

            if ($tipo === 'proveedor') {
                if ($anio !== '') { $filtroAnio = " AND EXTRACT(YEAR FROM c.fecha_emision) = :anio"; $usaAnio = true; }
                $sql = "SELECT ent.id, ent.razon_social AS nombre, ent.identificacion, $cfg
                        FROM proveedores ent
                        WHERE ent.id_empresa = :e AND ent.eliminado = false
                          AND EXISTS (SELECT 1 FROM compras_cabecera c WHERE c.id_proveedor = ent.id AND c.id_empresa = :e AND c.eliminado = false{$filtroAnio})";
                $colsBusqueda = ['ent.razon_social', 'ent.identificacion'];
            } elseif ($tipo === 'cliente') {
                if ($anio !== '') { $filtroAnio = " AND EXTRACT(YEAR FROM v.fecha_emision) = :anio"; $usaAnio = true; }
                $sql = "SELECT ent.id, ent.nombre AS nombre, ent.identificacion, $cfg
                        FROM clientes ent
                        WHERE ent.id_empresa = :e AND ent.eliminado = false
                          AND EXISTS (SELECT 1 FROM ventas_cabecera v WHERE v.id_cliente = ent.id AND v.id_empresa = :e AND v.eliminado = false{$filtroAnio})";
                $colsBusqueda = ['ent.nombre', 'ent.identificacion'];
            } elseif ($tipo === 'producto') {
                // En compras los ítems llegan como texto libre; los productos del catálogo entran a
                // compras vía homologación (productos_homologacion). En ventas sí van por id_producto.
                $homol = "EXISTS (SELECT 1 FROM productos_homologacion ph
                                  WHERE ph.id_producto = ent.id AND ph.id_empresa = :e AND ph.eliminado = false)";
                // El año solo aplica al producto vendido (la homologación no tiene fecha de movimiento).
                $vendido = ($anio !== '')
                    ? "EXISTS (SELECT 1 FROM ventas_detalle vd
                               JOIN ventas_cabecera vc ON vc.id = vd.id_venta
                               WHERE vd.id_producto = ent.id AND vc.eliminado = false
                                 AND EXTRACT(YEAR FROM vc.fecha_emision) = :anio)"
                    : "EXISTS (SELECT 1 FROM ventas_detalle vd WHERE vd.id_producto = ent.id)";
                if ($modulo === 'compras') {
                    $movim = $homol; // no usa :anio
                } elseif ($modulo === 'ventas') {
                    $movim = $vendido;
                    $usaAnio = ($anio !== '');
                } else {
                    $movim = "($vendido OR $homol)";
                    $usaAnio = ($anio !== '');
                }
                $sql = "SELECT ent.id, ent.nombre AS nombre, ent.codigo AS identificacion, $cfg
                        FROM productos ent
                        WHERE ent.id_empresa = :e AND ent.eliminado = false AND {$movim}";
                $colsBusqueda = ['ent.nombre', 'ent.codigo'];
            } elseif ($tipo === 'empleado') {
                $sql = "SELECT ent.id, ent.nombres_apellidos AS nombre, ent.identificacion, $cfg
                        FROM empleados ent
                        WHERE ent.id_empresa = :e AND ent.eliminado = false AND ent.estado = 'activo'";
                $colsBusqueda = ['ent.nombres_apellidos', 'ent.identificacion'];
            } else {
                $tabla = $tipo === 'categoria' ? 'categorias' : 'marcas';
                $colProd = $tipo === 'categoria' ? 'id_categoria' : 'id_marca';
                $sql = "SELECT ent.id, ent.nombre AS nombre, NULL AS identificacion, $cfg
                        FROM {$tabla} ent
                        WHERE ent.id_empresa = :e AND ent.eliminado = false";
                // Sin año se listan todas (una categoría/marca puede configurarse por adelantado).
                // Con año, solo las que tuvieron movimiento ese año en el módulo del tipo de asiento;
                // la categoría/marca de la línea sale del producto vinculado (compras_detalle.id_producto
                // / ventas_detalle.id_producto), igual que resuelve AsientoBuilderService.
                if ($anio !== '' && in_array($modulo, ['compras', 'ventas'], true)) {
                    if ($modulo === 'compras') {
                        $sql .= " AND EXISTS (SELECT 1 FROM compras_detalle d
                                              JOIN compras_cabecera c ON c.id = d.id_compra
                                              JOIN productos p ON p.id = d.id_producto
                                              WHERE p.{$colProd} = ent.id AND c.id_empresa = :e AND c.eliminado = false
                                                AND EXTRACT(YEAR FROM c.fecha_emision) = :anio)";
                    } else {
                        $sql .= " AND EXISTS (SELECT 1 FROM ventas_detalle vd
                                              JOIN ventas_cabecera vc ON vc.id = vd.id_venta
                                              JOIN productos p ON p.id = vd.id_producto
                                              WHERE p.{$colProd} = ent.id AND vc.id_empresa = :e AND vc.eliminado = false
                                                AND EXTRACT(YEAR FROM vc.fecha_emision) = :anio)";
                    }
                    $usaAnio = true;
                }
                $colsBusqueda = ['ent.nombre'];
            }

            if ($usaAnio) { $params[':anio'] = (int) $anio; }

            if ($q !== '') {
                $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto($colsBusqueda, $q, $params, 'ac');
                if ($condicion !== '') {
                    $sql .= " AND {$condicion}";
                }
            }
            $sql .= " ORDER BY configurado DESC, nombre ASC LIMIT 200";
            $st = $db->prepare($sql);
            $st->execute($params);
            echo json_encode(['ok' => true, 'data' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Descripciones ÚNICAS de los ítems transados con una entidad (proveedor → compras; cliente → ventas),
     * opcionalmente filtradas por año. Para ayudar a decidir qué cuenta asignar.
     */
    public function getItemsEntidadAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo = trim($_GET['tipo'] ?? '');
        $id   = (int) ($_GET['id'] ?? 0);
        $anio = trim($_GET['anio'] ?? '');

        try {
            if ($id <= 0 || !in_array($tipo, ['cliente', 'proveedor'], true)) {
                echo json_encode(['ok' => true, 'data' => []]);
                exit;
            }
            if ($tipo === 'proveedor') {
                $detalle = 'compras_detalle'; $cab = 'compras_cabecera'; $fk = 'id_compra'; $colEnt = 'id_proveedor';
            } else {
                $detalle = 'ventas_detalle';  $cab = 'ventas_cabecera';  $fk = 'id_venta';  $colEnt = 'id_cliente';
            }
            $db = Database::getConnection();
            $sql = "SELECT DISTINCT TRIM(d.descripcion) AS descripcion
                    FROM {$detalle} d
                    JOIN {$cab} c ON c.id = d.{$fk}
                    WHERE c.{$colEnt} = :id AND c.id_empresa = :e AND c.eliminado = false
                      AND COALESCE(TRIM(d.descripcion), '') <> ''";
            $params = [':id' => $id, ':e' => $idEmpresa];
            if ($anio !== '' && ctype_digit($anio)) {
                $sql .= " AND EXTRACT(YEAR FROM c.fecha_emision) = :anio";
                $params[':anio'] = (int) $anio;
            }
            $sql .= " ORDER BY descripcion ASC";
            $st = $db->prepare($sql);
            $st->execute($params);
            echo json_encode(['ok' => true, 'data' => array_column($st->fetchAll(PDO::FETCH_ASSOC), 'descripcion')]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Lista los ítems ÚNICOS de las compras (por descripción), marcando si cada uno está homologado
     * a un producto del catálogo (productos_homologacion: id_proveedor + codigo_proveedor). Para la
     * regla por Producto/Servicio en compras, donde se contabiliza en base a los ítems de compra.
     * Acepta `anio` (opcional) para restringir a los ítems comprados en ese año.
     */
    public function getItemsComprasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');
        $anio = trim($_GET['anio'] ?? '');
        $anio = ctype_digit($anio) ? $anio : '';

        try {
            $db = Database::getConnection();
            $sql = "SELECT TRIM(d.descripcion) AS descripcion,
                           (BOOL_OR(EXISTS (
                                SELECT 1 FROM productos_homologacion ph
                                WHERE ph.id_empresa     = c.id_empresa
                                  AND ph.id_proveedor   = c.id_proveedor
                                  AND ph.codigo_proveedor = d.codigo_principal
                                  AND ph.eliminado      = false
                           )))::int AS homologado,
                           (BOOL_OR(EXISTS (
                                SELECT 1 FROM asientos_programados ap
                                WHERE ap.id_empresa      = c.id_empresa
                                  AND ap.tipo_referencia = 'item_compra'
                                  AND TRIM(ap.referencia_texto) = TRIM(d.descripcion)
                                  AND ap.eliminado       = false
                           )))::int AS configurado,
                           COUNT(*) AS veces
                    FROM compras_detalle d
                    JOIN compras_cabecera c ON c.id = d.id_compra
                    WHERE c.id_empresa = :e AND c.eliminado = false
                      AND COALESCE(TRIM(d.descripcion), '') <> ''";
            $params = [':e' => $idEmpresa];
            if ($anio !== '') {
                $sql .= " AND EXTRACT(YEAR FROM c.fecha_emision) = :anio";
                $params[':anio'] = (int) $anio;
            }
            if ($q !== '') {
                // Todas las palabras escritas, en cualquier orden y sin distinguir tildes.
                $condicionItem = \App\Helpers\FiltrosBusqueda::condicionTexto(
                    ['TRIM(d.descripcion)'], $q, $params, 'ai'
                );
                if ($condicionItem !== '') {
                    $sql .= " AND {$condicionItem}";
                }
            }
            $sql .= " GROUP BY TRIM(d.descripcion) ORDER BY configurado DESC, descripcion ASC LIMIT 1000";
            $st = $db->prepare($sql);
            $st->execute($params);
            echo json_encode(['ok' => true, 'data' => $st->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Años con movimientos en la empresa para el filtro. Acepta `modulo` (compras|ventas) directamente;
     * si no se envía, lo deriva del `tipo` (cliente → ventas; resto → compras).
     */
    public function getAniosMovimientosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipo = trim($_GET['tipo'] ?? '');
        $modulo = trim($_GET['modulo'] ?? '');
        if ($modulo === '') { $modulo = $tipo === 'cliente' ? 'ventas' : 'compras'; }
        try {
            $cab = $modulo === 'ventas' ? 'ventas_cabecera' : 'compras_cabecera';
            $db = Database::getConnection();
            $st = $db->prepare("SELECT DISTINCT EXTRACT(YEAR FROM fecha_emision)::int AS anio
                                FROM {$cab}
                                WHERE id_empresa = ? AND eliminado = false AND fecha_emision IS NOT NULL
                                ORDER BY anio DESC");
            $st->execute([$idEmpresa]);
            echo json_encode(['ok' => true, 'anios' => array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'anio'))]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Guarda la preferencia del método de contabilización preferido de la empresa.
     */
    /**
     * Estado de los interruptores «Módulos que contabilizan» de la empresa activa, agrupados.
     * Ver ContabilidadInterruptorService.
     */
    public function getInterruptoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $grupos = \App\Services\modulos\ContabilidadInterruptorService::crear()->listar((int) $_SESSION['id_empresa']);
            echo json_encode(['ok' => true, 'grupos' => $grupos, 'puede_editar' => !empty($this->getPermisos()['actualizar'])]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Enciende o apaga la contabilización automática de un módulo para la empresa activa. */
    public function guardarInterruptorAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $clave       = trim((string) ($_POST['clave'] ?? ''));
        $contabiliza = filter_var($_POST['contabiliza'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($clave === '' || $contabiliza === null) {
            echo json_encode(['ok' => false, 'error' => 'Datos incompletos.']);
            exit;
        }

        try {
            $svc = \App\Services\modulos\ContabilidadInterruptorService::crear();
            $res = $svc->cambiar((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], $clave, $contabiliza);
            // Para refrescar el selector de tipo de asiento sin recargar la página.
            $res['tipos_inactivos'] = $svc->tiposAsientoInactivos((int) $_SESSION['id_empresa']);
            echo json_encode(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function guardarMetodoPreferenciaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $tipoAsiento = trim($_POST['tipo_asiento'] ?? '');
        $metodo = trim($_POST['metodo'] ?? 'general');

        if ($tipoAsiento === '') {
            echo json_encode(['ok' => false, 'error' => 'Tipo de asiento no especificado.']);
            exit;
        }

        try {
            $this->service->guardarMetodoPreferencia($idEmpresa, $tipoAsiento, $metodo, $idUsuario);
            echo json_encode(['ok' => true, 'msg' => 'Método de contabilización preferido actualizado.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Página de la tabla de reglas por entidad (proveedor, cliente, producto/ítem, categoría, marca):
     * `tipo` (dimensión), `tipo_asiento`, `principales` (códigos de los conceptos que son columnas
     * de la tabla, separados por coma), buscador `q`, `anio` y `page`. Las cuentas de cada entidad
     * se leen aparte con cargarReglasDimensionAjax.
     */
    public function getEntidadesReglaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa   = (int) $_SESSION['id_empresa'];
        $dim         = trim((string) ($_GET['tipo'] ?? ''));
        $tipoAsiento = trim((string) ($_GET['tipo_asiento'] ?? ''));
        $principales = array_filter(array_map('trim', explode(',', (string) ($_GET['principales'] ?? ''))));
        $q    = trim((string) ($_GET['q'] ?? ''));
        $anio = trim((string) ($_GET['anio'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 25;

        try {
            $res = $this->repository->listarEntidadesRegla(
                $idEmpresa, $dim, $tipoAsiento, $principales, $q,
                ctype_digit($anio) ? (int) $anio : null, $page, $perPage,
                ($_GET['solo_sin_cuenta'] ?? '') === '1'
            );
            echo json_encode([
                'ok'       => true,
                'data'     => $res['rows'],
                'total'    => $res['total'],
                'page'     => $page,
                'per_page' => $perPage,
                'pages'    => max(1, (int) ceil($res['total'] / $perPage)),
            ]);
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo cargar el listado.']);
        }
        exit;
    }

    /**
     * Sugerencias de «Reglas por Proveedores»: proveedores sin cuentas propias que compran lo mismo
     * que un proveedor ya configurado. Acepta `anio` (opcional), igual que el resto de la sección.
     */
    public function getSugerenciasProveedorAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $anio = trim((string) ($_GET['anio'] ?? ''));

        try {
            $data = $this->repository->getSugerenciasReglasProveedor($idEmpresa, ctype_digit($anio) ? (int) $anio : null);
            $idsOrigen = [];
            foreach ($data as &$fila) {
                $fila['ejemplos'] = json_decode((string) $fila['ejemplos'], true) ?: [];
                $fila['opciones'] = json_decode((string) ($fila['opciones'] ?? ''), true) ?: [];
                $idsOrigen[] = (int) $fila['id_origen'];
                foreach ($fila['opciones'] as $op) {
                    $idsOrigen[] = (int) ($op['id_origen'] ?? 0);
                }
            }
            unset($fila);
            // Cuentas de cada proveedor candidato: la sugerencia muestra qué se copiará.
            $cuentas = $this->repository->getCuentasCompraProveedores($idEmpresa, $idsOrigen);
            echo json_encode(['ok' => true, 'data' => $data, 'cuentas' => (object) $cuentas]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudieron calcular las sugerencias.']);
        }
        exit;
    }

    /**
     * Aplica una sugerencia: copia las cuentas del proveedor origen al proveedor destino.
     */
    public function copiarReglasProveedorAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idOrigen  = (int) ($_POST['id_origen'] ?? 0);
        $idDestino = (int) ($_POST['id_destino'] ?? 0);

        try {
            $copiadas = $this->service->copiarReglasCompraProveedor($idOrigen, $idDestino, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'copiadas' => $copiadas]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Aviso de asientos pendientes (asientos_pendientes.js) → «Asignar cuenta»: completa la cuenta
     * que falta sin salir del aviso — un concepto en la General, en un proveedor/cliente o en un ítem
     * de compra; una forma de cobro/pago; un concepto de Ingresos/Egresos. Solo completa lo que
     * falta (no cambia una cuenta ya configurada). Ver AsientoProgramadoService::asignarCuentaDesdeAviso().
     */
    public function asignarCuentaAvisoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            $res = $this->service->asignarCuentaDesdeAviso(
                [
                    'clase'            => trim((string) ($_POST['clase'] ?? '')),
                    'destino'          => trim((string) ($_POST['destino'] ?? '')),
                    'id_cuenta'        => (int) ($_POST['id_cuenta'] ?? 0),
                    'id_asiento_tipo'  => (int) ($_POST['id_asiento_tipo'] ?? 0),
                    'id_entidad'       => (int) ($_POST['id_entidad'] ?? 0),
                    'referencia_texto' => (string) ($_POST['referencia_texto'] ?? ''),
                    'dimension'        => trim((string) ($_POST['dimension'] ?? '')),
                    'id_forma'         => (int) ($_POST['id_forma'] ?? 0),
                    'flujo'            => trim((string) ($_POST['flujo'] ?? '')),
                    'id_opcion'        => (int) ($_POST['id_opcion'] ?? 0),
                    'naturaleza'       => trim((string) ($_POST['naturaleza'] ?? '')),
                    'palabra'          => trim((string) ($_POST['palabra'] ?? '')),
                    'id_regla'         => (int) ($_POST['id_regla'] ?? 0),
                ],
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario']
            );
            echo json_encode(['ok' => true, 'msg' => $res['mensaje'], 'cuenta' => $res['cuenta'],
                'id_regla' => $res['id_regla'] ?? null, 'regla' => $res['regla'] ?? null]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $tecnico = $e instanceof \PDOException || !($e instanceof \Exception);
            echo json_encode(['ok' => false, 'error' => $tecnico ? 'No se pudo asignar la cuenta.' : $e->getMessage()]);
        }
        exit;
    }

    /**
     * Vista previa de «Copiar configuración de Facturas de Venta» (sección Recibos de Venta).
     */
    public function previsualizarCopiaFacturaReciboAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $data = $this->service->previsualizarCopiaFacturaARecibo((int) $_SESSION['id_empresa']);
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo comparar la configuración de Facturas y Recibos.']);
        }
        exit;
    }

    /**
     * Copia a Recibos de Venta la configuración de Facturas de Venta. modo=completar solo crea lo
     * que falta; modo=igualar además reemplaza y elimina, por eso pide también actualizar y eliminar.
     */
    public function copiarConfiguracionFacturaReciboAjax(): void
    {
        $this->requireCrear();
        $modo = trim((string) ($_POST['modo'] ?? ''));
        if ($modo === 'igualar') {
            $this->requireActualizar();
            $this->requireEliminar();
        }
        header('Content-Type: application/json');

        try {
            $res = $this->service->copiarConfiguracionFacturaARecibo(
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                $modo
            );
            echo json_encode(['ok' => true, 'data' => $res]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ── Reglas por palabra clave (compras) ─────────────────────────────────────────────────
    // Diseño: docs/diseno/reglas-palabra-clave.md. Las cuentas de cada regla se guardan con
    // guardarReglaDimensionAjax (tipo_referencia = 'palabra_clave', id_referencia = id de la regla).

    /** Responde JSON con el resultado de $fn; los errores de negocio van tal cual al usuario. */
    private function responderPalabraClave(callable $fn): void
    {
        header('Content-Type: application/json');
        try {
            echo json_encode(['ok' => true] + $fn(), JSON_UNESCAPED_UNICODE);
        } catch (\Exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'palabra_clave']);
            echo json_encode(['ok' => false, 'error' => 'No se pudo completar la operación.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    private function anioDe(string $valor): ?int
    {
        $valor = trim($valor);
        return ctype_digit($valor) ? (int) $valor : null;
    }

    /** Datos de una regla tal como los manda el modal (palabras/excluir en JSON). */
    private function reglaPalabraClaveDePost(): array
    {
        $lista = static function (string $campo): array {
            $v = json_decode((string) ($_POST[$campo] ?? '[]'), true);
            return is_array($v) ? array_map('strval', $v) : [];
        };
        return [
            'id'           => (int) ($_POST['id'] ?? 0),
            'nombre'       => (string) ($_POST['nombre'] ?? ''),
            'palabras'     => $lista('palabras'),
            'excluir'      => $lista('excluir'),
            'id_proveedor' => (int) ($_POST['id_proveedor'] ?? 0),
            'prioridad'    => (int) ($_POST['prioridad'] ?? 100),
            'id_cuenta'    => (int) ($_POST['id_cuenta'] ?? 0),
        ];
    }

    public function listarReglasPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(fn() => (new \App\Services\modulos\ReglaPalabraClaveService())->listado(
            (int) $_SESSION['id_empresa'], (string) ($_GET['q'] ?? ''), $this->anioDe((string) ($_GET['anio'] ?? '')),
            (int) ($_GET['page'] ?? 1), 25
        ));
    }

    public function obtenerReglaPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->obtener((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa'])]);
    }

    public function guardarReglaPalabraClaveAjax(): void
    {
        $d = $this->reglaPalabraClaveDePost();
        $d['id'] > 0 ? $this->requireActualizar() : $this->requireCrear();
        $this->responderPalabraClave(fn() => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->guardar($d, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']));
    }

    public function estadoReglaPalabraClaveAjax(): void
    {
        $this->requireActualizar();
        $this->responderPalabraClave(function () {
            (new \App\Services\modulos\ReglaPalabraClaveService())->cambiarEstado(
                (int) ($_POST['id'] ?? 0), ($_POST['activa'] ?? '') === '1', (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            return [];
        });
    }

    public function eliminarReglaPalabraClaveAjax(): void
    {
        $this->requireEliminar();
        $this->responderPalabraClave(function () {
            (new \App\Services\modulos\ReglaPalabraClaveService())->eliminar(
                (int) ($_POST['id'] ?? 0), (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            return [];
        });
    }

    public function vistaPreviaPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $d = $this->reglaPalabraClaveDePost();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->vistaPrevia($d, (int) $_SESSION['id_empresa'], $this->anioDe((string) ($_POST['anio'] ?? '')))]);
    }

    /**
     * «Ítems sin regla» (ventana de la regla y botón del acordeón): descripciones de compras cuyas
     * líneas hoy no toma ninguna regla, marcando las que tomaría la regla que se está escribiendo.
     */
    public function itemsSinReglaPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $d = $this->reglaPalabraClaveDePost();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->itemsSinRegla($d, (int) $_SESSION['id_empresa'], $this->anioDe((string) ($_POST['anio'] ?? '')),
                ($_POST['solo_pendientes'] ?? '1') === '1', (string) ($_POST['buscar'] ?? ''), (int) ($_POST['pagina'] ?? 1))]);
    }

    /** Proveedores a los que se aplica (o no) una regla por palabra clave guardada. */
    public function proveedoresReglaPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->proveedoresDeRegla((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa'], $this->anioDe((string) ($_GET['anio'] ?? '')))]);
    }

    /** «Aplicar a compras ya contabilizadas»: qué asientos cambiarían y cómo. No escribe. */
    public function vistaPreviaAplicarPalabraClaveAjax(): void
    {
        $this->requireActualizar();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\AplicarReglaPalabraClaveService())
            ->vistaPrevia((int) ($_POST['id'] ?? 0), (int) $_SESSION['id_empresa'], $this->anioDe((string) ($_POST['anio'] ?? '')))]);
    }

    /** «Aplicar a compras ya contabilizadas»: rehace los asientos confirmados en la vista previa. */
    public function aplicarPalabraClaveAjax(): void
    {
        $this->requireActualizar();
        $claves = json_decode((string) ($_POST['claves'] ?? '[]'), true);
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\AplicarReglaPalabraClaveService())
            ->aplicar((int) ($_POST['id'] ?? 0), (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'],
                $this->anioDe((string) ($_POST['anio'] ?? '')), is_array($claves) ? $claves : [])]);
    }

    /**
     * Pestaña Contable del proveedor → «Aplicar a documentos ya contabilizados»: qué asientos de sus
     * compras y liquidaciones (por fecha de emisión) cambiarían con la configuración de hoy. No escribe.
     */
    public function vistaPreviaAplicarProveedorAjax(): void
    {
        $this->requireRehacerAsientosProveedor();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\AplicarConfiguracionProveedorService())
            ->vistaPrevia((int) ($_POST['id_proveedor'] ?? 0), (int) $_SESSION['id_empresa'],
                (string) ($_POST['desde'] ?? ''), (string) ($_POST['hasta'] ?? ''))]);
    }

    /** Pestaña Contable del proveedor: rehace los asientos confirmados en la vista previa. */
    public function aplicarProveedorAjax(): void
    {
        $this->requireRehacerAsientosProveedor();
        $claves = json_decode((string) ($_POST['claves'] ?? '[]'), true);
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\AplicarConfiguracionProveedorService())
            ->aplicar((int) ($_POST['id_proveedor'] ?? 0), (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'],
                (string) ($_POST['desde'] ?? ''), (string) ($_POST['hasta'] ?? ''), is_array($claves) ? $claves : [])]);
    }

    /**
     * «Aplicar a documentos ya contabilizados» del proveedor rehace asientos: exige modificar en
     * Configuración Contable y, además, ver y modificar en Asientos Contables (la misma regla que
     * editar el asiento desde un documento: App\Helpers\AsientoPestana::puedeEditar()).
     */
    private function requireRehacerAsientosProveedor(): void
    {
        $this->requireActualizar();
        if (!\App\Helpers\AsientoPestana::puedeEditar()) {
            $this->json(['ok' => false, 'error' => 'Para rehacer asientos necesita permiso de ver y modificar en Asientos Contables.'], 403);
        }
    }

    public function probarPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $idProv = (int) ($_POST['id_proveedor'] ?? 0);
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->probarTexto((string) ($_POST['texto'] ?? ''), $idProv > 0 ? $idProv : null, (int) $_SESSION['id_empresa'])]);
    }

    /**
     * Para la tabla de Ítems de compra: la regla por palabra clave GENERAL que tomaría cada ítem
     * sin cuenta propia (el placeholder de la celda la muestra). Recibe los textos en JSON.
     */
    public function reglaGeneralDeItemsAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(function () {
            $svc = new \App\Services\modulos\ReglaPalabraClaveService();
            if (!$svc->disponible()) {
                return ['data' => (object) []];
            }
            $textos = json_decode((string) ($_POST['textos'] ?? '[]'), true);
            $textos = is_array($textos) ? array_slice(array_map('strval', $textos), 0, 200) : [];
            return ['data' => (object) (new \App\repositories\modulos\ReglaPalabraClaveRepository())
                ->reglaGeneralDeTextos((int) $_SESSION['id_empresa'], $textos)];
        });
    }

    /**
     * Sugerencias de reglas (botón «Sugerencias» del acordeón): palabras con cuenta probable y
     * palabras frecuentes sin regla, calculadas solo con los datos de la empresa actual.
     */
    public function sugerenciasPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(fn() => ['data' => (new \App\Services\modulos\ReglaPalabraClaveService())
            ->sugerencias((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], $this->anioDe((string) ($_POST['anio'] ?? '')))]);
    }

    /** Oculta una sugerencia para el usuario (preferencia propia); sin palabra, las vuelve a mostrar todas. */
    public function ocultarSugerenciaPalabraClaveAjax(): void
    {
        $this->requireLeer();
        $this->responderPalabraClave(function () {
            (new \App\Services\modulos\ReglaPalabraClaveService())
                ->ocultarSugerencia((string) ($_POST['palabra'] ?? ''), (int) $_SESSION['id_usuario'], (int) $_SESSION['id_empresa']);
            return [];
        });
    }

    /**
     * Registra o actualiza una regla de dimensión contable.
     */
    public function guardarReglaDimensionAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        try {
            // 'item_compra' (regla por nombre del ítem de compra) usa clave de TEXTO, no id entero;
            // con codigo_tarifa_iva es un override de IVA por tarifa (id_asiento_tipo = 0).
            $this->service->guardarReglaDimension([
                'id_asiento_tipo'   => $_POST['id_asiento_tipo'] ?? 0,
                'id_cuenta'         => $_POST['id_cuenta'] ?? 0,
                'id_referencia'     => $_POST['id_referencia'] ?? 0,
                'tipo_referencia'   => $_POST['tipo_referencia'] ?? '',
                'referencia_texto'  => $_POST['referencia_texto'] ?? '',
                'codigo_tarifa_iva' => $_POST['codigo_tarifa_iva'] ?? '',
                'tipo_asiento'      => $_POST['tipo_asiento'] ?? '',
            ], (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);

            echo json_encode(['ok' => true, 'msg' => 'Regla de dimensión guardada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Selección de una asignación en bloque (tabla de reglas por entidad), tal como la manda la
     * pantalla: las claves marcadas (JSON) o «todas las del filtro» con el buscador, el año y
     * «Solo sin cuenta propia». La valida y la resuelve AsientoProgramadoService.
     */
    private function seleccionBloqueDePost(): array
    {
        $claves = json_decode((string) ($_POST['claves'] ?? '[]'), true);
        $excluir = json_decode((string) ($_POST['excluir'] ?? '[]'), true);
        return [
            'excluir'         => is_array($excluir) ? array_map('strval', $excluir) : [],
            'dim'             => trim((string) ($_POST['dim'] ?? '')),
            'tipo_asiento'    => trim((string) ($_POST['tipo_asiento'] ?? '')),
            'principales'     => explode(',', (string) ($_POST['principales'] ?? '')),
            'claves'          => is_array($claves) ? $claves : [],
            'todas'           => ($_POST['todas'] ?? '') === '1',
            'q'               => (string) ($_POST['q'] ?? ''),
            'anio'            => (string) ($_POST['anio'] ?? ''),
            'solo_sin_cuenta' => ($_POST['solo_sin_cuenta'] ?? '') === '1',
        ];
    }

    /** Asignación en bloque: qué pasaría (cuántas se asignan, cuántas ya tienen otra cuenta). No escribe. */
    public function previsualizarAsignacionBloqueAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $data = $this->service->previsualizarAsignacionBloque(
                $this->seleccionBloqueDePost(),
                (int) ($_POST['id_asiento_tipo'] ?? 0),
                (int) ($_POST['id_cuenta'] ?? 0),
                (int) $_SESSION['id_empresa']
            );
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Asignación en bloque: pone la cuenta en el concepto a todas las seleccionadas. */
    public function asignarCuentaBloqueAjax(): void
    {
        $this->requireCrear();
        $reemplazar = ($_POST['reemplazar'] ?? '') === '1';
        if ($reemplazar) {
            $this->requireActualizar();
        }
        header('Content-Type: application/json');
        try {
            $data = $this->service->asignarCuentaEnBloque(
                $this->seleccionBloqueDePost(),
                (int) ($_POST['id_asiento_tipo'] ?? 0),
                (int) ($_POST['id_cuenta'] ?? 0),
                $reemplazar,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario']
            );
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** «Copiar de General» para todas las seleccionadas (solo lo que les falta). */
    public function copiarGeneralBloqueAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $data = $this->service->copiarGeneralEnBloque(
                $this->seleccionBloqueDePost(),
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario']
            );
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Elimina una regla de dimensión contable.
     */
    public function eliminarReglaDimensionAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idRule = (int) ($_POST['id'] ?? 0);

        if ($idRule <= 0) {
            echo json_encode(['ok' => false, 'error' => 'ID de regla no válido.']);
            exit;
        }

        try {
            $db = Database::getConnection();
            $st = $db->prepare("UPDATE asientos_programados 
                                SET eliminado = true, deleted_at = NOW(), deleted_by = ? 
                                WHERE id = ? AND id_empresa = ?");
            $st->execute([$idUsuario, $idRule, $idEmpresa]);
            echo json_encode(['ok' => true, 'msg' => 'Asociación eliminada correctamente.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Carga las reglas asociadas a las dimensiones de un tipo de asiento contable.
     */
    public function cargarReglasDimensionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipoAsiento = trim($_GET['tipo_asiento'] ?? '');
        $tipoReferencia = trim($_GET['tipo_referencia'] ?? '');
        // Opcional: solo las reglas de UNA entidad (p. ej. la pestaña «Contable» de la ficha del
        // proveedor). Aplica a las dimensiones con id numérico; sin él se devuelven todas.
        $idReferenciaFiltro = (int) ($_GET['id_referencia'] ?? 0);

        if ($tipoAsiento === '' || $tipoReferencia === '') {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos.']);
            exit;
        }

        try {
            $db = Database::getConnection();

            // Regla por NOMBRE del ítem de compra: no hay tabla de catálogo; el nombre es referencia_texto.
            if ($tipoReferencia === 'item_compra') {
                $sql = "SELECT ap.id, ap.id_asiento_tipo, ap.id_cuenta, ap.id_referencia, ap.tipo_referencia,
                               at.referencia AS asiento_tipo_referencia,
                               at.debe_haber,
                               pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre,
                               ap.referencia_texto AS dimension_nombre
                        FROM asientos_programados ap
                        INNER JOIN plan_cuentas pc ON pc.id = ap.id_cuenta
                        INNER JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                        WHERE ap.id_empresa = ? AND at.tipo_asiento = ? AND ap.tipo_referencia = 'item_compra' AND ap.eliminado = false
                        ORDER BY dimension_nombre ASC";
                $st = $db->prepare($sql);
                $st->execute([$idEmpresa, $tipoAsiento]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);

                // Overrides de IVA por ítem (id_asiento_tipo=0, se identifican por codigo_tarifa_iva).
                $direccionIva = match ($tipoAsiento) {
                    'adquisiciones_compras' => 'compra',
                    'recibos_venta' => 'recibo',
                    default => 'venta',
                };
                $sqlIva = "SELECT ap.id, ap.id_asiento_tipo, ap.id_cuenta, ap.id_referencia, ap.tipo_referencia,
                                  ap.codigo_tarifa_iva,
                                  CONCAT('IVA ', COALESCE(ti.tarifa, ap.codigo_tarifa_iva || '%')) AS asiento_tipo_referencia,
                                  -- El IVA no tiene fila en asientos_tipo: su naturaleza la fija la
                                  -- dirección — en compras es crédito tributario (Debe), en ventas
                                  -- y recibos es IVA por pagar (Haber).
                                  ? AS debe_haber,
                                  pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre,
                                  ap.referencia_texto AS dimension_nombre
                           FROM asientos_programados ap
                           INNER JOIN plan_cuentas pc ON pc.id = ap.id_cuenta
                           LEFT JOIN tarifa_iva ti ON ti.codigo::integer = ap.codigo_tarifa_iva::integer
                           WHERE ap.id_empresa = ? AND ap.id_asiento_tipo = 0 AND ap.tipo_referencia = 'item_compra'
                             AND ap.codigo_tarifa_iva IS NOT NULL AND ap.direccion_iva = ? AND ap.eliminado = false
                           ORDER BY dimension_nombre ASC";
                $stIva = $db->prepare($sqlIva);
                $stIva->execute([$direccionIva === 'compra' ? 'debe' : 'haber', $idEmpresa, $direccionIva]);
                $rows = array_merge($rows, $stIva->fetchAll(PDO::FETCH_ASSOC));

                echo json_encode(['ok' => true, 'data' => $this->ordenarReglasDimension($rows)]);
                exit;
            }

            // Tipo de Producción (Bien/Servicio): no hay tabla de catálogo, son 2 valores fijos.
            // id_referencia guarda 1 (Bien) o 2 (Servicio) — mismo mapeo usado en la cascada de
            // AsientoBuilderService::repartirVentasCascada() contra productos.tipo_produccion ('01'/'02').
            if ($tipoReferencia === 'tipo_produccion') {
                $sql = "SELECT ap.id,
                               ap.id_asiento_tipo,
                               ap.id_cuenta,
                               ap.id_referencia,
                               ap.tipo_referencia,
                               at.referencia AS asiento_tipo_referencia,
                               at.debe_haber,
                               pc.codigo AS cuenta_codigo,
                               pc.nombre AS cuenta_nombre,
                               (CASE ap.id_referencia WHEN 1 THEN 'Bien' WHEN 2 THEN 'Servicio' ELSE 'Desconocido' END) AS dimension_nombre
                        FROM asientos_programados ap
                        INNER JOIN plan_cuentas pc ON pc.id = ap.id_cuenta
                        INNER JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                        WHERE ap.id_empresa = ?
                          AND at.tipo_asiento = ?
                          AND ap.tipo_referencia = 'tipo_produccion'
                          AND ap.eliminado = false
                        ORDER BY ap.id_referencia ASC";
                $st = $db->prepare($sql);
                $st->execute([$idEmpresa, $tipoAsiento]);
                echo json_encode(['ok' => true, 'data' => $this->ordenarReglasDimension($st->fetchAll(PDO::FETCH_ASSOC))]);
                exit;
            }

            $joinTable = '';
            $joinField = '';

            if ($tipoReferencia === 'cliente') {
                $joinTable = 'clientes';
                $joinField = 'nombre';
            } elseif ($tipoReferencia === 'proveedor') {
                $joinTable = 'proveedores';
                $joinField = 'razon_social';
            } elseif ($tipoReferencia === 'producto') {
                $joinTable = 'productos';
                $joinField = 'nombre';
            } elseif ($tipoReferencia === 'categoria') {
                $joinTable = 'categorias';
                $joinField = 'nombre';
            } elseif ($tipoReferencia === 'marca') {
                $joinTable = 'marcas';
                $joinField = 'nombre';
            } elseif ($tipoReferencia === 'iva') {
                $joinTable = 'tarifa_iva';
                $joinField = 'tarifa';
            } elseif ($tipoReferencia === 'empleado') {
                $joinTable = 'empleados';
                $joinField = 'nombres_apellidos';
            } elseif ($tipoReferencia === 'palabra_clave') {
                // Reglas por palabra clave: sin el SQL aplicado no hay reglas que mostrar.
                if (!(new \App\Services\modulos\ReglaPalabraClaveService())->disponible()) {
                    echo json_encode(['ok' => true, 'data' => []]);
                    exit;
                }
                $joinTable = 'reglas_palabra_clave';
                $joinField = 'nombre';
            }

            if ($joinTable === '') {
                echo json_encode(['ok' => false, 'error' => 'Dimensión no soportada.']);
                exit;
            }

            // En IVA, ap.id_referencia guarda el codigoPorcentaje del SRI (así lo guarda el combo y
            // así lo consume el motor de asientos), no el id del catálogo. Unir por 'codigo' para no
            // mostrar la tarifa equivocada (p. ej. 15% etiquetado como "No objeto").
            $joinCond = ($tipoReferencia === 'iva')
                ? 'ref.codigo::integer = ap.id_referencia'
                : 'ref.id = ap.id_referencia';

            $sql = "SELECT ap.id,
                           ap.id_asiento_tipo, 
                           ap.id_cuenta, 
                           ap.id_referencia, 
                           ap.tipo_referencia,
                           at.referencia AS asiento_tipo_referencia,
                           at.debe_haber,
                           pc.codigo AS cuenta_codigo,
                           pc.nombre AS cuenta_nombre,
                           ref.{$joinField} AS dimension_nombre
                    FROM asientos_programados ap
                    INNER JOIN plan_cuentas pc ON pc.id = ap.id_cuenta
                    INNER JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                    INNER JOIN {$joinTable} ref ON {$joinCond}
                    WHERE ap.id_empresa = ? 
                      AND at.tipo_asiento = ? 
                      AND ap.tipo_referencia = ?
                      AND ap.eliminado = false
                      " . ($idReferenciaFiltro > 0 ? 'AND ap.id_referencia = ?' : '') . "
                    ORDER BY dimension_nombre ASC";

            $params = [$idEmpresa, $tipoAsiento, $tipoReferencia];
            if ($idReferenciaFiltro > 0) {
                $params[] = $idReferenciaFiltro;
            }
            $st = $db->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            // Overrides de cuenta de IVA por esta misma dimensión (cliente/proveedor/producto/categoria/
            // marca): no tienen fila en asientos_tipo (id_asiento_tipo=0), así que no los trae el SELECT
            // de arriba. Se identifican por codigo_tarifa_iva + direccion_iva y se anexan aparte.
            if (in_array($tipoReferencia, ['cliente', 'proveedor', 'producto', 'categoria', 'marca', 'palabra_clave'], true)) {
                $direccionIva = match ($tipoAsiento) {
                    'adquisiciones_compras' => 'compra',
                    'recibos_venta' => 'recibo',
                    default => 'venta',
                };
                $sqlIva = "SELECT ap.id,
                                  ap.id_asiento_tipo,
                                  ap.id_cuenta,
                                  ap.id_referencia,
                                  ap.tipo_referencia,
                                  ap.codigo_tarifa_iva,
                                  CONCAT('IVA ', COALESCE(ti.tarifa, ap.codigo_tarifa_iva || '%')) AS asiento_tipo_referencia,
                                  -- Ver nota en el bloque de item_compra: el IVA no tiene fila en
                                  -- asientos_tipo, su naturaleza la fija la dirección del documento.
                                  ? AS debe_haber,
                                  pc.codigo AS cuenta_codigo,
                                  pc.nombre AS cuenta_nombre,
                                  ref.{$joinField} AS dimension_nombre
                           FROM asientos_programados ap
                           INNER JOIN plan_cuentas pc ON pc.id = ap.id_cuenta
                           INNER JOIN {$joinTable} ref ON ref.id = ap.id_referencia
                           LEFT JOIN tarifa_iva ti ON ti.codigo::integer = ap.codigo_tarifa_iva::integer
                           WHERE ap.id_empresa = ?
                             AND ap.id_asiento_tipo = 0
                             AND ap.tipo_referencia = ?
                             AND ap.codigo_tarifa_iva IS NOT NULL
                             AND ap.direccion_iva = ?
                             AND ap.eliminado = false
                             " . ($idReferenciaFiltro > 0 ? 'AND ap.id_referencia = ?' : '') . "
                           ORDER BY dimension_nombre ASC";
                $paramsIva = [$direccionIva === 'compra' ? 'debe' : 'haber', $idEmpresa, $tipoReferencia, $direccionIva];
                if ($idReferenciaFiltro > 0) {
                    $paramsIva[] = $idReferenciaFiltro;
                }
                $stIva = $db->prepare($sqlIva);
                $stIva->execute($paramsIva);
                $rows = array_merge($rows, $stIva->fetchAll(PDO::FETCH_ASSOC));
            }

            echo json_encode(['ok' => true, 'data' => $this->ordenarReglasDimension($rows)]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Elimina TODAS las reglas que una entidad (cliente, producto, categoría…) tiene para un tipo
     * de asiento: la ficha completa, no un concepto suelto. Esa entidad pasa a contabilizarse con
     * la configuración General.
     *
     * Va una por una a través del servicio —en vez de un UPDATE masivo— para que cada baja quede
     * en la auditoría con su registro anterior, igual que cuando se elimina desde la pantalla.
     */
    public function eliminarReglasEntidadAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $tipoAsiento     = trim($_POST['tipo_asiento'] ?? '');
        $tipoReferencia  = trim($_POST['tipo_referencia'] ?? '');
        $idReferencia    = (int) ($_POST['id_referencia'] ?? 0);
        $referenciaTexto = trim($_POST['referencia_texto'] ?? '');
        $esItem = ($tipoReferencia === 'item_compra');

        if ($tipoAsiento === '' || $tipoReferencia === '' || ($esItem ? $referenciaTexto === '' : $idReferencia <= 0)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos.']);
            exit;
        }

        try {
            $db = Database::getConnection();

            // Reglas de esa entidad para ESTE tipo de asiento: las de concepto (unidas a
            // asientos_tipo) y los overrides de IVA por tarifa (id_asiento_tipo = 0, que no tienen
            // concepto y se distinguen por la dirección del documento).
            $direccionIva = match ($tipoAsiento) {
                'adquisiciones_compras' => 'compra',
                'recibos_venta'         => 'recibo',
                default                 => 'venta',
            };
            $condEntidad = $esItem ? 'TRIM(ap.referencia_texto) = :ref' : 'ap.id_referencia = :ref';

            $sql = "SELECT ap.id
                    FROM asientos_programados ap
                    LEFT JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                    WHERE ap.id_empresa = :emp
                      AND ap.tipo_referencia = :tipo_ref
                      AND {$condEntidad}
                      AND ap.eliminado = false
                      AND (
                            at.tipo_asiento = :tipo_asiento
                         OR (ap.id_asiento_tipo = 0 AND ap.codigo_tarifa_iva IS NOT NULL AND ap.direccion_iva = :dir)
                      )";
            $st = $db->prepare($sql);
            $st->execute([
                ':emp'          => $idEmpresa,
                ':tipo_ref'     => $tipoReferencia,
                ':ref'          => $esItem ? $referenciaTexto : $idReferencia,
                ':tipo_asiento' => $tipoAsiento,
                ':dir'          => $direccionIva,
            ]);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);

            if (empty($ids)) {
                echo json_encode(['ok' => true, 'msg' => 'Esta ficha no tenía cuentas configuradas.', 'eliminadas' => 0]);
                exit;
            }

            $eliminadas = 0;
            foreach ($ids as $id) {
                $this->service->eliminar((int) $id, $idEmpresa, $idUsuario);
                $eliminadas++;
            }

            echo json_encode([
                'ok'         => true,
                'msg'        => "Se eliminaron {$eliminadas} cuenta(s) de esta ficha.",
                'eliminadas' => $eliminadas,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Ordena las reglas de una dimensión por el NOMBRE de la entidad (producto, cliente, categoría…)
     * y, dentro de cada una, por concepto.
     *
     * Hace falta ordenar aquí y no solo en SQL porque los overrides de cuenta de IVA viven en otra
     * consulta (id_asiento_tipo = 0) y se anexan con array_merge: aunque cada consulta venga
     * ordenada, el resultado combinado dejaba todas las filas de IVA al final, separadas de la
     * entidad a la que pertenecen. Así cada entidad queda con TODAS sus reglas juntas.
     *
     * Comparación natural e insensible a mayúsculas/acentos: los nombres de producto suelen venir
     * en mayúsculas y con tildes, y el orden del motor de base de datos depende de su collation.
     */
    private function ordenarReglasDimension(array $rows): array
    {
        $clave = static function (?string $texto): string {
            $t = mb_strtolower(trim((string) $texto), 'UTF-8');
            return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        };

        usort($rows, static function (array $a, array $b) use ($clave) {
            $cmp = strnatcasecmp($clave($a['dimension_nombre'] ?? ''), $clave($b['dimension_nombre'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strnatcasecmp($clave($a['asiento_tipo_referencia'] ?? ''), $clave($b['asiento_tipo_referencia'] ?? ''));
        });

        return $rows;
    }

    /**
     * Indicador proactivo: para la entidad/ítem que se está configurando en una regla específica
     * (Opción 2: "la entidad manda"), devuelve qué conceptos y qué tarifas de IVA quedarían SIN
     * cuenta si esa entidad usa esta regla — es decir, ni la entidad los cubre ni la regla GENERAL
     * los cubre. Se llama antes de guardar, para avisar sin esperar a que falle un asiento real.
     */
    public function getFaltantesDimensionAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipoAsiento = trim($_GET['tipo_asiento'] ?? '');
        $tipoReferencia = trim($_GET['tipo_referencia'] ?? '');
        $idReferencia = (int) ($_GET['id_referencia'] ?? 0);
        $referenciaTexto = trim($_GET['referencia_texto'] ?? '');
        $esItem = ($tipoReferencia === 'item_compra');

        if ($tipoAsiento === '' || $tipoReferencia === '' || ($esItem ? $referenciaTexto === '' : $idReferencia <= 0)) {
            echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos.']);
            exit;
        }

        try {
            $resultado = $this->repository->getConceptosFaltantesEntidad(
                $idEmpresa, $tipoAsiento, $tipoReferencia, $idReferencia,
                $esItem ? $referenciaTexto : null
            );
            echo json_encode(['ok' => true, 'data' => $resultado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function getMetodoPreferenciaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $tipoAsiento = trim($_GET['tipo_asiento'] ?? '');

        if ($tipoAsiento === '') {
            echo json_encode(['ok' => false, 'error' => 'Tipo de asiento incompleto.']);
            exit;
        }

        try {
            $metodo = $this->service->getMetodoPreferencia($idEmpresa, $tipoAsiento);
            echo json_encode(['ok' => true, 'metodo' => $metodo]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}
