<?php
/**
 * Controlador API v1: Cuentas por Pagar (consulta para la app móvil).
 * Adaptador HTTP→JSON: el listado sale de CuentasPorPagarService, el mismo que usa la
 * web (App\controllers\modulos\CuentasPorPagarController), sin duplicar el cálculo.
 *
 * Alcance móvil, más liviano que la web a propósito: solo lectura (saldo por proveedor y
 * sus documentos pendientes), solo la empresa activa (sin consolidado), sin registrar
 * pagos ni exportar — eso se queda en la web (el pago de una compra ya existe en la app,
 * en Compras).
 * Mismo permiso 'modulos/cuentas_por_pagar' que la web y el mismo alcance (§6): sin
 * acceso total, solo lo que registró el usuario.
 * Como todo reporte, muestra solo documentos de producción (AmbienteReporte).
 */

declare(strict_types=1);

namespace App\controllers\api\v1;

use App\controllers\api\ApiBaseController;
use App\Services\modulos\CuentasPorPagarService;

class CuentasPorPagarController extends ApiBaseController
{
    private const ESTADOS = ['PENDIENTES', 'VENCIDAS', 'AL_DIA'];

    /** Nombre corto de cada tipo de documento, como en la web. */
    private const TIPOS = [
        'COMPRA'        => 'Compra',
        'LIQUIDACION'   => 'Liquidación',
        'IMPORTACION'   => 'Importación',
        'SALDO_INICIAL' => 'Saldo inicial',
    ];

    protected function getRutaModulo(): string
    {
        return 'modulos/cuentas_por_pagar';
    }

    /**
     * GET /api/v1/cuentas-por-pagar/resumen?estado=PENDIENTES|VENCIDAS|AL_DIA&buscar=
     * Totales y saldo por proveedor (de mayor a menor saldo).
     */
    public function resumen(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $service = new CuentasPorPagarService();
        $filtros = $this->filtros();
        $filas   = $service->filasUnificadas([$idEmpresa], $filtros);

        $proveedores = $service->resumenPorProveedor($filas);
        $buscar      = $this->normalizar((string) ($_GET['buscar'] ?? ''));
        if ($buscar !== '') {
            $proveedores = array_values(array_filter($proveedores, fn (array $p): bool =>
                str_contains($this->normalizar($p['nombre']), $buscar)
                || str_contains($p['identificacion'], $buscar)));
        }

        $this->jsonOk([
            'estado'      => $filtros['estado'],
            'totales'     => $this->totales($filas),
            'proveedores' => $proveedores,
        ]);
    }

    /**
     * GET /api/v1/cuentas-por-pagar/documentos?id_proveedor=&estado=
     * Documentos del proveedor (su cédula y su RUC cuentan como uno), del más antiguo al más nuevo.
     */
    public function documentos(): void
    {
        $this->requireLeer();
        $idEmpresa   = (int) $_SESSION['id_empresa'];
        $idProveedor = (int) ($_GET['id_proveedor'] ?? 0);
        if ($idProveedor <= 0) {
            $this->jsonError('VALIDACION', 'Falta el proveedor.', 422);
        }

        $repo    = new \App\repositories\modulos\CuentasPorPagarRepository();
        $service = new CuentasPorPagarService($repo);
        $filtros = $this->filtros();
        $filtros['id_proveedor'] = $repo->expandirProveedoresPorIdentificacion([$idProveedor], [$idEmpresa]);
        $filas = $service->filasUnificadas([$idEmpresa], $filtros);

        usort($filas, static fn (array $a, array $b): int =>
            strcmp((string) ($a['fecha_emision'] ?? ''), (string) ($b['fecha_emision'] ?? ''))
            ?: strcmp((string) ($a['numero_documento'] ?? ''), (string) ($b['numero_documento'] ?? '')));

        $docs = array_map(static fn (array $r): array => [
            'tipo'              => (string) ($r['tipo_fuente'] ?? 'COMPRA'),
            'tipo_nombre'       => self::TIPOS[$r['tipo_fuente'] ?? 'COMPRA'] ?? (string) ($r['tipo_fuente'] ?? ''),
            'id'                => (int) ($r['id'] ?? 0),
            'numero'            => (string) ($r['numero_documento'] ?? ''),
            'fecha_emision'     => substr((string) ($r['fecha_emision'] ?? ''), 0, 10),
            'fecha_vencimiento' => substr((string) ($r['fecha_vencimiento'] ?? ''), 0, 10),
            'total'             => round((float) ($r['total'] ?? 0), 2),
            'pagado'            => round((float) ($r['total_pagado'] ?? 0), 2),
            'nc'                => round((float) ($r['total_nc'] ?? 0), 2),
            'retenido'          => round((float) ($r['total_retenido'] ?? 0), 2),
            'saldo'             => round((float) ($r['saldo'] ?? 0), 2),
            'dias_vencido'      => (int) ($r['dias_vencido'] ?? 0),
        ], $filas);

        $primera = $filas[0] ?? [];
        $this->jsonOk([
            'proveedor' => [
                'nombre'         => (string) ($primera['proveedor_nombre'] ?? ''),
                'identificacion' => (string) ($primera['proveedor_ruc'] ?? ''),
                'email'          => (string) ($primera['proveedor_email'] ?? ''),
                'telefono'       => (string) ($primera['proveedor_telefono'] ?? ''),
            ],
            'totales'    => $this->totales($filas),
            'documentos' => $docs,
        ]);
    }

    /**
     * Filtros del listado web con sus valores por defecto (todas las fechas y tipos,
     * vencimiento según el documento) más los registros propios (§6), resueltos del
     * permiso, nunca de la petición.
     */
    private function filtros(): array
    {
        $estado = strtoupper(trim((string) ($_GET['estado'] ?? 'PENDIENTES')));
        if (!in_array($estado, self::ESTADOS, true)) {
            $estado = 'PENDIENTES';
        }
        $perm = $this->getPermisos();
        return [
            'estado'            => $estado,
            'fecha_desde'       => '',
            'fecha_hasta'       => '',
            'id_proveedor'      => '',
            'tipo_fuente'       => '',
            'vencimiento'       => 'DOCUMENTO',
            'alcance'           => 'ESTABLECIMIENTO',
            'orden_col'         => '',
            'orden_dir'         => 'ASC',
            'id_usuario_filtro' => empty($perm['todo']) ? (int) ($_SESSION['id_usuario'] ?? 0) : null,
        ];
    }

    private function totales(array $filas): array
    {
        $t = ['documentos' => 0, 'vencidos' => 0, 'saldo' => 0.0, 'vencido' => 0.0, 'al_dia' => 0.0];
        foreach ($filas as $f) {
            $saldo = (float) ($f['saldo'] ?? 0);
            $t['documentos']++;
            $t['saldo'] += $saldo;
            if ((int) ($f['dias_vencido'] ?? 0) > 0) {
                $t['vencidos']++;
                $t['vencido'] += $saldo;
            } else {
                $t['al_dia'] += $saldo;
            }
        }
        foreach (['saldo', 'vencido', 'al_dia'] as $k) {
            $t[$k] = round($t[$k], 2);
        }
        return $t;
    }

    private function normalizar(string $texto): string
    {
        return \App\Helpers\OrdenFilas::normalizar(trim($texto));
    }
}
