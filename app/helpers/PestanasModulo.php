<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogo de módulos cuyas pestañas se pueden mostrar u ocultar por usuario
 * desde /config/permisos-modulos (tarjeta "Pestañas que puede ver").
 *
 * Es la única fuente de verdad de qué pestañas tiene cada módulo configurable:
 * la tarjeta de permisos las lista desde aquí, el módulo dibuja su barra de
 * pestañas desde aquí y las Rules rechazan cualquier clave que no esté aquí.
 *
 * Para habilitar otro módulo (reporte u otro con pestañas): agregar su entrada
 * al CATALOGO con la ruta MVC como clave; en su controlador, resolver las
 * pestañas con PestanasModuloService::visibles() y proteger cada acción de
 * pestaña con ese mismo resultado (ver ReporteInventariosController::
 * pestanasPermitidas() y requirePestana()); en su vista, dibujar la barra con
 * PestanasModulo::pestanas($rutaModulo). La tarjeta en permisos-modulos aparece
 * sola. Cómo se ve para el usuario: docs/manual/config/permisos-modulos.md.
 *
 * Las pestañas ocultas se guardan en `usuarios_pestanas_ocultas`
 * (database/2026-10-06_usuarios_pestanas_ocultas.sql): sin filas, el usuario
 * ve todas.
 */
final class PestanasModulo
{
    /** @var array<string, array{titulo:string, icono:string, pestanas: array<string, array{titulo:string, icono:string}>}> */
    public const CATALOGO = [
        'modulos/reporte_inventarios' => [
            'titulo'   => 'Reporte de Inventarios',
            'icono'    => 'bi-clipboard-data',
            'pestanas' => [
                'existencias'    => ['icono' => 'bi-box-seam',         'titulo' => 'Existencias'],
                'movimientos'    => ['icono' => 'bi-arrow-left-right', 'titulo' => 'Movimientos (Kardex)'],
                'valorizacion'   => ['icono' => 'bi-cash-coin',        'titulo' => 'Valorización'],
                'consignaciones' => ['icono' => 'bi-truck',            'titulo' => 'Consignaciones'],
                'auditoria'      => ['icono' => 'bi-shield-check',     'titulo' => 'Auditoría'],
            ],
        ],
        // Reporte de Ventas: las vistas de «Rentabilidad» de «Agrupar por» muestran el costo y
        // la utilidad; el administrador puede ocultárselas a un usuario de nivel 1 (p. ej. a
        // un vendedor). Ver ReporteVentasController::puedeVerRentabilidad().
        'modulos/reporte_ventas' => [
            'titulo'   => 'Reporte de Ventas',
            'icono'    => 'bi-file-earmark-bar-graph',
            'pestanas' => [
                'rentabilidad' => ['icono' => 'bi-graph-up-arrow', 'titulo' => 'Rentabilidad (costo y utilidad)'],
            ],
        ],
        // Pronósticos: «ganancia» no es una pestaña sino la parte de Ventas que revela el
        // costo (margen y productos sin costo); sin ella tampoco se ve «costos». Ver PronosticosController::puedeVerGanancia().
        'modulos/pronosticos' => [
            'titulo'   => 'Pronósticos',
            'icono'    => 'bi-graph-up',
            'pestanas' => [
                'ventas'     => ['icono' => 'bi-graph-up',  'titulo' => 'Ventas'],
                'temporadas' => ['icono' => 'bi-calendar3', 'titulo' => 'Temporadas'],
                'productos'  => ['icono' => 'bi-box-seam',  'titulo' => 'Productos'],
                'clientes'   => ['icono' => 'bi-people',    'titulo' => 'Clientes'],
                'precios'    => ['icono' => 'bi-tag',       'titulo' => 'Precios de venta'],
                'compras'    => ['icono' => 'bi-cart3',     'titulo' => 'Compras'],
                'costos'     => ['icono' => 'bi-receipt-cutoff', 'titulo' => 'Precios de compra'],
                'ganancia'   => ['icono' => 'bi-cash-coin', 'titulo' => 'Ganancia estimada (costo y margen)'],
            ],
        ],
        // Ver SeguimientoClientesController::pestanas() y exigirSeccion().
        'modulos/seguimiento-clientes' => [
            'titulo'   => 'Seguimiento a clientes',
            'icono'    => 'bi-telephone-outbound',
            'pestanas' => [
                'llamadas'   => ['icono' => 'bi-telephone',  'titulo' => 'Llamadas'],
                'pendientes' => ['icono' => 'bi-list-check', 'titulo' => 'Pendientes'],
                'referidos'  => ['icono' => 'bi-people',     'titulo' => 'Referidos'],
            ],
        ],
        // Pestañas del modal (General siempre se ve). Ver App\Traits\DimensionReporteTrait.
        'modulos/proyectos' => [
            'titulo'   => 'Proyectos',
            'icono'    => 'bi-briefcase',
            'pestanas' => [
                'documentos' => ['icono' => 'bi-files',           'titulo' => 'Documentos'],
                'avance'     => ['icono' => 'bi-graph-up-arrow', 'titulo' => 'Avance (con PDF y Excel)'],
            ],
        ],
        'modulos/centro-costos' => [
            'titulo'   => 'Centros de costo',
            'icono'    => 'bi-diagram-3',
            'pestanas' => [
                'documentos' => ['icono' => 'bi-files',           'titulo' => 'Documentos'],
                'resumen'    => ['icono' => 'bi-graph-up-arrow', 'titulo' => 'Resumen (con PDF y Excel)'],
            ],
        ],
    ];

    /** Todos los módulos configurables, en el orden en que se muestran las tarjetas. */
    public static function catalogo(): array
    {
        return self::CATALOGO;
    }

    /** Definición de un módulo (título, ícono y pestañas), o null si no es configurable. */
    public static function definicion(string $modulo): ?array
    {
        return self::CATALOGO[$modulo] ?? null;
    }

    /**
     * Pestañas de un módulo, en el orden de su barra: clave => [icono, titulo].
     * Vacío si el módulo no está en el catálogo.
     *
     * @return array<string, array{titulo:string, icono:string}>
     */
    public static function pestanas(string $modulo): array
    {
        return self::CATALOGO[$modulo]['pestanas'] ?? [];
    }

    public static function existe(string $modulo, string $pestana): bool
    {
        return isset(self::CATALOGO[$modulo]['pestanas'][$pestana]);
    }
}
