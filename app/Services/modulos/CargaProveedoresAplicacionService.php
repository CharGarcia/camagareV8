<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Services\LogSistemaService;

/**
 * Aplica una carga de proveedores ya validada.
 *
 * Escribe a través de ProveedorService::crear()/actualizar() para conservar sus
 * reglas, su transacción y su auditoría (cada proveedor queda en log_sistema con
 * sus datos antes/después). Se procesa PROVEEDOR A PROVEEDOR, cada uno con su
 * transacción: BaseRepository::commit() confirmaría en el primero cualquier
 * transacción externa, y así un fallo aislado no tumba la carga completa.
 */
class CargaProveedoresAplicacionService
{
    private ProveedorService $proveedorService;
    private LogSistemaService $logService;

    public function __construct(ProveedorService $proveedorService, LogSistemaService $logService)
    {
        $this->proveedorService = $proveedorService;
        $this->logService       = $logService;
    }

    /**
     * @param array $informe Salida de CargaProveedoresValidacionService::validar().
     */
    public function aplicar(array $informe, int $idEmpresa, int $idUsuario): array
    {
        $resultado = [
            'creados'      => 0,
            'actualizados' => 0,
            'sin_cambios'  => 0,
            'omitidos'     => 0,
            'fallidos'     => 0,
            'detalle'      => [],
        ];

        foreach ($informe['proveedores'] ?? [] as $p) {
            if (!empty($p['errores'])) {
                $resultado['omitidos']++;
                continue;
            }
            if ($p['accion'] === 'sin_cambios') {
                $resultado['sin_cambios']++;
                continue;
            }

            $datos = $p['datos'] + [
                'id_empresa' => $idEmpresa,
                'id_usuario' => $idUsuario,
            ];

            try {
                if ($p['accion'] === 'crear') {
                    $this->proveedorService->crear($datos + ['unidad_tiempo' => 'DIAS']);
                    $resultado['creados']++;
                } else {
                    $this->proveedorService->actualizar((int) $p['id_proveedor'], $idEmpresa, $p['conservar'] + $datos);
                    $resultado['actualizados']++;
                }
            } catch (\Throwable $e) {
                if (str_contains($e->getMessage(), 'SQLSTATE')) {
                    // El usuario ve un mensaje simple; el detalle técnico queda en el registro de errores.
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'aplicar', 'fila' => $p['fila']]);
                }
                $resultado['fallidos']++;
                $resultado['detalle'][] = [
                    'fila'           => $p['fila'],
                    'identificacion' => $p['identificacion'],
                    'nombre'         => $p['nombre'],
                    'mensaje'        => $this->mensajeLegible($e),
                ];
            }
        }

        $this->logService->registrar(
            $idUsuario,
            $idEmpresa,
            'carga_masiva_excel',
            'proveedores',
            null,
            null,
            [
                'modo'         => $informe['modo'] ?? 'completa',
                'columnas'     => $informe['parcial'] ?? null,
                'creados'      => $resultado['creados'],
                'actualizados' => $resultado['actualizados'],
                'sin_cambios'  => $resultado['sin_cambios'],
                'omitidos'     => $resultado['omitidos'],
                'fallidos'     => $resultado['fallidos'],
            ]
        );

        return $resultado;
    }

    /** Traduce los errores de Postgres más probables a algo que el usuario entienda. */
    private function mensajeLegible(\Throwable $e): string
    {
        $msg = $e->getMessage();
        if (str_contains($msg, '23505')) {
            return 'Ya existe un proveedor con esta identificación (quizá se registró mientras se aplicaba la carga).';
        }
        if (str_contains($msg, '23503')) {
            return 'Uno de los datos elegidos (banco, retención, sustento o serie) ya no existe.';
        }
        if (str_contains($msg, '22001')) {
            return 'Un texto excede el largo permitido por la base de datos.';
        }
        if (str_contains($msg, 'SQLSTATE')) {
            return 'No se pudo guardar por un error de base de datos.';
        }
        return $msg;
    }
}
