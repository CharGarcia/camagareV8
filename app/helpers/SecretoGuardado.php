<?php
/**
 * SecretoGuardado — formato de los secretos guardados en BD (tokens, claves de app).
 *
 * Se guarda "enc1:" + CryptoHelper::encriptar(). El prefijo distingue un valor
 * cifrado de uno antiguo en claro (los tokens de Meta empiezan por "EAA" y son
 * base64 válido, así que sin prefijo no se podría saber cuál es cuál). Leer un
 * valor sin prefijo lo devuelve tal cual: así los datos viejos siguen funcionando
 * hasta que se cifren (tools/whatsapp_cifrar_tokens.php o al volver a guardar).
 */

declare(strict_types=1);

namespace App\Helpers;

final class SecretoGuardado
{
    public const PREFIJO = 'enc1:';

    /** Valor listo para guardar. '' se guarda como ''. */
    public static function cifrar(string $valor): string
    {
        $valor = trim($valor);
        if ($valor === '' || self::estaCifrado($valor)) {
            return $valor;
        }
        return self::PREFIJO . CryptoHelper::encriptar($valor);
    }

    /** Valor en claro (cifrado o antiguo sin cifrar). '' si no hay o no se puede descifrar. */
    public static function leer(?string $guardado): string
    {
        $guardado = trim((string) $guardado);
        if ($guardado === '') {
            return '';
        }
        if (!self::estaCifrado($guardado)) {
            return $guardado;
        }
        return CryptoHelper::desencriptar(substr($guardado, strlen(self::PREFIJO)));
    }

    public static function estaCifrado(?string $guardado): bool
    {
        return str_starts_with(trim((string) $guardado), self::PREFIJO);
    }

    /** "…a1B2" para mostrar que hay un secreto guardado sin revelarlo. */
    public static function pista(string $claro, int $visibles = 4): string
    {
        $claro = trim($claro);
        if ($claro === '') {
            return '';
        }
        return '…' . (mb_strlen($claro) > $visibles * 3 ? mb_substr($claro, -$visibles) : '');
    }
}
