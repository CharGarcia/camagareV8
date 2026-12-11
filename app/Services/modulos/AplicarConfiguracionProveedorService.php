<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Rules\modulos\AplicarConfiguracionProveedorRules;
use App\Services\LogSistemaService;
use Exception;

/**
 * «Aplicar a documentos ya contabilizados» de la pestaña Contable del proveedor (ficha del
 * proveedor → Contable). Después de cambiar las cuentas del proveedor, rehace con la configuración
 * contable de HOY el asiento de sus compras y liquidaciones de compra ya contabilizadas en un rango
 * de fechas de emisión.
 *
 *  - vistaPrevia(): por documento, la cuenta antes y después (solo los que cambian). No escribe.
 *  - aplicar(): rehace solo los documentos confirmados, volviendo a calcular cada uno.
 *
 * El cálculo, las exclusiones (editado a mano, período cerrado, migrado, otro ambiente) y el
 * rehacer viven en RehacerAsientosComprasService (el mismo motor que las reglas por palabra clave).
 */
class AplicarConfiguracionProveedorService
{
    private RehacerAsientosComprasService $motor;
    private AplicarConfiguracionProveedorRules $rules;
    private LogSistemaService $log;

    public function __construct()
    {
        $this->motor = new RehacerAsientosComprasService();
        $this->rules = new AplicarConfiguracionProveedorRules();
        $this->log = new LogSistemaService();
    }

    /** Vista previa: qué asientos cambian y cómo; cuáles se dejan y por qué. */
    public function vistaPrevia(int $idProveedor, int $idEmpresa, string $desde, string $hasta): array
    {
        [$prov, $desde, $hasta, $plan] = $this->plan($idProveedor, $idEmpresa, $desde, $hasta, null);
        return ['proveedor' => $prov, 'desde' => $desde, 'hasta' => $hasta] + RehacerAsientosComprasService::paraPantalla($plan);
    }

    /**
     * Rehace el asiento de los documentos confirmados ($claves: «origen:id» de la vista previa).
     *
     * @return array{rehechos:int, sin_cambio:int, dejados:int, fallidos:array<int,array{numero:string,error:string}>}
     */
    public function aplicar(int $idProveedor, int $idEmpresa, int $idUsuario, string $desde, string $hasta, array $claves): array
    {
        $claves = RehacerAsientosComprasService::normalizarClaves($claves);
        if (!$claves) {
            throw new Exception('No hay documentos seleccionados para rehacer.');
        }
        if (count($claves) > RehacerAsientosComprasService::MAX_DOCUMENTOS) {
            throw new Exception('Son más de ' . RehacerAsientosComprasService::MAX_DOCUMENTOS
                . ' documentos: acorte el rango de fechas y hágalo por partes.');
        }
        [$prov, $desde, $hasta, $plan] = $this->plan($idProveedor, $idEmpresa, $desde, $hasta, $claves);

        $r = $this->motor->rehacer($idEmpresa, $plan['cambian']);
        $res = ['rehechos' => $r['rehechos'], 'sin_cambio' => count($plan['sin_cambio']),
                'dejados' => count($plan['excluidos']), 'fallidos' => $r['fallidos']];
        $this->log->registrar($idUsuario, $idEmpresa, 'APLICAR CONFIGURACION CONTABLE PROVEEDOR A ASIENTOS', 'proveedores',
            $idProveedor, null, [
                'proveedor' => $prov, 'desde' => $desde, 'hasta' => $hasta, 'rehechos' => $res['rehechos'],
                'sin_cambio' => $res['sin_cambio'], 'dejados' => $res['dejados'], 'fallidos' => $res['fallidos'],
                'documentos' => $r['hechos'],
            ]);
        return $res;
    }

    /** @return array{0:string,1:string,2:string,3:array} proveedor, desde, hasta, plan */
    private function plan(int $idProveedor, int $idEmpresa, string $desde, string $hasta, ?array $soloClaves): array
    {
        $nombre = $idProveedor > 0 ? $this->motor->repo()->getNombreProveedor($idEmpresa, $idProveedor) : null;
        $this->rules->validarProveedor($idProveedor, $nombre);
        [$desde, $hasta] = $this->rules->validarRango($desde, $hasta);

        $docs = $this->motor->repo()->documentos($idEmpresa, ['id_proveedor' => $idProveedor, 'desde' => $desde, 'hasta' => $hasta]);
        $plan = $this->motor->clasificar($idEmpresa, $docs, $soloClaves,
            'El proveedor tiene {n} documentos ya contabilizados en esas fechas; se revisan hasta {max} por vez. '
            . 'Acorte el rango de fechas y repita por partes.');
        return [(string) $nombre, $desde, $hasta, $plan];
    }
}
