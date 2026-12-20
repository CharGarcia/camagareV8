<?php
/**
 * Configuración por empresa del Asistente IA de Estados Financieros (fase 3, §7 y §11 del diseño):
 * cuentas protegidas (siempre rojo o siempre amarillo) y topes por propuesta (líneas y monto).
 * La administran los niveles 2 y 3 desde el panel del asistente.
 */

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AjustesEeffRepository;
use App\Rules\modulos\AjustesEeffRules;
use App\Services\LogSistemaService;

class AjustesEeffConfigService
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
        return $this->repo->fase3Disponible();
    }

    /** Lo que muestra la ventana de configuración. */
    public function vista(int $idEmpresa): array
    {
        $c = $this->repo->config($idEmpresa);
        return [
            'max_lineas' => $c ? (int) $c['max_lineas'] : AjustesEeffRules::MAX_LINEAS_PROPUESTA,
            'max_monto' => $c && $c['max_monto'] !== null ? (float) $c['max_monto'] : null,
            'max_lineas_config' => AjustesEeffRules::MAX_LINEAS_CONFIG,
            'protegidas' => array_map(fn ($r) => [
                'id' => (int) $r['id'], 'codigo' => $r['codigo'], 'nombre' => $r['nombre'], 'nivel' => $r['nivel'],
                'motivo' => $r['motivo'], 'creado_por' => $r['creado_por'],
                'creado' => date('d-m-Y H:i:s', strtotime((string) $r['created_at'])),
            ], $this->repo->listarProtegidas($idEmpresa)),
            'cuentas' => array_map(fn ($r) => $r['codigo'] . ' ' . $r['nombre'], $this->repo->cuentasMovimiento($idEmpresa)),
        ];
    }

    public function guardarTopes(array $in, int $idEmpresa, int $idUsuario): void
    {
        $d = AjustesEeffRules::config($in);
        $this->enTransaccion(function () use ($d, $idEmpresa, $idUsuario): void {
            $antes = $this->repo->guardarConfig($idEmpresa, $d['max_lineas'], $d['max_monto'], $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $antes ? 'actualizar' : 'crear', 'eeff_ajustes_config', $antes ? (int) $antes['id'] : null,
                $antes ? ['max_lineas' => (int) $antes['max_lineas'], 'max_monto' => $antes['max_monto']] : null, $d);
        });
    }

    public function protegerCuenta(array $in, int $idEmpresa, int $idUsuario): void
    {
        $d = AjustesEeffRules::protegida($in);
        $cuenta = $this->repo->cuentasPorCodigo($idEmpresa, [$d['codigo']])[$d['codigo']] ?? null;
        if ($cuenta === null) {
            throw new \InvalidArgumentException('La cuenta ' . $d['codigo'] . ' no existe en el plan de cuentas.');
        }
        $this->enTransaccion(function () use ($d, $cuenta, $idEmpresa, $idUsuario): void {
            [$id, $antes] = $this->repo->guardarProtegida($idEmpresa, $cuenta['id'], $d['nivel'], $d['motivo'], $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $antes ? 'actualizar' : 'crear', 'eeff_cuentas_protegidas', $id,
                $antes ? ['nivel' => $antes['nivel'], 'motivo' => $antes['motivo']] : null,
                ['cuenta' => $cuenta['codigo'] . ' ' . $cuenta['nombre'], 'nivel' => $d['nivel'], 'motivo' => $d['motivo']]);
        });
    }

    public function quitarProtegida(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($id, $idEmpresa, $idUsuario): void {
            $p = $this->repo->getProtegida($id, $idEmpresa);
            if ($p === null) {
                throw new \InvalidArgumentException('La cuenta protegida no existe.');
            }
            $this->repo->eliminarProtegida($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'eeff_cuentas_protegidas', $id,
                ['id_cuenta_contable' => (int) $p['id_cuenta_contable'], 'nivel' => $p['nivel'], 'motivo' => $p['motivo']], null);
        });
    }

    private function enTransaccion(callable $fn): void
    {
        if ($this->repo->enTransaccion()) {
            $fn();
            return;
        }
        $this->repo->beginTransaction();
        try {
            $fn();
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }
}
