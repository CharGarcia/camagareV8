<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\RedModoTareaRepository;
use App\Services\LogSistemaService;
use PDO;

/**
 * Red Contable — entrar y salir del MODO TAREA (paso 5 del diseño, §6).
 * La sesión la maneja App\Helpers\RedTarea; aquí van la validación y la auditoría.
 */
class RedModoTareaService
{
    private PDO $db;
    private RedModoTareaRepository $repo;
    private LogSistemaService $log;

    public function __construct(?RedModoTareaRepository $repo = null, ?LogSistemaService $log = null)
    {
        $this->db   = Database::getConnection();
        $this->repo = $repo ?? new RedModoTareaRepository();
        $this->log  = $log ?? new LogSistemaService();
    }

    public static function crear(): self
    {
        return new self();
    }

    /**
     * Valida que el usuario pueda trabajar la tarea y la pasa a «en proceso» la primera
     * vez. Devuelve la fila para RedTarea::iniciar().
     */
    public function entrar(int $idUsuario, int $idTarea): array
    {
        $this->db->beginTransaction();
        try {
            $t = $this->repo->getTrabajable($idTarea, $idUsuario, RedContadores::ESTADOS_TRABAJABLES, true);
            if ($t === null) {
                // Mismo mensaje para todo: no se revela si la tarea existe ni por qué no vale.
                throw new \InvalidArgumentException('Esta tarea no está disponible para trabajar: puede que se haya cerrado, que tu acceso haya vencido o que la empresa haya pausado la Red. Consulta al supervisor de CMG.');
            }
            $empezo = $this->repo->marcarEnProgreso($idTarea, $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_ENTRAR', 'red_tareas', $idTarea,
                ['estado' => $t['estado']], ['estado' => $empezo ? 'en_progreso' : $t['estado']]);
            $this->db->commit();
            return $t;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** ¿La tarea de la sesión sigue valiendo? (estado, acceso, Red y empresa activas, miembro activo). */
    public function sigueVigente(int $idUsuario, int $idTarea): bool
    {
        return $this->repo->getTrabajable($idTarea, $idUsuario, RedContadores::ESTADOS_TRABAJABLES) !== null;
    }

    public function registrarSalida(int $idUsuario, array $tarea, string $motivo): void
    {
        $this->log->registrar($idUsuario, (int) $tarea['id_empresa'], 'RED_TAREA_SALIR', 'red_tareas', (int) $tarea['id'],
            null, ['motivo' => $motivo]);
    }
}
