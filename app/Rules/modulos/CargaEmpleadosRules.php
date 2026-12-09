<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\DigitoVerificador;
use RuntimeException;

/**
 * Validaciones de Carga de Empleados. Las reglas de la ficha (formato de correo,
 * opciones válidas, etc.) las vuelve a aplicar EmpleadoRules al guardar.
 */
class CargaEmpleadosRules
{
    public const REGIONES = ['costa', 'sierra', 'oriente', 'insular'];

    /** Antes de proponer la creación: lo mínimo para que EmpleadoService::crear no falle. */
    public function validarNuevo(array $d): void
    {
        $ced = (string) ($d['identificacion'] ?? '');
        if (($d['tipo_id'] ?? '') === 'cedula') {
            if (!preg_match('/^\d{10}$/', $ced)) {
                throw new RuntimeException('La cédula debe tener exactamente 10 dígitos.');
            }
            if (!DigitoVerificador::cedulaValida($ced)) {
                throw new RuntimeException('La cédula no es válida (dígito verificador).');
            }
        }
        if (trim((string) ($d['nombres_apellidos'] ?? '')) === '') {
            throw new RuntimeException('Falta el nombre del empleado.');
        }
        if ((float) ($d['sueldo_base'] ?? 0) < 0) {
            throw new RuntimeException('El sueldo no puede ser negativo.');
        }
        (new EmpleadoRules())->validate($d);
    }

    /** Fecha de ingreso elegida en pantalla: Y-m-d válida o ''. */
    public function fecha(string $v): string
    {
        $v = trim($v);
        if ($v === '') {
            return '';
        }
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            throw new RuntimeException('La fecha de ingreso no es válida.');
        }
        if ($v > date('Y-m-d', strtotime('+1 year'))) {
            throw new RuntimeException('La fecha de ingreso está demasiado lejos en el futuro.');
        }
        return $v;
    }

    /** Región elegida para un empleado en la revisión: debe ser una de las válidas. */
    public function regionEstricta(string $v): string
    {
        $v = strtolower(trim($v));
        if (!in_array($v, self::REGIONES, true)) {
            throw new RuntimeException('La región no es válida.');
        }
        return $v;
    }

    public function region(string $v): string
    {
        $v = strtolower(trim($v));
        return in_array($v, self::REGIONES, true) ? $v : 'costa';
    }
}
