<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use Exception;

/**
 * Validaciones al marcar un periodo del ATS como presentado en el SRI.
 */
class AtsPresentacionRules
{
    /**
     * @param array{mes:string, anio:string, fecha_presentacion:string, numero_comprobante:?string, observacion:?string} $d
     * @throws Exception Con todos los errores juntos.
     */
    public function validar(array $d, ?string $hoy = null): void
    {
        $errores = [];
        $hoy = $hoy ?? date('Y-m-d');

        $mes  = (string) ($d['mes'] ?? '');
        $anio = (string) ($d['anio'] ?? '');
        if (!preg_match('/^(0[1-9]|1[0-2])$/', $mes) || !preg_match('/^\d{4}$/', $anio)) {
            $errores[] = 'Periodo inválido.';
        }

        $fecha = (string) ($d['fecha_presentacion'] ?? '');
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if ($dt === false || $dt->format('Y-m-d') !== $fecha) {
            $errores[] = 'La fecha de presentación es obligatoria (dd-mm-aaaa).';
        } else {
            if ($fecha > $hoy) {
                $errores[] = 'La fecha de presentación no puede ser posterior a hoy.';
            }
            // El anexo de un mes se presenta cuando ese mes ya terminó.
            if ($errores === [] && $fecha < "{$anio}-{$mes}-01") {
                $errores[] = 'La fecha de presentación no puede ser anterior al periodo que se declara.';
            }
        }

        if (mb_strlen((string) ($d['numero_comprobante'] ?? '')) > 50) {
            $errores[] = 'El número de comprobante del SRI admite hasta 50 caracteres.';
        }
        if (mb_strlen((string) ($d['observacion'] ?? '')) > 300) {
            $errores[] = 'La observación admite hasta 300 caracteres.';
        }

        if ($errores !== []) {
            throw new Exception(implode(' ', $errores));
        }
    }
}
