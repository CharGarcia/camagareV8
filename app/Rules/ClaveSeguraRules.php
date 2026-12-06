<?php
/**
 * Nivel de seguridad de una contraseña nueva.
 *
 * Es el mismo cálculo que hace public/js/fuerza-clave.js (la barra que ve el
 * usuario): si se cambia uno, cambiar el otro, o la pantalla dirá "Fuerte" y el
 * servidor rechazará la clave (o al revés).
 *
 * Niveles: 0 Muy débil, 1 Débil, 2 Aceptable, 3 Fuerte, 4 Muy fuerte.
 * Se exige NIVEL_MINIMO al crear una contraseña nueva (cambiar clave y recuperar
 * contraseña). No afecta a las contraseñas ya guardadas ni al inicio de sesión.
 */

declare(strict_types=1);

namespace App\Rules;

class ClaveSeguraRules
{
    public const NIVEL_MINIMO = 3;

    public const NIVELES = ['Muy débil', 'Débil', 'Aceptable', 'Fuerte', 'Muy fuerte'];

    /** Claves que se adivinan en segundos aunque cumplan requisitos. */
    private const COMUNES = ['123456', '12345678', '123456789', 'password', 'contraseña', 'qwerty',
                             'abc123', '111111', '000000', 'admin', 'clave', 'ecuador', 'camagare'];

    /**
     * @return array{nivel:int, faltantes:string[], comun:bool}
     */
    public function evaluar(string $clave): array
    {
        $requisitos = [
            'Al menos 8 caracteres' => mb_strlen($clave) >= 8,
            'Una letra minúscula'   => (bool) preg_match('/[a-záéíóúñü]/u', $clave),
            'Una letra mayúscula'   => (bool) preg_match('/[A-ZÁÉÍÓÚÑÜ]/u', $clave),
            'Un número'             => (bool) preg_match('/\d/u', $clave),
            'Un símbolo'            => (bool) preg_match('/[^A-Za-z0-9áéíóúñüÁÉÍÓÚÑÜ\s]/u', $clave),
        ];

        $puntos = count(array_filter($requisitos));
        if (mb_strlen($clave) >= 12) {
            $puntos++;
        }

        $bajo = mb_strtolower($clave);
        $comun = (bool) preg_match('/^(.)\1+$/us', $clave)
            || (bool) preg_match('/^\d+$/u', $clave);
        foreach (self::COMUNES as $c) {
            if (str_contains($bajo, $c)) { $comun = true; break; }
        }
        if ($comun) {
            $puntos = min($puntos, 1);
        }
        if (mb_strlen($clave) < 8) {
            $puntos = min($puntos, 2);
        }

        $nivel = match (true) {
            $puntos <= 1 => 0,
            $puntos === 2 => 1,
            $puntos === 3 => 2,
            $puntos <= 5 => 3,
            default => 4,
        };

        return [
            'nivel'     => $nivel,
            'faltantes' => array_keys(array_filter($requisitos, fn ($ok) => !$ok)),
            'comun'     => $comun,
        ];
    }

    /**
     * Mensaje de error para el usuario, o null si la clave alcanza el nivel mínimo.
     */
    public function validar(string $clave): ?string
    {
        $r = $this->evaluar($clave);
        if ($r['nivel'] >= self::NIVEL_MINIMO) {
            return null;
        }
        if ($r['comun']) {
            return 'La contraseña nueva es fácil de adivinar (solo números, un carácter repetido '
                . 'o una palabra muy usada). Elija otra.';
        }
        return 'La contraseña nueva no es lo bastante segura (nivel «' . self::NIVELES[$r['nivel']]
            . '»; se exige «' . self::NIVELES[self::NIVEL_MINIMO] . '»). Le falta: '
            . mb_strtolower(implode(', ', $r['faltantes'])) . '.';
    }
}
