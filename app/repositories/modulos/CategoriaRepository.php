<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class CategoriaRepository extends BaseRepository
{
    protected string $table = 'categorias';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * Devuelve el listado paginado y con búsqueda para Categorías.
     */
    public function getListado(
        int $idEmpresa,
        string $buscar,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        ?int $idUsuarioFiltro = null
    ): array {
        $whereSql = $this->getBaseWhere($idEmpresa, 'c', $idUsuarioFiltro);
        $params   = [':id_empresa' => $idEmpresa];
        if ($idUsuarioFiltro !== null) {
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }

        // Buscador estándar (FiltrosModal): texto libre + filtros clave:valor.
        $productos = "(SELECT COUNT(*) FROM productos p WHERE p.id_categoria = c.id AND p.id_empresa = c.id_empresa AND p.status = 1)";
        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(['c.nombre'], $parsed['texto_libre'], $params, 'tl');
            if ($condicion !== '') {
                $whereSql .= " AND {$condicion}";
            }
        }
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($whereSql, $params, $parsed['filtros'], [
            'texto'    => ['nombre' => 'c.nombre'],
            'exacto'   => ['status' => 'c.status', 'estado' => 'c.status'],
            'numerico' => ['productos' => $productos],
        ]);

        // Validación de columnas permitidas para order by
        $cols = ['nombre' => 'c.nombre', 'status' => 'c.status'];
        $col  = $cols[$ordenCol] ?? 'c.nombre';
        $dir  = ($ordenDir === 'DESC') ? 'DESC' : 'ASC';

        // 1. Contar total
        $sqlCount = "SELECT COUNT(*) FROM {$this->table} c {$whereSql}";
        $stCount  = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        // 2. Obtener filas
        $offset = ($page - 1) * $perPage;
        
        $sqlRows = "SELECT c.id, c.nombre, c.status,
                           (SELECT COUNT(*) FROM productos p WHERE p.id_categoria = c.id AND p.id_empresa = c.id_empresa AND p.status = 1) AS productos_count
                    FROM {$this->table} c
                    {$whereSql}
                    ORDER BY {$col} {$dir}, c.id DESC";
                    
        if ($perPage > 0) {
            $sqlRows .= " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
        }

        $stRows = $this->db->prepare($sqlRows);
        $stRows->execute($params);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total' => $total,
            'rows'  => $rows
        ];
    }

    /**
     * Lista mínima (id, nombre) para llenar un <select>. No es el listado del
     * módulo: no cuenta el total ni calcula productos_count, que es una
     * subconsulta correlacionada ejecutada una vez POR FILA (con 200 categorías
     * y 25.000 productos medía ~186 ms) y que ningún combo usa.
     */
    public function getCombo(int $idEmpresa): array
    {
        $sql = "SELECT c.id, c.nombre
                  FROM {$this->table} c
                  " . $this->getBaseWhere($idEmpresa, 'c') . "
                 ORDER BY c.nombre ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Verifica si existe otra categoría con el mismo nombre para la misma empresa
     */
    public function existeNombre(int $idEmpresa, string $nombre, ?int $excluirId = null): bool
    {
        $sql = "SELECT 1 FROM {$this->table} 
                WHERE id_empresa = :id_empresa 
                  AND UPPER(nombre) = UPPER(:nombre) 
                  AND eliminado = false";
        $params = [
            ':id_empresa' => $idEmpresa,
            ':nombre'     => $nombre
        ];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= " AND id != :id";
            $params[':id'] = $excluirId;
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    /**
     * Obtiene el detalle de una categoría incluyendo nombres de auditoría.
     */
    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT c.*, 
                       u_crea.nombre AS creado_por_nombre,
                       u_act.nombre AS actualizado_por_nombre
                FROM {$this->table} c
                LEFT JOIN usuarios u_crea ON u_crea.id = c.created_by
                LEFT JOIN usuarios u_act ON u_act.id = c.updated_by
                WHERE c.id = :id AND c.id_empresa = :id_empresa AND c.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Cuenta cuántos productos activos tiene asignada la categoría.
     */
    public function contarProductosAsignados(int $id, int $idEmpresa): int
    {
        $sql = "SELECT COUNT(*) FROM productos 
                WHERE id_categoria = :id 
                  AND id_empresa = :id_empresa 
                  AND status = 1"; // en productos quizas tienen eliminado o status
        // NOTA: Ajustar si productos tiene borrado logico "eliminado=false" (el schema decía status y no "eliminado", me basaré en los que encuentre)
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        return (int) $st->fetchColumn();
    }

    /**
     * Crea una nueva categoría.
     */
    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_usuario, created_by, nombre, status, eliminado, created_at
                ) VALUES (
                    :id_empresa, :id_usuario, :created_by, :nombre, :status, :eliminado, CURRENT_TIMESTAMP
                )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => $data['id_empresa'],
            ':id_usuario' => $data['id_usuario'],
            ':created_by' => $data['created_by'],
            ':nombre'     => $data['nombre'],
            ':status'     => $data['status'],
            ':eliminado'  => $data['eliminado'] ? 'true' : 'false'
        ]);
        return $this->lastInsertId();
    }

    /**
     * Actualiza una categoría existente.
     */
    public function update(int $id, int $idEmpresa, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET
                nombre = :nombre,
                status = :status,
                updated_by = :updated_by,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':nombre'     => $data['nombre'],
            ':status'     => $data['status'],
            ':updated_by' => $data['updated_by'],
            ':id'         => $id,
            ':id_empresa' => $idEmpresa
        ]);
    }

    /**
     * Eliminación lógica con campos de auditoría.
     */
    public function delete(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table} SET 
                eliminado = true, 
                deleted_by = :id_u,
                deleted_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':id'         => $id, 
            ':id_empresa' => $idEmpresa,
            ':id_u'       => $idUsuario
        ]);
    }
}
