<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\RedContadores;
use InvalidArgumentException;

/**
 * Validaciones de las observaciones de una Revisión contable de la Red (fase 2, paso 6).
 */
class RedObservacionRules
{
    /** @return array{tipo:string, importancia:string, hallazgo:string, recomendacion:?string} */
    public static function normalizarTexto(array $d): array
    {
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(RedContadores::OBS_TIPOS[$tipo])) {
            throw new InvalidArgumentException('Elige el tipo de la observación (error, riesgo o mejora).');
        }
        $importancia = (string) ($d['importancia'] ?? '');
        if (!isset(RedContadores::OBS_IMPORTANCIAS[$importancia])) {
            throw new InvalidArgumentException('Elige la importancia de la observación.');
        }
        $hallazgo = self::limpiar((string) ($d['hallazgo'] ?? ''));
        if (mb_strlen($hallazgo) < 15) {
            throw new InvalidArgumentException('Describe lo que encontraste (al menos 15 caracteres).');
        }
        $recomendacion = self::limpiar((string) ($d['recomendacion'] ?? ''));
        if (mb_strlen($hallazgo) > 4000 || mb_strlen($recomendacion) > 4000) {
            throw new InvalidArgumentException('Cada texto puede tener hasta 4000 caracteres.');
        }
        return ['tipo' => $tipo, 'importancia' => $importancia, 'hallazgo' => $hallazgo,
                'recomendacion' => $recomendacion !== '' ? $recomendacion : null];
    }

    /** $obligatoria: al entregar la conclusión no puede faltar. */
    public static function normalizarConclusion(string $t, bool $obligatoria): string
    {
        $t = self::limpiar($t);
        if (mb_strlen($t) > 8000) {
            throw new InvalidArgumentException('La conclusión puede tener hasta 8000 caracteres.');
        }
        if ($obligatoria && mb_strlen($t) < 30) {
            throw new InvalidArgumentException('Escribe la conclusión general de la revisión (al menos 30 caracteres) antes de entregar.');
        }
        return $t;
    }

    public static function validarDecision(string $decision): string
    {
        if (!isset(RedContadores::OBS_DECISIONES[$decision])) {
            throw new InvalidArgumentException('Decisión no válida.');
        }
        return RedContadores::OBS_DECISIONES[$decision];
    }

    public static function normalizarObservacionRevisor(string $t, string $decision): string
    {
        $t = self::limpiar($t);
        if (mb_strlen($t) > 2000) {
            throw new InvalidArgumentException('La observación puede tener hasta 2000 caracteres.');
        }
        if ($decision !== 'aprobar' && mb_strlen($t) < 5) {
            throw new InvalidArgumentException($decision === 'devolver'
                ? 'Escribe qué hay que corregir: es lo que verá quien hizo la revisión.'
                : 'Escribe por qué se descarta la observación.');
        }
        return $t;
    }

    private static function limpiar(string $t): string
    {
        return trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $t)));
    }
}
