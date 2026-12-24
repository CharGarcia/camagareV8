<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogo de reportes PERSONALIZABLES (botón «Personalizar» del encabezado de filtros):
 * qué columnas se muestran en pantalla y Excel, cuáles salen en el PDF, la orientación de
 * la hoja y qué filtros del formulario se ven. Cada usuario lo ajusta para sí mismo (solo
 * puede ocultar más) y los niveles 2 y 3 también para toda la empresa; ver
 * ReportePersonalizacionService.
 *
 * `filtros` (opcional, por reporte): filtros del formulario que se pueden ocultar, en su
 * orden: clave => ['titulo', 'nombre', 'fija', 'param' => [parámetro => valor por defecto]].
 * Un filtro oculto no filtra: el servidor fuerza su `param` (aplicarFiltrosOcultos()).
 *
 * Es la única fuente de verdad de las columnas de cada vista de un reporte: de aquí
 * salen la cabecera de la pantalla, las columnas del PDF y las del Excel, lo que ofrece
 * la ventana de personalización y lo que aceptan las Rules. El módulo solo aporta cómo se
 * pinta cada celda (por clave de columna).
 *
 * Cada vista declara sus columnas en el orden en que se muestran. Atributos de columna:
 *   titulo   Texto de la cabecera en pantalla y en la ventana de personalización.
 *   corto    Cabecera en el PDF (por defecto, `titulo`).
 *   excel    Cabecera(s) en el Excel: un texto o una lista si la columna ocupa varias
 *            celdas (p. ej. Proveedor + RUC). Por defecto, `titulo`.
 *   alinear  'izq' (por defecto) | 'centro' | 'der'.
 *   ancho    Peso relativo en el PDF; el ancho real (%) se reparte entre las visibles.
 *   nombre   Nombre en la ventana de personalización (por defecto, `titulo`).
 *   fija     true = no se puede ocultar (identifica la fila).
 *   pantalla false = por defecto NO se muestra en pantalla (el administrador puede activarla).
 *   excel_def false = por defecto NO sale en el Excel. Solo cuenta si la vista declara
 *            `excel_propio`; si no, el Excel lleva las mismas columnas que la pantalla.
 *   pdf      false = por defecto NO sale en el PDF (el administrador puede activarla).
 *   no       Medios en los que la columna NO existe (['pantalla', 'excel', 'pdf']): ahí no
 *            se puede activar y la ventana muestra una raya. Para reportes cuyos medios no
 *            comparten todas las columnas (p. ej. la clave de acceso solo va en el Excel).
 *   px, sort, tip  Datos de la tabla en pantalla para los módulos que la arman en el
 *            navegador: ancho en px (null = flexible), clave de ordenamiento y tooltip.
 *
 * Atributos de vista: `titulo`, `auto` (orientación automática del PDF: 'P' o 'L'),
 * `auto_txt` (texto de la opción Automática cuando depende de los datos),
 * `medios` (opcional: lista de medios que ofrece la ventana, p. ej. ['excel'] para una vista
 * que solo existe en el Excel; sin PDF, la ventana esconde la orientación),
 * `excel_propio` (true = el Excel se elige aparte de la pantalla), `pantalla_txt` (rótulo
 * del medio pantalla en la ventana cuando el Excel no la sigue; por defecto «Pantalla y
 * Excel») y `orden` (claves que van
 * primero en un medio cuando su orden no es el del catálogo: ['pantalla' => […], 'pdf' => […]]).
 *   suma     Campo de la fila que se suma en la fila de totales (pantalla y Excel).
 *   stat     Clave de las estadísticas del reporte para el total del PDF.
 *
 * Para habilitar otro reporte: agregar su entrada al CATALOGO con la ruta MVC como
 * clave; en el controlador, resolver las columnas con
 * ReportePersonalizacionService::crear()->resolver() y pintar pantalla, PDF y Excel
 * recorriendo ese resultado; en la vista, `ColumnasReporte::boton($rutaModulo)` en el
 * card-header de la tarjeta de control y `ColumnasReporte::modal($rutaModulo)` al final.
 * Los endpoints (get/guardar/restablecer) ya viven en BaseModuloController.
 * Referencia: ReporteComprasController. Manual: docs/manual/guias/personalizar-reportes.md.
 *
 * La configuración se guarda en `reportes_personalizacion`
 * (database/2026-11-10_reportes_personalizacion.sql): sin fila, valores por defecto.
 */
final class ColumnasReporte
{
    /** Nivel mínimo para personalizar: administrador (2) y superadministrador (3). */
    public const NIVEL_MINIMO = 2;

    public const ORIENTACIONES = ['auto', 'P', 'L'];

    /** Importes comunes a todas las vistas del Reporte de Compras. */
    private const COMPRAS_MONTOS = [
        'base_0'    => ['titulo' => 'Base 0% / Exento', 'corto' => 'Base 0%', 'excel' => 'Base 0%', 'alinear' => 'der', 'ancho' => 8, 'suma' => 'base_0',    'stat' => 'total_base_0'],
        'base_iva'  => ['titulo' => 'Base IVA',                                                      'alinear' => 'der', 'ancho' => 8, 'suma' => 'base_iva',  'stat' => 'total_base_iva'],
        'valor_iva' => ['titulo' => 'Total IVA',        'corto' => 'IVA',     'excel' => 'IVA',     'alinear' => 'der', 'ancho' => 8, 'suma' => 'valor_iva', 'stat' => 'total_iva'],
        'valor_ice' => ['titulo' => 'Total ICE',        'corto' => 'ICE',     'excel' => 'ICE',     'alinear' => 'der', 'ancho' => 7, 'suma' => 'valor_ice', 'stat' => 'total_ice'],
        'total'     => ['titulo' => 'Gran Total',       'corto' => 'Total',   'excel' => 'Total',   'alinear' => 'der', 'ancho' => 9, 'suma' => 'total',     'stat' => 'gran_total'],
    ];

    /**
     * Importes de las vistas por DOCUMENTO del Reporte de Compras (detallado, proveedor,
     * fecha, mes): los de COMPRAS_MONTOS más los rubros de la cabecera. «Otros rubros»
     * (propina + otros rubros de terceros del XML) y «Valores de terceros» (planillas de
     * luz/agua, fuera del importe declarado al SRI) van antes del Gran Total, que en estas
     * vistas los suma a ambos (ReporteComprasRepository::SQL_TOTAL_DOC). La vista por
     * producto no los lleva: no pertenecen a ninguna línea.
     */
    private const COMPRAS_MONTOS_DOC = [
        'base_0'       => self::COMPRAS_MONTOS['base_0'],
        'base_iva'     => self::COMPRAS_MONTOS['base_iva'],
        'valor_iva'    => self::COMPRAS_MONTOS['valor_iva'],
        'valor_ice'    => self::COMPRAS_MONTOS['valor_ice'],
        'otros_rubros' => ['titulo' => 'Otros rubros', 'nombre' => 'Otros rubros (propina y rubros de terceros dentro del total)', 'corto' => 'Otros', 'alinear' => 'der', 'ancho' => 7, 'suma' => 'otros_rubros', 'stat' => 'total_otros_rubros'],
        'terceros'     => ['titulo' => 'Val. terceros', 'nombre' => 'Valores de terceros (planillas de luz/agua)', 'corto' => 'Terceros', 'excel' => 'Valores de terceros', 'alinear' => 'der', 'ancho' => 7, 'suma' => 'valores_terceros', 'stat' => 'total_terceros'],
        'total'        => self::COMPRAS_MONTOS['total'],
    ];

    /** Importes comunes a las vistas con montos del Reporte de Ventas. */
    private const VENTAS_MONTOS = [
        'base_0'    => ['titulo' => 'Base 0% / Exento'],
        'base_iva'  => ['titulo' => 'Base IVA'],
        'valor_iva' => ['titulo' => 'Total IVA'],
        'total'     => ['titulo' => 'Gran Total'],
    ];

    /**
     * Importes de las vistas de rentabilidad del Reporte de Ventas, en orden. El costo
     * estimado con la ficha y la venta sin costo solo existen en el Excel: en pantalla son
     * el ícono de aviso junto al costo y, en el PDF, la nota bajo los indicadores.
     */
    private const VENTAS_RENT_CANTIDAD = [
        'cantidad_vendida' => ['titulo' => 'Cantidad'],
    ];
    /** Solo en la vista por producto (en una categoría, marca o mes se mezclan unidades distintas). */
    private const VENTAS_RENT_PROMEDIOS = [
        'precio_promedio'  => ['titulo' => 'Precio prom.', 'nombre' => 'Precio promedio por unidad', 'pantalla' => false, 'pdf' => false],
        'costo_promedio'   => ['titulo' => 'Costo prom.', 'nombre' => 'Costo promedio por unidad', 'pantalla' => false, 'pdf' => false],
    ];
    private const VENTAS_RENT_IMPORTES = [
        'total_venta'     => ['titulo' => 'Venta sin IVA', 'nombre' => 'Venta sin impuestos'],
        'costo'            => ['titulo' => 'Costo', 'nombre' => 'Costo de lo vendido'],
        'utilidad'         => ['titulo' => 'Utilidad', 'nombre' => 'Utilidad bruta'],
        'margen'           => ['titulo' => 'Margen %', 'nombre' => 'Margen % (utilidad sobre la venta)'],
        'markup'           => ['titulo' => 'Markup %', 'nombre' => 'Markup % (utilidad sobre el costo)'],
        'pct_utilidad'     => ['titulo' => '% Utilidad', 'nombre' => '% de la utilidad total'],
        'costo_estimado'   => ['titulo' => 'Costo estimado (ficha)', 'nombre' => 'Parte del costo estimada con la ficha del producto', 'no' => ['pantalla', 'pdf']],
        'venta_sin_costo'  => ['titulo' => 'Venta sin costo', 'nombre' => 'Venta sin costo registrado', 'no' => ['pantalla', 'pdf']],
    ];

    private const COMPRAS_COMPROBANTES = [
        'comprobantes' => ['titulo' => 'Nro Comp.', 'excel' => 'Nro Comprobantes', 'alinear' => 'centro', 'ancho' => 9, 'suma' => 'cantidad_comprobantes'],
    ];

    /** Vistas por día y por mes del Reporte de Ingresos y Egresos (mismas columnas). */
    private const RIE_PERIODO_COLS = [
        'ingresos'          => ['titulo' => 'Ingresos', 'alinear' => 'der'],
        'ing_no_monetario'  => ['titulo' => 'No monetario', 'nombre' => 'Ingresos no monetarios (anticipo y otros)', 'excel' => 'Ing. no monetario', 'alinear' => 'der'],
        'n_ing'             => ['titulo' => 'N° Ing.', 'nombre' => 'Número de ingresos', 'alinear' => 'centro'],
        'egresos'           => ['titulo' => 'Egresos', 'alinear' => 'der'],
        'egr_no_monetario'  => ['titulo' => 'No monetario', 'nombre' => 'Egresos no monetarios (anticipo y otros)', 'excel' => 'Egr. no monetario', 'alinear' => 'der'],
        'n_egr'             => ['titulo' => 'N° Egr.', 'nombre' => 'Número de egresos', 'alinear' => 'centro'],
        'neto'              => ['titulo' => 'Neto (dinero)', 'nombre' => 'Neto de dinero (en el PDF con un solo flujo: entrada o salida de dinero)', 'alinear' => 'der'],
    ];
    private const RIE_PERIODO = [
        'FECHA' => ['periodo' => ['titulo' => 'Fecha', 'fija' => true]] + self::RIE_PERIODO_COLS,
        'MES'   => ['periodo' => ['titulo' => 'Mes', 'fija' => true]] + self::RIE_PERIODO_COLS,
    ];

    /**
     * Columnas de etiqueta de Estados Financieros (las de valores —un nivel o un mes por
     * columna— dependen de los datos y siempre se muestran). Ent. control solo existe en
     * pantalla. El Excel conserva su diseño fijo (Código + Cuenta + niveles): no se ofrece.
     */
    private const EF_COLUMNAS = [
        'codigo'      => ['titulo' => 'Código', 'nombre' => 'Código de la cuenta'],
        'ent_control' => ['titulo' => 'Ent. control', 'nombre' => 'Códigos de entidades de control (SRI, Supercias)', 'no' => ['pdf']],
        'cuenta'      => ['titulo' => 'Cuenta', 'fija' => true],
    ];

    /** @var array<string, array{titulo:string, icono:string, vistas: array<string, array{titulo:string, auto:string, columnas: array<string, array<string,mixed>>}>}> */
    /** Reporte de Inventarios, desgloses de Existencias por lote/caducidad: columnas comunes. */
    private const RI_EX_DESG_INI = [
        'codigo'   => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 8],
        'producto' => ['titulo' => 'Producto', 'ancho' => 22, 'fija' => true],
        'bodega'   => ['titulo' => 'Bodega', 'ancho' => 11],
    ];
    private const RI_EX_DESG_FIN = [
        'stock'       => ['titulo' => 'Stock', 'alinear' => 'der', 'ancho' => 8],
        'consignado'  => ['titulo' => 'Consignación', 'nombre' => 'Consignación (en poder de clientes)', 'alinear' => 'der', 'ancho' => 8],
        'stock_total' => ['titulo' => 'Stock Total', 'alinear' => 'der', 'ancho' => 8],
        'costo'       => ['titulo' => 'Costo Unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 8],
        'valor'       => ['titulo' => 'Valor total', 'alinear' => 'der', 'ancho' => 9],
    ];
    /** Agrupados de Existencias (por producto / por categoría o bodega), tras la columna del grupo. */
    private const RI_EX_AGR = [
        'productos'   => ['titulo' => 'Productos', 'alinear' => 'centro', 'ancho' => 8],
        'consignado'  => ['titulo' => 'Consignación', 'nombre' => 'Consignación (en poder de clientes)', 'alinear' => 'der', 'ancho' => 9],
        'stock'       => ['titulo' => 'Stock', 'alinear' => 'der', 'ancho' => 9],
        'stock_total' => ['titulo' => 'Stock Total', 'alinear' => 'der', 'ancho' => 9],
        'minimo'      => ['titulo' => 'Mínimo', 'nombre' => 'Stock mínimo', 'alinear' => 'der', 'ancho' => 8, 'no' => ['excel', 'pdf']],
        'costo'       => ['titulo' => 'Costo Unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 9],
        'valor'       => ['titulo' => 'Valor total', 'alinear' => 'der', 'ancho' => 10],
    ];
    /** Agrupados de Movimientos, tras la columna del grupo. */
    private const RI_MV_AGR = [
        'movimientos' => ['titulo' => 'Movimientos', 'alinear' => 'centro', 'ancho' => 10],
        'entradas'    => ['titulo' => 'Entradas', 'alinear' => 'der', 'ancho' => 11],
        'salidas'     => ['titulo' => 'Salidas', 'alinear' => 'der', 'ancho' => 11],
        'saldo_neto'  => ['titulo' => 'Saldo neto', 'alinear' => 'der', 'ancho' => 11],
        'costo_total' => ['titulo' => 'Costo total', 'alinear' => 'der', 'ancho' => 12],
    ];
    /** Valorización, tras la columna del grupo. */
    private const RI_VA = [
        'productos'      => ['titulo' => 'Productos', 'alinear' => 'centro', 'ancho' => 10],
        'stock'          => ['titulo' => 'Stock', 'alinear' => 'der', 'ancho' => 12],
        'costo_promedio' => ['titulo' => 'Costo promedio', 'alinear' => 'der', 'ancho' => 12],
        'valor'          => ['titulo' => 'Valor total', 'alinear' => 'der', 'ancho' => 13],
    ];

    public const CATALOGO = [
        // Estados Financieros (Situación Financiera y Resultados). Sin personalizar, todo como
        // siempre: pantalla con Código, Ent. control y Cuenta; PDF vertical de un periodo y
        // apaisado por periodos. Lo personalizable es quitar el Código (pantalla/PDF), las
        // entidades de control y el Cuadre con módulos (pantalla), la orientación del PDF y ocultar filtros.
        'modulos/estados-financieros' => [
            'titulo' => 'Estados Financieros',
            'icono'  => 'bi-bar-chart-line',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'nivel'        => ['titulo' => 'Nivel', 'nombre' => 'Nivel de detalle', 'param' => ['nivel' => 5]],
                'centro_costo' => ['titulo' => 'C. Costo', 'nombre' => 'Centro de costo', 'param' => ['centro_costo' => null]],
                'proyecto'     => ['titulo' => 'Proyecto', 'param' => ['proyecto' => null]],
            ],
            'vistas' => [
                'UN_PERIODO' => [
                    'titulo'       => 'Situación financiera y resultados',
                    'auto'         => 'P',
                    'pantalla_txt' => 'Pantalla',
                    // Cuadre: la agrega estados_financieros_cuadre.js al final, solo si algo no cuadra.
                    // No existe en el comparativo por periodos.
                    'columnas'     => self::EF_COLUMNAS + [
                        'cuadre' => ['titulo' => 'Cuadre', 'nombre' => 'Cuadre con módulos (botón Revisar)', 'no' => ['excel', 'pdf']],
                    ],
                ],
                'PERIODOS' => [
                    'titulo'       => 'Por periodos (comparativo mensual)',
                    'auto'         => 'L',
                    'pantalla_txt' => 'Pantalla',
                    'columnas'     => self::EF_COLUMNAS,
                ],
            ],
        ],
        // Balance de Comprobación: tres medios independientes. Las claves de las columnas son las
        // del dato de cada cuenta (BalanceComprobacionService::generar()); `suma` = su total.
        'modulos/balance-comprobacion' => [
            'titulo' => 'Balance de Comprobación',
            'icono'  => 'bi-calculator',
            'filtros' => [
                'nivel'        => ['titulo' => 'Nivel', 'nombre' => 'Nivel de detalle', 'param' => ['nivel' => 5]],
                'centro_costo' => ['titulo' => 'C. Costo', 'nombre' => 'Centro de costo', 'param' => ['id_centro_costo' => null]],
                'proyecto'     => ['titulo' => 'Proyecto', 'param' => ['id_proyecto' => null]],
            ],
            'vistas' => [
                'BALANCE' => [
                    'titulo'       => 'Balance de comprobación',
                    'auto'         => 'P',
                    'excel_propio' => true,
                    'columnas'     => [
                        'codigo'         => ['titulo' => 'Código', 'ancho' => 12],
                        'nombre'         => ['titulo' => 'Cuenta', 'ancho' => 38, 'fija' => true],
                        'debe'           => ['titulo' => 'Debe', 'alinear' => 'der', 'ancho' => 12, 'suma' => 'debe'],
                        'haber'          => ['titulo' => 'Haber', 'alinear' => 'der', 'ancho' => 12, 'suma' => 'haber'],
                        'saldo_deudor'   => ['titulo' => 'Saldo Deudor', 'alinear' => 'der', 'ancho' => 13, 'suma' => 'saldo_deudor'],
                        'saldo_acreedor' => ['titulo' => 'Saldo Acreedor', 'alinear' => 'der', 'ancho' => 13, 'suma' => 'saldo_acreedor'],
                    ],
                ],
            ],
        ],
        'modulos/reporte_compras' => [
            'titulo' => 'Reporte de Compras',
            'icono'  => 'bi-file-earmark-bar-graph',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'tipo_comprobante' => ['titulo' => 'Tipo de Documento', 'param' => ['tipo_comprobante' => '']],
                'alcance'          => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'proveedor'        => ['titulo' => 'Proveedor', 'param' => ['id_proveedor' => '']],
                'producto'         => ['titulo' => 'Producto', 'param' => ['producto_texto' => '', 'id_producto' => '']],
                'info_adicional'   => ['titulo' => 'Buscar en info adicional', 'param' => ['buscar_info' => '']],
            ],
            'vistas' => [
                'NINGUNO' => [
                    'titulo'   => 'Detallado',
                    'auto'     => 'L',
                    'columnas' => [
                        'fecha_emision'    => ['titulo' => 'F. Emisión', 'alinear' => 'centro', 'ancho' => 8],
                        'fecha_registro'   => ['titulo' => 'F. Registro', 'alinear' => 'centro', 'ancho' => 8, 'pdf' => false],
                        'numero_documento' => ['titulo' => 'Nro Documento', 'ancho' => 13, 'fija' => true],
                        'tipo'             => ['titulo' => 'Tipo', 'alinear' => 'centro', 'ancho' => 10],
                        'proveedor'        => ['titulo' => 'Proveedor', 'excel' => ['Proveedor', 'RUC/Cédula'], 'ancho' => 20],
                        'usuario'          => ['titulo' => 'Usuario', 'ancho' => 9],
                        'autorizacion'     => ['titulo' => 'Nro Autorización', 'ancho' => 14, 'pdf' => false],
                    ] + self::COMPRAS_MONTOS_DOC + [
                        'retenciones'      => ['titulo' => 'Retenciones', 'alinear' => 'der', 'ancho' => 8, 'suma' => 'retenciones'],
                    ],
                ],
                'PROVEEDOR' => [
                    'titulo'   => 'Por proveedor',
                    'auto'     => 'L',
                    'columnas' => [
                        'proveedor' => ['titulo' => 'Proveedor', 'excel' => ['RUC/Cédula', 'Proveedor'], 'ancho' => 34, 'fija' => true],
                    ] + self::COMPRAS_COMPROBANTES + self::COMPRAS_MONTOS_DOC,
                ],
                'PRODUCTO' => [
                    'titulo'   => 'Por producto',
                    'auto'     => 'L',
                    'columnas' => [
                        'producto' => ['titulo' => 'Producto', 'excel' => ['Código', 'Producto'], 'ancho' => 34, 'fija' => true],
                        'cantidad' => ['titulo' => 'Cantidad Comprada', 'corto' => 'Cant.', 'excel' => 'Cant. Comprada', 'alinear' => 'centro', 'ancho' => 8, 'suma' => 'cantidad_comprada'],
                        'tarifa'   => ['titulo' => 'Tipo IVA', 'corto' => 'T. IVA', 'alinear' => 'centro', 'ancho' => 7],
                    ] + self::COMPRAS_MONTOS,
                ],
                'FECHA' => [
                    'titulo'   => 'Por fecha',
                    'auto'     => 'L',
                    'columnas' => [
                        'fecha' => ['titulo' => 'Fecha', 'alinear' => 'centro', 'ancho' => 16, 'fija' => true],
                    ] + self::COMPRAS_COMPROBANTES + self::COMPRAS_MONTOS_DOC,
                ],
                'MES' => [
                    'titulo'   => 'Por mes',
                    'auto'     => 'L',
                    'columnas' => [
                        'mes' => ['titulo' => 'Mes', 'alinear' => 'centro', 'ancho' => 16, 'fija' => true],
                    ] + self::COMPRAS_COMPROBANTES + self::COMPRAS_MONTOS_DOC,
                ],
            ],
        ],

        // Cuentas por Cobrar y por Pagar: solo la vista Detallado (las vistas por cliente /
        // proveedor, por producto y por antigüedad tienen estructura propia). Pantalla,
        // Excel y PDF se eligen por separado: cualquier columna puede ir en cualquier medio;
        // los `false` reproducen lo que cada medio mostraba antes de existir la personalización.
        // El orden es el del Excel. `suma` marca los importes (fila de totales del PDF y
        // formato numérico del Excel). Las celdas las pinta cada módulo por clave.
        'modulos/cuentas_por_cobrar' => [
            'titulo' => 'Cuentas por Cobrar',
            'icono'  => 'bi-wallet2',
            'vistas' => [
                'DETALLE' => [
                    'titulo'       => 'Detallado',
                    'auto'         => 'P',
                    'excel_propio' => true,
                    'columnas'     => [
                        'documento'         => ['titulo' => 'Documento', 'ancho' => 17, 'px' => 170, 'sort' => 'numero_factura', 'tip' => 'Ordenar por documento', 'fija' => true],
                        'origen'            => ['titulo' => 'Origen', 'alinear' => 'centro', 'ancho' => 9, 'px' => 120, 'sort' => 'origen', 'tip' => 'Ordenar por origen'],
                        'cliente'           => ['titulo' => 'Cliente', 'ancho' => 22, 'sort' => 'cliente_nombre', 'tip' => 'Ordenar por cliente'],
                        'ruc'               => ['titulo' => 'RUC/Cédula', 'ancho' => 11, 'px' => 115, 'pantalla' => false, 'pdf' => false],
                        'vendedor'          => ['titulo' => 'Vendedor', 'ancho' => 12, 'px' => 150, 'pantalla' => false, 'pdf' => false],
                        'fecha_emision'     => ['titulo' => 'F.Emisión', 'corto' => 'F. Emisión', 'ancho' => 11, 'px' => 110, 'sort' => 'fecha_emision', 'tip' => 'Ordenar por fecha de emisión'],
                        'fecha_vencimiento' => ['titulo' => 'F.Vencimiento', 'corto' => 'F. Vencimiento', 'ancho' => 14, 'px' => 126, 'sort' => 'fecha_vencimiento', 'tip' => 'Ordenar por fecha de vencimiento'],
                        'dias'              => ['titulo' => 'Días', 'nombre' => 'Días transcurridos', 'alinear' => 'centro', 'ancho' => 6, 'px' => 70, 'pantalla' => false, 'pdf' => false, 'tip' => 'Días transcurridos desde la emisión'],
                        'total'             => ['titulo' => 'Total', 'alinear' => 'der', 'ancho' => 9, 'px' => 95, 'sort' => 'total', 'tip' => 'Ordenar por total', 'suma' => 'total'],
                        'abonos'            => ['titulo' => 'Abonos', 'alinear' => 'der', 'ancho' => 9, 'px' => 95, 'pantalla' => false, 'pdf' => false, 'tip' => 'Cobros recibidos (efectivo, banco, tarjeta…)', 'suma' => 'abonos'],
                        'nc'                => ['titulo' => 'NC', 'nombre' => 'Notas de crédito', 'excel' => 'Notas de Crédito', 'alinear' => 'der', 'ancho' => 9, 'px' => 90, 'pantalla' => false, 'pdf' => false, 'tip' => 'Notas de crédito aplicadas', 'suma' => 'nc'],
                        'retenciones'       => ['titulo' => 'Retenciones', 'alinear' => 'der', 'ancho' => 9, 'px' => 100, 'pantalla' => false, 'pdf' => false, 'suma' => 'retenciones'],
                        'cobrado'           => ['titulo' => 'Cobrado', 'nombre' => 'Cobrado (abonos + NC + retenciones)', 'alinear' => 'der', 'ancho' => 9, 'px' => 100, 'sort' => 'cobrado', 'tip' => 'Ordenar por cobrado', 'suma' => 'cobrado'],
                        'saldo'             => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 9, 'px' => 95, 'sort' => 'saldo', 'tip' => 'Ordenar por saldo', 'suma' => 'saldo'],
                        'estado'            => ['titulo' => 'Estado', 'alinear' => 'centro', 'ancho' => 11, 'px' => 125, 'sort' => 'dias_vencido', 'tip' => 'Ordenar por días vencidos', 'pdf' => false],
                    ],
                ],
            ],
            // Filtros del formulario de la tarjeta de control. `param` = lo que el filtro
            // vale cuando está oculto (parámetro => valor por defecto): el servidor lo fuerza.
            'filtros' => [
                'tipo_doc'    => ['titulo' => 'Documento', 'param' => ['tipo_doc' => 'TODOS']],
                'estado'      => ['titulo' => 'Estado', 'param' => ['estado' => 'PENDIENTES']],
                'vencimiento' => ['titulo' => 'Vencimiento según', 'param' => ['vencimiento' => 'DOCUMENTO']],
                'vendedor'    => ['titulo' => 'Vendedor', 'param' => ['id_vendedor' => '']],
                'alcance'     => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'fecha_desde' => ['titulo' => 'Fecha desde', 'param' => ['fecha_desde' => '']],
                'fecha_hasta' => ['titulo' => 'Fecha hasta', 'param' => ['fecha_hasta' => '']],
                'cliente'     => ['titulo' => 'Cliente', 'param' => ['id_cliente' => '']],
                'producto'    => ['titulo' => 'Producto', 'param' => ['producto' => '', 'id_producto' => '']],
            ],
        ],
        // Reporte de Ventas: cada medio conserva sus columnas propias y la empresa decide
        // cuáles ocultar (`no` = la columna no existe en ese medio). Las claves son las de
        // ordenamiento de la pantalla (RV_COLUMNAS / ReporteVentasRepository::ORDEN_COLUMNAS).
        // Las columnas que dependen de los datos no se personalizan: los meses de "Unidades
        // por producto y mes", las categorías, "Motivo" (notas de crédito) y "Estab." (consolidado).
        'modulos/reporte_ventas' => [
            'titulo' => 'Reporte de Ventas',
            'icono'  => 'bi-file-earmark-bar-graph',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'tipo_documento'  => ['titulo' => 'Tipo de documento', 'param' => ['tipo_documento' => 'FACTURA']],
                'marca'           => ['titulo' => 'Marca', 'param' => ['id_marca' => 0]],
                'categoria'       => ['titulo' => 'Categoría', 'param' => ['id_categoria' => 0]],
                'tipo_produccion' => ['titulo' => 'Tipo', 'nombre' => 'Tipo (productos / servicios)', 'param' => ['tipo_produccion' => '']],
                'alcance'         => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'cliente'         => ['titulo' => 'Cliente', 'param' => ['id_cliente' => '']],
                'borradores'      => ['titulo' => 'Borradores', 'param' => ['borradores' => 'EXCLUIR']],
                'anuladas'        => ['titulo' => 'Anuladas', 'param' => ['anuladas' => 'EXCLUIR']],
                'vendedor'        => ['titulo' => 'Vendedor', 'param' => ['id_vendedor' => 0]],
                'cajero'          => ['titulo' => 'Cajero', 'param' => ['id_cajero' => 0]],
                'producto'        => ['titulo' => 'Producto', 'param' => ['producto_texto' => '', 'id_producto' => '']],
                'variante'        => ['titulo' => 'Variante', 'param' => ['variante_texto' => '']],
                'info_adicional'  => ['titulo' => 'Info adicional', 'param' => ['buscar_info' => '']],
            ],
            'vistas' => [
                'NINGUNO' => [
                    'titulo' => 'Detallado', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'fecha_emision'   => ['titulo' => 'Fecha'],
                        'numero_factura'  => ['titulo' => 'Nro Documento', 'fija' => true],
                        'tipo_doc'        => ['titulo' => 'Tipo', 'nombre' => 'Tipo de documento'],
                        'cliente_nombre'  => ['titulo' => 'Cliente'],
                        'cliente_ruc'     => ['titulo' => 'RUC/Cédula', 'nombre' => 'RUC/Cédula (columna aparte)', 'no' => ['pantalla', 'pdf']],
                        'estado'          => ['titulo' => 'Estado'],
                        'vendedor_nombre' => ['titulo' => 'Vendedor'],
                        'usuario_nombre'  => ['titulo' => 'Usuario'],
                        'clave_acceso'    => ['titulo' => 'Clave de acceso', 'no' => ['pantalla', 'pdf']],
                    ] + self::VENTAS_MONTOS + [
                        'retenciones'     => ['titulo' => 'Retenciones'],
                    ],
                ],
                'CLIENTE' => [
                    'titulo' => 'Por cliente', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'cliente_ruc'       => ['titulo' => 'RUC/Cédula', 'nombre' => 'RUC/Cédula (columna aparte)', 'no' => ['pantalla', 'pdf']],
                        'cliente_nombre'    => ['titulo' => 'Cliente', 'fija' => true],
                        'cantidad_facturas' => ['titulo' => 'Nro Documentos', 'no' => ['pantalla']],
                        'saldo'             => ['titulo' => 'Saldo x Cobrar'],
                    ] + self::VENTAS_MONTOS,
                ],
                'PRODUCTO' => [
                    'titulo' => 'Por producto', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'producto_codigo'  => ['titulo' => 'Código'],
                        'producto_nombre'  => ['titulo' => 'Producto', 'fija' => true],
                        'unidad_medida'    => ['titulo' => 'Unidad de Medida'],
                        'total_venta'      => ['titulo' => 'Total Venta'],
                        'cantidad_vendida' => ['titulo' => 'Cantidad'],
                        'pct_venta'        => ['titulo' => '% Venta'],
                        'pct_unidades'     => ['titulo' => '% Unidades'],
                    ],
                ],
                'VARIANTE' => [
                    'titulo' => 'Por variante', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'producto_nombre'  => ['titulo' => 'Producto'],
                        'variante_nombre'  => ['titulo' => 'Variante', 'fija' => true],
                        'variante_valor'   => ['titulo' => 'Valor', 'nombre' => 'Valor de la variante (columna aparte)', 'no' => ['pantalla', 'pdf']],
                        'cantidad_vendida' => ['titulo' => 'Cantidad Vendida'],
                        'tarifa_iva'       => ['titulo' => 'Tipo IVA'],
                    ] + self::VENTAS_MONTOS,
                ],
                'FECHA' => [
                    'titulo' => 'Por fecha', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'fecha'             => ['titulo' => 'Fecha', 'fija' => true],
                        'cantidad_facturas' => ['titulo' => 'Nro Facturas'],
                    ] + self::VENTAS_MONTOS,
                ],
                'CAJERO' => [
                    'titulo' => 'Por cajero', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'cajero_nombre'     => ['titulo' => 'Cajero', 'fija' => true],
                        'cantidad_facturas' => ['titulo' => 'Nro Documentos'],
                    ] + self::VENTAS_MONTOS,
                ],
                'MES' => [
                    'titulo' => 'Por mes', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'               => ['titulo' => 'Mes', 'fija' => true],
                        'cantidad_facturas' => ['titulo' => 'Nro Facturas'],
                    ] + self::VENTAS_MONTOS,
                ],
                'PRODUCTO_MES' => [
                    'titulo' => 'Unidades por producto y mes', 'auto' => 'P', 'auto_txt' => 'según los meses', 'excel_propio' => true,
                    'columnas' => [
                        'producto_codigo' => ['titulo' => 'Código'],
                        'producto_nombre' => ['titulo' => 'Descripción', 'fija' => true],
                        'total_unidades'  => ['titulo' => 'Total'],
                    ],
                ],
                'PRODUCTO_PRECIO' => [
                    'titulo' => 'Unidades y precio promedio por producto', 'auto' => 'P', 'auto_txt' => 'según los meses o años', 'excel_propio' => true,
                    'columnas' => [
                        'producto_codigo' => ['titulo' => 'Código'],
                        'producto_nombre' => ['titulo' => 'Descripción', 'fija' => true],
                        'total_unidades'  => ['titulo' => 'Total', 'nombre' => 'Total (unidades y precio promedio)'],
                    ],
                ],
                'CLIENTE_CATEGORIA' => [
                    'titulo' => 'Unidades por cliente y categoría', 'auto' => 'P', 'auto_txt' => 'según las categorías', 'excel_propio' => true,
                    'columnas' => [
                        'cliente_ruc'    => ['titulo' => 'RUC/Cédula', 'nombre' => 'RUC/Cédula (columna aparte)', 'no' => ['pantalla', 'pdf']],
                        'cliente_nombre' => ['titulo' => 'Cliente', 'fija' => true],
                        'total_unidades' => ['titulo' => 'Total Unidades'],
                        'total_venta'    => ['titulo' => 'Total Venta sin IVA'],
                    ],
                ],
                // Rentabilidad (venta sin impuestos − costo de lo vendido). Ver
                // ReporteVentasRepository::getRentabilidad(). Categoría/marca en la vista por
                // producto, y precio/costo promedio, apagados por defecto en pantalla y PDF.
                'RENT_PRODUCTO' => [
                    'titulo' => 'Rentabilidad por producto', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'producto_codigo'  => ['titulo' => 'Código'],
                        'producto_nombre'  => ['titulo' => 'Producto', 'fija' => true],
                        'categoria_nombre' => ['titulo' => 'Categoría', 'pantalla' => false, 'pdf' => false],
                        'marca_nombre'     => ['titulo' => 'Marca', 'pantalla' => false, 'pdf' => false],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_PROMEDIOS + self::VENTAS_RENT_IMPORTES,
                ],
                'RENT_CATEGORIA' => [
                    'titulo' => 'Rentabilidad por categoría', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'categoria_nombre' => ['titulo' => 'Categoría', 'fija' => true],
                        'productos'        => ['titulo' => 'Productos', 'nombre' => 'Productos distintos vendidos'],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_IMPORTES,
                ],
                'RENT_MARCA' => [
                    'titulo' => 'Rentabilidad por marca', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'marca_nombre' => ['titulo' => 'Marca', 'fija' => true],
                        'productos'    => ['titulo' => 'Productos', 'nombre' => 'Productos distintos vendidos'],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_IMPORTES,
                ],
                'RENT_MES' => [
                    'titulo' => 'Rentabilidad por mes', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'       => ['titulo' => 'Mes', 'fija' => true],
                        'productos' => ['titulo' => 'Productos', 'nombre' => 'Productos distintos vendidos'],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_IMPORTES,
                ],
                'RENT_CLIENTE' => [
                    'titulo' => 'Rentabilidad por cliente', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'cliente_ruc'    => ['titulo' => 'RUC/Cédula', 'nombre' => 'RUC/Cédula (columna aparte)', 'no' => ['pantalla', 'pdf']],
                        'cliente_nombre' => ['titulo' => 'Cliente', 'fija' => true],
                        'productos'      => ['titulo' => 'Productos', 'nombre' => 'Productos distintos comprados', 'pantalla' => false, 'pdf' => false],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_IMPORTES,
                ],
                'RENT_VENDEDOR' => [
                    'titulo' => 'Rentabilidad por vendedor', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'vendedor_nombre' => ['titulo' => 'Vendedor', 'fija' => true],
                        'clientes'        => ['titulo' => 'Clientes', 'nombre' => 'Clientes distintos atendidos'],
                        'productos'       => ['titulo' => 'Productos', 'nombre' => 'Productos distintos vendidos'],
                    ] + self::VENTAS_RENT_CANTIDAD + self::VENTAS_RENT_IMPORTES,
                ],
            ],
        ],
        // Reporte de Cartera: el estado de cuenta de cada cliente/proveedor. Una sola vista;
        // pantalla, Excel y PDF llevan las mismas siete columnas y la empresa decide cuáles
        // ocultar en cada medio. `suma` es la clave del total en el ledger (fila TOTALES).
        'modulos/reporte_cartera' => [
            'titulo' => 'Reporte de Cartera',
            'icono'  => 'bi-wallet2',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            // «Cliente(s) / Proveedor(es)» (data-filtro="entidad" en la vista) no se ofrece: es
            // de quién es el estado de cuenta, y oculto con Documento visible dejaría buscar un
            // documento en toda la empresa. El período (Año/Mes/fechas) tampoco: lo calcula el JS.
            'filtros' => [
                'vencimiento' => ['titulo' => 'Vencimiento según', 'nombre' => 'Vencimiento según (Comportamiento de pago)', 'param' => ['vencimiento' => 'DOCUMENTO']],
                'vendedor'    => ['titulo' => 'Vendedor', 'nombre' => 'Vendedor (solo clientes)', 'param' => ['id_vendedor' => null]],
                'documento'   => ['titulo' => 'Documento', 'param' => ['documento' => '']],
            ],
            'vistas' => [
                'ESTADO' => [
                    'titulo' => 'Estado de cuenta', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'fecha'     => ['titulo' => 'Fecha', 'alinear' => 'centro', 'ancho' => 10],
                        'tipo'      => ['titulo' => 'Tipo', 'alinear' => 'centro', 'ancho' => 9],
                        'documento' => ['titulo' => 'Documento', 'ancho' => 17, 'fija' => true],
                        'detalle'   => ['titulo' => 'Detalle', 'ancho' => 28],
                        'deuda'     => ['titulo' => 'Deuda Generada', 'alinear' => 'der', 'ancho' => 12, 'suma' => 'total_cargos'],
                        'abono'     => ['titulo' => 'Abono', 'alinear' => 'der', 'ancho' => 12, 'suma' => 'total_abonos'],
                        'saldo'     => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 12, 'suma' => 'saldo_final'],
                    ],
                ],
                // Pestaña «Comportamiento de pago»: un documento por fila con su fecha de
                // cancelación, días en pagar y días de atraso (PuntualidadPagoService).
                // `suma` es la clave del total en el resumen del cliente.
                'PUNTUALIDAD' => [
                    'titulo' => 'Comportamiento de pago', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'documento'     => ['titulo' => 'Documento', 'ancho' => 14, 'fija' => true],
                        'tipo'          => ['titulo' => 'Tipo', 'alinear' => 'centro', 'ancho' => 8],
                        'emision'       => ['titulo' => 'Emisión', 'alinear' => 'centro', 'ancho' => 8],
                        'dias_documento' => ['titulo' => 'Días crédito factura', 'corto' => 'Créd. doc.', 'alinear' => 'centro', 'ancho' => 6],
                        'plazo_cliente' => ['titulo' => 'Plazo cliente', 'corto' => 'Plazo cli.', 'alinear' => 'centro', 'ancho' => 6],
                        'vence'         => ['titulo' => 'Vence', 'alinear' => 'centro', 'ancho' => 8],
                        'valor'         => ['titulo' => 'Valor', 'alinear' => 'der', 'ancho' => 8, 'suma' => 'total_valor'],
                        // Una columna aquí; el controlador la abre en una por tramo de días
                        // (0–30, 31–60…, según el selector «Tramos»), cada una con su total.
                        'tramos'        => ['titulo' => 'Cobrado por tramo', 'nombre' => 'Cobrado por tramo de días (una columna por tramo)', 'alinear' => 'der', 'ancho' => 7, 'suma' => 'total_abonado'],
                        'saldo'         => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 8, 'suma' => 'total_saldo'],
                        'cancelacion'   => ['titulo' => 'Fecha de cancelación', 'corto' => 'Cancelada', 'excel' => 'Cancelada', 'alinear' => 'centro', 'ancho' => 8],
                        'dias_pago'     => ['titulo' => 'Días en pagar', 'corto' => 'Días pago', 'alinear' => 'centro', 'ancho' => 6],
                        'dias_promedio' => ['titulo' => 'Días prom. por monto', 'corto' => 'Prom. monto', 'alinear' => 'centro', 'ancho' => 6, 'pdf' => false],
                        'dias_atraso'   => ['titulo' => 'Días de atraso', 'corto' => 'Atraso', 'alinear' => 'centro', 'ancho' => 6],
                        'estado'        => ['titulo' => 'Estado', 'alinear' => 'centro', 'ancho' => 10],
                    ],
                ],
            ],
        ],
        // Reporte Consolidado: la personalización rige la pantalla y el PDF (resumen por
        // documento). El Excel es otro informe (una hoja por tipo de documento, línea por
        // línea) y no se personaliza: por eso la ventana rotula el medio solo «Pantalla».
        // «Estab.» (consolidado por RUC) depende de los datos y no va al catálogo.
        'modulos/reporte_consolidado' => [
            'titulo' => 'Reporte Consolidado de Transacciones',
            'icono'  => 'bi-collection',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'alcance'  => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'buscar'   => ['titulo' => 'Buscar (tercero / número)', 'param' => ['buscar' => '']],
                'anulados' => ['titulo' => 'Anulados', 'nombre' => 'Incluir anulados', 'param' => ['incluir_anulados' => false]],
            ],
            'vistas' => [
                'RESUMEN' => [
                    'titulo'       => 'Resumen por documento',
                    'auto'         => 'L',
                    'pantalla_txt' => 'Pantalla',
                    'columnas'     => [
                        'tipo'           => ['titulo' => 'Tipo', 'ancho' => 14],
                        'fecha'          => ['titulo' => 'Fecha', 'alinear' => 'centro', 'ancho' => 8],
                        'numero'         => ['titulo' => 'Número', 'ancho' => 13, 'fija' => true],
                        'tercero'        => ['titulo' => 'Tercero', 'nombre' => 'Tercero (cliente / proveedor)', 'ancho' => 22],
                        'identificacion' => ['titulo' => 'Identificación', 'nombre' => 'Identificación del tercero (en pantalla, como columna aparte)', 'ancho' => 10, 'pantalla' => false],
                        'subtotal'       => ['titulo' => 'Subtotal', 'alinear' => 'der', 'ancho' => 8],
                        'iva'            => ['titulo' => 'IVA', 'alinear' => 'der', 'ancho' => 7],
                        'total'          => ['titulo' => 'Total', 'alinear' => 'der', 'ancho' => 9],
                        'estado'         => ['titulo' => 'Estado', 'alinear' => 'centro', 'ancho' => 9],
                    ],
                ],
            ],
        ],
        'modulos/cuentas_por_pagar' => [
            'titulo' => 'Cuentas por Pagar',
            'icono'  => 'bi-credit-card',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'estado'      => ['titulo' => 'Estado', 'param' => ['estado' => 'PENDIENTES']],
                'tipo_fuente' => ['titulo' => 'Tipo', 'nombre' => 'Tipo de documento', 'param' => ['tipo_fuente' => '']],
                'vencimiento' => ['titulo' => 'Vencimiento según', 'param' => ['vencimiento' => 'DOCUMENTO']],
                'alcance'     => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'fecha_desde' => ['titulo' => 'Fecha desde', 'param' => ['fecha_desde' => '']],
                'fecha_hasta' => ['titulo' => 'Fecha hasta', 'param' => ['fecha_hasta' => '']],
                'proveedor'   => ['titulo' => 'Proveedor', 'param' => ['id_proveedor' => '']],
            ],
            'vistas' => [
                'DETALLE' => [
                    'titulo'       => 'Detallado',
                    'auto'         => 'P',
                    'excel_propio' => true,
                    // En pantalla y en el PDF el documento va primero; en el Excel, el tipo.
                    'orden'        => ['pantalla' => ['documento'], 'pdf' => ['documento']],
                    'columnas'     => [
                        'origen'            => ['titulo' => 'Origen', 'nombre' => 'Origen / Tipo', 'excel' => 'Tipo', 'alinear' => 'centro', 'ancho' => 9, 'px' => 120, 'sort' => 'tipo_fuente', 'tip' => 'Ordenar por origen', 'pdf' => false],
                        'documento'         => ['titulo' => 'Documento', 'ancho' => 17, 'px' => 195, 'sort' => 'numero_documento', 'tip' => 'Ordenar por documento', 'fija' => true],
                        'proveedor'         => ['titulo' => 'Proveedor', 'ancho' => 25, 'sort' => 'proveedor_nombre', 'tip' => 'Ordenar por proveedor'],
                        'ruc'               => ['titulo' => 'RUC', 'ancho' => 11, 'px' => 115, 'pantalla' => false, 'pdf' => false],
                        'fecha_emision'     => ['titulo' => 'F.Emisión', 'corto' => 'F. Emisión', 'alinear' => 'centro', 'ancho' => 12, 'px' => 110, 'sort' => 'fecha_emision', 'tip' => 'Ordenar por fecha de emisión'],
                        'fecha_vencimiento' => ['titulo' => 'F.Vencimiento', 'corto' => 'F. Vencimiento', 'alinear' => 'centro', 'ancho' => 16, 'px' => 134, 'sort' => 'fecha_vencimiento', 'tip' => 'Ordenar por fecha de vencimiento'],
                        'dias'              => ['titulo' => 'Días', 'nombre' => 'Días vencidos', 'excel' => 'Días Vencidos', 'alinear' => 'centro', 'ancho' => 6, 'px' => 70, 'pantalla' => false, 'pdf' => false, 'tip' => 'Días vencidos'],
                        'total'             => ['titulo' => 'Total', 'alinear' => 'der', 'ancho' => 10, 'px' => 98, 'sort' => 'total', 'tip' => 'Ordenar por total', 'suma' => 'total'],
                        'abonos'            => ['titulo' => 'Pagado', 'nombre' => 'Pagado (abonos)', 'corto' => 'Abonos', 'excel' => 'Abonos', 'alinear' => 'der', 'ancho' => 10, 'px' => 96, 'sort' => 'total_pagado', 'tip' => 'Ordenar por pagado', 'pdf' => false, 'suma' => 'abonos'],
                        'nc'                => ['titulo' => 'NC', 'nombre' => 'Notas de crédito', 'excel' => 'Notas de Crédito', 'alinear' => 'der', 'ancho' => 9, 'px' => 90, 'pantalla' => false, 'pdf' => false, 'tip' => 'Notas de crédito del proveedor', 'suma' => 'nc'],
                        'nd'                => ['titulo' => 'ND', 'nombre' => 'Notas de débito', 'excel' => 'Notas de Débito', 'alinear' => 'der', 'ancho' => 9, 'px' => 90, 'pantalla' => false, 'pdf' => false, 'tip' => 'Notas de débito del proveedor (suman al documento)', 'suma' => 'nd'],
                        'retenciones'       => ['titulo' => 'Retenciones', 'alinear' => 'der', 'ancho' => 9, 'px' => 100, 'pantalla' => false, 'pdf' => false, 'tip' => 'Retenciones practicadas al proveedor', 'suma' => 'retenciones'],
                        'nc_ret'            => ['titulo' => 'NC/Ret.', 'nombre' => 'NC + retenciones − ND', 'alinear' => 'der', 'ancho' => 9, 'px' => 96, 'sort' => 'nc_ret', 'tip' => 'Ordenar por Notas de Crédito / Retenciones', 'excel_def' => false, 'pdf' => false, 'suma' => 'nc_ret'],
                        'descontado'        => ['titulo' => 'Pag./Ret/NC', 'nombre' => 'Pagado + retenciones + NC', 'corto' => 'Pagado/Ret/NC', 'excel' => 'Pagado', 'alinear' => 'der', 'ancho' => 10, 'px' => 110, 'pantalla' => false, 'tip' => 'Abonos + notas de crédito + retenciones − notas de débito', 'suma' => 'descontado'],
                        'saldo'             => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 10, 'px' => 102, 'sort' => 'saldo', 'tip' => 'Ordenar por saldo', 'suma' => 'saldo'],
                        'estado'            => ['titulo' => 'Estado', 'alinear' => 'centro', 'ancho' => 12, 'px' => 128, 'sort' => 'dias_vencido', 'tip' => 'Ordenar por días vencidos', 'pdf' => false],
                    ],
                ],
            ],
        ],
        // Recorrido de usuarios de la app móvil: lista de paradas en orden de hora. Los
        // defaults reproducen el PDF y el Excel de siempre (8 columnas, PDF apaisado); en
        // pantalla las coordenadas van apagadas (se ven en el mapa). El número de parada
        // solo existe en pantalla: es el mismo número del marcador del mapa.
        'modulos/recorrido-usuarios' => [
            'titulo' => 'Recorrido de usuarios',
            'icono'  => 'bi-geo-alt',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'tipo' => ['titulo' => 'Tipo', 'nombre' => 'Tipo de acción', 'param' => ['tipo' => '']],
            ],
            'vistas' => [
                'PARADAS' => [
                    'titulo'   => 'Paradas',
                    'auto'     => 'L',
                    // El Excel se elige aparte: por defecto lleva las 8 columnas de siempre
                    // (con coordenadas), aunque en pantalla las coordenadas vayan apagadas.
                    'excel_propio' => true,
                    'columnas' => [
                        'num'         => ['titulo' => '#', 'nombre' => 'N.º de parada (mapa)', 'alinear' => 'centro', 'px' => 44, 'fija' => true, 'no' => ['excel', 'pdf']],
                        'fecha'       => ['titulo' => 'Fecha y hora', 'alinear' => 'centro', 'ancho' => 11, 'px' => 140, 'fija' => true],
                        'accion'      => ['titulo' => 'Acción', 'ancho' => 8, 'px' => 120],
                        'documento'   => ['titulo' => 'Documento', 'ancho' => 21, 'px' => 210],
                        'tercero'     => ['titulo' => 'Cliente / proveedor', 'ancho' => 22],
                        'coordenadas' => ['titulo' => 'Coordenadas', 'ancho' => 13, 'px' => 170, 'pantalla' => false],
                        'precision'   => ['titulo' => 'Precisión (m)', 'corto' => 'Precisión (m)', 'alinear' => 'der', 'ancho' => 6, 'px' => 95, 'tip' => 'Margen de error del GPS del celular'],
                        'distancia'   => ['titulo' => 'Dist. cliente (m)', 'alinear' => 'der', 'ancho' => 7, 'px' => 110, 'tip' => 'Distancia a la ubicación registrada en la ficha del cliente o proveedor'],
                        'alertas'     => ['titulo' => 'Alertas', 'ancho' => 12, 'px' => 220],
                    ],
                ],
            ],
        ],
        // Flujo de Caja: una fila por período (día/semana/mes). Los defaults reproducen lo de
        // siempre: pantalla y PDF con Período, Tipo, Entradas, Salidas y Saldo; el Excel además
        // con Neto. Quien quiera el flujo SIN el saldo acumulado (historial del saldo) apaga
        // «Saldo»; sin esa columna en pantalla, el gráfico pasa a barras de entradas y salidas.
        'modulos/flujo-caja' => [
            'titulo' => 'Flujo de Caja',
            'icono'  => 'bi-graph-up-arrow',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'movimiento' => ['titulo' => 'Movimiento', 'nombre' => 'Movimiento (real / proyectado)', 'param' => ['movimiento' => 'todo']],
            ],
            'vistas' => [
                'PERIODOS' => [
                    'titulo'       => 'Flujo por período',
                    'auto'         => 'P',
                    'excel_propio' => true,
                    'columnas'     => [
                        'periodo'  => ['titulo' => 'Período', 'ancho' => 22, 'fija' => true],
                        'tipo'     => ['titulo' => 'Tipo', 'nombre' => 'Tipo (Real / Proyectado)', 'alinear' => 'centro', 'ancho' => 14],
                        'entradas' => ['titulo' => 'Entradas', 'alinear' => 'der', 'ancho' => 16],
                        'salidas'  => ['titulo' => 'Salidas', 'alinear' => 'der', 'ancho' => 16],
                        'neto'     => ['titulo' => 'Neto', 'nombre' => 'Neto del período (entradas − salidas)', 'alinear' => 'der', 'ancho' => 16, 'pantalla' => false, 'pdf' => false],
                        'saldo'    => ['titulo' => 'Saldo', 'nombre' => 'Saldo acumulado (historial del saldo)', 'alinear' => 'der', 'ancho' => 16],
                    ],
                ],
            ],
        ],
        // Pronósticos: tablas de la pestaña Ventas (pronóstico y su precisión con meses ya
        // cerrados) y mapa de temporadas. Las columnas de cada año dependen de los datos: no
        // están aquí y siempre se muestran. «Ganancia» solo la ve quien puede ver el costo.
        'modulos/pronosticos' => [
            'titulo' => 'Pronósticos',
            'icono'  => 'bi-graph-up',
            'filtros' => [
                'documento' => ['titulo' => 'Documentos', 'param' => ['tipo_documento' => 'TODOS']],
                'alcance'   => ['titulo' => 'Establecimientos', 'nombre' => 'Establecimientos (solo en la matriz)', 'param' => ['alcance' => '']],
                'vendedor'  => ['titulo' => 'Vendedor', 'param' => ['id_vendedor' => 0]],
                'categoria' => ['titulo' => 'Categoría', 'param' => ['id_categoria' => 0]],
            ],
            'vistas' => [
                'PRONOSTICO' => [
                    'titulo' => 'Ventas: pronóstico', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'        => ['titulo' => 'Mes', 'ancho' => 16, 'fija' => true],
                        'tipo'       => ['titulo' => 'Tipo', 'nombre' => 'Tipo (en curso / pronóstico)', 'alinear' => 'centro', 'ancho' => 11],
                        'vendido'    => ['titulo' => 'Vendido', 'nombre' => 'Vendido hasta hoy', 'alinear' => 'der', 'ancho' => 13],
                        'pronostico' => ['titulo' => 'Pronóstico', 'alinear' => 'der', 'ancho' => 14, 'fija' => true],
                        'minimo'     => ['titulo' => 'Mínimo', 'alinear' => 'der', 'ancho' => 13, 'tip' => 'Parte baja del rango probable (8 de cada 10 casos caen dentro)'],
                        'maximo'     => ['titulo' => 'Máximo', 'alinear' => 'der', 'ancho' => 13, 'tip' => 'Parte alta del rango probable (8 de cada 10 casos caen dentro)'],
                        'anterior'   => ['titulo' => 'Mismo mes año anterior', 'corto' => 'Año anterior', 'alinear' => 'der', 'ancho' => 14],
                        'variacion'  => ['titulo' => 'Variación', 'nombre' => 'Variación contra el año anterior (%)', 'alinear' => 'der', 'ancho' => 10],
                        'ganancia'   => ['titulo' => 'Ganancia estimada', 'corto' => 'Ganancia', 'nombre' => 'Ganancia estimada (solo si el usuario puede verla)', 'alinear' => 'der', 'ancho' => 13],
                    ],
                ],
                'PRECISION' => [
                    'titulo' => 'Ventas: precisión con meses pasados', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'        => ['titulo' => 'Mes', 'ancho' => 20, 'fija' => true],
                        'real'       => ['titulo' => 'Venta real', 'alinear' => 'der', 'ancho' => 18, 'fija' => true],
                        'pronostico' => ['titulo' => 'Habría pronosticado', 'alinear' => 'der', 'ancho' => 20, 'fija' => true],
                        'diferencia' => ['titulo' => 'Diferencia', 'alinear' => 'der', 'ancho' => 16],
                        'desvio'     => ['titulo' => 'Desvío', 'nombre' => 'Desvío (%)', 'alinear' => 'der', 'ancho' => 12],
                    ],
                ],
                'TEMPORADAS' => [
                    'titulo' => 'Temporadas', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'mes'      => ['titulo' => 'Mes', 'ancho' => 13, 'fija' => true],
                        'promedio' => ['titulo' => 'Venta promedio', 'corto' => 'Promedio', 'alinear' => 'der', 'ancho' => 13],
                        'indice'   => ['titulo' => 'Contra un mes normal', 'nombre' => 'Contra un mes normal (%)', 'alinear' => 'der', 'ancho' => 12, 'tip' => 'Cuánto más o menos se vende en ese mes, ya descontado el crecimiento del negocio'],
                        'repite'   => ['titulo' => 'Se repite', 'nombre' => 'Se repite (años en que ocurrió)', 'alinear' => 'centro', 'ancho' => 10],
                        'lectura'  => ['titulo' => 'Lectura', 'nombre' => 'Lectura (fuerte / débil / normal)', 'ancho' => 13],
                    ],
                ],
                'PRODUCTOS' => [
                    'titulo' => 'Productos que suben y que caen', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'       => ['titulo' => 'Código', 'ancho' => 11],
                        'producto'     => ['titulo' => 'Producto', 'ancho' => 30, 'fija' => true],
                        'lectura'      => ['titulo' => 'Lectura', 'nombre' => 'Lectura (sube / cae / dejó de venderse…)', 'ancho' => 13],
                        'antes'        => ['titulo' => 'Antes, al mes', 'alinear' => 'der', 'ancho' => 11, 'tip' => 'Venta promedio por mes en el período con que se compara'],
                        'ahora'        => ['titulo' => 'Ahora, al mes', 'alinear' => 'der', 'ancho' => 11, 'tip' => 'Venta promedio por mes en los últimos meses cerrados'],
                        'cambio'       => ['titulo' => 'Cambio al mes', 'alinear' => 'der', 'ancho' => 11, 'fija' => true, 'tip' => 'Dinero que se vende de más o de menos cada mes'],
                        'variacion'    => ['titulo' => 'Cambio', 'nombre' => 'Cambio (%)', 'alinear' => 'der', 'ancho' => 9],
                        'var_unidades' => ['titulo' => 'Unidades', 'nombre' => 'Cambio en unidades (%)', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Cambio en cantidad vendida. Si el dinero cae y las unidades no, bajó el precio o subieron los descuentos'],
                        'tendencia'    => ['titulo' => 'Últimos 12 meses', 'no' => ['excel', 'pdf']],
                    ],
                ],
                'CLIENTES' => [
                    'titulo' => 'Clientes que dejan de comprar', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'cliente'        => ['titulo' => 'Cliente', 'ancho' => 30, 'fija' => true],
                        'identificacion' => ['titulo' => 'Identificación', 'nombre' => 'Identificación (cédula / RUC)', 'ancho' => 13],
                        'telefono'       => ['titulo' => 'Teléfono', 'ancho' => 12, 'pantalla' => false, 'excel_def' => false, 'pdf' => false],
                        'lectura'        => ['titulo' => 'Lectura', 'nombre' => 'Lectura (dejando / dejó / al día / ocasional)', 'ancho' => 15],
                        'cada'           => ['titulo' => 'Compra cada (días)', 'alinear' => 'der', 'ancho' => 10, 'tip' => 'Días que suelen pasar entre una compra y la siguiente'],
                        'sin_comprar'    => ['titulo' => 'Días sin comprar', 'alinear' => 'der', 'ancho' => 10, 'fija' => true],
                        'ultima'         => ['titulo' => 'Última compra', 'alinear' => 'centro', 'ancho' => 11],
                        'compras'        => ['titulo' => 'Compras', 'nombre' => 'Compras (días con compra en 24 meses)', 'alinear' => 'der', 'ancho' => 8, 'tip' => 'Días en que compró en los últimos 24 meses'],
                        'mensual'        => ['titulo' => 'Compraba al mes', 'alinear' => 'der', 'ancho' => 12, 'fija' => true, 'tip' => 'Promedio por mes de su último año de compras, sin IVA'],
                    ],
                ],
                'PRECIOS' => [
                    'titulo' => 'Qué pasó al cambiar precios', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'       => ['titulo' => 'Código', 'ancho' => 10],
                        'producto'     => ['titulo' => 'Producto', 'ancho' => 24, 'fija' => true],
                        'lectura'      => ['titulo' => 'Lectura', 'ancho' => 15],
                        'desde'        => ['titulo' => 'Desde', 'nombre' => 'Desde (mes del cambio)', 'alinear' => 'centro', 'ancho' => 7, 'tip' => 'Mes en que cambió el precio'],
                        'precio_antes' => ['titulo' => 'Precio antes', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Precio promedio cobrado, sin IVA y con descuentos, hasta 6 meses antes del cambio'],
                        'precio'       => ['titulo' => 'Precio ahora', 'alinear' => 'der', 'ancho' => 9, 'fija' => true, 'tip' => 'Precio promedio cobrado, sin IVA y con descuentos'],
                        'var_precio'   => ['titulo' => 'Cambio precio', 'nombre' => 'Cambio de precio (%)', 'alinear' => 'der', 'ancho' => 8],
                        'uds_antes'    => ['titulo' => 'Unidades antes, al mes', 'alinear' => 'der', 'ancho' => 9, 'pantalla' => false, 'pdf' => false],
                        'uds'          => ['titulo' => 'Unidades ahora, al mes', 'alinear' => 'der', 'ancho' => 9, 'pantalla' => false, 'pdf' => false],
                        'efecto'       => ['titulo' => 'Efecto en unidades', 'nombre' => 'Efecto en unidades (%)', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Cuánto cambiaron las unidades, descontando cómo se movió el resto del negocio en esos meses'],
                        'impacto'      => ['titulo' => 'Efecto en venta, al mes', 'alinear' => 'der', 'ancho' => 10, 'tip' => 'Lo que vende de más o de menos al mes frente a lo esperado con el precio anterior'],
                        'venta'        => ['titulo' => 'Venta al mes', 'nombre' => 'Venta al mes (últimos 6 meses)', 'alinear' => 'der', 'ancho' => 10, 'pantalla' => false, 'pdf' => false],
                        'ganancia'     => ['titulo' => 'Efecto en ganancia, al mes', 'nombre' => 'Efecto en ganancia, al mes (requiere permiso y costo)', 'alinear' => 'der', 'ancho' => 10, 'tip' => 'Lo mismo, pero en ganancia y al costo de hoy. Solo productos con costo'],
                        'margen'       => ['titulo' => 'Margen', 'nombre' => 'Margen % (requiere permiso y costo)', 'alinear' => 'der', 'ancho' => 7, 'tip' => 'Parte del precio que queda después del costo'],
                        'equilibrio'   => ['titulo' => 'Unidades para ganar igual', 'nombre' => 'Unidades para ganar igual (%) (requiere permiso y costo)', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Si cambia el precio en el % simulado, cuánto pueden variar las unidades para ganar lo mismo'],
                    ],
                ],
                'COMPRAS' => [
                    'titulo' => 'Compras: pronóstico', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'        => ['titulo' => 'Mes', 'ancho' => 16, 'fija' => true],
                        'tipo'       => ['titulo' => 'Tipo', 'nombre' => 'Tipo (en curso / pronóstico)', 'alinear' => 'centro', 'ancho' => 11],
                        'vendido'    => ['titulo' => 'Comprado', 'nombre' => 'Comprado hasta hoy', 'alinear' => 'der', 'ancho' => 13],
                        'pronostico' => ['titulo' => 'Pronóstico', 'alinear' => 'der', 'ancho' => 14, 'fija' => true],
                        'minimo'     => ['titulo' => 'Mínimo', 'alinear' => 'der', 'ancho' => 13, 'tip' => 'Parte baja del rango probable (8 de cada 10 casos caen dentro)'],
                        'maximo'     => ['titulo' => 'Máximo', 'alinear' => 'der', 'ancho' => 13, 'tip' => 'Parte alta del rango probable (8 de cada 10 casos caen dentro)'],
                        'anterior'   => ['titulo' => 'Mismo mes año anterior', 'corto' => 'Año anterior', 'alinear' => 'der', 'ancho' => 14],
                        'variacion'  => ['titulo' => 'Variación', 'nombre' => 'Variación contra el año anterior (%)', 'alinear' => 'der', 'ancho' => 10],
                    ],
                ],
                'COMPRAS_PRECISION' => [
                    'titulo' => 'Compras: precisión con meses pasados', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'        => ['titulo' => 'Mes', 'ancho' => 20, 'fija' => true],
                        'real'       => ['titulo' => 'Compra real', 'alinear' => 'der', 'ancho' => 18, 'fija' => true],
                        'pronostico' => ['titulo' => 'Habría pronosticado', 'alinear' => 'der', 'ancho' => 20, 'fija' => true],
                        'diferencia' => ['titulo' => 'Diferencia', 'alinear' => 'der', 'ancho' => 16],
                        'desvio'     => ['titulo' => 'Desvío', 'nombre' => 'Desvío (%)', 'alinear' => 'der', 'ancho' => 12],
                    ],
                ],
                'COSTOS' => [
                    'titulo' => 'Precios de compra', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'         => ['titulo' => 'Código', 'nombre' => 'Código del proveedor', 'ancho' => 9, 'pantalla' => false, 'pdf' => false],
                        'producto'       => ['titulo' => 'Producto', 'nombre' => 'Producto (como viene en la factura)', 'ancho' => 25, 'fija' => true],
                        'identificacion' => ['titulo' => 'RUC', 'nombre' => 'RUC del proveedor', 'ancho' => 12, 'pantalla' => false, 'pdf' => false],
                        'proveedor'      => ['titulo' => 'Proveedor', 'ancho' => 20],
                        'lectura'        => ['titulo' => 'Lectura', 'nombre' => 'Lectura (subió / bajó / sin cambio…)', 'ancho' => 11],
                        'fecha_antes'    => ['titulo' => 'Compra anterior', 'alinear' => 'centro', 'ancho' => 9, 'tip' => 'Última compra anterior a los meses elegidos'],
                        'precio_antes'   => ['titulo' => 'Precio antes', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Precio por unidad de esa compra, sin IVA y con descuentos'],
                        'fecha'          => ['titulo' => 'Última compra', 'alinear' => 'centro', 'ancho' => 9],
                        'precio'         => ['titulo' => 'Precio ahora', 'alinear' => 'der', 'ancho' => 9, 'fija' => true, 'tip' => 'Precio por unidad de la última compra, sin IVA y con descuentos'],
                        'var_precio'     => ['titulo' => 'Cambio', 'nombre' => 'Cambio de precio (%)', 'alinear' => 'der', 'ancho' => 8],
                        'uds'            => ['titulo' => 'Unidades al mes', 'alinear' => 'der', 'ancho' => 9, 'pantalla' => false, 'pdf' => false],
                        'gasto'          => ['titulo' => 'Compra al mes', 'alinear' => 'der', 'ancho' => 10, 'pantalla' => false, 'pdf' => false],
                        'impacto'        => ['titulo' => 'Paga de más al mes', 'nombre' => 'Paga de más al mes (con signo menos, paga de menos)', 'alinear' => 'der', 'ancho' => 10, 'tip' => 'Cambio de precio por las unidades que compra al mes. Con signo menos, paga de menos'],
                        'documento'      => ['titulo' => 'Factura', 'nombre' => 'Factura de la última compra', 'ancho' => 13, 'pantalla' => false, 'pdf' => false],
                    ],
                ],
                'NOMINA' => [
                    'titulo' => 'Nómina: costo por mes', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'mes'      => ['titulo' => 'Mes', 'ancho' => 14, 'fija' => true],
                        'tipo'     => ['titulo' => 'Tipo', 'nombre' => 'Tipo (rol generado / estimado)', 'alinear' => 'centro', 'ancho' => 11],
                        'personas' => ['titulo' => 'Personas', 'alinear' => 'der', 'ancho' => 8],
                        'rol'      => ['titulo' => 'Sueldos e ingresos', 'alinear' => 'der', 'ancho' => 13, 'tip' => 'Todo lo que gana el personal en el rol del mes, antes de descuentos'],
                        'iess'     => ['titulo' => 'IESS de la empresa', 'alinear' => 'der', 'ancho' => 12, 'tip' => 'Aporte patronal, más los fondos de reserva que se pagan por planilla'],
                        'decimos'  => ['titulo' => 'Décimos por pagar', 'alinear' => 'der', 'ancho' => 12, 'tip' => 'Décimos acumulados que se pagan ese mes. Los mensualizados ya están en Sueldos e ingresos'],
                        'total'    => ['titulo' => 'Total del mes', 'alinear' => 'der', 'ancho' => 13, 'fija' => true],
                        'apartar'  => ['titulo' => 'Apartar para décimos', 'alinear' => 'der', 'ancho' => 12, 'tip' => 'Lo que se acumula ese mes para los próximos décimos'],
                        'venta'    => ['titulo' => 'Venta pronosticada', 'nombre' => 'Venta pronosticada (solo si el usuario puede verla)', 'alinear' => 'der', 'ancho' => 13],
                        'peso'     => ['titulo' => 'Parte de la venta', 'nombre' => 'Parte de la venta (%)', 'alinear' => 'der', 'ancho' => 9, 'tip' => 'Sueldos, IESS y lo apartado para décimos, contra la venta sin IVA del mes'],
                    ],
                ],
                'NOMINA_DECIMOS' => [
                    'titulo' => 'Nómina: próximos décimos', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'decimo'   => ['titulo' => 'Décimo', 'ancho' => 34, 'fija' => true],
                        'limite'   => ['titulo' => 'Se paga hasta', 'alinear' => 'centro', 'ancho' => 14],
                        'faltan'   => ['titulo' => 'Meses que faltan', 'alinear' => 'der', 'ancho' => 11],
                        'personas' => ['titulo' => 'Personas', 'alinear' => 'der', 'ancho' => 11],
                        'valor'    => ['titulo' => 'Valor', 'alinear' => 'der', 'ancho' => 16, 'fija' => true],
                        'origen'   => ['titulo' => 'Origen', 'nombre' => 'Origen (ya calculado / estimado)', 'alinear' => 'centro', 'ancho' => 14],
                    ],
                ],
                'NOMINA_ROLES' => [
                    'titulo' => 'Nómina: roles pasados', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'mes'      => ['titulo' => 'Mes', 'ancho' => 15, 'fija' => true],
                        'personas' => ['titulo' => 'Personas', 'alinear' => 'der', 'ancho' => 9],
                        'rol'      => ['titulo' => 'Sueldos e ingresos', 'alinear' => 'der', 'ancho' => 14],
                        'iess'     => ['titulo' => 'IESS de la empresa', 'alinear' => 'der', 'ancho' => 13],
                        'decimos'  => ['titulo' => 'Décimos', 'alinear' => 'der', 'ancho' => 12, 'tip' => 'Solo los calculados en los módulos Décimo Tercero y Décimo Cuarto'],
                        'total'    => ['titulo' => 'Total del mes', 'alinear' => 'der', 'ancho' => 14, 'fija' => true],
                        'venta'    => ['titulo' => 'Venta', 'nombre' => 'Venta (solo si el usuario puede verla)', 'alinear' => 'der', 'ancho' => 14],
                        'peso'     => ['titulo' => 'Parte de la venta', 'nombre' => 'Parte de la venta (%)', 'alinear' => 'der', 'ancho' => 10],
                    ],
                ],
            ],
        ],
        // Reporte de Ingresos y Egresos: una vista por «Ver por» (más los movimientos de
        // anticipo de un cliente/proveedor). Cada medio conserva sus columnas de siempre y la
        // empresa solo decide cuáles ocultar (`no` = la columna no existe en ese medio). El
        // orden del catálogo es el de la pantalla. En el PDF, el importe va en dos columnas
        // (Ingreso / Egreso) con ambos flujos, y las columnas que un filtro deja con un solo
        // valor (asesor, tercero, concepto…) se siguen omitiendo solas.
        // Excel: la hoja «Ingresos y Egresos» sigue a la vista Documento (agrupado), la hoja
        // «Detalle completo» a la vista Documento (detalle), y la hoja de cada resumen (por
        // tercero, forma, día, mes, anticipos) a su vista. «Cobros y pagos» no se personaliza.
        'modulos/reporte_ingresos_egresos' => [
            'titulo' => 'Reporte de Ingresos y Egresos',
            'icono'  => 'bi-arrow-down-up',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'tipo_flujo'         => ['titulo' => 'Mostrar', 'nombre' => 'Mostrar (ingresos / egresos)', 'param' => ['tipo_flujo' => 'AMBOS']],
                'estado'             => ['titulo' => 'Estado', 'param' => ['estado' => 'VIGENTES']],
                'movimientos'        => ['titulo' => 'Movimientos', 'nombre' => 'Movimientos (monetarios / no monetarios)', 'param' => ['movimientos' => 'TODOS']],
                'tercero'            => ['titulo' => 'Tercero', 'nombre' => 'Tipo de tercero y Cliente/Proveedor/Empleado', 'param' => ['tercero_tipo' => '', 'tercero_id' => 0]],
                'vendedor'           => ['titulo' => 'Vendedor', 'param' => ['id_vendedor' => 0]],
                'forma'              => ['titulo' => 'Forma de cobro/pago', 'param' => ['id_forma' => 0]],
                'operacion_bancaria' => ['titulo' => 'Operación bancaria', 'param' => ['operacion_bancaria' => '']],
                'concepto'           => ['titulo' => 'Concepto', 'param' => ['id_concepto' => 0]],
                'proyecto'           => ['titulo' => 'Proyecto', 'param' => ['id_proyecto' => 0]],
                'tipo_documento'     => ['titulo' => 'Tipo de documento', 'param' => ['tipo_documento' => '']],
                'monto_min'          => ['titulo' => 'Monto ≥', 'nombre' => 'Monto mínimo', 'param' => ['monto_min' => '']],
                'monto_max'          => ['titulo' => 'Monto ≤', 'nombre' => 'Monto máximo', 'param' => ['monto_max' => '']],
                'buscar'             => ['titulo' => 'Búsqueda libre', 'param' => ['buscar' => '']],
            ],
            'vistas' => [
                'COMPROBANTE' => [
                    'titulo' => 'Documento (agrupado)', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'         => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Ingreso / Egreso)', 'excel' => 'Tipo', 'no' => ['pdf']],
                        'numero'        => ['titulo' => 'Número', 'excel' => 'N° Ingreso/Egreso', 'fija' => true],
                        'fecha'         => ['titulo' => 'Fecha'],
                        'tercero'       => ['titulo' => 'Tercero', 'nombre' => 'Cliente / Proveedor / Empleado'],
                        'asesor'        => ['titulo' => 'Asesor'],
                        'documentos'    => ['titulo' => 'Documentos', 'nombre' => 'Documentos (en Excel, el detalle del comprobante)', 'excel' => 'Detalle'],
                        'observaciones' => ['titulo' => 'Observaciones', 'no' => ['pdf']],
                        'concepto'      => ['titulo' => 'Concepto', 'no' => ['excel']],
                        'formas'        => ['titulo' => 'Forma de cobro/pago'],
                        'estado'        => ['titulo' => 'Estado', 'alinear' => 'centro', 'no' => ['excel', 'pdf']],
                        'valor'         => ['titulo' => 'Valor', 'nombre' => 'Valor (en el PDF, Ingreso / Egreso)', 'alinear' => 'der'],
                        'no_monetario'  => ['titulo' => 'No monetario', 'nombre' => 'No monetario (anticipo y otros)', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'dinero'        => ['titulo' => 'Entrada/salida de dinero', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                    ],
                ],
                'DETALLE' => [
                    'titulo' => 'Documento (detalle)', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'             => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Ingreso / Egreso)', 'no' => ['pdf']],
                        'numero'            => ['titulo' => 'Número', 'excel' => 'N° Comprobante', 'fija' => true],
                        'fecha'             => ['titulo' => 'Fecha'],
                        'tercero_tipo'      => ['titulo' => 'Tipo tercero', 'no' => ['pantalla', 'pdf']],
                        'tercero'           => ['titulo' => 'Tercero', 'nombre' => 'Cliente / Proveedor / Empleado'],
                        'identificacion'    => ['titulo' => 'Identificación', 'nombre' => 'Identificación del tercero', 'no' => ['pantalla', 'pdf']],
                        'asesor'            => ['titulo' => 'Asesor', 'excel' => 'Vendedor'],
                        'tipo_documento'    => ['titulo' => 'Tipo doc.', 'nombre' => 'Tipo de documento (en pantalla va junto al número)', 'no' => ['pantalla']],
                        'numero_documento'  => ['titulo' => 'Documento', 'nombre' => 'N° de documento', 'excel' => 'N° Documento'],
                        'fecha_documento'   => ['titulo' => 'Fecha doc.', 'no' => ['pantalla', 'pdf']],
                        'descripcion'       => ['titulo' => 'Descripción'],
                        'concepto'          => ['titulo' => 'Concepto'],
                        'valor_documento'   => ['titulo' => 'Valor doc.', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'saldo_anterior'    => ['titulo' => 'Saldo anterior', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'formas'            => ['titulo' => 'Forma de cobro/pago', 'excel' => 'Formas de cobro/pago'],
                        'estado'            => ['titulo' => 'Estado', 'alinear' => 'centro', 'no' => ['pdf']],
                        'monto'            => ['titulo' => 'Monto', 'nombre' => 'Monto (en el PDF y el Excel, Ingreso / Egreso)', 'excel' => ['Ingreso', 'Egreso'], 'alinear' => 'der'],
                        'no_monetario'      => ['titulo' => 'No monetario', 'nombre' => 'No monetario (anticipo y otros)', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'saldo_actual'      => ['titulo' => 'Saldo actual', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'total_comprobante' => ['titulo' => 'Total comprobante', 'alinear' => 'der', 'no' => ['pantalla', 'pdf']],
                        'cuenta'            => ['titulo' => 'Cuenta contable', 'no' => ['pantalla', 'pdf']],
                        'observaciones'     => ['titulo' => 'Observaciones', 'no' => ['pantalla', 'pdf']],
                        'registrado_por'    => ['titulo' => 'Registrado por', 'no' => ['pantalla', 'pdf']],
                        'registrado_el'     => ['titulo' => 'Fecha registro', 'no' => ['pantalla', 'pdf']],
                    ],
                ],
                'TERCERO' => [
                    'titulo' => 'Tercero (resumen)', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'          => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Ingreso / Egreso)', 'no' => ['pdf']],
                        'tipo'           => ['titulo' => 'Tipo', 'nombre' => 'Tipo de tercero'],
                        'tercero'        => ['titulo' => 'Tercero', 'fija' => true],
                        'identificacion' => ['titulo' => 'Identificación', 'nombre' => 'Identificación (en pantalla va bajo el nombre)', 'no' => ['pantalla']],
                        'comprobantes'   => ['titulo' => 'Comprobantes', 'alinear' => 'centro'],
                        'documentos'     => ['titulo' => 'Documentos', 'alinear' => 'centro'],
                        'total'          => ['titulo' => 'Total', 'alinear' => 'der'],
                        'no_monetario'   => ['titulo' => 'No monetario', 'nombre' => 'No monetario (anticipo y otros)', 'alinear' => 'der'],
                        'dinero'         => ['titulo' => 'Entrada/salida de dinero', 'alinear' => 'der'],
                    ],
                ],
                'FORMA' => [
                    'titulo' => 'Forma de cobro/pago', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'        => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Ingreso / Egreso)', 'no' => ['pdf']],
                        'forma'        => ['titulo' => 'Forma', 'nombre' => 'Forma de cobro/pago', 'fija' => true],
                        'tipo'         => ['titulo' => 'Tipo', 'nombre' => 'Tipo de forma'],
                        'comprobantes' => ['titulo' => 'Comprobantes', 'alinear' => 'centro'],
                        'pagos'        => ['titulo' => 'Pagos', 'alinear' => 'centro'],
                        'total'        => ['titulo' => 'Total', 'alinear' => 'der'],
                        'dinero'       => ['titulo' => 'Entrada/salida de dinero', 'nombre' => '¿Es entrada/salida de dinero? (Sí / No)', 'no' => ['pantalla', 'pdf']],
                    ],
                ],
                'FECHA' => [
                    'titulo' => 'Fecha (total por día)', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => self::RIE_PERIODO['FECHA'],
                ],
                'MES' => [
                    'titulo' => 'Mes', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => self::RIE_PERIODO['MES'],
                ],
                // Tiempo de cobro/pago: una fila por documento cobrado o pagado (factura, recibo,
                // compra, liquidación, saldo inicial) con los días desde su emisión. «tramos» es
                // una columna aquí; el controlador la abre en una por tramo (selector «Tramos»).
                'TIEMPO' => [
                    'titulo' => 'Tiempo de cobro/pago', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'           => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Ingreso / Egreso; en el PDF van en listados separados)', 'ancho' => 6, 'no' => ['pdf']],
                        'numero'          => ['titulo' => 'Número', 'nombre' => 'N° de ingreso / egreso', 'fija' => true, 'ancho' => 10],
                        'fecha'           => ['titulo' => 'Fecha cobro/pago', 'alinear' => 'centro', 'ancho' => 7],
                        'tercero'         => ['titulo' => 'Tercero', 'nombre' => 'Cliente / Proveedor', 'ancho' => 16],
                        'documento'       => ['titulo' => 'Documento', 'nombre' => 'Documento cobrado o pagado (tipo y número)', 'ancho' => 13],
                        'emision'         => ['titulo' => 'Emisión', 'nombre' => 'Fecha de emisión del documento', 'alinear' => 'centro', 'ancho' => 7],
                        'valor_documento' => ['titulo' => 'Valor doc.', 'nombre' => 'Valor del documento', 'alinear' => 'der', 'ancho' => 7],
                        'dias'            => ['titulo' => 'Días', 'nombre' => 'Días desde la emisión hasta el cobro/pago', 'alinear' => 'centro', 'ancho' => 5],
                        'monto'           => ['titulo' => 'Cobrado/pagado', 'nombre' => 'Valor cobrado o pagado en el comprobante', 'alinear' => 'der', 'ancho' => 8],
                        'tramos'          => ['titulo' => 'Por tramo de días', 'nombre' => 'Valor por tramo de días (una columna por tramo)', 'alinear' => 'der', 'ancho' => 7],
                    ],
                ],
                'ANTICIPOS' => [
                    'titulo' => 'Anticipos (saldos)', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'flujo'          => ['titulo' => 'Flujo', 'nombre' => 'Flujo (Cliente / Proveedor)'],
                        'tercero'        => ['titulo' => 'Cliente / Proveedor', 'fija' => true],
                        'identificacion' => ['titulo' => 'Identificación', 'nombre' => 'Identificación (en pantalla va bajo el nombre)', 'no' => ['pantalla']],
                        'saldo_anterior' => ['titulo' => 'Saldo anterior', 'alinear' => 'der'],
                        'recibido'       => ['titulo' => 'Recibido / entregado', 'alinear' => 'der'],
                        'aplicado'       => ['titulo' => 'Aplicado', 'alinear' => 'der'],
                        'saldo_final'    => ['titulo' => 'Saldo final', 'alinear' => 'der'],
                    ],
                ],
                // «Anticipos» con un cliente o proveedor elegido: sus movimientos.
                'ANTICIPOS_MOV' => [
                    'titulo' => 'Anticipos de un cliente/proveedor', 'auto' => 'P', 'excel_propio' => true,
                    'columnas' => [
                        'fecha'      => ['titulo' => 'Fecha'],
                        'movimiento' => ['titulo' => 'Movimiento', 'fija' => true],
                        'numero'     => ['titulo' => 'N° Comprobante'],
                        'forma'      => ['titulo' => 'Forma / concepto'],
                        'detalle'    => ['titulo' => 'Detalle'],
                        'recibido'   => ['titulo' => 'Recibido / entregado', 'alinear' => 'der'],
                        'aplicado'   => ['titulo' => 'Aplicado', 'alinear' => 'der'],
                        'saldo'      => ['titulo' => 'Saldo', 'alinear' => 'der'],
                    ],
                ],
            ],
        ],
        // Conciliación Bancaria (Control Bancario): movimientos de la cuenta bancaria. Una
        // sola vista; pantalla, Excel y PDF se eligen por separado. Los defaults reproducen lo
        // de siempre: la pantalla lleva las 13 columnas, el Excel no trae Fecha Cheque ni
        // Beneficiario y el PDF (apaisado) tampoco Cheque ni Documento Ref.
        'modulos/control-bancario' => [
            'titulo' => 'Conciliación Bancaria',
            'icono'  => 'bi-bank',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            // La cuenta y el período no se ofrecen: sin ellos el reporte no existe.
            'filtros' => [
                'flujo'  => ['titulo' => 'Flujo', 'nombre' => 'Flujo (ingresos / egresos)', 'param' => ['flujo' => 'TODOS']],
                'tipo'   => ['titulo' => 'Tipo', 'nombre' => 'Tipo de transacción', 'param' => ['tipo' => '']],
                'cheque' => ['titulo' => 'Cheques', 'nombre' => 'Estado del cheque (cobrados, no cobrados, posfechados)', 'param' => ['cheque' => '']],
            ],
            'vistas' => [
                'MOVIMIENTOS' => [
                    'titulo' => 'Movimientos de la cuenta', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'fecha_asiento'       => ['titulo' => 'Fecha', 'nombre' => 'Fecha del movimiento', 'ancho' => 8, 'sort' => 'fecha_asiento'],
                        'fecha_banco'         => ['titulo' => 'Fecha Banco', 'corto' => 'F.Banco', 'nombre' => 'Fecha Banco (cobro / acreditación)', 'ancho' => 8, 'sort' => 'fecha_banco'],
                        'comprobante'         => ['titulo' => 'Comprobante', 'ancho' => 9, 'fija' => true, 'sort' => 'numero_comprobante'],
                        'tipo'                => ['titulo' => 'Tipo', 'nombre' => 'Tipo de transacción', 'ancho' => 8, 'sort' => 'tipo_transaccion'],
                        'cheque'              => ['titulo' => 'Cheque', 'corto' => 'Nº Cheque', 'excel' => 'Nº Cheque', 'nombre' => 'Nº de cheque', 'ancho' => 8, 'pdf' => false, 'sort' => 'numero_cheque'],
                        'fecha_cheque'        => ['titulo' => 'Fecha Cheque', 'corto' => 'F.Cheque', 'nombre' => 'Fecha del cheque', 'ancho' => 8, 'excel_def' => false, 'pdf' => false, 'sort' => 'fecha_cheque'],
                        'beneficiario_cheque' => ['titulo' => 'Beneficiario / Cliente', 'corto' => 'Beneficiario', 'ancho' => 15, 'excel_def' => false, 'pdf' => false, 'sort' => 'beneficiario_cheque'],
                        'documento'           => ['titulo' => 'Documento Ref.', 'nombre' => 'Documento de referencia', 'ancho' => 12, 'pdf' => false, 'sort' => 'documento_referencia'],
                        'tercero'             => ['titulo' => 'Tercero', 'ancho' => 17, 'sort' => 'nombre_entidad'],
                        'glosa'               => ['titulo' => 'Glosa', 'ancho' => 22, 'sort' => 'referencia_detalle'],
                        'debe'                => ['titulo' => 'Debe', 'alinear' => 'der', 'ancho' => 9, 'sort' => 'debe'],
                        'haber'               => ['titulo' => 'Haber', 'alinear' => 'der', 'ancho' => 9, 'sort' => 'haber'],
                        'saldo'               => ['titulo' => 'Saldo', 'nombre' => 'Saldo acumulado', 'alinear' => 'der', 'ancho' => 10, 'sort' => 'saldo_acumulado'],
                    ],
                ],
            ],
        ],
        // Mayores: los movimientos de cada cuenta. Una sola vista; pantalla, Excel y PDF llevan
        // las mismas ocho columnas y la empresa decide cuáles ocultar en cada medio. Las filas
        // de la cuenta, SALDO INICIAL / FINAL, SUBTOTAL y TOTAL GENERAL se acomodan solas a las
        // columnas visibles (sin la columna Saldo, el saldo va junto a su etiqueta).
        'modulos/mayores' => [
            'titulo' => 'Mayores',
            'icono'  => 'bi-journal-text',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'centro_costo' => ['titulo' => 'C. Costo', 'nombre' => 'Centro de costo', 'param' => ['id_centro_costo' => null]],
                'proyecto'     => ['titulo' => 'Proyecto', 'param' => ['id_proyecto' => null]],
                'tercero'      => ['titulo' => 'Tercero', 'nombre' => 'Tercero (tipo y buscador)', 'param' => ['tipo_entidad' => '', 'id_entidad' => null]],
                'cuenta'       => ['titulo' => 'Cuenta', 'param' => ['id_cuenta' => null]],
            ],
            'vistas' => [
                'MOVIMIENTOS' => [
                    'titulo' => 'Movimientos por cuenta', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'fecha'       => ['titulo' => 'Fecha', 'alinear' => 'centro', 'ancho' => 7],
                        'comprobante' => ['titulo' => 'Comprobante', 'nombre' => 'Comprobante (asiento)', 'alinear' => 'centro', 'ancho' => 10, 'fija' => true],
                        'documento'   => ['titulo' => 'Documento Ref.', 'nombre' => 'Documento de referencia', 'ancho' => 13],
                        'tercero'     => ['titulo' => 'Tercero', 'ancho' => 17],
                        'glosa'       => ['titulo' => 'Glosa', 'ancho' => 26],
                        'debe'        => ['titulo' => 'Debe', 'alinear' => 'der', 'ancho' => 9],
                        'haber'       => ['titulo' => 'Haber', 'alinear' => 'der', 'ancho' => 9],
                        'saldo'       => ['titulo' => 'Saldo', 'nombre' => 'Saldo acumulado', 'alinear' => 'der', 'ancho' => 9],
                    ],
                ],
            ],
        ],
        // Reportes de producción: una vista por pestaña. Los defaults reproducen las columnas de
        // siempre (todas visibles en los tres medios); el PDF de «Órdenes cerradas» es apaisado.
        'modulos/produccion-reportes' => [
            'titulo' => 'Reportes de producción',
            'icono'  => 'bi-bar-chart-line',
            // Filtros ocultables con «Personalizar» (`param` = valor cuando está oculto; lo fuerza el servidor).
            'filtros' => [
                'formula'     => ['titulo' => 'Fórmula', 'param' => ['id_formula' => 0]],
                'bodega'      => ['titulo' => 'Bodega de destino', 'param' => ['id_bodega' => 0]],
                'usuario'     => ['titulo' => 'Usuario', 'param' => ['id_usuario' => 0]],
                'responsable' => ['titulo' => 'Responsable', 'param' => ['responsable' => '']],
                'producto'    => ['titulo' => 'Producto fabricado', 'param' => ['id_producto' => 0]],
                'insumo'      => ['titulo' => 'Insumo', 'param' => ['id_insumo' => 0]],
            ],
            'vistas' => [
                'producido' => [
                    'titulo'   => 'Producción por producto',
                    'auto'     => 'P',
                    'columnas' => [
                        'codigo'         => ['titulo' => 'Código', 'ancho' => 10],
                        'nombre'         => ['titulo' => 'Producto', 'ancho' => 30, 'fija' => true],
                        'rol'            => ['titulo' => 'Tipo', 'ancho' => 10],
                        'medida'         => ['titulo' => 'Unidad', 'ancho' => 8],
                        'ordenes'        => ['titulo' => 'Órdenes', 'alinear' => 'der', 'ancho' => 7],
                        'teorico'        => ['titulo' => 'Teórico', 'alinear' => 'der', 'ancho' => 9],
                        'real'           => ['titulo' => 'Producido', 'alinear' => 'der', 'ancho' => 9],
                        'costo'          => ['titulo' => 'Costo', 'alinear' => 'der', 'ancho' => 9],
                        'costo_unitario' => ['titulo' => 'Costo unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 8],
                    ],
                ],
                'consumo' => [
                    'titulo'   => 'Consumo de insumos',
                    'auto'     => 'P',
                    'columnas' => [
                        'codigo'         => ['titulo' => 'Código', 'ancho' => 10],
                        'nombre'         => ['titulo' => 'Insumo', 'ancho' => 28, 'fija' => true],
                        'medida'         => ['titulo' => 'Unidad', 'ancho' => 8],
                        'ordenes'        => ['titulo' => 'Órdenes', 'alinear' => 'der', 'ancho' => 7],
                        'teorico'        => ['titulo' => 'Teórico', 'alinear' => 'der', 'ancho' => 9],
                        'real'           => ['titulo' => 'Real', 'alinear' => 'der', 'ancho' => 9],
                        'diferencia'     => ['titulo' => 'Diferencia', 'alinear' => 'der', 'ancho' => 9],
                        'diferencia_pct' => ['titulo' => 'Dif. %', 'nombre' => 'Diferencia en %', 'alinear' => 'der', 'ancho' => 7],
                        'costo'          => ['titulo' => 'Costo', 'alinear' => 'der', 'ancho' => 9],
                    ],
                ],
                'ordenes' => [
                    'titulo'   => 'Órdenes cerradas',
                    'auto'     => 'L',
                    'columnas' => [
                        'numero'               => ['titulo' => 'Número', 'ancho' => 8, 'fija' => true],
                        'fecha_fin'            => ['titulo' => 'Cierre', 'nombre' => 'Fecha de cierre', 'alinear' => 'centro', 'ancho' => 7],
                        'nombre'               => ['titulo' => 'Producto', 'ancho' => 16],
                        'formula'              => ['titulo' => 'Fórmula', 'ancho' => 8, 'pantalla' => false, 'excel_def' => false, 'pdf' => false],
                        'lote'                 => ['titulo' => 'Lote', 'ancho' => 7],
                        'responsable'          => ['titulo' => 'Responsable', 'ancho' => 9, 'pantalla' => false, 'excel_def' => false, 'pdf' => false],
                        'bodega_destino'       => ['titulo' => 'Bodega', 'nombre' => 'Bodega de destino', 'ancho' => 9, 'pantalla' => false, 'excel_def' => false, 'pdf' => false],
                        'cantidad_planificada' => ['titulo' => 'Planificado', 'alinear' => 'der', 'ancho' => 6],
                        'cantidad_producida'   => ['titulo' => 'Producido', 'alinear' => 'der', 'ancho' => 6],
                        'rendimiento_pct'      => ['titulo' => 'Rendim. %', 'nombre' => 'Rendimiento %', 'alinear' => 'der', 'ancho' => 5],
                        'cantidad_merma'       => ['titulo' => 'Merma', 'nombre' => 'Merma anormal (cantidad)', 'alinear' => 'der', 'ancho' => 5],
                        'costo_materiales'     => ['titulo' => 'Materiales', 'alinear' => 'der', 'ancho' => 6],
                        'costo_mano_obra'      => ['titulo' => 'Mano obra', 'nombre' => 'Mano de obra', 'alinear' => 'der', 'ancho' => 6],
                        'costo_cif'            => ['titulo' => 'CIF', 'nombre' => 'Costos indirectos (CIF)', 'alinear' => 'der', 'ancho' => 5],
                        'valor_subproductos'   => ['titulo' => 'Subprod.', 'nombre' => 'Valor de subproductos', 'alinear' => 'der', 'ancho' => 5],
                        'costo_merma'          => ['titulo' => 'Costo merma', 'nombre' => 'Costo de la merma anormal', 'alinear' => 'der', 'ancho' => 6],
                        'desvio_consumo'       => ['titulo' => 'Desvío consumo', 'nombre' => 'Desvío de consumo valorado', 'alinear' => 'der', 'ancho' => 6],
                        'costo_total'          => ['titulo' => 'Costo total', 'alinear' => 'der', 'ancho' => 7],
                    ],
                ],
                'mes' => [
                    'titulo'   => 'Costo por mes',
                    'auto'     => 'L',
                    'columnas' => [
                        'mes'                => ['titulo' => 'Mes', 'ancho' => 8, 'fija' => true],
                        'ordenes'            => ['titulo' => 'Órdenes', 'alinear' => 'der', 'ancho' => 6],
                        'producido'          => ['titulo' => 'Producido', 'alinear' => 'der', 'ancho' => 9],
                        'costo_materiales'   => ['titulo' => 'Materiales', 'alinear' => 'der', 'ancho' => 10],
                        'costo_mano_obra'    => ['titulo' => 'Mano obra', 'nombre' => 'Mano de obra', 'alinear' => 'der', 'ancho' => 10],
                        'costo_cif'          => ['titulo' => 'CIF', 'nombre' => 'Costos indirectos (CIF)', 'alinear' => 'der', 'ancho' => 9],
                        'valor_subproductos' => ['titulo' => 'Subprod.', 'nombre' => 'Valor de subproductos', 'alinear' => 'der', 'ancho' => 9],
                        'costo_merma'        => ['titulo' => 'Costo merma', 'nombre' => 'Costo de la merma anormal', 'alinear' => 'der', 'ancho' => 9],
                        'costo_total'        => ['titulo' => 'Costo total', 'alinear' => 'der', 'ancho' => 10],
                        'costo_unitario'     => ['titulo' => 'Costo unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 9],
                    ],
                ],
            ],
        ],
        // Reporte de Inventarios: cada pestaña lleva su propio botón «Personalizar», que abre
        // la ventana en la vista de esa pestaña que se está viendo (CMG_vistaReporteActual en
        // reporte_inventarios.js): una vista por «Detalle» / «Agrupar por». Las claves de vista
        // llevan el prefijo de la pestaña (EX_, MV_, VA_, CONS_, AU_) y las de filtro, el de la
        // suya (cv_). Los defaults reproducen lo de siempre; el PDF del módulo es apaisado.
        // Varias vistas eligen el Excel aparte porque pantalla y archivo no tienen las mismas
        // columnas (p. ej. Estado del stock solo va en el Excel; Mínimo y Caducidad, solo en
        // pantalla). En Consignaciones · Detallado la pantalla muestra una fila por DOCUMENTO y
        // el Excel/PDF una por LÍNEA. Auditoría no tiene Excel ni PDF: solo pantalla.
        'modulos/reporte_inventarios' => [
            'titulo' => 'Reporte de Inventarios',
            'icono'  => 'bi-box-seam',
            // Filtros ocultables (`param` = valor cuando está oculto; lo fuerza el servidor en
            // ReporteInventariosController::getFiltrosConsignaciones()).
            'filtros' => [
                'cv_secuencial'  => ['titulo' => 'N° Consignación', 'nombre' => 'Consignaciones: N° de consignación', 'param' => ['secuencial' => '']],
                'cv_cliente'     => ['titulo' => 'Cliente', 'nombre' => 'Consignaciones: Cliente', 'param' => ['id_cliente' => '']],
                'cv_producto'    => ['titulo' => 'Producto', 'nombre' => 'Consignaciones: Producto', 'param' => ['id_producto' => '']],
                'cv_bodega'      => ['titulo' => 'Bodega', 'nombre' => 'Consignaciones: Bodega', 'param' => ['id_bodega' => '']],
                'cv_marca'       => ['titulo' => 'Marca', 'nombre' => 'Consignaciones: Marca', 'param' => ['id_marca' => '']],
                'cv_vendedor'    => ['titulo' => 'Asesor', 'nombre' => 'Consignaciones: Asesor', 'param' => ['id_vendedor' => '']],
                'cv_responsable' => ['titulo' => 'Responsable traslado', 'nombre' => 'Consignaciones: Responsable de traslado', 'param' => ['id_responsable_traslado' => '']],
                'cv_caducidad'   => ['titulo' => 'Caducidad', 'nombre' => 'Consignaciones: Caducidad desde / hasta', 'param' => ['fecha_caducidad_desde' => '', 'fecha_caducidad_hasta' => '']],
                'cv_lote'        => ['titulo' => 'Lote', 'nombre' => 'Consignaciones: Lote', 'param' => ['numero_lote' => '']],
                'cv_nup'         => ['titulo' => 'NUP', 'nombre' => 'Consignaciones: NUP', 'param' => ['nup' => '']],
                'cv_estado'      => ['titulo' => 'Estado', 'nombre' => 'Consignaciones: Estado', 'param' => ['estado' => 'TODOS']],
                'cv_saldo'       => ['titulo' => 'Saldo', 'nombre' => 'Consignaciones: Saldo (con / sin saldo)', 'param' => ['saldo_documento' => '']],
            ],
            'vistas' => [
                // ── Existencias ─────────────────────────────────────────────────────
                'EX_DETALLE' => [
                    'titulo' => 'Existencias · En general (detallado)', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'      => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 7, 'sort' => 'producto_codigo'],
                        'producto'    => ['titulo' => 'Producto', 'ancho' => 18, 'fija' => true, 'sort' => 'producto_nombre'],
                        'categoria'   => ['titulo' => 'Categoría', 'ancho' => 10, 'sort' => 'categoria_nombre'],
                        'bodega'      => ['titulo' => 'Bodega', 'ancho' => 9, 'sort' => 'bodega_nombre'],
                        'consignado'  => ['titulo' => 'Consignación', 'nombre' => 'Consignación (en poder de clientes)', 'alinear' => 'der', 'ancho' => 7, 'sort' => 'consignado'],
                        'stock'       => ['titulo' => 'Stock', 'alinear' => 'der', 'ancho' => 7, 'sort' => 'stock_actual'],
                        'stock_total' => ['titulo' => 'Stock Total', 'alinear' => 'der', 'ancho' => 7, 'sort' => 'stock_total'],
                        'minimo'      => ['titulo' => 'Mínimo', 'nombre' => 'Stock mínimo', 'alinear' => 'der', 'ancho' => 6, 'sort' => 'stock_minimo'],
                        'maximo'      => ['titulo' => 'Máximo', 'nombre' => 'Stock máximo', 'alinear' => 'der', 'ancho' => 6, 'sort' => 'stock_maximo'],
                        'costo'       => ['titulo' => 'Costo Unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 7, 'sort' => 'costo_unitario'],
                        'valor'       => ['titulo' => 'Valor total', 'alinear' => 'der', 'ancho' => 8, 'sort' => 'valor_total'],
                        'estado'      => ['titulo' => 'Estado', 'nombre' => 'Estado del stock (bajo mínimo, etc.)', 'ancho' => 8, 'no' => ['pantalla']],
                    ],
                ],
                'EX_LOTE' => [
                    'titulo' => 'Existencias · Por lotes', 'auto' => 'L',
                    'columnas' => self::RI_EX_DESG_INI
                        + ['lote' => ['titulo' => 'Lote', 'ancho' => 9]]
                        + self::RI_EX_DESG_FIN,
                ],
                'EX_CADUCIDAD' => [
                    'titulo' => 'Existencias · Por caducidad', 'auto' => 'L',
                    'columnas' => self::RI_EX_DESG_INI
                        + ['caducidad' => ['titulo' => 'Caducidad', 'alinear' => 'centro', 'ancho' => 8]]
                        + self::RI_EX_DESG_FIN,
                ],
                'EX_LOTE_CADUCIDAD' => [
                    'titulo' => 'Existencias · Lote + caducidad', 'auto' => 'L',
                    'columnas' => self::RI_EX_DESG_INI
                        + ['lote' => ['titulo' => 'Lote', 'ancho' => 9], 'nup' => ['titulo' => 'NUP', 'ancho' => 8],
                           'caducidad' => ['titulo' => 'Caducidad', 'alinear' => 'centro', 'ancho' => 8]]
                        + self::RI_EX_DESG_FIN,
                ],
                'EX_LOTE_CONSIGNACION' => [
                    'titulo' => 'Existencias · Lote + consignación', 'auto' => 'L',
                    'columnas' => [
                        'fecha'       => ['titulo' => 'Fecha', 'alinear' => 'centro', 'ancho' => 6],
                        'secuencial'  => ['titulo' => 'Secuencial', 'nombre' => 'N° de consignación', 'ancho' => 7],
                        'cliente'     => ['titulo' => 'Cliente', 'ancho' => 11],
                        'asesor'      => ['titulo' => 'Asesor', 'ancho' => 7],
                        'codigo'      => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 6],
                        'producto'    => ['titulo' => 'Descripción', 'nombre' => 'Descripción del producto', 'ancho' => 12, 'fija' => true],
                        'lote'        => ['titulo' => 'Lote', 'ancho' => 6],
                        'nup'         => ['titulo' => 'NUP', 'ancho' => 6],
                        'responsable' => ['titulo' => 'Responsable traslado', 'corto' => 'Responsable de traslado', 'excel' => 'Responsable de traslado', 'ancho' => 7],
                        'bodega'      => ['titulo' => 'Bodega', 'ancho' => 6],
                        'consignado'  => ['titulo' => 'Consignado', 'alinear' => 'der', 'ancho' => 5],
                        'retornado'   => ['titulo' => 'Retornado', 'alinear' => 'der', 'ancho' => 5],
                        'facturado'   => ['titulo' => 'Facturado', 'alinear' => 'der', 'ancho' => 5],
                        'cambiado'    => ['titulo' => 'A cambio', 'nombre' => 'Entregado a cambio', 'alinear' => 'der', 'ancho' => 5, 'tip' => 'Entregado al cliente a cambio de otro producto (Cambios de productos)'],
                        'saldo'       => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 6],
                    ],
                ],
                'EX_PRODUCTO' => [
                    'titulo' => 'Existencias · Por producto', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'   => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 9],
                        'producto' => ['titulo' => 'Producto', 'ancho' => 26, 'fija' => true],
                    ] + self::RI_EX_AGR,
                ],
                'EX_GRUPO' => [
                    'titulo' => 'Existencias · Por categoría / por bodega', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'grupo' => ['titulo' => 'Grupo', 'nombre' => 'Grupo (categoría o bodega)', 'ancho' => 30, 'fija' => true],
                    ] + self::RI_EX_AGR,
                ],
                // ── Movimientos ─────────────────────────────────────────────────────
                // Saldo se quita solo cuando un filtro de Tipo/Origen/Usuario/Observaciones hace
                // que el saldo corrido deje de ser stock (eso no lo cambia la personalización).
                'MV_DETALLE' => [
                    'titulo' => 'Movimientos · Detallado', 'auto' => 'L', 'excel_propio' => true,
                    'columnas' => [
                        'codigo'        => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 7],
                        'fecha'         => ['titulo' => 'Fecha', 'ancho' => 8],
                        'producto'      => ['titulo' => 'Producto', 'ancho' => 16, 'fija' => true],
                        'bodega'        => ['titulo' => 'Bodega', 'ancho' => 9],
                        'tipo'          => ['titulo' => 'Tipo', 'nombre' => 'Tipo de movimiento', 'alinear' => 'centro', 'ancho' => 6],
                        'origen'        => ['titulo' => 'Origen', 'nombre' => 'Origen (documento)', 'ancho' => 10],
                        'entradas'      => ['titulo' => 'Entradas', 'alinear' => 'der', 'ancho' => 6],
                        'salidas'       => ['titulo' => 'Salidas', 'alinear' => 'der', 'ancho' => 6],
                        'saldo'         => ['titulo' => 'Saldo', 'nombre' => 'Saldo corrido', 'alinear' => 'der', 'ancho' => 6],
                        'costo'         => ['titulo' => 'Costo Unit.', 'nombre' => 'Costo unitario', 'alinear' => 'der', 'ancho' => 6],
                        'lote'          => ['titulo' => 'Lote', 'ancho' => 6],
                        'caducidad'     => ['titulo' => 'Caducidad', 'ancho' => 6, 'no' => ['excel', 'pdf']],
                        'observaciones' => ['titulo' => 'Observaciones', 'ancho' => 14],
                    ],
                ],
                'MV_PRODUCTO' => [
                    'titulo' => 'Movimientos · Por producto', 'auto' => 'L',
                    'columnas' => [
                        'codigo'   => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 10],
                        'producto' => ['titulo' => 'Producto', 'ancho' => 35, 'fija' => true],
                    ] + self::RI_MV_AGR,
                ],
                'MV_GRUPO' => [
                    'titulo' => 'Movimientos · Por bodega, tipo, origen, fecha o mes', 'auto' => 'L',
                    'columnas' => [
                        'grupo' => ['titulo' => 'Grupo', 'nombre' => 'Grupo (bodega, tipo, origen, fecha o mes)', 'ancho' => 45, 'fija' => true],
                    ] + self::RI_MV_AGR,
                ],
                // ── Valorización ────────────────────────────────────────────────────
                'VA_PRODUCTO' => [
                    'titulo' => 'Valorización · Por producto', 'auto' => 'L',
                    'columnas' => [
                        'codigo'   => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 12],
                        'producto' => ['titulo' => 'Producto', 'ancho' => 41, 'fija' => true],
                    ] + self::RI_VA,
                ],
                'VA_GRUPO' => [
                    'titulo' => 'Valorización · Por categoría, bodega o marca', 'auto' => 'L',
                    'columnas' => [
                        'grupo' => ['titulo' => 'Grupo', 'nombre' => 'Grupo (categoría, bodega o marca)', 'ancho' => 53, 'fija' => true],
                    ] + self::RI_VA,
                ],
                // ── Consignaciones ──────────────────────────────────────────────────
                'CONS_DETALLE' => [
                    'titulo' => 'Consignaciones · Detallado', 'auto' => 'L', 'excel_propio' => true,
                    'pantalla_txt' => 'Pantalla (una fila por consignación)',
                    'columnas' => [
                        'codigo'         => ['titulo' => 'Código', 'nombre' => 'Código del producto', 'ancho' => 7],
                        'fecha'          => ['titulo' => 'Fecha', 'nombre' => 'Fecha (en pantalla, con el N° de consignación debajo)', 'alinear' => 'centro', 'ancho' => 6],
                        'secuencial'     => ['titulo' => 'Secuencial', 'nombre' => 'N° de consignación', 'ancho' => 7, 'no' => ['pantalla']],
                        'cliente'        => ['titulo' => 'Cliente', 'nombre' => 'Cliente (en pantalla, con la identificación debajo)', 'ancho' => 14, 'fija' => true],
                        'identificacion' => ['titulo' => 'Identificación', 'ancho' => 8, 'no' => ['pantalla']],
                        'asesor'         => ['titulo' => 'Asesor', 'ancho' => 8],
                        'responsable'    => ['titulo' => 'Responsable traslado', 'corto' => 'Responsable de traslado', 'excel' => 'Responsable de traslado', 'ancho' => 8],
                        'producto'       => ['titulo' => 'Producto', 'ancho' => 14, 'no' => ['pantalla']],
                        'bodega'         => ['titulo' => 'Bodega', 'ancho' => 7, 'no' => ['pantalla']],
                        'lote'           => ['titulo' => 'Lote', 'ancho' => 6],
                        'nup'            => ['titulo' => 'NUP', 'ancho' => 6],
                        'consignado'     => ['titulo' => 'Total productos', 'corto' => 'Consignado', 'excel' => 'Consignado', 'nombre' => 'Consignado (en pantalla, «Total productos»)', 'alinear' => 'der', 'ancho' => 6],
                        'retornado'      => ['titulo' => 'Retornado', 'alinear' => 'der', 'ancho' => 6, 'no' => ['pantalla']],
                        'n_retornos'     => ['titulo' => 'N.º retornos', 'nombre' => 'Números de los retornos', 'ancho' => 7, 'no' => ['pantalla']],
                        'facturado'      => ['titulo' => 'Facturado', 'alinear' => 'der', 'ancho' => 6, 'no' => ['pantalla']],
                        'n_facturas'     => ['titulo' => 'N.º facturas', 'nombre' => 'Números de las facturas de venta', 'ancho' => 8, 'no' => ['pantalla']],
                        'cambiado'       => ['titulo' => 'A cambio', 'nombre' => 'Entregado a cambio', 'alinear' => 'der', 'ancho' => 6, 'no' => ['pantalla']],
                        'saldo'          => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 6],
                        'valor_saldo'    => ['titulo' => 'Valor saldo', 'nombre' => 'Valor del saldo (a costo)', 'alinear' => 'der', 'ancho' => 7, 'pantalla' => false, 'excel_def' => false, 'pdf' => false],
                        'estado'         => ['titulo' => 'Estado', 'alinear' => 'centro', 'ancho' => 6, 'no' => ['excel', 'pdf']],
                    ],
                ],
                'CONS_CLIENTE' => [
                    'titulo' => 'Consignaciones · Por cliente', 'auto' => 'L',
                    'columnas' => [
                        'cliente'         => ['titulo' => 'Grupo', 'nombre' => 'Cliente', 'ancho' => 50, 'fija' => true],
                        'consignaciones'  => ['titulo' => 'Consignaciones', 'alinear' => 'centro', 'ancho' => 15],
                        'saldo'           => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 15],
                        'valor_saldo'     => ['titulo' => 'Valor saldo', 'nombre' => 'Valor del saldo (a costo)', 'alinear' => 'der', 'ancho' => 15, 'pantalla' => false, 'pdf' => false],
                    ],
                ],
                'CONS_PRODUCTO' => [
                    'titulo' => 'Consignaciones · Por producto', 'auto' => 'L',
                    'columnas' => [
                        'codigo'          => ['titulo' => 'Código', 'ancho' => 14],
                        'producto'        => ['titulo' => 'Producto', 'ancho' => 44, 'fija' => true],
                        'consignaciones'  => ['titulo' => 'Consignaciones', 'alinear' => 'centro', 'ancho' => 13],
                        'saldo'           => ['titulo' => 'Saldo', 'alinear' => 'der', 'ancho' => 13],
                        'valor_saldo'     => ['titulo' => 'Valor saldo', 'nombre' => 'Valor del saldo (a costo)', 'alinear' => 'der', 'ancho' => 13, 'pantalla' => false, 'pdf' => false],
                    ],
                ],
                // ── Auditoría (solo pantalla: la pestaña no exporta) ────────────────
                'AU_DETALLE' => [
                    'titulo' => 'Auditoría · Discrepancias de stock', 'auto' => 'L',
                    'medios' => ['pantalla'], 'pantalla_txt' => 'Pantalla',
                    'columnas' => [
                        'codigo'     => ['titulo' => 'Código', 'nombre' => 'Código del producto'],
                        'producto'   => ['titulo' => 'Producto', 'fija' => true],
                        'bodega'     => ['titulo' => 'Bodega'],
                        'guardado'   => ['titulo' => 'Guardado', 'nombre' => 'Stock guardado', 'alinear' => 'der'],
                        'real'       => ['titulo' => 'Real (Kardex)', 'nombre' => 'Stock real según el kardex', 'alinear' => 'der'],
                        'diferencia' => ['titulo' => 'Diferencia', 'alinear' => 'der'],
                        'accion'     => ['titulo' => 'Acción', 'nombre' => 'Botón Corregir', 'alinear' => 'centro', 'fija' => true],
                    ],
                ],
            ],
        ],
        // Declaración de IVA (F104): el Resumen 104 es el formulario oficial del SRI (columnas
        // fijas: concepto + bruto/neto/impuesto) y no se personaliza. Lo que sí se elige es qué
        // columnas lleva la hoja «Detalle Casilleros» del Excel (una fila por documento y
        // casillero); la pestaña Detalle de la pantalla es un acordeón y no tiene PDF, por eso
        // la vista solo ofrece el medio Excel (`medios`).
        'modulos/declaracion-iva' => [
            'titulo' => 'Declaración de IVA',
            'icono'  => 'bi-receipt-cutoff',
            'vistas' => [
                'DETALLE' => [
                    'titulo' => 'Detalle de casilleros (Excel)', 'auto' => 'L', 'excel_propio' => true,
                    'medios' => ['excel'],
                    'columnas' => [
                        'origen'          => ['titulo' => 'Origen', 'nombre' => 'Origen (tipo de documento)', 'no' => ['pantalla', 'pdf']],
                        'documento'       => ['titulo' => 'Documento', 'fija' => true, 'no' => ['pantalla', 'pdf']],
                        'fecha'           => ['titulo' => 'Fecha', 'no' => ['pantalla', 'pdf']],
                        'identificacion'  => ['titulo' => 'Identificación', 'no' => ['pantalla', 'pdf']],
                        'entidad'         => ['titulo' => 'Cliente / Proveedor', 'no' => ['pantalla', 'pdf']],
                        'concepto'        => ['titulo' => 'Concepto', 'no' => ['pantalla', 'pdf']],
                        'casillero'       => ['titulo' => 'Casillero', 'fija' => true, 'no' => ['pantalla', 'pdf']],
                        'descripcion'     => ['titulo' => 'Descripción del casillero', 'no' => ['pantalla', 'pdf']],
                        'valor'           => ['titulo' => 'Valor', 'alinear' => 'der', 'fija' => true, 'no' => ['pantalla', 'pdf']],
                        'editado'         => ['titulo' => 'Editado manualmente', 'no' => ['pantalla', 'pdf']],
                        'establecimiento' => ['titulo' => 'Establecimiento (propio)', 'nombre' => 'Establecimiento propio (RUC con varios establecimientos)', 'no' => ['pantalla', 'pdf']],
                    ],
                ],
            ],
        ],
    ];

    /** Ruta tal como está en el catálogo: sin barras al borde y con guion bajo o guion, la que exista. */
    public static function normalizar(string $modulo): string
    {
        $ruta = trim($modulo, '/');
        if (isset(self::CATALOGO[$ruta])) {
            return $ruta;
        }
        foreach ([str_replace('-', '_', $ruta), str_replace('_', '-', $ruta)] as $alt) {
            if (isset(self::CATALOGO[$alt])) {
                return $alt;
            }
        }
        return $ruta;
    }

    /** Definición de un reporte (título, ícono y vistas), o null si no es personalizable. */
    public static function definicion(string $modulo): ?array
    {
        return self::CATALOGO[self::normalizar($modulo)] ?? null;
    }

    /** Vistas del reporte: clave => [titulo, auto, columnas]. */
    public static function vistas(string $modulo): array
    {
        return self::definicion($modulo)['vistas'] ?? [];
    }

    /**
     * Columnas de una vista, en su orden, con todos los atributos ya completos
     * (corto, excel, alinear, ancho, fija, pdf, suma, stat).
     *
     * @return array<string, array<string,mixed>>
     */
    public static function columnas(string $modulo, string $vista): array
    {
        $out = [];
        foreach ((self::vistas($modulo)[$vista]['columnas'] ?? []) as $clave => $def) {
            $out[$clave] = [
                'titulo'  => (string) $def['titulo'],
                'corto'   => (string) ($def['corto'] ?? $def['titulo']),
                'excel'   => (array) ($def['excel'] ?? $def['titulo']),
                'alinear' => (string) ($def['alinear'] ?? 'izq'),
                'ancho'   => (float) ($def['ancho'] ?? 10),
                'nombre'  => (string) ($def['nombre'] ?? $def['titulo']),
                'fija'    => !empty($def['fija']),
                'pantalla' => ($def['pantalla'] ?? true) !== false,
                'excel_def' => ($def['excel_def'] ?? true) !== false,
                'pdf'     => ($def['pdf'] ?? true) !== false,
                'px'      => $def['px'] ?? null,
                'sort'    => $def['sort'] ?? null,
                'tip'     => $def['tip'] ?? null,
                'no'      => (array) ($def['no'] ?? []),
                'suma'    => $def['suma'] ?? null,
                'stat'    => $def['stat'] ?? null,
            ];
        }
        return $out;
    }

    /** Listas de columnas ocultas de la configuración => atributo que da su valor por defecto. */
    public const MEDIOS = ['ocultas' => 'pantalla', 'ocultas_excel' => 'excel_def', 'ocultas_pdf' => 'pdf'];

    /** ¿El Excel de la vista se elige aparte de la pantalla? */
    public static function excelPropio(string $modulo, string $vista): bool
    {
        return !empty(self::vistas($modulo)[$vista]['excel_propio']);
    }

    /**
     * Configuración por defecto de una vista: columnas ocultas en cada medio y orientación
     * automática. Es lo que rige mientras la empresa no personalice la vista.
     */
    public static function configPorDefecto(string $modulo, string $vista): array
    {
        $columnas = self::columnas($modulo, $vista);
        // Oculta por defecto en un medio: la que el catálogo apaga o la que ahí no existe.
        $ocultas  = static fn (string $attr, string $medio): array => array_keys(array_filter(
            $columnas,
            static fn (array $c): bool => !$c[$attr] || in_array($medio, $c['no'], true)
        ));

        return [
            'ocultas'       => $ocultas('pantalla', 'pantalla'),
            'ocultas_excel' => self::excelPropio($modulo, $vista) ? $ocultas('excel_def', 'excel') : [],
            'ocultas_pdf'   => $ocultas('pdf', 'pdf'),
            'orientacion'   => 'auto',
        ];
    }

    /** Medio ('pantalla' | 'excel' | 'pdf') de cada lista de ocultas de la configuración. */
    public const MEDIO_DE = ['ocultas' => 'pantalla', 'ocultas_excel' => 'excel', 'ocultas_pdf' => 'pdf'];

    /** Claves de las columnas que no existen en un medio (siempre ocultas ahí). */
    public static function noDisponibles(string $modulo, string $vista, string $medio): array
    {
        return array_keys(array_filter(self::columnas($modulo, $vista), static fn (array $c): bool => in_array($medio, $c['no'], true)));
    }

    /**
     * Reordena las columnas de un medio: primero las claves de `orden[$medio]` de la vista
     * y luego el resto en el orden del catálogo.
     */
    public static function ordenar(string $modulo, string $vista, string $medio, array $columnas): array
    {
        $primero = (array) (self::vistas($modulo)[$vista]['orden'][$medio] ?? []);
        if (!$primero) {
            return $columnas;
        }
        $out = [];
        foreach ($primero as $clave) {
            if (isset($columnas[$clave])) {
                $out[$clave] = $columnas[$clave];
            }
        }
        return $out + $columnas;
    }

    /**
     * Tamaño de letra (pt) de un listado en PDF según cuántas columnas lleva y la
     * orientación: $base hasta el número de columnas que cabe cómodo, y menos al crecer.
     */
    public static function fuentePdf(int $nCols, bool $horizontal, float $base = 8.0): float
    {
        $comodo = $horizontal ? 12 : 9;
        if ($nCols <= $comodo) {
            return $base;
        }
        return $nCols <= $comodo + 3 ? $base - 1.0 : $base - 1.5;
    }

    /**
     * ¿El usuario en sesión puede personalizar el reporte PARA SÍ MISMO? Todo usuario con
     * sesión: solo puede ocultar más de lo que dejó la empresa (nunca mostrar lo que ella ocultó).
     */
    public static function puedePersonalizar(): bool
    {
        return (int) ($_SESSION['id_usuario'] ?? 0) > 0;
    }

    /** ¿Puede además personalizar el reporte para TODA LA EMPRESA? (niveles 2 y 3) */
    public static function puedePersonalizarEmpresa(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 1) >= self::NIVEL_MINIMO;
    }

    /** Ámbitos de la personalización: lo de cada usuario y lo de toda la empresa. */
    public const AMBITO_USUARIO = 'usuario';
    public const AMBITO_EMPRESA = 'empresa';

    /**
     * Filtros del formulario del reporte que se pueden ocultar, en su orden:
     * clave => ['titulo', 'nombre', 'fija', 'param' => [parámetro => valor cuando está oculto]].
     *
     * @return array<string, array<string,mixed>>
     */
    public static function filtros(string $modulo): array
    {
        $out = [];
        foreach ((self::definicion($modulo)['filtros'] ?? []) as $clave => $def) {
            $out[$clave] = [
                'titulo' => (string) $def['titulo'],
                'nombre' => (string) ($def['nombre'] ?? $def['titulo']),
                'fija'   => !empty($def['fija']),
                'param'  => (array) ($def['param'] ?? []),
            ];
        }
        return $out;
    }

    /**
     * Atributos del contenedor (<div>) de un filtro del formulario: lo marca con su clave y,
     * si la empresa o el usuario lo ocultó, lo esconde. Uso en la vista:
     *   <div<?= ColumnasReporte::filtro($rutaModulo, 'estado') ?>> … </div>
     * Un filtro oculto deja de filtrar: el servidor lo fuerza a su valor por defecto
     * (ReportePersonalizacionService::aplicarFiltrosOcultos()) y public/js/personalizar-reporte.js
     * devuelve sus controles al valor inicial.
     */
    public static function filtro(string $modulo, string $clave): string
    {
        $oculto = in_array(
            $clave,
            \App\Services\modulos\ReportePersonalizacionService::crear()
                ->filtrosOcultos((int) ($_SESSION['id_empresa'] ?? 0), $modulo),
            true
        );
        return ' data-filtro="' . htmlspecialchars($clave, ENT_QUOTES) . '"'
             . ($oculto ? ' data-filtro-oculto="1" hidden' : '');
    }

    /** Clase CSS de alineación de una columna (cabecera y celdas). */
    public static function claseAlinear(string $alinear): string
    {
        return match ($alinear) {
            'der'    => 'text-end',
            'centro' => 'text-center',
            default  => '',
        };
    }

    /**
     * Anchos del PDF en % para las columnas dadas: reparte 100 según el peso de cada una.
     * El último absorbe el redondeo para que la suma sea exactamente 100.
     *
     * @param  array<string,float> $pesos clave => peso
     * @return array<string,float> clave => %
     */
    public static function anchosPdf(array $pesos): array
    {
        $total = array_sum($pesos);
        if ($total <= 0) {
            return [];
        }
        $out  = [];
        $acum = 0.0;
        $ultima = array_key_last($pesos);
        foreach ($pesos as $clave => $peso) {
            $w = $clave === $ultima ? round(100 - $acum, 2) : round($peso / $total * 100, 2);
            $out[$clave] = $w;
            $acum += $w;
        }
        return $out;
    }

    /**
     * Botón «Personalizar» para el card-header de la tarjeta de control. Lo ve todo usuario
     * (para sí mismo); vacío si el módulo no está en el catálogo.
     */
    public static function boton(string $modulo): string
    {
        if (!self::puedePersonalizar() || self::definicion($modulo) === null) {
            return '';
        }
        $titulo = self::puedePersonalizarEmpresa()
            ? 'Personalizar columnas, filtros y orientación del PDF: para ti o para toda la empresa'
            : 'Personalizar para ti: columnas, filtros y orientación del PDF';
        return '<button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.CMG_personalizarReporte()"'
             . ' title="' . $titulo . '">'
             . '<i class="bi bi-sliders me-1"></i>Personalizar</button>';
    }

    /**
     * Ventana de personalización y su JS. Incluir una vez, al final de la vista (fuera de
     * cualquier otro modal). Trae también el JS que neutraliza los filtros ocultos.
     */
    public static function modal(string $modulo): string
    {
        $def = self::definicion($modulo);
        if (!self::puedePersonalizar() || $def === null) {
            return '';
        }
        $rutaModulo   = self::normalizar($modulo);
        $puedeEmpresa = self::puedePersonalizarEmpresa();
        ob_start();
        require MVC_APP . '/views/partials/modal_personalizar_reporte.php';
        return (string) ob_get_clean();
    }
}
