<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * Reglas de /config/permisos-modulos sobre los permisos por submódulo.
 */
class PermisosModulosRules
{
    public const MENSAJE_BLOQUEO = 'Solo un superadministrador puede cambiar Modificar y Eliminar de un administrador.';

    /**
     * Modificar y Eliminar de un administrador (nivel 2) solo los cambia el
     * superadministrador (nivel 3): ni otro administrador ni él mismo.
     */
    public function bloqueaModificarEliminar(int $nivelActor, int $nivelDestino): bool
    {
        return $nivelActor < 3 && $nivelDestino >= 2;
    }

    /**
     * Un administrador no cambia el nivel de un administrador (ni el suyo): bajarlo a
     * usuario permitiría cambiarle todos los permisos. Devuelve el nivel que se guarda.
     */
    public function nivelAGuardar(int $nivelActor, int $nivelDestino, int $nivelPedido): int
    {
        return $nivelActor < 3 && $nivelDestino === 2 ? 2 : $nivelPedido;
    }

    /**
     * Quitarle la empresa a un administrador borra todos sus permisos en ella: a otro
     * administrador solo se la quita el superadministrador.
     */
    public function bloqueaQuitarEmpresa(int $idActor, int $nivelActor, int $idDestino, int $nivelDestino): bool
    {
        return $nivelActor < 3 && $nivelDestino >= 2 && $idActor !== $idDestino;
    }

    /** Desactivar, reactivar o eliminar a otro administrador: solo el superadministrador. */
    public function bloqueaDesactivarEliminar(int $idActor, int $nivelActor, int $idDestino, int $nivelDestino): bool
    {
        return $nivelActor < 3 && $nivelDestino >= 2 && $idActor !== $idDestino;
    }

    /**
     * Deja Modificar y Eliminar como están guardados, sin importar lo que se pidió.
     *
     * @param array      $pedido Permisos pedidos: ver, crear, actualizar, eliminar, t
     * @param array|null $actual Permisos guardados del submódulo, o null si no tiene
     */
    public function conservarModificarEliminar(array $pedido, ?array $actual): array
    {
        $pedido['actualizar'] = !empty($actual['actualizar']);
        $pedido['eliminar']   = !empty($actual['eliminar']);
        return $pedido;
    }
}
