<?php
/**
 * Controlador API v1: Cuentas por Cobrar (consulta para la app móvil).
 * Adaptador HTTP→JSON: el listado sale de CuentasPorCobrarService, el mismo que usa la
 * web (App\controllers\modulos\CuentasPorCobrarController), sin duplicar el cálculo.
 *
 * Alcance móvil, más liviano que la web a propósito: solo lectura (saldo por cliente y
 * sus documentos pendientes), solo la empresa activa (sin consolidado), sin cobros,
 * correos, WhatsApp ni exportaciones — eso se queda en la web.
 * Mismo permiso 'modulos/cuentas_por_cobrar' que la web y el mismo alcance del usuario
 * (§6): registros propios / vendedor vinculado y "Vendedores que puede ver".
 * Como todo reporte, muestra solo documentos de producción (AmbienteReporte).
 */

declare(strict_types=1);

namespace App\controllers\api\v1;

use App\controllers\api\ApiBaseController;
use App\Helpers\AlcanceRegistros;
use App\Services\modulos\CuentasPorCobrarService;

class CuentasPorCobrarController extends ApiBaseController
{
    /** Estados que ofrece la app (los mismos nombres que el filtro de la web). */
    private const ESTADOS = ['PENDIENTES', 'VENCIDAS', 'AL_DIA'];

    protected function getRutaModulo(): string
    {
        return 'modulos/cuentas_por_cobrar';
    }

    /**
     * GET /api/v1/cuentas-por-cobrar/resumen?estado=PENDIENTES|VENCIDAS|AL_DIA&buscar=
     * Totales y saldo por cliente (de mayor a menor saldo).
     */
    public function resumen(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $service = CuentasPorCobrarService::crear();
        $filtros = $this->filtros($idEmpresa);
        $filas   = $service->filasUnificadas([$idEmpresa], $filtros);

        $clientes = $service->resumenPorCliente($filas);
        $buscar   = $this->normalizar((string) ($_GET['buscar'] ?? ''));
        if ($buscar !== '') {
            $clientes = array_values(array_filter($clientes, fn (array $c): bool =>
                str_contains($this->normalizar($c['nombre']), $buscar)
                || str_contains($c['identificacion'], $buscar)));
        }

        $this->jsonOk([
            'estado'   => $filtros['estado'],
            'totales'  => $this->totales($filas),
            'clientes' => $clientes,
        ]);
    }

    /**
     * GET /api/v1/cuentas-por-cobrar/documentos?id_cliente=&estado=
     * Documentos del cliente (su cédula y su RUC cuentan como uno), del más antiguo al más nuevo.
     */
    public function documentos(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idCliente = (int) ($_GET['id_cliente'] ?? 0);
        if ($idCliente <= 0) {
            $this->jsonError('VALIDACION', 'Falta el cliente.', 422);
        }

        $service = CuentasPorCobrarService::crear();
        $filtros = $this->filtros($idEmpresa);
        $filtros['id_cliente'] = $service->repo()->expandirClientesPorIdentificacion([$idCliente], [$idEmpresa]);
        $filas = $service->filasUnificadas([$idEmpresa], $filtros);

        usort($filas, static fn (array $a, array $b): int =>
            strcmp((string) ($a['fecha_emision'] ?? ''), (string) ($b['fecha_emision'] ?? ''))
            ?: strcmp((string) ($a['numero_factura'] ?? ''), (string) ($b['numero_factura'] ?? '')));

        $docs = array_map(static fn (array $r): array => [
            'origen'            => (string) ($r['origen'] ?? 'FACTURA'),
            'id'                => (int) ($r['id'] ?? 0),
            'numero'            => (string) ($r['numero_factura'] ?? ''),
            'fecha_emision'     => substr((string) ($r['fecha_emision'] ?? ''), 0, 10),
            'fecha_vencimiento' => substr((string) ($r['fecha_vencimiento'] ?? ''), 0, 10),
            'total'             => round((float) ($r['total'] ?? 0), 2),
            'cobrado'           => round((float) ($r['total_cobrado'] ?? 0), 2),
            'nc'                => round((float) ($r['total_nc'] ?? 0), 2),
            'retenido'          => round((float) ($r['total_retenido'] ?? 0), 2),
            'saldo'             => round((float) ($r['saldo'] ?? 0), 2),
            'dias_vencido'      => (int) ($r['dias_vencido'] ?? 0),
            'vendedor'          => (string) ($r['vendedor_nombre'] ?? ''),
        ], $filas);

        $primera = $filas[0] ?? [];
        $this->jsonOk([
            'cliente' => [
                'nombre'         => (string) ($primera['cliente_nombre'] ?? ''),
                'identificacion' => (string) ($primera['cliente_ruc'] ?? ''),
                'email'          => (string) ($primera['cliente_email'] ?? ''),
                'telefono'       => (string) ($primera['cliente_telefono'] ?? ''),
            ],
            'totales'    => $this->totales($filas),
            'documentos' => $docs,
        ]);
    }

    /**
     * Filtros del listado web con sus valores por defecto (todas las fechas, todos los tipos
     * de documento, vencimiento según el documento) más el alcance del usuario (§6), resuelto
     * de la sesión y el permiso, nunca de la petición.
     */
    private function filtros(int $idEmpresa): array
    {
        $estado = strtoupper(trim((string) ($_GET['estado'] ?? 'PENDIENTES')));
        if (!in_array($estado, self::ESTADOS, true)) {
            $estado = 'PENDIENTES';
        }
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $alcance = AlcanceRegistros::acotarAVendedoresVisibles(
            AlcanceRegistros::resolver($this->getPermisos(), $idUsuario, [$idEmpresa]),
            $idUsuario,
            [$idEmpresa],
            $this->getRutaModulo()
        );
        return AlcanceRegistros::acotarAVendedorElegido(array_merge([
            'estado'      => $estado,
            'tipo_doc'    => 'TODOS',
            'fecha_desde' => '',
            'fecha_hasta' => '',
            'vencimiento' => 'DOCUMENTO',
            'id_cliente'  => '',
            'id_vendedor' => '',
            'producto'    => '',
            'id_producto' => '',
            'alcance'     => 'ESTABLECIMIENTO',
            'orden_col'   => '',
            'orden_dir'   => 'ASC',
        ], $alcance));
    }

    /** Totales de las filas listadas: saldo, vencido, al día y número de documentos. */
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
