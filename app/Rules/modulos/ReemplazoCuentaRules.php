<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validaciones del reemplazo de una cuenta por otra desde el Mayor de Estados Financieros
 * (ReemplazoCuentaService). Las funciones son puras: reciben lo que ya leyó el repositorio.
 */
class ReemplazoCuentaRules
{
    /** Tope de líneas de un reemplazo (más que esto, divídalo por fechas). */
    public const MAX_LINEAS = 20000;
    public const MIN_MOTIVO = 10;
    public const MAX_MOTIVO = 300;

    /** Por qué una línea del Mayor no se cambia (clave → texto para el usuario). */
    public const MOTIVOS_SALTO = [
        'periodo_cerrado' => 'están en un período contable cerrado',
        'anio_cerrado'    => 'son de un año con Cierre del Ejercicio vigente',
        'apertura'        => 'son del asiento de apertura del ejercicio',
        'conciliada'      => 'están marcadas en Conciliación Bancaria',
    ];

    /** Orígenes de asiento sin documento detrás (no hay nada que los regenere). */
    public const ORIGENES_SIN_DOCUMENTO = ['', 'manual', 'migracion', 'ajuste_ia', 'ajuste_eeff'];

    /**
     * Entrada común de la vista previa y del reemplazo.
     * @return array{id_cuenta_origen:int,id_cuenta_destino:int,fecha_desde:string,fecha_hasta:string,id_centro_costo:?int,id_proyecto:?int}
     */
    public static function entrada(array $in): array
    {
        $origen = (int) ($in['id_cuenta_origen'] ?? 0);
        $destino = (int) ($in['id_cuenta_destino'] ?? 0);
        if ($origen <= 0) {
            throw new \InvalidArgumentException('No se reconoce la cuenta del Mayor.');
        }
        if ($destino <= 0) {
            throw new \InvalidArgumentException('Elija la cuenta que reemplaza a la del Mayor.');
        }
        if ($origen === $destino) {
            throw new \InvalidArgumentException('La cuenta nueva debe ser distinta de la del Mayor.');
        }
        $desde = self::fecha((string) ($in['fecha_desde'] ?? ''));
        $hasta = self::fecha((string) ($in['fecha_hasta'] ?? ''));
        if ($desde === null || $hasta === null) {
            throw new \InvalidArgumentException('Las fechas del Mayor no son válidas.');
        }
        if ($hasta < $desde) {
            throw new \InvalidArgumentException('La fecha final no puede ser anterior a la inicial.');
        }
        $cc = (int) ($in['id_centro_costo'] ?? 0);
        $pr = (int) ($in['id_proyecto'] ?? 0);
        return ['id_cuenta_origen' => $origen, 'id_cuenta_destino' => $destino, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta,
            'id_centro_costo' => $cc > 0 ? $cc : null, 'id_proyecto' => $pr > 0 ? $pr : null];
    }

    /** Motivo obligatorio del reemplazo (queda en la auditoría). */
    public static function motivo(mixed $v): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        if (mb_strlen($t) < self::MIN_MOTIVO) {
            throw new \InvalidArgumentException('Escriba el motivo del reemplazo (mínimo ' . self::MIN_MOTIVO . ' caracteres): queda en la auditoría.');
        }
        return mb_substr($t, 0, self::MAX_MOTIVO);
    }

    /** La cuenta destino debe ser de movimiento (nivel 5) y activa; la origen, existir. */
    public static function cuentas(?array $origen, ?array $destino): void
    {
        if ($origen === null) {
            throw new \InvalidArgumentException('La cuenta del Mayor no existe en esta empresa.');
        }
        if ($destino === null) {
            throw new \InvalidArgumentException('La cuenta nueva no existe en esta empresa.');
        }
        if ((int) $destino['nivel'] !== 5) {
            throw new \InvalidArgumentException('La cuenta nueva debe ser de movimiento (nivel 5).');
        }
        if ((string) $destino['status'] !== '1') {
            throw new \InvalidArgumentException('La cuenta nueva está inactiva: actívela en el Plan de Cuentas o elija otra.');
        }
    }

    /** Clase de la cuenta: primer dígito del código (1 activo … 6 gastos). */
    public static function clase(string $codigo): int
    {
        return (int) substr(ltrim($codigo), 0, 1);
    }

    /** Pasar de una clase a otra cambia el balance o el resultado de forma distinta a una reclasificación. */
    public static function cambiaDeClase(array $origen, array $destino): bool
    {
        return self::clase((string) $origen['codigo']) !== self::clase((string) $destino['codigo']);
    }

    /** ¿El asiento viene de un documento que podría regenerarlo? */
    public static function esDeDocumento(array $linea): bool
    {
        return $linea['id_referencia_origen'] !== null
            && !in_array($linea['modulo_origen'], self::ORIGENES_SIN_DOCUMENTO, true);
    }

    /**
     * Reparte las líneas del Mayor entre las que se cambian y las que se saltan (con su motivo).
     * @return array{aplicables:list<array>, saltadas:array<string,int>}
     */
    public static function clasificar(array $lineas): array
    {
        $aplicables = [];
        $saltadas = [];
        foreach ($lineas as $l) {
            $motivo = match (true) {
                $l['periodo_cerrado'] => 'periodo_cerrado',
                $l['anio_cerrado'] => 'anio_cerrado',
                $l['modulo_origen'] === 'apertura_ejercicio' => 'apertura',
                $l['conciliada'] => 'conciliada',
                default => null,
            };
            if ($motivo === null) {
                $aplicables[] = $l;
            } else {
                $saltadas[$motivo] = ($saltadas[$motivo] ?? 0) + 1;
            }
        }
        return ['aplicables' => $aplicables, 'saltadas' => $saltadas];
    }

    /** Lo que se aplica debe ser lo mismo que el usuario vio en la vista previa. */
    public static function coincideConVistaPrevia(int $lineasVistas, int $lineasAhora): void
    {
        if ($lineasVistas !== $lineasAhora) {
            throw new \InvalidArgumentException("El Mayor cambió desde la vista previa (antes {$lineasVistas} líneas, ahora {$lineasAhora}). "
                . 'Vuelva a pulsar «Ver qué cambiaría» antes de reemplazar.');
        }
    }

    private static function fecha(string $f): ?string
    {
        $f = trim($f);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $f));
        return checkdate($m, $d, $y) ? $f : null;
    }
}
