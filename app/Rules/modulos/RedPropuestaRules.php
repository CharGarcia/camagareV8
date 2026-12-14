<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones de las propuestas de cuenta de la Red Contable (fase 2, paso 5).
 */
class RedPropuestaRules
{
    /** Decisiones sobre una propuesta => estado en que queda. */
    public const DECISIONES = [
        'aprobar'  => 'aprobada',
        'devolver' => 'devuelta',
        'rechazar' => 'rechazada',
    ];

    /** Niveles donde se puede proponer: el de la fila (proveedor, producto, forma…) o la General. */
    public const NIVELES = ['fila', 'general'];

    public static function normalizarJustificacion(string $t): string
    {
        $t = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $t)));
        if (mb_strlen($t) < 10) {
            throw new InvalidArgumentException('Escribe la justificación (al menos 10 caracteres): es lo que lee quien aprueba.');
        }
        if (mb_strlen($t) > 2000) {
            throw new InvalidArgumentException('La justificación puede tener hasta 2000 caracteres.');
        }
        return $t;
    }

    public static function normalizarObservacion(string $t, string $decision): string
    {
        $t = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $t)));
        if (mb_strlen($t) > 2000) {
            throw new InvalidArgumentException('La observación puede tener hasta 2000 caracteres.');
        }
        if ($decision !== 'aprobar' && mb_strlen($t) < 5) {
            throw new InvalidArgumentException($decision === 'devolver'
                ? 'Escribe qué hay que corregir: es lo que verá quien hizo la propuesta.'
                : 'Escribe por qué se rechaza la propuesta.');
        }
        return $t;
    }

    public static function normalizarNombreCuenta(string $t): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        if ($t === '' || mb_strlen($t) > 200) {
            throw new InvalidArgumentException('Escribe el nombre de la cuenta nueva (hasta 200 caracteres).');
        }
        return $t;
    }

    /** Código opcional de la cuenta nueva: vacío o de la forma madre.NNN. */
    public static function normalizarCodigoNuevo(string $codigo, string $codigoMadre): string
    {
        $codigo = trim($codigo);
        if ($codigo !== '' && !preg_match('/^' . preg_quote($codigoMadre, '/') . '\.\d{3}$/', $codigo)) {
            throw new InvalidArgumentException('El código debe ser de la forma ' . $codigoMadre . '.NNN, o déjalo vacío.');
        }
        return $codigo;
    }

    public static function validarDecision(string $decision): string
    {
        if (!isset(self::DECISIONES[$decision])) {
            throw new InvalidArgumentException('Decisión no válida.');
        }
        return self::DECISIONES[$decision];
    }
}
