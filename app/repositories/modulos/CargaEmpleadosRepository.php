<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Acceso a datos (solo lectura) para Carga de Empleados.
 *
 * Precarga en una consulta los empleados de la empresa para comparar el archivo
 * sin una consulta por fila. La escritura la hace EmpleadoService, para conservar
 * sus reglas, su transacción, la regeneración de roles y la auditoría.
 */
class CargaEmpleadosRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('empleados');
    }

    public function tieneRelacionTrabajo(): bool
    {
        return $this->columnaExiste('empleados', 'relacion_trabajo_iess');
    }

    /**
     * Empleados vigentes (no eliminados) de la empresa, indexados por identificación,
     * con su último periodo laboral. Con $idUsuarioFiltro solo los que creó ese usuario (§6).
     *
     * @return array<string, array>
     */
    public function getEmpleadosPorIdentificacion(int $idEmpresa, ?int $idUsuarioFiltro = null): array
    {
        // Sin el SQL de 2026-12-09 la columna no existe: se simula vacía.
        $rel = $this->tieneRelacionTrabajo() ? '' : ' NULL::varchar AS relacion_trabajo_iess,';
        $sql = "SELECT e.*,{$rel}
                       per.fecha_ingreso AS ultimo_ingreso,
                       per.fecha_salida  AS ultima_salida
                  FROM empleados e
                  LEFT JOIN LATERAL (
                        SELECT p.fecha_ingreso, p.fecha_salida
                          FROM empleado_periodos p
                         WHERE p.id_empleado = e.id
                           AND p.id_empresa = e.id_empresa
                           AND p.eliminado = false
                         ORDER BY p.fecha_ingreso DESC
                         LIMIT 1
                  ) per ON true
                 WHERE e.id_empresa = :id_empresa
                   AND e.eliminado = false";
        $params = [':id_empresa' => $idEmpresa];
        if ($idUsuarioFiltro !== null) {
            $sql .= ' AND e.created_by = :id_usuario_filtro';
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);

        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[trim((string) $r['identificacion'])] = $r;
        }
        return $out;
    }

    /** Nombre del banco (catálogo global) para mostrarlo en las diferencias. */
    public function nombreBanco(int $id): string
    {
        static $cache = [];
        if (!isset($cache[$id])) {
            $st = $this->db->prepare('SELECT nombre_banco FROM bancos_ecuador WHERE id = :id');
            $st->execute([':id' => $id]);
            $cache[$id] = (string) ($st->fetchColumn() ?: "Banco #{$id}");
        }
        return $cache[$id];
    }

    /** Región (para el décimo cuarto) más usada entre los empleados de la empresa; null si no hay. */
    public function regionMasUsada(int $idEmpresa): ?string
    {
        $st = $this->db->prepare(
            "SELECT region FROM empleados
              WHERE id_empresa = :e AND eliminado = false AND COALESCE(region, '') <> ''
              GROUP BY region ORDER BY COUNT(*) DESC LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa]);
        $r = $st->fetchColumn();
        return $r ? (string) $r : null;
    }

    /** ¿La identificación existe en la empresa aunque el usuario no la vea (registros propios)? */
    public function existeIdentificacion(string $identificacion, int $idEmpresa): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM empleados WHERE id_empresa = :e AND identificacion = :i AND eliminado = false LIMIT 1'
        );
        $st->execute([':e' => $idEmpresa, ':i' => $identificacion]);
        return (bool) $st->fetchColumn();
    }
}
