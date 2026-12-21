<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Utilidades para campos de correo que pueden traer varias direcciones
 * («ana@x.com; pagos@x.com», separadas por espacios, comas o punto y coma, que es
 * como las guarda la ficha del cliente y como las separa el envío de comprobantes).
 */
final class Correos
{
    /** Todas las direcciones válidas, en el orden escrito, sin repetir y tal cual (sin pasar a minúsculas). */
    public static function lista(?string $texto): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string) $texto) ?: [] as $c) {
            $c = trim($c);
            if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL) && !isset($out[mb_strtolower($c)])) {
                $out[mb_strtolower($c)] = $c;
            }
        }
        return array_values($out);
    }

    /**
     * Solo el PRIMER correo válido, o null. Se usa donde el destino acepta una sola
     * dirección, p. ej. el «Correo electrónico receptor» de la anulación en el SRI.
     */
    public static function primero(?string $texto): ?string
    {
        return self::lista($texto)[0] ?? null;
    }
}
