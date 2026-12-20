<?php
/**
 * Configuración GLOBAL del Asistente IA de Estados Financieros (fase 5): encendido general,
 * modelo, créditos por consulta y por propuesta, consultas por usuario y día y vueltas de
 * herramientas por pregunta, más el consumo de todas las empresas. Solo nivel 3, en
 * /config/asistente-ajustes-eeff. Tabla eeff_asistente_config_global (una fila, sin id_empresa).
 */

declare(strict_types=1);

namespace App\Services;

use App\repositories\modulos\AjustesEeffRepository;
use App\Rules\modulos\AjustesEeffRules;

class AjustesEeffGlobalService
{
    public function __construct(
        private AjustesEeffRepository $repo,
        private LogSistemaService $log,
    ) {
    }

    public static function crear(): self
    {
        return new self(new AjustesEeffRepository(), new LogSistemaService());
    }

    public function disponible(): bool
    {
        return $this->repo->disponible() && $this->repo->fase5Disponible();
    }

    public function config(): array
    {
        return $this->repo->configGlobal();
    }

    public function consumo(int $dias = 30): array
    {
        $c = $this->repo->consumoGlobal(max(1, min(366, $dias)));
        $c['totales'] = array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, (array) $c['totales']);
        return $c;
    }

    public function guardar(array $in, int $idUsuario): void
    {
        $d = AjustesEeffRules::configGlobal($in);
        // Transacción propia solo si no hay una abierta (el commit del repositorio cerraría la del llamador).
        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $antes = $this->repo->guardarConfigGlobal($d, $idUsuario);
            $this->log->registrar($idUsuario, null, 'actualizar', 'eeff_asistente_config_global', 1,
                $antes ? array_intersect_key($antes, $d) : null, $d);
            if ($propia) {
                $this->repo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia) {
                $this->repo->rollBack();
            }
            throw $e;
        }
    }
}
