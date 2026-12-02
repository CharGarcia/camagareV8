<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\repositories\BaseRepository;
use PDO;

/**
 * Descargas Masivas: buscador del filtro opcional Cliente / Proveedor.
 * Solo terceros de la empresa activa y no eliminados.
 */
class DescargaMasivaRepository extends BaseRepository
{
    /** tipo de tercero => [tabla, columna del nombre] */
    private const TERCEROS = [
        'cliente'   => ['clientes', 'nombre'],
        'proveedor' => ['proveedores', 'razon_social'],
    ];

    public function __construct()
    {
        parent::__construct('clientes');
    }

    /**
     * @return array<int, array{id:int, nombre:string, identificacion:string}>
     */
    public function buscarTerceros(int $idEmpresa, string $tipoTercero, string $q, int $limite = 15): array
    {
        if (!isset(self::TERCEROS[$tipoTercero])) {
            return [];
        }
        [$tabla, $colNombre] = self::TERCEROS[$tipoTercero];

        $params = [':id_empresa' => $idEmpresa];
        // Por palabras, en cualquier orden y sin distinguir tildes/eñe (regla del sistema).
        $cond = FiltrosBusqueda::condicionTexto([$colNombre, "COALESCE(identificacion, '')"], $q, $params, 'dmt');
        if ($cond === '') {
            return [];
        }
        $sql = "SELECT id, {$colNombre} AS nombre, COALESCE(identificacion, '') AS identificacion
                FROM {$tabla}
                WHERE id_empresa = :id_empresa
                  AND eliminado  = false
                  AND {$cond}
                ORDER BY {$colNombre}, id
                LIMIT " . max(1, $limite);
        $st = $this->db->prepare($sql);
        $st->execute($params);

        return array_map(static fn(array $r) => [
            'id'             => (int) $r['id'],
            'nombre'         => (string) $r['nombre'],
            'identificacion' => (string) $r['identificacion'],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Tercero de la empresa activa (para validar el filtro y nombrar el archivo).
     * @return array{id:int, nombre:string, identificacion:string}|null
     */
    public function getTercero(int $idEmpresa, string $tipoTercero, int $id): ?array
    {
        if (!isset(self::TERCEROS[$tipoTercero]) || $id <= 0) {
            return null;
        }
        [$tabla, $colNombre] = self::TERCEROS[$tipoTercero];
        $st = $this->db->prepare(
            "SELECT id, {$colNombre} AS nombre, COALESCE(identificacion, '') AS identificacion
             FROM {$tabla}
             WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false
             LIMIT 1"
        );
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ? ['id' => (int) $r['id'], 'nombre' => (string) $r['nombre'], 'identificacion' => (string) $r['identificacion']] : null;
    }
}
