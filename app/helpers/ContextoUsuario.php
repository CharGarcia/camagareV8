<?php
/**
 * ContextoUsuario — ejecuta código «como» un usuario en una empresa, sin sesión web.
 *
 * El asistente por WhatsApp atiende desde un proceso de fondo (CLI) donde no hay
 * $_SESSION, pero los Services y helpers que reutiliza (Permisos, AlcanceRegistros,
 * CuentasPorCobrarService…) leen id_usuario, id_empresa y nivel de la sesión. En vez
 * de duplicar esa lógica, se fijan esas claves solo durante la llamada y luego se
 * restaura lo que había. Diseño: docs/diseno/asistente-whatsapp.md §4.
 *
 * Nunca usarlo para saltarse permisos: los datos (usuario, empresa, nivel) salen de la
 * base, del número vinculado, jamás de lo que escribe el usuario.
 */

declare(strict_types=1);

namespace App\Helpers;

final class ContextoUsuario
{
    private const CLAVES = ['id_usuario', 'id_empresa', 'nivel'];

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function como(int $idUsuario, int $idEmpresa, int $nivel, callable $fn): mixed
    {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        $antes = [];
        foreach (self::CLAVES as $k) {
            $antes[$k] = array_key_exists($k, $_SESSION) ? $_SESSION[$k] : null;
        }
        $_SESSION['id_usuario'] = $idUsuario;
        $_SESSION['id_empresa'] = $idEmpresa;
        $_SESSION['nivel']      = $nivel;
        try {
            return $fn();
        } finally {
            foreach (self::CLAVES as $k) {
                if ($antes[$k] === null) {
                    unset($_SESSION[$k]);
                } else {
                    $_SESSION[$k] = $antes[$k];
                }
            }
        }
    }
}
