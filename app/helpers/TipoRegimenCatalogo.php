<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogo global tipo_regimen: su clave primaria es `id` o `id_tipo_regimen` según la
 * versión del esquema. Se resuelve UNA vez consultando information_schema, en lugar de
 * «probar un SELECT y, si falla, probar otro»: en PostgreSQL el SELECT que falla aborta la
 * transacción en curso (SQLSTATE 25P02) y todo lo que sigue en ella revienta — p. ej. el
 * XML generado dentro de la transacción de una factura salía sin <contribuyenteRimpe>.
 */
final class TipoRegimenCatalogo
{
    private static ?string $columnaId = null;

    /** Nombre de la columna id del catálogo ('id' o 'id_tipo_regimen'). */
    public static function columnaId(\PDO $db): string
    {
        if (self::$columnaId !== null) {
            return self::$columnaId;
        }
        $st = $db->prepare(
            "SELECT column_name FROM information_schema.columns
              WHERE table_schema = current_schema() AND table_name = 'tipo_regimen'
                AND column_name IN ('id_tipo_regimen', 'id')
              ORDER BY CASE column_name WHEN 'id_tipo_regimen' THEN 0 ELSE 1 END
              LIMIT 1"
        );
        $st->execute();
        $col = $st->fetchColumn();
        return self::$columnaId = ($col === 'id_tipo_regimen') ? 'id_tipo_regimen' : 'id';
    }

    /** Nombre del régimen por su id ('' si no existe). */
    public static function nombre(\PDO $db, int $id): string
    {
        $col = self::columnaId($db);
        $st  = $db->prepare("SELECT nombre FROM tipo_regimen WHERE {$col} = ?");
        $st->execute([$id]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? '' : (string) $v;
    }
}
