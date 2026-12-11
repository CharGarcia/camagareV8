<?php
/**
 * Modelo TipoRegimen - CRUD de tipos de régimen SRI
 * Tabla: tipo_regimen (catálogo global, sin id_empresa)
 * Campos: id | id_tipo_regimen (según la versión del esquema), codigo, nombre, status
 *
 * La columna id se resuelve UNA vez con TipoRegimenCatalogo::columnaId() (information_schema).
 * Antes se probaba un SQL con id_tipo_regimen y, si fallaba, otro con id: en PostgreSQL
 * el que falla aborta la transacción en curso (25P02). Consultas preparadas (PDO).
 */

declare(strict_types=1);

namespace App\models;

use App\Helpers\TipoRegimenCatalogo;

class TipoRegimen extends BaseModel
{
    /** Columnas ordenables */
    public const COLUMNAS_ORDEN = ['codigo', 'nombre', 'status'];

    /** Columna id del catálogo ('id' o 'id_tipo_regimen'). */
    private function pk(): string
    {
        return TipoRegimenCatalogo::columnaId($this->db);
    }

    /**
     * Lista todos los tipos de régimen con orden y búsqueda
     */
    public function getAll(string $ordenCol = 'codigo', string $ordenDir = 'ASC', string $buscar = ''): array
    {
        // Columna y dirección salen de una whitelist: lo único interpolado en el SQL.
        $col = in_array($ordenCol, self::COLUMNAS_ORDEN, true) ? $ordenCol : 'codigo';
        $dir = strtoupper($ordenDir) === 'DESC' ? 'DESC' : 'ASC';
        try {
            $pk     = $this->pk();
            $where  = '';
            $params = [];
            if ($buscar !== '') {
                $where = ' WHERE (CAST(codigo AS text) LIKE :b OR nombre LIKE :b2)'; // codigo es entero
                $params = [':b' => '%' . $buscar . '%', ':b2' => '%' . $buscar . '%'];
            }
            $st = $this->db->prepare(
                "SELECT {$pk} AS id, codigo, nombre, status FROM tipo_regimen{$where} ORDER BY {$col} {$dir}, {$pk}"
            );
            $st->execute($params);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Verifica si ya existe un tipo de régimen con el código dado.
     */
    public function existeCodigo(string $codigo, ?int $excluirId = null): bool
    {
        try {
            $pk     = $this->pk();
            $sql    = 'SELECT 1 FROM tipo_regimen WHERE CAST(codigo AS text) = :c'; // codigo es entero
            $params = [':c' => trim($codigo)];
            if ($excluirId !== null) {
                $sql .= " AND {$pk} <> :id";
                $params[':id'] = $excluirId;
            }
            $st = $this->db->prepare($sql . ' LIMIT 1');
            $st->execute($params);
            return (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Elimina un tipo de régimen
     */
    public function eliminar(int $id): bool
    {
        try {
            $st = $this->db->prepare("DELETE FROM tipo_regimen WHERE {$this->pk()} = :id");
            return $st->execute([':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Crea un tipo de régimen
     */
    public function crear(string $codigo, string $nombre, int $status): int
    {
        $pk = $this->pk();
        $st = $this->db->prepare(
            "INSERT INTO tipo_regimen (codigo, nombre, status) VALUES (:c, :n, :s) RETURNING {$pk}"
        );
        $st->execute([':c' => $codigo, ':n' => $nombre, ':s' => $status ? 1 : 0]);
        return (int) $st->fetchColumn();
    }

    /**
     * Actualiza un tipo de régimen
     */
    public function actualizar(int $id, string $codigo, string $nombre, int $status): bool
    {
        try {
            $st = $this->db->prepare(
                "UPDATE tipo_regimen SET codigo = :c, nombre = :n, status = :s WHERE {$this->pk()} = :id"
            );
            return $st->execute([':c' => $codigo, ':n' => $nombre, ':s' => $status ? 1 : 0, ':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
