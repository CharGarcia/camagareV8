<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/** Mis Finanzas: valida y normaliza lo que escribe la persona. Los mensajes se muestran tal cual. */
class MisFinanzasRules
{
    public const MONTO_MAX = 9999999.99;
    public const PLAZO_MAX = 360;

    public const USOS_CUENTA = ['diario' => 'Para gastar', 'ahorro' => 'Ahorro para emergencias'];
    public const TIPOS_DEUDA = ['prestamo' => 'Préstamo', 'tarjeta' => 'Tarjeta de crédito', 'compra' => 'Compra a cuotas'];
    public const CLASES      = ['fija' => 'No la puedo bajar', 'ajustable' => 'La puedo bajar un poco', 'prescindible' => 'Puedo vivir sin ella'];
    public const TIPOS_SIMULACION = [
        'compra'        => 'Compro algo',
        'prestamo'      => 'Pido un préstamo',
        'cobro'         => 'Cobro lo que me deben',
        'cuanto'        => 'Quiero una sola deuda: ¿cuánto pido?',
        'unir'          => 'Uno mis deudas en un préstamo',
        'mas_gasto'     => 'Tengo un gasto nuevo cada mes',
        'menos_gasto'   => 'Bajo mis gastos',
        'mas_ingreso'   => 'Gano más',
        'menos_ingreso' => 'Gano menos',
    ];

    public const TIPOS_RECORDATORIO = ['pagar' => 'Pagar', 'cobrar' => 'Cobrar', 'facturar' => 'Facturar', 'otro' => 'Otro'];
    public const REPITE       = ['no' => 'Una sola vez', 'mes' => 'Cada mes', 'anio' => 'Cada año'];
    public const ANTICIPACION = [0 => 'El mismo día', 1 => 'Un día antes', 3 => 'Tres días antes', 7 => 'Una semana antes'];
    public const POSPONER     = [1 => 'Mañana', 3 => 'En tres días', 7 => 'En una semana'];

    public function monto(mixed $v, string $campo = 'el valor', bool $permiteCero = false): float
    {
        $v = is_string($v) ? str_replace(' ', '', trim($v)) : $v;
        if (!is_numeric($v)) {
            throw new \InvalidArgumentException("Escriba {$campo} con números. Use punto para los centavos.");
        }
        $n = round((float) $v, 2);
        if ($n < 0 || (!$permiteCero && $n < 0.01)) {
            throw new \InvalidArgumentException(ucfirst($campo) . ' debe ser mayor que cero.');
        }
        if ($n > self::MONTO_MAX) {
            throw new \InvalidArgumentException(ucfirst($campo) . ' es demasiado alto. Revíselo.');
        }
        return $n;
    }

    /** null = no la sabe. */
    public function tasa(mixed $v): ?float
    {
        $v = trim((string) ($v ?? ''));
        if ($v === '') {
            return null;
        }
        if (!is_numeric($v) || (float) $v < 0 || (float) $v > 100) {
            throw new \InvalidArgumentException('El interés anual debe estar entre 0 y 100. Si no lo sabe, déjelo vacío.');
        }
        return round((float) $v, 4);
    }

    public function plazo(mixed $v): int
    {
        if (!is_numeric($v) || (float) $v != (int) $v || (int) $v < 1 || (int) $v > self::PLAZO_MAX) {
            throw new \InvalidArgumentException('El número de cuotas debe estar entre 1 y ' . self::PLAZO_MAX . '.');
        }
        return (int) $v;
    }

    public function fecha(mixed $v): string
    {
        $v = trim((string) $v);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 2000 || (int) $d->format('Y') > 2100) {
            throw new \InvalidArgumentException('Revise la fecha.');
        }
        return $v;
    }

    /** Fecha de algo que ya ocurrió. */
    public function fechaOcurrida(mixed $v, string $hoy): string
    {
        $f = $this->fecha($v);
        if ($f > $hoy) {
            throw new \InvalidArgumentException('La fecha no puede ser posterior a hoy. Si es algo nuevo que se repite, elija «Cada mes» o «Cada quincena».');
        }
        return $f;
    }

    /** Primer pago o cobro de algo que se repite: puede ser futuro, hasta dos años. */
    public function fechaPrimera(mixed $v, string $hoy): string
    {
        $f = $this->fecha($v);
        if ($f > date('Y-m-d', strtotime($hoy . ' +2 years'))) {
            throw new \InvalidArgumentException('Elija una fecha dentro de los próximos dos años.');
        }
        return $f;
    }

    public function periodo(mixed $v, string $actual): string
    {
        $v = trim((string) $v);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) || $v > $actual || $v < '2000-01') {
            throw new \InvalidArgumentException('Revise el mes.');
        }
        return $v;
    }

    public function texto(mixed $v, int $max): ?string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    public function nombre(mixed $v, int $max): string
    {
        return $this->texto($v, $max) ?? throw new \InvalidArgumentException('Escriba un nombre.');
    }

    public function opcion(mixed $v, array $catalogo, string $mensaje): string
    {
        $v = (string) $v;
        if (!isset($catalogo[$v])) {
            throw new \InvalidArgumentException($mensaje);
        }
        return $v;
    }
}
