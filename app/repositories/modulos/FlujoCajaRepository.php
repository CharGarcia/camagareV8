<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\AmbienteReporte;
use App\Helpers\TiposFormaPago;
use App\repositories\BaseRepository;
use PDO;

/**
 * Acceso a datos propio del Flujo de Caja: saldo y movimientos REALES del efectivo de la
 * empresa, consolidando todas sus cuentas de caja y bancos. La proyección (CXC/CXP por
 * vencer, roles de pago, cheques posfechados) se arma en FlujoCajaService reusando los
 * repositories de esos módulos.
 *
 * Fuente: TESORERÍA, no contabilidad (decisión del usuario, 10-12-2026, igual que
 * Conciliación Bancaria desde el 28-09-2026). Reglas de la NIC 7 / NIIF PYMES Secc. 7:
 *  - Efectivo = las formas de cobro/pago que mueven dinero (TiposFormaPago: Efectivo,
 *    Bancaria, Tarjeta, Payphone, Nuvei). Anticipo y Otros no son efectivo: aplicar un
 *    anticipo o un cruce no es una entrada ni una salida de dinero.
 *  - Entradas: los cobros de Ingresos con esas formas. Salidas: los pagos de Egresos.
 *  - Los movimientos ENTRE partidas de efectivo no son flujos: un traspaso entre dos
 *    cuentas de efectivo no se cuenta; solo uno con un lado fuera del efectivo. Por lo
 *    mismo, la liquidación de una tarjeta en el banco no se cuenta (el cobro con tarjeta ya
 *    entró como efectivo el día del cobro).
 *  - Cheques: cuentan el día en que se marcaron cobrados en Conciliación Bancaria (Fecha
 *    Banco); sin esa marca, el día del cheque (un posfechado queda en la proyección hasta su
 *    fecha). Un cheque anulado no cuenta.
 *  - Saldo inicial: el de cada cuenta en Saldos Iniciales (saldos_iniciales_bancos).
 *  - Solo producción (AmbienteReporte), como todo reporte.
 */
class FlujoCajaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('empresa_formas_pago');
    }

    /**
     * Cuentas de efectivo de la empresa: las formas de cobro/pago que mueven dinero. No exige
     * cuenta contable (hay empresas que no llevan contabilidad en el sistema). Incluye las
     * desactivadas: su movimiento pasado sigue siendo parte del flujo.
     */
    public function getCuentasCaja(int $idEmpresa): array
    {
        $sql = "SELECT fp.id, fp.nombre, fp.tipo
                FROM empresa_formas_pago fp
                WHERE fp.id_empresa = :id_empresa
                  AND fp.eliminado = FALSE
                  AND UPPER(COALESCE(fp.tipo, '')) NOT IN (" . TiposFormaPago::noMonetariosSql() . ")
                ORDER BY fp.nombre ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Saldo consolidado del efectivo al cierre de dos fechas, en una sola pasada por los
     * movimientos (es la consulta más pesada del módulo): saldos iniciales de esas cuentas +
     * entradas − salidas hasta cada fecha (inclusive). Devuelve [saldo a $fechaA, saldo a $fechaB].
     */
    public function getSaldosConsolidados(int $idEmpresa, array $idsFormaPago, string $fechaA, string $fechaB): array
    {
        $in = $this->listaIds($idsFormaPago);
        if ($in === '') {
            return [0.0, 0.0];
        }

        $st = $this->db->prepare("SELECT COALESCE(SUM(saldo_inicial), 0) FROM saldos_iniciales_bancos
                                   WHERE id_empresa = :id_empresa AND eliminado = FALSE
                                     AND id_forma_pago IN ({$in})");
        $st->execute([':id_empresa' => $idEmpresa]);
        $saldoInicial = (float) $st->fetchColumn();

        $st2 = $this->db->prepare("SELECT COALESCE(SUM(m.entrada - m.salida) FILTER (WHERE m.fecha <= :fa), 0) AS a,
                                          COALESCE(SUM(m.entrada - m.salida) FILTER (WHERE m.fecha <= :fb), 0) AS b
                                    FROM ({$this->sqlMovimientos($in)}) m
                                    WHERE m.fecha <= GREATEST(:fa2::date, :fb2::date)");
        $st2->execute($this->params($idEmpresa) + [':fa' => $fechaA, ':fb' => $fechaB, ':fa2' => $fechaA, ':fb2' => $fechaB]);
        $r = $st2->fetch(PDO::FETCH_ASSOC) ?: ['a' => 0, 'b' => 0];

        return [$saldoInicial + (float) $r['a'], $saldoInicial + (float) $r['b']];
    }

    /** Entradas y salidas reales del efectivo, agrupadas por día/semana/mes dentro del rango. */
    public function getMovimientosPorPeriodo(int $idEmpresa, array $idsFormaPago, string $desde, string $hasta, string $agrupacion): array
    {
        $in = $this->listaIds($idsFormaPago);
        if ($in === '' || $desde > $hasta) {
            return [];
        }

        // Semana ISO (inicia lunes): debe coincidir con FlujoCajaService::periodoDe().
        $exprPeriodo = match ($agrupacion) {
            'semana' => "TO_CHAR(DATE_TRUNC('week', m.fecha), 'YYYY-MM-DD')",
            'mes'    => "TO_CHAR(m.fecha, 'YYYY-MM')",
            default  => "TO_CHAR(m.fecha, 'YYYY-MM-DD')",
        };

        $sql = "SELECT {$exprPeriodo} AS periodo,
                       COALESCE(SUM(m.entrada), 0) AS entradas,
                       COALESCE(SUM(m.salida), 0) AS salidas
                FROM ({$this->sqlMovimientos($in)}) m
                WHERE m.fecha BETWEEN :desde AND :hasta
                GROUP BY 1
                HAVING COALESCE(SUM(m.entrada), 0) <> 0 OR COALESCE(SUM(m.salida), 0) <> 0
                ORDER BY 1 ASC";
        $st = $this->db->prepare($sql);
        $st->execute($this->params($idEmpresa) + [':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** Lista SQL de ids (enteros) de las cuentas de efectivo; '' si no hay ninguna. */
    private function listaIds(array $ids): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
        return implode(',', $ids);
    }

    /** Placeholders de sqlMovimientos(): uno por rama (PDO no admite el mismo nombre repetido). */
    private function params(int $idEmpresa): array
    {
        return [':emp_i' => $idEmpresa, ':emp_e' => $idEmpresa, ':emp_ti' => $idEmpresa, ':emp_to' => $idEmpresa];
    }

    /**
     * Movimientos del efectivo, una fila por cobro, pago o traspaso: fecha efectiva, entrada
     * y salida. `$in` es la lista de ids de las cuentas de efectivo (ya saneada a enteros).
     */
    private function sqlMovimientos(string $in): string
    {
        $amb = static fn (string $alias): string => AmbienteReporte::condicion($alias);
        // Fecha en que el dinero se movió. Cheque: la Fecha Banco de Conciliación Bancaria y,
        // sin ella, la del cheque (nunca antes de la del documento). Lo demás: la del documento.
        $fecha = static fn (string $pago, string $doc, string $cbm): string => "CASE
                WHEN COALESCE({$cbm}.tipo_transaccion, UPPER(NULLIF({$pago}.tipo_operacion_bancaria, ''))) = 'CHEQUE'
                THEN COALESCE({$cbm}.fecha_banco,
                              GREATEST({$doc}.fecha_emision, COALESCE({$cbm}.fecha_cheque, {$pago}.fecha_cobro, {$doc}.fecha_emision)))
                ELSE {$doc}.fecha_emision END";

        return "
            SELECT {$fecha('ip', 'ic', 'cbm')}::DATE AS fecha, ip.monto AS entrada, 0::NUMERIC AS salida
            FROM ingresos_pagos ip
            INNER JOIN ingresos_cabecera ic ON ic.id = ip.id_ingreso
            LEFT JOIN control_bancario_movimientos cbm
                   ON cbm.origen_tipo = 'ingreso' AND cbm.origen_id = ip.id AND cbm.eliminado = FALSE
            WHERE ic.id_empresa = :emp_i
              AND ip.id_forma_cobro IN ({$in})
              AND ic.eliminado = FALSE
              AND COALESCE(ic.estado, 'registrado') NOT IN ('anulado', 'en_revision')
              AND COALESCE(ip.estado_cheque, 'vigente') <> 'anulado'
              AND {$amb('ic')}

            UNION ALL

            SELECT {$fecha('ep', 'ec', 'cbm')}::DATE, 0::NUMERIC, ep.monto
            FROM egresos_pagos ep
            INNER JOIN egresos_cabecera ec ON ec.id = ep.id_egreso
            LEFT JOIN control_bancario_movimientos cbm
                   ON cbm.origen_tipo = 'egreso' AND cbm.origen_id = ep.id AND cbm.eliminado = FALSE
            WHERE ec.id_empresa = :emp_e
              AND ep.id_forma_pago IN ({$in})
              AND ec.eliminado = FALSE
              AND COALESCE(ep.eliminado, FALSE) = FALSE
              AND COALESCE(ec.estado, 'registrado') NOT IN ('anulado', 'en_revision')
              AND COALESCE(ep.estado_cheque, 'vigente') <> 'anulado'
              AND {$amb('ec')}

            UNION ALL

            -- Traspaso que ENTRA al efectivo desde una cuenta que no es efectivo.
            SELECT tc.fecha_emision::DATE, tc.monto, 0::NUMERIC
            FROM traspasos_cabecera tc
            WHERE tc.id_empresa = :emp_ti
              AND tc.id_forma_destino IN ({$in})
              AND (tc.id_forma_origen IS NULL OR tc.id_forma_origen NOT IN ({$in}))
              AND tc.eliminado = FALSE
              AND COALESCE(tc.estado, 'registrado') <> 'anulado'
              AND {$amb('tc')}

            UNION ALL

            -- Traspaso que SALE del efectivo hacia una cuenta que no es efectivo.
            SELECT tc.fecha_emision::DATE, 0::NUMERIC, tc.monto
            FROM traspasos_cabecera tc
            WHERE tc.id_empresa = :emp_to
              AND tc.id_forma_origen IN ({$in})
              AND (tc.id_forma_destino IS NULL OR tc.id_forma_destino NOT IN ({$in}))
              AND tc.eliminado = FALSE
              AND COALESCE(tc.estado, 'registrado') <> 'anulado'
              AND {$amb('tc')}";
    }
}
