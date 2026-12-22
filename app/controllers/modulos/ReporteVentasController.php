<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\core\Controller;
use App\Helpers\IdentificacionTercero;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\ReporteVentasRepository;

class ReporteVentasController extends BaseModuloController
{
    private ReporteVentasRepository $repository;

    protected function getRutaModulo(): string
    {
        return 'modulos/reporte_ventas';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new ReporteVentasRepository();
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $prefsVista = \App\Helpers\PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        
        // Obtener tarifas IVA para el filtro
        $facturaRepo = new \App\repositories\modulos\FacturaVentaRepository();
        $tarifasIva = $facturaRepo->getTarifasIva();

        // Obtener los años disponibles para el filtro
        $anios = $this->repository->getAniosDisponibles($idEmpresa);

        // Vendedores para el selector del filtro. Restringido (§6): solo su propio
        // vendedor, fijo (o vacío si no es vendedor), y el catálogo no se manda al HTML.
        // Con "Vendedores que puede ver" (permisos-modulos): solo los que le dejaron
        // visibles, a elegir; si queda uno solo, también fijo.
        $alcance      = $this->alcanceUsuario([$idEmpresa]);
        $restringido  = \App\Helpers\AlcanceRegistros::restringe($alcance);
        if (!$restringido) {
            $vendedores = (new \App\repositories\modulos\VendedorRepository())->getVendedoresActivos($idEmpresa);
        } elseif (\App\Helpers\AlcanceRegistros::restringe($this->alcanceBase([$idEmpresa]))) {
            $vendedores = \App\Helpers\AlcanceRegistros::vendedorPropio($alcance, $idEmpresa, (int) $_SESSION['id_usuario']);
        } else {
            $vendedores = (new \App\repositories\modulos\VendedorVisibleRepository())
                ->getVendedoresPorIds($idEmpresa, \App\Helpers\AlcanceRegistros::idsVendedor($alcance));
        }
        $vendedorFijo = $restringido && count($vendedores) <= 1;

        // Cajeros (usuario responsable del documento) para el filtro y la agrupación. Al
        // usuario restringido por su alcance propio (§6) no se le manda la lista: ya lo
        // acota. Quien solo tiene vendedores ocultos sí la conserva.
        $cajeros = \App\Helpers\AlcanceRegistros::restringe($this->alcanceBase([$idEmpresa]))
            ? []
            : $this->repository->getCajerosCombo($idEmpresa, (int) $_SESSION['id_usuario']);

        // Consolidado por establecimientos (mismo selector que Cuentas por Cobrar/Pagar): solo
        // aparece si la empresa activa es la matriz del grupo RUC y el usuario tiene acceso a
        // al menos otro establecimiento (ver EmpresaRepository::getIdsConsolidadoDesdeMatriz).
        $empresaRepo      = new EmpresaRepository();
        $idsConsolidado   = $empresaRepo->getIdsConsolidadoDesdeMatriz($idEmpresa, (int) $_SESSION['id_usuario']);
        $establecimientos = $idsConsolidado ? $empresaRepo->getEtiquetasEstablecimiento($idsConsolidado) : [];

        // Marcas y categorías de la empresa activa para los selectores del filtro.
        $marcas     = (new \App\repositories\modulos\MarcaRepository())->getCombo($idEmpresa);
        $categorias = (new \App\repositories\modulos\CategoriaRepository())->getCombo($idEmpresa);

        $this->viewWithLayout('layouts.main', 'modulos/reporte_ventas/index', [
            'titulo'      => 'Reporte de Ventas',
            'perm'        => $this->getPermisos(),
            'vistaConfig' => $prefsVista,
            // Orden guardado por el usuario al hacer clic en las cabeceras (lo escribe el JS
            // con CMG_guardarVista). Si la columna no aplica a la agrupación elegida, la vista
            // la descarta y el repositorio usa el orden por defecto de ese modo.
            'ordenCol'    => (string) ($prefsVista['__ordenCol__'] ?? ''),
            'ordenDir'    => strtoupper((string) ($prefsVista['__ordenDir__'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
            'rutaModulo'  => $this->getRutaModulo(),
            'tarifasIva'  => $tarifasIva,
            'anios'       => $anios,
            'vendedores'  => $vendedores,
            'vendedorFijo' => $vendedorFijo,
            'cajeros'     => $cajeros,
            'marcas'      => $marcas,
            'categorias'  => $categorias,
            'puedeConsolidar'  => !empty($idsConsolidado),
            'establecimientos' => $establecimientos,
            // Columnas que la empresa ocultó en pantalla, por vista (botón «Personalizar»)
            'columnasOcultas'  => $this->ocultasPantallaPorVista(),
            // Vistas de rentabilidad (muestran el costo): pestaña «Rentabilidad» de permisos-modulos.
            'verRentabilidad'  => $this->puedeVerRentabilidad(),
            'fullWidth'   => true,
            'base'        => BASE_URL
        ]);
    }

    // ─── Personalización por empresa (botón «Personalizar») ───────────────────
    // Catálogo: App\Helpers\ColumnasReporte. Cada medio (pantalla, Excel, PDF) conserva
    // sus columnas de siempre y aquí solo se quitan las que la empresa ocultó. Las columnas
    // que dependen de los datos (meses, categorías, Motivo, Estab.) no están en el catálogo
    // y siempre se muestran.

    /** Orientación del PDF pedida por la empresa: 'auto' (la de siempre), 'P' o 'L'. */
    private static string $orientacionPdf = 'auto';

    /** Configuración resuelta de la vista que corresponde a la agrupación. */
    private function personalizacion(string $agrupar): array
    {
        $ruta  = $this->getRutaModulo();
        $vista = isset(\App\Helpers\ColumnasReporte::vistas($ruta)[$agrupar]) ? $agrupar : 'NINGUNO';
        $res   = \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $ruta, $vista);
        $todas = \App\Helpers\ColumnasReporte::columnas($ruta, $vista);
        $out   = ['orientacion' => (string) $res['orientacion']];
        foreach (['pantalla', 'excel', 'pdf'] as $medio) {
            $out[$medio] = array_fill_keys(array_keys(array_diff_key($todas, $res[$medio])), true);
        }
        return $out;
    }

    /** Columnas ocultas de una agrupación en un medio ('pantalla' | 'excel' | 'pdf'): clave => true. */
    private function ocultas(string $agrupar, string $medio): array
    {
        return $this->personalizacion($agrupar)[$medio];
    }

    /** Para la vista: por cada agrupación, las claves ocultas en pantalla. */
    private function ocultasPantallaPorVista(): array
    {
        $out = [];
        foreach (array_keys(\App\Helpers\ColumnasReporte::vistas($this->getRutaModulo())) as $vista) {
            $out[$vista] = array_keys($this->ocultas((string) $vista, 'pantalla'));
        }
        return $out;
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

    /**
     * Fila de totales de la pantalla. $celdas va en el orden de la tabla: clave => <td> del
     * total, o null si esa columna no totaliza. La etiqueta ocupa las columnas visibles que
     * van antes del primer total; las que no totalizan después quedan vacías.
     */
    private static function filaTotalesHtml(string $etiqueta, array $celdas, array $ocultas): string
    {
        $lider = 0;
        $enLider = true;
        $html = '';
        foreach ($celdas as $clave => $td) {
            if (isset($ocultas[$clave])) {
                continue;
            }
            if ($td === null) {
                if ($enLider) {
                    $lider++;
                } else {
                    $html .= '<td></td>';
                }
                continue;
            }
            $enLider = false;
            $html .= $td;
        }
        $etq = $lider > 0 ? "<td class='ps-4'" . ($lider > 1 ? " colspan='{$lider}'" : '') . ">{$etiqueta}</td>" : '';
        return "<tr class='table-light fw-bold rv-fila-total'>{$etq}{$html}</tr>";
    }

    private function getFiltrosDesdeRequest(): array
    {
        $agrupar = strtoupper(trim((string) ($_REQUEST['agrupar_por'] ?? 'NINGUNO')));
        // Las vistas de rentabilidad muestran el costo: solo para quien tiene visible la
        // pestaña «Rentabilidad» (permisos-modulos). Si no, el reporte sale detallado.
        if (self::esRentabilidad($agrupar) && !$this->puedeVerRentabilidad()) {
            $agrupar = 'NINGUNO';
        }
        $filtros = [
            'tipo_documento' => $_REQUEST['tipo_documento'] ?? 'FACTURA',
            'agrupar_por'    => isset(self::AGRUPACION_LBL[$agrupar]) ? $agrupar : 'NINGUNO',
            'fecha_desde'    => $_REQUEST['fecha_desde'] ?? '',
            'fecha_hasta'    => $_REQUEST['fecha_hasta'] ?? '',
            'id_cliente'     => $_REQUEST['id_cliente'] ?? '',
            'id_vendedor'    => (int)($_REQUEST['id_vendedor'] ?? 0),
            // Cajero = usuario responsable del documento (columna "Cajero" del detallado).
            'id_cajero'      => (int)($_REQUEST['id_cajero'] ?? 0),
            'id_producto'    => $_REQUEST['id_producto'] ?? '',
            // Marca y categoría del producto (selectores). En consolidado, resolverAlcance()
            // los expande a las homónimas de los demás establecimientos.
            'id_marca'       => (int)($_REQUEST['id_marca'] ?? 0),
            'id_categoria'   => (int)($_REQUEST['id_categoria'] ?? 0),
            // Tipo de producto de la ficha: '01' solo bienes, '02' solo servicios, '' todos.
            'tipo_produccion' => in_array((string) ($_REQUEST['tipo_produccion'] ?? ''), ['01', '02'], true) ? (string) $_REQUEST['tipo_produccion'] : '',
            'producto_texto' => trim($_REQUEST['producto_texto'] ?? ''),
            'variante_texto' => trim($_REQUEST['variante_texto'] ?? ''),
            'estado'         => $_REQUEST['estado'] ?? 'TODOS',
            'buscar_info'    => trim($_REQUEST['buscar_info'] ?? ''),
            // Orden de la tabla: columna (una de la lista blanca del repositorio, propia de
            // cada agrupación) y dirección. Viajan dentro del formulario de filtros, así que
            // el Excel y el PDF —que serializan ese mismo formulario— salen con el mismo orden
            // que la pantalla. Vacío = el orden por defecto de cada agrupación.
            'orden_col'      => trim((string) ($_REQUEST['orden_col'] ?? '')),
            'orden_dir'      => strtoupper(trim((string) ($_REQUEST['orden_dir'] ?? ''))) === 'ASC' ? 'ASC' : 'DESC',
            // ESTABLECIMIENTO (solo la empresa activa) | CONSOLIDADO (todo el grupo RUC;
            // solo se honra desde la matriz — ver resolverAlcance()).
            'alcance'        => strtoupper(trim((string) ($_REQUEST['alcance'] ?? ''))),
            // Selector "Borradores": EXCLUIR (por defecto, solo documentos válidos) | INCLUIR
            // (válidos + borradores) | SOLO (solo borradores). Lo aplica el repositorio (condEstado).
            'borradores'     => match (strtoupper(trim((string) ($_REQUEST['borradores'] ?? '')))) {
                'INCLUIR' => 'INCLUIR',
                'SOLO'    => 'SOLO',
                default   => 'EXCLUIR',
            },
            // Selector "Anuladas", mismo esquema: EXCLUIR (por defecto) | INCLUIR (válidos +
            // anuladas) | SOLO (solo anuladas). Lo aplica el repositorio (condEstado).
            'anuladas'       => match (strtoupper(trim((string) ($_REQUEST['anuladas'] ?? '')))) {
                'INCLUIR' => 'INCLUIR',
                'SOLO'    => 'SOLO',
                default   => 'EXCLUIR',
            },
            // El alcance del usuario (§6: `id_vendedor_filtro` / `id_usuario_filtro`)
            // lo agrega resolverAlcance(), que ya conoce las empresas del reporte.
        ];
        // Filtros ocultos con «Personalizar» (por empresa o por usuario): no filtran. El
        // servidor fuerza su valor por defecto (catálogo ColumnasReporte, `param`) aunque el
        // navegador mande otro, p. ej. un favorito guardado antes de ocultarlo. Lo heredan la
        // pantalla, el Excel, el PDF y el detalle de rentabilidad, que leen de aquí.
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);
    }

    /**
     * Alcance del usuario (§6, ver App\Helpers\AlcanceRegistros): los niveles 2
     * y 3 y quien tenga acceso total ('t') ven todo; en el nivel 1 sin acceso
     * total, el vendedor vinculado al usuario ve solo lo de su vendedor (lo que
     * lleva su nombre y, sin vendedor, lo de sus clientes) y, si no es vendedor,
     * solo lo que él registró. Se resuelve del nivel, el permiso y la sesión,
     * nunca de la petición. Al ir
     * en los filtros lo heredan el listado, las estadísticas, el resumen de
     * estados y las exportaciones, que parten del mismo arreglo.
     */
    private function alcanceUsuario(array $idsEmpresa): array
    {
        // Sobre el alcance base se aplica "Vendedores que puede ver — Reporte de
        // Ventas" (permisos-modulos): a quien ve toda la empresa se le quitan los
        // vendedores que el administrador le ocultó. Sin ocultos, queda igual.
        return \App\Helpers\AlcanceRegistros::acotarAVendedoresVisibles(
            $this->alcanceBase($idsEmpresa),
            (int) ($_SESSION['id_usuario'] ?? 0),
            $idsEmpresa,
            $this->getRutaModulo()
        );
    }

    /** Alcance §6 puro (nivel, acceso total y vendedor vinculado), sin los vendedores ocultos. */
    private function alcanceBase(array $idsEmpresa): array
    {
        return \App\Helpers\AlcanceRegistros::resolver(
            $this->getPermisos(),
            (int) ($_SESSION['id_usuario'] ?? 0),
            $idsEmpresa
        );
    }

    /** Texto del filtro Cajero para la caja de filtros del PDF, la tirilla y el correo. */
    private function describirCajero(array $filtros): string
    {
        if (\App\Helpers\AlcanceRegistros::idUsuario($filtros) > 0) {
            return 'Solo sus documentos';
        }
        if (!empty($filtros['id_cajero'])) {
            $nombre = $this->repository->getNombreUsuario((int) $filtros['id_cajero']);
            return $nombre !== '' ? $nombre : '#' . (int) $filtros['id_cajero'];
        }
        return 'Todos';
    }

    /** Texto del selector "Borradores" para el encabezado del PDF/Excel ('' si es el por defecto). */
    private function describirBorradores(string $modo): string
    {
        return match ($modo) {
            'INCLUIR' => 'Incluye documentos en borrador',
            'SOLO'    => 'Solo documentos en borrador',
            default   => '',
        };
    }

    /** Texto de los selectores "Borradores" y "Anuladas" para la cabecera del Excel. */
    private function describirEstados(array $filtros): string
    {
        $anul = match ($filtros['anuladas'] ?? 'EXCLUIR') {
            'INCLUIR' => 'Incluye documentos anulados',
            'SOLO'    => 'Solo documentos anulados',
            default   => '',
        };
        return implode(' · ', array_filter([$this->describirBorradores((string) ($filtros['borradores'] ?? 'EXCLUIR')), $anul]));
    }

    /** ¿El reporte trae documentos que no son ventas válidas (borradores o anulados)? */
    private static function conOtrosEstados(array $filtros): bool
    {
        return ($filtros['borradores'] ?? 'EXCLUIR') !== 'EXCLUIR' || ($filtros['anuladas'] ?? 'EXCLUIR') !== 'EXCLUIR';
    }

    /**
     * Alcance del reporte. Devuelve [idsEmpresa, consolidado]. `alcance=CONSOLIDADO` solo se
     * honra si la empresa activa es la matriz del grupo RUC y hay hermanas accesibles para el
     * usuario; si no, se ignora en silencio. En consolidado, los filtros por id de cliente y
     * de producto se expanden a las filas hermanas (clientes y productos son tablas por
     * establecimiento: se cruzan por identificación y por código). El vendedor es por
     * establecimiento y no se expande.
     */
    private function resolverAlcance(int $idEmpresa, array &$filtros): array
    {
        $idsEmpresa  = [$idEmpresa];
        $consolidado = false;
        if (($filtros['alcance'] ?? '') === 'CONSOLIDADO') {
            $grupo = (new EmpresaRepository())->getIdsConsolidadoDesdeMatriz($idEmpresa, (int) $_SESSION['id_usuario']);
            if ($grupo) {
                $idsEmpresa  = $grupo;
                $consolidado = true;
            }
        }
        $filtros['alcance'] = $consolidado ? 'CONSOLIDADO' : 'ESTABLECIMIENTO';
        // Alcance del usuario (§6): se resuelve aquí porque en consolidado el vendedor
        // vinculado es uno por establecimiento. A un usuario restringido el filtro
        // Vendedor de la pantalla solo le sirve para elegir uno de los vendedores de su
        // alcance (los que le dejaron visibles); cualquier otro id se ignora.
        $filtros = \App\Helpers\AlcanceRegistros::acotarAVendedorElegido(
            array_merge($filtros, $this->alcanceUsuario($idsEmpresa))
        );
        // El Cajero se anula solo al restringido por su alcance propio (sus documentos
        // o los de su vendedor): a ese la pantalla no le ofrece el selector.
        if (\App\Helpers\AlcanceRegistros::restringe($this->alcanceBase($idsEmpresa))) {
            $filtros['id_cajero'] = 0;
        }
        if ($consolidado) {
            if (!empty($filtros['id_cliente'])) {
                $raw = is_array($filtros['id_cliente']) ? $filtros['id_cliente'] : explode(',', (string) $filtros['id_cliente']);
                $filtros['id_cliente'] = (new \App\repositories\modulos\CuentasPorCobrarRepository())
                    ->expandirClientesPorIdentificacion($raw, $idsEmpresa);
            }
            if (!empty($filtros['id_producto'])) {
                $raw = is_array($filtros['id_producto']) ? $filtros['id_producto'] : explode(',', (string) $filtros['id_producto']);
                $filtros['id_producto'] = $this->repository->expandirProductosPorCodigo($raw, $idsEmpresa);
            }
            // Marcas y categorías son por establecimiento: se cruzan por nombre.
            if (!empty($filtros['id_marca'])) {
                $filtros['id_marca'] = $this->repository->expandirCatalogoPorNombre('marcas', (int) $filtros['id_marca'], $idsEmpresa);
            }
            if (!empty($filtros['id_categoria'])) {
                $filtros['id_categoria'] = $this->repository->expandirCatalogoPorNombre('categorias', (int) $filtros['id_categoria'], $idsEmpresa);
            }
        }
        return [$idsEmpresa, $consolidado];
    }

    /**
     * Filas del reporte según la agrupación elegida. Devuelve [filas, columnas]: las
     * columnas que dependen del resultado. En "Unidades por producto y mes" es la lista de
     * meses 'YYYY-MM' del período; en "Unidades y precio promedio por producto", los meses o
     * los años ('YYYY') según las fechas; en "Unidades por cliente y categoría", el mapa
     * clave => nombre de las categorías; vacío en las demás.
     * Único punto de despacho para la pantalla, el Excel y el PDF.
     */
    private function consultarFilas(int|array $idEmpresa, array $filtros): array
    {
        switch ((string) ($filtros['agrupar_por'] ?? 'NINGUNO')) {
            case 'CLIENTE':
                return [$this->repository->getReporteAgrupadoCliente($idEmpresa, $filtros), []];
            case 'PRODUCTO':
                return [$this->repository->getReporteAgrupadoProducto($idEmpresa, $filtros), []];
            case 'VARIANTE':
                return [$this->repository->getReporteAgrupadoVariante($idEmpresa, $filtros), []];
            case 'FECHA':
                return [$this->repository->getReporteAgrupadoFecha($idEmpresa, $filtros), []];
            case 'CAJERO':
                return [$this->repository->getReporteAgrupadoCajero($idEmpresa, $filtros), []];
            case 'MES':
                return [$this->repository->getReporteAgrupadoMes($idEmpresa, $filtros), []];
            case 'PRODUCTO_MES':
                $r = $this->repository->getReporteUnidadesProductoMes($idEmpresa, $filtros);
                return [$r['rows'], $r['meses']];
            case 'PRODUCTO_PRECIO':
                $r = $this->repository->getReportePrecioProducto($idEmpresa, $filtros);
                return [$r['rows'], $r['meses']];
            case 'CLIENTE_CATEGORIA':
                $r = $this->repository->getReporteClienteCategoria($idEmpresa, $filtros);
                return [$r['rows'], $r['categorias']];
            case 'RENT_PRODUCTO':
            case 'RENT_CATEGORIA':
            case 'RENT_MARCA':
            case 'RENT_MES':
            case 'RENT_CLIENTE':
            case 'RENT_VENDEDOR':
                return [$this->repository->getRentabilidad($idEmpresa, $filtros, (string) $filtros['agrupar_por']), []];
            default:
                return [$this->repository->getReporteDetallado($idEmpresa, $filtros), []];
        }
    }

    /**
     * La columna "Motivo" sale solo en el detallado de notas de crédito (pantalla, Excel y
     * PDF). El JS decide lo mismo al dibujar la cabecera (RV_columnasDe).
     */
    private static function conMotivo(array $filtros): bool
    {
        return ($filtros['tipo_documento'] ?? '') === 'NOTA_CREDITO'
            && ($filtros['agrupar_por'] ?? 'NINGUNO') === 'NINGUNO';
    }

    /** Número de columnas de la tabla de la pantalla en cada agrupación (para el colspan). */
    private static function numColumnas(string $agrupar, array $meses, bool $conMotivo = false, int $ocultas = 0): int
    {
        return max(1, -$ocultas + match ($agrupar) {
            'NINGUNO'      => $conMotivo ? 12 : 11,
            'PRODUCTO'     => 7,
            'VARIANTE'     => 8,
            'PRODUCTO_MES', 'PRODUCTO_PRECIO' => 3 + count($meses),
            'CLIENTE_CATEGORIA' => 3 + count($meses),
            'RENT_PRODUCTO', 'RENT_CATEGORIA', 'RENT_MARCA', 'RENT_MES', 'RENT_CLIENTE', 'RENT_VENDEDOR' => count(self::clavesRentabilidad($agrupar, 'pantalla')),
            default        => 6,
        });
    }

    // ─── Rentabilidad (venta sin impuestos − costo de lo vendido) ─────────────
    // Cuatro vistas de «Agrupar por» (RENT_*). Las filas las arma
    // ReporteVentasRepository::getRentabilidad(); las columnas son las del catálogo
    // App\Helpers\ColumnasReporte, en este orden.

    /** ¿La agrupación es una de rentabilidad? */
    private static function esRentabilidad(string $agrupar): bool
    {
        return str_starts_with($agrupar, 'RENT_');
    }

    /**
     * ¿El usuario puede ver la rentabilidad? Es la pestaña «Rentabilidad» de la tarjeta
     * «Pestañas que puede ver» (/config/permisos-modulos, catálogo PestanasModulo): sin
     * configuración la ve; niveles 2 y 3 siempre.
     */
    private ?bool $verRentabilidad = null;

    private function puedeVerRentabilidad(): bool
    {
        if ($this->verRentabilidad === null) {
            $vis = \App\Services\modulos\PestanasModuloService::crear()->visibles(
                (int) ($_SESSION['id_empresa'] ?? 0),
                (int) ($_SESSION['id_usuario'] ?? 0),
                (int) ($_SESSION['nivel'] ?? 1),
                $this->getRutaModulo()
            );
            $this->verRentabilidad = (bool) ($vis['rentabilidad'] ?? true);
        }
        return $this->verRentabilidad;
    }

    /** Columna descriptiva y columnas de importes de cada vista, en orden. */
    private const RENT_DESCRIPTIVAS = [
        'RENT_PRODUCTO'  => ['producto_codigo', 'producto_nombre', 'categoria_nombre', 'marca_nombre'],
        'RENT_CATEGORIA' => ['categoria_nombre', 'productos'],
        'RENT_MARCA'     => ['marca_nombre', 'productos'],
        'RENT_MES'       => ['mes', 'productos'],
        'RENT_CLIENTE'   => ['cliente_ruc', 'cliente_nombre', 'productos'],
        'RENT_VENDEDOR'  => ['vendedor_nombre', 'clientes', 'productos'],
    ];
    private const RENT_IMPORTES = ['cantidad_vendida', 'precio_promedio', 'costo_promedio', 'total_venta', 'costo',
                                   'utilidad', 'margen', 'markup', 'pct_utilidad', 'costo_estimado', 'venta_sin_costo'];

    /**
     * Claves de las columnas de una vista de rentabilidad que existen en un medio
     * ('pantalla' | 'excel' | 'pdf'), en orden, SIN quitar las que la empresa ocultó
     * (eso lo hace cada medio). Sale del catálogo: las que no están (p. ej. el precio
     * promedio fuera de la vista por producto) o no existen en ese medio no van.
     */
    private static function clavesRentabilidad(string $agrupar, string $medio): array
    {
        $cat = \App\Helpers\ColumnasReporte::columnas('modulos/reporte_ventas', $agrupar);
        $out = [];
        foreach (array_merge(self::RENT_DESCRIPTIVAS[$agrupar] ?? [], self::RENT_IMPORTES) as $k) {
            if (isset($cat[$k]) && !in_array($medio, (array) ($cat[$k]['no'] ?? []), true)) {
                $out[] = $k;
            }
        }
        return $out;
    }

    /** Totales de rentabilidad sobre las filas del reporte (tarjeta de control y PDF). */
    private static function totalesRentabilidad(array $rows): array
    {
        $venta = round(self::sumarCampo($rows, 'total_venta'), 2);
        $costo = round(self::sumarCampo($rows, 'costo'), 2);
        $util  = round($venta - $costo, 2);
        return [
            'cantidad_vendida' => self::sumarCampo($rows, 'cantidad_vendida'),
            'total_venta'      => $venta,
            'costo'            => $costo,
            'utilidad'         => $util,
            'margen'           => abs($venta) > 0.004 ? round($util / $venta * 100, 2) : 0.0,
            'markup'           => abs($costo) > 0.004 ? round($util / $costo * 100, 2) : null,
            'pct_utilidad'     => $rows ? 100.0 : 0.0,
            'costo_estimado'   => round(self::sumarCampo($rows, 'costo_estimado'), 2),
            'venta_sin_costo'  => round(self::sumarCampo($rows, 'venta_sin_costo'), 2),
        ];
    }

    /** Porcentaje con dos decimales, o una raya si no aplica (markup sin costo). */
    private static function fmtPct($v): string
    {
        return $v === null || $v === '' ? '—' : number_format((float) $v, 2) . '%';
    }

    /** Texto de la descripción de una fila de rentabilidad (categoría/marca vacía → «Sin …»). */
    private static function etiquetaRentabilidad(array $r, string $clave): string
    {
        $v = trim((string) ($r[$clave] ?? ''));
        return match ($clave) {
            'categoria_nombre' => $v !== '' ? $v : 'Sin categoría',
            'marca_nombre'     => $v !== '' ? $v : 'Sin marca',
            'mes'              => self::formatearMes($v),
            'vendedor_nombre'  => $v !== '' ? $v : 'Sin vendedor',
            default            => $v,
        };
    }

    /**
     * Aviso del costo de una fila (pantalla): parte estimada con la ficha del producto
     * (ventas que no movieron inventario) y ventas sin ningún costo (su utilidad = venta).
     */
    private static function avisoCostoHtml(array $r): string
    {
        $avisos = [];
        if (abs((float) ($r['costo_estimado'] ?? 0)) > 0.004) {
            $avisos[] = 'Incluye $' . number_format((float) $r['costo_estimado'], 2)
                      . ' estimado con el costo de la ficha del producto (ventas que no movieron inventario).';
        }
        if ((float) ($r['venta_sin_costo'] ?? 0) > 0.004) {
            $avisos[] = 'Ventas por $' . number_format((float) $r['venta_sin_costo'], 2)
                      . ' sin costo registrado: su utilidad sale igual a la venta.';
        }
        if (!$avisos) {
            return '';
        }
        $cls = (float) ($r['venta_sin_costo'] ?? 0) > 0.004 ? 'text-warning' : 'text-info';
        return " <i class='bi bi-exclamation-triangle-fill {$cls} small' title='" . htmlspecialchars(implode(' ', $avisos), ENT_QUOTES) . "'></i>";
    }

    /** Celdas de una fila de rentabilidad en pantalla: clave => <td>, en el orden del catálogo. */
    private function celdasRentabilidad(array $r, string $agrupar): array
    {
        $e     = static fn ($v): string => htmlspecialchars((string) ($v ?? ''));
        $util  = (float) ($r['utilidad'] ?? 0);
        $clsU  = $util < 0 ? 'text-danger' : 'text-success';
        $marg  = (float) ($r['margen'] ?? 0);
        $clsM  = $marg < 0 ? 'text-danger' : '';
        $porClave = [
            'producto_codigo'  => "<td class='ps-4'><span class='fw-bold'>" . $e($r['producto_codigo'] ?? '') . "</span></td>",
            'producto_nombre'  => "<td>" . $e($r['producto_nombre'] ?? '') . "</td>",
            'categoria_nombre' => $agrupar === 'RENT_CATEGORIA'
                ? "<td class='ps-4'><span class='fw-bold" . (trim((string) ($r['categoria_nombre'] ?? '')) === '' ? ' text-muted' : '') . "'>" . $e(self::etiquetaRentabilidad($r, 'categoria_nombre')) . "</span></td>"
                : "<td>" . $e($r['categoria_nombre'] ?? '') . "</td>",
            'marca_nombre'     => $agrupar === 'RENT_MARCA'
                ? "<td class='ps-4'><span class='fw-bold" . (trim((string) ($r['marca_nombre'] ?? '')) === '' ? ' text-muted' : '') . "'>" . $e(self::etiquetaRentabilidad($r, 'marca_nombre')) . "</span></td>"
                : "<td>" . $e($r['marca_nombre'] ?? '') . "</td>",
            'mes'              => "<td class='ps-4'><span class='fw-bold'>" . self::formatearMes((string) ($r['mes'] ?? '')) . "</span></td>",
            'productos'        => "<td class='text-center'>" . (int) ($r['productos'] ?? 0) . "</td>",
            'cliente_nombre'   => "<td class='ps-4'><span class='fw-bold'>" . $e($r['cliente_nombre'] ?? '') . "</span><br><small class='text-muted'>" . $e($r['cliente_ruc'] ?? '') . "</small></td>",
            'vendedor_nombre'  => "<td class='ps-4'><span class='fw-bold" . (trim((string) ($r['vendedor_nombre'] ?? '')) === '' ? ' text-muted' : '') . "'>" . $e(self::etiquetaRentabilidad($r, 'vendedor_nombre')) . "</span></td>",
            'clientes'         => "<td class='text-center'>" . (int) ($r['clientes'] ?? 0) . "</td>",
            'cantidad_vendida' => "<td class='text-end'>" . self::fmtCantidad((float) ($r['cantidad_vendida'] ?? 0)) . "</td>",
            'precio_promedio'  => "<td class='text-end'>" . number_format((float) ($r['precio_promedio'] ?? 0), 2) . "</td>",
            'costo_promedio'   => "<td class='text-end'>" . number_format((float) ($r['costo_promedio'] ?? 0), 2) . "</td>",
            'total_venta'      => "<td class='text-end'>" . number_format((float) ($r['total_venta'] ?? 0), 2) . "</td>",
            'costo'            => "<td class='text-end text-nowrap'>" . number_format((float) ($r['costo'] ?? 0), 2) . self::avisoCostoHtml($r) . "</td>",
            'utilidad'         => "<td class='text-end fw-bold {$clsU}'>" . number_format($util, 2) . "</td>",
            'margen'           => "<td class='text-end {$clsM}'>" . self::fmtPct($r['margen'] ?? 0) . "</td>",
            'markup'           => "<td class='text-end'>" . self::fmtPct($r['markup'] ?? null) . "</td>",
            'pct_utilidad'     => "<td class='text-end pe-4'>" . self::fmtPct($r['pct_utilidad'] ?? 0) . "</td>",
        ];
        $celdas = [];
        foreach (self::clavesRentabilidad($agrupar, 'pantalla') as $k) {
            $celdas[$k] = $porClave[$k] ?? '<td></td>';
        }
        return $celdas;
    }

    /**
     * Clave de una fila de rentabilidad para el panel de detalle: [id, valor de texto]. Es la
     * misma con que ReporteVentasRepository::getRentabilidad() juntó la fila: id de producto
     * o de cliente; nombre en minúsculas de categoría, marca, vendedor o concepto libre; mes.
     */
    private static function claveFilaRentabilidad(array $r, string $agrupar): array
    {
        $txt = static fn (string $c): string => mb_strtolower(trim((string) ($r[$c] ?? '')));
        return match ($agrupar) {
            'RENT_PRODUCTO'  => [(int) ($r['id_producto'] ?? 0), empty($r['id_producto']) ? $txt('producto_nombre') : ''],
            'RENT_CATEGORIA' => [0, $txt('categoria_nombre')],
            'RENT_MARCA'     => [0, $txt('marca_nombre')],
            'RENT_MES'       => [0, (string) ($r['mes'] ?? '')],
            'RENT_CLIENTE'   => [(int) ($r['id_cliente'] ?? 0), ''],
            'RENT_VENDEDOR'  => [0, $txt('vendedor_nombre')],
            default          => [0, ''],
        };
    }

    /** Texto legible de la fila, para el título del panel de detalle. */
    private static function tituloFilaRentabilidad(array $r, string $agrupar): string
    {
        return match ($agrupar) {
            'RENT_PRODUCTO'  => trim(((string) ($r['producto_codigo'] ?? '') !== '' ? $r['producto_codigo'] . ' - ' : '') . ($r['producto_nombre'] ?? '')),
            'RENT_CATEGORIA' => 'Categoría: ' . self::etiquetaRentabilidad($r, 'categoria_nombre'),
            'RENT_MARCA'     => 'Marca: ' . self::etiquetaRentabilidad($r, 'marca_nombre'),
            'RENT_MES'       => self::formatearMes((string) ($r['mes'] ?? '')),
            'RENT_CLIENTE'   => trim((string) ($r['cliente_nombre'] ?? '') . ((string) ($r['cliente_ruc'] ?? '') !== '' ? ' (' . $r['cliente_ruc'] . ')' : '')),
            'RENT_VENDEDOR'  => 'Vendedor: ' . self::etiquetaRentabilidad($r, 'vendedor_nombre'),
            default          => '',
        };
    }

    /**
     * Panel de detalle de una fila de rentabilidad: los documentos y productos que la
     * forman, peor utilidad primero, con el origen del costo y la posible causa. Mismos
     * candados que el reporte (permiso de ver, pestaña «Rentabilidad», alcance del usuario
     * §6, empresa) y los mismos filtros de pantalla, así que el detalle suma lo de la fila.
     */
    public function detalleRentabilidadAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        try {
            $vista = strtoupper(trim((string) ($_REQUEST['rent_vista'] ?? '')));
            if (!self::esRentabilidad($vista) || !isset(self::AGRUPACION_LBL[$vista]) || !$this->puedeVerRentabilidad()) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'No tiene permiso para ver la rentabilidad.']);
                exit;
            }
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros   = $this->getFiltrosDesdeRequest();
            $filtros['agrupar_por'] = $vista;
            [$idsEmpresa] = $this->resolverAlcance($idEmpresa, $filtros);

            $id    = (int) ($_REQUEST['rent_id'] ?? 0);
            $valor = mb_strtolower(trim((string) ($_REQUEST['rent_valor'] ?? '')));
            if ($vista === 'RENT_MES' && !preg_match('/^\d{4}-\d{2}$/', $valor)) {
                throw new \InvalidArgumentException('Mes no válido.');
            }
            $ids = [];
            if ($vista === 'RENT_PRODUCTO' && $id > 0) {
                $ids = [$id];
            } elseif ($vista === 'RENT_CLIENTE') {
                // El mismo cliente con cédula y RUC (y en consolidado, de otros establecimientos).
                $ids = $id > 0
                    ? (new \App\repositories\modulos\CuentasPorCobrarRepository())->expandirClientesPorIdentificacion([$id], $idsEmpresa)
                    : [0];
            }

            $res   = $this->repository->getDetalleRentabilidad($idsEmpresa, $filtros, ['vista' => $vista, 'valor' => $valor, 'ids' => $ids]);
            $filas = $res['filas'];
            $venta = round(array_sum(array_column($filas, 'venta')), 2);
            $costo = round(array_sum(array_column($filas, 'costo')), 2);
            echo json_encode([
                'ok'          => true,
                'filas'       => $filas,
                'total_filas' => $res['total_filas'],
                'recortado'   => $res['total_filas'] > count($filas),
                'totales'     => [
                    'venta'    => $venta,
                    'costo'    => $costo,
                    'utilidad' => round($venta - $costo, 2),
                    'margen'   => abs($venta) > 0.004 ? round(($venta - $costo) / $venta * 100, 2) : 0.0,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Fila de totales de las vistas de rentabilidad (pantalla). */
    private function renderFilaTotalesRentabilidadHtml(array $rows, string $agrupar, array $ocultas = []): string
    {
        $t    = self::totalesRentabilidad($rows);
        $n    = count($rows);
        $clsU = $t['utilidad'] < 0 ? 'text-danger' : 'text-success';
        $tot  = [
            'cantidad_vendida' => "<td class='text-end'>" . self::fmtCantidad((float) $t['cantidad_vendida']) . "</td>",
            'total_venta'      => "<td class='text-end'>" . number_format($t['total_venta'], 2) . "</td>",
            'costo'            => "<td class='text-end text-nowrap'>" . number_format($t['costo'], 2) . self::avisoCostoHtml($t) . "</td>",
            'utilidad'         => "<td class='text-end {$clsU}'>" . number_format($t['utilidad'], 2) . "</td>",
            'margen'           => "<td class='text-end'>" . self::fmtPct($t['margen']) . "</td>",
            'markup'           => "<td class='text-end'>" . self::fmtPct($t['markup']) . "</td>",
            'pct_utilidad'     => "<td class='text-end pe-4'>" . self::fmtPct($t['pct_utilidad']) . "</td>",
        ];
        $celdas = [];
        foreach (self::clavesRentabilidad($agrupar, 'pantalla') as $k) {
            $celdas[$k] = $tot[$k] ?? null;
        }
        return self::filaTotalesHtml('TOTAL (' . $n . ' ' . $this->sustantivoFilas($agrupar, $n) . ')', $celdas, $ocultas);
    }

    /** Cantidad de unidades: sin decimales si es entera, con dos si no. */
    private static function fmtCantidad(float $n): string
    {
        return number_format($n, abs($n - round($n)) < 0.00001 ? 0 : 2);
    }

    /** Precio promedio: dos decimales, cuatro si vale menos de 1 (0.0350); raya sin unidades. */
    private static function fmtPrecioProm(?float $p): string
    {
        if ($p === null) {
            return '-';
        }
        return '$' . number_format($p, abs($p) > 0.000001 && abs($p) < 1 ? 4 : 2);
    }

    /** Unidades y precio promedio de un período (null = total) en una fila: [unidades, precio|null]. */
    private static function unidadesYPrecio(array $r, ?string $periodo): array
    {
        $u = (float) ($periodo === null ? ($r['total_unidades'] ?? 0) : ($r['meses'][$periodo] ?? 0));
        $v = (float) ($periodo === null ? ($r['total_venta'] ?? 0) : ($r['ventas'][$periodo] ?? 0));
        return [$u, ReporteVentasRepository::precioPromedio($v, $u)];
    }

    /** Fila que suma todas las filas de unidades y precio promedio (el promedio sale ponderado). */
    private static function sumaUnidadesPrecio(array $rows, array $periodos): array
    {
        $t = ['meses' => [], 'ventas' => [], 'total_unidades' => self::sumarCampo($rows, 'total_unidades'),
              'total_venta' => self::sumarCampo($rows, 'total_venta')];
        foreach ($periodos as $p) {
            $t['meses'][$p]  = self::sumarUnidades($rows, $p);
            $t['ventas'][$p] = array_sum(array_map(static fn (array $r): float => (float) ($r['ventas'][$p] ?? 0), $rows));
        }
        return $t;
    }

    /** Celda de pantalla: unidades y, debajo, el precio promedio. */
    private static function tdUnidadesPrecio(array $r, ?string $periodo, string $cls = ''): string
    {
        [$u, $p] = self::unidadesYPrecio($r, $periodo);
        if ($p === null) {
            return "<td class='text-end text-muted {$cls}'>0</td>";
        }
        return "<td class='text-end {$cls}'>" . self::fmtCantidad($u)
             . "<br><small class='text-muted fw-normal' title='Precio promedio por unidad, sin IVA'>" . self::fmtPrecioProm($p) . '</small></td>';
    }

    /** Fila de totales de "Unidades y precio promedio por producto" (pantalla). */
    private function renderFilaTotalesPrecioHtml(array $rows, array $periodos, array $ocultas = []): string
    {
        $n   = count($rows);
        $t   = self::sumaUnidadesPrecio($rows, $periodos);
        $tds = implode('', array_map(static fn (string $p): string => self::tdUnidadesPrecio($t, $p), $periodos));
        return self::filaTotalesHtml("TOTAL ({$n} producto" . ($n !== 1 ? 's' : '') . ')', [
            'producto_codigo' => null,
            'producto_nombre' => null,
            '__meses'         => $tds,
            'total_unidades'  => self::tdUnidadesPrecio($t, null, 'pe-4 text-primary'),
        ], $ocultas);
    }

    /** 'YYYY-MM' → 'Ene 2026' (cabeceras de las columnas de mes); un año 'YYYY' queda igual. */
    private static function formatearMesCorto(string $mes): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $mes, $m)) {
            return $mes;
        }
        $cortos = ['01' => 'Ene', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr', '05' => 'May', '06' => 'Jun',
                   '07' => 'Jul', '08' => 'Ago', '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dic'];
        return ($cortos[$m[2]] ?? $m[2]) . ' ' . $m[1];
    }

    /** Suma de una columna de mes (o del total) sobre las filas de unidades por producto y mes. */
    private static function sumarUnidades(array $rows, ?string $mes): float
    {
        return array_sum(array_map(
            static fn (array $r): float => (float) ($mes === null ? ($r['total_unidades'] ?? 0) : ($r['meses'][$mes] ?? 0)),
            $rows
        ));
    }

    /** Fila de totales al pie de la tabla "Unidades por producto y mes" (pantalla). */
    private function renderFilaTotalesUnidadesHtml(array $rows, array $meses, array $ocultas = []): string
    {
        $n       = count($rows);
        $tdMeses = '';
        foreach ($meses as $m) {
            $tdMeses .= "<td class='text-end'>" . self::fmtCantidad(self::sumarUnidades($rows, $m)) . "</td>";
        }
        return self::filaTotalesHtml("TOTAL ({$n} producto" . ($n !== 1 ? 's' : '') . ")", [
            'producto_codigo' => null,
            'producto_nombre' => null,
            '__meses'         => $tdMeses,
            'total_unidades'  => "<td class='text-end pe-4 text-primary'>" . self::fmtCantidad(self::sumarUnidades($rows, null)) . "</td>",
        ], $ocultas);
    }
    /** Suma de una categoría (o, con null, del total de unidades) sobre las filas de cliente y categoría. */
    private static function sumarCategoria(array $rows, ?string $cat): float
    {
        return array_sum(array_map(
            static fn (array $r): float => (float) ($cat === null ? ($r['total_unidades'] ?? 0) : ($r['categorias'][$cat] ?? 0)),
            $rows
        ));
    }

    /** Fila de totales al pie de la tabla "Unidades por cliente y categoría" (pantalla). */
    private function renderFilaTotalesClienteCategoriaHtml(array $rows, array $categorias, array $ocultas = []): string
    {
        $n      = count($rows);
        $tdCats = '';
        foreach (array_keys($categorias) as $c) {
            $tdCats .= "<td class='text-end'>" . self::fmtCantidad(self::sumarCategoria($rows, (string) $c)) . "</td>";
        }
        return self::filaTotalesHtml("TOTAL GENERAL ({$n} cliente" . ($n !== 1 ? 's' : '') . ")", [
            'cliente_nombre' => null,
            '__categorias'   => $tdCats,
            'total_unidades' => "<td class='text-end text-primary'>" . self::fmtCantidad(self::sumarCategoria($rows, null)) . "</td>",
            'total_venta'    => "<td class='text-end pe-4 text-success'>" . number_format(self::sumarCampo($rows, 'total_venta'), 2) . "</td>",
        ], $ocultas);
    }
    /** Suma de un campo sobre las filas del reporte. */
    private static function sumarCampo(array $rows, string $campo): float
    {
        return array_sum(array_map(static fn (array $r): float => (float) ($r[$campo] ?? 0), $rows));
    }

    /**
     * Fila de totales al pie del agrupado por producto (pantalla). El total de venta es sin
     * impuestos, así que no coincide con el "Gran Total" de la tarjeta de control.
     */
    private function renderFilaTotalesProductoHtml(array $rows, array $ocultas = []): string
    {
        $n = count($rows);
        return self::filaTotalesHtml("TOTAL ({$n} producto" . ($n !== 1 ? 's' : '') . ")", [
            'producto_codigo'  => null,
            'producto_nombre'  => null,
            'unidad_medida'    => null,
            'total_venta'      => "<td class='text-end text-success'>" . number_format(self::sumarCampo($rows, 'total_venta'), 2) . "</td>",
            'cantidad_vendida' => "<td class='text-end'>" . self::fmtCantidad(self::sumarCampo($rows, 'cantidad_vendida')) . "</td>",
            'pct_venta'        => "<td class='text-end'>100.00%</td>",
            'pct_unidades'     => "<td class='text-end pe-4'>100.00%</td>",
        ], $ocultas);
    }

    /**
     * Fila de totales al pie de las vistas con montos (detallado, por cliente, variante,
     * fecha, cajero y mes), en pantalla. Suma las filas mostradas, así que coincide con las
     * tarjetas de arriba y con la fila "TOTALES GENERALES" del PDF. En "Facturas − NC" las
     * notas de crédito ya vienen en negativo y restan.
     */
    private function renderFilaTotalesMontosHtml(array $rows, string $agrupar, bool $conMotivo = false, array $ocultas = []): string
    {
        $n      = count($rows);
        $etq    = "TOTAL ({$n} " . $this->sustantivoFilas($agrupar, $n) . ")";
        $num    = static fn (string $c): string => number_format(self::sumarCampo($rows, $c), 2);
        $montos = [
            'base_0'    => "<td class='text-end'>{$num('base_0')}</td>",
            'base_iva'  => "<td class='text-end'>{$num('base_iva')}</td>",
            'valor_iva' => "<td class='text-end'>{$num('valor_iva')}</td>",
            'total'     => "<td class='text-end text-success'>{$num('total')}</td>",
        ];
        $docs = "<td class='text-center'>" . (int) self::sumarCampo($rows, 'cantidad_facturas') . "</td>";

        $celdas = match ($agrupar) {
            'CLIENTE'  => ['cliente_nombre' => null, 'saldo' => "<td class='text-end'>{$num('saldo')}</td>"] + $montos,
            'VARIANTE' => ['producto_nombre' => null, 'variante_nombre' => null,
                           'cantidad_vendida' => "<td class='text-center'>" . self::fmtCantidad(self::sumarCampo($rows, 'cantidad_vendida')) . "</td>",
                           'tarifa_iva' => null] + $montos,
            'FECHA'    => ['fecha' => null, 'cantidad_facturas' => $docs] + $montos,
            'CAJERO'   => ['cajero_nombre' => null, 'cantidad_facturas' => $docs] + $montos,
            'MES'      => ['mes' => null, 'cantidad_facturas' => $docs] + $montos,
            default    => ['fecha_emision' => null, 'numero_factura' => null, 'tipo_doc' => null, 'cliente_nombre' => null]
                        + ($conMotivo ? ['__motivo' => null] : [])
                        + ['estado' => null, 'vendedor_nombre' => null, 'usuario_nombre' => null]
                        + $montos
                        + ['retenciones' => "<td class='text-end text-danger'>{$num('retenciones')}</td>"],
        };
        return self::filaTotalesHtml($etq, $celdas, $ocultas);
    }
    /** Texto del alcance para el encabezado del PDF ('' si no es consolidado). */
    private function describirAlcance(array $idsEmpresa, bool $consolidado): string
    {
        if (!$consolidado) {
            return '';
        }
        $etq = (new EmpresaRepository())->getEtiquetasEstablecimiento($idsEmpresa);
        return 'Consolidado por RUC (' . count($etq) . ' establecimientos: ' . implode(' · ', $etq) . ')';
    }

    public function generarAjax(): void
    {
        error_log("GENERARAjax INICIADO " . json_encode($_REQUEST));
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros = $this->getFiltrosDesdeRequest();
            [$idsEmpresa, $consolidado] = $this->resolverAlcance($idEmpresa, $filtros);
            $idEmpresa = $idsEmpresa; // alcance del reporte (una empresa o el grupo RUC)

            // Consultar datos
            [$rows, $meses] = $this->consultarFilas($idEmpresa, $filtros);

            // Consultar estadísticas globales (solo afectan a las facturas, sin agrupar por detalle)
            $stats = $this->repository->getEstadisticas($idEmpresa, $filtros);

            // Resumen de estados
            $resumenEstados = $this->repository->getResumenEstados($idEmpresa, $filtros);

            // Columnas que la empresa ocultó en pantalla para esta agrupación (botón «Personalizar»)
            $ocultas = $this->ocultas((string) $filtros['agrupar_por'], 'pantalla');

            // Generar HTML de las filas según la agrupación
            ob_start();
            if (empty($rows)) {
                $disponibles = count(\App\Helpers\ColumnasReporte::noDisponibles($this->getRutaModulo(), (string) $filtros['agrupar_por'], 'pantalla'));
                $colSpan = self::numColumnas((string) $filtros['agrupar_por'], $meses, self::conMotivo($filtros), count($ocultas) - $disponibles);
                $mensajeVacio = 'No se encontraron resultados.';
                if (!empty($filtros['fecha_desde']) && !empty($filtros['fecha_hasta'])) {
                    $desde = date('d-m-Y', strtotime($filtros['fecha_desde']));
                    $hasta = date('d-m-Y', strtotime($filtros['fecha_hasta']));
                    $mensajeVacio = "No se encontraron resultados en el periodo del {$desde} al {$hasta}.";
                }
                echo '<tr><td colspan="'.$colSpan.'" class="text-center py-5 text-muted"><i class="bi bi-file-earmark-bar-graph fs-3 d-block mb-2"></i>'.htmlspecialchars($mensajeVacio).'</td></tr>';
            } else {
                foreach ($rows as $r) {
                    echo $this->renderFilaAgrupadaHtml($r, $filtros['agrupar_por'], $filtros['tipo_documento'] ?? 'FACTURA', $consolidado, $meses, self::conMotivo($filtros), $ocultas);
                }
                if ($filtros['agrupar_por'] === 'PRODUCTO_MES') {
                    echo $this->renderFilaTotalesUnidadesHtml($rows, $meses, $ocultas);
                } elseif ($filtros['agrupar_por'] === 'PRODUCTO_PRECIO') {
                    echo $this->renderFilaTotalesPrecioHtml($rows, $meses, $ocultas);
                } elseif ($filtros['agrupar_por'] === 'CLIENTE_CATEGORIA') {
                    echo $this->renderFilaTotalesClienteCategoriaHtml($rows, $meses, $ocultas);
                } elseif ($filtros['agrupar_por'] === 'PRODUCTO') {
                    echo $this->renderFilaTotalesProductoHtml($rows, $ocultas);
                } elseif (self::esRentabilidad((string) $filtros['agrupar_por'])) {
                    echo $this->renderFilaTotalesRentabilidadHtml($rows, (string) $filtros['agrupar_por'], $ocultas);
                } else {
                    echo $this->renderFilaTotalesMontosHtml($rows, (string) $filtros['agrupar_por'], self::conMotivo($filtros), $ocultas);
                }
            }
            $rowsHtml = ob_get_clean();

            $jsonOutput = json_encode([
                'ok'          => true,
                'rows'        => $rowsHtml,
                'rawData'     => $rows,
                'stats'       => $stats,
                'estados'     => $resumenEstados,
                'agrupacion'  => $filtros['agrupar_por'],
                // Columnas de mes de "Unidades por producto y mes" ('YYYY-MM' => 'Ene 2026') y de
                // mes o año ('2026' => '2026') de "Unidades y precio promedio por producto"; el
                // JS arma la cabecera con ellas. Vacío en las demás agrupaciones.
                'meses'       => (in_array($filtros['agrupar_por'], ['PRODUCTO_MES', 'PRODUCTO_PRECIO'], true) && $meses)
                    ? array_combine($meses, array_map([self::class, 'formatearMesCorto'], $meses))
                    : new \stdClass(),
                // Columnas de "Unidades por cliente y categoría" (clave => nombre), en el orden de la tabla.
                'categorias'  => ($filtros['agrupar_por'] === 'CLIENTE_CATEGORIA' && $meses)
                    ? array_map(static fn ($k, $v) => [(string) $k, (string) $v], array_keys($meses), $meses)
                    : [],
                // Totales de las vistas de rentabilidad (tarjeta «Utilidad bruta»); null en las demás.
                'rentabilidad' => self::esRentabilidad((string) $filtros['agrupar_por']) ? self::totalesRentabilidad($rows) : null,
                'consolidado' => $consolidado,
                'borradores'  => $filtros['borradores'],
                'anuladas'    => $filtros['anuladas'],
                // Columnas ocultas en pantalla con que se pintaron las filas: la cabecera usa las mismas.
                'ocultas'     => array_keys($ocultas),
            ]);
            
            if ($jsonOutput === false) {
                error_log("ReporteVentas JSON Encode Error: " . json_last_error_msg());
                echo json_encode(['ok' => false, 'error' => 'Error de codificación de datos.']);
            } else {
                echo $jsonOutput;
            }

        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            error_log("ReporteVentas Exception: " . $e->getMessage() . " on line " . $e->getLine());
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function renderFilaAgrupadaHtml(array $r, string $agruparPor, string $tipoDocumento = 'FACTURA', bool $consolidado = false, array $meses = [], bool $conMotivo = false, array $ocultas = []): string
    {
        // Consolidado por RUC: badge con el establecimiento dueño del documento (solo en el
        // detallado; las agrupaciones suman todos los establecimientos en una fila).
        $badgeEst = '';
        if ($consolidado && !empty($r['establecimiento'])) {
            $badgeEst = "<span class='badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 me-1 fw-normal' style='font-size:.65rem;'>"
                      . htmlspecialchars((string) $r['establecimiento']) . "</span>";
        }

        // Solo el modo detallado corresponde a un documento real: se marca la fila
        // para poder abrir el panel lateral con su detalle (ver offcanvas_doc_preview).
        if (self::esRentabilidad($agruparPor)) {
            // Clic en la fila → panel con los documentos que la forman (detalleRentabilidadAjax).
            // data-rent-* lleva la misma clave con que el repositorio juntó la fila.
            [$id, $valor] = self::claveFilaRentabilidad($r, $agruparPor);
            $etq   = self::tituloFilaRentabilidad($r, $agruparPor);
            $attrs = ' style="cursor:pointer;" title="Clic para ver los documentos de esta fila"'
                   . ' data-rent-id="' . (int) $id . '"'
                   . ' data-rent-valor="' . htmlspecialchars($valor, ENT_QUOTES) . '"'
                   . ' data-rent-titulo="' . htmlspecialchars($etq, ENT_QUOTES) . '"';
            return '<tr class="align-middle"' . $attrs . '>' . self::unirCeldas($this->celdasRentabilidad($r, $agruparPor), $ocultas) . '</tr>';
        }

        $attrs = '';
        if (!in_array($agruparPor, ['CLIENTE', 'PRODUCTO', 'VARIANTE', 'FECHA', 'CAJERO', 'MES', 'PRODUCTO_MES', 'PRODUCTO_PRECIO', 'CLIENTE_CATEGORIA'], true) && !empty($r['id'])) {
            // En el neto (Facturas − NC) cada fila trae su propio tipo; si no, deriva del filtro.
            $tipoDoc = $r['_doc_tipo'] ?? match ($tipoDocumento) {
                'RECIBO'       => 'RECIBO',
                'NOTA_CREDITO' => 'NOTA_CREDITO',
                default        => 'FACTURA',
            };
            $attrs = ' style="cursor:pointer;" title="Clic para ver el detalle"'
                   . ' data-doc-id="' . (int)$r['id'] . '"'
                   . ' data-doc-tipo="' . $tipoDoc . '"'
                   . ' data-doc-numero="' . htmlspecialchars($r['numero_factura'] ?? '', ENT_QUOTES) . '"'
                   . ' data-doc-sujeto="' . htmlspecialchars($r['cliente_nombre'] ?? '', ENT_QUOTES) . '"';
        }

        $base0   = number_format((float)($r['base_0'] ?? 0), 2);
        $baseIva = number_format((float)($r['base_iva'] ?? 0), 2);
        $iva     = number_format((float)($r['valor_iva'] ?? 0), 2);
        $total   = number_format((float)($r['total'] ?? 0), 2);
        $e       = static fn ($v): string => htmlspecialchars((string) ($v ?? ''));
        // Importes comunes a las vistas con montos, por clave de columna.
        $montos  = [
            'base_0'    => "<td class='text-end'>$base0</td>",
            'base_iva'  => "<td class='text-end'>$baseIva</td>",
            'valor_iva' => "<td class='text-end'>$iva</td>",
            'total'     => "<td class='text-end fw-bold text-success'>$total</td>",
        ];
        $docs    = "<td class='text-center'>".(int)($r['cantidad_facturas'] ?? 0)."</td>";

        // Una celda por clave de columna (App\Helpers\ColumnasReporte); las claves '__…' son
        // columnas que dependen de los datos y siempre se muestran.
        if ($agruparPor === 'CLIENTE') {
            // Saldo por cobrar de los documentos del reporte (reemplaza a "Nro Facturas";
            // el conteo queda como título del nombre). En rojo mientras el cliente deba.
            $nDocs   = (int) ($r['cantidad_facturas'] ?? 0);
            $saldo   = (float) ($r['saldo'] ?? 0);
            $clsSal  = $saldo > 0.001 ? 'text-danger fw-semibold' : 'text-muted';
            $titulo  = $nDocs . ' documento' . ($nDocs !== 1 ? 's' : '') . ' en el reporte';
            $celdas = [
                'cliente_nombre' => "<td title='".htmlspecialchars($titulo)."'><span class='fw-bold'>".$e($r['cliente_nombre'] ?? '')."</span><br><small class='text-muted'>".$e($r['cliente_ruc'] ?? '')."</small></td>",
                'saldo'          => "<td class='text-end {$clsSal}'>".number_format($saldo, 2)."</td>",
            ] + $montos;
        } elseif ($agruparPor === 'PRODUCTO') {
            // Total de venta sin impuestos (subtotal de las líneas) y participación de cada
            // producto sobre el total del reporte, en importe y en unidades.
            $celdas = [
                'producto_codigo'  => "<td class='ps-4'><span class='fw-bold'>".$e($r['producto_codigo'] ?? '')."</span></td>",
                'producto_nombre'  => "<td>".$e($r['producto_nombre'] ?? '')."</td>",
                'unidad_medida'    => "<td>".$e($r['unidad_medida'] ?? '')."</td>",
                'total_venta'      => "<td class='text-end fw-bold text-success'>".number_format((float)($r['total_venta'] ?? 0), 2)."</td>",
                'cantidad_vendida' => "<td class='text-end'>".self::fmtCantidad((float)($r['cantidad_vendida'] ?? 0))."</td>",
                'pct_venta'        => "<td class='text-end'>".number_format((float)($r['pct_venta'] ?? 0), 2)."%</td>",
                'pct_unidades'     => "<td class='text-end pe-4'>".number_format((float)($r['pct_unidades'] ?? 0), 2)."%</td>",
            ];
        } elseif ($agruparPor === 'VARIANTE') {
            $tarifa = (float)($r['tarifa_iva'] ?? 0);
            $celdas = [
                'producto_nombre'  => "<td>".$e($r['producto_nombre'] ?? '')."</td>",
                'variante_nombre'  => "<td><span class='fw-bold'>".$e($r['variante_nombre'] ?? '')."</span>: ".$e($r['variante_valor'] ?? '')."</td>",
                'cantidad_vendida' => "<td class='text-center'>".(float)($r['cantidad_vendida'] ?? 0)."</td>",
                'tarifa_iva'       => "<td class='text-center'>{$tarifa}%</td>",
            ] + $montos;
        } elseif ($agruparPor === 'FECHA') {
            $celdas = [
                'fecha'             => "<td><span class='fw-bold'>".date('d/m/Y', strtotime($r['fecha'] ?? ''))."</span></td>",
                'cantidad_facturas' => $docs,
            ] + $montos;
        } elseif ($agruparPor === 'CAJERO') {
            $celdas = [
                'cajero_nombre'     => "<td><span class='fw-bold'>".$e($r['cajero_nombre'] ?? '')."</span></td>",
                'cantidad_facturas' => $docs,
            ] + $montos;
        } elseif ($agruparPor === 'MES') {
            $celdas = [
                'mes'               => "<td><span class='fw-bold'>".self::formatearMes($r['mes'] ?? '')."</span></td>",
                'cantidad_facturas' => $docs,
            ] + $montos;
        } elseif ($agruparPor === 'PRODUCTO_MES') {
            // Unidades por producto y mes: código, descripción, una celda por mes del
            // período (en gris cuando no hubo ventas) y el total del período.
            $tdMeses = '';
            foreach ($meses as $m) {
                $c = (float) ($r['meses'][$m] ?? 0);
                $tdMeses .= abs($c) < 0.000001
                    ? "<td class='text-end text-muted'>0</td>"
                    : "<td class='text-end'>".self::fmtCantidad($c)."</td>";
            }
            $celdas = [
                'producto_codigo' => "<td class='ps-4'><span class='fw-bold'>".$e($r['producto_codigo'] ?? '')."</span></td>",
                'producto_nombre' => "<td>".$e($r['producto_nombre'] ?? '')."</td>",
                '__meses'         => $tdMeses,
                'total_unidades'  => "<td class='text-end pe-4 fw-bold text-primary'>".self::fmtCantidad((float) ($r['total_unidades'] ?? 0))."</td>",
            ];
        } elseif ($agruparPor === 'PRODUCTO_PRECIO') {
            // Una celda por mes o año con las unidades y, debajo, el precio promedio.
            $celdas = [
                'producto_codigo' => "<td class='ps-4'><span class='fw-bold'>".$e($r['producto_codigo'] ?? '')."</span></td>",
                'producto_nombre' => "<td>".$e($r['producto_nombre'] ?? '')."</td>",
                '__meses'         => implode('', array_map(static fn (string $p): string => self::tdUnidadesPrecio($r, $p), $meses)),
                'total_unidades'  => self::tdUnidadesPrecio($r, null, 'pe-4 fw-bold text-primary'),
            ];
        } elseif ($agruparPor === 'CLIENTE_CATEGORIA') {
            // Unidades por cliente y categoría: cliente, una celda por categoría (en gris
            // cuando no compró de ella), total de unidades y total vendido sin impuestos.
            $tdCats = '';
            foreach (array_keys($meses) as $c) {
                $v = (float) ($r['categorias'][$c] ?? 0);
                $tdCats .= abs($v) < 0.000001
                    ? "<td class='text-end text-muted'>0</td>"
                    : "<td class='text-end'>".self::fmtCantidad($v)."</td>";
            }
            $celdas = [
                'cliente_nombre' => "<td class='ps-4'><span class='fw-bold'>".$e($r['cliente_nombre'] ?? '')."</span><br><small class='text-muted'>".$e($r['cliente_ruc'] ?? '')."</small></td>",
                '__categorias'   => $tdCats,
                'total_unidades' => "<td class='text-end fw-bold text-primary'>".self::fmtCantidad((float) ($r['total_unidades'] ?? 0))."</td>",
                'total_venta'    => "<td class='text-end pe-4 fw-bold text-success'>".number_format((float) ($r['total_venta'] ?? 0), 2)."</td>",
            ];
        } else {
            // DETALLADO / NINGUNO
            $estado = strtolower($r['estado'] ?? '');
            $badgeColor = match($estado) {
                'autorizado', 'autorizada' => 'bg-success bg-opacity-10 text-success border-success',
                'borrador' => 'bg-secondary bg-opacity-10 text-secondary border-secondary',
                'anulado', 'anulada' => 'bg-danger bg-opacity-10 text-danger border-danger',
                default => 'bg-primary bg-opacity-10 text-primary border-primary'
            };
            $retenciones = number_format((float)($r['retenciones'] ?? 0), 2);

            $celdas = [
                'fecha_emision'  => "<td class='text-center'>".date('d/m/Y', strtotime($r['fecha_emision'] ?? ''))."</td>",
                'numero_factura' => "<td>{$badgeEst}<span class='fw-bold'>".$e($r['numero_factura'] ?? '')."</span></td>",
                'tipo_doc'       => "<td class='text-nowrap'>".$e($r['tipo_doc'] ?? '')."</td>",
                'cliente_nombre' => "<td><span class='fw-bold'>".$e($r['cliente_nombre'] ?? '')."</span><br><small class='text-muted'>".$e($r['cliente_ruc'] ?? '')."</small></td>",
            ];
            if ($conMotivo) {
                // Motivo de la nota de crédito: una línea con puntos suspensivos; completo al pasar el mouse.
                $motivo = htmlspecialchars((string) ($r['motivo'] ?? ''), ENT_QUOTES);
                $celdas['__motivo'] = "<td title='{$motivo}' style='max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;'>{$motivo}</td>";
            }
            $celdas += [
                'estado'          => "<td class='text-center'><span class='badge border {$badgeColor}'>".strtoupper($estado)."</span></td>",
                'vendedor_nombre' => "<td>".$e($r['vendedor_nombre'] ?? '')."</td>",
                // Sin columna Cajero: casi siempre repetía al Usuario (el cajero sigue como filtro y agrupación).
                'usuario_nombre'  => "<td>".$e($r['usuario_nombre']  ?? '')."</td>",
            ] + $montos + [
                'retenciones'     => "<td class='text-end text-danger'>$retenciones</td>",
            ];
        }

        return '<tr class="align-middle"' . $attrs . '>' . self::unirCeldas($celdas, $ocultas) . '</tr>';
    }
    /**
     * Convierte 'YYYY-MM' a un nombre legible: 'Enero 2026'.
     */
    private static function formatearMes(string $mes): string
    {
        if ($mes === '' || strpos($mes, '-') === false) {
            return htmlspecialchars($mes);
        }
        [$anio, $num] = explode('-', $mes);
        $nombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];
        $nombre = $nombres[str_pad($num, 2, '0', STR_PAD_LEFT)] ?? $num;
        return $nombre . ' ' . $anio;
    }

    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ClienteRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC');

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    public function buscarProductosAjax(): void
    {
        $this->requireLeer();
        
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        $repo = new \App\repositories\modulos\ProductoRepository();
        // Solo productos de tipo 'venta'
        $result = $repo->getListado($idEmpresa, $buscar, 1, 15, 'nombre', 'ASC', null, 'venta');

        echo json_encode(['ok' => true, 'data' => $result['rows']]);
        exit;
    }

    /** Autocompletado de ítems del documento (facturas o recibos). */
    public function buscarItemsAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q    = trim($_GET['q'] ?? '');
        $tipo = $_GET['tipo_documento'] ?? 'FACTURA';
        echo json_encode(['ok' => true, 'data' => $this->repository->buscarItems($idEmpresa, $q, $tipo, 15, $this->alcanceUsuario([$idEmpresa]))]);
        exit;
    }

    /** Autocompletado de info adicional (nombre/valor del documento). */
    public function buscarInfoAdicionalAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q    = trim($_GET['q'] ?? '');
        $tipo = $_GET['tipo_documento'] ?? 'FACTURA';
        echo json_encode(['ok' => true, 'data' => $this->repository->buscarInfoAdicional($idEmpresa, $q, $tipo, 15, $this->alcanceUsuario([$idEmpresa]))]);
        exit;
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();
        [$idsEmpresa, $consolidado] = $this->resolverAlcance($idEmpresa, $filtros);
        $idEmpresaActiva = $idEmpresa;
        $idEmpresa       = $idsEmpresa; // alcance del reporte (una empresa o el grupo RUC)

        // Consultar datos
        [$rows, $meses] = $this->consultarFilas($idEmpresa, $filtros);

        try {
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresaActiva);
            $nombreEmpresa = $empresa['nombre'] ?? '';
            if ($consolidado) {
                $nombreEmpresa .= ' — ' . $this->describirAlcance($idsEmpresa, true);
            }

            if ($filtros['agrupar_por'] === 'CLIENTE') {
                // Como la pantalla, más la columna "Nro Documentos" (en pantalla ese conteo va como
                // título del nombre del cliente; en el Excel sale como columna propia, tras el cliente).
                $headers = ['RUC/Cédula', 'Cliente', 'Nro Documentos', 'Saldo x Cobrar', 'Base 0%', 'Base IVA', 'IVA', 'Total'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        $r['cliente_ruc'],
                        $r['cliente_nombre'],
                        (int)($r['cantidad_facturas'] ?? 0),
                        round((float)($r['saldo'] ?? 0), 2),
                        (float)$r['base_0'],
                        (float)$r['base_iva'],
                        (float)$r['valor_iva'],
                        (float)$r['total']
                    ];
                }
            } elseif ($filtros['agrupar_por'] === 'PRODUCTO') {
                $headers = ['Código', 'Producto', 'Unidad de Medida', 'Total Venta', 'Cantidad', '% Venta', '% Unidades'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        $r['producto_codigo'],
                        $r['producto_nombre'],
                        $r['unidad_medida'] ?? '',
                        round((float)$r['total_venta'], 2),
                        (float)$r['cantidad_vendida'],
                        (float)$r['pct_venta'],
                        (float)$r['pct_unidades'],
                    ];
                }
                if ($rows) {
                    $exportData[] = ['TOTAL', count($rows) . ' producto' . (count($rows) !== 1 ? 's' : ''), '',
                        round(self::sumarCampo($rows, 'total_venta'), 2), self::sumarCampo($rows, 'cantidad_vendida'), 100, 100];
                }
            } elseif ($filtros['agrupar_por'] === 'VARIANTE') {
                $headers = ['Producto', 'Variante', 'Valor', 'Cant. Vendida', 'Tipo IVA', 'Base 0%', 'Base IVA', 'IVA', 'Total'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        $r['producto_nombre'],
                        $r['variante_nombre'],
                        $r['variante_valor'],
                        (float)$r['cantidad_vendida'],
                        $r['tarifa_iva'] . '%',
                        (float)$r['base_0'],
                        (float)$r['base_iva'],
                        (float)$r['valor_iva'],
                        (float)$r['total']
                    ];
                }
            } elseif ($filtros['agrupar_por'] === 'FECHA') {
                $headers = ['Fecha', 'Nro Facturas', 'Base 0%', 'Base IVA', 'IVA', 'Total'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        date('d/m/Y', strtotime($r['fecha'])),
                        $r['cantidad_facturas'],
                        (float)$r['base_0'],
                        (float)$r['base_iva'],
                        (float)$r['valor_iva'],
                        (float)$r['total']
                    ];
                }
            } elseif ($filtros['agrupar_por'] === 'CAJERO') {
                $headers = ['Cajero', 'Nro Documentos', 'Base 0%', 'Base IVA', 'IVA', 'Total'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        $r['cajero_nombre'],
                        (int) $r['cantidad_facturas'],
                        (float)$r['base_0'],
                        (float)$r['base_iva'],
                        (float)$r['valor_iva'],
                        (float)$r['total']
                    ];
                }
            } elseif ($filtros['agrupar_por'] === 'MES') {
                $headers = ['Mes', 'Nro Facturas', 'Base 0%', 'Base IVA', 'IVA', 'Total'];
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = [
                        self::formatearMes($r['mes'] ?? ''),
                        $r['cantidad_facturas'],
                        (float)$r['base_0'],
                        (float)$r['base_iva'],
                        (float)$r['valor_iva'],
                        (float)$r['total']
                    ];
                }
            } elseif ($filtros['agrupar_por'] === 'PRODUCTO_MES') {
                // Una columna por mes del período + total, y la fila de totales al final.
                $headers = array_merge(['Código', 'Descripción'], array_map([self::class, 'formatearMesCorto'], $meses), ['Total']);
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = array_merge(
                        [$r['producto_codigo'], $r['producto_nombre']],
                        array_map(static fn (string $m): float => (float) ($r['meses'][$m] ?? 0), $meses),
                        [(float) $r['total_unidades']]
                    );
                }
                if ($rows) {
                    $exportData[] = array_merge(
                        ['TOTAL', count($rows) . ' producto' . (count($rows) !== 1 ? 's' : '')],
                        array_map(static fn (string $m): float => self::sumarUnidades($rows, $m), $meses),
                        [self::sumarUnidades($rows, null)]
                    );
                }
            } elseif ($filtros['agrupar_por'] === 'PRODUCTO_PRECIO') {
                // Dos columnas por mes o año (unidades y precio promedio) + las del total, y la
                // fila de totales al final. Sin unidades, el promedio va vacío.
                $headers = ['Código', 'Descripción'];
                foreach ($meses as $p) {
                    $headers[] = self::formatearMesCorto($p) . ' Unidades';
                    $headers[] = self::formatearMesCorto($p) . ' Precio prom.';
                }
                array_push($headers, 'Total Unidades', 'Total Precio prom.');
                $valores = static function (array $r) use ($meses): array {
                    $out = [];
                    foreach (array_merge($meses, [null]) as $p) {
                        [$u, $prom] = self::unidadesYPrecio($r, $p);
                        array_push($out, $u, $prom === null ? '' : round($prom, 4));
                    }
                    return $out;
                };
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = array_merge([$r['producto_codigo'], $r['producto_nombre']], $valores($r));
                }
                if ($rows) {
                    $exportData[] = array_merge(
                        ['TOTAL', count($rows) . ' producto' . (count($rows) !== 1 ? 's' : '')],
                        $valores(self::sumaUnidadesPrecio($rows, $meses))
                    );
                }
            } elseif ($filtros['agrupar_por'] === 'CLIENTE_CATEGORIA') {
                // Una columna por categoría + totales, y la fila TOTAL GENERAL al final.
                $cats    = array_map('strval', array_keys($meses));
                $headers = array_merge(['RUC/Cédula', 'Cliente'], array_values($meses), ['Total Unidades', 'Total Venta sin IVA']);
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = array_merge(
                        [$r['cliente_ruc'], $r['cliente_nombre']],
                        array_map(static fn (string $c): float => (float) ($r['categorias'][$c] ?? 0), $cats),
                        [(float) $r['total_unidades'], round((float) $r['total_venta'], 2)]
                    );
                }
                if ($rows) {
                    $exportData[] = array_merge(
                        ['TOTAL GENERAL', count($rows) . ' cliente' . (count($rows) !== 1 ? 's' : '')],
                        array_map(static fn (string $c): float => self::sumarCategoria($rows, $c), $cats),
                        [self::sumarCategoria($rows, null), round(self::sumarCampo($rows, 'total_venta'), 2)]
                    );
                }
            } elseif (self::esRentabilidad((string) $filtros['agrupar_por'])) {
                // Rentabilidad: las columnas del catálogo para el Excel (incluye el costo estimado
                // con la ficha y la venta sin costo, que en pantalla van como aviso) y la fila TOTAL.
                $agrR    = (string) $filtros['agrupar_por'];
                $clavesR = self::clavesRentabilidad($agrR, 'excel');
                $catR    = \App\Helpers\ColumnasReporte::columnas($this->getRutaModulo(), $agrR);
                $headers = array_map(static fn (string $k): string => (string) ($catR[$k]['titulo'] ?? $k), $clavesR);
                $valor   = static function (array $r, string $k) {
                    return match ($k) {
                        'producto_codigo', 'producto_nombre', 'cliente_ruc', 'cliente_nombre' => (string) ($r[$k] ?? ''),
                        'categoria_nombre', 'marca_nombre', 'mes', 'vendedor_nombre' => self::etiquetaRentabilidad($r, $k),
                        'productos', 'clientes' => (int) ($r[$k] ?? 0),
                        'cantidad_vendida' => (float) ($r[$k] ?? 0),
                        'markup'           => ($r[$k] ?? null) === null ? '' : (float) $r[$k],
                        default            => round((float) ($r[$k] ?? 0), in_array($k, ['precio_promedio', 'costo_promedio'], true) ? 4 : 2),
                    };
                };
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = array_map(static fn (string $k) => $valor($r, $k), $clavesR);
                }
                if ($rows) {
                    $t = self::totalesRentabilidad($rows);
                    $n = count($rows);
                    // La etiqueta va en la primera columna que la empresa no ocultó en el Excel.
                    $ocR  = $this->ocultas($agrR, 'excel');
                    $iEtq = 0;
                    foreach ($clavesR as $i => $k) {
                        if (!isset($ocR[$k])) { $iEtq = $i; break; }
                    }
                    $fila = [];
                    foreach ($clavesR as $i => $k) {
                        $fila[] = $i === $iEtq ? 'TOTAL (' . $n . ' ' . $this->sustantivoFilas($agrR, $n) . ')'
                            : (array_key_exists($k, $t) && !in_array($k, ['precio_promedio', 'costo_promedio'], true)
                                ? ($t[$k] === null ? '' : $t[$k]) : '');
                    }
                    $exportData[] = $fila;
                }
            } else {
                // Consolidado: columna "Estab." al inicio con el establecimiento dueño del documento.
                // Con borradores o anuladas: columna "Estado" para distinguirlos de los documentos válidos.
                $conEstado = self::conOtrosEstados($filtros);
                // Notas de crédito: columna "Motivo" tras el cliente, como en la pantalla.
                $conMotivo = self::conMotivo($filtros);
                $headers = array_merge($consolidado ? ['Estab.'] : [], ['Fecha', 'Factura', 'Tipo', 'Cliente', 'RUC/Cédula'], $conMotivo ? ['Motivo'] : [], $conEstado ? ['Estado'] : [], ['Vendedor', 'Usuario', 'Clave Acceso', 'Base 0%', 'Base IVA', 'IVA', 'Total', 'Retenciones']);
                $exportData = [];
                foreach ($rows as $r) {
                    $exportData[] = array_merge($consolidado ? [(string) ($r['establecimiento'] ?? '')] : [], [
                        date('d/m/Y', strtotime($r['fecha_emision'])),
                        $r['numero_factura'],
                        (string) ($r['tipo_doc'] ?? ''),
                        $r['cliente_nombre'],
                        $r['cliente_ruc'],
                    ], $conMotivo ? [(string) ($r['motivo'] ?? '')] : [], $conEstado ? [strtoupper((string) ($r['estado'] ?? ''))] : [], [
                        $r['vendedor_nombre'] ?? '',
                        $r['usuario_nombre']  ?? '',
                        $r['clave_acceso']    ?? '',
                        (float)($r['base_0']    ?? 0),
                        (float)($r['base_iva']  ?? 0),
                        (float)($r['valor_iva'] ?? 0),
                        (float)($r['total']     ?? 0),
                        (float)($r['retenciones'] ?? 0),
                    ]);
                }
            }

            // Personalización de la empresa: se quitan del Excel las columnas que ocultó.
            // $claves va en el mismo orden que $headers (null = columna que depende de los
            // datos: mes, categoría, Motivo, Estab.; siempre se muestra).
            $agr    = (string) $filtros['agrupar_por'];
            $montos = ['base_0', 'base_iva', 'valor_iva', 'total'];
            $dinamicas = array_fill(0, count($meses), null);
            $claves = match ($agr) {
                'CLIENTE'  => array_merge(['cliente_ruc', 'cliente_nombre', 'cantidad_facturas', 'saldo'], $montos),
                'PRODUCTO' => ['producto_codigo', 'producto_nombre', 'unidad_medida', 'total_venta', 'cantidad_vendida', 'pct_venta', 'pct_unidades'],
                'VARIANTE' => array_merge(['producto_nombre', 'variante_nombre', 'variante_valor', 'cantidad_vendida', 'tarifa_iva'], $montos),
                'FECHA'    => array_merge(['fecha', 'cantidad_facturas'], $montos),
                'CAJERO'   => array_merge(['cajero_nombre', 'cantidad_facturas'], $montos),
                'MES'      => array_merge(['mes', 'cantidad_facturas'], $montos),
                'PRODUCTO_MES'      => array_merge(['producto_codigo', 'producto_nombre'], $dinamicas, ['total_unidades']),
                'PRODUCTO_PRECIO'   => array_merge(['producto_codigo', 'producto_nombre'], $dinamicas, $dinamicas, ['total_unidades', 'total_unidades']),
                'CLIENTE_CATEGORIA' => array_merge(['cliente_ruc', 'cliente_nombre'], $dinamicas, ['total_unidades', 'total_venta']),
                'RENT_PRODUCTO', 'RENT_CATEGORIA', 'RENT_MARCA', 'RENT_MES', 'RENT_CLIENTE', 'RENT_VENDEDOR' => self::clavesRentabilidad($agr, 'excel'),
                default    => array_merge(
                    $consolidado ? [null] : [],
                    ['fecha_emision', 'numero_factura', 'tipo_doc', 'cliente_nombre', 'cliente_ruc'],
                    self::conMotivo($filtros) ? [null] : [],
                    self::conOtrosEstados($filtros) ? ['estado'] : [],
                    ['vendedor_nombre', 'usuario_nombre', 'clave_acceso'],
                    $montos,
                    ['retenciones']
                ),
            };
            $ocultas = $this->ocultas($agr, 'excel');
            $quitar  = [];
            foreach ($claves as $i => $clave) {
                if ($clave !== null && isset($ocultas[$clave])) {
                    $quitar[$i] = true;
                }
            }
            if ($quitar && count($claves) === count($headers)) {
                $sinOcultas = static fn (array $fila): array => array_values(array_diff_key(array_values($fila), $quitar));
                $headers    = $sinOcultas($headers);
                $exportData = array_map($sinOcultas, $exportData);
            }

            $borradoresTxt = $this->describirEstados($filtros);
            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcel('Ventas', $headers, $exportData, 'Reporte_Ventas', $nombreEmpresa,
                $borradoresTxt !== '' ? ['Estados' => $borradoresTxt] : []);
            exit;
        } catch (\Throwable $e) {
            echo "Error al generar Excel: " . $e->getMessage();
        }
    }

    /**
     * PDF del reporte. Una sola definición de columnas (columnasPdf()) alimenta el <thead>,
     * el cuerpo y la fila de totales: así el `width:%` sale repetido en el <th> Y en cada
     * <td>, que es lo único que hace que Html2Pdf respete el ancho — con el ancho solo en
     * el <th> ensancha la columna hasta que el texto quepa en una línea y la tabla se sale
     * de la hoja (ver docs/manual/modulos/reporte-ventas.md, "Exportar" › "Qué trae el PDF").
     * El detallado sale horizontal (sus once columnas —doce en consolidado o con Motivo— no caben en A4
     * retrato); los agrupados, retrato con la columna descriptiva lo más ancha posible.
     */
    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();
        [$idsEmpresa, $consolidado] = $this->resolverAlcance($idEmpresa, $filtros);
        $idEmpresaActiva = $idEmpresa;
        $idEmpresa       = $idsEmpresa; // alcance del reporte (una empresa o el grupo RUC)
        $agrupar         = (string) $filtros['agrupar_por'];

        // Consultar datos
        [$rows, $meses] = $this->consultarFilas($idEmpresa, $filtros);

        $totales = $this->repository->getEstadisticas($idEmpresa, $filtros);

        try {
            $empresa       = (new \App\models\Empresa())->getPorId($idEmpresaActiva) ?? [];
            $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE VENTAS';
            $filtrosTxt    = $this->describirFiltros($idsEmpresa, $filtros, $consolidado);

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) require_once $autoload;

            // Orientación elegida por la empresa al personalizar ('auto' = la de siempre).
            self::$orientacionPdf = $this->personalizacion($agrupar)['orientacion'];

            $html      = $this->htmlPdf($agrupar, $consolidado, $rows, $totales, $filtrosTxt, $idEmpresaActiva, $nombreEmpresa, $meses, self::conMotivo($filtros));
            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf(self::pdfHorizontal($agrupar, $meses) ? 'L' : 'P', 'A4', 'es');
            $html2pdf->writeHTML($html);
            $html2pdf->output('ReporteVentas_' . ucfirst(strtolower($agrupar)) . '_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            echo "Error al generar PDF: " . $e->getMessage();
        }
    }

    /**
     * HTML del PDF (encabezado + filtros + indicadores + listado + totales). Separado de
     * exportPdf() para poder generarlo —y medirlo— con cualquier juego de filas.
     */
    private function htmlPdf(string $agrupar, bool $consolidado, array $rows, array $totales,
                             array $filtrosTxt, int $idEmpresaActiva, string $nombreEmpresa, array $meses = [],
                             bool $conMotivo = false): string
    {
        $cols      = $this->sinOcultasPdf($agrupar, $this->columnasPdf($agrupar, $consolidado, $meses, $conMotivo));
        $nCols     = count($cols);
        $fs        = self::pdfFuentePt($agrupar, $meses) . 'pt';

        // Cuerpo: los mismos anchos que el <thead>, celda por celda (obligatorio en
        // Html2Pdf). Filas alternas en gris muy claro: no admite :nth-child, así que el
        // fondo se escribe en el style de cada <td>.
        $cuerpo = '';
        $i = 0;
        foreach ($rows as $r) {
            $zebra = (++$i % 2 === 0) ? 'background:#f6f8fa;' : '';
            $cuerpo .= '<tr>';
            foreach ($cols as $c) {
                $cls = $c['cls'] !== '' ? " class='{$c['cls']}'" : '';
                $cuerpo .= "<td{$cls} style='width:{$c['w']}%;{$zebra}'>" . ($c['val'])($r) . '</td>';
            }
            $cuerpo .= '</tr>';
        }
        if ($cuerpo === '') {
            $cuerpo = "<tr><td colspan='{$nCols}' class='text-center' style='width:100%;padding:8px;'>"
                    . 'Sin resultados para los filtros aplicados.</td></tr>';
        }

        $encabezados = '';
        foreach ($cols as $c) {
            $encabezados .= "<th style='width:{$c['w']}%;'>" . htmlspecialchars($c['lbl']) . '</th>';
        }

        $etiquetaTot = 'TOTALES GENERALES (' . count($rows) . ' ' . $this->sustantivoFilas($agrupar, count($rows)) . ')';
        $filaTotales = $this->filaTotalesPdf($cols, $totales, $rows, $etiquetaTot);
        $titulo      = 'Reporte de Ventas · ' . (self::AGRUPACION_LBL[$agrupar] ?? 'Detallado');
        if ($agrupar === 'PRODUCTO_PRECIO' && $meses) {
            $titulo .= strlen((string) $meses[0]) === 4 ? ' (por año)' : ' (por mes)';
        }

        ob_start();
        ?>
        <style>
            body { font-family: Arial, sans-serif; color: #000; }
            table { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0 0 6px 0; }
            th { background: #e3e9f0; border: 1px solid #9aa7b4; padding: 3px; text-align: center;
                 font-size: <?= $fs ?>; font-weight: bold; color: #1b2a3a; }
            td { border: 1px solid #c3ccd6; padding: 2px 3px; font-size: <?= $fs ?>; word-wrap: break-word; }
            .text-end { text-align: right; }
            .text-center { text-align: center; }
            .sub { font-size: 6.5pt; color: #6a747e; }
            .header { text-align: center; }
            .header h2 { margin: 0 0 1px 0; font-size: 13pt; color: #1b2a3a; }
            .header h3 { margin: 0 0 1px 0; font-size: 10pt; color: #2c4a6b; }
            .header p  { margin: 0; font-size: 7.5pt; color: #555; }
            <?= self::CSS_FILTROS_PDF ?>
            table.kpis { margin-bottom: 8px; }
            table.kpis td { border: 1px solid #c3ccd6; background: #f4f7fa; padding: 4px 3px; text-align: center; }
            .k-lbl { font-size: 6.5pt; color: #55606b; }
            .k-val { font-size: 10pt; font-weight: bold; color: #1b2a3a; }
            .k-tot { color: #146c43; }
            table.tot { margin-top: 0; }
            table.tot td { border: 1px solid #9aa7b4; background: #e3e9f0; font-weight: bold;
                           font-size: <?= $fs ?>; padding: 3px; color: #1b2a3a; }
        </style>
        <?php // Los back* se SUMAN a los márgenes por defecto de Html2Pdf (5,5,5,8 mm): con
              // 3 mm a los lados la hoja queda con 8 mm reales y el listado usa 194 mm de
              // ancho útil (281 mm en horizontal), que es sobre lo que están calculados los
              // % de columnasPdf(). El pie "Página x/y" se dibuja a 11 mm del borde. ?>
        <page backtop="7mm" backbottom="7mm" backleft="3mm" backright="3mm" footer="page">
        <?= $this->encabezadoPdf($idEmpresaActiva, $nombreEmpresa, $titulo) ?>
        <?= $this->bloqueFiltrosPdf($filtrosTxt) ?>
        <?= self::esRentabilidad($agrupar) ? $this->bloqueRentabilidadPdf($rows) : $this->bloqueTotalesPdf($totales) ?>
        <table>
            <thead><tr><?= $encabezados ?></tr></thead>
            <tbody><?= $cuerpo ?></tbody>
        </table>
        <?php // El total va en su propia tabla y NO en un <tfoot>: Html2Pdf repite el tfoot
              // al pie de TODAS las páginas, siempre con la cifra global, como si fuera el
              // total de esa hoja. ?>
        <table class="tot"><?= $filaTotales ?></table>
        </page>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Ancho de cada carácter en Helvetica/Arial, en milésimas de em: es la fuente core con la
     * que Html2Pdf escribe estos PDF, y la usa columnasPdf() para saber cuándo una palabra no
     * cabe en su columna. Lo que no está en la tabla (dígitos, acentuadas ya normalizadas,
     * símbolos raros) vale 556, el ancho del dígito.
     */
    private const ANCHO_HELVETICA = [
        ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191,
        '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278,
        ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584, '?' => 556, '@' => 1015,
        '[' => 278, '\\' => 278, ']' => 278, '^' => 469, '_' => 556, '`' => 333,
        '{' => 334, '|' => 260, '}' => 334, '~' => 584,
        'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722,
        'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667,
        'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667,
        'Y' => 667, 'Z' => 611,
        'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556, 'h' => 556,
        'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556, 'p' => 556,
        'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556, 'v' => 500, 'w' => 722, 'x' => 500,
        'y' => 500, 'z' => 500,
    ];

    /** Letras acentuadas: miden lo mismo que su letra base. */
    private const SIN_TILDE = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u',
        'Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N','À'=>'A','È'=>'E','Ì'=>'I','Ò'=>'O','Ù'=>'U',
    ];

    /** Ancho de un texto en em (1 em = el tamaño de la fuente en puntos). */
    private static function anchoEm(string $texto): float
    {
        $ancho = 0.0;
        foreach (mb_str_split(strtr($texto, self::SIN_TILDE)) as $ch) {
            $ancho += (self::ANCHO_HELVETICA[$ch] ?? 556) / 1000;
        }
        return $ancho;
    }

    /** Nombre legible de cada agrupación (título del PDF y caja de filtros). También es la lista blanca de `agrupar_por`. */
    private const AGRUPACION_LBL = [
        'NINGUNO'      => 'Detallado',
        'CLIENTE'      => 'Por cliente',
        'PRODUCTO'     => 'Por producto',
        'VARIANTE'     => 'Por variante',
        'FECHA'        => 'Por fecha',
        'CAJERO'       => 'Por cajero',
        'MES'          => 'Por mes',
        'PRODUCTO_MES' => 'Unidades por producto y mes',
        'PRODUCTO_PRECIO' => 'Unidades y precio promedio por producto',
        'CLIENTE_CATEGORIA' => 'Unidades por cliente y categoría',
        'RENT_PRODUCTO'  => 'Rentabilidad por producto',
        'RENT_CATEGORIA' => 'Rentabilidad por categoría',
        'RENT_MARCA'     => 'Rentabilidad por marca',
        'RENT_MES'       => 'Rentabilidad por mes',
        'RENT_CLIENTE'   => 'Rentabilidad por cliente',
        'RENT_VENDEDOR'  => 'Rentabilidad por vendedor',
    ];

    /** Qué cuenta cada fila del listado, para la etiqueta "TOTALES GENERALES (N …)". */
    private function sustantivoFilas(string $agrupar, int $n): string
    {
        return match ($agrupar) {
            'CLIENTE', 'CLIENTE_CATEGORIA' => $n === 1 ? 'cliente' : 'clientes',
            'PRODUCTO', 'PRODUCTO_MES', 'PRODUCTO_PRECIO', 'RENT_PRODUCTO' => $n === 1 ? 'producto' : 'productos',
            'RENT_CATEGORIA' => $n === 1 ? 'categoría' : 'categorías',
            'RENT_MARCA'     => $n === 1 ? 'marca'     : 'marcas',
            'RENT_MES'       => $n === 1 ? 'mes'       : 'meses',
            'RENT_CLIENTE'   => $n === 1 ? 'cliente'   : 'clientes',
            'RENT_VENDEDOR'  => $n === 1 ? 'vendedor'  : 'vendedores',
            'VARIANTE' => $n === 1 ? 'variante'  : 'variantes',
            'FECHA'    => $n === 1 ? 'día'       : 'días',
            'CAJERO'   => $n === 1 ? 'cajero'    : 'cajeros',
            'MES'      => $n === 1 ? 'mes'       : 'meses',
            default    => $n === 1 ? 'documento' : 'documentos',
        };
    }

    /**
     * Orientación de la hoja: horizontal para el detallado (once columnas) y para
     * las vistas por producto y período cuando pasan de seis columnas de mes o año.
     */
    private static function pdfHorizontal(string $agrupar, array $meses): bool
    {
        // La empresa puede fijar la orientación al personalizar el reporte.
        if (self::$orientacionPdf !== 'auto') {
            return self::$orientacionPdf === 'L';
        }
        return $agrupar === 'NINGUNO' || (in_array($agrupar, ['PRODUCTO_MES', 'PRODUCTO_PRECIO'], true) && count($meses) > 6)
            || ($agrupar === 'CLIENTE_CATEGORIA' && count($meses) > 4);
    }

    /**
     * Tamaño de letra del listado del PDF, en puntos: 8 en los agrupados, 7 cuando la hoja
     * va horizontal y 6 en unidades por producto y mes con más de un año de columnas.
     */
    private static function pdfFuentePt(string $agrupar, array $meses): float
    {
        if ((in_array($agrupar, ['PRODUCTO_MES', 'PRODUCTO_PRECIO'], true) && count($meses) > 12) || ($agrupar === 'CLIENTE_CATEGORIA' && count($meses) > 10)) {
            return 6.0;
        }
        // Detallado forzado a vertical: sus columnas necesitan la letra más chica.
        if ($agrupar === 'NINGUNO' && self::$orientacionPdf === 'P') {
            return 6.5;
        }
        return self::pdfHorizontal($agrupar, $meses) ? 7.0 : 8.0;
    }

    /** Clave del catálogo (ColumnasReporte) de cada columna del PDF, por su etiqueta. */
    private const CLAVE_PDF = [
        'NINGUNO'  => ['Fecha' => 'fecha_emision', 'Documento' => 'numero_factura', 'Tipo' => 'tipo_doc', 'Cliente' => 'cliente_nombre', 'Estado' => 'estado',
                       'Vendedor' => 'vendedor_nombre', 'Usuario' => 'usuario_nombre', 'Base 0%' => 'base_0', 'Base IVA' => 'base_iva',
                       'IVA' => 'valor_iva', 'Total' => 'total', 'Retenc.' => 'retenciones'],
        'CLIENTE'  => ['Cliente' => 'cliente_nombre', 'Documentos' => 'cantidad_facturas', 'Saldo x Cobrar' => 'saldo',
                       'Base 0%' => 'base_0', 'Base IVA' => 'base_iva', 'IVA' => 'valor_iva', 'Total' => 'total'],
        'PRODUCTO' => ['Código' => 'producto_codigo', 'Producto' => 'producto_nombre', 'Unidad' => 'unidad_medida', 'Total Venta' => 'total_venta',
                       'Cantidad' => 'cantidad_vendida', '% Venta' => 'pct_venta', '% Unidades' => 'pct_unidades'],
        'VARIANTE' => ['Producto' => 'producto_nombre', 'Variante' => 'variante_nombre', 'Cantidad' => 'cantidad_vendida', 'T.IVA' => 'tarifa_iva',
                       'Base 0%' => 'base_0', 'Base IVA' => 'base_iva', 'IVA' => 'valor_iva', 'Total' => 'total'],
        'FECHA'    => ['Fecha' => 'fecha', 'Documentos' => 'cantidad_facturas', 'Base 0%' => 'base_0', 'Base IVA' => 'base_iva', 'IVA' => 'valor_iva', 'Total' => 'total'],
        'CAJERO'   => ['Cajero' => 'cajero_nombre', 'Documentos' => 'cantidad_facturas', 'Base 0%' => 'base_0', 'Base IVA' => 'base_iva', 'IVA' => 'valor_iva', 'Total' => 'total'],
        'MES'      => ['Mes' => 'mes', 'Documentos' => 'cantidad_facturas', 'Base 0%' => 'base_0', 'Base IVA' => 'base_iva', 'IVA' => 'valor_iva', 'Total' => 'total'],
    ];

    /**
     * Quita del PDF las columnas que la empresa ocultó (botón «Personalizar») y reparte su
     * ancho entre las que quedan, para que la tabla siga ocupando el 100 % de la hoja. Sin
     * columnas ocultas devuelve la lista tal cual.
     */
    private function sinOcultasPdf(string $agrupar, array $cols): array
    {
        $ocultas = $this->ocultas($agrupar, 'pdf');
        if (!$ocultas) {
            return $cols;
        }
        $n = count($cols);
        // Las vistas con columnas que dependen de los datos se identifican por posición (el
        // nombre de un mes o de una categoría podría coincidir con una etiqueta fija).
        $porPosicion = match ($agrupar) {
            'PRODUCTO_MES', 'PRODUCTO_PRECIO' => [0 => 'producto_codigo', 1 => 'producto_nombre', $n - 1 => 'total_unidades'],
            'CLIENTE_CATEGORIA' => [0 => 'cliente_nombre', $n - 2 => 'total_unidades', $n - 1 => 'total_venta'],
            default             => null,
        };
        $quedan = [];
        foreach ($cols as $i => $c) {
            $clave = $porPosicion !== null ? ($porPosicion[$i] ?? null) : (self::CLAVE_PDF[$agrupar][$c['lbl']] ?? null);
            if ($clave === null || !isset($ocultas[$clave])) {
                $quedan[] = $c;
            }
        }
        if (count($quedan) === $n || !$quedan) {
            return $cols;
        }
        $suma = array_sum(array_column($quedan, 'w'));
        $acum = 0.0;
        foreach ($quedan as $i => &$c) {
            $c['w'] = $i === count($quedan) - 1 ? round(100 - $acum, 2) : round($c['w'] * 100 / $suma, 2);
            $acum  += $c['w'];
        }
        unset($c);
        return $quedan;
    }

    /**
     * Columnas del PDF según la agrupación. Cada una declara su ancho en % (la suma es 100),
     * la alineación, cómo se pinta la celda y —si corresponde— de dónde sale su total: el
     * nombre de una clave de getEstadisticas() o un callable que suma las filas del listado.
     *
     * Los anchos están calculados sobre el ancho útil de la hoja (A4 retrato con márgenes de
     * 8 mm ≈ 550 pt; horizontal ≈ 797 pt) para que ningún valor quede cortado: la columna
     * descriptiva (producto, cliente) se lleva todo lo que sobra tras dar a cada importe lo
     * justo para su cifra más larga.
     */
    private function columnasPdf(string $agrupar, bool $consolidado, array $meses = [], bool $conMotivo = false): array
    {
        $e    = static fn ($v): string => htmlspecialchars((string) $v);
        $num  = static fn ($v): string => number_format((float) $v, 2);

        // Ancho útil de la hoja y tamaños de letra de este PDF (ver htmlPdf()). El ancho en
        // puntos de una columna es su % menos el padding y los bordes de la celda.
        $util      = self::pdfHorizontal($agrupar, $meses) ? 796.5 : 549.9;   // A4 horizontal / retrato con 8 mm de margen
        $ptFila    = self::pdfFuentePt($agrupar, $meses);                     // font-size del <td>
        $ptSub     = 6.5;                                                     // font-size del subtexto (.sub)
        $pt        = static fn (int|float $w): float => $w / 100 * $util - 6.0;

        // Html2Pdf reparte el texto en líneas por los espacios, pero NO parte una "palabra"
        // más larga que su columna: esa desborda sobre la vecina. Se cortan a mano solo esas,
        // midiendo el ancho REAL en la fuente (un nombre de 45 letras mayúsculas ocupa un
        // 30 % más que 45 dígitos, así que contar caracteres no sirve) y por carácter, no por
        // byte: cortar a media secuencia UTF-8 rompe la tilde.
        $wrap = static function (string $t, float $anchoPt, float $pts): string {
            $palabras = preg_split('/\s+/', $t) ?: [];
            foreach ($palabras as $i => $p) {
                if (self::anchoEm($p) * $pts <= $anchoPt) {
                    continue;
                }
                $trozos = [''];
                $acum   = 0.0;
                foreach (mb_str_split($p) as $ch) {
                    $a = self::anchoEm($ch) * $pts;
                    if ($acum + $a > $anchoPt && $acum > 0.0) {
                        $trozos[] = '';
                        $acum     = 0.0;
                    }
                    $trozos[count($trozos) - 1] .= $ch;
                    $acum += $a;
                }
                $palabras[$i] = implode("\n", $trozos);
            }
            return nl2br(htmlspecialchars(implode(' ', $palabras)));
        };
        // Celda descriptiva: título en negrita y, debajo y en gris, el dato secundario
        // (código del producto, RUC del cliente), igual que en la tabla de la pantalla.
        $desc = static function (string $titulo, string $sub, float $anchoPt) use ($wrap, $ptFila, $ptSub): string {
            $html = "<span style='font-weight:bold;'>" . $wrap($titulo !== '' ? $titulo : '-', $anchoPt, $ptFila) . '</span>';
            if (trim($sub) !== '') {
                $html .= "<br><span class='sub'>" . $wrap($sub, $anchoPt, $ptSub) . '</span>';
            }
            return $html;
        };
        $sumar = static fn (string $campo): callable
            => static fn (array $rows): float => array_sum(array_map(static fn ($r) => (float) ($r[$campo] ?? 0), $rows));

        // Columnas de importes, comunes a todas las agrupaciones (van al final de la fila).
        $importes = static fn (int $w0, int $wIva, int $wTot): array => [
            ['lbl' => 'Base 0%',  'w' => $w0,   'cls' => 'text-end', 'tot' => 'total_base_0',
             'val' => static fn (array $r): string => $num($r['base_0'] ?? 0)],
            ['lbl' => 'Base IVA', 'w' => $w0,   'cls' => 'text-end', 'tot' => 'total_base_iva',
             'val' => static fn (array $r): string => $num($r['base_iva'] ?? 0)],
            ['lbl' => 'IVA',      'w' => $wIva, 'cls' => 'text-end', 'tot' => 'total_iva',
             'val' => static fn (array $r): string => $num($r['valor_iva'] ?? 0)],
            ['lbl' => 'Total',    'w' => $wTot, 'cls' => 'text-end', 'tot' => 'gran_total',
             'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $num($r['total'] ?? 0) . '</span>'],
        ];

        if ($agrupar === 'PRODUCTO') {
            // Total de venta sin impuestos y participación sobre el total del reporte. El
            // nombre del producto se lleva lo que sobra: es la columna que el usuario lee.
            $cant = static fn ($v): string => self::fmtCantidad((float) $v);
            $pct  = static fn ($v): string => number_format((float) $v, 2) . '%';
            return [
                ['lbl' => 'Código', 'w' => 12, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['producto_codigo'] ?? ''), $pt(12), $ptFila)],
                ['lbl' => 'Producto', 'w' => 36, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['producto_nombre'] ?? ''), $pt(36), $ptFila)],
                ['lbl' => 'Unidad', 'w' => 10, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['unidad_medida'] ?? ''), $pt(10), $ptFila)],
                ['lbl' => 'Total Venta', 'w' => 13, 'cls' => 'text-end', 'tot' => $sumar('total_venta'),
                 'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $num($r['total_venta'] ?? 0) . '</span>'],
                ['lbl' => 'Cantidad', 'w' => 10, 'cls' => 'text-end', 'fmt' => $cant, 'tot' => $sumar('cantidad_vendida'),
                 'val' => static fn (array $r): string => $cant($r['cantidad_vendida'] ?? 0)],
                ['lbl' => '% Venta', 'w' => 9, 'cls' => 'text-end', 'fmt' => $pct, 'tot' => static fn (array $rows): float => $rows ? 100.0 : 0.0,
                 'val' => static fn (array $r): string => $pct($r['pct_venta'] ?? 0)],
                ['lbl' => '% Unidades', 'w' => 10, 'cls' => 'text-end', 'fmt' => $pct, 'tot' => static fn (array $rows): float => $rows ? 100.0 : 0.0,
                 'val' => static fn (array $r): string => $pct($r['pct_unidades'] ?? 0)],
            ];
        }

        if (self::esRentabilidad($agrupar)) {
            // Rentabilidad: ancho fijo para cada importe y la columna descriptiva (producto,
            // categoría, marca o mes) se lleva lo que sobra. Las columnas que la empresa
            // ocultó en el PDF se quitan aquí mismo, antes de repartir el ancho.
            $ocultasPdf = $this->ocultas($agrupar, 'pdf');
            $claves = array_values(array_filter(self::clavesRentabilidad($agrupar, 'pdf'), static fn ($k) => !isset($ocultasPdf[$k])));
            $catR   = \App\Helpers\ColumnasReporte::columnas($this->getRutaModulo(), $agrupar);
            $anchos = ['producto_codigo' => 10, 'categoria_nombre' => 11, 'marca_nombre' => 11, 'productos' => 8, 'clientes' => 8,
                       'cantidad_vendida' => 8, 'precio_promedio' => 8, 'costo_promedio' => 8, 'total_venta' => 11,
                       'costo' => 11, 'utilidad' => 11, 'margen' => 7, 'markup' => 9, 'pct_utilidad' => 8];
            $desc   = ['RENT_PRODUCTO' => 'producto_nombre', 'RENT_CATEGORIA' => 'categoria_nombre',
                       'RENT_MARCA' => 'marca_nombre', 'RENT_MES' => 'mes',
                       'RENT_CLIENTE' => 'cliente_nombre', 'RENT_VENDEDOR' => 'vendedor_nombre'][$agrupar];
            $fijo   = 0;
            foreach ($claves as $k) {
                if ($k !== $desc) { $fijo += $anchos[$k] ?? 8; }
            }
            $wDesc  = max(14, 100 - $fijo);
            $escala = $fijo > 0 ? (100 - $wDesc) / $fijo : 1;   // si no cabe, se encogen los fijos
            $cant   = static fn ($v): string => self::fmtCantidad((float) $v);
            $pct    = static fn ($v): string => self::fmtPct($v);
            $tR     = static fn (string $campo): callable => static fn (array $rows) => self::totalesRentabilidad($rows)[$campo];

            $cols = [];
            foreach ($claves as $k) {
                $w   = $k === $desc ? $wDesc : round(($anchos[$k] ?? 8) * $escala, 2);
                $lbl = (string) ($catR[$k]['corto'] ?? $catR[$k]['titulo'] ?? $k);
                $col = ['lbl' => $lbl, 'w' => $w, 'cls' => 'text-end'];
                switch ($k) {
                    case 'producto_codigo':
                    case 'producto_nombre':
                    case 'categoria_nombre':
                    case 'marca_nombre':
                    case 'mes':
                    case 'vendedor_nombre':
                        $col['cls'] = '';
                        $col['val'] = static fn (array $r): string => ($k === $desc ? "<span style='font-weight:bold;'>" : '<span>')
                            . $wrap(self::etiquetaRentabilidad($r, $k), $pt((int) floor($w)), $ptFila) . '</span>';
                        break;
                    case 'cliente_nombre':
                        // Nombre en negrita y, debajo, la cédula o RUC (como en pantalla).
                        $col['cls'] = '';
                        $col['val'] = static fn (array $r): string => "<span style='font-weight:bold;'>"
                            . $wrap((string) ($r['cliente_nombre'] ?? ''), $pt((int) floor($w)), $ptFila) . '</span>'
                            . (trim((string) ($r['cliente_ruc'] ?? '')) !== ''
                                ? "<br><span class='sub'>" . htmlspecialchars((string) $r['cliente_ruc']) . '</span>' : '');
                        break;
                    case 'productos':
                    case 'clientes':
                        $col['cls'] = 'text-center';
                        $col['val'] = static fn (array $r): string => (string) (int) ($r[$k] ?? 0);
                        break;
                    case 'cantidad_vendida':
                        $col['fmt'] = $cant;
                        $col['tot'] = $sumar('cantidad_vendida');
                        $col['val'] = static fn (array $r): string => $cant($r['cantidad_vendida'] ?? 0);
                        break;
                    case 'precio_promedio':
                    case 'costo_promedio':
                        $col['val'] = static fn (array $r): string => $num($r[$k] ?? 0);
                        break;
                    case 'margen':
                    case 'markup':
                    case 'pct_utilidad':
                        $col['fmt'] = $pct;
                        $col['tot'] = $tR($k);
                        $col['val'] = static fn (array $r): string => $pct($r[$k] ?? null);
                        break;
                    case 'utilidad':
                        $col['tot'] = $tR('utilidad');
                        $col['val'] = static fn (array $r): string => "<span style='font-weight:bold;" . ((float) ($r['utilidad'] ?? 0) < 0 ? 'color:#b02a37;' : '') . "'>"
                            . $num($r['utilidad'] ?? 0) . '</span>';
                        break;
                    default: // total_venta, costo
                        $col['tot'] = $tR($k);
                        $col['val'] = static fn (array $r): string => $num($r[$k] ?? 0);
                }
                $cols[] = $col;
            }
            return $cols;
        }

        if ($agrupar === 'PRODUCTO_MES' || $agrupar === 'PRODUCTO_PRECIO') {
            // Código y total fijos; los meses se reparten lo que queda hasta dejar a la
            // descripción al menos un 22 %, y cada mes se acota entre 4 % y 9 %.
            $n     = count($meses);
            $wCod  = 11;
            $wTot  = 8;
            $wMes  = $n > 0 ? max(4, min(9, (int) floor((100 - $wCod - $wTot - 22) / $n))) : 0;
            if ($agrupar === 'PRODUCTO_PRECIO' && $n > 0) {
                // Con decimales las cantidades son más largas: meses más anchos, descripción desde 19 %.
                $wTot = 9;
                $wMes = max(4, min(9, floor((100 - $wCod - $wTot - 19) / $n * 10) / 10));
            }
            $wDesc = 100 - $wCod - $wTot - $wMes * $n;
            $cant  = static fn ($v): string => self::fmtCantidad((float) $v);
            $cols  = [
                ['lbl' => 'Código', 'w' => $wCod, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['producto_codigo'] ?? ''), $pt($wCod), $ptFila)],
                ['lbl' => 'Descripción', 'w' => $wDesc, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['producto_nombre'] ?? ''), $pt($wDesc), $ptFila)],
            ];
            if ($agrupar === 'PRODUCTO_PRECIO') {
                // Unidades y, debajo, el precio promedio; el total se arma con la fila suma.
                $celda = static function (array $r, ?string $p): string {
                    [$u, $prom] = self::unidadesYPrecio($r, $p);
                    return self::fmtCantidad($u) . ($prom === null ? '' : "<br><span class='sub'>" . self::fmtPrecioProm($prom) . '</span>');
                };
                foreach (array_merge($meses, [null]) as $p) {
                    $cols[] = ['lbl' => $p === null ? 'Total' : self::formatearMesCorto($p), 'w' => $p === null ? $wTot : $wMes, 'cls' => 'text-end',
                               'tot' => true,
                               'tot_html' => static fn (array $rows): string => $celda(self::sumaUnidadesPrecio($rows, $meses), $p),
                               'val' => static fn (array $r): string => $p === null
                                   ? "<span style='font-weight:bold;'>" . $celda($r, null) . '</span>' : $celda($r, $p)];
                }
                return $cols;
            }
            foreach ($meses as $m) {
                $cols[] = ['lbl' => self::formatearMesCorto($m), 'w' => $wMes, 'cls' => 'text-end', 'fmt' => $cant,
                           'tot' => static fn (array $rows): float => self::sumarUnidades($rows, $m),
                           'val' => static fn (array $r): string => $cant($r['meses'][$m] ?? 0)];
            }
            $cols[] = ['lbl' => 'Total', 'w' => $wTot, 'cls' => 'text-end', 'fmt' => $cant,
                       'tot' => static fn (array $rows): float => self::sumarUnidades($rows, null),
                       'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $cant($r['total_unidades'] ?? 0) . '</span>'];
            return $cols;
        }

        if ($agrupar === 'CLIENTE_CATEGORIA') {
            // Totales fijos; las categorías se reparten lo que queda hasta dejar al cliente
            // al menos un 22 %, y cada una se acota entre 4 % y 12 %.
            $n     = count($meses);
            $wUni  = 8;
            $wVta  = 10;
            $wCat  = $n > 0 ? max(4, min(12, (int) floor((100 - $wUni - $wVta - 22) / $n))) : 0;
            $wCli  = 100 - $wUni - $wVta - $wCat * $n;
            $cant  = static fn ($v): string => self::fmtCantidad((float) $v);
            $cols  = [
                ['lbl' => 'Cliente', 'w' => $wCli, 'cls' => '',
                 'val' => static fn (array $r): string => $desc((string) ($r['cliente_nombre'] ?? ''), (string) ($r['cliente_ruc'] ?? ''), $pt($wCli))],
            ];
            foreach ($meses as $c => $nombre) {
                $c = (string) $c;
                $cols[] = ['lbl' => (string) $nombre, 'w' => $wCat, 'cls' => 'text-end', 'fmt' => $cant,
                           'tot' => static fn (array $rows): float => self::sumarCategoria($rows, $c),
                           'val' => static fn (array $r): string => $cant($r['categorias'][$c] ?? 0)];
            }
            $cols[] = ['lbl' => 'Total Unid.', 'w' => $wUni, 'cls' => 'text-end', 'fmt' => $cant,
                       'tot' => static fn (array $rows): float => self::sumarCategoria($rows, null),
                       'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $cant($r['total_unidades'] ?? 0) . '</span>'];
            $cols[] = ['lbl' => 'Total Venta', 'w' => $wVta, 'cls' => 'text-end', 'tot' => $sumar('total_venta'),
                       'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $num($r['total_venta'] ?? 0) . '</span>'];
            return $cols;
        }

        if ($agrupar === 'VARIANTE') {
            return array_merge([
                ['lbl' => 'Producto', 'w' => 25, 'cls' => '',
                 'val' => static fn (array $r): string => $wrap((string) ($r['producto_nombre'] ?? ''), $pt(25), $ptFila)],
                ['lbl' => 'Variante', 'w' => 21, 'cls' => '',
                 'val' => static fn (array $r): string => $desc((string) ($r['variante_nombre'] ?? ''), (string) ($r['variante_valor'] ?? ''), $pt(21))],
                ['lbl' => 'Cantidad', 'w' => 8, 'cls' => 'text-end',
                 'val' => static fn (array $r): string => $num($r['cantidad_vendida'] ?? 0)],
                ['lbl' => 'T.IVA', 'w' => 6, 'cls' => 'text-center',
                 'val' => static fn (array $r): string => (float) ($r['tarifa_iva'] ?? 0) . '%'],
            ], $importes(10, 9, 11));
        }

        if ($agrupar === 'CLIENTE') {
            return array_merge([
                ['lbl' => 'Cliente', 'w' => 32, 'cls' => '',
                 'val' => static fn (array $r): string => $desc((string) ($r['cliente_nombre'] ?? ''), (string) ($r['cliente_ruc'] ?? ''), $pt(32))],
                // Número de documentos del cliente en el reporte (mismo conteo que el título del
                // nombre en pantalla y la columna del Excel). La etiqueta 'Documentos' hace que
                // filaTotalesPdf() sume sin decimales.
                ['lbl' => 'Documentos', 'w' => 8, 'cls' => 'text-center', 'tot' => $sumar('cantidad_facturas'),
                 'val' => static fn (array $r): string => (string) (int) ($r['cantidad_facturas'] ?? 0)],
                ['lbl' => 'Saldo x Cobrar', 'w' => 12, 'cls' => 'text-end', 'tot' => $sumar('saldo'),
                 'val' => static fn (array $r): string => $num($r['saldo'] ?? 0)],
            ], $importes(12, 11, 13));
        }

        if ($agrupar === 'CAJERO') {
            return array_merge([
                ['lbl' => 'Cajero', 'w' => 24, 'cls' => '',
                 'val' => static fn (array $r): string => $desc((string) ($r['cajero_nombre'] ?? ''), '', $pt(24))],
                ['lbl' => 'Documentos', 'w' => 14, 'cls' => 'text-center', 'tot' => $sumar('cantidad_facturas'),
                 'val' => static fn (array $r): string => (string) (int) ($r['cantidad_facturas'] ?? 0)],
            ], $importes(15, 14, 18));
        }

        if ($agrupar === 'FECHA' || $agrupar === 'MES') {
            $esMes = ($agrupar === 'MES');
            return array_merge([
                ['lbl' => $esMes ? 'Mes' : 'Fecha', 'w' => 24, 'cls' => $esMes ? '' : 'text-center',
                 'val' => static fn (array $r): string => "<span style='font-weight:bold;'>"
                     . ($esMes ? self::formatearMes((string) ($r['mes'] ?? '')) : $e(date('d-m-Y', strtotime((string) ($r['fecha'] ?? '')))))
                     . '</span>'],
                ['lbl' => 'Documentos', 'w' => 14, 'cls' => 'text-center', 'tot' => $sumar('cantidad_facturas'),
                 'val' => static fn (array $r): string => (string) (int) ($r['cantidad_facturas'] ?? 0)],
            ], $importes(15, 14, 18));
        }

        // DETALLADO: A4 horizontal. En consolidado entra la columna del establecimiento,
        // que se descuenta del nombre del cliente (la única que se puede partir en líneas).
        $cols = [];
        if ($consolidado) {
            $cols[] = ['lbl' => 'Estab.', 'w' => 5, 'cls' => 'text-center',
                       'val' => static fn (array $r): string => $wrap((string) ($r['establecimiento'] ?? ''), $pt(5), $ptFila)];
        }
        // Notas de crédito: entra la columna "Motivo" tras el cliente. Su ancho (15 %; 13 % en
        // consolidado) sale de recortar un poco las demás columnas de texto; la suma sigue en 100.
        // La columna "Tipo" (6 %) sale del cliente, el motivo, el vendedor y el usuario.
        $wTip = 6;
        [$wFec, $wDoc, $wCli, $wMot, $wEst, $wVen, $wUsu, $wRet] = $conMotivo
            ? ($consolidado ? [6, 9, 10, 10, 7, 7, 7, 5] : [6, 9, 13, 12, 7, 7, 7, 5])
            : ($consolidado ? [7, 10, 13, 0, 8, 9, 8, 6] : [7, 10, 17, 0, 8, 9, 9, 6]);
        $colMotivo = $conMotivo ? [
            ['lbl' => 'Motivo', 'w' => $wMot, 'cls' => '',
             'val' => static fn (array $r): string => $wrap((string) ($r['motivo'] ?? ''), $pt($wMot), $ptFila)],
        ] : [];
        return array_merge($cols, [
            ['lbl' => 'Fecha', 'w' => $wFec, 'cls' => 'text-center',
             'val' => static fn (array $r): string => $e(date('d-m-Y', strtotime((string) ($r['fecha_emision'] ?? ''))))],
            ['lbl' => 'Documento', 'w' => $wDoc, 'cls' => '',
             'val' => static fn (array $r): string => $wrap((string) ($r['numero_factura'] ?? ''), $pt($wDoc), $ptFila)],
            ['lbl' => 'Tipo', 'w' => $wTip, 'cls' => '',
             'val' => static fn (array $r): string => $wrap((string) ($r['tipo_doc'] ?? ''), $pt($wTip), $ptFila)],
            ['lbl' => 'Cliente', 'w' => $wCli, 'cls' => '',
             'val' => static fn (array $r): string => $desc((string) ($r['cliente_nombre'] ?? ''), (string) ($r['cliente_ruc'] ?? ''), $pt($wCli))],
        ], $colMotivo, [
            ['lbl' => 'Estado', 'w' => $wEst, 'cls' => 'text-center',
             'val' => static fn (array $r): string => $wrap(strtoupper((string) ($r['estado'] ?? '')), $pt($wEst), $ptFila)],
            ['lbl' => 'Vendedor', 'w' => $wVen, 'cls' => '',
             'val' => static fn (array $r): string => $wrap((string) ($r['vendedor_nombre'] ?? ''), $pt($wVen), $ptFila)],
            ['lbl' => 'Usuario', 'w' => $wUsu, 'cls' => '',
             'val' => static fn (array $r): string => $wrap((string) ($r['usuario_nombre'] ?? ''), $pt($wUsu), $ptFila)],
            ['lbl' => 'Base 0%', 'w' => 7, 'cls' => 'text-end', 'tot' => 'total_base_0',
             'val' => static fn (array $r): string => $num($r['base_0'] ?? 0)],
            ['lbl' => 'Base IVA', 'w' => 7, 'cls' => 'text-end', 'tot' => 'total_base_iva',
             'val' => static fn (array $r): string => $num($r['base_iva'] ?? 0)],
            ['lbl' => 'IVA', 'w' => 6, 'cls' => 'text-end', 'tot' => 'total_iva',
             'val' => static fn (array $r): string => $num($r['valor_iva'] ?? 0)],
            ['lbl' => 'Total', 'w' => 8, 'cls' => 'text-end', 'tot' => 'gran_total',
             'val' => static fn (array $r): string => "<span style='font-weight:bold;'>" . $num($r['total'] ?? 0) . '</span>'],
            ['lbl' => 'Retenc.', 'w' => $wRet, 'cls' => 'text-end', 'tot' => $sumar('retenciones'),
             'val' => static fn (array $r): string => $num($r['retenciones'] ?? 0)],
        ]);
    }

    /**
     * Fila "TOTALES GENERALES" como tabla aparte (ver exportPdf(): un <tfoot> se repetiría en
     * todas las páginas). La etiqueta absorbe con un colspan las columnas iniciales que no
     * totalizan nada, y a partir de ahí cada columna conserva su ancho para que la rejilla
     * calce con la tabla de arriba.
     */
    private function filaTotalesPdf(array $cols, array $totales, array $rows, string $etiqueta): string
    {
        $primera = null;
        foreach ($cols as $i => $c) {
            if (!empty($c['tot'])) { $primera = $i; break; }
        }
        if ($primera === null) {
            return '';
        }
        $html = '<tr>';
        if ($primera > 0) {
            $anchoEtq = 0;
            for ($i = 0; $i < $primera; $i++) {
                $anchoEtq += (float) $cols[$i]['w'];
            }
            $html .= "<td colspan='{$primera}' class='text-end' style='width:{$anchoEtq}%;'>"
                   . htmlspecialchars($etiqueta) . ':</td>';
        }
        for ($i = $primera, $n = count($cols); $i < $n; $i++) {
            $c   = $cols[$i];
            $val = '';
            if (isset($c['tot_html'])) {
                // La columna arma su propio total (unidades y precio promedio en una celda).
                $val = ($c['tot_html'])($rows);
            } elseif (!empty($c['tot'])) {
                $crudo = $c['tot'] instanceof \Closure
                    ? ($c['tot'])($rows)
                    : ($totales[$c['tot']] ?? 0);
                $monto = (float) $crudo;
                if (isset($c['fmt'])) {
                    // Formato propio de la columna (unidades, %, sin símbolo de moneda). Recibe el
                    // valor tal cual: un null (markup sin costo) se pinta como raya.
                    $val = ($c['fmt'])($crudo === null ? null : $monto);
                } elseif ($c['lbl'] === 'Documentos' || $c['lbl'] === 'Productos') {
                    $val = number_format($monto, 0);
                } elseif ($c['lbl'] === 'Total') {
                    $val = "<span style='color:#146c43;'>$" . number_format($monto, 2) . '</span>';
                } else {
                    $val = number_format($monto, 2);
                }
            }
            $html .= "<td class='text-end' style='width:{$c['w']}%;'>{$val}</td>";
        }
        return $html . '</tr>';
    }

    /**
     * Banda de indicadores bajo el encabezado: los mismos valores que la tarjeta de control
     * de la pantalla (documentos, subtotal general, IVA y total), para que el PDF se entienda
     * sin tener el módulo abierto. El desglose por tarifa va en las columnas de la tabla.
     */
    private function bloqueTotalesPdf(array $totales): string
    {
        $kpi = static function (string $lbl, string $val, bool $destacar = false): string {
            $cls = $destacar ? 'k-val k-tot' : 'k-val';
            return "<td style='width:25%;'><span class='k-lbl'>" . htmlspecialchars($lbl) . '</span><br>'
                 . "<span class='{$cls}'>" . $val . '</span></td>';
        };
        return '<table class="kpis"><tr>'
            . $kpi('DOCUMENTOS', number_format((float) ($totales['total_documentos'] ?? 0), 0))
            . $kpi('SUBTOTAL', '$' . number_format((float) ($totales['total_subtotal'] ?? 0), 2))
            . $kpi('IVA', '$' . number_format((float) ($totales['total_iva'] ?? 0), 2))
            . $kpi('TOTAL', '$' . number_format((float) ($totales['gran_total'] ?? 0), 2), true)
            . '</tr></table>';
    }

    /**
     * Banda de indicadores de las vistas de rentabilidad: venta sin impuestos, costo,
     * utilidad y margen (los mismos de la tarjeta «Utilidad bruta» de la pantalla) y, si
     * hubo, el aviso de ventas sin costo o con costo estimado con la ficha del producto.
     */
    private function bloqueRentabilidadPdf(array $rows): string
    {
        $t   = self::totalesRentabilidad($rows);
        $kpi = static function (string $lbl, string $val, bool $destacar = false): string {
            $cls = $destacar ? 'k-val k-tot' : 'k-val';
            return "<td style='width:25%;'><span class='k-lbl'>" . htmlspecialchars($lbl) . '</span><br>'
                 . "<span class='{$cls}'>" . $val . '</span></td>';
        };
        $html = '<table class="kpis"><tr>'
            . $kpi('VENTA SIN IMPUESTOS', '$' . number_format($t['total_venta'], 2))
            . $kpi('COSTO DE LO VENDIDO', '$' . number_format($t['costo'], 2))
            . $kpi('UTILIDAD BRUTA', '$' . number_format($t['utilidad'], 2), true)
            . $kpi('MARGEN SOBRE LA VENTA', self::fmtPct($t['margen']))
            . '</tr></table>';
        $notas = [];
        if (abs($t['costo_estimado']) > 0.004) {
            $notas[] = 'El costo incluye $' . number_format($t['costo_estimado'], 2)
                     . ' estimado con el costo de la ficha del producto (ventas que no movieron inventario).';
        }
        if ($t['venta_sin_costo'] > 0.004) {
            $notas[] = 'Ventas por $' . number_format($t['venta_sin_costo'], 2)
                     . ' no tienen costo registrado: su utilidad sale igual a la venta.';
        }
        if ($notas) {
            $html .= "<p style='font-size:7pt;color:#8a5a00;margin:0 0 6px 0;'>" . htmlspecialchars(implode(' ', $notas)) . '</p>';
        }
        return $html;
    }

    /**
     * Encabezado del PDF: logo del establecimiento a la izquierda del nombre de la empresa,
     * con el título del reporte y la fecha de generación. Html2Pdf no admite float ni flex,
     * así que va en una tabla de tres celdas —logo | textos | celda vacía del mismo ancho que
     * la del logo— para que el nombre siga centrado en la hoja. Sin logo, encabezado centrado.
     */
    private function encabezadoPdf(int $idEmpresa, string $nombreEmpresa, string $titulo): string
    {
        $textos = '<h2>' . htmlspecialchars($nombreEmpresa) . '</h2>'
            . '<h3>' . htmlspecialchars($titulo) . '</h3>'
            . '<p>Generado: ' . date('d-m-Y H:i:s') . '</p>';
        $logo = $this->logoPdf($idEmpresa);
        if ($logo === '') {
            return "<div class=\"header\" style=\"margin-bottom:8px;\">{$textos}</div>";
        }
        $celda = 'border:none;padding:0;vertical-align:middle;';
        return '<table style="margin-bottom:8px;"><tr>'
            . "<td style=\"width:22%;{$celda}\"><img src=\"" . htmlspecialchars($logo) . "\" style=\"max-width:40mm;max-height:18mm;\"></td>"
            . "<td style=\"width:56%;{$celda}\"><div class=\"header\">{$textos}</div></td>"
            . "<td style=\"width:22%;{$celda}\"></td>"
            . '</tr></table>';
    }

    /**
     * Ruta en disco del logo del establecimiento principal ('' si no hay). La tabla guarda la
     * URL pública (empresa_establecimiento.logo_ruta) y se resuelve igual que en los demás PDF
     * del sistema. Solo se devuelve si es una imagen legible: ante una imagen que no puede
     * medir, Html2Pdf aborta el PDF entero, y un logo dañado no debe impedir sacar el reporte.
     */
    private function logoPdf(int $idEmpresa): string
    {
        $ruta = (string) ((new \App\models\Empresa())->getEstablecimientos($idEmpresa)[0]['logo_ruta'] ?? '');
        if ($ruta === '') {
            return '';
        }
        $clean = ltrim($ruta, '/');
        if (strpos($clean, 'sistema/public/') === 0) {
            $clean = substr($clean, strlen('sistema/public/'));
        } elseif (strpos($clean, 'sistema/') === 0) {
            $clean = substr($clean, strlen('sistema/'));
        }
        if (strpos($clean, 'public/') === 0) {
            $clean = substr($clean, strlen('public/'));
        }
        foreach ([MVC_ROOT . '/public/' . $clean, MVC_ROOT . '/' . $clean] as $cand) {
            if (is_file($cand) && @getimagesize($cand)) {
                return $cand;
            }
        }
        return '';
    }

    /**
     * Caja "Filtros aplicados" del PDF, con dos pares etiqueta/valor por fila.
     * Html2Pdf no admite float ni flex y, con un colspan en la primera fila, ignora los anchos
     * declarados de esa tabla: por eso el título va en su propia tabla de una celda y los pares
     * en otra donde TODAS las filas llevan las mismas cuatro celdas con los mismos anchos (que
     * una declare otros basta para que adopte ESOS y la tabla se salga de la hoja).
     */
    private function bloqueFiltrosPdf(array $filtrosTxt): string
    {
        if (!$filtrosTxt) {
            return '';
        }
        $e     = static fn ($v): string => htmlspecialchars((string) $v);
        $pares = [];
        foreach ($filtrosTxt as $lbl => $val) {
            $pares[] = [(string) $lbl, trim((string) $val)];
        }
        $filas = '';
        for ($i = 0, $n = count($pares); $i < $n; $i += 2) {
            [$lblA, $valA] = $pares[$i];
            [$lblB, $valB] = $pares[$i + 1] ?? ['', ''];
            $filas .= '<tr>'
                . "<td class='f-lbl' style='width:16%;'>" . ($lblA !== '' ? $e($lblA) . ':' : '') . '</td>'
                . "<td style='width:34%;'>" . $e($valA) . '</td>'
                . "<td class='f-lbl' style='width:16%;'>" . ($lblB !== '' ? $e($lblB) . ':' : '') . '</td>'
                . "<td style='width:34%;'>" . $e($valB) . '</td>'
                . '</tr>';
        }
        return "<table class='fil-tit'><tr><td style='width:100%;'>Filtros aplicados</td></tr></table>"
            . "<table class='filtros'>{$filas}</table>";
    }

    /** Estilos de la caja "Filtros aplicados" (mismo formato que en Cuentas por Cobrar). */
    private const CSS_FILTROS_PDF = '
        table.fil-tit { margin-bottom: 0; }
        table.fil-tit td { background: #e9ecef; border: 1px solid #9aa7b4; padding: 3px 5px; font-size: 8.5pt; font-weight: bold; color: #1b2a3a; }
        table.filtros { margin-bottom: 8px; }
        table.filtros td { border: 1px solid #c3ccd6; padding: 2px 4px; font-size: 7.5pt; color: #000; }
        table.filtros td.f-lbl { background: #f8f9fa; font-weight: bold; }
    ';

    /**
     * Descripción legible de los filtros aplicados para la caja del PDF: etiqueta => valor,
     * con los ids de cliente, vendedor y producto resueltos a nombre. Los filtros de uso
     * ocasional (variante, info adicional, estado) solo aparecen cuando traen valor.
     */
    private function describirFiltros(array $idsEmpresa, array $filtros, bool $consolidado): array
    {
        $idEmpresa  = (int) $_SESSION['id_empresa'];
        $tipoDocLbl = [
            'FACTURA'          => 'Facturas de venta',
            'RECIBO'           => 'Recibos de venta',
            'NOTA_CREDITO'     => 'Notas de crédito en ventas',
            'FACTURA_MENOS_NC' => 'Facturas de venta menos NC de ventas',
            'TODOS'            => 'Todos: facturas + recibos - NC de ventas', // guion ASCII: la fuente del PDF no trae el signo menos
        ];

        $fmt   = static fn (string $f): string => $f !== '' ? date('d-m-Y', strtotime($f)) : '';
        $desde = $fmt((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = $fmt((string) ($filtros['fecha_hasta'] ?? ''));
        if ($desde !== '' && $hasta !== '') {
            $periodo = "Del {$desde} al {$hasta}";
        } elseif ($desde !== '') {
            $periodo = "Desde {$desde}";
        } elseif ($hasta !== '') {
            $periodo = "Hasta {$hasta}";
        } else {
            $periodo = 'Sin límite de fechas';
        }

        $vendedorTxt = 'Todos';
        $idsAlcance  = \App\Helpers\AlcanceRegistros::idsVendedor($filtros);
        if (count($idsAlcance) === 1) {
            // Usuario restringido (§6) a un solo vendedor: el suyo, o el que eligió de
            // los que le dejaron visibles.
            $v = (new \App\repositories\modulos\VendedorRepository())->findById($idsAlcance[0], $idEmpresa);
            $vendedorTxt = $v['nombre'] ?? 'Su vendedor';
        } elseif ($idsAlcance) {
            // Varios vendedores visibles ("Vendedores que puede ver") y ninguno elegido.
            $vendedorTxt = count($idsAlcance) . ' vendedores habilitados';
        } elseif (!empty($filtros['id_vendedor'])) {
            $v = (new \App\repositories\modulos\VendedorRepository())->findById((int) $filtros['id_vendedor'], $idEmpresa);
            $vendedorTxt = $v['nombre'] ?? ('#' . (int) $filtros['id_vendedor']);
        }

        $cxcRepo    = new \App\repositories\modulos\CuentasPorCobrarRepository();
        $clienteTxt = 'Todos';
        if (!empty($filtros['id_cliente'])) {
            $ids = is_array($filtros['id_cliente']) ? $filtros['id_cliente'] : explode(',', (string) $filtros['id_cliente']);
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if ($ids) {
                // El filtro viene expandido a las demás filas del mismo cliente (cédula/RUC y,
                // en consolidado, otros establecimientos): se nombra una sola vez por cliente.
                $nombres = [];
                $vistos  = [];
                foreach ($cxcRepo->getClientesPorIds($ids, $idsEmpresa) as $id => $c) {
                    $clave = IdentificacionTercero::claveGrupo($c['identificacion'], 'id:' . $id);
                    if (isset($vistos[$clave])) {
                        continue;
                    }
                    $vistos[$clave] = true;
                    $nombres[] = trim($c['nombre'] . ($c['identificacion'] !== '' ? " ({$c['identificacion']})" : ''));
                }
                $clienteTxt = $nombres ? implode(', ', $nombres) : implode(', ', array_map(static fn ($i) => "#{$i}", $ids));
            }
        }

        $productoTxt = [];
        $idsProd = $filtros['id_producto'] ?? '';
        $idsProd = array_values(array_unique(array_filter(array_map('intval', is_array($idsProd) ? $idsProd : explode(',', (string) $idsProd)))));
        if ($idsProd) {
            $vistos = [];
            foreach ($cxcRepo->getProductosPorIds($idsProd, $idsEmpresa) as $id => $p) {
                $clave = $p['codigo'] !== '' ? 'c:' . $p['codigo'] : 'id:' . $id;
                if (isset($vistos[$clave])) {
                    continue;
                }
                $vistos[$clave] = true;
                $productoTxt[] = trim(($p['codigo'] !== '' ? $p['codigo'] . ' - ' : '') . $p['nombre']);
            }
        }
        if (trim((string) ($filtros['producto_texto'] ?? '')) !== '') {
            $productoTxt[] = '"' . trim((string) $filtros['producto_texto']) . '"';
        }

        // Marca y categoría: el filtro puede venir expandido (consolidado); se nombra la de
        // la empresa activa, que es la que el usuario eligió en el selector.
        $marcaTxt = $categoriaTxt = '';
        $idsMarca = array_values(array_filter(array_map('intval', (array) ($filtros['id_marca'] ?? []))));
        if ($idsMarca) {
            $m = (new \App\repositories\modulos\MarcaRepository())->getDetalleCompleto($idsMarca[0], $idEmpresa);
            $marcaTxt = $m['nombre'] ?? ('#' . $idsMarca[0]);
        }
        $idsCat = array_values(array_filter(array_map('intval', (array) ($filtros['id_categoria'] ?? []))));
        if ($idsCat) {
            $c = (new \App\repositories\modulos\CategoriaRepository())->getDetalleCompleto($idsCat[0], $idEmpresa);
            $categoriaTxt = $c['nombre'] ?? ('#' . $idsCat[0]);
        }

        $out = [
            'Alcance'           => $consolidado
                ? $this->describirAlcance($idsEmpresa, true)
                : 'Este establecimiento',
            'Tipo de documento' => $tipoDocLbl[$filtros['tipo_documento'] ?? 'FACTURA'] ?? 'Facturas de venta',
            'Período'           => $periodo,
            'Agrupación'        => self::AGRUPACION_LBL[$filtros['agrupar_por'] ?? 'NINGUNO'] ?? 'Detallado',
            'Borradores'        => match ($filtros['borradores'] ?? 'EXCLUIR') {
                'INCLUIR' => 'Incluidos (válidos + borradores)',
                'SOLO'    => 'Solo documentos en borrador',
                default   => 'Excluidos (solo documentos válidos)',
            },
            'Anuladas'          => match ($filtros['anuladas'] ?? 'EXCLUIR') {
                'INCLUIR' => 'Incluidas (válidos + anulados)',
                'SOLO'    => 'Solo documentos anulados',
                default   => 'Excluidas',
            },
            'Vendedor'          => $vendedorTxt,
            'Cajero'            => $this->describirCajero($filtros),
            'Cliente'           => $clienteTxt,
            'Producto'          => $productoTxt ? implode(', ', $productoTxt) : 'Todos',
        ];
        if ($marcaTxt !== '') {
            $out['Marca'] = $marcaTxt;
        }
        if ($categoriaTxt !== '') {
            $out['Categoría'] = $categoriaTxt;
        }
        if (($filtros['tipo_produccion'] ?? '') !== '') {
            $out['Tipo de producto'] = $filtros['tipo_produccion'] === '02' ? 'Solo servicios' : 'Solo productos (bienes)';
        }
        if (trim((string) ($filtros['variante_texto'] ?? '')) !== '') {
            $out['Variante'] = trim((string) $filtros['variante_texto']);
        }
        if (trim((string) ($filtros['buscar_info'] ?? '')) !== '') {
            $out['Info adicional'] = trim((string) $filtros['buscar_info']);
        }
        if (($filtros['estado'] ?? 'TODOS') !== 'TODOS') {
            $out['Estado'] = ucfirst(strtolower((string) $filtros['estado']));
        }
        return $out;
    }
}
