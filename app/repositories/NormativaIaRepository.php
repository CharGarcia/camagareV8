<?php
/**
 * Biblioteca GLOBAL de normativa del Asistente IA de Estados Financieros (sin id_empresa:
 * es un catálogo único para todo el sistema, §4 de CLAUDE.md). SQL:
 * database/2026-12-19_asistente_ajustes_eeff_fase3.sql.
 */

declare(strict_types=1);

namespace App\repositories;

use PDO;

class NormativaIaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('ia_normativa_documentos');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste('ia_normativa_documentos') && $this->tablaExiste('ia_normativa_fragmentos');
    }

    /** Documentos (no eliminados), los vigentes primero. */
    public function listar(): array
    {
        return $this->db->query(
            "SELECT d.id, d.titulo, d.fuente, d.marco, d.version, d.vigente_desde, d.vigente_hasta, d.archivo,
                    d.paginas, d.fragmentos, d.estado, d.error_mensaje, d.observaciones, d.created_at, d.updated_at,
                    u.nombre AS creado_por
               FROM ia_normativa_documentos d
               LEFT JOIN usuarios u ON u.id = d.created_by
              WHERE d.eliminado = false
              ORDER BY (d.estado = 'listo') DESC, d.marco, d.fuente, d.titulo, d.id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDocumento(int $id, bool $bloquear = false): ?array
    {
        $st = $this->db->prepare('SELECT * FROM ia_normativa_documentos WHERE id = :id AND eliminado = false'
            . ($bloquear ? ' FOR UPDATE' : ''));
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function crearDocumento(array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ia_normativa_documentos
                (titulo, fuente, marco, version, vigente_desde, vigente_hasta, observaciones, estado, created_by, created_at)
             VALUES (:titulo, :fuente, :marco, :version, :desde, :hasta, :obs, 'listo', :u, NOW())
             RETURNING id"
        );
        $st->execute([
            ':titulo' => $this->caparTexto('titulo', $d['titulo']), ':fuente' => $this->caparTexto('fuente', $d['fuente']),
            ':marco' => $d['marco'], ':version' => $d['version'], ':desde' => $d['vigente_desde'], ':hasta' => $d['vigente_hasta'],
            ':obs' => $d['observaciones'], ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    public function completarDocumento(int $id, ?string $archivo, ?int $paginas, int $fragmentos, int $idUsuario): void
    {
        $st = $this->db->prepare(
            'UPDATE ia_normativa_documentos SET archivo = :a, paginas = :p, fragmentos = :f, updated_at = NOW(), updated_by = :u
              WHERE id = :id'
        );
        $st->execute([':a' => $archivo, ':p' => $paginas, ':f' => $fragmentos, ':u' => $idUsuario, ':id' => $id]);
    }

    public function insertarFragmento(int $idDocumento, int $indice, ?int $pagina, ?string $referencia, string $contenido): void
    {
        $st = $this->db->prepare(
            'INSERT INTO ia_normativa_fragmentos (id_documento, indice, pagina, referencia, contenido)
             VALUES (:d, :i, :p, :r, :c)'
        );
        $st->execute([':d' => $idDocumento, ':i' => $indice, ':p' => $pagina,
            ':r' => $referencia !== null ? mb_substr($referencia, 0, 200) : null, ':c' => $contenido]);
    }

    /** Cambia el estado (listo ↔ baja). Un documento de baja deja de citarse. */
    public function cambiarEstado(int $id, string $estado, int $idUsuario): void
    {
        $st = $this->db->prepare('UPDATE ia_normativa_documentos SET estado = :e, updated_at = NOW(), updated_by = :u
                                   WHERE id = :id AND eliminado = false');
        $st->execute([':e' => $estado, ':u' => $idUsuario, ':id' => $id]);
    }

    /** Eliminación lógica del documento y de sus fragmentos. */
    public function eliminar(int $id, int $idUsuario): void
    {
        $st = $this->db->prepare('UPDATE ia_normativa_documentos SET eliminado = true, deleted_at = NOW(), deleted_by = :u
                                   WHERE id = :id AND eliminado = false');
        $st->execute([':u' => $idUsuario, ':id' => $id]);
        $this->db->prepare('UPDATE ia_normativa_fragmentos SET eliminado = true WHERE id_documento = :id')->execute([':id' => $id]);
    }

    /** Primeros fragmentos de un documento (vista previa en /config). */
    public function fragmentos(int $idDocumento, int $limite = 8): array
    {
        $st = $this->db->prepare(
            'SELECT indice, pagina, referencia, LEFT(contenido, 600) AS contenido
               FROM ia_normativa_fragmentos WHERE id_documento = :d AND eliminado = false
              ORDER BY indice LIMIT ' . max(1, min(50, $limite))
        );
        $st->execute([':d' => $idDocumento]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** ¿Hay al menos un documento vigente a la fecha? (sin biblioteca, ninguna propuesta puede citar). */
    public function hayVigentes(string $fecha): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM ia_normativa_documentos
              WHERE eliminado = false AND estado = 'listo' AND vigente_desde <= :f
                AND (vigente_hasta IS NULL OR vigente_hasta >= :f) LIMIT 1"
        );
        $st->execute([':f' => $fecha]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Búsqueda de texto (OR de los términos, como IA Soporte) en documentos vigentes a la fecha.
     * @param string[] $marcos Marcos admitidos (vacío = todos).
     */
    public function buscar(string $consulta, string $fecha, array $marcos, int $limite = 6): array
    {
        $params = [':q' => $consulta, ':f' => $fecha];
        $filtroMarco = '';
        if ($marcos) {
            $in = [];
            foreach (array_values($marcos) as $i => $m) {
                $in[] = ':m' . $i;
                $params[':m' . $i] = $m;
            }
            $filtroMarco = ' AND d.marco IN (' . implode(',', $in) . ')';
        }
        $st = $this->db->prepare(
            "WITH consulta AS (
                SELECT NULLIF(replace(plainto_tsquery('spanish', :q)::text, ' & ', ' | '), '')::tsquery AS q
             )
             SELECT f.id, d.id AS id_documento, d.titulo, d.fuente, d.marco, d.version, d.vigente_desde, d.vigente_hasta,
                    f.referencia, f.pagina, LEFT(f.contenido, 1400) AS contenido, ts_rank(f.contenido_tsv, consulta.q) AS relevancia
               FROM ia_normativa_fragmentos f
               JOIN ia_normativa_documentos d ON d.id = f.id_documento
              CROSS JOIN consulta
              WHERE f.eliminado = false AND d.eliminado = false AND d.estado = 'listo'
                AND d.vigente_desde <= :f AND (d.vigente_hasta IS NULL OR d.vigente_hasta >= :f)
                AND consulta.q IS NOT NULL AND f.contenido_tsv @@ consulta.q{$filtroMarco}
              ORDER BY relevancia DESC, f.id
              LIMIT " . max(1, min(12, $limite))
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fragmentos citados por una propuesta que existen y rigen a la fecha (los demás se descartan).
     * @param int[] $ids
     */
    public function fragmentosVigentes(array $ids, string $fecha): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if (!$ids) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT f.id, d.titulo, d.fuente, d.marco, d.version, d.vigente_desde, d.vigente_hasta, f.referencia, f.pagina,
                    LEFT(f.contenido, 400) AS extracto
               FROM ia_normativa_fragmentos f
               JOIN ia_normativa_documentos d ON d.id = f.id_documento
              WHERE f.id = ANY(CAST(:ids AS INTEGER[])) AND f.eliminado = false AND d.eliminado = false AND d.estado = 'listo'
                AND d.vigente_desde <= :f AND (d.vigente_hasta IS NULL OR d.vigente_hasta >= :f)
              ORDER BY f.id"
        );
        $st->execute([':ids' => '{' . implode(',', $ids) . '}', ':f' => $fecha]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
