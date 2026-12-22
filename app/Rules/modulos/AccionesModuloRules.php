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

    /**
     * A un usuario de nivel 1 lo configura cualquier administrador; a un administrador
     * (nivel 2), solo el superadministrador: entre administradores no se quitan ni se
     * devuelven acciones (ni a sí mismos). El nivel 3 puede siempre.
     */
    public function validarUsuarioDestino(?array $usuario, int $nivelActor): void
    {
        if (!$usuario) {
            throw new Exception('El usuario no existe.');
        }
        $nivel = (int) ($usuario['nivel'] ?? 0);
        if ($nivel >= 3) {
            throw new Exception('El superadministrador puede hacer siempre estas acciones; no se le pueden quitar.');
        }
        if ($nivel === 2 && $nivelActor < 3) {
            throw new Exception('Solo un superadministrador puede cambiar las acciones especiales de un administrador.');
        }
    }

    /** Nadie da lo que no tiene: un administrador al que se la quitaron no la habilita a otros (sí puede quitarla). */
    public function validarActorPuedeDarla(bool $habilitada, bool $actorPuede): void
    {
        if ($habilitada && !$actorPuede) {
            throw new Exception('Un superadministrador le quitó a usted esta acción en esta empresa; no puede dársela a otros usuarios.');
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
