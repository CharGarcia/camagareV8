<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Reglas por palabra clave de Configuración Contable (compras): normalización del texto y armado
 * de los patrones. Punto ÚNICO para que el asiento (SQL), la vista previa y «Probar texto» (PHP)
 * comparen exactamente igual. Diseño: docs/diseno/reglas-palabra-clave.md.
 *
 * - Normalizar: minúsculas y sin tildes (translate en SQL, strtr en PHP; mismo mapa). No se usa
 *   la extensión `unaccent` para no depender de ella en el armado del asiento.
 * - Coincidencia por PALABRA COMPLETA (límites \m \M de PostgreSQL): «extra» no coincide con
 *   «extragrande». Una frase («papel higiénico») admite uno o más espacios entre palabras.
 * - El patrón lo arma el sistema escapando todo: el usuario nunca escribe una expresión regular.
 */
final class PalabraClave
{
    private const CON_TILDE = 'áéíóúàèìòùäëïöüâêîôûñç';
    private const SIN_TILDE = 'aeiouaeiouaeiouaeiounc';

    /** Caracteres admitidos dentro de una palabra (además de letras y dígitos). */
    private const SIGNOS = ' .-/&';

    /** Expresión SQL que normaliza $col igual que normalizar(). $col es literal del código. */
    public static function sqlNormalizar(string $col): string
    {
        return "translate(lower(COALESCE({$col}, '')), '" . self::CON_TILDE . "', '" . self::SIN_TILDE . "')";
    }

    public static function normalizar(string $texto): string
    {
        $t = mb_strtolower($texto, 'UTF-8');
        return strtr($t, array_combine(
            mb_str_split(self::CON_TILDE, 1, 'UTF-8'),
            str_split(self::SIN_TILDE)
        ));
    }

    /**
     * Palabra lista para guardar en la lista (como la escribió, sin espacios de más) o null si
     * no es válida: 2 a 60 caracteres, solo letras, dígitos y " .-/&", y que empiece y termine en
     * letra o dígito (si no, el límite de palabra no tendría sentido).
     */
    public static function limpiar(string $palabra): ?string
    {
        $p = trim(preg_replace('/\s+/u', ' ', $palabra) ?? '');
        $n = self::normalizar($p);
        $len = mb_strlen($p, 'UTF-8');
        if ($len < 2 || $len > 60) {
            return null;
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9' . preg_quote(self::SIGNOS, '/') . ']*[a-z0-9])?$/', $n)) {
            return null;
        }
        return $p;
    }

    /** Cuerpo de la alternativa para una palabra ya limpia: escapada y con \s+ entre palabras. */
    private static function alternativa(string $palabra): string
    {
        $n = self::normalizar($palabra);
        $partes = array_map(
            static fn(string $w): string => preg_replace('/([^a-z0-9])/', '\\\\$1', $w),
            preg_split('/\s+/', $n)
        );
        return implode('\s+', $partes);
    }

    /**
     * Patrón PostgreSQL (operador ~) para la lista de palabras; null si la lista está vacía.
     * Ej.: ['Gasolina', 'papel higiénico'] → \m(?:gasolina|papel\s+higienico)\M
     */
    public static function patronSql(array $palabras): ?string
    {
        $alts = array_values(array_unique(array_map([self::class, 'alternativa'], array_filter($palabras, 'strlen'))));
        return $alts ? '\m(?:' . implode('|', $alts) . ')\M' : null;
    }

    /** Patrón PCRE equivalente a patronSql() (límites de palabra: letras, dígitos y _). */
    private static function patronPhp(array $palabras): ?string
    {
        $alts = array_values(array_unique(array_map([self::class, 'alternativa'], array_filter($palabras, 'strlen'))));
        return $alts ? '/(?<![a-z0-9_])(?:' . implode('|', $alts) . ')(?![a-z0-9_])/u' : null;
    }

    /**
     * ¿El texto coincide con la regla? Devuelve la palabra (tal como está en la regla) que
     * coincidió, o null si no coincide o si aparece una palabra de $excluir.
     */
    public static function coincide(string $texto, array $palabras, array $excluir = []): ?string
    {
        $t = self::normalizar($texto);
        $pe = self::patronPhp($excluir);
        if ($pe !== null && preg_match($pe, $t)) {
            return null;
        }
        foreach ($palabras as $p) {
            $pp = self::patronPhp([(string) $p]);
            if ($pp !== null && preg_match($pp, $t)) {
                return (string) $p;
            }
        }
        return null;
    }

    /**
     * Palabras que nunca se sugieren (fase 2): artículos y preposiciones, unidades y envases, y
     * adjetivos de tamaño/marketing que no separan cuentas. Ya normalizadas (sin tildes).
     */
    public const IGNORADAS = [
        'con', 'sin', 'del', 'los', 'las', 'para', 'por', 'una', 'uno', 'que', 'mas', 'muy', 'and', 'the', 'for',
        'kg', 'kgs', 'gr', 'grs', 'gramos', 'kilo', 'kilos', 'ml', 'lt', 'lts', 'litro', 'litros', 'cc', 'oz', 'lb', 'lbs', 'libra', 'libras',
        'und', 'unid', 'unidad', 'unidades', 'uni', 'pza', 'pzas', 'caja', 'cajas', 'pack', 'paq', 'paquete', 'paquetes',
        'funda', 'fundas', 'granel', 'botella', 'bot', 'lata', 'frasco', 'sobre', 'bolsa', 'docena', 'display', 'cja', 'cjs',
        'grande', 'mediano', 'mediana', 'pequeno', 'pequena', 'mini', 'maxi', 'premium', 'especial', 'clasico', 'clasica',
        'natural', 'original', 'nuevo', 'nueva', 'mix', 'tipo', 'sabor', 'sabores', 'surtido', 'surtida', 'varios', 'varias',
        'color', 'colores', 'promo', 'promocion', 'oferta', 'gratis', 'total', 'servicio', 'servicios', 'producto', 'productos',
    ];

    /** Condición SQL: $col (una palabra ya normalizada) se puede sugerir. $col es literal del código. */
    public static function sqlPalabraSugerible(string $col): string
    {
        return "{$col} ~ '^[a-z]{3,30}\$' AND {$col} <> ALL('{" . implode(',', self::IGNORADAS) . "}'::text[])";
    }

    /** Palabras sugeribles de un texto (normalizadas, sin repetir), en el orden en que aparecen. */
    public static function tokens(string $texto): array
    {
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', self::normalizar($texto)) ?: [] as $w) {
            if (preg_match('/^[a-z]{3,30}$/', $w) && !in_array($w, self::IGNORADAS, true)) {
                $out[$w] = true;
            }
        }
        return array_keys($out);
    }

    /** ¿Existe la tabla? (sin el SQL aplicado, el sistema no aplica reglas por palabra clave). */
    public static function disponible(\PDO $db): bool
    {
        static $cache = [];
        $k = spl_object_id($db);
        if (!isset($cache[$k])) {
            $cache[$k] = (bool) $db->query("SELECT to_regclass('public.reglas_palabra_clave') IS NOT NULL")->fetchColumn();
        }
        return $cache[$k];
    }
}
