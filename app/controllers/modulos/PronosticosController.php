<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\AccionesModulo;
use App\Helpers\AlcanceRegistros;
use App\Helpers\ColumnasReporte;
use App\Helpers\ReportePdf;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\CategoriaRepository;
use App\repositories\modulos\ClienteRepository;
use App\repositories\modulos\ProductoRepository;
use App\repositories\modulos\ProveedorRepository;
use App\repositories\modulos\ReporteComprasRepository;
use App\repositories\modulos\ReporteVentasRepository;
use App\repositories\modulos\VendedorRepository;
use App\repositories\modulos\VendedorVisibleRepository;
use App\Rules\modulos\PronosticosRules;
use App\Services\modulos\AccionesModuloService;
use App\Services\modulos\PestanasModuloService;
use App\Services\modulos\PronosticoNominaService;
use App\Services\modulos\PronosticosService;
use App\Services\modulos\ReportePersonalizacionService;
use App\Services\ReportService;

/**
 * Pronósticos (Reportes): pestañas Ventas, Temporadas, Productos, Clientes, Precios de venta, Compras,
 * Precios de compra y Nómina. Solo lectura.
 */
class PronosticosController extends BaseModuloController
{
    /** Pestañas con contenido propio (en el catálogo también está «ganancia», que es un permiso). «nomina» no está en ese catálogo: nace oculta (ver puedeVerNomina()). */
    private const PESTANAS = ['ventas', 'temporadas', 'productos', 'clientes', 'precios', 'compras', 'costos', 'nomina'];

    /** Pestañas de lista: buscador, lecturas y tope de filas. */
    private const LISTAS = ['productos', 'clientes', 'precios', 'costos'];

    /** Columnas que revelan el costo: solo para quien puede ver la ganancia. */
    private const COLUMNAS_COSTO = ['ganancia', 'margen', 'equilibrio'];

    /** Productos o clientes por lectura que van a la pantalla y al PDF (el Excel los lleva todos). */
    private const MAX_FILAS = 200;

    private const MAX_SUGERENCIAS = 15;

    private PronosticosService $service;
    private PronosticosRules $rules;
    private ?array $visibles = null;

    protected function getRutaModulo(): string
    {
        return 'modulos/pronosticos';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = PronosticosService::crear();
        $this->rules   = new PronosticosRules();
    }

    // ─── Permisos ──────────────────────────────────────────────────────────

    /** Pestañas que este usuario puede ver (config/permisos-modulos), una sola vez por petición. */
    private function pestanas(): array
    {
        if ($this->visibles === null) {
            $this->visibles = $this->pestanasDe($this->getRutaModulo());
            // Lo que se paga al proveedor es el costo: quien no puede verlo en Ventas, tampoco aquí.
            $this->visibles['costos'] = !empty($this->visibles['costos']) && $this->puedeVerGanancia();
            $this->visibles['nomina'] = $this->puedeVerNomina((int) ($_SESSION['id_empresa'] ?? 0));
        }
        return $this->visibles;
    }

    private function pestanasDe(string $ruta): array
    {
        return PestanasModuloService::crear()->visibles(
            (int) ($_SESSION['id_empresa'] ?? 0),
            (int) ($_SESSION['id_usuario'] ?? 0),
            (int) ($_SESSION['nivel'] ?? 1),
            $ruta
        );
    }

    /**
     * La ganancia revela el costo: además de su propia casilla, respeta la de «Rentabilidad»
     * del Reporte de Ventas, para que ocultarla allá no deje una puerta abierta acá.
     */
    private function puedeVerGanancia(): bool
    {
        return !empty($this->pestanas()['ganancia'])
            && ($this->pestanasDe('modulos/reporte_ventas')['rentabilidad'] ?? true);
    }

    /**
     * Nómina: al revés que las demás, un usuario de nivel 1 no la ve hasta que un administrador
     * se la habilita («Acciones especiales» en config/permisos-modulos), y necesita acceso total
     * porque son los sueldos de toda la empresa. El nivel 2 la ve salvo que se la quiten.
     */
    private function puedeVerNomina(int $idEmpresa): bool
    {
        $nivel = (int) ($_SESSION['nivel'] ?? 1);
        return ($nivel >= 2 || !empty($this->getPermisos()['todo']))
            && AccionesModuloService::crear()->puede((int) ($_SESSION['id_usuario'] ?? 0), $nivel, $idEmpresa, $this->getRutaModulo(), AccionesModulo::VER_NOMINA);
    }

    private function requirePestana(string $clave): void
    {
        if (empty($this->pestanas()[$clave])) {
            $this->json(['ok' => false, 'error' => 'No tiene permiso para esta acción.'], 403);
        }
    }

    // ─── Filtros y alcance ─────────────────────────────────────────────────

    /** Alcance §6: nivel, acceso total y vendedor vinculado, sin contar vendedores ocultos. */
    private function alcanceBase(array $idsEmpresa): array
    {
        return AlcanceRegistros::resolver($this->getPermisos(), (int) ($_SESSION['id_usuario'] ?? 0), $idsEmpresa);
    }

    private function alcanceUsuario(array $idsEmpresa): array
    {
        return AlcanceRegistros::acotarAVendedoresVisibles(
            $this->alcanceBase($idsEmpresa),
            (int) ($_SESSION['id_usuario'] ?? 0),
            $idsEmpresa,
            $this->getRutaModulo()
        );
    }

    /** Compras: sin acceso total, solo las que registró el usuario (§6). El vendedor no aplica. */
    private function soloUsuario(): ?int
    {
        return empty($this->getPermisos()['todo']) ? (int) $_SESSION['id_usuario'] : null;
    }

    /**
     * Filtros de la petición con el alcance del usuario ya aplicado.
     *
     * @return array{0: int[], 1: array} [ids de empresa, filtros para ReporteVentasRepository]
     */
    private function leerFiltros(): array
    {
        $idEmpresa = (int) $_SESSION['id_empresa'];
        // Un filtro oculto con «Personalizar» no filtra: vuelve a su valor por defecto.
        $f = ReportePersonalizacionService::crear()->aplicarFiltrosOcultos($idEmpresa, $this->getRutaModulo(), [
            'tipo_documento' => $this->rules->documento((string) ($_REQUEST['tipo_documento'] ?? '')),
            'id_vendedor'    => (int) ($_REQUEST['id_vendedor'] ?? 0),
            'id_categoria'   => (int) ($_REQUEST['id_categoria'] ?? 0),
            'alcance'        => strtoupper(trim((string) ($_REQUEST['alcance'] ?? ''))),
        ]);
        $f['horizonte'] = $this->rules->horizonte((int) ($_REQUEST['horizonte'] ?? 0));

        $f['ventana']  = $this->rules->ventana((int) ($_REQUEST['ventana'] ?? 0));
        $f['comparar'] = $this->rules->comparar((string) ($_REQUEST['comparar'] ?? ''));
        $f['simular']  = $this->rules->simular((int) ($_REQUEST['simular'] ?? 0));
        foreach (self::LISTAS as $p) {
            $f['buscar_' . $p]  = mb_substr(trim((string) ($_REQUEST['buscar_' . $p] ?? '')), 0, 200);
            $f['elegido_' . $p] = trim((string) ($_REQUEST['elegido_' . $p] ?? ''));
        }

        $ids = [$idEmpresa];
        if ($f['alcance'] === 'CONSOLIDADO') {
            // Solo la matriz del grupo RUC puede consolidar; si no, se ignora.
            $ids = (new EmpresaRepository())->getIdsConsolidadoDesdeMatriz($idEmpresa, (int) $_SESSION['id_usuario']) ?: $ids;
        }
        $f['alcance'] = count($ids) > 1 ? 'CONSOLIDADO' : '';
        $f['id_categoria_elegida'] = $f['id_categoria'];
        if ($f['alcance'] !== '' && $f['id_categoria'] > 0) {
            // Las categorías son por establecimiento: se cruzan por nombre.
            $f['id_categoria'] = (new ReporteVentasRepository())->expandirCatalogoPorNombre('categorias', $f['id_categoria'], $ids);
        }
        $elegido = $f['id_vendedor'];
        $f = AlcanceRegistros::acotarAVendedorElegido(array_merge($f, $this->alcanceUsuario($ids)));
        $f['id_vendedor_elegido'] = $elegido;
        return [$ids, $f];
    }

    /** Vendedores que ofrece el filtro: [lista, fijo]. */
    private function vendedoresFiltro(): array
    {
        $idEmpresa   = (int) $_SESSION['id_empresa'];
        $alcance     = $this->alcanceUsuario([$idEmpresa]);
        if (!AlcanceRegistros::restringe($alcance)) {
            return [(new VendedorRepository())->getVendedoresActivos($idEmpresa), false];
        }
        $lista = AlcanceRegistros::restringe($this->alcanceBase([$idEmpresa]))
            ? AlcanceRegistros::vendedorPropio($alcance, $idEmpresa, (int) $_SESSION['id_usuario'])
            : (new VendedorVisibleRepository())->getVendedoresPorIds($idEmpresa, AlcanceRegistros::idsVendedor($alcance));
        return [$lista, count($lista) <= 1];
    }

    // ─── Pantalla ──────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        [$vendedores, $vendedorFijo] = $this->vendedoresFiltro();
        $empresas = new EmpresaRepository();
        $grupo    = $empresas->getIdsConsolidadoDesdeMatriz($idEmpresa, (int) $_SESSION['id_usuario']);

        $this->viewWithLayout('layouts.main', 'modulos/pronosticos/index', [
            'titulo'           => 'Pronósticos',
            'perm'             => $this->getPermisos(),
            'rutaModulo'       => $this->getRutaModulo(),
            'pestanas'         => array_values(array_filter(self::PESTANAS, fn (string $p): bool => !empty($this->pestanas()[$p]))),
            'verGanancia'      => $this->puedeVerGanancia(),
            'simulaciones'     => PronosticosRules::SIMULAR,
            'documentos'       => PronosticosRules::DOCUMENTOS,
            'horizontes'       => PronosticosRules::HORIZONTES,
            'ventanas'         => PronosticosRules::VENTANAS,
            'comparaciones'    => PronosticosRules::COMPARAR,
            'lecturas'         => ['productos' => PronosticosService::LECTURAS_PRODUCTO, 'clientes' => PronosticosService::LECTURAS_CLIENTE, 'precios' => PronosticosService::LECTURAS_PRECIO, 'costos' => PronosticosService::LECTURAS_COSTO],
            'vendedores'       => $vendedores,
            'vendedorFijo'     => $vendedorFijo,
            'categorias'       => (new CategoriaRepository())->getCombo($idEmpresa),
            'establecimientos' => $grupo ? $empresas->getEtiquetasEstablecimiento($grupo) : [],
            'fullWidth'        => true,
            'base'             => BASE_URL,
        ]);
    }

    /** Columnas de una vista. La ganancia solo existe para quien puede verla. */
    private function columnas(string $vista): array
    {
        $cfg = ReportePersonalizacionService::crear()->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $vista);
        if (!$this->puedeVerGanancia()) {
            foreach (['pantalla', 'excel', 'pdf'] as $medio) {
                $cfg[$medio] = array_diff_key($cfg[$medio], array_flip(self::COLUMNAS_COSTO));
            }
        }
        if (str_starts_with($vista, 'NOMINA') && !$this->ventaComparable([(int) $_SESSION['id_empresa']])) {
            foreach (['pantalla', 'excel', 'pdf'] as $medio) {
                $cfg[$medio] = array_diff_key($cfg[$medio], ['venta' => 0, 'peso' => 0]);
            }
        }
        return $cfg;
    }

    /** Columnas de pantalla para el JS: [clave, titulo, clase]. */
    private function columnasJs(string $vista): array
    {
        $out = [];
        foreach ($this->columnas($vista)['pantalla'] as $clave => $col) {
            $out[] = ['clave' => $clave, 'titulo' => $col['titulo'], 'clase' => ColumnasReporte::claseAlinear($col['alinear']), 'tip' => $col['tip']];
        }
        return $out;
    }

    /** Datos de Ventas y Temporadas: salen de la misma consulta de ventas por día. */
    public function generarAjax(): void
    {
        $this->requireLeer();
        try {
            [$ids, $f] = $this->leerFiltros();
            $ver = $this->pestanas();
            $out = ['ok' => true];
            if (!empty($ver['ventas'])) {
                $out['columnas_ventas']    = $this->columnasJs('PRONOSTICO');
                $out['columnas_precision'] = $this->columnasJs('PRECISION');
            }
            if (!empty($ver['temporadas'])) {
                $out['columnas_temporadas'] = $this->columnasJs('TEMPORADAS');
            }
            $verGanancia = $this->puedeVerGanancia();
            session_write_close(); // la consulta puede tardar: no bloquear las demás pantallas

            $hoy       = date('Y-m-d');
            $historial = $this->service->historial($ids, $f, $hoy);
            if (!empty($ver['ventas'])) {
                $out['ventas'] = $this->service->pronostico($historial, $f['horizonte'], $hoy);
                $out['ver_ganancia'] = $verGanancia && $out['ventas']['estado'] === 'ok';
            }
            if (!empty($ver['temporadas'])) {
                $out['temporadas'] = $this->service->temporadas($historial) + ['lecturas' => PronosticosService::LECTURAS];
            }
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Margen y cobertura de costos: aparte, porque recorre el inventario y demora más. */
    public function gananciaAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('ventas');
        if (!$this->puedeVerGanancia()) {
            $this->json(['ok' => false, 'error' => 'No tiene permiso para esta acción.'], 403);
        }
        try {
            [$ids, $f] = $this->leerFiltros();
            session_write_close();
            $out = ['ok' => true, 'ganancia' => $this->service->ganancia($ids, $f, date('Y-m-d'))];
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Productos: aparte, porque recorre las líneas de los documentos. */
    public function productosAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('productos');
        try {
            [$ids, $f] = $this->leerFiltros();
            $columnas  = $this->columnasJs('PRODUCTOS');
            session_write_close();
            $p = PronosticosService::buscar('productos', $this->service->productos($ids, $f, $f['ventana'], $f['comparar'], date('Y-m-d')), $f['buscar_productos'], $f['elegido_productos']);
            $p['filas'] = self::recortar($p['filas']);
            $out = ['ok' => true, 'columnas' => $columnas, 'lista' => $p];
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Clientes. El teléfono solo viaja al navegador si su columna está visible. */
    public function clientesAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('clientes');
        try {
            [$ids, $f] = $this->leerFiltros();
            $columnas  = $this->columnasJs('CLIENTES');
            session_write_close();
            $p = PronosticosService::buscar('clientes', $this->service->clientes($ids, $f, date('Y-m-d')), $f['buscar_clientes'], $f['elegido_clientes']);
            $visibles   = array_flip(array_column($columnas, 'clave')) + ['lectura' => 0];
            $p['filas'] = array_map(static fn (array $r): array => array_intersect_key($r, $visibles), self::recortar($p['filas']));
            $out = ['ok' => true, 'columnas' => $columnas, 'lista' => $p];
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Precios de venta. Sin permiso de ganancia, el costo no se consulta ni viaja nada de él. */
    public function preciosAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('precios');
        try {
            [$ids, $f] = $this->leerFiltros();
            $columnas  = $this->columnasJs('PRECIOS');
            $conCosto  = $this->puedeVerGanancia();
            session_write_close();
            $p = PronosticosService::buscar('precios', $this->service->precios($ids, $f, $f['simular'], $conCosto, date('Y-m-d')), $f['buscar_precios'], $f['elegido_precios']);
            $p['ver_ganancia'] = $conCosto;
            $p['filas'] = self::recortar($p['filas']);
            $out = ['ok' => true, 'columnas' => $columnas, 'lista' => $p];
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Compras: el mismo pronóstico de Ventas, con lo comprado. */
    public function comprasAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('compras');
        try {
            [$ids, $f] = $this->leerFiltros();
            $out = ['ok' => true, 'columnas_compras' => $this->columnasJs('COMPRAS'), 'columnas_precision' => $this->columnasJs('COMPRAS_PRECISION')];
            $solo = $this->soloUsuario();
            session_write_close();
            $hoy = date('Y-m-d');
            $out['compras'] = $this->service->pronostico($this->service->historialCompras($ids, $solo, $hoy), $f['horizonte'], $hoy);
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Precios de compra. */
    public function costosAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('costos');
        try {
            [$ids, $f] = $this->leerFiltros();
            $columnas  = $this->columnasJs('COSTOS');
            $solo      = $this->soloUsuario();
            session_write_close();
            $p = PronosticosService::buscar('costos', $this->service->costos($ids, $solo, $f['ventana'], date('Y-m-d')), $f['buscar_costos'], $f['elegido_costos']);
            $p['filas'] = self::recortar($p['filas']);
            $out = ['ok' => true, 'columnas' => $columnas, 'lista' => $p];
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Pestaña Nómina: solo totales, nunca el sueldo de una persona. */
    public function nominaAjax(): void
    {
        $this->requireLeer();
        $this->requirePestana('nomina');
        try {
            [$ids, $f] = $this->leerFiltros();
            $out = ['ok' => true];
            foreach (['nomina' => 'NOMINA', 'decimos' => 'NOMINA_DECIMOS', 'roles' => 'NOMINA_ROLES'] as $k => $vista) {
                $out['columnas_' . $k] = $this->columnasJs($vista);
            }
            $ids      = $this->empresasNomina($ids);
            $verVenta = $this->ventaComparable($ids);
            session_write_close();
            $out['nomina'] = $this->datosNomina($ids, $f, $verVenta, date('Y-m-d'));
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json($out);
    }

    /** Establecimientos cuya nómina puede ver (en el consolidado, el permiso es de cada uno). */
    private function empresasNomina(array $ids): array
    {
        return array_values(array_filter($ids, fn ($id): bool => $this->puedeVerNomina((int) $id)));
    }

    /** La nómina es de toda la empresa: solo se compara con la venta si el usuario la ve completa. */
    private function ventaComparable(array $ids): bool
    {
        return !empty($this->pestanas()['ventas']) && !AlcanceRegistros::restringe($this->alcanceUsuario($ids));
    }

    private function datosNomina(array $ids, array $f, bool $verVenta, string $hoy): array
    {
        $ventas = [];
        if ($verVenta) {
            $historial = $this->service->historial($ids, ['tipo_documento' => 'TODOS'], $hoy);
            $ventas    = $historial['serie'] + array_column($this->service->pronostico($historial, $f['horizonte'], $hoy)['filas'], 'pronostico', 'clave');
        }
        return PronosticoNominaService::crear()->pronostico($ids, $f['horizonte'], $ventas, $hoy) + ['ver_venta' => $verVenta];
    }

    /**
     * Sugerencias del buscador: catálogo de clientes o de productos de venta, como en el Reporte
     * de Ventas; en Precios de compra, proveedores e ítems de las facturas recibidas. Solo nombre
     * y código/identificación.
     */
    public function sugerirAjax(): void
    {
        $this->requireLeer();
        $pestana = (string) ($_REQUEST['pestana'] ?? '');
        $pestana = in_array($pestana, self::LISTAS, true) ? $pestana : 'productos';
        $this->requirePestana($pestana);
        $q = mb_substr(trim((string) ($_REQUEST['q'] ?? '')), 0, 100);
        $items = [];
        try {
            if (mb_strlen($q) >= 2) {
                [$ids] = $this->leerFiltros();
                $solo  = $this->soloUsuario();
                session_write_close();
                foreach ($ids as $id) {
                    if ($pestana === 'costos') {
                        foreach ((new ProveedorRepository())->getListado($id, $q, 1, 5, 'razon_social', 'ASC')['rows'] as $r) {
                            $items[$r['identificacion']] ??= ['clave' => (string) $r['identificacion'], 'nombre' => (string) $r['razon_social']];
                        }
                        // Los ítems salen de facturas: a quien solo ve las suyas no se le sugieren.
                        foreach ($solo === null ? (new ReporteComprasRepository())->buscarItems($id, $q, self::MAX_SUGERENCIAS) : [] as $r) {
                            $items['|' . $r['valor']] ??= ['clave' => '', 'nombre' => (string) $r['valor']];
                        }
                        continue;
                    }
                    $filas = $pestana === 'clientes'
                        ? (new ClienteRepository())->getListado($id, $q, 1, self::MAX_SUGERENCIAS, 'nombre', 'ASC')['rows']
                        : (new ProductoRepository())->getListado($id, $q, 1, self::MAX_SUGERENCIAS, 'nombre', 'ASC', null, 'venta')['rows'];
                    foreach ($filas as $r) {
                        $clave = trim((string) ($pestana === 'clientes' ? $r['identificacion'] : $r['codigo']));
                        $items[$clave . '|' . ($clave === '' ? $r['nombre'] : '')] ??= ['clave' => $clave, 'nombre' => (string) $r['nombre']];
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        $this->json(['ok' => true, 'items' => array_slice(array_values($items), 0, self::MAX_SUGERENCIAS)]);
    }

    /** Los primeros MAX_FILAS de cada lectura (ya vienen ordenadas por importancia). */
    private static function recortar(array $filas): array
    {
        $van = [];
        return array_values(array_filter($filas, static function (array $r) use (&$van): bool {
            $van[$r['lectura']] = ($van[$r['lectura']] ?? 0) + 1;
            return $van[$r['lectura']] <= self::MAX_FILAS;
        }));
    }

    private function fallo(\Throwable $e, string $accion): never
    {
        \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => $accion]);
        $this->json(['ok' => false, 'error' => 'No se pudo completar: ' . $e->getMessage()]);
    }

    // ─── Exportaciones ─────────────────────────────────────────────────────

    /**
     * Listados que lleva la exportación de una pestaña, iguales a los de la pantalla. Cada uno:
     * título, cfg (columnas por medio), filas (valores por clave) y suma (columnas que totalizan).
     *
     * @return array{0: list<array>, 1: list<array>, 2: string} [listados, indicadores del PDF, nota al pie]
     */
    private function listados(string $pestana, array $ids, array $f): array
    {
        $hoy = date('Y-m-d');
        if ($pestana === 'productos') {
            return $this->listadoProductos($ids, $f, $hoy);
        }
        if ($pestana === 'clientes') {
            return $this->listadoClientes($ids, $f, $hoy);
        }
        if ($pestana === 'precios') {
            return $this->listadoPrecios($ids, $f, $hoy);
        }
        if ($pestana === 'costos') {
            return $this->listadoCostos($ids, $f, $hoy);
        }
        if ($pestana === 'nomina') {
            return $this->listadoNomina($ids, $f, $hoy);
        }
        $compras   = $pestana === 'compras';
        $historial = $compras ? $this->service->historialCompras($ids, $this->soloUsuario(), $hoy) : $this->service->historial($ids, $f, $hoy);

        if ($pestana === 'temporadas') {
            $t   = $this->service->temporadas($historial);
            $cfg = $this->columnas('TEMPORADAS');
            // Una columna por año, después del mes (dependen de los datos: no están en el catálogo).
            $anios = [];
            foreach ($t['anios'] as $a) {
                $anios['a' . $a] = ['titulo' => (string) $a, 'corto' => (string) $a, 'excel' => [(string) $a], 'alinear' => 'der', 'ancho' => 11.0];
            }
            foreach (['excel', 'pdf'] as $medio) {
                $cfg[$medio] = array_slice($cfg[$medio], 0, 1, true) + $anios + array_slice($cfg[$medio], 1, null, true);
            }
            $filas = [];
            foreach ($t['filas'] as $r) {
                foreach ($t['anios'] as $a) {
                    $r['a' . $a] = $r['anios'][$a]['venta'] ?? null;
                }
                $r['lectura'] = PronosticosService::LECTURAS[$r['lectura']];
                $filas[] = $r;
            }
            $nota = $t['meses_faltan'] > 0
                ? 'Faltan ' . $t['meses_faltan'] . ' meses de historial para confirmar temporadas.' : '';
            return [[['titulo' => 'Temporadas', 'cfg' => $cfg, 'filas' => $filas, 'suma' => array_keys($anios)]], [], $nota];
        }

        $p = $this->service->pronostico($historial, $f['horizonte'], $hoy);
        if ($p['estado'] !== 'ok') {
            throw new \RuntimeException('Con estos filtros no hay historial suficiente para pronosticar.');
        }
        $nota = 'El pronóstico es una estimación basada en las ' . ($compras ? 'compras pasadas' : 'ventas pasadas') . '. El rango acierta en alrededor de 8 de cada 10 casos.';
        if (!$compras && $this->puedeVerGanancia()) {
            $g = $this->service->ganancia($ids, $f, $hoy);
            $p = PronosticosService::conGanancia($p, $g);
            if (!$g['confiable']) {
                $nota .= ' La ganancia no se estima: solo el ' . $g['cobertura'] . ' % de lo vendido tiene costo.';
            }
        }
        $kpis = [
            ['Cierre estimado de ' . $p['mes_actual'], self::dinero($p['cierre']['valor']), true],
            [$compras ? 'Comprado hasta hoy' : 'Vendido hasta hoy', self::dinero($p['vendido'])],
            ['Próximos ' . $p['horizonte'] . ' meses', self::dinero($p['total'])],
            ['Desvío promedio', $p['error'] !== null ? $p['error'] . ' %' : '—'],
        ];
        return [[
            ['titulo' => $compras ? 'Pronóstico de compras' : 'Pronóstico', 'cfg' => $this->columnas($compras ? 'COMPRAS' : 'PRONOSTICO'), 'filas' => $p['filas'], 'suma' => ['pronostico', 'anterior', 'ganancia']],
            ['titulo' => 'Precisión', 'cfg' => $this->columnas($compras ? 'COMPRAS_PRECISION' : 'PRECISION'), 'filas' => $p['precision'], 'suma' => ['real', 'pronostico', 'diferencia']],
        ], $kpis, $nota . ' Método: ' . $p['metodo'] . '.'];
    }

    private function listadoProductos(array $ids, array $f, string $hoy): array
    {
        $p = PronosticosService::buscar('productos', $this->service->productos($ids, $f, $f['ventana'], $f['comparar'], $hoy), $f['buscar_productos'], $f['elegido_productos']);
        if ($p['estado'] !== 'ok') {
            throw new \RuntimeException('Con estos filtros no hay historial suficiente para comparar.');
        }
        $lecturas = PronosticosService::LECTURAS_PRODUCTO;
        [$titulo, $filas] = self::porLectura('Productos', $p['filas'], $lecturas);

        $kpis = [];
        foreach (['cae' => '#dc3545', 'dejo' => '#dc3545', 'sube' => '#198754', 'nuevo' => ''] as $l => $color) {
            $r = $p['resumen'][$l];
            $kpis[] = [$lecturas[$l] . ' (' . $r['cuantos'] . ')', self::dinero($r['cambio']) . ' al mes', false, $color];
        }
        $nota = 'Promedio mensual de ' . $p['periodo_ahora'] . ' contra ' . $p['periodo_antes'] . '.'
            . ($p['base'] === 'anterior' ? ' Al comparar con los meses anteriores, parte del cambio puede deberse a la temporada.' : '');
        return [[['titulo' => $titulo, 'cfg' => $this->columnas('PRODUCTOS'), 'filas' => $filas, 'suma' => ['antes', 'ahora', 'cambio']]], $kpis, $nota];
    }

    private function listadoClientes(array $ids, array $f, string $hoy): array
    {
        $p = PronosticosService::buscar('clientes', $this->service->clientes($ids, $f, $hoy), $f['buscar_clientes'], $f['elegido_clientes']);
        $lecturas = PronosticosService::LECTURAS_CLIENTE;
        [$titulo, $filas] = self::porLectura('Clientes', $p['filas'], $lecturas);
        $kpis = [];
        foreach (['dejando' => '#dc3545', 'dejo' => '#dc3545', 'al_dia' => '#198754'] as $l => $color) {
            $r = $p['resumen'][$l];
            $kpis[] = [$lecturas[$l] . ' (' . $r['cuantos'] . ')', self::dinero($r['mensual']) . ' al mes', false, $color];
        }
        $nota = 'Compras de los últimos 24 meses. Cada cliente se compara con su propio ritmo de compra.'
            . ($p['consumidor_final'] > 0 ? ' No incluye consumidor final.' : '');
        return [[['titulo' => $titulo, 'cfg' => $this->columnas('CLIENTES'), 'filas' => $filas, 'suma' => ['mensual']]], $kpis, $nota];
    }

    private function listadoPrecios(array $ids, array $f, string $hoy): array
    {
        $conCosto = $this->puedeVerGanancia();
        $p = PronosticosService::buscar('precios', $this->service->precios($ids, $f, $f['simular'], $conCosto, $hoy), $f['buscar_precios'], $f['elegido_precios']);
        if ($p['estado'] !== 'ok') {
            throw new \RuntimeException('Con estos filtros no hay historial suficiente para revisar precios.');
        }
        $lecturas = PronosticosService::LECTURAS_PRECIO;
        [$titulo, $filas] = self::porLectura('Precios de venta', $p['filas'], $lecturas);
        $kpis = [];
        foreach (['subio_menos', 'subio_igual', 'bajo_mas', 'bajo_igual'] as $l) {
            $r = $p['resumen'][$l];
            $kpis[] = [$lecturas[$l] . ' (' . $r['cuantos'] . ')', self::dinero($r['impacto']) . ' al mes', false, $r['impacto'] < 0 ? '#dc3545' : '#198754'];
        }
        $nota = 'Precio cobrado de verdad: sin IVA y con descuentos. El efecto en unidades ya descuenta cómo se movió el resto del negocio.';
        if ($conCosto && $p['con_costo'] > 0) {
            $nota .= ' Unidades para ganar igual: si el precio cambia ' . sprintf('%+d', $f['simular']) . ' %.';
        }
        return [[['titulo' => $titulo, 'cfg' => $this->columnas('PRECIOS'), 'filas' => $filas, 'suma' => ['impacto', 'ganancia', 'venta']]], $kpis, $nota];
    }

    private function listadoCostos(array $ids, array $f, string $hoy): array
    {
        $p = PronosticosService::buscar('costos', $this->service->costos($ids, $this->soloUsuario(), $f['ventana'], $hoy), $f['buscar_costos'], $f['elegido_costos']);
        $lecturas = PronosticosService::LECTURAS_COSTO;
        [$titulo, $filas] = self::porLectura('Precios de compra', $p['filas'], $lecturas);
        $kpis = [];
        foreach (['subio' => '#dc3545', 'bajo' => '#198754'] as $l => $color) {
            $r = $p['resumen'][$l];
            $kpis[] = [$lecturas[$l] . ' (' . $r['cuantos'] . ')', self::dinero($r['impacto']) . ' al mes', false, $color];
        }
        $nota = 'Precio por unidad, sin IVA y con descuentos. Lo comprado desde el ' . $p['desde'] . ' se compara con la última compra anterior a esa fecha (hasta 12 meses antes) al mismo proveedor.';
        return [[['titulo' => $titulo, 'cfg' => $this->columnas('COSTOS'), 'filas' => $filas, 'suma' => ['gasto', 'impacto']]], $kpis, $nota];
    }

    private function listadoNomina(array $ids, array $f, string $hoy): array
    {
        $ids = $this->empresasNomina($ids);
        $p   = $this->datosNomina($ids, $f, $this->ventaComparable($ids), $hoy);
        if ($p['estado'] !== 'ok') {
            throw new \RuntimeException('No hay empleados activos con sueldo y período de trabajo registrados.');
        }
        $kpis = [
            ['Sueldos e IESS de ' . $p['mes']['nombre'], self::dinero($p['mes']['costo']), true],
            ['Apartar al mes para décimos', self::dinero($p['apartar'])],
            ['Mes más pesado: ' . $p['pesado']['nombre'], self::dinero($p['pesado']['total'])],
        ];
        if ($p['ver_venta']) {
            $kpis[] = ['Parte de la venta', $p['peso'] !== null ? $p['peso'] . ' %' : '—'];
        }
        $nota = 'Los meses estimados usan las fichas de hoy de cada empleado, más el promedio de horas extra, comisiones y otros ingresos variables del último año. No incluyen utilidades, liquidaciones ni contrataciones futuras.'
            . ($p['sbu'] !== null ? ' Con el salario básico de ' . $p['sbu']['anio'] . ' (' . self::dinero($p['sbu']['valor']) . ').' : '');
        $listados = [['titulo' => 'Pronóstico de nómina', 'cfg' => $this->columnas('NOMINA'), 'filas' => $p['filas'], 'suma' => ['rol', 'iess', 'decimos', 'total', 'apartar', 'venta']]];
        if ($p['decimos']) {
            $listados[] = ['titulo' => 'Próximos décimos', 'encabezado' => 'Décimos de los próximos meses', 'cfg' => $this->columnas('NOMINA_DECIMOS'), 'filas' => $p['decimos'], 'suma' => ['valor']];
        }
        if ($p['historia']) {
            $listados[] = ['titulo' => 'Roles pasados', 'encabezado' => 'Lo que costaron los roles pasados', 'cfg' => $this->columnas('NOMINA_ROLES'), 'filas' => array_reverse($p['historia']), 'suma' => ['rol', 'iess', 'decimos', 'total', 'venta']];
        }
        return [$listados, $kpis, $nota];
    }

    /** Título y filas de la lectura pedida (todas si no se pidió ninguna), ya con su texto. */
    private static function porLectura(string $titulo, array $filas, array $lecturas): array
    {
        $lectura = (string) ($_REQUEST['lectura'] ?? '');
        if (isset($lecturas[$lectura])) {
            $titulo .= ' - ' . $lecturas[$lectura];
            $filas   = array_values(array_filter($filas, static fn (array $r): bool => $r['lectura'] === $lectura));
        }
        return [$titulo, array_map(static fn (array $r): array => array_merge($r, ['lectura' => $lecturas[$r['lectura']]]), $filas)];
    }

    public static function dinero(float $v): string
    {
        return ($v < 0 ? '-$' : '$') . number_format(abs($v), 2);
    }

    private static function esPorcentaje(string $clave): bool
    {
        return in_array($clave, ['variacion', 'desvio', 'indice', 'var_unidades', 'var_precio', 'efecto', 'margen', 'equilibrio', 'peso'], true);
    }

    /** Unidades: número con decimales, sin signo de dólar. */
    private static function esCantidad(string $clave): bool
    {
        return in_array($clave, ['uds_antes', 'uds'], true);
    }

    /** Un precio por unidad puede llevar hasta 4 decimales. */
    private static function esPrecio(string $clave): bool
    {
        return in_array($clave, ['precio_antes', 'precio'], true);
    }

    private static function esEntero(string $clave): bool
    {
        return in_array($clave, ['compras', 'cada', 'sin_comprar', 'personas', 'faltan'], true);
    }

    private function describirFiltros(array $f, string $pestana): array
    {
        if ($pestana === 'nomina') {
            return ['Contenido' => 'Totales de la empresa, sin sueldos por persona', 'Roles' => 'Mensuales, solo producción']
                + ($f['alcance'] === 'CONSOLIDADO' ? ['Establecimientos' => 'Todos (consolidado)'] : []);
        }
        if (in_array($pestana, ['compras', 'costos'], true)) {
            return ['Documentos' => $pestana === 'compras' ? 'Compras y liquidaciones de compra - Notas de crédito' : 'Compras y liquidaciones de compra']
                + ($this->soloUsuario() !== null ? ['Alcance' => 'Solo las que registró el usuario'] : [])
                + ['Valores' => 'Sin IVA, solo producción']
                + (($f['buscar_' . $pestana] ?? '') !== '' ? ['Búsqueda' => $f['buscar_' . $pestana]] : [])
                + ($f['alcance'] === 'CONSOLIDADO' ? ['Establecimientos' => 'Todos (consolidado)'] : []);
        }
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $nombre = static function (array $lista, int $id): string {
            foreach ($lista as $r) {
                if ((int) $r['id'] === $id) {
                    return (string) $r['nombre'];
                }
            }
            return 'Todos';
        };
        [$vendedores, $fijo] = $this->vendedoresFiltro();
        $txt = [
            'Documentos' => PronosticosRules::DOCUMENTOS[$f['tipo_documento']],
            'Vendedor'   => $fijo ? (string) ($vendedores[0]['nombre'] ?? 'Solo sus documentos') : $nombre($vendedores, (int) $f['id_vendedor_elegido']),
            'Categoría'  => (int) $f['id_categoria_elegida'] > 0
                ? $nombre((new CategoriaRepository())->getCombo($idEmpresa), (int) $f['id_categoria_elegida']) : 'Todas',
            'Valores'    => 'Sin IVA, solo producción',
        ];
        if (($f['buscar_' . $pestana] ?? '') !== '') {
            $txt['Búsqueda'] = $f['buscar_' . $pestana];
        }
        if ($f['alcance'] === 'CONSOLIDADO') {
            $txt['Establecimientos'] = 'Todos (consolidado)';
        }
        return $txt;
    }

    private function pestanaPedida(): string
    {
        $p = (string) ($_REQUEST['pestana'] ?? 'ventas');
        $p = in_array($p, self::PESTANAS, true) ? $p : 'ventas';
        $this->requirePestana($p);
        return $p;
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $pestana = $this->pestanaPedida();
        try {
            [$ids, $f] = $this->leerFiltros();
            [$listados, , $nota] = $this->listados($pestana, $ids, $f);
            $empresa = (new \App\models\Empresa())->getPorId((int) $_SESSION['id_empresa']) ?? [];
            $svc = new ReportService();
            $libro = null;
            foreach ($listados as $l) {
                $cols = $l['cfg']['excel'];
                $headers = $formatos = $filas = [];
                foreach ($cols as $clave => $col) {
                    $headers[] = $col['excel'][0] . (self::esPorcentaje($clave) && !str_contains($col['excel'][0], '%') ? ' %' : '');
                    if ($col['alinear'] === 'der') {
                        $formatos[count($headers)] = self::esPorcentaje($clave) ? '#,##0.0' : (self::esEntero($clave) ? '#,##0' : (self::esPrecio($clave) ? '#,##0.00##' : '#,##0.00'));
                    }
                }
                foreach ($l['filas'] as $r) {
                    $filas[] = array_map(static fn (string $c) => $r[$c] ?? '', array_keys($cols));
                }
                if ($libro === null) {
                    $libro = $svc->construirSpreadsheet($headers, $filas, $l['titulo'], ($empresa['nombre'] ?? '') . ' - Pronósticos',
                        $this->describirFiltros($f, $pestana) + ($nota !== '' ? ['Nota' => $nota] : []), $formatos);
                } else {
                    $svc->agregarHoja($libro, $headers, $filas, $l['titulo'], $formatos);
                }
            }
            $svc->descargarSpreadsheet($libro, 'Pronosticos_' . $pestana);
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $pestana = $this->pestanaPedida();
        try {
            [$ids, $f] = $this->leerFiltros();
            $pdf = $this->armarPdf($pestana, $ids, $f);
            $pdf->output('Pronosticos_' . $pestana . '_' . date('Ymd_His') . '.pdf', 'D');
        } catch (\Throwable $e) {
            $this->fallo($e, __FUNCTION__);
        }
        exit;
    }

    private function armarPdf(string $pestana, array $ids, array $f): \Spipu\Html2Pdf\Html2Pdf
    {
        [$listados, $kpis, $nota] = $this->listados($pestana, $ids, $f);
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $empresa    = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
        $horizontal = (bool) $listados[0]['cfg']['horizontal'];

        $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
        foreach ($listados as $i => $l) {
            if (in_array($pestana, self::LISTAS, true) && count($l['filas']) > self::MAX_FILAS) {
                $nota .= ' Se muestran los ' . self::MAX_FILAS . ' primeros de ' . count($l['filas']) . '; el total es de los mostrados y el Excel los lleva todos.';
                $l['filas'] = array_slice($l['filas'], 0, self::MAX_FILAS);
            }
            $columnas = $l['cfg']['pdf'];
            $pt = ColumnasReporte::fuentePdf(count($columnas), $horizontal);
            $w  = ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => (float) $c['ancho'], $columnas));
            $cols = [];
            foreach ($columnas as $clave => $col) {
                $c = ['lbl' => $col['corto'], 'w' => $w[$clave], 'cls' => ColumnasReporte::claseAlinear($col['alinear'])];
                $c['val'] = static function (array $r) use ($clave): string {
                    $v = $r[$clave] ?? null;
                    if ($v === null || $v === '') {
                        return '—';
                    }
                    if (!is_int($v) && !is_float($v)) {
                        return htmlspecialchars((string) $v);
                    }
                    if (self::esEntero($clave)) {
                        return number_format((float) $v);
                    }
                    if (self::esCantidad($clave)) {
                        return number_format((float) $v, 2);
                    }
                    if (self::esPrecio($clave)) {
                        return '$' . number_format((float) $v, abs($v) < 1 ? 4 : 2);
                    }
                    return self::esPorcentaje($clave)
                        ? ($v > 0 && !in_array($clave, ['desvio', 'margen', 'peso'], true) ? '+' : '') . number_format((float) $v, 1) . ' %'
                        : self::dinero((float) $v);
                };
                if (in_array($clave, $l['suma'], true)) {
                    $c['tot'] = static fn (array $rs): float => array_sum(array_map(static fn (array $r): float => (float) ($r[$clave] ?? 0), $rs));
                    $c['fmt'] = [self::class, 'dinero'];
                }
                $cols[] = $c;
            }
            $antes = $i === 0
                ? ReportePdf::inicio($pt, ReportePdf::encabezado($idEmpresa, (string) ($empresa['nombre'] ?? ''), 'Pronósticos', $l['titulo'])
                    . ReportePdf::filtros($this->describirFiltros($f, $pestana)) . ReportePdf::indicadores($kpis))
                : '<h4 style="margin-top:10px;font-size:10pt;">' . ($l['encabezado'] ?? '¿Qué tan bien habría acertado? Meses ya cerrados') . '</h4>';
            $despues = $i === count($listados) - 1 ? '<div style="font-size:7pt;color:#555;margin-top:8px;">' . htmlspecialchars($nota) . '</div>' : '';
            ReportePdf::escribirListado($pdf, $pt, $antes, $cols, $l['filas'], 'TOTAL', 'Sin datos con estos filtros.', $despues);
        }
        return $pdf;
    }
}
