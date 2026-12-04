<?php
declare(strict_types=1);

namespace App\repositories;

use App\Helpers\AmbienteReporte;
use PDO;

/**
 * Acceso a datos del portal público «Mis comprobantes» (/mis-comprobantes).
 *
 * Portal GLOBAL (todas las empresas): el tercero se identifica con su cédula/RUC y
 * verifica un correo registrado en sus fichas. Aquí solo hay SQL; quién puede ver qué
 * lo decide PortalComprobantesService, que pasa siempre la lista cerrada de fichas
 * (clientes/proveedores) y empresas permitidas.
 *
 * Toda consulta de fichas filtra empresa activa (estado '1', no eliminada) y empresa
 * que publica en el portal (CLAUDE.md §6, endpoints públicos). Los documentos son solo
 * de PRODUCCIÓN (§4, AmbienteReporte) y autorizados (o anulados que sí se autorizaron).
 */
class PortalComprobantesRepository extends BaseRepository
{
    /**
     * Tipos de comprobante del portal: tabla, tercero dueño y columna del total.
     * Las claves son las mismas de DescargaMasivaService (genera los PDF).
     */
    public const TIPOS = [
        'factura_venta'      => ['tabla' => 'ventas_cabecera',           'tercero' => 'cliente',   'total' => 'importe_total'],
        'notas_credito'      => ['tabla' => 'notas_credito_cabecera',    'tercero' => 'cliente',   'total' => 'importe_total'],
        'nota_debito'        => ['tabla' => 'nota_debito_cabecera',      'tercero' => 'cliente',   'total' => 'importe_total'],
        'guias_remision'     => ['tabla' => 'guias_remision_cabecera',   'tercero' => 'cliente',   'total' => null],
        'retencion_compra'   => ['tabla' => 'retencion_compra_cabecera', 'tercero' => 'proveedor', 'total' => 'total_retenido'],
        'liquidacion_compra' => ['tabla' => 'liquidaciones_cabecera',    'tercero' => 'proveedor', 'total' => 'importe_total'],
    ];

    public function __construct()
    {
        parent::__construct('portal_comprobantes_sesiones');
    }

    public function existeEsquema(): bool
    {
        return $this->tablaExiste('portal_comprobantes_codigos')
            && $this->tablaExiste('portal_comprobantes_sesiones')
            && $this->tablaExiste('portal_comprobantes_accesos')
            && $this->tablaExiste('portal_comprobantes_empresas');
    }

    // ── Fichas del tercero (todas las empresas) ─────────────────────────────

    /**
     * Fichas de cliente y proveedor con esa identificación (en cualquiera de sus
     * variantes cédula/RUC) en empresas activas que publican en el portal.
     *
     * @param string[] $variantes
     * @return array<int, array{tipo:string,id:int,id_empresa:int,nombre:string,email:string}>
     */
    public function fichasPorIdentificacion(array $variantes): array
    {
        if (!$variantes) {
            return [];
        }
        $params = [];
        $inC = $this->lista('vc', $variantes, $params);
        $inP = $this->lista('vp', $variantes, $params);
        $empresaOk = "e.estado = '1' AND e.eliminado = false
                      AND COALESCE((SELECT pe.publicar FROM portal_comprobantes_empresas pe
                                     WHERE pe.id_empresa = e.id AND pe.eliminado = false LIMIT 1), true)";
        $sql = "SELECT 'cliente' AS tipo, c.id, c.id_empresa, c.nombre, COALESCE(c.email, '') AS email
                  FROM clientes c
                  JOIN empresas e ON e.id = c.id_empresa
                 WHERE c.eliminado = false AND c.identificacion IN ($inC) AND $empresaOk
                UNION ALL
                SELECT 'proveedor' AS tipo, p.id, p.id_empresa, p.razon_social AS nombre, COALESCE(p.email, '') AS email
                  FROM proveedores p
                  JOIN empresas e ON e.id = p.id_empresa
                 WHERE p.eliminado = false AND p.identificacion IN ($inP) AND $empresaOk";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nombre y RUC de las empresas (para el listado y los filtros). */
    public function empresas(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $params = [];
        $in = $this->lista('em', $ids, $params);
        $st = $this->db->prepare(
            "SELECT id, nombre, COALESCE(NULLIF(TRIM(nombre_comercial), ''), nombre) AS nombre_mostrar, ruc
               FROM empresas WHERE id IN ($in) ORDER BY 3"
        );
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    // ── Límites de uso ──────────────────────────────────────────────────────

    /** Accesos de una acción desde una IP en los últimos N minutos. */
    public function contarAccesosIp(string $ip, string $accion, int $minutos): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM portal_comprobantes_accesos
              WHERE ip = :ip AND accion = :a AND created_at > now() - make_interval(mins => :m)"
        );
        $st->execute([':ip' => $ip, ':a' => $accion, ':m' => $minutos]);
        return (int) $st->fetchColumn();
    }

    /** @return array{0:int,1:int,2:int} códigos pedidos por identificación, por IP y por correo. */
    public function contarCodigosRecientes(array $variantes, string $ip, string $correo, int $minutos): array
    {
        $params = [':m1' => $minutos, ':m2' => $minutos, ':m3' => $minutos, ':ip' => $ip, ':correo' => $correo];
        $in = $this->lista('ci', $variantes ?: [''], $params);
        $st = $this->db->prepare(
            "SELECT
                (SELECT COUNT(*) FROM portal_comprobantes_codigos WHERE identificacion IN ($in) AND created_at > now() - make_interval(mins => :m1)),
                (SELECT COUNT(*) FROM portal_comprobantes_codigos WHERE ip = :ip AND created_at > now() - make_interval(mins => :m2)),
                (SELECT COUNT(*) FROM portal_comprobantes_codigos WHERE correo = :correo AND created_at > now() - make_interval(mins => :m3))"
        );
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_NUM) ?: [0, 0, 0];
        return [(int) $r[0], (int) $r[1], (int) $r[2]];
    }

    // ── Códigos ─────────────────────────────────────────────────────────────

    public function crearCodigo(string $ident, string $correo, string $hash, int $minutos, string $ip, string $ua): int
    {
        $st = $this->db->prepare(
            "INSERT INTO portal_comprobantes_codigos (identificacion, correo, codigo_hash, expira_at, ip, user_agent)
             VALUES (:i, :c, :h, now() + make_interval(mins => :m), :ip, :ua) RETURNING id"
        );
        $st->execute([':i' => $ident, ':c' => $correo, ':h' => $hash, ':m' => $minutos, ':ip' => $ip, ':ua' => $ua]);
        return (int) $st->fetchColumn();
    }

    public function getCodigo(int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT *, (expira_at > now()) AS vigente FROM portal_comprobantes_codigos WHERE id = :id"
        );
        $st->execute([':id' => $id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function sumarIntento(int $id): void
    {
        $this->db->prepare("UPDATE portal_comprobantes_codigos SET intentos = intentos + 1 WHERE id = :id")
            ->execute([':id' => $id]);
    }

    /** Marca el código como usado. Devuelve false si otro proceso ya lo usó. */
    public function marcarVerificado(int $id): bool
    {
        $st = $this->db->prepare(
            "UPDATE portal_comprobantes_codigos SET verificado_at = now()
              WHERE id = :id AND verificado_at IS NULL"
        );
        $st->execute([':id' => $id]);
        return $st->rowCount() === 1;
    }

    // ── Sesiones ────────────────────────────────────────────────────────────

    public function crearSesion(string $tokenHash, string $ident, string $correo, string $ip, string $ua, int $minutos): int
    {
        $st = $this->db->prepare(
            "INSERT INTO portal_comprobantes_sesiones (token_hash, identificacion, correos, ip, user_agent, expira_at)
             VALUES (:t, :i, :c::jsonb, :ip, :ua, now() + make_interval(mins => :m)) RETURNING id"
        );
        $st->execute([
            ':t' => $tokenHash, ':i' => $ident, ':c' => json_encode([$correo]),
            ':ip' => $ip, ':ua' => $ua, ':m' => $minutos,
        ]);
        return (int) $st->fetchColumn();
    }

    /** Sesión abierta y no vencida, o null. */
    public function getSesion(string $tokenHash): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, identificacion, correos, created_at
               FROM portal_comprobantes_sesiones
              WHERE token_hash = :t AND cerrada_at IS NULL AND expira_at > now()"
        );
        $st->execute([':t' => $tokenHash]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return null;
        }
        $r['correos'] = json_decode((string) $r['correos'], true) ?: [];
        return $r;
    }

    public function agregarCorreoSesion(int $idSesion, string $correo): void
    {
        $this->db->prepare(
            "UPDATE portal_comprobantes_sesiones
                SET correos = CASE WHEN correos @> jsonb_build_array(CAST(:c1 AS TEXT)) THEN correos
                                   ELSE correos || jsonb_build_array(CAST(:c2 AS TEXT)) END
              WHERE id = :id"
        )->execute([':c1' => $correo, ':c2' => $correo, ':id' => $idSesion]);
    }

    /** Renueva el plazo por inactividad sin pasar del máximo desde que se abrió. */
    public function renovarSesion(int $idSesion, int $minutosInactividad, int $horasMaximo): void
    {
        $this->db->prepare(
            "UPDATE portal_comprobantes_sesiones
                SET ultimo_uso_at = now(),
                    expira_at = LEAST(now() + make_interval(mins => :m), created_at + make_interval(hours => :h))
              WHERE id = :id"
        )->execute([':m' => $minutosInactividad, ':h' => $horasMaximo, ':id' => $idSesion]);
    }

    public function cerrarSesion(int $idSesion): void
    {
        $this->db->prepare("UPDATE portal_comprobantes_sesiones SET cerrada_at = now() WHERE id = :id AND cerrada_at IS NULL")
            ->execute([':id' => $idSesion]);
    }

    // ── Bitácora ────────────────────────────────────────────────────────────

    public function registrarAcceso(?int $idSesion, ?int $idEmpresa, ?string $ident, ?string $tipo, ?int $idDoc, string $accion, string $ip): void
    {
        $this->db->prepare(
            "INSERT INTO portal_comprobantes_accesos (id_sesion, id_empresa, identificacion, tipo_documento, id_documento, accion, ip)
             VALUES (:s, :e, :i, :t, :d, :a, :ip)"
        )->execute([':s' => $idSesion, ':e' => $idEmpresa, ':i' => $ident, ':t' => $tipo, ':d' => $idDoc, ':a' => $accion, ':ip' => $ip]);
    }

    // ── Documentos ──────────────────────────────────────────────────────────

    /**
     * Arma el UNION de los tipos pedidos, cada rama acotada a sus fichas y empresas.
     *
     * @param array{clientes:int[],proveedores:int[],empresas:int[]} $alcance
     * @param array{tipo?:string,id_empresa?:int,desde?:string,hasta?:string,q?:string,id?:int} $f
     */
    private function union(array $alcance, array $f, array &$params, bool $conFiltrosTipoEmpresa = true): string
    {
        $ramas = [];
        $n = 0;
        foreach (self::TIPOS as $tipo => $cfg) {
            if ($conFiltrosTipoEmpresa && !empty($f['tipo']) && $f['tipo'] !== $tipo) {
                continue;
            }
            $ids = $cfg['tercero'] === 'cliente' ? $alcance['clientes'] : $alcance['proveedores'];
            if (!$ids || !$alcance['empresas']) {
                continue;
            }
            $n++;
            $x = 'x' . $n;
            $col = $cfg['tercero'] === 'cliente' ? 'id_cliente' : 'id_proveedor';
            $inT = $this->lista("t{$n}_", $ids, $params);
            $inE = $this->lista("e{$n}_", $alcance['empresas'], $params);
            $total = $cfg['total'] !== null ? "$x.{$cfg['total']}" : 'NULL::numeric';

            $where = "$x.$col IN ($inT) AND $x.id_empresa IN ($inE) AND $x.eliminado = false
                      AND " . AmbienteReporte::condicion($x) . "
                      AND ($x.estado IN ('autorizado', 'autorizada')
                           OR ($x.estado IN ('anulado', 'anulada') AND $x.fecha_autorizacion IS NOT NULL))";
            if ($conFiltrosTipoEmpresa && !empty($f['id_empresa'])) {
                $where .= " AND $x.id_empresa = :emp$n";
                $params[":emp$n"] = (int) $f['id_empresa'];
            }
            if (!empty($f['id'])) {
                $where .= " AND $x.id = :id$n";
                $params[":id$n"] = (int) $f['id'];
            }
            if (!empty($f['desde'])) {
                $where .= " AND $x.fecha_emision >= :desde$n";
                $params[":desde$n"] = $f['desde'];
            }
            if (!empty($f['hasta'])) {
                $where .= " AND $x.fecha_emision < CAST(:hasta$n AS DATE) + 1";
                $params[":hasta$n"] = $f['hasta'];
            }
            if (!empty($f['q'])) {
                $where .= " AND (CONCAT($x.establecimiento, $x.punto_emision, LPAD(CAST($x.secuencial AS TEXT), 9, '0')) LIKE :q$n
                                 OR $x.clave_acceso = :qc$n)";
                $params[":q$n"]  = '%' . $f['q'] . '%';
                $params[":qc$n"] = $f['q'];
            }

            $ramas[] = "SELECT '$tipo' AS tipo, $x.id, $x.id_empresa, $x.establecimiento, $x.punto_emision,
                               CAST($x.secuencial AS TEXT) AS secuencial, $x.fecha_emision, $total AS total,
                               $x.estado, $x.clave_acceso
                          FROM {$cfg['tabla']} $x
                         WHERE $where";
        }
        return implode("\nUNION ALL\n", $ramas);
    }

    /** Página de documentos, del más reciente al más antiguo. */
    public function listarDocumentos(array $alcance, array $f, int $limit, int $offset): array
    {
        $params = [];
        $union = $this->union($alcance, $f, $params);
        if ($union === '') {
            return [];
        }
        $sql = "SELECT u.* FROM ($union) u
                 ORDER BY u.fecha_emision DESC, u.tipo, u.id DESC
                 LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset);
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Conteo por tipo y empresa con los filtros de fecha y número (sin los de tipo y
     * empresa, para pintar los contadores de cada filtro).
     *
     * @return array<int, array{tipo:string,id_empresa:int,cantidad:int}>
     */
    public function contarDocumentos(array $alcance, array $f): array
    {
        $params = [];
        $union = $this->union($alcance, $f, $params, false);
        if ($union === '') {
            return [];
        }
        $st = $this->db->prepare("SELECT u.tipo, u.id_empresa, COUNT(*) AS cantidad FROM ($union) u GROUP BY u.tipo, u.id_empresa");
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Un documento SOLO si está dentro del alcance; si no, null. */
    public function getDocumento(array $alcance, string $tipo, int $id): ?array
    {
        if (!isset(self::TIPOS[$tipo]) || $id <= 0) {
            return null;
        }
        $rows = $this->listarDocumentos($alcance, ['tipo' => $tipo, 'id' => $id], 1, 0);
        return $rows[0] ?? null;
    }

    /** XML autorizado guardado del documento (vacío si no hay). */
    public function getXml(string $tipo, int $id, int $idEmpresa): string
    {
        $tabla = self::TIPOS[$tipo]['tabla'] ?? null;
        if ($tabla === null) {
            return '';
        }
        $st = $this->db->prepare("SELECT detalle_xml FROM $tabla WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return (string) ($st->fetchColumn() ?: '');
    }

    // ── Opción por empresa ──────────────────────────────────────────────────

    /** null = sin fila (publica por defecto). */
    public function getPublicar(int $idEmpresa): ?bool
    {
        if (!$this->tablaExiste('portal_comprobantes_empresas')) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT CASE WHEN publicar THEN 1 ELSE 0 END FROM portal_comprobantes_empresas WHERE id_empresa = :e AND eliminado = false LIMIT 1"
        );
        $st->execute([':e' => $idEmpresa]);
        // Entero, no booleano: fetchColumn() devuelve false tanto para «sin fila» como para un FALSE de PostgreSQL.
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v === 1;
    }

    public function guardarPublicar(int $idEmpresa, bool $publicar, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "UPDATE portal_comprobantes_empresas
                SET publicar = :p, updated_at = now(), updated_by = :u
              WHERE id_empresa = :e AND eliminado = false
          RETURNING id"
        );
        $st->execute([':p' => $publicar ? 'true' : 'false', ':u' => $idUsuario, ':e' => $idEmpresa]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $st = $this->db->prepare(
            "INSERT INTO portal_comprobantes_empresas (id_empresa, publicar, created_by, updated_by)
             VALUES (:e, :p, :u, :u2) RETURNING id"
        );
        $st->execute([':e' => $idEmpresa, ':p' => $publicar ? 'true' : 'false', ':u' => $idUsuario, ':u2' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    // ── Utilidad ────────────────────────────────────────────────────────────

    /** Placeholders únicos para un IN (PDO no admite el mismo nombre dos veces). */
    private function lista(string $prefijo, array $valores, array &$params): string
    {
        $marcas = [];
        foreach (array_values($valores) as $i => $v) {
            $k = ':' . $prefijo . $i;
            $marcas[] = $k;
            $params[$k] = $v;
        }
        return implode(', ', $marcas);
    }
}
