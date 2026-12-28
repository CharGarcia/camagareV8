<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use Exception;

class EmpleadoRules
{
    /**
     * Valida los datos obligatorios y lógica de negocio para un empleado.
     */
    public function validate(array $data): void
    {
        if (empty($data['tipo_id'])) {
            throw new Exception('El tipo de identificación es obligatorio.');
        }

        $identificacion = trim($data['identificacion'] ?? '');
        if (empty($identificacion)) {
            throw new Exception('La identificación es obligatoria.');
        }

        // Validación básica de cédula ecuatoriana si aplica
        if ($data['tipo_id'] === 'cedula' && strlen($identificacion) !== 10) {
            throw new Exception('La cédula debe tener exactamente 10 dígitos.');
        }

        if (empty($data['nombres_apellidos'])) {
            throw new Exception('Nombres y apellidos son obligatorios.');
        }

        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('El correo electrónico no tiene un formato válido.');
        }

        if (!empty($data['sexo']) && !in_array($data['sexo'], ['M', 'F', 'O'])) {
            throw new Exception('El sexo seleccionado no es válido.');
        }
        
        if (!empty($data['tipo_cuenta']) && !in_array($data['tipo_cuenta'], ['ahorros', 'corriente', 'virtual'])) {
            throw new Exception('El tipo de cuenta no es válido.');
        }

        if (!empty($data['fondos_reserva']) && !in_array($data['fondos_reserva'], ['rol', 'desde_anio', 'planilla', 'no_se_paga'])) {
            throw new Exception('Opción de fondos de reserva no válida.');
        }

        if (!empty($data['decimo_tercero']) && !in_array($data['decimo_tercero'], ['mensualiza', 'acumula', 'no_recibe'])) {
            throw new Exception('Opción de décimo tercero no válida.');
        }

        if (!empty($data['decimo_cuarto']) && !in_array($data['decimo_cuarto'], ['mensualiza', 'acumula', 'no_recibe'])) {
            throw new Exception('Opción de décimo cuarto no válida.');
        }

        if (!empty($data['vacaciones']) && !in_array($data['vacaciones'], ['provisiona', 'mensualiza', 'no_provisiona'], true)) {
            throw new Exception('Opción de vacaciones no válida.');
        }

        // El desahucio solo se paga al terminar la relación laboral: no se mensualiza.
        if (!empty($data['desahucio']) && !in_array($data['desahucio'], ['provisiona', 'no_provisiona'], true)) {
            throw new Exception('Opción de desahucio no válida.');
        }

        if (array_key_exists('porcentaje_discapacidad', $data)) {
            $pct = (int) $data['porcentaje_discapacidad'];
            if ($pct < 0 || $pct > 100) {
                throw new Exception('El porcentaje de discapacidad debe estar entre 0 y 100.');
            }
            if (($data['discapacidad'] ?? 'no') === 'si' && $pct <= 0) {
                throw new Exception('Indique el porcentaje de discapacidad que consta en el carné (lo usa el Anexo RDEP).');
            }
        }

        if (!empty($data['region']) && !in_array($data['region'], ['costa', 'sierra', 'oriente', 'insular'])) {
            throw new Exception('Región seleccionada no válida.');
        }

        if (isset($data['sueldo_base']) && floatval($data['sueldo_base']) < 0) {
            throw new Exception('El sueldo base no puede ser negativo.');
        }

        if (isset($data['valor_semanal']) && floatval($data['valor_semanal']) < 0) {
            throw new Exception('El valor semanal no puede ser negativo.');
        }

        if (isset($data['valor_quincena']) && floatval($data['valor_quincena']) < 0) {
            throw new Exception('El valor de quincena no puede ser negativo.');
        }

        if (!empty($data['atraso_modo']) && !in_array($data['atraso_modo'], ['descuento', 'no_descuenta', 'informativo_reg'], true)) {
            throw new Exception('El tratamiento de atrasos seleccionado no es válido.');
        }

        if (!empty($data['periodos']) && is_array($data['periodos'])) {
            $this->validatePeriodos($data['periodos']);
        }
    }

    /**
     * ¿Queda lugar para un empleado activo más? $cupo viene de EmpleadoRepository::getCupo()
     * (null = sin límite) y no debe contar al empleado que se está activando.
     */
    public function validarCupo(?array $cupo): void
    {
        if ($cupo !== null && $cupo['activos'] >= $cupo['max']) {
            throw new Exception(
                "El plan de la empresa permite {$cupo['max']} empleados activos y ya tiene {$cupo['activos']}. "
                . 'Inactive a un empleado que ya no trabaje o solicite ampliar el plan.'
            );
        }
    }

    /**
     * Valida el conjunto de períodos de empleo (ingreso/salida). Reglas:
     *  - No puede haber un período sin fecha de salida salvo el más reciente (no se
     *    permite agregar un período nuevo mientras exista uno anterior abierto).
     *  - La salida no puede ser anterior al ingreso.
     *  - Los períodos no pueden solaparse.
     */
    public function validatePeriodos(array $periodos): void
    {
        $ps = array_values(array_filter($periodos, fn($p) => !empty($p['fecha_ingreso'])));
        foreach ($ps as $p) $this->validarRangoPeriodo($p);

        if (count($ps) <= 1) return;

        // Ordenar por fecha de ingreso ascendente
        usort($ps, fn($a, $b) => strcmp($this->dia($a['fecha_ingreso']), $this->dia($b['fecha_ingreso'])));
        $n = count($ps);

        foreach ($ps as $i => $p) {
            $esUltimo = ($i === $n - 1);
            if (!$esUltimo && empty($p['fecha_salida'])) {
                throw new Exception('No puede agregar un nuevo período mientras exista un período anterior sin fecha de salida. Registre primero la fecha de salida del período abierto.');
            }
            if ($i > 0) {
                $prevSal = $ps[$i - 1]['fecha_salida'] ?? null;
                if (!empty($prevSal) && $this->dia($p['fecha_ingreso']) <= $this->dia($prevSal)) {
                    throw new Exception('Los períodos no pueden solaparse: la fecha de ingreso debe ser posterior a la fecha de salida del período anterior.');
                }
            }
        }
    }

    private function validarRangoPeriodo(array $p): void
    {
        $ing = $p['fecha_ingreso'] ?? null;
        $sal = $p['fecha_salida'] ?? null;
        if (!empty($ing) && !empty($sal) && $this->dia($sal) < $this->dia($ing)) {
            throw new Exception('La fecha de salida no puede ser anterior a la fecha de ingreso.');
        }
    }

    private function dia($fecha): string
    {
        return substr((string) $fecha, 0, 10);
    }
}
