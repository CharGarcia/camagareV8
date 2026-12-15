<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\DatosSocietariosRepository;
use App\Rules\modulos\DatosSocietariosRules;
use App\Services\LogSistemaService;
use RuntimeException;

/**
 * Datos societarios de la empresa (Estados Financieros › Datos societarios): ficha de la
 * compañía, socios o accionistas y administradores. Base de los documentos de la
 * presentación anual a la Superintendencia de Compañías (nómina de socios, acta de junta,
 * firmantes). Cada escritura va en su transacción y queda en log_sistema.
 */
class DatosSocietariosService
{
    public function __construct(
        private DatosSocietariosRepository $repo = new DatosSocietariosRepository(),
        private DatosSocietariosRules $rules = new DatosSocietariosRules(),
        private LogSistemaService $log = new LogSistemaService()
    ) {}

    public function tablasListas(): bool
    {
        return $this->repo->tablasListas();
    }

    /**
     * Todo lo que muestra la ventana: ficha, socios (con su % sobre el capital de los
     * socios activos), administradores y avisos.
     */
    public function getDatos(int $idEmpresa): array
    {
        $this->exigirTablas();
        $ficha = $this->repo->getFicha($idEmpresa);
        $socios = $this->repo->getSocios($idEmpresa);
        $administradores = $this->repo->getAdministradores($idEmpresa);

        $totalActivos = 0.0;
        foreach ($socios as $s) {
            if ($s['estado'] === 'activo') {
                $totalActivos += (float) $s['capital'];
            }
        }
        foreach ($socios as &$s) {
            $s['porcentaje'] = ($s['estado'] === 'activo' && $totalActivos > 0)
                ? round((float) $s['capital'] * 100 / $totalActivos, 4)
                : null;
        }
        unset($s);

        return [
            'ficha'           => $ficha,
            'socios'          => $socios,
            'administradores' => $administradores,
            'capital_socios'  => round($totalActivos, 2),
            'avisos'          => $this->rules->avisos($ficha, $socios, $administradores),
        ];
    }

    public function guardarFicha(int $idEmpresa, int $idUsuario, array $in): int
    {
        $this->exigirTablas();
        $d = $this->rules->normalizarFicha($in);

        $this->repo->beginTransaction();
        try {
            // Dos usuarios guardando a la vez la primera ficha no deben crear dos filas.
            $this->repo->lockFicha($idEmpresa);
            $antes = $this->repo->getFicha($idEmpresa);
            if ($antes === null) {
                $id = $this->repo->crearFicha($idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'empresa_datos_societarios', $id, null, $d);
            } else {
                $id = (int) $antes['id'];
                $this->repo->actualizarFicha($id, $idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'empresa_datos_societarios', $id, $antes, $d);
            }
            $this->repo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Crea ($id = 0) o actualiza un socio. Devuelve su id. */
    public function guardarSocio(int $idEmpresa, int $idUsuario, int $id, array $in): int
    {
        $this->exigirTablas();
        $d = $this->rules->normalizarSocio($in);

        $this->repo->beginTransaction();
        try {
            $antes = null;
            if ($id > 0) {
                $antes = $this->repo->getSocio($id, $idEmpresa);
                if ($antes === null) {
                    throw new RuntimeException('El socio no existe o fue eliminado.');
                }
            }
            if ($this->repo->existeIdentificacionSocio($idEmpresa, $d['identificacion'], $id ?: null)) {
                throw new \InvalidArgumentException('Ya hay un socio registrado con esa identificación.');
            }
            if ($antes === null) {
                $id = $this->repo->crearSocio($idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'empresa_socios', $id, null, $d);
            } else {
                $this->repo->actualizarSocio($id, $idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'empresa_socios', $id, $antes, $d);
            }
            $this->repo->commit();
            return $id;
        } catch (\PDOException $e) {
            $this->repo->rollBack();
            if ($e->getCode() === '23505') { // otro usuario lo registró a la vez (índice único)
                throw new \InvalidArgumentException('Ya hay un socio registrado con esa identificación.');
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    public function eliminarSocio(int $idEmpresa, int $idUsuario, int $id): void
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            $antes = $this->repo->getSocio($id, $idEmpresa);
            if ($antes === null) {
                throw new RuntimeException('El socio no existe o ya fue eliminado.');
            }
            $this->repo->eliminarSocio($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'empresa_socios', $id, $antes, null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Crea ($id = 0) o actualiza un administrador. Devuelve su id. */
    public function guardarAdministrador(int $idEmpresa, int $idUsuario, int $id, array $in): int
    {
        $this->exigirTablas();
        $d = $this->rules->normalizarAdministrador($in);

        $this->repo->beginTransaction();
        try {
            $antes = null;
            if ($id > 0) {
                $antes = $this->repo->getAdministrador($id, $idEmpresa);
                if ($antes === null) {
                    throw new RuntimeException('El administrador no existe o fue eliminado.');
                }
            }
            if ($antes === null) {
                $id = $this->repo->crearAdministrador($idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'empresa_administradores', $id, null, $d);
            } else {
                $this->repo->actualizarAdministrador($id, $idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'empresa_administradores', $id, $antes, $d);
            }
            // Un solo representante legal: al marcar a uno, se desmarca a los demás.
            if ($d['es_representante_legal']) {
                $this->repo->quitarRepresentanteLegalExcepto($idEmpresa, $id, $idUsuario);
            }
            $this->repo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    public function eliminarAdministrador(int $idEmpresa, int $idUsuario, int $id): void
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            $antes = $this->repo->getAdministrador($id, $idEmpresa);
            if ($antes === null) {
                throw new RuntimeException('El administrador no existe o ya fue eliminado.');
            }
            $this->repo->eliminarAdministrador($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'empresa_administradores', $id, $antes, null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    private function exigirTablas(): void
    {
        if (!$this->repo->tablasListas()) {
            throw new RuntimeException('Falta aplicar en la base de datos el script database/2026-12-15_datos_societarios.sql.');
        }
    }
}
