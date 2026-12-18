<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;

/**
 * Estados Financieros → «Patente municipal y 1,5 por mil»: tabla de tramos de la patente de
 * cada empresa (patente_municipal_tramos) y datos de la empresa para el cálculo. Sin lógica
 * de negocio (ver PatenteMunicipalService).
 */
class PatenteMunicipalRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('patente_municipal_tramos');
    }

    /** @return list<array{desde:float,hasta:?float,fraccion_basica:float,porcentaje_excedente:float}> */
    public function getTramos(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT desde, hasta, fraccion_basica, porcentaje_excedente
               FROM patente_municipal_tramos
              WHERE id_empresa = :e AND eliminado = false
              ORDER BY orden, desde"
        );
        $st->execute(['e' => $idEmpresa]);
        return array_map(static fn (array $r): array => [
            'desde'                => (float) $r['desde'],
            'hasta'                => $r['hasta'] !== null ? (float) $r['hasta'] : null,
            'fraccion_basica'      => (float) $r['fraccion_basica'],
            'porcentaje_excedente' => (float) $r['porcentaje_excedente'],
        ], $st->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Marca como eliminados los tramos vigentes de la empresa. */
    public function eliminarTramos(int $idEmpresa, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE patente_municipal_tramos
                SET eliminado = true, deleted_at = NOW(), deleted_by = :u, updated_at = NOW(), updated_by = :u
              WHERE id_empresa = :e AND eliminado = false"
        );
        $st->execute(['e' => $idEmpresa, 'u' => $idUsuario]);
    }

    public function insertarTramo(int $idEmpresa, int $orden, array $t, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "INSERT INTO patente_municipal_tramos
                    (id_empresa, orden, desde, hasta, fraccion_basica, porcentaje_excedente, created_by, updated_by, updated_at)
             VALUES (:e, :o, :desde, :hasta, :fb, :pct, :u, :u, NOW())"
        );
        $st->execute([
            'e' => $idEmpresa, 'o' => $orden, 'desde' => $t['desde'], 'hasta' => $t['hasta'],
            'fb' => $t['fraccion_basica'], 'pct' => $t['porcentaje_excedente'], 'u' => $idUsuario,
        ]);
    }

    // ── Tabla de referencia del cantón (catálogo global patente_tablas_canton) ──

    /** Referencia vigente del cantón (cod_ciudad), o null. tramos ya decodificado. */
    public function getReferenciaCanton(string $codCiudad): ?array
    {
        if ($codCiudad === '') {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT p.id, p.cod_ciudad, p.tramos, p.tarifa_no_obligados, p.fuente, p.origen, p.id_empresa_origen,
                    p.updated_at, c.nombre AS canton
               FROM patente_tablas_canton p
               LEFT JOIN ciudad c ON c.codigo = p.cod_ciudad
              WHERE p.cod_ciudad = :c AND p.eliminado = false
              LIMIT 1"
        );
        $st->execute(['c' => $codCiudad]);
        $r = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$r) {
            return null;
        }
        $r['tramos'] = json_decode((string) $r['tramos'], true) ?: [];
        $r['tarifa_no_obligados'] = $r['tarifa_no_obligados'] !== null ? (float) $r['tarifa_no_obligados'] : null;
        return $r;
    }

    /** Bloquea la referencia del cantón hasta el fin de la transacción (dos empresas compartiendo a la vez). */
    public function lockReferenciaCanton(string $codCiudad): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('patente_canton:' || :c))");
        $st->execute(['c' => $codCiudad]);
    }

    public function eliminarReferenciaCanton(int $id, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE patente_tablas_canton
                SET eliminado = true, deleted_at = NOW(), deleted_by = :u, updated_at = NOW(), updated_by = :u
              WHERE id = :id AND eliminado = false"
        );
        $st->execute(['id' => $id, 'u' => $idUsuario]);
    }

    public function insertarReferenciaCanton(string $codCiudad, array $tramos, ?float $tarifaNoObligados, ?string $fuente, int $idEmpresa, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO patente_tablas_canton
                    (cod_ciudad, tramos, tarifa_no_obligados, fuente, origen, id_empresa_origen, created_by, updated_by, updated_at)
             VALUES (:c, CAST(:t AS JSONB), :tno, :f, 'empresa', :e, :u, :u, NOW())
             RETURNING id"
        );
        $st->execute([
            'c' => $codCiudad, 't' => json_encode(array_values($tramos)), 'tno' => $tarifaNoObligados,
            'f' => $fuente, 'e' => $idEmpresa, 'u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Cantón (ciudad de la empresa), RUC y el campo «obligado a llevar contabilidad» tal como está. */
    public function getDatosEmpresa(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT e.ruc, e.obligado_contabilidad, e.cod_ciudad, c.nombre AS canton
               FROM empresas e
               LEFT JOIN ciudad c ON c.codigo = e.cod_ciudad
              WHERE e.id = :e"
        );
        $st->execute(['e' => $idEmpresa]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: [];
    }
}
