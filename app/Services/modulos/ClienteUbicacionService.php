<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ClienteRepository;
use App\repositories\modulos\ClienteUbicacionRepository;
use App\Services\LogSistemaService;

/**
 * Decide si una entrega hecha en la app cambia la ubicación de la ficha del cliente.
 *
 *  - Ubicación puesta a mano en la ficha: no se toca nunca.
 *  - Hay un lugar que se repite en días distintos: la ficha toma ese lugar.
 *  - La ficha está vacía: se llena con esta entrega, si es precisa, no se confirmó en
 *    bloque y no fue en un sitio compartido por muchos clientes (courier, bodega).
 *  - En los demás casos queda como estaba.
 */
class ClienteUbicacionService
{
    public function __construct(
        private ClienteUbicacionRepository $repository,
        private ClienteRepository $clientes,
        private LogSistemaService $log
    ) {
    }

    /** Llamar dentro de la transacción de la entrega, después de guardarla. */
    public function actualizarPorEntrega(
        int $idEmpresa,
        int $idCliente,
        int $idEntrega,
        float $latitud,
        float $longitud,
        ?float $precision,
        int $idUsuario
    ): void {
        $this->repository->lock($idEmpresa, $idCliente);
        $ficha = $this->repository->ficha($idEmpresa, $idCliente);
        if ($ficha === null || !$ficha['automatica']) {
            return;
        }

        $nueva = $this->repository->confiable($idEmpresa, $idCliente);
        $vacia = $ficha['latitud'] === null || $ficha['longitud'] === null;
        if ($nueva === null && $vacia
            && ($precision ?? 0) <= ClienteUbicacionRepository::PRECISION_MAX_M
            && !$this->repository->entregaNoUbica($idEmpresa, $idEntrega)) {
            $nueva = ['latitud' => $latitud, 'longitud' => $longitud, 'dias' => 1];
        }
        if ($nueva === null) {
            return;
        }
        if (!$vacia && round($nueva['latitud'], 6) === round($ficha['latitud'], 6)
            && round($nueva['longitud'], 6) === round($ficha['longitud'], 6)) {
            return;
        }

        $this->clientes->updateCoordenadas($idCliente, $idEmpresa, $nueva['latitud'], $nueva['longitud'], $idUsuario);
        $this->log->registrar(
            $idUsuario, $idEmpresa, 'UBICACION_POR_ENTREGAS', 'clientes', $idCliente,
            ['latitud' => $ficha['latitud'], 'longitud' => $ficha['longitud']],
            ['latitud' => $nueva['latitud'], 'longitud' => $nueva['longitud'], 'dias_coincidentes' => $nueva['dias']]
        );
    }
}
