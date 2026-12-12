<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\models\BaseModel;

class PlantillasPdfRepository extends BaseModel
{
    /**
     * Listado con el buscador estándar (FiltrosModal): texto libre sobre las columnas visibles
     * y claves clave:valor (nombre, tipo, banco, descripcion, estado). `$tipo` es el filtro
     * anterior por URL (?tipo=), que se sigue aceptando. Consultas preparadas.
     */
    public function getListado(int $idEmpresa, string $buscar = '', string $tipo = '', int $page = 1, int $perPage = 20): array
    {
        $offset = max(0, ($page - 1) * $perPage);
        $params = [':id_empresa' => $idEmpresa];
        $where  = "WHERE p.eliminado = false AND p.id_empresa = :id_empresa";

        if ($tipo !== '') {
            $where .= " AND p.tipo_documento = :tipo_url";
            $params[':tipo_url'] = $tipo;
        }

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                ['p.nombre', 'p.descripcion', 'p.tipo_documento', 'b.nombre_banco'],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'  => [
                'nombre'      => 'p.nombre',
                'descripcion' => 'p.descripcion',
                'banco'       => "COALESCE(b.nombre_banco, '')",
            ],
            'exacto' => [
                'tipo'   => 'p.tipo_documento',
                'estado' => "CASE WHEN p.es_activa THEN 'activa' ELSE 'borrador' END",
            ],
        ]);

        $from = "FROM plantillas_pdf p
                 LEFT JOIN usuarios u ON u.id = p.created_by
                 LEFT JOIN bancos_ecuador b ON b.id = p.id_banco
                 {$where}";

        $st = $this->db->prepare("SELECT COUNT(*) {$from}");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $st = $this->db->prepare(
            "SELECT p.id, p.tipo_documento, p.nombre, p.descripcion, p.es_activa, p.estado,
                    p.id_banco, b.nombre_banco AS banco_nombre,
                    p.created_at, p.updated_at,
                    u.nombre AS creado_por
             {$from}
             ORDER BY p.tipo_documento ASC, p.nombre ASC, p.id DESC
             LIMIT " . (int) $perPage . " OFFSET " . (int) $offset
        );
        $st->execute($params);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);

        return ['rows' => $rows, 'total' => $total];
    }

    public function getPorId(int $id): ?array
    {
        $rows = $this->query(
            "SELECT * FROM plantillas_pdf WHERE id = {$id} AND eliminado = false"
        );
        return $rows[0] ?? null;
    }

    /**
     * Plantilla activa. Si $idBanco viene informado, busca primero la activa de
     * ESE banco; si no existe, cae a la activa genérica de la empresa (id_banco NULL).
     */
    public function getActiva(int $idEmpresa, string $tipoDocumento, ?int $idBanco = null): ?array
    {
        $tipo = $this->escape($tipoDocumento);

        if ($idBanco !== null) {
            $rows = $this->query(
                "SELECT * FROM plantillas_pdf
                 WHERE id_empresa = {$idEmpresa}
                   AND tipo_documento = '{$tipo}'
                   AND id_banco = {$idBanco}
                   AND es_activa = true
                   AND eliminado = false
                 LIMIT 1"
            );
            if (!empty($rows)) return $rows[0];
        }

        $rows = $this->query(
            "SELECT * FROM plantillas_pdf
             WHERE id_empresa = {$idEmpresa}
               AND tipo_documento = '{$tipo}'
               AND id_banco IS NULL
               AND es_activa = true
               AND eliminado = false
             LIMIT 1"
        );
        return $rows[0] ?? null;
    }

    /** Cualquier plantilla (activa o borrador) de un banco específico, para reutilizarla en vez de duplicar. */
    public function getPorBanco(int $idEmpresa, string $tipoDocumento, int $idBanco): ?array
    {
        $tipo = $this->escape($tipoDocumento);
        $rows = $this->query(
            "SELECT * FROM plantillas_pdf
             WHERE id_empresa = {$idEmpresa}
               AND tipo_documento = '{$tipo}'
               AND id_banco = {$idBanco}
               AND eliminado = false
             ORDER BY es_activa DESC, id DESC
             LIMIT 1"
        );
        return $rows[0] ?? null;
    }

    public function crear(array $data): int
    {
        $idEmpresa     = (int)$data['id_empresa'];
        $tipo          = $this->escape($data['tipo_documento'] ?? 'factura_venta');
        $nombre        = $this->escape($data['nombre'] ?? '');
        $descripcion   = $this->escape($data['descripcion'] ?? '');
        $config        = $this->escape($data['configuracion'] ?? '{"pagina":{"formato":"A4","orientacion":"P","margenTop":10,"margenLeft":10,"margenRight":10},"elementos":[]}');
        $createdBy     = (int)($data['created_by'] ?? 0);
        $idBanco       = isset($data['id_banco']) && (int)$data['id_banco'] > 0 ? (int)$data['id_banco'] : null;
        $idBancoSql    = $idBanco !== null ? (string)$idBanco : 'NULL';
        $esActiva      = !empty($data['es_activa']) ? 'true' : 'false';
        $estado        = $this->escape($data['estado'] ?? 'borrador');

        $this->execute(
            "INSERT INTO plantillas_pdf
                (id_empresa, tipo_documento, nombre, descripcion, configuracion, id_banco, es_activa, estado, created_by, updated_by, created_at, updated_at)
             VALUES
                ({$idEmpresa}, '{$tipo}', '{$nombre}', '{$descripcion}', '{$config}', {$idBancoSql}, {$esActiva}, '{$estado}', {$createdBy}, {$createdBy}, NOW(), NOW())"
        );
        return (int)$this->lastInsertId('plantillas_pdf_id_seq');
    }

    public function actualizar(int $id, array $data): bool
    {
        $nombre      = $this->escape($data['nombre'] ?? '');
        $descripcion = $this->escape($data['descripcion'] ?? '');
        $tipo        = $this->escape($data['tipo_documento'] ?? 'factura_venta');
        $updatedBy   = (int)($data['updated_by'] ?? 0);
        $idBancoSql  = (isset($data['id_banco']) && (int)$data['id_banco'] > 0) ? (string)(int)$data['id_banco'] : 'NULL';

        return $this->execute(
            "UPDATE plantillas_pdf SET
                nombre = '{$nombre}', descripcion = '{$descripcion}', tipo_documento = '{$tipo}',
                id_banco = {$idBancoSql}, updated_by = {$updatedBy}, updated_at = NOW()
             WHERE id = {$id} AND eliminado = false"
        );
    }

    public function guardarDiseno(int $id, string $configuracionJson, int $idUsuario): bool
    {
        $config = $this->escape($configuracionJson);
        return $this->execute(
            "UPDATE plantillas_pdf SET configuracion = '{$config}', updated_by = {$idUsuario}, updated_at = NOW()
             WHERE id = {$id} AND eliminado = false"
        );
    }

    /**
     * Activa una plantilla y desactiva las demás del MISMO alcance: mismo
     * empresa+tipo+banco (o mismo empresa+tipo genérica si $idBanco es NULL).
     * Así activar una plantilla de un banco no apaga las de otros bancos.
     */
    public function activar(int $id, int $idEmpresa, string $tipoDocumento, ?int $idBanco = null): bool
    {
        $tipo = $this->escape($tipoDocumento);
        $scopeBanco = $idBanco !== null ? "id_banco = {$idBanco}" : "id_banco IS NULL";
        $this->execute(
            "UPDATE plantillas_pdf SET es_activa = false
             WHERE id_empresa = {$idEmpresa} AND tipo_documento = '{$tipo}' AND {$scopeBanco} AND eliminado = false"
        );
        return $this->execute(
            "UPDATE plantillas_pdf SET es_activa = true, estado = 'activo', updated_at = NOW()
             WHERE id = {$id} AND id_empresa = {$idEmpresa} AND eliminado = false"
        );
    }

    public function desactivar(int $id, int $idEmpresa): bool
    {
        return $this->execute(
            "UPDATE plantillas_pdf SET es_activa = false, estado = 'borrador', updated_at = NOW()
             WHERE id = {$id} AND id_empresa = {$idEmpresa} AND eliminado = false"
        );
    }

    public function eliminar(int $id, int $idUsuario): bool
    {
        return $this->execute(
            "UPDATE plantillas_pdf SET eliminado = true, deleted_at = NOW(), deleted_by = {$idUsuario}
             WHERE id = {$id} AND eliminado = false"
        );
    }
}
