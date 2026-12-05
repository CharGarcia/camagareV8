<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CuentasPorPagarRepository;
use App\repositories\modulos\EgresoRepository;
use App\Rules\modulos\EgresoRules;
use App\Services\LogSistemaService;
use App\Services\SecuencialService;
use App\core\Database;

/**
 * Registro de pagos a proveedores (Cuentas por Pagar).
 *
 * Extraído de CuentasPorPagarController::registrarPagoAjax() (que antes hacía
 * toda la lógica de negocio inline) para respetar Controller → Service.
 */
class CuentasPorPagarService
{
    private CuentasPorPagarRepository $repo;
    private LogSistemaService $log;

    public function __construct(?CuentasPorPagarRepository $repo = null, ?LogSistemaService $log = null)
    {
        $this->repo = $repo ?? new CuentasPorPagarRepository();
        $this->log  = $log  ?? new LogSistemaService();
    }

    /**
     * Valida los datos de un pago (documento existe, saldo suficiente) y
     * devuelve el documento + punto de emisión ya resueltos. Lanza excepción
     * si algo no es válido — mismos mensajes que antes mostraba el controller.
     */
    public function validarPago(array $d): array
    {
        $idDoc       = (int) ($d['id_doc'] ?? 0);
        $tipoFuente  = trim((string) ($d['tipo_fuente'] ?? 'COMPRA'));
        $monto       = (float) ($d['monto'] ?? 0);
        $idPunto     = (int) ($d['id_punto_emision'] ?? 0);
        $idFormaPago = (int) ($d['id_forma_pago'] ?? 0);
        $idEmpresa   = (int) ($d['id_empresa'] ?? 0);

        if ($idDoc <= 0 || $monto <= 0 || $idFormaPago <= 0 || $idPunto <= 0) {
            throw new \InvalidArgumentException('Datos incompletos. Verifique serie, monto y forma de pago.');
        }

        $punto = $this->repo->getPuntoEmisionPorId($idPunto, $idEmpresa);
        if (!$punto) {
            throw new \InvalidArgumentException('La serie (punto de emisión) no es válida o está inactiva.');
        }

        $doc = $this->repo->getDocumentoParaPago($idDoc, $tipoFuente, $idEmpresa);
        if (!$doc) {
            throw new \InvalidArgumentException('Documento no encontrado.');
        }

        $saldo = (float) $doc['saldo'];
        if ($saldo <= 0) {
            throw new \InvalidArgumentException('Este documento ya se encuentra pagado.');
        }
        if ($monto > $saldo + 0.001) {
            throw new \InvalidArgumentException("El monto ($monto) supera el saldo pendiente ($saldo).");
        }

        return ['doc' => $doc, 'punto' => $punto, 'saldo' => $saldo, 'tipoFuente' => $tipoFuente, 'monto' => $monto];
    }

    /**
     * Registra el pago real: revalida saldo, genera secuencial NUEVO y crea el
     * egreso. Se puede llamar de inmediato (pago sin aprobación) o más tarde
     * desde el callback de aprobación, con los mismos datos guardados en el
     * momento en que se solicitó — siempre revalida contra el estado actual.
     */
    public function registrarPago(array $d): array
    {
        $val = $this->validarPago($d);
        $doc = $val['doc'];
        $punto = $val['punto'];
        $saldo = $val['saldo'];
        $tipoFuente = $val['tipoFuente'];
        $monto = $val['monto'];

        $idEmpresa   = (int) $d['id_empresa'];
        $idUsuario   = (int) $d['id_usuario'];
        $idDoc       = (int) $d['id_doc'];
        $idFormaPago = (int) $d['id_forma_pago'];
        $idPunto     = (int) $d['id_punto_emision'];
        $idConcepto  = !empty($d['id_egreso_concepto']) ? (int) $d['id_egreso_concepto'] : null;
        $fechaPago   = trim((string) ($d['fecha_pago'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $observ      = trim((string) ($d['observaciones'] ?? ''));
        $tipoOp      = trim((string) ($d['tipo_operacion_bancaria'] ?? ''));
        $numOp       = trim((string) ($d['numero_operacion'] ?? ''));
        $fechaCobro  = !empty($d['fecha_cobro']) ? trim((string) $d['fecha_cobro']) : $fechaPago;

        $totalDoc  = (float) $doc['importe_total'];
        // 'IMPORTACION' es un tipo_fuente legítimo (factura del proveedor del
        // exterior, ver CuentasPorPagarRepository), no solo COMPRA/LIQUIDACION.
        $tipoDocEg = match ($tipoFuente) {
            'LIQUIDACION'  => 'LIQUIDACION',
            'IMPORTACION'  => 'IMPORTACION',
            default        => 'COMPRA',
        };

        // Se abre la transacción ANTES de calcular el secuencial y se mantiene hasta el INSERT
        // final (EgresoService::registrar()): el lock de obtenerSiguienteSecuencial() se libera
        // solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
        $secuencialService = new SecuencialService();
        $secRes = $secuencialService->obtenerSiguienteSecuencial($idPunto, 'Egresos', $fechaPago);
        $secuencial = $secRes['formateado'];

        $codEst = str_pad((string) ($punto['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $codPto = str_pad((string) ($punto['punto'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $numEgr = "{$codEst}-{$codPto}-{$secuencial}";
        $numDoc = $doc['numero_documento'] ?? '';

        $payload = [
            'id_empresa'         => $idEmpresa,
            'id_punto_emision'   => $idPunto,
            'establecimiento'    => $codEst,
            'punto_emision'      => $codPto,
            'secuencial'         => $secuencial,
            'numero_egreso'      => $numEgr,
            'fecha_emision'      => $fechaPago,
            'tipo_egreso'        => match ($tipoFuente) {
                'LIQUIDACION'  => 'COMPRA_LIQUIDACION',
                'IMPORTACION'  => 'IMPORTACION_FACTURA',
                default        => 'COMPRA_FACTURA',
            },
            'tipo_sujeto'        => 'PROVEEDOR',
            'id_proveedor'       => (int) $doc['id_proveedor'],
            'id_empleado'        => null,
            'id_egreso_concepto' => $idConcepto,
            'monto_total'        => $monto,
            'observaciones'      => $observ ?: "Pago de {$tipoDocEg} {$numDoc}",
            'estado'             => 'registrado',
            'usuario_id'         => $idUsuario,
            'detalles' => [[
                'tipo_documento'          => $tipoDocEg,
                'id_referencia_documento' => $idDoc,
                'numero_documento'        => $numDoc,
                'fecha_documento'         => $doc['fecha_emision'] ?? null,
                'descripcion'             => "Pago de {$tipoDocEg} {$numDoc}",
                'monto_documento'         => $totalDoc,
                'saldo_anterior'          => $saldo,
                'monto_pagado'            => $monto,
                'saldo_actual'            => max(0.0, $saldo - $monto),
            ]],
            'pagos' => [[
                'id_forma_pago'           => $idFormaPago,
                'monto'                   => $monto,
                'fecha_cobro'             => $fechaCobro,
                'referencia'              => $numOp ?: null,
                'tipo_operacion_bancaria' => $tipoOp ?: null,
                'numero_cheque'           => ($tipoOp === 'CHEQUE' ? $numOp : null) ?: null,
            ]],
        ];

        $egresoService = new EgresoService(new EgresoRepository(), new EgresoRules(), $this->log);
        $idEgreso = $egresoService->registrar($payload);

        if ($managedTransaction) {
            $db->commit();
            // La transacción es nuestra: el asiento se genera después del COMMIT (ver EgresoService::registrar).
            $egresoService->tareasPostCommit($idEgreso, $payload);
        }

        $nuevoSaldo = $saldo - $monto;

        return [
            'mensaje'       => "Pago registrado correctamente. Egreso: {$numEgr}",
            'id_egreso'     => $idEgreso,
            'numero_egreso' => $numEgr,
            'nuevo_saldo'   => number_format($nuevoSaldo, 2, '.', ''),
            'pagado'        => $nuevoSaldo <= 0.001,
            'doc'           => $doc,
        ];
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    // LISTADO (compartido por la web y la app móvil)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Lista unificada de Cuentas por Pagar: compras/liquidaciones/importaciones + saldos
     * iniciales por pagar. Cada fila lleva `tipo_fuente` (COMPRA | LIQUIDACION |
     * IMPORTACION | SALDO_INICIAL). Movido desde CuentasPorPagarController para que la
     * web y la API móvil (api/v1/CuentasPorPagarController) usen el mismo cálculo.
     */
    public function filasUnificadas(int|array $idEmpresa, array $filtros): array
    {
        // Compras + liquidaciones + importaciones
        $docs = $this->repo->getListado($idEmpresa, $filtros);

        // Si el usuario filtró explícitamente por tipo (COMPRA/LIQUIDACION/
        // IMPORTACION), no incluir saldos iniciales (no aplican a ese filtro).
        $tipo = $filtros['tipo_fuente'] ?? '';
        if (in_array($tipo, ['COMPRA', 'LIQUIDACION', 'IMPORTACION'], true)) {
            return $this->repo->ordenarFilas($docs, $filtros);
        }

        // Saldos iniciales (todos; se filtran en PHP por el mismo estado)
        $saldos = $this->repo->getSaldosInicialesCxp($idEmpresa, [
            'estado'       => 'TODOS',
            'id_proveedor' => $filtros['id_proveedor'] ?? '',
            'fecha_desde'  => $filtros['fecha_desde'] ?? '',
            'fecha_hasta'  => $filtros['fecha_hasta'] ?? '',
            'vencimiento'  => $filtros['vencimiento'] ?? '',
            // Registros propios (§6): el mismo alcance que compras, liquidaciones e
            // importaciones. Sin esto, quien no tiene acceso total veía en el listado los
            // saldos iniciales de todos (las tarjetas sí los filtraban).
            'id_usuario_filtro' => $filtros['id_usuario_filtro'] ?? null,
        ]);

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
                default      => true, // TODOS
            };
            if (!$incluir) continue;

            $filasSI[] = [
                'tipo_fuente'        => 'SALDO_INICIAL',
                'id'                 => (int)$s['id'],
                'id_empresa'         => (int)($s['id_empresa'] ?? 0),
                'establecimiento'    => $s['establecimiento'] ?? '',
                'empresa_nombre'     => $s['empresa_nombre'] ?? '',
                'id_proveedor'       => $s['id_proveedor'] ?? null,
                'proveedor_nombre'   => $s['nombre_proveedor'],
                'proveedor_ruc'      => $s['ruc_proveedor'],
                'proveedor_email'    => '',
                'proveedor_telefono' => '',
                'numero_documento'   => $s['nro_documento'],
                'fecha_emision'      => $s['fecha_emision'],
                'fecha_vencimiento'  => $s['fecha_vencimiento'],
                'total'              => $s['saldo_inicial'],
                'total_pagado'       => $s['monto_pagado'],
                'total_nc'           => 0,
                'total_nd'           => 0,
                'total_retenido'     => 0,
                'saldo'              => $s['saldo_pendiente'],
                'dias_vencido'       => (int)($s['dias_vencido'] ?? 0),
            ];
        }

        $filas = array_merge($docs, $filasSI);

        // Orden final del listado ya unificado: por defecto alfabético por proveedor (A-Z)
        // o el que el usuario eligió en las cabeceras (`orden_col`/`orden_dir`). Al pasar
        // por aquí la pantalla, el Excel y el PDF, los tres salen con el mismo orden.
        return $this->repo->ordenarFilas($filas, $filtros);
    }

    /**
     * Tarjetas superiores. Con estado "Pendientes" y sin filtro de tipo salen de las mismas
     * filas del listado; en otro caso, repo->getEstadisticas(). Vencido = días vencido > 0.
     */
    public function estadisticas(array $idsEmpresa, array $filtros, array $filas): array
    {
        if (($filtros['estado'] ?? 'PENDIENTES') !== 'PENDIENTES' || !empty($filtros['tipo_fuente'])) {
            return $this->repo->getEstadisticas($idsEmpresa, $filtros);
        }
        $r = ['total_docs' => 0, 'total_saldo' => 0.0, 'total_vencido' => 0.0, 'total_al_dia' => 0.0, 'docs_vencidos' => 0];
        foreach ($filas as $f) {
            $saldo = (float)$f['saldo'];
            $r['total_docs']++;
            $r['total_saldo'] += $saldo;
            if ((int)($f['dias_vencido'] ?? 0) > 0) {
                $r['total_vencido'] += $saldo;
                $r['docs_vencidos']++;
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
     * Resumen por proveedor para la app móvil: saldo, vencido y número de documentos de cada
     * proveedor, de mayor a menor saldo. La clave es la identificación BASE (cédula y RUC del
     * mismo contribuyente cuentan como uno), igual que la vista "Por proveedor" de la web.
     */
    public function resumenPorProveedor(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $r) {
            $nombre = trim((string)($r['proveedor_nombre'] ?? '')) ?: "Sin proveedor";
            $key = \App\Helpers\IdentificacionTercero::claveGrupo((string)($r['proveedor_ruc'] ?? ''), $nombre);
            $g = &$grupos[$key];
            $g ??= ['id' => (int)($r['id_proveedor'] ?? 0), 'nombre' => $nombre, 'identificacion' => (string)($r['proveedor_ruc'] ?? ''),
                    'documentos' => 0, 'vencidos' => 0, 'saldo' => 0.0, 'vencido' => 0.0, 'max_dias_vencido' => 0];
            if ($g['id'] === 0 && !empty($r['id_proveedor'])) {
                $g['id'] = (int)$r['id_proveedor'];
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
            ?: strcmp(\App\Helpers\OrdenFilas::normalizar($a['nombre']), \App\Helpers\OrdenFilas::normalizar($b['nombre'])));
        return array_values($grupos);
    }
}
