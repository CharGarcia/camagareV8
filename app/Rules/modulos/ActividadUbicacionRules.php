<?php
declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validación de la ubicación que la app móvil envía junto con una acción
 * (objeto `ubicacion` del cuerpo JSON). La ubicación es un dato auxiliar: un
 * valor inválido no rechaza el documento, se guarda la parada sin coordenadas y
 * con el motivo.
 */
class ActividadUbicacionRules
{
    /** Motivos que la app puede informar cuando no hay coordenadas. */
    public const MOTIVOS = ['sin_permiso', 'gps_apagado', 'sin_senal', 'app_antigua', 'invalida'];

    /** Tolerancia de la hora del celular frente a la del servidor. */
    private const MAX_ATRASO_S   = 86400; // 24 h
    private const MAX_ADELANTO_S = 300;   // 5 min

    /** Máximo de días que abarca una consulta del recorrido. */
    public const MAX_DIAS_RECORRIDO = 7;

    /**
     * @param mixed $raw objeto `ubicacion` tal como llegó (o null si la app no lo envió)
     * @return array{latitud:?float, longitud:?float, precision_m:?float, simulada:bool,
     *               motivo_sin_ubicacion:?string, capturado_en:string, dispositivo_id:?string}
     */
    public static function normalizar($raw, ?int $ahora = null): array
    {
        $ahora = $ahora ?? time();
        $out = [
            'latitud'              => null,
            'longitud'             => null,
            'precision_m'          => null,
            'simulada'             => false,
            'motivo_sin_ubicacion' => null,
            'capturado_en'         => date('Y-m-d H:i:s', $ahora),
            'dispositivo_id'       => null,
        ];

        if (!is_array($raw)) {
            $out['motivo_sin_ubicacion'] = 'app_antigua';
            return $out;
        }

        $out['simulada'] = !empty($raw['simulada']);
        $disp = trim((string) ($raw['dispositivo_id'] ?? ''));
        $out['dispositivo_id'] = $disp !== '' ? mb_substr($disp, 0, 128) : null;

        $cap = trim((string) ($raw['capturado_en'] ?? ''));
        $ts = $cap !== '' ? strtotime($cap) : false;
        if ($ts !== false && $ts >= $ahora - self::MAX_ATRASO_S && $ts <= $ahora + self::MAX_ADELANTO_S) {
            $out['capturado_en'] = date('Y-m-d H:i:s', $ts);
        }

        $lat = $raw['latitud'] ?? null;
        $lon = $raw['longitud'] ?? null;
        if (is_numeric($lat) && is_numeric($lon)) {
            $lat = (float) $lat;
            $lon = (float) $lon;
            $valida = $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180 && !($lat == 0.0 && $lon == 0.0);
            if ($valida) {
                $out['latitud']  = round($lat, 7);
                $out['longitud'] = round($lon, 7);
                $prec = $raw['precision_m'] ?? null;
                if (is_numeric($prec) && (float) $prec >= 0) {
                    $out['precision_m'] = round(min((float) $prec, 999999.99), 2);
                }
                return $out;
            }
            $out['motivo_sin_ubicacion'] = 'invalida';
            return $out;
        }

        $motivo = (string) ($raw['motivo'] ?? '');
        $out['motivo_sin_ubicacion'] = in_array($motivo, self::MOTIVOS, true) ? $motivo : 'sin_senal';
        return $out;
    }

    /** ¿La ubicación normalizada trae coordenadas? */
    public static function tieneCoordenadas(array $ubic): bool
    {
        return $ubic['latitud'] !== null && $ubic['longitud'] !== null;
    }

    /**
     * Valida el rango de fechas del recorrido (Y-m-d). Devuelve [desde, hasta]
     * como instantes 'Y-m-d H:i:s'.
     *
     * @throws \InvalidArgumentException
     */
    public static function rangoRecorrido(string $desde, string $hasta): array
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $desde);
        $h = \DateTime::createFromFormat('!Y-m-d', $hasta);
        if (!$d || !$h) {
            throw new \InvalidArgumentException('Fecha no válida.');
        }
        if ($h < $d) {
            throw new \InvalidArgumentException('La fecha final es anterior a la inicial.');
        }
        if ((int) $d->diff($h)->days + 1 > self::MAX_DIAS_RECORRIDO) {
            throw new \InvalidArgumentException('El recorrido se consulta por un máximo de ' . self::MAX_DIAS_RECORRIDO . ' días.');
        }
        return [$d->format('Y-m-d 00:00:00'), $h->format('Y-m-d 23:59:59')];
    }
}
