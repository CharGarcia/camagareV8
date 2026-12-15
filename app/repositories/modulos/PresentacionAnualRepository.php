<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Presentación anual de estados financieros (Presentación Supercias — Fase 2):
 * ef_presentaciones (una por empresa y año, con la copia fija de las cifras en JSON) y
 * ef_presentacion_notas (notas explicativas editables).
 * SQL: database/2026-12-15_presentacion_anual_eeff.sql.
 *
 * Son documentos de toda la empresa: no se filtran por registros propios.
 */
class PresentacionAnualRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('ef_presentaciones');
    }

    /** ¿Ya se aplicó el SQL? El módulo no debe romperse si el código llega antes. */
    public function tablasListas(): bool
    {
        return $this->tablaExiste('ef_presentaciones') && $this->tablaExiste('ef_presentacion_notas');
    }

    /** Columna primer_ejercicio (database/2026-12-15_presentacion_primer_ejercicio.sql). */
    public function primerEjercicioListo(): bool
    {
        return $this->columnaExiste('ef_presentaciones', 'primer_ejercicio');
    }

    // ─── Presentaciones ───────────────────────────────────────────────────

    /** Lista sin las cifras (pueden pesar), del año más reciente al más antiguo. */
    public function listar(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, anio, nivel, estado, " . ($this->primerEjercicioListo() ? 'primer_ejercicio' : 'false AS primer_ejercicio') . ", cifras_at, cerrada_at, created_at, updated_at
               FROM ef_presentaciones
              " . $this->getBaseWhere($idEmpresa) . "
              ORDER BY anio DESC, id DESC"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM ef_presentaciones
              " . $this->getBaseWhere($idEmpresa) . " AND id = :id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function existeAnio(int $idEmpresa, int $anio): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM ef_presentaciones
              " . $this->getBaseWhere($idEmpresa) . " AND anio = :anio LIMIT 1"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':anio' => $anio]);
        return (bool) $st->fetchColumn();
    }

    /** Candado del «¿ya existe el año? → crear» (dos usuarios creando el mismo año a la vez). */
    public function lockAnio(int $idEmpresa, int $anio): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('ef_presentacion_anio:' || :e::text || ':' || :a::text))");
        $st->execute([':e' => $idEmpresa, ':a' => $anio]);
    }

    /** Candado de una presentación: cambios de estado, cifras y orden de las notas. */
    public function lockPresentacion(int $id): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('ef_presentacion:' || :id::text))");
        $st->execute([':id' => $id]);
    }

    public function crear(int $idEmpresa, int $anio, int $nivel, string $cifrasJson, int $idUsuario, bool $primerEjercicio = false): int
    {
        $col = $this->primerEjercicioListo();
        $st = $this->db->prepare(
            "INSERT INTO ef_presentaciones (id_empresa, anio, nivel, estado, cifras, cifras_at, cifras_by, created_by, updated_by" . ($col ? ', primer_ejercicio' : '') . ")
             VALUES (:id_empresa, :anio, :nivel, 'borrador', CAST(:cifras AS jsonb), CURRENT_TIMESTAMP, :u, :u, :u" . ($col ? ', :primer' : '') . ")
             RETURNING id"
        );
        $params = [
            ':id_empresa' => $idEmpresa, ':anio' => $anio, ':nivel' => $nivel,
            ':cifras' => $cifrasJson, ':u' => $idUsuario,
        ];
        if ($col) {
            $params[':primer'] = $primerEjercicio ? 'true' : 'false';
        }
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    public function actualizarCifras(int $id, int $idEmpresa, string $cifrasJson, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentaciones
                SET cifras = CAST(:cifras AS jsonb), cifras_at = CURRENT_TIMESTAMP, cifras_by = :u,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':cifras' => $cifrasJson, ':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    public function actualizarDatos(int $id, int $idEmpresa, int $nivel, ?string $observaciones, int $idUsuario, ?bool $primerEjercicio = null): void
    {
        $primer = $primerEjercicio !== null && $this->primerEjercicioListo();
        $st = $this->db->prepare(
            "UPDATE ef_presentaciones
                SET nivel = :nivel, observaciones = :obs, " . ($primer ? 'primer_ejercicio = CAST(:primer AS boolean), ' : '') . "updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->bindValue(':nivel', $nivel, PDO::PARAM_INT);
        $st->bindValue(':obs', $observaciones, $observaciones === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        if ($primer) {
            $st->bindValue(':primer', $primerEjercicio ? 'true' : 'false');
        }
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    public function cambiarEstado(int $id, int $idEmpresa, string $estado, int $idUsuario): void
    {
        $cerrada = $estado === 'cerrada';
        $st = $this->db->prepare(
            "UPDATE ef_presentaciones
                SET estado = :estado,
                    cerrada_at = " . ($cerrada ? 'CURRENT_TIMESTAMP' : 'NULL') . ",
                    cerrada_by = " . ($cerrada ? ':u' : 'NULL') . ",
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':estado' => $estado, ':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    /** Eliminación lógica de la presentación y de sus notas. */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $params = [':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa];
        if ($this->documentosListos()) {
            $this->db->prepare(
                "UPDATE ef_presentacion_documentos SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                  WHERE id_presentacion = :id AND id_empresa = :id_empresa AND eliminado = false"
            )->execute($params);
        }
        $this->db->prepare(
            "UPDATE ef_presentacion_notas SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
              WHERE id_presentacion = :id AND id_empresa = :id_empresa AND eliminado = false"
        )->execute($params);
        $this->db->prepare(
            "UPDATE ef_presentaciones SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        )->execute($params);
    }

    // ─── Notas ────────────────────────────────────────────────────────────

    public function getNotas(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, orden, titulo, contenido, anexo, cuenta_codigo, created_at, updated_at
               FROM ef_presentacion_notas
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p
              ORDER BY orden, id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getNota(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM ef_presentacion_notas
              " . $this->getBaseWhere($idEmpresa) . " AND id = :id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function maxOrden(int $idPresentacion, int $idEmpresa): int
    {
        $st = $this->db->prepare(
            "SELECT COALESCE(MAX(orden), 0) FROM ef_presentacion_notas
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return (int) $st->fetchColumn();
    }

    /** @param array{titulo:string, contenido:?string, anexo:?string, cuenta_codigo:?string} $d */
    public function crearNota(int $idEmpresa, int $idPresentacion, int $orden, array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_notas (id_empresa, id_presentacion, orden, titulo, contenido, anexo, cuenta_codigo, created_by, updated_by)
             VALUES (:id_empresa, :p, :orden, :titulo, :contenido, :anexo, :cuenta, :u, :u)
             RETURNING id"
        );
        $this->bindNota($st, $d);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':p', $idPresentacion, PDO::PARAM_INT);
        $st->bindValue(':orden', $orden, PDO::PARAM_INT);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    public function actualizarNota(int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_notas
                SET titulo = :titulo, contenido = :contenido, anexo = :anexo, cuenta_codigo = :cuenta,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $this->bindNota($st, $d);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    public function setOrdenNota(int $id, int $idEmpresa, int $orden, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_notas SET orden = :orden, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':orden' => $orden, ':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    public function eliminarNota(int $id, int $idEmpresa, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_notas SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    // ─── Documentos (Fase 3) ──────────────────────────────────────────────

    /** ¿Ya se aplicó database/2026-12-15_presentacion_documentos.sql? */
    public function documentosListos(): bool
    {
        return $this->tablaExiste('ef_presentacion_documentos');
    }

    public function getDocumentos(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, tipo, datos, contenido, generado_at, created_at, updated_at
               FROM ef_presentacion_documentos
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p
              ORDER BY id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDocumento(int $idPresentacion, string $tipo, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM ef_presentacion_documentos
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p AND tipo = :tipo"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion, ':tipo' => $tipo]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function crearDocumento(int $idEmpresa, int $idPresentacion, string $tipo, string $datosJson, ?string $contenido, bool $generado, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_documentos (id_empresa, id_presentacion, tipo, datos, contenido, generado_at, created_by, updated_by)
             VALUES (:id_empresa, :p, :tipo, CAST(:datos AS jsonb), :contenido, " . ($generado ? 'CURRENT_TIMESTAMP' : 'NULL') . ", :u, :u)
             RETURNING id"
        );
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':p', $idPresentacion, PDO::PARAM_INT);
        $st->bindValue(':tipo', $tipo, PDO::PARAM_STR);
        $st->bindValue(':datos', $datosJson, PDO::PARAM_STR);
        $st->bindValue(':contenido', $contenido, $contenido === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    public function actualizarDocumento(int $id, int $idEmpresa, string $datosJson, ?string $contenido, bool $generado, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_documentos
                SET datos = CAST(:datos AS jsonb), contenido = :contenido,
                    " . ($generado ? 'generado_at = CURRENT_TIMESTAMP,' : '') . "
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->bindValue(':datos', $datosJson, PDO::PARAM_STR);
        $st->bindValue(':contenido', $contenido, $contenido === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    private function bindNota(\PDOStatement $st, array $d): void
    {
        $st->bindValue(':titulo', (string) $d['titulo'], PDO::PARAM_STR);
        foreach ([':contenido' => 'contenido', ':anexo' => 'anexo', ':cuenta' => 'cuenta_codigo'] as $p => $c) {
            $v = $d[$c] ?? null;
            $st->bindValue($p, $v, $v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        }
    }
}
