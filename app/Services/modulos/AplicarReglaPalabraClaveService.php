<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ComprasRepository;
use App\repositories\modulos\LiquidacionCompraRepository;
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
 * Nunca toca: asientos corregidos a mano (editado_manual), asientos en período cerrado, documentos
 * migrados del sistema anterior, documentos sin asiento vivo ni aquellos cuyo asiento no es el que
 * encontraría el guardado (otro ambiente o asientos duplicados: se crearía otro asiento). El asiento se rehace COMPLETO, igual
 * que al volver a guardar la compra (ComprasService / LiquidacionCompraService::
 * procesarAsientoContablePorSincronizacion), y cada documento se guarda en su propia transacción.
 * Diseño: docs/diseno/reglas-palabra-clave.md §18.
 */
class AplicarReglaPalabraClaveService
{
    /** Documentos que se calculan por vez (el armado de cada asiento cuesta): más, se acota con el año. */
    public const MAX_DOCUMENTOS = 300;

    private ReglaPalabraClaveRepository $repo;
    private LogSistemaService $log;

    public function __construct()
    {
        $this->repo = new ReglaPalabraClaveRepository();
        $this->log = new LogSistemaService();
    }

    /** Vista previa: qué asientos cambian y cómo; cuáles se dejan y por qué. */
    public function vistaPrevia(int $idRegla, int $idEmpresa, ?int $anio): array
    {
        [$regla, $plan] = $this->plan($idRegla, $idEmpresa, $anio, null);
        return ['regla' => ['id' => $regla['id'], 'nombre' => $regla['nombre'], 'activa' => $regla['estado'] === 'activo'],
                'anio' => $anio] + $plan;
    }

    /**
     * Rehace el asiento de los documentos confirmados ($claves: «origen:id» de la vista previa).
     * Cada uno se vuelve a evaluar: si ya no cambia o pasó a editado a mano / período cerrado, se deja.
     *
     * @return array{rehechos:int, sin_cambio:int, dejados:int, fallidos:array<int,array{numero:string,error:string}>}
     */
    public function aplicar(int $idRegla, int $idEmpresa, int $idUsuario, ?int $anio, array $claves): array
    {
        $claves = array_values(array_unique(array_filter(array_map('strval', $claves),
            static fn(string $c): bool => (bool) preg_match('/^(compra|liquidacion_compra):\d+$/', $c))));
        if (!$claves) {
            throw new Exception('No hay compras seleccionadas para rehacer.');
        }
        if (count($claves) > self::MAX_DOCUMENTOS) {
            throw new Exception('Son más de ' . self::MAX_DOCUMENTOS . ' compras: elija un año para hacerlo por partes.');
        }
        [$regla, $plan] = $this->plan($idRegla, $idEmpresa, $anio, $claves);

        $res = ['rehechos' => 0, 'sin_cambio' => count($plan['sin_cambio']), 'dejados' => count($plan['excluidos']), 'fallidos' => []];
        $hechos = [];
        foreach ($plan['cambian'] as $doc) {
            try {
                $this->servicio($doc['origen'])->procesarAsientoContablePorSincronizacion($doc['id']);
                // Se relee: si el asiento quedó igual (p. ej. se corrigió a mano entre medio y
                // guardarAsiento() lo respetó), no se cuenta como rehecho.
                $ahora = $this->repo->detalleAsientosPorCuenta($idEmpresa, [$doc['id_asiento']])[$doc['id_asiento']] ?? [];
                if (self::diferencias($ahora, $doc['nuevo']) === []) {
                    $res['rehechos']++;
                    $hechos[] = ['documento' => $doc['clave'], 'numero' => $doc['numero'], 'cambios' => $doc['cambios']];
                } else {
                    $res['fallidos'][] = ['numero' => $doc['numero'], 'error' => 'El asiento no quedó como mostraba la vista previa; revíselo.'];
                }
            } catch (\Throwable $e) {
                $res['fallidos'][] = ['numero' => $doc['numero'], 'error' => $e->getMessage()];
            }
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'APLICAR REGLA PALABRA CLAVE A ASIENTOS', 'reglas_palabra_clave',
            (int) $regla['id'], null, [
                'regla' => $regla['nombre'], 'anio' => $anio, 'rehechos' => $res['rehechos'],
                'sin_cambio' => $res['sin_cambio'], 'dejados' => $res['dejados'], 'fallidos' => $res['fallidos'],
                'documentos' => $hechos,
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
            throw new Exception('La regla toma ' . count($candidatos) . ' compras ya contabilizadas; se revisan hasta '
                . self::MAX_DOCUMENTOS . ' por vez. Elija un año en el filtro del acordeón y repita año por año.');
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
        if ($soloClaves === null) {
            // Para la pantalla no viaja el asiento nuevo completo.
            $out['cambian'] = array_map(static fn(array $d): array => self::publico($d) + ['cambios' => $d['cambios']], $out['cambian']);
        }
        $out['totales'] = [
            'documentos' => count($docs), 'cambian' => count($out['cambian']), 'sin_cambio' => count($out['sin_cambio']),
            'excluidos' => count($out['excluidos']), 'errores' => count($out['errores']),
        ];
        return [$regla, $out];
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
