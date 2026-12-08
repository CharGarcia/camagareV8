<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validaciones de la Declaración de Impuesto a la Renta: el período y los ajustes manuales
 * que el usuario escribe en pantalla (porcentajes, cargas familiares, valores que el sistema
 * no conoce). Devuelven los valores ya saneados para que el Service no vuelva a limpiarlos.
 */
class DeclaracionRentaRules
{
    public const CARGAS_MAX = 5;

    /** Condición de discapacidad del contribuyente: no aplica, titular o sustituto. */
    public const DISCAPACIDAD = ['no', 'titular', 'sustituto'];

    /** Montos de relación de dependencia (clave => nombre para los mensajes). */
    public const DEPENDENCIA = [
        'dep_ingresos_gravados' => 'ingresos gravados en relación de dependencia',
        'dep_aporte_iess'       => 'aporte personal al IESS',
        'dep_ingresos_exentos'  => 'ingresos exentos en relación de dependencia',
        'dep_retencion'         => 'retención del empleador',
    ];

    /** Año fiscal válido (entre 2000 y el año en curso + 1). */
    public function validarAnio($anio): int
    {
        $a = (int) $anio;
        $max = (int) date('Y') + 1;
        if ($a < 2000 || $a > $max) {
            throw new \InvalidArgumentException("Año fiscal inválido: {$anio}.");
        }
        return $a;
    }

    /**
     * Ajustes manuales. Claves admitidas (todas opcionales):
     *  - cargas_familiares (0..5), caso_especial (0/1)
     *  - discapacidad ('no' | 'titular' | 'sustituto'), grado_discapacidad (0..100), tercera_edad (0/1)
     *  - otros_ingresos, otras_deducciones, gastos_no_deducibles, rentas_exentas,
     *    deducciones_adicionales, amortizacion_perdidas, anticipo_pagado,
     *    credito_anios_anteriores, otros_creditos  (montos >= 0)
     *  - dep_ingresos_gravados, dep_aporte_iess, dep_ingresos_exentos, dep_retencion
     *    (relación de dependencia, montos >= 0; el aporte no puede superar los ingresos)
     *  - participacion_trabajadores_pct, tarifa_pct (0..100)
     *  - fuente ('documentos' | 'contabilidad')
     */
    public function validarAjustes(array $in): array
    {
        $out = [];

        $cargas = (int) ($in['cargas_familiares'] ?? 0);
        if ($cargas < 0 || $cargas > self::CARGAS_MAX) {
            throw new \InvalidArgumentException('Las cargas familiares deben estar entre 0 y ' . self::CARGAS_MAX . '.');
        }
        $out['cargas_familiares'] = $cargas;
        $out['caso_especial'] = !empty($in['caso_especial']) && (string) $in['caso_especial'] !== '0';

        // Exoneraciones de la base imponible (personas naturales): discapacidad y tercera edad.
        $discap = (string) ($in['discapacidad'] ?? 'no');
        $out['discapacidad'] = in_array($discap, self::DISCAPACIDAD, true) ? $discap : 'no';
        $grado = $in['grado_discapacidad'] ?? 0;
        if ($grado !== '' && $grado !== null && !is_numeric($grado)) {
            throw new \InvalidArgumentException('El grado de discapacidad no es numérico.');
        }
        $grado = (int) round((float) ($grado === '' || $grado === null ? 0 : $grado));
        if ($grado < 0 || $grado > 100) {
            throw new \InvalidArgumentException('El grado de discapacidad debe estar entre 0 y 100.');
        }
        $out['grado_discapacidad'] = $out['discapacidad'] === 'no' ? 0 : $grado;
        $out['tercera_edad'] = !empty($in['tercera_edad']) && (string) $in['tercera_edad'] !== '0';

        foreach (['otros_ingresos', 'otras_deducciones', 'gastos_no_deducibles', 'rentas_exentas',
                  'deducciones_adicionales', 'amortizacion_perdidas', 'anticipo_pagado',
                  'credito_anios_anteriores', 'otros_creditos'] as $k) {
            $out[$k] = $this->monto($in[$k] ?? 0, $k);
        }

        // Relación de dependencia (formulario 107 de cada empleador, personas naturales).
        foreach (self::DEPENDENCIA as $k => $nombre) {
            $out[$k] = $this->monto($in[$k] ?? 0, $nombre);
        }
        if ($out['dep_aporte_iess'] > $out['dep_ingresos_gravados']) {
            throw new \InvalidArgumentException('El aporte personal al IESS no puede ser mayor que los ingresos gravados en relación de dependencia.');
        }

        $out['participacion_trabajadores_pct'] = $this->porcentaje($in['participacion_trabajadores_pct'] ?? 15, 'participación a trabajadores', 15.0);
        $out['tarifa_pct'] = $this->porcentaje($in['tarifa_pct'] ?? 25, 'tarifa del impuesto', 25.0);

        $fuente = (string) ($in['fuente'] ?? 'documentos');
        $out['fuente'] = in_array($fuente, ['documentos', 'contabilidad'], true) ? $fuente : 'documentos';

        return $out;
    }

    private function monto($v, string $campo): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        $v = str_replace(',', '', (string) $v);
        if (!is_numeric($v)) {
            throw new \InvalidArgumentException("El valor de '{$campo}' no es numérico.");
        }
        $f = round((float) $v, 2);
        if ($f < 0) {
            throw new \InvalidArgumentException("El valor de '{$campo}' no puede ser negativo.");
        }
        return $f;
    }

    private function porcentaje($v, string $campo, float $defecto): float
    {
        if ($v === null || $v === '') {
            return $defecto;
        }
        if (!is_numeric($v)) {
            throw new \InvalidArgumentException("El porcentaje de {$campo} no es numérico.");
        }
        $f = (float) $v;
        if ($f < 0 || $f > 100) {
            throw new \InvalidArgumentException("El porcentaje de {$campo} debe estar entre 0 y 100.");
        }
        return round($f, 2);
    }
}
