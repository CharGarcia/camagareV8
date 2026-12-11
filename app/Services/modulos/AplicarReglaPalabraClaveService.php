<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ReglaPalabraClaveRepository;
use App\Services\LogSistemaService;
use Exception;

/**
 * «Aplicar a compras ya contabilizadas» de una regla por palabra clave (Configuración Contable →
 * Reglas por palabra clave → Proveedores). Rehace, con la configuración contable de HOY, el asiento
 * de las compras y liquidaciones de compra ya contabilizadas que tienen alguna línea que la regla
 * toma. Sirve para corregir asientos viejos (p. ej. gasolinas que fueron a Diésel) después de
 * corregir la regla.
 *
 *  - vistaPrevia(): por documento, la cuenta antes y después (solo los que cambian). No escribe.
 *  - aplicar(): rehace solo los documentos confirmados en la vista previa, volviendo a calcular
 *    cada uno (lo que cambió entre medio se respeta).
 *
 * El cálculo y el rehacer viven en RehacerAsientosComprasService (lo comparte la pestaña Contable
 * del proveedor): ahí están las exclusiones (editado a mano, período cerrado, migrado, otro asiento).
 * Diseño: docs/diseno/reglas-palabra-clave.md §18.
 */
class AplicarReglaPalabraClaveService
{
    /** Documentos que se calculan por vez (el armado de cada asiento cuesta): más, se acota con el año. */
    public const MAX_DOCUMENTOS = RehacerAsientosComprasService::MAX_DOCUMENTOS;

    private ReglaPalabraClaveRepository $repo;
    private RehacerAsientosComprasService $motor;
    private LogSistemaService $log;

    public function __construct()
    {
        $this->repo = new ReglaPalabraClaveRepository();
        $this->motor = new RehacerAsientosComprasService();
        $this->log = new LogSistemaService();
    }

    /** Vista previa: qué asientos cambian y cómo; cuáles se dejan y por qué. */
    public function vistaPrevia(int $idRegla, int $idEmpresa, ?int $anio): array
    {
        [$regla, $plan] = $this->plan($idRegla, $idEmpresa, $anio, null);
        return ['regla' => ['id' => $regla['id'], 'nombre' => $regla['nombre'], 'activa' => $regla['estado'] === 'activo'],
                'anio' => $anio] + RehacerAsientosComprasService::paraPantalla($plan);
    }

    /**
     * Rehace el asiento de los documentos confirmados ($claves: «origen:id» de la vista previa).
     * Cada uno se vuelve a evaluar: si ya no cambia o pasó a editado a mano / período cerrado, se deja.
     *
     * @return array{rehechos:int, sin_cambio:int, dejados:int, fallidos:array<int,array{numero:string,error:string}>}
     */
    public function aplicar(int $idRegla, int $idEmpresa, int $idUsuario, ?int $anio, array $claves): array
    {
        $claves = RehacerAsientosComprasService::normalizarClaves($claves);
        if (!$claves) {
            throw new Exception('No hay compras seleccionadas para rehacer.');
        }
        if (count($claves) > self::MAX_DOCUMENTOS) {
            throw new Exception('Son más de ' . self::MAX_DOCUMENTOS . ' compras: elija un año para hacerlo por partes.');
        }
        [$regla, $plan] = $this->plan($idRegla, $idEmpresa, $anio, $claves);

        $r = $this->motor->rehacer($idEmpresa, $plan['cambian']);
        $res = ['rehechos' => $r['rehechos'], 'sin_cambio' => count($plan['sin_cambio']),
                'dejados' => count($plan['excluidos']), 'fallidos' => $r['fallidos']];
        $this->log->registrar($idUsuario, $idEmpresa, 'APLICAR REGLA PALABRA CLAVE A ASIENTOS', 'reglas_palabra_clave',
            (int) $regla['id'], null, [
                'regla' => $regla['nombre'], 'anio' => $anio, 'rehechos' => $res['rehechos'],
                'sin_cambio' => $res['sin_cambio'], 'dejados' => $res['dejados'], 'fallidos' => $res['fallidos'],
                'documentos' => $r['hechos'],
            ]);
        return $res;
    }

    /**
     * Documentos de la regla clasificados: cambian (con el asiento nuevo), sin_cambio, excluidos
     * (con motivo) y errores (el asiento no se puede armar). $soloClaves limita a esos documentos.
     */
    private function plan(int $idRegla, int $idEmpresa, ?int $anio, ?array $soloClaves): array
    {
        if (!$this->repo->disponible()) {
            throw new Exception('Falta aplicar en la base el SQL database/2026-12-10_reglas_palabra_clave.sql.');
        }
        $regla = $this->repo->getById($idEmpresa, $idRegla);
        if (!$regla) {
            throw new Exception('La regla no existe.');
        }
        $docs = $this->repo->documentosDeRegla($idEmpresa, $regla, $anio);
        $plan = $this->motor->clasificar($idEmpresa, $docs, $soloClaves,
            'La regla toma {n} compras ya contabilizadas; se revisan hasta {max} por vez. '
            . 'Elija un año en el filtro del acordeón y repita año por año.');
        return [$regla, $plan];
    }

    /** Ver RehacerAsientosComprasService::diferencias(). */
    public static function diferencias(array $antes, array $despues): array
    {
        return RehacerAsientosComprasService::diferencias($antes, $despues);
    }
}
