<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Datos societarios de la empresa (Presentación Supercias): la ficha de la compañía
 * (empresa_datos_societarios, una fila por empresa), sus socios o accionistas
 * (empresa_socios) y sus administradores (empresa_administradores).
 * SQL: database/2026-12-15_datos_societarios.sql.
 *
 * Son datos de toda la empresa (no se filtran por registros propios): los usa la nómina
 * de socios, el acta de la junta y las firmas de los documentos de la Superintendencia.
 */
class DatosSocietariosRepository extends BaseRepository
{
    /** Columnas editables de la ficha de la compañía. */
    public const CAMPOS_FICHA = [
        'tipo_compania', 'expediente_supercias', 'capital_suscrito', 'capital_pagado', 'valor_nominal',
        'fecha_constitucion', 'fecha_inscripcion_rm', 'plazo_duracion_anios', 'objeto_social',
        'marco_contable', 'requiere_comisario', 'correo_representante', 'correo_contador', 'observaciones',
    ];

    public const CAMPOS_SOCIO = [
        'tipo_identificacion', 'identificacion', 'nombre', 'tipo_persona', 'nacionalidad', 'correo',
        'telefono', 'capital', 'numero_acciones', 'fecha_ingreso', 'estado',
    ];

    public const CAMPOS_ADMINISTRADOR = [
        'cargo', 'cargo_detalle', 'tipo_identificacion', 'identificacion', 'nombre', 'nacionalidad',
        'correo', 'es_representante_legal', 'fecha_nombramiento', 'periodo_anios', 'fecha_inscripcion_rm', 'estado',
    ];

    public function __construct()
    {
        parent::__construct('empresa_datos_societarios');
    }

    /** ¿Ya se aplicó el SQL? El módulo no debe romperse si el código llega antes. */
    public function tablasListas(): bool
    {
        return $this->tablaExiste('empresa_datos_societarios')
            && $this->tablaExiste('empresa_socios')
            && $this->tablaExiste('empresa_administradores');
    }

    // ─── Ficha de la compañía ─────────────────────────────────────────────

    public function getFicha(int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM empresa_datos_societarios
              " . $this->getBaseWhere($idEmpresa) . "
              ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Bloquea la ficha de la empresa para el «leer → decidir insertar o actualizar». */
    public function lockFicha(int $idEmpresa): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('datos_societarios:' || :e::text))");
        $st->execute([':e' => $idEmpresa]);
    }

    public function crearFicha(int $idEmpresa, array $d, int $idUsuario): int
    {
        $cols = self::CAMPOS_FICHA;
        $sql = "INSERT INTO empresa_datos_societarios (id_empresa, " . implode(', ', $cols) . ", created_by, updated_by)
                VALUES (:id_empresa, :" . implode(', :', $cols) . ", :u, :u) RETURNING id";
        $st = $this->db->prepare($sql);
        $this->bindCampos($st, $cols, $d);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    public function actualizarFicha(int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $cols = self::CAMPOS_FICHA;
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", $cols));
        $st = $this->db->prepare(
            "UPDATE empresa_datos_societarios
                SET {$set}, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $this->bindCampos($st, $cols, $d);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    // ─── Socios ───────────────────────────────────────────────────────────

    public function getSocios(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT s.* FROM empresa_socios s
              " . $this->getBaseWhere($idEmpresa, 's') . "
              ORDER BY (s.estado = 'activo') DESC, s.capital DESC, s.nombre, s.id"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSocio(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT s.* FROM empresa_socios s " . $this->getBaseWhere($idEmpresa, 's') . " AND s.id = :id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** ¿Otro socio vigente de la empresa ya tiene esa identificación? */
    public function existeIdentificacionSocio(int $idEmpresa, string $identificacion, ?int $excluirId = null): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM empresa_socios s " . $this->getBaseWhere($idEmpresa, 's') . "
                AND s.identificacion = :ident AND s.id <> :excluir LIMIT 1"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':ident' => $identificacion, ':excluir' => $excluirId ?? 0]);
        return (bool) $st->fetchColumn();
    }

    public function crearSocio(int $idEmpresa, array $d, int $idUsuario): int
    {
        return $this->insertar('empresa_socios', self::CAMPOS_SOCIO, $idEmpresa, $d, $idUsuario);
    }

    public function actualizarSocio(int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $this->actualizar('empresa_socios', self::CAMPOS_SOCIO, $id, $idEmpresa, $d, $idUsuario);
    }

    public function eliminarSocio(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->eliminarLogico('empresa_socios', $id, $idEmpresa, $idUsuario);
    }

    // ─── Administradores ──────────────────────────────────────────────────

    public function getAdministradores(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT a.* FROM empresa_administradores a
              " . $this->getBaseWhere($idEmpresa, 'a') . "
              ORDER BY (a.estado = 'activo') DESC, a.es_representante_legal DESC,
                       CASE a.cargo WHEN 'GERENTE_GENERAL' THEN 1 WHEN 'PRESIDENTE' THEN 2
                                    WHEN 'COMISARIO' THEN 3 WHEN 'SECRETARIO' THEN 4 ELSE 5 END,
                       a.nombre, a.id"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAdministrador(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT a.* FROM empresa_administradores a " . $this->getBaseWhere($idEmpresa, 'a') . " AND a.id = :id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function crearAdministrador(int $idEmpresa, array $d, int $idUsuario): int
    {
        return $this->insertar('empresa_administradores', self::CAMPOS_ADMINISTRADOR, $idEmpresa, $d, $idUsuario);
    }

    public function actualizarAdministrador(int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $this->actualizar('empresa_administradores', self::CAMPOS_ADMINISTRADOR, $id, $idEmpresa, $d, $idUsuario);
    }

    public function eliminarAdministrador(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->eliminarLogico('empresa_administradores', $id, $idEmpresa, $idUsuario);
    }

    /**
     * Deja a un solo administrador activo marcado como representante legal: quita la marca
     * a los demás de la empresa (dentro de la transacción del llamador).
     */
    public function quitarRepresentanteLegalExcepto(int $idEmpresa, int $idConservar, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE empresa_administradores
                SET es_representante_legal = false, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id_empresa = :id_empresa AND eliminado = false
                AND es_representante_legal = true AND id <> :id"
        );
        $st->execute([':u' => $idUsuario, ':id_empresa' => $idEmpresa, ':id' => $idConservar]);
    }

    // ─── Comunes ──────────────────────────────────────────────────────────

    /** Tablas de detalle que maneja este repositorio (lista blanca para el SQL armado). */
    private const TABLAS_DETALLE = ['empresa_socios', 'empresa_administradores'];

    private function insertar(string $tabla, array $cols, int $idEmpresa, array $d, int $idUsuario): int
    {
        $this->validarTabla($tabla);
        $st = $this->db->prepare(
            "INSERT INTO {$tabla} (id_empresa, " . implode(', ', $cols) . ", created_by, updated_by)
             VALUES (:id_empresa, :" . implode(', :', $cols) . ", :u, :u) RETURNING id"
        );
        $this->bindCampos($st, $cols, $d);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    private function actualizar(string $tabla, array $cols, int $id, int $idEmpresa, array $d, int $idUsuario): void
    {
        $this->validarTabla($tabla);
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", $cols));
        $st = $this->db->prepare(
            "UPDATE {$tabla} SET {$set}, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $this->bindCampos($st, $cols, $d);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    private function eliminarLogico(string $tabla, int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->validarTabla($tabla);
        $st = $this->db->prepare(
            "UPDATE {$tabla} SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    private function validarTabla(string $tabla): void
    {
        if (!in_array($tabla, self::TABLAS_DETALLE, true)) {
            throw new \InvalidArgumentException('Tabla no permitida.');
        }
    }

    /** Booleanos con PARAM_BOOL (en pgsql, false como texto llega '' y falla), null como NULL. */
    private function bindCampos(\PDOStatement $st, array $cols, array $d): void
    {
        foreach ($cols as $c) {
            $v = $d[$c] ?? null;
            if (is_bool($v)) {
                $st->bindValue(':' . $c, $v, PDO::PARAM_BOOL);
            } elseif ($v === null) {
                $st->bindValue(':' . $c, null, PDO::PARAM_NULL);
            } elseif (is_int($v)) {
                $st->bindValue(':' . $c, $v, PDO::PARAM_INT);
            } else {
                $st->bindValue(':' . $c, (string) $v, PDO::PARAM_STR);
            }
        }
    }
}
