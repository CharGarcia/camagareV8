<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\AccionesModulo;
use Exception;

/**
 * Reglas de «Acciones especiales» (acciones habilitadas por usuario), que se
 * configuran en /config/permisos-modulos.
 */
class AccionesModuloRules
{
    /** Solo el administrador (nivel 2) o el superadministrador (nivel 3) habilitan acciones. */
    public function validarActor(int $nivelActor): void
    {
        if ($nivelActor < 2) {
            throw new Exception('Solo un administrador puede habilitar acciones especiales a un usuario.');
        }
    }

    /** Solo tiene efecto sobre usuarios de nivel 1: los niveles 2 y 3 pueden siempre. */
    public function validarUsuarioDestino(?array $usuario): void
    {
        if (!$usuario) {
            throw new Exception('El usuario no existe.');
        }
        if ((int) ($usuario['nivel'] ?? 0) >= 2) {
            throw new Exception('Los administradores ya pueden hacer estas acciones; no necesitan esta configuración.');
        }
    }

    /** El módulo debe tener acciones especiales y la acción, ser una de las suyas (catálogo). */
    public function validarAccion(string $modulo, string $accion): void
    {
        if (AccionesModulo::definicion($modulo) === null) {
            throw new Exception('Este módulo no tiene acciones especiales.');
        }
        if (!AccionesModulo::existe($modulo, $accion)) {
            throw new Exception('La acción no existe en este módulo.');
        }
    }
}
