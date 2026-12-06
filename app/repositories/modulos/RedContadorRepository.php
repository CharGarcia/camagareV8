<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Red Contable — miembros y postulantes (tabla GLOBAL red_contadores, sin id_empresa:
 * una persona por cédula para todo el sistema). Filtra siempre eliminado = false.
 *
 * También resuelve las cuentas de usuario que la Red enlaza o crea (usuarios.solo_red),
 * para que ningún Service escriba SQL propio (CLAUDE.md §3).
 */
class RedContadorRepository extends BaseRepository
{
    /** Ordenamiento del listado del supervisor (data-sort => expresión SQL). */
    public const MAPA_ORDEN = [
        'fecha'       => 'rc.created_at',
        'nombres'     => 'rc.nombres',
        'cedula'      => 'rc.cedula',
        'correo'      => 'rc.correo',
        'ciudad'      => 'rc.ciudad',
        'anios'       => 'rc.anios_experiencia',
        'origen'      => 'rc.origen',
        'estado'      => 'rc.estado',
        'nivel'       => 'rc.nivel',
        'solicitado'  => 'rc.nivel_solicitado',
        'verificado'  => 'rc.correo_verificado_at',
        'aprobadas'   => 'aprobadas',   // alias del SELECT (SQL_APROBADAS)
    ];

    /**
     * Transacciones aprobadas de los trabajos que hizo el miembro (paso 7: base del pago).
     * Usa ux_red_tareas_items_registro (id_tarea primero) e idx_red_tareas_contador.
     */
    private const SQL_APROBADAS = "(SELECT COUNT(*) FROM red_tareas_items i
                                     JOIN red_tareas t ON t.id = i.id_tarea AND t.eliminado = false
                                    WHERE t.id_contador = rc.id AND i.eliminado = false
                                      AND i.estado_revision = 'aprobado')";

    public function __construct()
    {
        parent::__construct('red_contadores');
    }

    /** Candado por cédula: una sola postulación a la vez por persona (dentro de la transacción). */
    public function lockCedula(string $cedula): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('red_contadores:' || :c))");
        $st->execute([':c' => $cedula]);
    }

    /** Candado de un miembro concreto (aprobar, rechazar, suspender…). */
    public function lockMiembro(int $id): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('red_contadores:id:' || :i))");
        $st->execute([':i' => (string) $id]);
    }

    public function getPorId(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT rc.*, u.nombre AS resuelto_por_nombre, us.mail AS usuario_mail, us.solo_red AS usuario_solo_red,
                    " . self::SQL_APROBADAS . " AS aprobadas
               FROM red_contadores rc
               LEFT JOIN usuarios u  ON u.id = rc.resuelto_por
               LEFT JOIN usuarios us ON us.id = rc.id_usuario
              WHERE rc.id = :id AND rc.eliminado = false"
        );
        $st->execute([':id' => $id]);
        return $this->normalizar($st->fetch(PDO::FETCH_ASSOC) ?: null);
    }

    public function getPorCedula(string $cedula): ?array
    {
        $st = $this->db->prepare("SELECT * FROM red_contadores WHERE cedula = :c AND eliminado = false LIMIT 1");
        $st->execute([':c' => $cedula]);
        return $this->normalizar($st->fetch(PDO::FETCH_ASSOC) ?: null);
    }

    public function getPorUsuario(int $idUsuario): ?array
    {
        $st = $this->db->prepare("SELECT * FROM red_contadores WHERE id_usuario = :u AND eliminado = false LIMIT 1");
        $st->execute([':u' => $idUsuario]);
        return $this->normalizar($st->fetch(PDO::FETCH_ASSOC) ?: null);
    }

    /** Postulante web cuyo enlace de verificación coincide y sigue vigente. */
    public function getPorTokenCorreo(string $hash): ?array
    {
        $st = $this->db->prepare(
            "SELECT * FROM red_contadores
              WHERE correo_token_hash = :h AND correo_token_expira >= now() AND eliminado = false
              LIMIT 1"
        );
        $st->execute([':h' => $hash]);
        return $this->normalizar($st->fetch(PDO::FETCH_ASSOC) ?: null);
    }

    /** Postulaciones web enviadas desde una IP en los últimos $minutos. */
    public function contarPostulacionesPorIp(string $ip, int $minutos): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM red_contadores
              WHERE origen = 'web' AND acuerdo_ip = :ip
                AND COALESCE(updated_at, created_at) >= now() - (:m || ' minutes')::interval"
        );
        $st->execute([':ip' => $ip, ':m' => (string) $minutos]);
        return (int) $st->fetchColumn();
    }

    /**
     * Inserta una postulación.
     * @param array<string,mixed> $d columnas de red_contadores
     */
    public function insertar(array $d, ?int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_contadores
                (id_usuario, cedula, ruc, razon_social, direccion, cod_provincia, cod_ciudad, obligado_contabilidad, ruc_verificado_at,
                 nombres, correo, telefono, ciudad, origen, estado, nivel, nivel_solicitado,
                 titulo, registro_profesional, anios_experiencia, especialidades, experiencia, conoce_camagare,
                 acuerdo_version, acuerdo_aceptado_at, acuerdo_ip,
                 correo_token_hash, correo_token_expira, correo_verificado_at, created_by)
             VALUES
                (:id_usuario, :cedula, :ruc, :razon_social, :direccion, :cod_provincia, :cod_ciudad, :obligado, :ruc_verificado_at,
                 :nombres, :correo, :telefono, :ciudad, :origen, 'postulante', 'auxiliar', :nivel_solicitado,
                 :titulo, :registro, :anios, CAST(:especialidades AS jsonb), :experiencia, :conoce,
                 :acuerdo_version, now(), :ip,
                 :token_hash, :token_expira, :verificado, :created_by)
             RETURNING id"
        );
        $st->execute($this->paramsDatos($d) + [
            ':id_usuario'   => $d['id_usuario'] ?? null,
            ':cedula'       => $d['cedula'],
            ':origen'       => $d['origen'],
            ':token_hash'   => $d['correo_token_hash'] ?? null,
            ':token_expira' => $d['correo_token_expira'] ?? null,
            ':verificado'   => $d['correo_verificado_at'] ?? null,
            ':created_by'   => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /**
     * Vuelve a postular (datos nuevos, estado postulante). Sirve para el postulante web que
     * reenvía el formulario antes de verificar y para quien fue rechazado y postula otra vez.
     */
    public function repostular(int $id, array $d, ?int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_contadores SET
                    nombres = :nombres, correo = :correo, telefono = :telefono, ciudad = :ciudad,
                    ruc = :ruc, razon_social = :razon_social, direccion = :direccion,
                    cod_provincia = :cod_provincia, cod_ciudad = :cod_ciudad,
                    obligado_contabilidad = :obligado, ruc_verificado_at = :ruc_verificado_at,
                    titulo = :titulo, registro_profesional = :registro, anios_experiencia = :anios,
                    nivel_solicitado = :nivel_solicitado,
                    especialidades = CAST(:especialidades AS jsonb), experiencia = :experiencia,
                    conoce_camagare = :conoce, acuerdo_version = :acuerdo_version,
                    acuerdo_aceptado_at = now(), acuerdo_ip = :ip,
                    estado = 'postulante', origen = :origen,
                    id_usuario = COALESCE(:id_usuario, id_usuario),
                    correo_token_hash = :token_hash, correo_token_expira = :token_expira,
                    correo_verificado_at = :verificado,
                    resuelto_por = NULL, resuelto_at = NULL, motivo = NULL,
                    updated_at = now(), updated_by = :u
              WHERE id = :id AND eliminado = false"
        );
        $st->execute($this->paramsDatos($d) + [
            ':origen'       => $d['origen'],
            ':id_usuario'   => $d['id_usuario'] ?? null,
            ':token_hash'   => $d['correo_token_hash'] ?? null,
            ':token_expira' => $d['correo_token_expira'] ?? null,
            ':verificado'   => $d['correo_verificado_at'] ?? null,
            ':u'            => $idUsuario,
            ':id'           => $id,
        ]);
    }

    public function marcarCorreoVerificado(int $id): void
    {
        $st = $this->db->prepare(
            "UPDATE red_contadores
                SET correo_verificado_at = now(), correo_token_hash = NULL, correo_token_expira = NULL, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':id' => $id]);
    }

    /** Cambia el estado de un miembro dejando quién y cuándo lo resolvió. */
    public function resolver(int $id, string $estado, ?string $motivo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_contadores
                SET estado = :e, motivo = :m, resuelto_por = :u, resuelto_at = now(),
                    updated_at = now(), updated_by = :u
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':e' => $estado, ':m' => $motivo, ':u' => $idUsuario, ':id' => $id]);
    }

    public function cambiarNivel(int $id, string $nivel, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_contadores SET nivel = :n, updated_at = now(), updated_by = :u WHERE id = :id AND eliminado = false"
        );
        $st->execute([':n' => $nivel, ':u' => $idUsuario, ':id' => $id]);
    }

    public function enlazarUsuario(int $id, int $idUsuarioCuenta, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_contadores SET id_usuario = :c, updated_at = now(), updated_by = :u WHERE id = :id AND eliminado = false"
        );
        $st->execute([':c' => $idUsuarioCuenta, ':u' => $idUsuario, ':id' => $id]);
    }

    /**
     * Listado del supervisor.
     * @param string[] $estados restringe a esos estados (vacío = todos)
     * @return array{rows: array<int,array>, total: int}
     */
    public function getListado(array $estados, string $buscar, int $page, int $perPage, array $orden): array
    {
        $where = 'WHERE rc.eliminado = false';
        $params = [];
        if ($estados !== []) {
            $in = [];
            foreach (array_values($estados) as $i => $e) {
                $in[] = ':est' . $i;
                $params[':est' . $i] = $e;
            }
            $where .= ' AND rc.estado IN (' . implode(',', $in) . ')';
            // Un postulante web aparece en la bandeja solo cuando verificó su correo.
            $where .= " AND (rc.estado <> 'postulante' OR rc.origen = 'sistema' OR rc.correo_verificado_at IS NOT NULL)";
        }

        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $cond = FiltrosBusqueda::condicionTexto(
                ['rc.nombres', 'rc.cedula', 'rc.ruc', 'rc.correo', 'rc.ciudad', 'rc.titulo', 'rc.experiencia'],
                $parsed['texto_libre'],
                $params
            );
            if ($cond !== '') {
                $where .= ' AND ' . $cond;
            }
        }
        FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => ['nombres' => 'rc.nombres', 'cedula' => 'rc.cedula', 'ruc' => 'rc.ruc', 'correo' => 'rc.correo',
                           'ciudad' => 'rc.ciudad', 'titulo' => 'rc.titulo', 'experiencia' => 'rc.experiencia'],
            'exacto'   => ['estado' => 'rc.estado', 'origen' => 'rc.origen', 'nivel' => 'rc.nivel', 'solicitado' => 'rc.nivel_solicitado'],
            'fecha'    => ['fecha' => 'rc.created_at', 'resuelto' => 'rc.resuelto_at'],
            'numerico' => ['anios' => 'rc.anios_experiencia'],
        ]);

        $st = $this->db->prepare("SELECT COUNT(*) FROM red_contadores rc {$where}");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 'rc.created_at', 'rc.id DESC');
        $limit = $perPage > 0 ? ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (max(1, $page) - 1) * $perPage : '';

        $st = $this->db->prepare(
            "SELECT rc.id, rc.id_usuario, rc.cedula, rc.ruc, rc.nombres, rc.correo, rc.telefono, rc.ciudad, rc.origen,
                    rc.estado, rc.nivel, rc.nivel_solicitado, rc.titulo, rc.anios_experiencia, rc.especialidades,
                    rc.correo_verificado_at, rc.created_at, rc.resuelto_at, " . self::SQL_APROBADAS . " AS aprobadas
               FROM red_contadores rc
               {$where}
               {$orderBy}{$limit}"
        );
        $st->execute($params);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** @return array<string,int> estado => cantidad (postulantes web solo verificados) */
    public function contarPorEstado(): array
    {
        $rows = $this->db->query(
            "SELECT estado, COUNT(*) AS n FROM red_contadores
              WHERE eliminado = false
                AND (estado <> 'postulante' OR origen = 'sistema' OR correo_verificado_at IS NOT NULL)
              GROUP BY estado"
        )->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['estado']] = (int) $r['n'];
        }
        return $out;
    }

    // ─── Cuentas de usuario (usuarios) ─────────────────────────────────────

    /** Usuario vigente con esa cédula (activo o no). */
    public function getUsuarioPorCedula(string $cedula): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, nombre, cedula, mail, estado, nivel, solo_red FROM usuarios WHERE cedula = :c AND eliminado = false LIMIT 1"
        );
        $st->execute([':c' => $cedula]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getUsuarioPorId(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, nombre, cedula, mail, telefono, estado, nivel, solo_red FROM usuarios WHERE id = :id AND eliminado = false"
        );
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function existeCorreoUsuario(string $correo): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM usuarios WHERE LOWER(mail) = LOWER(:m) AND eliminado = false LIMIT 1");
        $st->execute([':m' => $correo]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Crea la cuenta de un contador externo: nivel 1, solo_red, SIN empresa_asignada
     * (CLAUDE.md §13: no debe contar como usuario de ninguna empresa) y sin app móvil.
     * La contraseña es inutilizable hasta que el contador la fija con el enlace del correo.
     */
    public function crearUsuarioSoloRed(string $nombre, string $cedula, string $correo, string $telefono, string $token, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO usuarios (nombre, cedula, password, nivel, estado, mail, token, telefono, solo_red, puede_app_movil, created_by)
             VALUES (:n, :c, :p, 1, 1, :m, :t, :tel, true, false, :u)
             RETURNING id"
        );
        $st->execute([
            ':n'   => $nombre,
            ':c'   => $cedula,
            ':p'   => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            ':m'   => $correo,
            ':t'   => $token,
            ':tel' => $telefono,
            ':u'   => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Token para fijar la contraseña (mismo mecanismo de /auth/confirmUser). */
    public function fijarTokenUsuario(int $idUsuarioCuenta, string $token): void
    {
        $st = $this->db->prepare("UPDATE usuarios SET token = :t WHERE id = :id");
        $st->execute([':t' => $token, ':id' => $idUsuarioCuenta]);
    }

    /** Activa o desactiva el login de una cuenta solo de la Red (suspender / reactivar). */
    public function cambiarEstadoUsuarioSoloRed(int $idUsuarioCuenta, bool $activo, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE usuarios SET estado = :e, updated_at = now(), updated_by = :u WHERE id = :id AND solo_red = true"
        );
        $st->execute([':e' => $activo ? 1 : 0, ':u' => $idUsuario, ':id' => $idUsuarioCuenta]);
    }

    // ─── Internos ──────────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function paramsDatos(array $d): array
    {
        return [
            ':nombres'         => $d['nombres'],
            ':correo'          => $d['correo'],
            ':telefono'        => $d['telefono'] ?? null,
            ':ciudad'          => $d['ciudad'] ?? null,
            ':titulo'          => $d['titulo'] ?? null,
            ':registro'        => $d['registro_profesional'] ?? null,
            ':anios'           => $d['anios_experiencia'] ?? null,
            ':nivel_solicitado' => $d['nivel_solicitado'] ?? null,
            ':especialidades'  => json_encode(array_values($d['especialidades'] ?? [])),
            ':experiencia'     => $d['experiencia'] ?? null,
            ':conoce'          => !empty($d['conoce_camagare']) ? 'true' : 'false',
            ':acuerdo_version' => $d['acuerdo_version'],
            ':ip'              => $d['acuerdo_ip'] ?? null,
            ':ruc'             => $d['ruc'] ?? null,
            ':razon_social'    => $d['razon_social'] ?? null,
            ':direccion'       => $d['direccion'] ?? null,
            ':cod_provincia'   => $d['cod_provincia'] ?? null,
            ':cod_ciudad'      => $d['cod_ciudad'] ?? null,
            ':obligado'        => $d['obligado_contabilidad'] ?? null,
            ':ruc_verificado_at' => $d['ruc_verificado_at'] ?? null,
        ];
    }

    private function normalizar(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $row['especialidades']  = json_decode((string) ($row['especialidades'] ?? '[]'), true) ?: [];
        $row['conoce_camagare'] = \App\Helpers\Booleano::es($row['conoce_camagare'] ?? false);
        if (array_key_exists('usuario_solo_red', $row)) {
            $row['usuario_solo_red'] = \App\Helpers\Booleano::es($row['usuario_solo_red']);
        }
        return $row;
    }
}
