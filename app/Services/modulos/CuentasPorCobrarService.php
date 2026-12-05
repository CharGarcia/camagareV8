<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\IdentificacionTercero;
use App\Helpers\OrdenFilas;
use App\repositories\modulos\CuentasPorCobrarRepository;

/**
 * Cuentas por Cobrar: armado del listado (facturas + recibos + saldos iniciales) y sus
 * totales. Movido desde CuentasPorCobrarController para que la web y la app móvil
 * (api/v1/CuentasPorCobrarController) usen exactamente el mismo cálculo.
 * Solo lectura: el registro de cobros sigue en el controlador web.
 */
class CuentasPorCobrarService
{
    private CuentasPorCobrarRepository $repo;

    public function __construct(?CuentasPorCobrarRepository $repo = null)
    {
        $this->repo = $repo ?? new CuentasPorCobrarRepository();
    }

    public static function crear(): self
    {
        return new self();
    }

    public function repo(): CuentasPorCobrarRepository
    {
        return $this->repo;
    }

    /**
     * Lista unificada de Cuentas por Cobrar: facturas (ventas_cabecera) +
     * recibos de venta (recibos_venta_cabecera) + saldos iniciales por cobrar,
     * en una sola tabla. Cada fila lleva un campo `origen`
     * ('FACTURA' | 'RECIBO' | 'SALDO_INICIAL') para distinguirla y enrutar acciones.
     * El filtro `tipo_doc` (TODOS | FACTURA | RECIBO | SALDO_INICIAL) decide
     * qué orígenes se incluyen. Los saldos iniciales se filtran por el mismo
     * estado/cliente del listado.
     */
    public function filasUnificadas(int|array $idEmpresa, array $filtros): array
    {
        $tipoDoc = $filtros['tipo_doc'] ?? 'TODOS';

        // Facturas
        $facturas = [];
        if (in_array($tipoDoc, ['TODOS', 'FACTURA'], true)) {
            $facturas = $this->repo->getListado($idEmpresa, $filtros);
            foreach ($facturas as &$f) { $f['origen'] = 'FACTURA'; }
            unset($f);
        }

        // Recibos de venta (mismas columnas que el listado de facturas)
        $recibos = [];
        if (in_array($tipoDoc, ['TODOS', 'RECIBO'], true)) {
            $recibos = $this->repo->getListadoRecibos($idEmpresa, $filtros);
            foreach ($recibos as &$r) { $r['origen'] = 'RECIBO'; }
            unset($r);
        }

        // Saldos iniciales (todos; se filtran en PHP por el mismo estado del listado).
        // No guardan vendedor: el filtro Vendedor se aplica por el vendedor asignado al cliente.
        if (!$this->repo->incluyeSaldosIniciales($filtros)) {
            $saldos = [];
        } else {
            $saldos = $this->repo->getSaldosInicialesCxc($idEmpresa, [
                'estado'      => 'TODOS',
                'id_cliente'  => $filtros['id_cliente'] ?? '',
                'id_vendedor' => $filtros['id_vendedor'] ?? '',
                'fecha_desde' => $filtros['fecha_desde'] ?? '',
                'fecha_hasta' => $filtros['fecha_hasta'] ?? '',
                'vencimiento' => $filtros['vencimiento'] ?? '',
                // Alcance del usuario (§6): el mismo que aplican facturas y recibos
                'id_vendedor_filtro' => $filtros['id_vendedor_filtro'] ?? [],
                'id_usuario_filtro'  => $filtros['id_usuario_filtro'] ?? null,
            ]);
        }

        $estado = $filtros['estado'] ?? 'PENDIENTES';
        $filasSI = [];
        foreach ($saldos as $s) {
            $pend = (float)$s['saldo_pendiente'];
            $venc = ((int)($s['dias_vencido'] ?? 0)) > 0;
            $incluir = match ($estado) {
                'PENDIENTES' => $pend > 0,
                'VENCIDAS'   => $pend > 0 && $venc,
                'AL_DIA'     => $pend > 0 && !$venc,
                'PAGADAS'    => $pend <= 0,
                'A_FAVOR'    => $pend <= -0.01, // retenciones + NC por encima del saldo inicial
                default      => true, // TODOS
            };
            if (!$incluir) continue;

            $filasSI[] = [
                'origen'            => 'SALDO_INICIAL',
                'id'                => (int)$s['id'],
                'id_empresa'        => (int)($s['id_empresa'] ?? 0),
                'establecimiento'   => $s['establecimiento'] ?? '',
                'empresa_nombre'    => $s['empresa_nombre'] ?? '',
                'numero_factura'    => $s['nro_documento'],
                'id_cliente'        => $s['id_cliente'] ?? null,
                'cliente_nombre'    => $s['nombre_cliente'],
                'cliente_ruc'       => $s['ruc_cliente'],
                'cliente_email'     => '',
                'cliente_telefono'  => '',
                'vendedor_nombre'   => $s['vendedor_nombre'] ?? '', // el vendedor asignado al cliente
                'fecha_emision'     => $s['fecha_emision'],
                'fecha_vencimiento' => $s['fecha_vencimiento'],
                'total'             => $s['saldo_inicial'],
                'total_cobrado'     => $s['monto_cobrado'],
                'total_retenido'    => $s['monto_retenido'] ?? 0,
                'total_nc'          => $s['monto_nc'] ?? 0,
                'saldo'             => $s['saldo_pendiente'],
                'dias_vencido'      => (int)($s['dias_vencido'] ?? 0),
                'dias_transcurridos'=> (int)($s['dias_transcurridos'] ?? 0),
            ];
        }

        $filas = array_merge($facturas, $recibos, $filasSI);

        // Orden final del listado ya unificado: por defecto alfabético por cliente (A-Z)
        // o el que el usuario eligió en las cabeceras (`orden_col`/`orden_dir`). Al pasar
        // por aquí la pantalla, el Excel y el PDF, los tres salen con el mismo orden.
        return $this->repo->ordenarFilas($filas, $filtros);
    }

    /**
     * Tarjetas superiores calculadas sobre las filas del listado con estado "Pendientes":
     * mismo resultado que repo->getEstadisticas() (vencido = días vencido > 0) sin volver
     * a consultar. Las filas ya traen solo documentos con saldo > 0.
     */
    public function estadisticasDeFilas(array $filas): array
    {
        $r = ['total_facturas' => 0, 'total_saldo' => 0.0, 'total_vencido' => 0.0, 'total_al_dia' => 0.0, 'facturas_vencidas' => 0];
        foreach ($filas as $f) {
            $saldo = (float)$f['saldo'];
            $r['total_facturas']++;
            $r['total_saldo'] += $saldo;
            if ((int)($f['dias_vencido'] ?? 0) > 0) {
                $r['total_vencido'] += $saldo;
                $r['facturas_vencidas']++;
            } else {
                $r['total_al_dia'] += $saldo;
            }
        }
        foreach (['total_saldo', 'total_vencido', 'total_al_dia'] as $k) {
            $r[$k] = round($r[$k], 2);
        }
        return $r;
    }

    /**
     * Resumen por cliente para la app móvil: saldo, vencido y número de documentos de cada
     * cliente, de mayor a menor saldo. La clave es la identificación BASE (cédula y RUC del
     * mismo contribuyente cuentan como uno), igual que la vista "Por cliente" de la web.
     */
    public function resumenPorCliente(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $r) {
            $nombre = trim((string)($r['cliente_nombre'] ?? '')) ?: 'Sin cliente';
            $key = IdentificacionTercero::claveGrupo($r['cliente_ruc'] ?? null, $nombre);
            $g = &$grupos[$key];
            $g ??= ['id' => (int)($r['id_cliente'] ?? 0), 'nombre' => $nombre, 'identificacion' => (string)($r['cliente_ruc'] ?? ''),
                    'documentos' => 0, 'vencidos' => 0, 'saldo' => 0.0, 'vencido' => 0.0, 'max_dias_vencido' => 0];
            if ($g['id'] === 0 && !empty($r['id_cliente'])) {
                $g['id'] = (int)$r['id_cliente'];
            }
            $saldo = (float)($r['saldo'] ?? 0);
            $dias  = (int)($r['dias_vencido'] ?? 0);
            $g['documentos']++;
            $g['saldo'] += $saldo;
            if ($dias > 0) {
                $g['vencidos']++;
                $g['vencido'] += $saldo;
                $g['max_dias_vencido'] = max($g['max_dias_vencido'], $dias);
            }
            unset($g);
        }
        foreach ($grupos as &$g) {
            $g['saldo']   = round($g['saldo'], 2);
            $g['vencido'] = round($g['vencido'], 2);
        }
        unset($g);
        usort($grupos, static fn (array $a, array $b): int => ($b['saldo'] <=> $a['saldo'])
            ?: strcmp(OrdenFilas::normalizar($a['nombre']), OrdenFilas::normalizar($b['nombre'])));
        return array_values($grupos);
    }
}
