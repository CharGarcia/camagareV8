<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Firmas electrónicas de la presentación anual (Presentación Supercias — Fase 4):
 * ef_presentacion_firma_archivos (PDF vigente de cada documento), ef_presentacion_firmantes
 * (personas que firman, con su enlace) y ef_presentacion_firmas (bitácora de cada firma).
 * SQL: database/2026-12-15_presentacion_firmas.sql.
 *
 * La conexión es la misma de PresentacionAnualRepository: el candado de la presentación y
 * estas escrituras van en una sola transacción.
 */
class PresentacionFirmasRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('ef_presentacion_firmantes');
    }

    public function tablasListas(): bool
    {
        return $this->tablaExiste('ef_presentacion_firma_archivos')
            && $this->tablaExiste('ef_presentacion_firmantes')
            && $this->tablaExiste('ef_presentacion_firmas');
    }

    // ─── Archivos ─────────────────────────────────────────────────────────

    public function getArchivos(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, documento, archivo_ruta, hash_sha256, firmas_requeridas, firmas_hechas, created_at, updated_at
               FROM ef_presentacion_firma_archivos
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p
              ORDER BY id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getArchivo(int $idPresentacion, string $documento, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM ef_presentacion_firma_archivos
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p AND documento = :d"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion, ':d' => $documento]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Columna del sello visible (database/2026-12-15_presentacion_firmas_sello.sql). */
    public function selloListo(): bool
    {
        return $this->columnaExiste('ef_presentacion_firma_archivos', 'posiciones_firma');
    }

    public function crearArchivo(int $idEmpresa, int $idPresentacion, string $documento, string $ruta, string $hash, int $requeridas, int $idUsuario, array $posiciones = []): int
    {
        $sello = $this->selloListo();
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_firma_archivos
                (id_empresa, id_presentacion, documento, archivo_ruta, hash_sha256, firmas_requeridas, created_by, updated_by" . ($sello ? ', posiciones_firma' : '') . ")
             VALUES (:e, :p, :d, :r, :h, :q, :u, :u" . ($sello ? ', CAST(:pos AS jsonb)' : '') . ") RETURNING id"
        );
        $params = [':e' => $idEmpresa, ':p' => $idPresentacion, ':d' => $documento, ':r' => $ruta, ':h' => $hash, ':q' => $requeridas, ':u' => $idUsuario];
        if ($sello) {
            $params[':pos'] = json_encode($posiciones, JSON_UNESCAPED_UNICODE);
        }
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    /** Nueva versión firmada; solo si el archivo sigue siendo el que se leyó (huella). */
    public function actualizarArchivoFirmado(int $id, int $idEmpresa, string $hashAntes, string $ruta, string $hash, ?int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_firma_archivos
                SET archivo_ruta = :r, hash_sha256 = :h, firmas_hechas = firmas_hechas + 1,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND hash_sha256 = :ha AND eliminado = false"
        );
        $st->bindValue(':r', $ruta);
        $st->bindValue(':h', $hash);
        $st->bindValue(':u', $idUsuario, $idUsuario === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':ha', $hashAntes);
        $st->execute();
        return $st->rowCount() === 1;
    }

    /** Candado de un archivo: dos firmas a la vez sobre el mismo PDF se pisarían. */
    public function lockArchivo(int $id): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('ef_firma_archivo:' || :id::text))");
        $st->execute([':id' => $id]);
    }

    // ─── Firmantes ────────────────────────────────────────────────────────

    public function getFirmantes(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id, identificacion, nombre, cargos, correo, documentos, es_representante, token, estado,
                    envios, enviado_at, intentos_fallidos, firmado_at
               FROM ef_presentacion_firmantes
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p
              ORDER BY es_representante DESC, id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFirmante(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT * FROM ef_presentacion_firmantes " . $this->getBaseWhere($idEmpresa) . " AND id = :id");
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Firmante por el token del enlace (página pública, sin sesión). La empresa debe estar
     * activa y la presentación cerrada y vigente: si no, el enlace se comporta como inválido.
     */
    public function getFirmantePorToken(string $token): ?array
    {
        $st = $this->db->prepare(
            "SELECT f.*, p.anio, p.estado AS estado_presentacion, emp.nombre AS empresa_nombre, emp.ruc AS empresa_ruc
               FROM ef_presentacion_firmantes f
               JOIN ef_presentaciones p ON p.id = f.id_presentacion AND p.id_empresa = f.id_empresa AND p.eliminado = false
               JOIN empresas emp ON emp.id = f.id_empresa AND emp.estado = '1' AND emp.eliminado = false
              WHERE f.token = :t AND f.eliminado = false AND p.estado = 'cerrada'"
        );
        $st->execute([':t' => $token]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function crearFirmante(int $idEmpresa, int $idPresentacion, array $f, string $token, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_firmantes
                (id_empresa, id_presentacion, identificacion, nombre, cargos, correo, documentos, es_representante, token, created_by, updated_by)
             VALUES (:e, :p, :i, :n, :c, :m, CAST(:d AS jsonb), :r, :t, :u, :u) RETURNING id"
        );
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':p', $idPresentacion, PDO::PARAM_INT);
        $st->bindValue(':i', $f['identificacion']);
        $st->bindValue(':n', $f['nombre']);
        $st->bindValue(':c', $f['cargos']);
        $st->bindValue(':m', $f['correo'] !== '' ? $f['correo'] : null, $f['correo'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $st->bindValue(':d', json_encode(array_values($f['documentos'])));
        $st->bindValue(':r', $f['es_representante'], PDO::PARAM_BOOL);
        $st->bindValue(':t', $token);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    public function actualizarCorreo(int $id, int $idEmpresa, ?string $correo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_firmantes SET correo = :c, updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->bindValue(':c', $correo, $correo === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    public function registrarEnvio(int $id, int $idEmpresa, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_firmantes SET envios = envios + 1, enviado_at = CURRENT_TIMESTAMP, intentos_fallidos = 0,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa]);
    }

    public function sumarIntentoFallido(int $id): void
    {
        $this->db->prepare("UPDATE ef_presentacion_firmantes SET intentos_fallidos = intentos_fallidos + 1 WHERE id = :id")
            ->execute([':id' => $id]);
    }

    public function marcarFirmado(int $id, int $idEmpresa, ?int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE ef_presentacion_firmantes SET estado = 'firmado', firmado_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :u
              WHERE id = :id AND id_empresa = :e AND eliminado = false"
        );
        $st->bindValue(':u', $idUsuario, $idUsuario === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->execute();
    }

    // ─── Firmas ───────────────────────────────────────────────────────────

    /** @return array<string, true> "id_archivo:id_firmante" ya firmados */
    public function firmasHechas(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT id_archivo, id_firmante FROM ef_presentacion_firmas
              " . $this->getBaseWhere($idEmpresa) . " AND id_presentacion = :p"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['id_archivo'] . ':' . $r['id_firmante']] = true;
        }
        return $out;
    }

    public function getFirmas(int $idPresentacion, int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT f.id, f.id_archivo, f.id_firmante, a.documento, f.metodo, f.cert_sujeto, f.cert_emisor, f.cert_serie,
                    f.cert_vence, f.ip, f.created_at
               FROM ef_presentacion_firmas f
               JOIN ef_presentacion_firma_archivos a ON a.id = f.id_archivo
              WHERE f.id_empresa = :id_empresa AND f.eliminado = false AND f.id_presentacion = :p
              ORDER BY f.id"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':p' => $idPresentacion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crearFirma(int $idEmpresa, int $idPresentacion, int $idArchivo, int $idFirmante, string $metodo, array $cert, string $ip, string $hashAntes, string $hashDespues, ?int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO ef_presentacion_firmas
                (id_empresa, id_presentacion, id_archivo, id_firmante, metodo, cert_sujeto, cert_emisor, cert_serie, cert_vence,
                 ip, hash_antes, hash_despues, created_by, updated_by)
             VALUES (:e, :p, :a, :f, :m, :cs, :ce, :cn, :cv, :ip, :ha, :hd, :u, :u) RETURNING id"
        );
        $st->bindValue(':e', $idEmpresa, PDO::PARAM_INT);
        $st->bindValue(':p', $idPresentacion, PDO::PARAM_INT);
        $st->bindValue(':a', $idArchivo, PDO::PARAM_INT);
        $st->bindValue(':f', $idFirmante, PDO::PARAM_INT);
        $st->bindValue(':m', $metodo);
        $st->bindValue(':cs', $cert['sujeto']);
        $st->bindValue(':ce', $cert['emisor']);
        $st->bindValue(':cn', $cert['serie']);
        $st->bindValue(':cv', $cert['vence']);
        $st->bindValue(':ip', $ip);
        $st->bindValue(':ha', $hashAntes);
        $st->bindValue(':hd', $hashDespues);
        $st->bindValue(':u', $idUsuario, $idUsuario === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->execute();
        return (int) $st->fetchColumn();
    }

    /** Anula todo el proceso de firmas (al reabrir la presentación): los PDF firmados ya no corresponden. */
    public function anularProceso(int $idPresentacion, int $idEmpresa, int $idUsuario): int
    {
        $n = 0;
        foreach (['ef_presentacion_firmas', 'ef_presentacion_firmantes', 'ef_presentacion_firma_archivos'] as $t) {
            $st = $this->db->prepare(
                "UPDATE {$t} SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u
                  WHERE id_presentacion = :p AND id_empresa = :e AND eliminado = false"
            );
            $st->execute([':u' => $idUsuario, ':p' => $idPresentacion, ':e' => $idEmpresa]);
            $n += $st->rowCount();
        }
        return $n;
    }
}
