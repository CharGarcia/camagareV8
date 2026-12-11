<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ComprasRepository;
use App\repositories\modulos\LiquidacionCompraRepository;
use App\repositories\modulos\RehacerAsientosComprasRepository;
use App\Services\LogSistemaService;
use Exception;

/**
 * Motor común para rehacer, con la configuración contable de HOY, el asiento de compras y
 * liquidaciones de compra ya contabilizadas. Lo usan:
 *  - AplicarReglaPalabraClaveService («Aplicar a compras ya contabilizadas» de una regla por palabra clave).
 *  - AplicarConfiguracionProveedorService (pestaña Contable del proveedor, por rango de fechas).
 *
 *  - clasificar(): por documento, el asiento de hoy contra el guardado; cambian (con las cuentas de
 *    antes y después), sin_cambio, excluidos (con motivo) y errores. No escribe.
 *  - rehacer(): rehace los que cambian, cada uno en su propia transacción, igual que al volver a
 *    guardar el documento (ComprasService / LiquidacionCompraService::procesarAsientoContablePorSincronizacion).
 *
 * Nunca toca: asientos corregidos a mano (editado_manual), asientos en período cerrado, documentos
 * migrados del sistema anterior, documentos sin asiento vivo ni aquellos cuyo asiento no es el que
 * encontraría el guardado (otro ambiente o asientos duplicados: se crearía otro asiento).
 */
class RehacerAsientosComprasService
{
    /** Documentos que se calculan por vez (el armado de cada asiento cuesta). */
    public const MAX_DOCUMENTOS = 300;

    private RehacerAsientosComprasRepository $repo;
    private LogSistemaService $log;

    public function __construct()
    {
        $this->repo = new RehacerAsientosComprasRepository();
        $this->log = new LogSistemaService();
    }

    public function repo(): RehacerAsientosComprasRepository
    {
        return $this->repo;
    }

    /** Claves «origen:id» válidas, sin repetir. */
    public static function normalizarClaves(array $claves): array
    {
        return array_values(array_unique(array_filter(array_map('strval', $claves),
            static fn(string $c): bool => (bool) preg_match('/^(compra|liquidacion_compra):\d+$/', $c))));
    }

    /**
     * Documentos (de RehacerAsientosComprasRepository::documentos) clasificados en cambian (con
     * `cambios` y el asiento `nuevo`), sin_cambio, excluidos (con motivo) y errores, más los totales.
     * $soloClaves limita a esos documentos. $excesoMsg: mensaje si hay más de MAX_DOCUMENTOS
     * candidatos ({n} se reemplaza por la cantidad).
     */
    public function clasificar(int $idEmpresa, array $docs, ?array $soloClaves, string $excesoMsg): array
    {
        if ($soloClaves !== null) {
            $set = array_flip($soloClaves);
            $docs = array_values(array_filter($docs, static fn(array $d): bool => isset($set[$d['origen'] . ':' . $d['id']])));
        }

        $out = ['cambian' => [], 'sin_cambio' => [], 'excluidos' => [], 'errores' => []];
        $candidatos = [];
        foreach ($docs as $d) {
            $d['clave'] = $d['origen'] . ':' . $d['id'];
            $motivo = !$d['vivo'] ? 'No tiene asiento vigente.'
                : ($d['migrado'] ? 'Viene del sistema anterior: conserva su asiento histórico.'
                : ($d['cerrado'] ? 'El asiento está en un período cerrado.'
                : ($d['editado'] ? 'El asiento se corrigió a mano (use «Restaurar automático» si quiere rehacerlo).'
                : ($d['otro_asiento'] ? 'Su asiento es de otro ambiente (pruebas/producción) o el documento tiene más de un asiento: revíselo en Auditoría Contable.' : null))));
            if ($motivo !== null) {
                $out['excluidos'][] = self::publico($d) + ['motivo' => $motivo];
                continue;
            }
            $candidatos[] = $d;
        }
        if (count($candidatos) > self::MAX_DOCUMENTOS) {
            throw new Exception(str_replace(['{n}', '{max}'], [(string) count($candidatos), (string) self::MAX_DOCUMENTOS], $excesoMsg));
        }

        $actuales = $this->repo->detalleAsientosPorCuenta($idEmpresa, array_column($candidatos, 'id_asiento'));
        $builder = new AsientoBuilderService();
        $comprasRepo = null;
        $idsCuentas = [];
        foreach ($candidatos as $i => $d) {
            try {
                if ($d['origen'] === 'compra') {
                    $comprasRepo ??= new ComprasRepository();
                    $cab = $comprasRepo->getPorId($d['id'], $idEmpresa);
                    if (!$cab) {
                        throw new Exception('La compra ya no existe.');
                    }
                    $filas = $builder->generarAsientoSugerido($idEmpresa, 'adquisiciones_compras', $cab + ['id_compra' => $d['id']]);
                } else {
                    $filas = $builder->generarAsientoLiquidacionCompra($idEmpresa, $d['id']);
                }
            } catch (\Throwable $e) {
                $out['errores'][] = self::publico($d) + ['error' => $e->getMessage()];
                continue;
            }
            $nuevo = [];
            foreach ($filas as $f) {
                $c = (int) ($f['id_cuenta_contable'] ?? 0);
                $nuevo[$c]['debe'] = round(($nuevo[$c]['debe'] ?? 0) + (float) ($f['debe'] ?? 0), 2);
                $nuevo[$c]['haber'] = round(($nuevo[$c]['haber'] ?? 0) + (float) ($f['haber'] ?? 0), 2);
            }
            if (!$nuevo) {
                $out['errores'][] = self::publico($d) + ['error' => 'Con la configuración actual no se arma asiento (faltan cuentas).'];
                continue;
            }
            $cambios = self::diferencias($actuales[$d['id_asiento']] ?? [], $nuevo);
            if (!$cambios) {
                $out['sin_cambio'][] = self::publico($d);
                continue;
            }
            foreach ($cambios as $c) {
                $idsCuentas[] = $c['id_cuenta'];
            }
            $candidatos[$i]['cambios'] = $cambios;
            $candidatos[$i]['nuevo'] = $nuevo;
            $out['cambian'][] = $candidatos[$i];
        }

        $nombres = $this->repo->nombresCuentas($idEmpresa, $idsCuentas);
        foreach ($out['cambian'] as &$d) {
            foreach ($d['cambios'] as &$c) {
                $c['cuenta'] = $nombres[$c['id_cuenta']] ?? ('Cuenta #' . $c['id_cuenta']);
            }
            unset($c);
        }
        unset($d);
        $out['totales'] = [
            'documentos' => count($docs), 'cambian' => count($out['cambian']), 'sin_cambio' => count($out['sin_cambio']),
            'excluidos' => count($out['excluidos']), 'errores' => count($out['errores']),
        ];
        return $out;
    }

    /** Para la pantalla: los que cambian sin el asiento nuevo completo. */
    public static function paraPantalla(array $plan): array
    {
        $plan['cambian'] = array_map(static fn(array $d): array => self::publico($d) + ['cambios' => $d['cambios']], $plan['cambian']);
        return $plan;
    }

    /**
     * Rehace el asiento de los documentos que cambian (de clasificar()). Se relee cada asiento: si
     * quedó distinto de lo que mostraba la vista previa (p. ej. se corrigió a mano entre medio y el
     * guardado lo respetó), se informa como fallido.
     *
     * @return array{rehechos:int, fallidos:array<int,array{numero:string,error:string}>, hechos:array}
     */
    public function rehacer(int $idEmpresa, array $cambian): array
    {
        $res = ['rehechos' => 0, 'fallidos' => [], 'hechos' => []];
        foreach ($cambian as $doc) {
            try {
                $this->servicio($doc['origen'])->procesarAsientoContablePorSincronizacion($doc['id']);
                $ahora = $this->repo->detalleAsientosPorCuenta($idEmpresa, [$doc['id_asiento']])[$doc['id_asiento']] ?? [];
                if (self::diferencias($ahora, $doc['nuevo']) === []) {
                    $res['rehechos']++;
                    $res['hechos'][] = ['documento' => $doc['clave'], 'numero' => $doc['numero'], 'cambios' => $doc['cambios']];
                } else {
                    $res['fallidos'][] = ['numero' => $doc['numero'], 'error' => 'El asiento no quedó como mostraba la vista previa; revíselo.'];
                }
            } catch (\Throwable $e) {
                $res['fallidos'][] = ['numero' => $doc['numero'], 'error' => $e->getMessage()];
            }
        }
        return $res;
    }

    /**
     * Cuentas cuyo debe o haber difiere entre dos asientos sumados por cuenta.
     * @return array<int,array{id_cuenta:int, antes_debe:float, antes_haber:float, despues_debe:float, despues_haber:float}>
     */
    public static function diferencias(array $antes, array $despues): array
    {
        $out = [];
        foreach (array_unique(array_merge(array_keys($antes), array_keys($despues))) as $c) {
            $a = $antes[$c] ?? ['debe' => 0.0, 'haber' => 0.0];
            $b = $despues[$c] ?? ['debe' => 0.0, 'haber' => 0.0];
            if (abs($a['debe'] - $b['debe']) >= 0.005 || abs($a['haber'] - $b['haber']) >= 0.005) {
                $out[] = ['id_cuenta' => (int) $c, 'antes_debe' => (float) $a['debe'], 'antes_haber' => (float) $a['haber'],
                          'despues_debe' => (float) $b['debe'], 'despues_haber' => (float) $b['haber']];
            }
        }
        // Primero lo que sale de una cuenta, luego lo que entra (se lee «de X a Y»).
        usort($out, static fn(array $x, array $y): int =>
            ($y['antes_debe'] + $y['antes_haber']) <=> ($x['antes_debe'] + $x['antes_haber']));
        return $out;
    }

    private static function publico(array $d): array
    {
        return ['clave' => $d['origen'] . ':' . $d['id'], 'origen' => $d['origen'], 'id' => $d['id'], 'numero' => $d['numero'],
                'fecha' => $d['fecha'], 'proveedor' => $d['proveedor'], 'lineas' => $d['lineas'], 'asiento' => $d['asiento']];
    }

    /** Service que sabe rehacer el asiento de cada origen (los mismos que usa Auditoría Contable). */
    private function servicio(string $origen): object
    {
        return $origen === 'compra'
            ? new ComprasService()
            : new LiquidacionCompraService(new LiquidacionCompraRepository(), new \App\Rules\modulos\LiquidacionCompraRules(), $this->log);
    }
}
