<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogo de lo que una empresa puede personalizar en el PDF de sus documentos
 * (Plantillas PDF → Personalizar…) y sus valores
 * por defecto. Lo que cambia de un documento a otro está en TIPOS; el resto es común.
 *
 * Los valores por defecto reproducen EXACTAMENTE el diseño estándar: una empresa sin
 * nada guardado imprime el documento de siempre (tools/test_personalizar_documentos.php
 * lo comprueba). Lo que exige el SRI no está en el catálogo como ocultable: se imprime
 * siempre.
 */
final class PersonalizacionDocumento
{
    public const MODELOS = ['clasico' => 'Clásico', 'moderno' => 'Moderno', 'compacto' => 'Compacto', 'franja' => 'Con franja'];

    /** Azul de los modelos que siempre llevan color, cuando la empresa no eligió. */
    private const AZUL = '#1f4e79';

    private const COLUMNAS_SRI = [
        'codp' => ['titulo' => 'Cod. Principal',    'fija' => true],
        'coda' => ['titulo' => 'Cod. Auxiliar',     'fija' => false],
        'cant' => ['titulo' => 'Cantidad',          'fija' => true],
        'desc' => ['titulo' => 'Descripción',       'fija' => true],
        'deta' => ['titulo' => 'Detalle Adicional', 'fija' => false],
        'pu'   => ['titulo' => 'Precio Unitario',   'fija' => true],
        'dcto' => ['titulo' => 'Descuento',         'fija' => false, 'si_hay' => 'descuento'],
        'ptot' => ['titulo' => 'Precio Total',      'fija' => true],
    ];

    private const NOTA_COLUMNAS_SRI = 'El código auxiliar y el detalle adicional solo salen si algún ítem los tiene; el descuento sale siempre que el documento tenga alguno.';

    private const AYUDA_MODELOS_SRI = [
        'clasico'  => 'El diseño de siempre, con todos los recuadros.',
        'moderno'  => 'Solo líneas horizontales suaves y títulos de color.',
        'compacto' => 'Letra más pequeña: entran más ítems por hoja.',
        'franja'   => 'Recuadros y una franja de color en cada hoja.',
    ];

    private const FIRMAS_ENTREGA = [
        'ninguna' => ['Sin firmas', []],
        'recibi'  => ['Recibí conforme', ['Recibí conforme']],
        'ambas'   => ['Entregué y recibí conforme', ['Entregué conforme', 'Recibí conforme']],
    ];

    /**
     * Documentos personalizables (clave = tipo de Plantillas PDF).
     *  - url: acción de PlantillasPdfController que abre su pantalla.
     *  - colores: color de cada modelo cuando la empresa no eligió (sin él = grises).
     *  - logo_posicion: la del diseño estándar.
     *  - columnas: de la tabla de ítems; `fija` = no se puede ocultar; `si_hay` = campo de la línea
     *    que, si tiene valor en alguna, obliga a mostrarla aunque esté oculta.
     *  - datos: clave => [título, visible por defecto].
     *  - firmas: clave => [título, rótulos bajo cada línea].
     *  - cuadros: los de CUADROS_PIE que se pueden ordenar (vacío = no se ordenan).
     *  - totales: tiene un cuadro de totales que se puede cambiar de lado y de ancho.
     *  - margen: lateral, en mm (10 si no se indica).
     *  - info_fija: su información adicional no tiene filas que se puedan quitar.
     */
    public const TIPOS = [
        'factura_venta' => [
            'titulo' => 'Factura', 'articulo' => 'la factura', 'plural' => 'las facturas de venta',
            'url' => 'personalizar-factura', 'xml' => true,
            'cuadros' => ['info', 'observaciones', 'pago'], 'totales' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => self::COLUMNAS_SRI, 'nota_columnas' => self::NOTA_COLUMNAS_SRI,
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'cliente_telefono' => ['Teléfono del cliente', true],
                'cliente_correo'   => ['Correo del cliente', true],
                'cliente_direccion' => ['Dirección del cliente', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'clave_barras'     => ['Número bajo el código de barras', true],
                'guia_vacia'       => ['Guía de remisión, aunque esté vacía', true],
                'totales_cero'     => ['Totales en cero (no objeto, exento, ICE)', true],
                'descuento_cero'   => ['Totales de descuento, aunque no haya descuento', true],
                'plazo_contado'    => ['Días Crédito y Plazo en ventas de contado', true],
                'info_vendedor'    => ['Vendedor, en la información adicional', true],
                'info_cajero'      => ['Cajero, en la información adicional', true],
                'observaciones'    => ['Observaciones', true],
                'leyenda'          => ['Leyenda del establecimiento', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'proforma' => [
            'titulo' => 'Proforma', 'articulo' => 'la proforma', 'plural' => 'las proformas',
            'url' => 'personalizar-proforma', 'xml' => false,
            'cuadros' => [], 'totales' => true, 'margen' => 14,
            'modelos' => [
                'clasico'  => 'El diseño de siempre, con fondos de color.',
                'moderno'  => 'Fondo blanco: líneas y títulos de color.',
                'compacto' => 'Letra más pequeña: entran más ítems por hoja.',
                'franja'   => 'El de siempre con una franja de color en cada hoja.',
            ],
            'colores' => ['clasico' => self::AZUL, 'moderno' => self::AZUL, 'compacto' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'L',
            'columnas' => [
                'codp' => ['titulo' => 'CÓDIGO',      'fija' => false],
                'desc' => ['titulo' => 'DESCRIPCIÓN', 'fija' => true],
                'cant' => ['titulo' => 'CANT.',       'fija' => true],
                'pu'   => ['titulo' => 'P. UNIT.',    'fija' => true],
                'dcto' => ['titulo' => 'DESC.',       'fija' => false, 'si_hay' => 'descuento'],
                'iva'  => ['titulo' => 'IVA',         'fija' => false],
                'ptot' => ['titulo' => 'SUBTOTAL',    'fija' => true],
            ],
            'nota_columnas' => 'El descuento sale siempre que la proforma tenga alguno. El IVA se ve también en los totales.',
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'cliente_correo'   => ['Correo del cliente', true],
                'validez'          => ['Fecha «Válida hasta»', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'descuento_cero'   => ['Descuento en los totales, aunque no haya', true],
                'observaciones'    => ['Observaciones', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => [
                'ninguna' => ['Sin firmas', []],
                'recibi'  => ['Aceptado por el cliente', ['Aceptado por el cliente']],
                'ambas'   => ['Elaborado por y aceptado por el cliente', ['Elaborado por', 'Aceptado por el cliente']],
            ],
        ],
        'nota_credito' => [
            'titulo' => 'Nota de crédito', 'articulo' => 'la nota de crédito', 'plural' => 'las notas de crédito',
            'url' => 'personalizar-nota-credito', 'xml' => true,
            'cuadros' => ['info', 'observaciones'], 'totales' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => self::COLUMNAS_SRI, 'nota_columnas' => self::NOTA_COLUMNAS_SRI,
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'cliente_direccion' => ['Dirección del cliente', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'clave_barras'     => ['Número bajo el código de barras', true],
                'totales_cero'     => ['Totales en cero (no objeto, exento, ICE)', true],
                'descuento_cero'   => ['Totales de descuento, aunque no haya descuento', true],
                'observaciones'    => ['Observaciones', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'recibo_venta' => [
            'titulo' => 'Recibo de venta', 'articulo' => 'el recibo de venta', 'plural' => 'los recibos de venta',
            'url' => 'personalizar-recibo', 'xml' => false,
            'cuadros' => ['info', 'observaciones', 'pago'], 'totales' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => [
                'codp' => ['titulo' => 'Cod. Principal',      'fija' => false],
                'coda' => ['titulo' => 'Cod. Auxiliar',       'fija' => false],
                'cant' => ['titulo' => 'Cantidad',            'fija' => true],
                'desc' => ['titulo' => 'Descripción',         'fija' => true],
                'deta' => ['titulo' => 'Detalle Adicional',   'fija' => false],
                'pu'   => ['titulo' => 'Precio Unitario',     'fija' => true],
                'sub'  => ['titulo' => 'Subsidio',            'fija' => true],
                'pss'  => ['titulo' => 'Precio sin Subsidio', 'fija' => true],
                'dcto' => ['titulo' => 'Descuento',           'fija' => false, 'si_hay' => 'descuento'],
                'ptot' => ['titulo' => 'Precio Total',        'fija' => true],
            ],
            'nota_columnas' => 'Las dos columnas de subsidio solo salen si algún ítem lo tiene; el descuento, aunque lo oculte, sale siempre que el recibo tenga alguno.',
            'datos' => [
                'cliente_direccion' => ['Dirección del cliente', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'impuestos'     => ['Etiqueta «Con impuestos / Sin impuestos»', true],
                'placa_vacia'   => ['Placa, aunque esté vacía', true],
                'guia_vacia'    => ['Guía de remisión, aunque esté vacía', true],
                'totales_cero'  => ['Totales en cero (no objeto, exento, ICE, propina)', true],
                'descuento_cero'   => ['Totales de descuento, aunque no haya descuento', true],
                'plazo_contado'    => ['Días Crédito y Plazo en ventas de contado', true],
                'observaciones' => ['Observaciones', true],
                'leyenda'       => ['Leyenda del establecimiento', true],
                'numero_pagina' => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'liquidacion_compra' => [
            'titulo' => 'Liquidación de compra', 'articulo' => 'la liquidación de compra', 'plural' => 'las liquidaciones de compra',
            'url' => 'personalizar-liquidacion', 'xml' => true,
            'cuadros' => ['info', 'observaciones', 'pago'], 'totales' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => [
                'codp' => ['titulo' => 'CÓDIGO',         'fija' => true],
                'desc' => ['titulo' => 'DESCRIPCIÓN',    'fija' => true],
                'deta' => ['titulo' => 'DET. ADICIONAL', 'fija' => false],
                'cant' => ['titulo' => 'CANT.',          'fija' => true],
                'pu'   => ['titulo' => 'P. UNIT.',       'fija' => true],
                'dcto' => ['titulo' => 'DESC.',          'fija' => false, 'si_hay' => 'descuento'],
                'ptot' => ['titulo' => 'SUBTOTAL',       'fija' => true],
            ],
            'nota_columnas' => 'El detalle adicional solo sale si algún ítem lo tiene; el descuento sale siempre que la liquidación tenga alguno.',
            'datos' => [
                'empresa_correo'      => ['Correo de la empresa', true],
                'empresa_telefono'    => ['Teléfono de la empresa', true],
                'proveedor_direccion' => ['Dirección del proveedor', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'clave_barras'     => ['Número bajo el código de barras', true],
                'descuento_cero'   => ['Totales de descuento, aunque no haya descuento', true],
                'plazo_contado'    => ['Días Crédito y Plazo en compras de contado', true],
                'observaciones'       => ['Observaciones', true],
                'numero_pagina'       => ['Número de página', false],
            ],
            'firmas' => [
                'ninguna' => ['Sin firmas', []],
                'recibi'  => ['Firma del proveedor', ['Firma del proveedor']],
                'ambas'   => ['Firmas de la empresa y del proveedor', ['Por la empresa', 'Firma del proveedor']],
            ],
        ],
        'retencion_compra' => [
            'titulo' => 'Retención en compras', 'articulo' => 'la retención en compras', 'plural' => 'las retenciones en compras',
            'url' => 'personalizar-retencion', 'xml' => true,
            'cuadros' => [], 'totales' => true, 'info_fija' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => [
                'imp'   => ['titulo' => 'IMPUESTO',    'fija' => true],
                'cod'   => ['titulo' => 'CÓDIGO',      'fija' => true],
                'desc'  => ['titulo' => 'CONCEPTO',    'fija' => true],
                'base'  => ['titulo' => 'BASE IMPON.', 'fija' => true],
                'porc'  => ['titulo' => '%',           'fija' => true],
                'valor' => ['titulo' => 'VALOR RET.',  'fija' => true],
            ],
            'nota_columnas' => 'En la retención todas lo son: puede cambiar su título y su orden.',
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'clave_barras'     => ['Número bajo el código de barras', true],
                'totales_cero'     => ['Totales en cero (renta o IVA)', true],
                'observaciones'    => ['Observaciones', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => [
                'ninguna' => ['Sin firmas', []],
                'recibi'  => ['Recibí conforme', ['Recibí conforme']],
                'ambas'   => ['Agente de retención y sujeto retenido', ['Agente de retención', 'Sujeto retenido']],
            ],
        ],
        'guia_remision' => [
            'titulo' => 'Guía de remisión', 'articulo' => 'la guía de remisión', 'plural' => 'las guías de remisión',
            'url' => 'personalizar-guia', 'xml' => true,
            'cuadros' => ['info', 'observaciones'], 'totales' => false,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => [
                'codp' => ['titulo' => 'Cod. Principal', 'fija' => true],
                'coda' => ['titulo' => 'Cod. Auxiliar',  'fija' => false],
                'cant' => ['titulo' => 'Cantidad',       'fija' => true],
                'desc' => ['titulo' => 'Descripción',    'fija' => true],
            ],
            'nota_columnas' => 'La descripción ocupa el espacio de la columna que oculte.',
            'datos' => [
                'transportista_correo' => ['Correo del transportista', true],
                'destino_vacio'        => ['Código de establecimiento de destino, aunque esté vacío', true],
                'nombre_comercial' => ['Nombre comercial', true],
                'sin_logo'         => ['Aviso «SIN LOGO» si la empresa no tiene logo', true],
                'clave_barras'     => ['Número bajo el código de barras', true],
                'observaciones'        => ['Observaciones', true],
                'leyenda'              => ['Leyenda del establecimiento', true],
                'numero_pagina'        => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA + [
                'transporte' => ['Transportista y destinatario', ['Transportista', 'Destinatario']],
            ],
        ],
    ];

    /** Solo fuentes incluidas en TCPDF (no hay que incrustar nada). */
    public const FUENTES = ['helvetica' => 'Arial / Helvetica', 'times' => 'Times'];

    /** Parte del alto del encabezado que ocupa el logo. */
    public const LOGO_TAMANOS = [
        'pequeno' => ['titulo' => 'Pequeño', 'parte' => 0.28],
        'normal'  => ['titulo' => 'Normal',  'parte' => 0.40],
        'grande'  => ['titulo' => 'Grande',  'parte' => 0.52],
    ];

    public const LOGO_POSICIONES = ['L' => 'Izquierda', 'C' => 'Centro', 'R' => 'Derecha'];

    /** Hojas (formato y orientación de TCPDF; ancho en mm). Los márgenes laterales son de 10 mm. */
    public const HOJAS = [
        'a4'            => ['titulo' => 'A4 (210 × 297 mm)',                    'formato' => 'A4',         'orientacion' => 'P', 'ancho' => 210.0],
        'carta'         => ['titulo' => 'Carta (216 × 279 mm)',                 'formato' => [216, 279],   'orientacion' => 'P', 'ancho' => 216.0],
        'oficio'        => ['titulo' => 'Oficio (216 × 330 mm)',                'formato' => [216, 330],   'orientacion' => 'P', 'ancho' => 216.0],
        'media'         => ['titulo' => 'Media hoja A5 horizontal (210 × 148 mm)', 'formato' => [148, 210], 'orientacion' => 'L', 'ancho' => 210.0],
        'a4_horizontal' => ['titulo' => 'A4 horizontal (297 × 210 mm)',         'formato' => 'A4',         'orientacion' => 'L', 'ancho' => 297.0],
    ];

    /** Tamaño de la letra de los ítems, los datos del cliente y el pie. */
    public const LETRAS = [
        'pequena' => ['titulo' => 'Pequeña', 'factor' => 0.88],
        'normal'  => ['titulo' => 'Normal',  'factor' => 1.0],
        'grande'  => ['titulo' => 'Grande',  'factor' => 1.1],
    ];

    /** Distribución de los cuadros. */
    public const LADOS_EMPRESA  = ['L' => 'Empresa a la izquierda', 'R' => 'Empresa a la derecha'];
    public const LADOS_TOTALES  = ['R' => 'Totales a la derecha', 'L' => 'Totales a la izquierda'];
    /** Ancho del cuadro de la empresa y del de totales, en mm; el cuadro vecino toma el resto. */
    public const ANCHOS_ENCABEZADO = [
        'normal'  => ['titulo' => 'Normal',                        'mm' => 85.0],
        'empresa' => ['titulo' => 'Más ancho el de la empresa',    'mm' => 100.0],
        'factura' => ['titulo' => 'Más ancho el del documento',    'mm' => 75.0],
    ];
    public const ANCHOS_TOTALES = [
        'normal'  => ['titulo' => 'Normal',             'mm' => 74.0],
        'totales' => ['titulo' => 'Más ancho',   'mm' => 95.0],
        'info'    => ['titulo' => 'Más angosto', 'mm' => 66.0],
    ];
    /** Cuadros que se pueden ordenar, en el orden estándar. */
    public const CUADROS_PIE   = ['info' => 'Información Adicional', 'observaciones' => 'Observaciones', 'pago' => 'Forma de pago'];
    public const CUADROS_FINAL = ['leyenda' => 'Leyenda del establecimiento', 'textos' => 'Textos propios', 'qr' => 'Código QR', 'firmas' => 'Firmas'];

    /** Ancho elegido de una columna, en mm; la Descripción toma siempre lo que sobra. */
    public const COLUMNA_MIN      = 10;
    public const COLUMNA_MAX      = 80;
    public const DESCRIPCION_MIN  = 28;

    public const LARGO_OCULTAR    = 300;
    public const MAX_TEXTOS       = 3;
    public const LARGO_TITULO     = 80;
    public const LARGO_MENSAJE    = 1000;
    public const LARGO_COLUMNA    = 20;
    public const LARGO_QR         = 300;
    public const LARGO_QR_TEXTO   = 200;

    /** Cuadros que se ordenan junto a los totales: clave => título. */
    public static function cuadrosPie(string $tipo): array
    {
        return array_intersect_key(self::CUADROS_PIE, array_flip(self::TIPOS[$tipo]['cuadros']));
    }

    /** Bloques que se ordenan al final: la leyenda, solo en los documentos que la imprimen. */
    public static function cuadrosFinal(string $tipo): array
    {
        return isset(self::TIPOS[$tipo]['datos']['leyenda']) ? self::CUADROS_FINAL : array_diff_key(self::CUADROS_FINAL, ['leyenda' => 1]);
    }

    /** Ancho útil de la hoja, sin los márgenes. */
    public static function anchoUtil(string $tipo, string $hoja): float
    {
        return self::HOJAS[$hoja]['ancho'] - 2 * (self::TIPOS[$tipo]['margen'] ?? 10);
    }

    /** Conceptos escritos en «no imprimir», separados por comas o líneas. */
    public static function conceptosOcultos(string $lista): array
    {
        return array_values(array_filter(array_map(self::concepto(...), preg_split('/[,;\n]+/u', $lista) ?: [])));
    }

    /** Nombre de un concepto para comparar: sin tildes, mayúsculas ni dos puntos. */
    public static function concepto(string $nombre): string
    {
        $n = strtr(mb_strtolower(trim($nombre), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        return trim(preg_replace('/\s+/u', ' ', $n) ?? '', ' :');
    }

    /** Diseño estándar del documento. */
    public static function defecto(string $tipo): array
    {
        $doc      = self::TIPOS[$tipo];
        $columnas = [];
        foreach ($doc['columnas'] as $clave => $c) {
            $columnas[] = ['clave' => $clave, 'visible' => true, 'titulo' => $c['titulo'], 'ancho' => 0];
        }
        return [
            'modelo'        => 'clasico',
            'color'         => '',
            'fuente'        => 'helvetica',
            'logo_tamano'   => 'normal',
            'logo_posicion' => $doc['logo_posicion'],
            'columnas'      => $columnas,
            'datos'         => array_map(static fn (array $d): bool => $d[1], $doc['datos']),
            'textos'        => [],
            'qr'            => ['contenido' => '', 'texto' => ''],
            'firmas'        => 'ninguna',
            'hoja'          => 'a4',
            'letra'         => 'normal',
            'ocultar_info'  => '',
            'lado_empresa'  => 'L',
            'ancho_encabezado' => 'normal',
            'lado_totales'  => 'R',
            'ancho_totales' => 'normal',
            'orden_pie'     => array_keys(self::cuadrosPie($tipo)),
            'orden_final'   => array_keys(self::cuadrosFinal($tipo)),
        ];
    }

    /**
     * Configuración completa y segura a partir de lo guardado: lo que falta o no es válido
     * toma el valor estándar y las claves desconocidas se ignoran. Nunca lanza: un dato raro
     * en la base no puede impedir que se imprima un documento.
     */
    public static function normalizar(string $tipo, array $c): array
    {
        $doc    = self::TIPOS[$tipo];
        $d      = self::defecto($tipo);
        $texto  = static fn ($v, int $max): string => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max, 'UTF-8') : '';
        $opcion = static fn ($v, array $lista, string $def): string => is_scalar($v) && isset($lista[(string) $v]) ? (string) $v : $def;

        $color = strtolower($texto($c['color'] ?? '', 7));
        $out = [
            'modelo'        => $opcion($c['modelo'] ?? null, self::MODELOS, $d['modelo']),
            'color'         => preg_match('/^#[0-9a-f]{6}$/', $color) ? $color : '',
            'fuente'        => $opcion($c['fuente'] ?? null, self::FUENTES, $d['fuente']),
            'logo_tamano'   => $opcion($c['logo_tamano'] ?? null, self::LOGO_TAMANOS, $d['logo_tamano']),
            'logo_posicion' => $opcion($c['logo_posicion'] ?? null, self::LOGO_POSICIONES, $d['logo_posicion']),
            'columnas'      => [],
            'datos'         => $d['datos'],
            'textos'        => [],
            'qr'            => ['contenido' => '', 'texto' => ''],
            'firmas'        => $opcion($c['firmas'] ?? null, $doc['firmas'], $d['firmas']),
        ];

        // Columnas en el orden guardado; las que falten van al final, visibles.
        $vistas = [];
        foreach (is_array($c['columnas'] ?? null) ? $c['columnas'] : [] as $col) {
            $clave = is_array($col) && is_scalar($col['clave'] ?? null) ? (string) $col['clave'] : '';
            if (!isset($doc['columnas'][$clave]) || isset($vistas[$clave])) {
                continue;
            }
            $titulo = $texto($col['titulo'] ?? '', self::LARGO_COLUMNA);
            $vistas[$clave] = [
                'clave'   => $clave,
                'visible' => $doc['columnas'][$clave]['fija'] || !empty($col['visible']),
                'titulo'  => $titulo !== '' ? $titulo : $doc['columnas'][$clave]['titulo'],
            ];
            $mm = is_numeric($col['ancho'] ?? null) ? (int) round((float) $col['ancho']) : 0;
            $vistas[$clave]['ancho'] = $mm > 0 && $clave !== 'desc' ? max(self::COLUMNA_MIN, min(self::COLUMNA_MAX, $mm)) : 0;
        }
        foreach ($d['columnas'] as $col) {
            $vistas[$col['clave']] ??= $col;
        }
        $out['columnas'] = array_values($vistas);

        foreach (is_array($c['datos'] ?? null) ? $c['datos'] : [] as $k => $v) {
            if (isset($doc['datos'][$k])) {
                $out['datos'][$k] = (bool) $v;
            }
        }

        foreach (is_array($c['textos'] ?? null) ? $c['textos'] : [] as $t) {
            if (!is_array($t) || count($out['textos']) >= self::MAX_TEXTOS) {
                continue;
            }
            $fila = [
                'titulo'  => $texto($t['titulo'] ?? '', self::LARGO_TITULO),
                'mensaje' => $texto(str_replace("\r", '', is_scalar($t['mensaje'] ?? '') ? (string) ($t['mensaje'] ?? '') : ''), self::LARGO_MENSAJE),
            ];
            if ($fila['titulo'] !== '' || $fila['mensaje'] !== '') {
                $out['textos'][] = $fila;
            }
        }

        if (is_array($c['qr'] ?? null)) {
            $out['qr'] = [
                'contenido' => $texto($c['qr']['contenido'] ?? '', self::LARGO_QR),
                'texto'     => $texto($c['qr']['texto'] ?? '', self::LARGO_QR_TEXTO),
            ];
        }
        $out['hoja']         = $opcion($c['hoja'] ?? null, self::HOJAS, $d['hoja']);
        $out['letra']        = $opcion($c['letra'] ?? null, self::LETRAS, $d['letra']);
        $out['ocultar_info'] = $texto($c['ocultar_info'] ?? '', self::LARGO_OCULTAR);
        $out['lado_empresa']     = $opcion($c['lado_empresa'] ?? null, self::LADOS_EMPRESA, $d['lado_empresa']);
        $out['ancho_encabezado'] = $opcion($c['ancho_encabezado'] ?? null, self::ANCHOS_ENCABEZADO, $d['ancho_encabezado']);
        $out['lado_totales']     = $opcion($c['lado_totales'] ?? null, self::LADOS_TOTALES, $d['lado_totales']);
        $out['ancho_totales']    = $opcion($c['ancho_totales'] ?? null, self::ANCHOS_TOTALES, $d['ancho_totales']);
        $out['orden_pie']        = self::orden($c['orden_pie'] ?? null, self::cuadrosPie($tipo));
        $out['orden_final']      = self::orden($c['orden_final'] ?? null, self::cuadrosFinal($tipo));
        return $out;
    }

    /** Todos los cuadros, una vez cada uno: primero los guardados y luego los que falten. */
    private static function orden($guardado, array $cuadros): array
    {
        $validos = array_filter(is_array($guardado) ? $guardado : [], static fn ($k): bool => is_string($k) && isset($cuadros[$k]));
        return array_values(array_unique([...array_values($validos), ...array_keys($cuadros)]));
    }

    /** Color de acento que rige ('' = grises estándar). */
    public static function colorVigente(string $tipo, array $config): string
    {
        return $config['color'] !== '' ? $config['color'] : (self::TIPOS[$tipo]['colores'][$config['modelo']] ?? '');
    }
}
