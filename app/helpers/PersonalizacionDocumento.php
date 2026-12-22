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
     */
    public const TIPOS = [
        'factura_venta' => [
            'titulo' => 'Factura', 'articulo' => 'la factura', 'plural' => 'las facturas de venta',
            'url' => 'personalizar-factura', 'xml' => true,
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => self::COLUMNAS_SRI, 'nota_columnas' => self::NOTA_COLUMNAS_SRI,
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'cliente_telefono' => ['Teléfono del cliente', true],
                'cliente_correo'   => ['Correo del cliente', true],
                'guia_vacia'       => ['Guía de remisión, aunque esté vacía', true],
                'totales_cero'     => ['Totales en cero (no objeto, exento, ICE)', true],
                'observaciones'    => ['Observaciones', true],
                'leyenda'          => ['Leyenda del establecimiento', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'proforma' => [
            'titulo' => 'Proforma', 'articulo' => 'la proforma', 'plural' => 'las proformas',
            'url' => 'personalizar-proforma', 'xml' => false,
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
            'modelos' => self::AYUDA_MODELOS_SRI,
            'colores' => ['moderno' => self::AZUL, 'franja' => self::AZUL],
            'logo_posicion' => 'C',
            'columnas' => self::COLUMNAS_SRI, 'nota_columnas' => self::NOTA_COLUMNAS_SRI,
            'datos' => [
                'empresa_correo'   => ['Correo de la empresa', true],
                'empresa_telefono' => ['Teléfono de la empresa', true],
                'totales_cero'     => ['Totales en cero (no objeto, exento, ICE)', true],
                'observaciones'    => ['Observaciones', true],
                'numero_pagina'    => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'recibo_venta' => [
            'titulo' => 'Recibo de venta', 'articulo' => 'el recibo de venta', 'plural' => 'los recibos de venta',
            'url' => 'personalizar-recibo', 'xml' => false,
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
                'impuestos'     => ['Etiqueta «Con impuestos / Sin impuestos»', true],
                'placa_vacia'   => ['Placa, aunque esté vacía', true],
                'guia_vacia'    => ['Guía de remisión, aunque esté vacía', true],
                'totales_cero'  => ['Totales en cero (no objeto, exento, ICE, propina)', true],
                'observaciones' => ['Observaciones', true],
                'leyenda'       => ['Leyenda del establecimiento', true],
                'numero_pagina' => ['Número de página', false],
            ],
            'firmas' => self::FIRMAS_ENTREGA,
        ],
        'liquidacion_compra' => [
            'titulo' => 'Liquidación de compra', 'articulo' => 'la liquidación de compra', 'plural' => 'las liquidaciones de compra',
            'url' => 'personalizar-liquidacion', 'xml' => true,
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

    public const MAX_TEXTOS       = 3;
    public const LARGO_TITULO     = 80;
    public const LARGO_MENSAJE    = 1000;
    public const LARGO_COLUMNA    = 20;
    public const LARGO_QR         = 300;
    public const LARGO_QR_TEXTO   = 200;

    /** Diseño estándar del documento. */
    public static function defecto(string $tipo): array
    {
        $doc      = self::TIPOS[$tipo];
        $columnas = [];
        foreach ($doc['columnas'] as $clave => $c) {
            $columnas[] = ['clave' => $clave, 'visible' => true, 'titulo' => $c['titulo']];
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
        return $out;
    }

    /** Color de acento que rige ('' = grises estándar). */
    public static function colorVigente(string $tipo, array $config): string
    {
        return $config['color'] !== '' ? $config['color'] : (self::TIPOS[$tipo]['colores'][$config['modelo']] ?? '');
    }
}
