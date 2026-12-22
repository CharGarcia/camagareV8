<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\AccionesModulo;
use App\repositories\modulos\AccionesModuloRepository;
use App\Rules\modulos\AccionesModuloRules;
use App\Services\LogSistemaService;
use Exception;

/**
 * «Acciones especiales»: acciones que no se pueden revertir (catálogo
 * App\Helpers\AccionesModulo) y que un usuario de nivel 1 solo hace si un
 * administrador se las habilita en /config/permisos-modulos.
 *
 * puede() es la ÚNICA forma de saber si un usuario puede hacer una acción:
 *   - nivel 3: siempre;
 *   - nivel 2: sí, salvo que un superadministrador se la haya quitado en esa empresa
 *     (el permiso del submódulo lo valida el llamador);
 *   - nivel 1: solo con la acción habilitada en esa empresa.
 */
class AccionesModuloService
{
    public function __construct(
        private AccionesModuloRepository $repository,
        private AccionesModuloRules $rules,
        private LogSistemaService $logService
    ) {
    }

    public static function crear(): self
    {
        return new self(new AccionesModuloRepository(), new AccionesModuloRules(), new LogSistemaService());
    }

    public function puede(int $idUsuario, int $nivel, int $idEmpresa, string $modulo, string $accion): bool
    {
        if (!AccionesModulo::existe($modulo, $accion)) {
            return false;
        }
        if ($nivel >= 3) {
            return true;
        }
        if ($idUsuario <= 0 || $idEmpresa <= 0) {
            return false;
        }
        if ($nivel === 2) {
            return $this->repository->getHabilitacion($idEmpresa, $idUsuario, $modulo, AccionesModulo::claveBloqueo($accion)) === null;
        }
        return $this->repository->getHabilitacion($idEmpresa, $idUsuario, $modulo, $accion) !== null;
    }

    /**
     * Acciones del módulo para la tarjeta de configuración: clave, título, ícono, descripción y
     * `habilitada` (nivel 1: se la marcaron; nivel 2: no se la quitaron; nivel 3: siempre).
     */
    public function getAccionesConMarca(int $idEmpresa, int $idUsuario, string $modulo, int $nivelDestino): array
    {
        $claves = $this->repository->getHabilitadas($idEmpresa, $idUsuario, $modulo);
        $out = [];
        foreach (AccionesModulo::acciones($modulo) as $clave => $def) {
            $out[] = [
                'clave'       => $clave,
                'titulo'      => $def['titulo'],
                'icono'       => $def['icono'],
                'descripcion' => $def['descripcion'],
                'habilitada'  => $nivelDestino >= 3
                    || ($nivelDestino === 2
                        ? !in_array(AccionesModulo::claveBloqueo($clave), $claves, true)
                        : in_array($clave, $claves, true)),
            ];
        }
        return $out;
    }

    /**
     * Habilita o quita una acción al usuario. Idempotente. En el nivel 1 la fila guardada
     * habilita; en el nivel 2 (solo lo cambia el superadministrador) la fila bloquea.
     *
     * @param array|null $usuarioDestino Fila del usuario (con `nivel`), leída por el llamador.
     */
    public function establecer(
        int $idActor,
        int $nivelActor,
        int $idEmpresa,
        ?array $usuarioDestino,
        int $idUsuario,
        string $modulo,
        string $accion,
        bool $habilitada
    ): void {
        if (!$this->repository->disponible()) {
            throw new Exception('Falta ejecutar database/2026-12-21_usuarios_acciones_permitidas.sql en la base de datos.');
        }
        $this->rules->validarActor($nivelActor);
        $this->rules->validarUsuarioDestino($usuarioDestino, $nivelActor);
        $this->rules->validarAccion($modulo, $accion);
        $this->rules->validarActorPuedeDarla($habilitada, $this->puede($idActor, $nivelActor, $idEmpresa, $modulo, $accion));

        $esAdmin = (int) ($usuarioDestino['nivel'] ?? 0) === 2;
        $clave = $esAdmin ? AccionesModulo::claveBloqueo($accion) : $accion;
        $debeExistir = $esAdmin ? !$habilitada : $habilitada;

        $this->repository->beginTransaction();
        try {
            $this->repository->lock($idEmpresa, $idUsuario, $modulo);
            $actual = $this->repository->getHabilitacion($idEmpresa, $idUsuario, $modulo, $clave);
            $evento = $habilitada ? 'HABILITAR_ACCION' : 'QUITAR_ACCION';

            if ($debeExistir && !$actual) {
                $datos = ['id_usuario' => $idUsuario, 'modulo' => $modulo, 'accion' => $clave];
                $id = $this->repository->crear($idEmpresa, $idUsuario, $modulo, $clave, $idActor);
                $this->logService->registrar($idActor, $idEmpresa, $evento, 'usuarios_acciones_permitidas', $id, null, $datos);
            } elseif (!$debeExistir && $actual) {
                $this->repository->eliminar((int) $actual['id'], $idEmpresa, $idActor);
                $this->logService->registrar($idActor, $idEmpresa, $evento, 'usuarios_acciones_permitidas', (int) $actual['id'], $actual, null);
            }

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }
}
