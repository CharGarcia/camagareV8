<?php
declare(strict_types=1);

namespace App\Rules;

use InvalidArgumentException;

/** Validaciones del formulario de contacto de la web de marketing. */
class ContactoWebRules
{
    /** El correo basura casi siempre trae varios enlaces. */
    public const MAX_ENLACES = 2;

    /**
     * @return array{nombre:string,correo:string,telefono:string,mensaje:string}
     * @throws InvalidArgumentException
     */
    public static function validar(array $d): array
    {
        $unaLinea = static fn ($v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));
        $nombre   = $unaLinea($d['nombre'] ?? '');
        $correo   = trim((string) ($d['correo'] ?? ''));
        $telefono = $unaLinea($d['telefono'] ?? '');
        $mensaje  = trim((string) ($d['mensaje'] ?? ''));

        if ($nombre === '' || $correo === '' || $mensaje === '') {
            throw new InvalidArgumentException('Completa nombre, correo y requerimiento.');
        }
        if (strlen($correo) > 64 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo no es válido.');
        }
        if (mb_strlen($nombre) > 120 || mb_strlen($telefono) > 20 || mb_strlen($mensaje) > 2000) {
            throw new InvalidArgumentException('El mensaje es demasiado largo. Acórtalo e intenta de nuevo.');
        }
        $enlaces = static fn (string $s): int => (int) preg_match_all('~https?://|www\.|\[url~i', $s);
        if ($enlaces($nombre) > 0 || $enlaces($mensaje) > self::MAX_ENLACES) {
            throw new InvalidArgumentException('Quita los enlaces del mensaje e intenta de nuevo.');
        }
        return ['nombre' => $nombre, 'correo' => $correo, 'telefono' => $telefono, 'mensaje' => $mensaje];
    }
}
