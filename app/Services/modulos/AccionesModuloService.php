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
 *   - nivel 2: siempre (el permiso del submódulo lo valida el llamador);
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
        if ($nivel >= 2) {
            return true;
        }
        if ($idUsuario <= 0 || $idEmpresa <= 0) {
            return false;
        }
        return $this->repository->getHabilitacion($idEmpresa, $idUsuario, $modulo, $accion) !== null;
    }

    /** Acciones del módulo para la tarjeta de configuración: clave, título, ícono, descripción y `habilitada`. */
    public function getAccionesConMarca(int $idEmpresa, int $idUsuario, string $modulo): array
    {
        $habilitadas = $this->repository->getHabilitadas($idEmpresa, $idUsuario, $modulo);
        $out = [];
        foreach (AccionesModulo::acciones($modulo) as $clave => $def) {
            $out[] = [
                'clave'       => $clave,
                'titulo'      => $def['titulo'],
                'icono'       => $def['icono'],
                'descripcion' => $def['descripcion'],
                'habilitada'  => in_array($clave, $habilitadas, true),
            ];
        }
        return $out;
    }

    /**
     * Habilita o quita una acción al usuario. Idempotente.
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
        $this->rules->validarUsuarioDestino($usuarioDestino);
        $this->rules->validarAccion($modulo, $accion);

        $this->repository->beginTransaction();
        try {
            $this->repository->lock($idEmpresa, $idUsuario, $modulo);
            $actual = $this->repository->getHabilitacion($idEmpresa, $idUsuario, $modulo, $accion);

            if ($habilitada && !$actual) {
                $datos = ['id_usuario' => $idUsuario, 'modulo' => $modulo, 'accion' => $accion];
                $id = $this->repository->crear($idEmpresa, $idUsuario, $modulo, $accion, $idActor);
                $this->logService->registrar($idActor, $idEmpresa, 'HABILITAR_ACCION', 'usuarios_acciones_permitidas', $id, null, $datos);
            } elseif (!$habilitada && $actual) {
                $this->repository->eliminar((int) $actual['id'], $idEmpresa, $idActor);
                $this->logService->registrar($idActor, $idEmpresa, 'QUITAR_ACCION', 'usuarios_acciones_permitidas', (int) $actual['id'], $actual, null);
            }

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
    }
}
