<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Reglas del módulo Pronósticos: qué filtros se aceptan y cuándo una cifra es lo bastante
 * confiable para mostrarla.
 */
class PronosticosRules
{
    /** Documentos que se pueden pronosticar (tipos del Reporte de Ventas que son venta neta). */
    public const DOCUMENTOS = [
        'TODOS'            => 'Facturas + Recibos - Notas de crédito',
        'FACTURA_MENOS_NC' => 'Facturas - Notas de crédito',
        'RECIBO'           => 'Solo recibos de venta',
    ];

    /** Meses hacia adelante que se pueden pedir. */
    public const HORIZONTES = [3, 6, 12];

    /** % de lo vendido que debe tener costo para mostrar una ganancia. */
    public const COBERTURA_COSTO_MINIMA = 80.0;

    /** Productos: meses que se comparan y contra cuáles. */
    public const VENTANAS = [3, 6];
    public const COMPARAR = [
        'anio'     => 'Mismos meses del año anterior',
        'anterior' => 'Meses inmediatamente anteriores',
    ];

    /** Precios: cambio (%) que se puede simular. */
    public const SIMULAR = [5, 10, 15, -5, -10, -15];

    public function simular(int $pct): int
    {
        return in_array($pct, self::SIMULAR, true) ? $pct : 5;
    }

    public function ventana(int $meses): int
    {
        return in_array($meses, self::VENTANAS, true) ? $meses : 3;
    }

    public function comparar(string $base): string
    {
        return isset(self::COMPARAR[$base]) ? $base : 'anio';
    }

    public function documento(string $tipo): string
    {
        $tipo = strtoupper(trim($tipo));
        return isset(self::DOCUMENTOS[$tipo]) ? $tipo : 'TODOS';
    }

    public function horizonte(int $meses): int
    {
        return in_array($meses, self::HORIZONTES, true) ? $meses : 6;
    }

    /** Sin costo en casi todo lo vendido, la ganancia saldría inflada: no se muestra. */
    public function gananciaConfiable(float $cobertura): bool
    {
        return $cobertura >= self::COBERTURA_COSTO_MINIMA;
    }
}
