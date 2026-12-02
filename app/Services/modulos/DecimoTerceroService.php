<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\DecimoTerceroRepository;
use App\Rules\modulos\DecimoTerceroRules;
use App\Services\LogSistemaService;
use Exception;

class DecimoTerceroService
{
    private DecimoTerceroRepository $repo;
    private DecimoTerceroRules $rules;
    private LogSistemaService $log;
    private DecimoTerceroCalculoService $calc;

    public function __construct(DecimoTerceroRepository $repo, DecimoTerceroRules $rules, LogSistemaService $log)
    {
        $this->repo = $repo;
        $this->rules = $rules;
        $this->log = $log;
        $this->calc = new DecimoTerceroCalculoService();
    }

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, array $ordenMulti = []): array
    {
        return $this->repo->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $ordenMulti);
    }

    /** Años con declaración, para el select del modal de filtros. */
    public function getAniosListado(int $idEmpresa): array
    {
        return $this->repo->getAniosListado($idEmpresa);
    }

    public function getCabecera(int $id, int $idEmpresa): ?array
    {
        return $this->repo->findById($id, $idEmpresa);
    }

    public function getDetalle(int $idCabecera, int $idEmpresa): array
    {
        $filas = $this->repo->getDetalle($idCabecera, $idEmpresa);
        // Sugerido de "fuera del sistema" por fila (la pantalla lo ofrece con un clic).
        foreach ($filas as &$f) {
            $fuera = (float) ($f['ingresos_fuera_sistema'] ?? 0);
            $ganadoRoles = max(0.0, round((float) $f['total_ganado'] - $fuera, 2));
            $meses = ($f['meses_con_rol'] ?? null) === null ? null : (int) $f['meses_con_rol'];
            $f['fuera_sugerido'] = $this->calc->sugeridoFueraSistema((float) ($f['sueldo_base'] ?? 0), (int) $f['dias_laborados'], $ganadoRoles, $meses);
        }
        unset($f);
        return $filas;
    }

    /**
     * Calcula (o recalcula) la declaración de un año: trae empleados activos,
     * agrega el total ganado en el período (dic año anterior - nov año actual)
     * desde los roles MENSUAL, y guarda cabecera + detalle.
     */
    public function calcular(int $idEmpresa, int $anio, string $baseCalculo, int $idUsuario): int
    {
        $this->rules->validarCalculo(['anio' => $anio, 'base_calculo' => $baseCalculo]);

        $existente = $this->repo->findCabeceraBorrador($idEmpresa, $anio);
        $anteriores = [];
        // Empleados con pago (Egreso) ya registrado: sus filas NO se tocan (ni se
        // recalculan ni se pisan sus datos); solo se recalculan los que faltan por pagar.
        $pagados = [];
        $totalValorPagados = 0.0;
        if ($existente) {
            $idExistente = (int) $existente['id'];
            $idsPagados = array_flip($this->repo->getEmpleadosPagados($idExistente));
            foreach ($this->repo->getDetalle($idExistente, $idEmpresa) as $d) {
                $idEmp = (int) $d['id_empleado'];
                if (isset($idsPagados[$idEmp])) {
                    $pagados[$idEmp] = true;
                    $totalValorPagados += (float) $d['valor'];
                } else {
                    $anteriores[$idEmp] = $d;
                }
            }
        }

        $periodo = $this->calc->periodoNacional($anio);
        $soloIess = $baseCalculo === 'solo_iess';

        $empleados = $this->repo->getEmpleadosActivos($idEmpresa);

        $filas = [];
        $totalValor = $totalValorPagados;
        foreach ($empleados as $emp) {
            $idEmp = (int) $emp['id'];
            if (isset($pagados[$idEmp])) continue; // ya pagado: no se recalcula ni se pisa

            // Al recalcular, se conservan los campos que el usuario edita a mano en la
            // grilla (tipo de pago, discapacidad, retención, nombres) y solo se
            // recalculan los campos derivados (días, total ganado, valor, mensualiza).
            $prev = $anteriores[$idEmp] ?? null;

            $periodos = $this->repo->getPeriodosEmpleado($idEmp, $idEmpresa);
            $dias = $this->calc->diasLaborados360($periodos, $periodo['fecha_desde'], $periodo['fecha_hasta']);
            if ($dias <= 0) continue; // ningún período del empleado cae dentro del rango de esta declaración

            // total_ganado = lo que suman los roles del sistema + lo ganado en meses que
            // no tienen rol aquí (empleado que ya trabajaba antes de usar el sistema).
            // Ese segundo valor lo escribe el usuario en la grilla y se conserva al recalcular.
            $ganadoRoles = $this->repo->getTotalGanadoEmpleado($idEmp, $idEmpresa, $periodo['fecha_desde'], $periodo['fecha_hasta'], $soloIess);
            $mesesConRol = $this->repo->getMesesConRolEmpleado($idEmp, $idEmpresa, $periodo['fecha_desde'], $periodo['fecha_hasta']);
            // Fuera del sistema: lo que escribió el usuario se conserva tal cual. Si no escribió
            // nada y la base es "solo IESS", se aplica el sugerido (sueldo base ÷ 30 × días −
            // ganado en roles) a quien le faltan meses de rol; se recalcula en cada corrida,
            // así no se duplica si después se cargan los roles que faltaban.
            $fueraManual = $prev && $this->truthy($prev['fuera_sistema_manual'] ?? false);
            if ($fueraManual) {
                $fueraSistema = round((float) ($prev['ingresos_fuera_sistema'] ?? 0), 2);
            } elseif ($soloIess) {
                $fueraSistema = $this->calc->sugeridoFueraSistema((float) ($emp['sueldo_base'] ?? 0), $dias, $ganadoRoles, $mesesConRol);
            } else {
                $fueraSistema = 0.0;
            }
            $totalGanado = round($ganadoRoles + $fueraSistema, 2);
            $mensualiza = ($emp['decimo_tercero'] ?? '') === 'mensualiza';
            $valor = $this->calc->valor($totalGanado, $mensualiza);
            $totalValor += $valor;

            if ($prev) {
                $nombres = (string) $prev['nombres'];
                $apellidos = (string) $prev['apellidos'];
            } else {
                [$nombres, $apellidos] = $this->partirNombreCompleto((string) $emp['nombres_apellidos']);
            }

            $filas[] = [
                'id_empleado'       => $idEmp,
                'identificacion'    => $emp['identificacion'],
                'nombres'           => $nombres,
                'apellidos'         => $apellidos,
                'sexo'              => $emp['sexo'],
                'codigo_ocupacion'  => $emp['codigo_sectorial_iess'],
                'dias_laborados'    => $dias,
                'total_ganado'      => $totalGanado,
                'ingresos_fuera_sistema' => $fueraSistema,
                'fuera_sistema_manual' => $fueraManual,
                'meses_con_rol'     => $mesesConRol,
                'valor'            => $valor,
                'mensualiza'        => $mensualiza,
                // Ver mismo comentario en DecimoCuartoService::calcular(): no adivinar
                // 'A' a partir del número de cuenta de la ficha (esa cuenta es la del rol,
                // no necesariamente cómo se paga el décimo tercero) — default neutro 'P'.
                'tipo_pago'         => $prev ? (string) $prev['tipo_pago'] : 'P',
                'discapacidad'      => $prev ? $this->truthy($prev['discapacidad']) : (bool) $emp['discapacidad'],
                'valor_retencion'   => $prev ? (float) $prev['valor_retencion'] : (float) $emp['valor_retencion_judicial'],
            ];
        }

        $totalEmpleados = count($filas) + count($pagados);

        $this->repo->beginTransaction();
        try {
            if ($existente) {
                $idCabecera = (int) $existente['id'];
                $this->repo->limpiarDetalle($idCabecera, array_keys($pagados));
                $this->repo->actualizarBaseCalculo($idCabecera, $baseCalculo);
            } else {
                $idCabecera = $this->repo->crearCabecera([
                    'id_empresa'        => $idEmpresa,
                    'anio'              => $anio,
                    'fecha_desde'       => $periodo['fecha_desde'],
                    'fecha_hasta'       => $periodo['fecha_hasta'],
                    'fecha_limite_pago' => $periodo['fecha_limite'],
                    'base_calculo'      => $baseCalculo,
                    'id_usuario'        => $idUsuario,
                ]);
            }
            $this->repo->insertDetalleMasivo($idCabecera, $idEmpresa, $filas, $idUsuario);
            $this->repo->actualizarTotales($idCabecera, $totalEmpleados, round($totalValor, 2), 'calculado');
            $this->log->registrar($idUsuario, $idEmpresa, $existente ? 'RECALCULAR' : 'CALCULAR', 'decimo_tercero_cabecera', $idCabecera, $existente, [
                'anio' => $anio, 'base_calculo' => $baseCalculo, 'total_empleados' => $totalEmpleados, 'total_valor' => round($totalValor, 2),
            ]);
            $this->repo->commit();
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }

        return $idCabecera;
    }

    /**
     * Ajusta tipo_pago/discapacidad/retención/nombres/ingresos fuera del sistema de
     * una fila antes de exportar o pagar.
     *
     * "Ingresos fuera del sistema" es lo que el empleado ganó en los meses del período
     * que no tienen rol aquí. Al cambiarlo: total_ganado = (lo de los roles) + ese
     * valor, se recalcula el valor (÷12, o 0 si mensualiza) y el total de la cabecera.
     * El total ganado ya no se escribe directo: así queda a la vista cuánto viene de
     * los roles y cuánto se agregó, y el recálculo no lo pisa.
     */
    public function actualizarDetalleEmpleado(int $idDetalle, int $idEmpresa, array $campos, int $idUsuario): void
    {
        unset($campos['total_ganado'], $campos['valor']); // derivados: nunca llegan de la pantalla
        $this->rules->validarDetalle($campos);

        if (!array_key_exists('ingresos_fuera_sistema', $campos)) {
            $ok = $this->repo->actualizarDetalle($idDetalle, $idEmpresa, $campos, $idUsuario);
            if (!$ok) throw new Exception('No se pudo actualizar el registro (verifique los campos enviados).');
            return;
        }

        $this->repo->beginTransaction();
        try {
            $this->repo->lockDetalle($idDetalle);
            $fila = $this->repo->getDetalleFila($idDetalle, $idEmpresa);
            if (!$fila) throw new Exception('Registro no encontrado.');

            $fueraAntes = round((float) ($fila['ingresos_fuera_sistema'] ?? 0), 2);
            $fueraNuevo = round((float) $campos['ingresos_fuera_sistema'], 2);
            $ganadoRoles = max(0.0, round((float) $fila['total_ganado'] - $fueraAntes, 2));
            $mensualiza = $this->truthy($fila['mensualiza']);

            $campos['ingresos_fuera_sistema'] = $fueraNuevo;
            $campos['fuera_sistema_manual'] = true; // escrito o aceptado por el usuario: el recálculo ya no lo toca
            $campos['total_ganado'] = round($ganadoRoles + $fueraNuevo, 2);
            $campos['valor'] = $this->calc->valor($campos['total_ganado'], $mensualiza);

            $ok = $this->repo->actualizarDetalle($idDetalle, $idEmpresa, $campos, $idUsuario);
            if (!$ok) throw new Exception('No se pudo actualizar el registro (verifique los campos enviados).');
            $this->repo->recalcularTotalValor((int) $fila['id_cabecera'], $idEmpresa);

            $this->log->registrar($idUsuario, $idEmpresa, 'INGRESOS_FUERA_SISTEMA', 'decimo_tercero_cabecera', (int) $fila['id_cabecera'], [
                'id_empleado' => (int) $fila['id_empleado'], 'identificacion' => $fila['identificacion'],
                'ingresos_fuera_sistema' => $fueraAntes, 'total_ganado' => (float) $fila['total_ganado'], 'valor' => (float) $fila['valor'],
            ], [
                'id_empleado' => (int) $fila['id_empleado'], 'identificacion' => $fila['identificacion'],
                'ingresos_fuera_sistema' => $fueraNuevo, 'total_ganado' => $campos['total_ganado'], 'valor' => $campos['valor'],
            ]);
            $this->repo->commit();
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    public function anular(int $idCabecera, int $idEmpresa, int $idUsuario): void
    {
        $cab = $this->repo->findById($idCabecera, $idEmpresa);
        if (!$cab) throw new Exception('Declaración no encontrada.');
        $this->rules->validarAnulacion($cab, $this->repo->tienePagos($idCabecera));

        $this->repo->beginTransaction();
        try {
            $this->repo->eliminarLogico($idCabecera, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ANULAR', 'decimo_tercero_cabecera', $idCabecera, $cab, null);
            $this->repo->commit();
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /**
     * Divide "Nombres y Apellidos" (campo único del sistema) en dos mitades de
     * palabras (convención local: nombres primero, luego apellidos). Es un punto
     * de partida editable — el usuario lo ajusta en la grilla antes de exportar.
     * @return array{0:string,1:string}
     */
    private function partirNombreCompleto(string $completo): array
    {
        $partes = preg_split('/\s+/', trim($completo)) ?: [];
        $n = count($partes);
        if ($n <= 1) return [$completo, ''];
        $mitad = (int) ceil($n / 2);
        return [
            implode(' ', array_slice($partes, 0, $mitad)),
            implode(' ', array_slice($partes, $mitad)),
        ];
    }

    private function truthy($v): bool
    {
        if (is_bool($v)) return $v;
        return in_array(strtolower((string) $v), ['1', 't', 'true'], true);
    }
}
