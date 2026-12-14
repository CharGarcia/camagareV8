<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\RedContadores;
use App\repositories\modulos\RedPagoRepository;
use InvalidArgumentException;

/**
 * Red Contable — conteo para el pago (fase 2, paso 7). Solo cuenta: cuánto se le aprobó a cada
 * miembro en un periodo, para que CMG le pague por fuera (la liquidación es otra fase).
 *
 * Base del pago (diseño §12-5): valor fijo por trabajo terminado (el que anota el supervisor al
 * asignar) y, en Cuentas para asientos, por propuesta aprobada. Se muestran además las
 * observaciones aprobadas, los trabajos revisados y las transacciones de la fase 1.
 */
class RedPagoService
{
    /** El periodo máximo de un conteo (como el de las tareas). */
    public const MAX_DIAS = 366;

    private RedPagoRepository $repo;

    public function __construct(?RedPagoRepository $repo = null)
    {
        $this->repo = $repo ?? new RedPagoRepository();
    }

    public static function crear(): self
    {
        return new self();
    }

    /**
     * Periodo válido (Y-m-d). Sin fechas: el mes actual.
     *
     * @return array{0:string, 1:string}
     */
    public static function periodo(?string $desde, ?string $hasta): array
    {
        $desde = trim((string) $desde);
        $hasta = trim((string) $hasta);
        if ($desde === '' && $hasta === '') {
            return [date('Y-m-01'), date('Y-m-t')];
        }
        $d = \DateTime::createFromFormat('!Y-m-d', $desde);
        $h = \DateTime::createFromFormat('!Y-m-d', $hasta);
        if (!$d || !$h || $d->format('Y-m-d') !== $desde || $h->format('Y-m-d') !== $hasta) {
            throw new InvalidArgumentException('Elige las fechas Desde y Hasta.');
        }
        if ($d > $h) {
            throw new InvalidArgumentException('La fecha Desde no puede ser posterior a Hasta.');
        }
        if ((int) $d->diff($h)->days >= self::MAX_DIAS) {
            throw new InvalidArgumentException('El periodo puede ser de hasta un año.');
        }
        return [$desde, $hasta];
    }

    public function resumen(string $desde, string $hasta, string $buscar, int $page, int $perPage, array $orden): array
    {
        [$desde, $hasta] = self::periodo($desde, $hasta);
        return $this->repo->resumen($desde, $hasta, $buscar, $page, $perPage, $orden);
    }

    /** Detalle por trabajo de un miembro, para la ficha del supervisor. */
    public function detalle(int $idContador, string $desde, string $hasta): array
    {
        [$desde, $hasta] = self::periodo($desde, $hasta);
        $filas = [];
        $tot = ['valor' => 0.0, 'observaciones' => 0, 'propuestas' => 0, 'transacciones' => 0];
        foreach ($this->repo->detalle($idContador, $desde, $hasta) as $f) {
            $cuentaValor = $f['papel'] === 'trabajo' && $f['terminada'];
            $valor = $cuentaValor ? round((float) ($f['valor_acordado'] ?? 0), 2) : 0.0;
            $tot['valor'] += $valor;
            foreach (['observaciones', 'propuestas', 'transacciones'] as $k) {
                $tot[$k] += (int) $f[$k];
            }
            $filas[] = [
                'id'            => (int) $f['id'],
                'empresa'       => (string) $f['empresa'],
                'seudonimo'     => (string) ($f['seudonimo'] ?? ''),
                'trabajo'       => RedContadores::etiquetaTrabajo((string) $f['tipo']),
                'periodo'       => RedContadores::textoPeriodo($f['periodo_desde'] ?? null, $f['periodo_hasta'] ?? null),
                'papel'         => $f['papel'] === 'trabajo' ? 'Lo hizo' : 'Lo revisó',
                'estado'        => RedContadores::etiquetaEstado((string) $f['estado']),
                'terminada'     => $f['terminada'] ? date('d-m-Y H:i:s', strtotime((string) $f['aprobada_at'])) : '',
                'valor'         => $cuentaValor ? $valor : null,
                'sin_valor'     => $cuentaValor && $f['valor_acordado'] === null,
                'observaciones' => (int) $f['observaciones'],
                'propuestas'    => (int) $f['propuestas'],
                'transacciones' => (int) $f['transacciones'],
            ];
        }
        $tot['valor'] = round($tot['valor'], 2);
        return ['desde' => $desde, 'hasta' => $hasta, 'filas' => $filas, 'totales' => $tot];
    }

    /** Lo aprobado del miembro: este mes y desde que está en la Red (su panel). */
    public function deMiembro(int $idContador): array
    {
        [$d, $h] = self::periodo(null, null);
        return ['mes' => $this->repo->deMiembro($idContador, $d, $h), 'total' => $this->repo->deMiembro($idContador)];
    }
}
