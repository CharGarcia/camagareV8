<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Solicitudes de anulación enviadas al portal del SRI (tabla `sri_anulaciones`,
 * database/2026-12-21_sri_anulaciones.sql). Diseño: docs/diseno/anulacion-sri-fase1.md
 *
 * Mientras no se ejecute el SQL la tabla no existe: disponible() devuelve false y el
 * botón Anular sigue anulando solo en el sistema, como antes.
 */
class SriAnulacionRepository extends BaseRepository
{
    /** Estados en los que hay una solicitud viva (índice único parcial ux_sri_anulaciones_viva). */
    public const ESTADOS_VIVOS = ['procesando', 'enviada', 'pendiente_receptor', 'anulada_sri', 'completada', 'error_verificar'];

    public function __construct()
    {
        parent::__construct('sri_anulaciones');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste($this->table);
    }

    /** Candado transaccional por comprobante (§8): se libera al COMMIT/ROLLBACK. */
    public function lockClave(int $idEmpresa, string $claveAcceso): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('anulacion_sri:' || :e || ':' || :c))");
        $st->execute([':e' => $idEmpresa, ':c' => $claveAcceso]);
    }

    /**
     * Candado de SESIÓN «una conexión al portal SRI por empresa a la vez». No espera:
     * devuelve false si otra petición lo tiene. Liberar con soltarPortal().
     */
    public function tomarPortal(int $idEmpresa): bool
    {
        $st = $this->db->prepare("SELECT pg_try_advisory_lock(hashtext('sri_portal:' || :e))");
        $st->execute([':e' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    public function soltarPortal(int $idEmpresa): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_unlock(hashtext('sri_portal:' || :e))");
        $st->execute([':e' => $idEmpresa]);
    }

    /**
     * Cupo de ingresos al SRI simultáneos en todo el servidor (cada uno abre un navegador).
     * No espera: devuelve el número de cupo tomado o null si todos están ocupados.
     */
    public function tomarCupoSesion(int $cupos): ?int
    {
        $st = $this->db->prepare("SELECT pg_try_advisory_lock(hashtext('sri_sesion_cupo:' || :n))");
        for ($n = 1; $n <= $cupos; $n++) {
            $st->execute([':n' => $n]);
            if ($st->fetchColumn()) {
                return $n;
            }
        }
        return null;
    }

    public function soltarCupoSesion(int $cupo): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_unlock(hashtext('sri_sesion_cupo:' || :n))");
        $st->execute([':n' => $cupo]);
    }

    /** Solicitud viva para el comprobante (cualquier módulo), o null. */
    public function getViva(int $idEmpresa, string $claveAcceso): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $in = "'" . implode("','", self::ESTADOS_VIVOS) . "'";
        $st = $this->db->prepare(
            "SELECT * FROM {$this->table}
              WHERE id_empresa = :e AND clave_acceso = :c AND eliminado = false AND estado IN ($in)
              ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa, ':c' => $claveAcceso]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getPorIdEmpresa(int $id, int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Historial de un documento, la más reciente primero (pestaña SRI del modal). */
    public function getHistorial(int $idEmpresa, string $modulo, int $idDocumento): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT a.id, a.estado, a.mensaje_sri, a.mensaje_sistema, a.correo_receptor, a.identificacion_receptor,
                    a.created_at, a.enviado_at, a.confirmado_at, u.nombre AS usuario_nombre
               FROM {$this->table} a
               LEFT JOIN usuarios u ON u.id = a.created_by
              WHERE a.id_empresa = :e AND a.modulo = :m AND a.id_documento = :d AND a.eliminado = false
              ORDER BY a.id DESC"
        );
        $st->execute([':e' => $idEmpresa, ':m' => $modulo, ':d' => $idDocumento]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crear(array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO {$this->table}
                (id_empresa, modulo, id_documento, tipo_comprobante, clave_acceso, fecha_autorizacion,
                 identificacion_receptor, correo_receptor, estado, intentos, created_at, created_by, eliminado)
             VALUES (:e, :m, :d, :t, :c, :f, :i, :co, 'procesando', 1, NOW(), :u, false)
             RETURNING id"
        );
        $st->execute([
            ':e'  => $d['id_empresa'],
            ':m'  => $d['modulo'],
            ':d'  => $d['id_documento'],
            ':t'  => $d['tipo_comprobante'],
            ':c'  => $d['clave_acceso'],
            ':f'  => $d['fecha_autorizacion'],
            ':i'  => $d['identificacion_receptor'],
            ':co' => $this->caparTexto('correo_receptor', $d['correo_receptor']),
            ':u'  => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /**
     * Cambia el estado (y lo que venga en $extra: mensaje_sri, mensaje_sistema, enviado_at,
     * confirmado_at). Solo columnas de una lista fija: nada del llamador llega al SQL.
     */
    public function actualizarEstado(int $id, int $idEmpresa, string $estado, array $extra, ?int $idUsuario): void
    {
        $permitidas = ['mensaje_sri', 'mensaje_sistema', 'enviado_at', 'confirmado_at'];
        $sets = ['estado = :estado', 'updated_at = NOW()', 'updated_by = :u'];
        $params = [':estado' => $estado, ':u' => $idUsuario, ':id' => $id, ':e' => $idEmpresa];
        foreach ($permitidas as $col) {
            if (array_key_exists($col, $extra)) {
                if ($extra[$col] === 'NOW()') {
                    $sets[] = "$col = NOW()";
                } else {
                    $sets[] = "$col = :$col";
                    $params[":$col"] = $extra[$col];
                }
            }
        }
        $st = $this->db->prepare("UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE id = :id AND id_empresa = :e");
        $st->execute($params);
    }

    /** Marca la solicitud como revisada ahora (el cron no la vuelve a mirar en 15 min). */
    public function tocar(int $id): void
    {
        $st = $this->db->prepare("UPDATE {$this->table} SET updated_at = NOW() WHERE id = :id");
        $st->execute([':id' => $id]);
    }

    /**
     * Solicitudes que el cron debe revisar (cada 15 min como máximo): error_verificar, anulada_sri (falta el sistema) y
     * procesando abandonadas (la petición web murió a mitad: más de 10 min sin cambios).
     */
    public function getParaSeguimiento(int $limite = 50): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT * FROM {$this->table}
              WHERE eliminado = false
                AND (   (estado IN ('error_verificar', 'anulada_sri', 'enviada')
                         AND COALESCE(updated_at, created_at) < NOW() - INTERVAL '15 minutes')
                     OR (estado = 'procesando' AND COALESCE(updated_at, created_at) < NOW() - INTERVAL '10 minutes')
                     OR (estado = 'pendiente_receptor' AND COALESCE(updated_at, created_at) < NOW() - INTERVAL '60 minutes'))
                AND created_at > NOW() - INTERVAL '15 days'
              ORDER BY id
              LIMIT :lim"
        );
        $st->bindValue(':lim', $limite, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
