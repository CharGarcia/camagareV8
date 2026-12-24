<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogo de «acciones especiales» por módulo: lo que no se puede revertir o es
 * reservado (p. ej. ver el costo de la nómina) y que, por eso, un usuario de nivel 1
 * solo puede hacer si un administrador se las habilita en /config/permisos-modulos (tarjeta
 * «Acciones especiales — {módulo}»). El nivel 2 puede por defecto (con el permiso
 * del submódulo), salvo que un superadministrador se la quite en esa misma tarjeta;
 * el nivel 3 puede siempre.
 *
 * Es la única fuente de verdad de qué acciones existen: la tarjeta las lista
 * desde aquí y las Rules rechazan cualquier clave que no esté aquí. Quién puede
 * se resuelve SIEMPRE con AccionesModuloService::puede().
 *
 * Para sumar otra acción o módulo: agregar su entrada aquí (ruta MVC como clave)
 * y llamar puede() en el Service que la ejecuta. La tarjeta aparece sola. `nota` y
 * `requiere` (opcionales, del módulo) cambian el texto de la tarjeta.
 *
 * Al revés que PestanasModulo: se guardan las acciones HABILITADAS en
 * `usuarios_acciones_permitidas` (database/2026-12-21_usuarios_acciones_permitidas.sql);
 * sin filas, el usuario de nivel 1 no puede. Lo que se le quita a un administrador
 * (nivel 2) va en la misma tabla con la clave de claveBloqueo(): sin filas, puede.
 */
final class AccionesModulo
{
    /** Anular un comprobante en el portal del SRI (docs/diseno/anulacion-sri-fase1.md). */
    public const ANULAR_SRI = 'anular_sri';

    /** Ver la pestaña Nómina de Pronósticos (al revés que las demás pestañas, nace oculta). */
    public const VER_NOMINA = 'ver_nomina';

    /** Prefijo de la clave con que se guarda una acción QUITADA a un administrador (nivel 2). */
    private const PREFIJO_BLOQUEO = 'bloqueo:';

    /** @var array<string, array{titulo:string, icono:string, nota?:string, requiere?:string, acciones: array<string, array{titulo:string, icono:string, descripcion:string}>}> */
    public const CATALOGO = [
        // Clave = getRutaModulo() del controlador (con guión, como en submodulos_menu).
        'modulos/factura-venta' => [
            'titulo'   => 'Factura de venta',
            'icono'    => 'bi-receipt',
            'acciones' => [
                self::ANULAR_SRI => [
                    'titulo'      => 'Anular en el SRI',
                    'icono'       => 'bi-slash-circle',
                    'descripcion' => 'Al pulsar Anular en una factura autorizada, el sistema la anula primero en el portal del SRI y luego aquí. No se puede revertir.',
                ],
            ],
        ],
        'modulos/liquidacion-compra' => [
            'titulo'   => 'Liquidación de compra',
            'icono'    => 'bi-file-earmark-text',
            'acciones' => [
                self::ANULAR_SRI => [
                    'titulo'      => 'Anular en el SRI',
                    'icono'       => 'bi-slash-circle',
                    'descripcion' => 'Al pulsar Anular en una liquidación autorizada, el sistema la anula primero en el portal del SRI y luego aquí. No se puede revertir.',
                ],
            ],
        ],
        'modulos/notas_credito' => [
            'titulo'   => 'Notas de crédito',
            'icono'    => 'bi-file-earmark-minus',
            'acciones' => [
                self::ANULAR_SRI => [
                    'titulo'      => 'Anular en el SRI',
                    'icono'       => 'bi-slash-circle',
                    'descripcion' => 'Al pulsar Anular en una nota de crédito autorizada, el sistema pide la anulación en el portal del SRI; cuando el cliente la acepta y el SRI la marca ANULADA, se anula aquí. No se puede revertir.',
                ],
            ],
        ],
        'modulos/retenciones_compras' => [
            'titulo'   => 'Retenciones de compras',
            'icono'    => 'bi-file-earmark-check',
            'acciones' => [
                self::ANULAR_SRI => [
                    'titulo'      => 'Anular en el SRI',
                    'icono'       => 'bi-slash-circle',
                    'descripcion' => 'Al pulsar Anular en una retención autorizada, el sistema pide la anulación en el portal del SRI; cuando el proveedor la acepta y el SRI la marca ANULADA, se anula aquí. No se puede revertir.',
                ],
            ],
        ],
        'modulos/factura-reembolso' => [
            'titulo'   => 'Factura de reembolso',
            'icono'    => 'bi-receipt-cutoff',
            'acciones' => [
                self::ANULAR_SRI => [
                    'titulo'      => 'Anular en el SRI',
                    'icono'       => 'bi-slash-circle',
                    'descripcion' => 'Al pulsar Anular en una factura de reembolso autorizada, el sistema la anula primero en el portal del SRI y luego aquí. No se puede revertir.',
                ],
            ],
        ],
        'modulos/pronosticos' => [
            'titulo'   => 'Pronósticos',
            'icono'    => 'bi-graph-up',
            'nota'     => 'Muestra información reservada de la empresa.',
            'requiere' => 'Acceso total',
            'acciones' => [
                self::VER_NOMINA => [
                    'titulo'      => 'Ver la pestaña Nómina',
                    'icono'       => 'bi-person-vcard',
                    'descripcion' => 'Muestra cuánto cuesta la nómina cada mes, los décimos por pagar y qué parte de la venta representa. Solo totales: no muestra el sueldo de cada persona.',
                ],
            ],
        ],
    ];

    /** Todos los módulos con acciones especiales, en el orden de sus tarjetas. */
    public static function catalogo(): array
    {
        return self::CATALOGO;
    }

    /** Definición de un módulo (título, ícono y acciones), o null si no tiene. */
    public static function definicion(string $modulo): ?array
    {
        return self::CATALOGO[$modulo] ?? null;
    }

    /** @return array<string, array{titulo:string, icono:string, descripcion:string}> */
    public static function acciones(string $modulo): array
    {
        return self::CATALOGO[$modulo]['acciones'] ?? [];
    }

    /** Clave con que se guarda en la tabla que un administrador (nivel 2) NO puede hacer la acción. */
    public static function claveBloqueo(string $accion): string
    {
        return self::PREFIJO_BLOQUEO . $accion;
    }

    public static function existe(string $modulo, string $accion): bool
    {
        return isset(self::CATALOGO[$modulo]['acciones'][$accion]);
    }
}
