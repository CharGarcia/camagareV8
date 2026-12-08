<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Exoneraciones del Impuesto a la Renta de personas naturales que se restan de la
 * BASE IMPONIBLE (no del impuesto). Única fuente de la regla: la usan el Anexo RDEP
 * (empleados) y la Declaración de Impuesto a la Renta (formulario 102).
 *
 *  - Discapacidad (titular o sustituto, grado >= 30 %): 60/70/80/100 % de 2 fracciones
 *    básicas desgravadas según el grado (CatalogoRdep::porcentajeExoneracionDiscapacidad).
 *  - Tercera edad (65 años o más): hasta 1 fracción básica desgravada.
 *
 * No se aplican a la vez: se toma la más beneficiosa. Ninguna deja la base en negativo.
 */
final class ExoneracionRenta
{
    /**
     * Fracción básica desgravada del año: el límite del tramo al 0 % de la tabla
     * progresiva (impuesto_renta_tramos). 0 si la tabla no está cargada.
     */
    public static function fraccionBasica(array $tramos): float
    {
        $fb = 0.0;
        foreach ($tramos as $t) {
            if ((float) $t['porcentaje_excedente'] == 0.0 && (float) $t['impuesto_fraccion_basica'] == 0.0 && $t['exceso_hasta'] !== null) {
                $fb = max($fb, (float) $t['exceso_hasta']);
            }
        }
        return round($fb, 2);
    }

    /**
     * @param float $base           base imponible antes de exoneraciones
     * @param float $fraccionBasica fracción básica desgravada del año
     * @param bool  $discapacidad   titular o sustituto de una persona con discapacidad
     * @param int   $grado          grado de discapacidad (0..100)
     * @param bool  $terceraEdad    65 años o más al cierre del ejercicio
     * @return array{discapacidad: float, tercera_edad: float, pct_discapacidad: int, base: float}
     *               montos exonerados, % de la exoneración por discapacidad y base resultante
     */
    public static function calcular(float $base, float $fraccionBasica, bool $discapacidad, int $grado, bool $terceraEdad): array
    {
        $tope = max(0.0, round($base, 2));
        $fb = max(0.0, round($fraccionBasica, 2));

        $exoTer = $terceraEdad ? min($fb, $tope) : 0.0;
        $exoDis = 0.0;
        $pct = 0;
        if ($discapacidad) {
            $pct = CatalogoRdep::porcentajeExoneracionDiscapacidad($grado);
            if ($pct > 0) {
                $exoDis = min(round(2 * $fb * $pct / 100, 2), $tope);
            }
        }
        if ($exoDis > 0 && $exoTer > 0) {
            if ($exoDis >= $exoTer) $exoTer = 0.0; else $exoDis = 0.0;
        }
        $exoDis = round($exoDis, 2);
        $exoTer = round($exoTer, 2);

        return [
            'discapacidad'     => $exoDis,
            'tercera_edad'     => $exoTer,
            'pct_discapacidad' => $pct,
            'base'             => round(max(0.0, $tope - $exoDis - $exoTer), 2),
        ];
    }
}
