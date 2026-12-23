<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Cómo se lee cada índice financiero: formato del valor, estado (bien / vigilar / alerta), frase
 * explicativa y la fórmula con sus cifras. Solo textos y reglas de lectura, sin acceso a datos: lo
 * usan por igual la pantalla, el PDF y el Excel de Índices Financieros.
 */
final class IndicesFinancierosLectura
{
    /** Prefijo de los grupos de cuentas en el mapa de valores (ver clave()). */
    public const GRUPO = 'g:';

    public const ESTADOS = ['bien' => 'Bien', 'vigilar' => 'Vigilar', 'alerta' => 'Alerta'];

    public const CATEGORIAS = [
        'liquidez'      => ['titulo' => 'Liquidez', 'pregunta' => '¿Puede pagar lo que debe a corto plazo?'],
        'endeudamiento' => ['titulo' => 'Endeudamiento', 'pregunta' => '¿Cuánto de lo que tiene es deuda?'],
        'rentabilidad'  => ['titulo' => 'Rentabilidad', 'pregunta' => '¿Cuánto gana?'],
        'actividad'     => ['titulo' => 'Actividad', 'pregunta' => '¿Qué tan rápido vende, cobra y paga?'],
    ];

    /** Hacia dónde mejora cada índice estándar (1 = conviene que suba, -1 = que baje). Sin él, el cambio va sin color. */
    private const MEJORA = [
        'PRUEBA_ACIDA' => 1, 'CAPITAL_TRABAJO' => 1,
        'ENDEUDAMIENTO_TOTAL' => -1, 'APALANCAMIENTO' => -1,
        'MARGEN_BRUTO' => 1, 'MARGEN_NETO' => 1, 'ROA' => 1, 'ROE' => 1,
        'ROTACION_INVENTARIO' => 1, 'DIAS_INVENTARIO' => -1, 'ROTACION_CARTERA' => 1, 'DIAS_COBRO' => -1,
        'CICLO_CONVERSION_EFECTIVO' => -1,
    ];

    /** Nombre de cada término de una fórmula. */
    private const TERMINOS = [
        'ACTIVO_CORRIENTE' => 'Activo corriente', 'ACTIVO_NO_CORRIENTE' => 'Activo no corriente',
        'PASIVO_CORRIENTE' => 'Pasivo corriente', 'PASIVO_NO_CORRIENTE' => 'Pasivo no corriente',
        'ACTIVO_TOTAL' => 'Activo total', 'PASIVO_TOTAL' => 'Pasivo total', 'PATRIMONIO' => 'Patrimonio',
        'INGRESOS' => 'Ingresos', 'COSTOS' => 'Costos', 'GASTOS' => 'Gastos',
        'UTILIDAD_BRUTA' => 'Utilidad bruta', 'UTILIDAD_NETA' => 'Utilidad neta',
        'CXC_SALDO' => 'Saldo por cobrar', 'CXP_SALDO' => 'Saldo por pagar',
        'INVENTARIO_VALOR' => 'Inventario', 'ACTIVO_FIJO_NETO' => 'Activo fijo neto',
        'VENTAS' => 'Ventas', 'COMPRAS' => 'Compras', 'DIAS_PERIODO' => 'Días del período',
    ];

    /** Clave de un término en el mapa de valores: los grupos llevan prefijo, para que uno llamado VENTAS no pise las ventas. */
    public static function clave(array $nodo): ?string
    {
        return isset($nodo['grupo']) ? self::GRUPO . $nodo['grupo'] : ($nodo['fuente'] ?? null);
    }

    private static function nombreTermino(array $nodo, array $nombresGrupo): string
    {
        $codigo = (string) ($nodo['grupo'] ?? $nodo['fuente']);
        return (isset($nodo['grupo']) ? ($nombresGrupo[$codigo] ?? null) : null) ?? self::TERMINOS[$codigo] ?? $codigo;
    }

    public static function formato(?float $valor, string $unidad): string
    {
        if ($valor === null) {
            return 'N/D';
        }
        return match ($unidad) {
            'porcentaje' => self::num($valor * 100) . '%',
            'dias'       => self::num($valor, 1) . ' días',
            'monto'      => self::dinero($valor),
            default      => self::num($valor),
        };
    }

    /** Diferencia contra el período comparado, con flecha. Los porcentajes, en puntos. */
    public static function formatoCambio(?float $cambio, string $unidad): string
    {
        if ($cambio === null) {
            return '—';
        }
        $texto = match ($unidad) {
            'porcentaje' => self::num(abs($cambio) * 100) . ' pts',
            'dias'       => self::num(abs($cambio), 1) . ' días',
            'monto'      => self::dinero(abs($cambio)),
            default      => self::num(abs($cambio)),
        };
        if (!preg_match('/[1-9]/', $texto)) {
            return 'Igual';
        }
        return ($cambio > 0 ? '▲ ' : '▼ ') . $texto;
    }

    /** 'mejora' | 'empeora' | null (sin cambio visible, o un índice sin un sentido claro). */
    public static function tendencia(string $codigo, ?float $cambio, string $unidad): ?string
    {
        $sentido = self::MEJORA[$codigo] ?? 0;
        if ($cambio === null || $sentido === 0 || self::formatoCambio($cambio, $unidad) === 'Igual') {
            return null;
        }
        return ($cambio > 0) === ($sentido > 0) ? 'mejora' : 'empeora';
    }

    /** Estado según una referencia general; null = el índice no tiene una referencia válida para todos los negocios. */
    public static function estado(string $codigo, ?float $valor, array $valores): ?string
    {
        if (in_array($codigo, ['APALANCAMIENTO', 'ROE'], true) && self::sinPatrimonio($valores)) {
            return 'alerta';
        }
        if ($valor === null) {
            return null;
        }
        return match ($codigo) {
            'RAZON_CORRIENTE'     => $valor < 1 ? 'alerta' : ($valor <= 2 ? 'bien' : 'vigilar'),
            'PRUEBA_ACIDA'        => $valor < 0.5 ? 'alerta' : ($valor < 1 ? 'vigilar' : 'bien'),
            'CAPITAL_TRABAJO'     => round($valor, 2) == 0 ? null : ($valor < 0 ? 'alerta' : 'bien'),
            'ENDEUDAMIENTO_TOTAL' => $valor > 0.6 ? 'alerta' : ($valor > 0.4 ? 'vigilar' : 'bien'),
            'MARGEN_BRUTO', 'MARGEN_NETO', 'ROA', 'ROE' => $valor < 0 ? 'alerta' : null,
            default => null,
        };
    }

    /** El patrimonio es negativo: dividir para él da un número sin sentido (una pérdida saldría positiva). */
    public static function sinPatrimonio(array $valores): bool
    {
        return round((float) ($valores['PATRIMONIO'] ?? 0), 2) < 0;
    }

    /** Qué significa el valor, en una frase. $descripcion se usa en los índices personalizados. */
    public static function explicacion(string $codigo, ?float $valor, array $valores, ?string $descripcion): string
    {
        if (in_array($codigo, ['APALANCAMIENTO', 'ROE'], true) && self::sinPatrimonio($valores)) {
            return 'El patrimonio es negativo: debe más de lo que tiene.';
        }
        if ($valor === null) {
            return '';
        }
        $abs = self::dinero(abs($valor));
        $cien = self::dinero(abs($valor) * 100);
        $dias = self::num(abs($valor), 0);
        return match ($codigo) {
            'RAZON_CORRIENTE' => "Por cada $1 que debe a corto plazo, tiene $abs."
                . ($valor > 2 ? ' Es alto: revise si hay dinero, cartera o inventario sin mover.' : ''),
            'PRUEBA_ACIDA' => "Sin contar el inventario, tiene $abs por cada $1 que debe a corto plazo.",
            'CAPITAL_TRABAJO' => round($valor, 2) == 0 ? 'El activo y el pasivo corrientes son iguales.' : ($valor > 0
                ? "Después de pagar lo de corto plazo le quedarían $abs."
                : "Le faltarían $abs para pagar lo de corto plazo."),
            'ENDEUDAMIENTO_TOTAL' => "De cada $100 que tiene, $cien son deuda.",
            'APALANCAMIENTO' => "Debe $abs por cada $1 de patrimonio.",
            'MARGEN_BRUTO' => $valor >= 0
                ? "De cada $100 que vende, le quedan $cien después del costo."
                : "Por cada $100 que vende, el costo lo supera en $cien.",
            'MARGEN_NETO' => $valor >= 0 ? "De cada $100 que vende, gana $cien." : "Por cada $100 que vende, pierde $cien.",
            'ROA' => 'Por cada $100 en activos ' . ($valor >= 0 ? 'ganó ' : 'perdió ') . "$cien en el período.",
            'ROE' => 'Por cada $100 de patrimonio ' . ($valor >= 0 ? 'ganó ' : 'perdió ') . "$cien en el período.",
            'ROTACION_INVENTARIO' => 'Vendió su inventario ' . self::num($valor) . ' veces en el período.',
            'DIAS_INVENTARIO' => "Tarda $dias días en vender su inventario.",
            'ROTACION_CARTERA' => 'Las ventas equivalen a ' . self::num($valor) . ' veces lo que le deben.',
            'DIAS_COBRO' => "Tarda $dias días en cobrar una venta.",
            'ROTACION_CXP' => 'Las compras equivalen a ' . self::num($valor) . ' veces lo que debe a proveedores.',
            'DIAS_PAGO' => "Tarda $dias días en pagar una compra.",
            'CICLO_CONVERSION_EFECTIVO' => $valor >= 0
                ? "Pasan $dias días entre que paga a sus proveedores y cobra a sus clientes."
                : "Cobra a sus clientes $dias días antes de pagar a sus proveedores.",
            default => (string) $descripcion,
        };
    }

    /** Fórmula con sus cifras: «(Activo corriente 90,000.00 − Inventario 47,500.00) ÷ Pasivo corriente 50,000.00». */
    public static function desarrollo(array $nodo, array $valores, array $nombresGrupo = [], int $prioridadPadre = 0): string
    {
        if (array_key_exists('const', $nodo)) {
            return rtrim(rtrim(self::num((float) $nodo['const'], 4), '0'), '.');
        }
        $clave = self::clave($nodo);
        if ($clave !== null) {
            return self::nombreTermino($nodo, $nombresGrupo) . ' '
                . self::num((float) ($valores[$clave] ?? 0), $clave === 'DIAS_PERIODO' ? 0 : 2);
        }
        if (!isset($nodo['op'], $nodo['left'], $nodo['right'])) {
            return '';
        }
        $prioridad = in_array($nodo['op'], ['*', '/'], true) ? 2 : 1;
        $signo = ['+' => '+', '-' => '−', '*' => '×', '/' => '÷'][$nodo['op']] ?? $nodo['op'];
        // El término derecho de una resta o división se agrupa aunque tenga la misma prioridad.
        $texto = self::desarrollo($nodo['left'], $valores, $nombresGrupo, $prioridad)
            . " $signo " . self::desarrollo($nodo['right'], $valores, $nombresGrupo, $prioridad + (in_array($nodo['op'], ['-', '/'], true) ? 1 : 0));
        return $prioridad < $prioridadPadre ? "($texto)" : $texto;
    }

    /** Por qué un índice no se pudo calcular: el nombre del primer divisor que vale cero. */
    public static function divisorEnCero(array $nodo, callable $evaluar, array $nombresGrupo = []): ?string
    {
        if (!isset($nodo['op'], $nodo['left'], $nodo['right'])) {
            return null;
        }
        foreach ([$nodo['left'], $nodo['right']] as $hijo) {
            if ($motivo = self::divisorEnCero($hijo, $evaluar, $nombresGrupo)) {
                return $motivo;
            }
        }
        if ($nodo['op'] === '/' && $evaluar($nodo['right']) == 0.0) {
            return self::clave($nodo['right']) === null ? 'el divisor' : self::nombreTermino($nodo['right'], $nombresGrupo);
        }
        return null;
    }

    private static function num(float $valor, int $decimales = 2): string
    {
        $texto = number_format($valor, $decimales);
        return preg_match('/[1-9]/', $texto) ? $texto : ltrim($texto, '-');
    }

    private static function dinero(float $valor): string
    {
        $texto = self::num(abs($valor));
        return ($valor < 0 && preg_match('/[1-9]/', $texto) ? '-' : '') . '$' . $texto;
    }
}
