<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\CierreEjercicioSql;
use App\repositories\BaseRepository;
use PDO;

/**
 * Reemplazar una cuenta por otra en las líneas de asiento que muestra el Mayor auxiliar de
 * Estados Financieros (ReemplazoCuentaService). Las líneas candidatas son las mismas del Mayor
 * (EstadosFinancierosRepository::getMayorAuxiliar): asientos contabilizados de producción, en
 * el rango y con los filtros de centro de costo y proyecto; aquí la cuenta va por id exacto.
 *
 * Tablas propias: asientos_reemplazos_cuenta y asientos_reemplazos_cuenta_lineas
 * (database/2026-12-20_reemplazo_cuenta_mayor.sql).
 */
class ReemplazoCuentaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('asientos_reemplazos_cuenta');
    }

    public function disponible(): bool
    {
        return $this->tablaExiste('asientos_reemplazos_cuenta') && $this->tablaExiste('asientos_reemplazos_cuenta_lineas');
    }

    /** Candado de la empresa: un reemplazo (o deshacer) a la vez, y la lectura bajo el mismo candado. */
    public function bloquearEmpresa(int $idEmpresa): void
    {
        $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('reemplazo_cuenta:' || CAST(:e AS TEXT)))")
            ->execute([':e' => $idEmpresa]);
    }

    /** Cuenta de la empresa (también inactivas, para poder nombrarlas). */
    public function cuenta(int $idEmpresa, int $id): ?array
    {
        $st = $this->db->prepare("SELECT id, codigo, nombre, CAST(nivel AS INTEGER) AS nivel, CAST(status AS TEXT) AS status
                                    FROM plan_cuentas WHERE id = :id AND id_empresa = :e AND eliminado = false");
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Cuenta de la empresa por código exacto (el Mayor se abre por código). */
    public function cuentaPorCodigo(int $idEmpresa, string $codigo): ?array
    {
        $st = $this->db->prepare("SELECT id FROM plan_cuentas WHERE codigo = :c AND id_empresa = :e AND eliminado = false LIMIT 1");
        $st->execute([':c' => $codigo, ':e' => $idEmpresa]);
        $id = $st->fetchColumn();
        return $id ? $this->cuenta($idEmpresa, (int) $id) : null;
    }

    /** Cuentas de movimiento activas para elegir la cuenta destino (código o nombre). */
    public function buscarCuentas(int $idEmpresa, string $texto, int $excluir, int $limite = 20): array
    {
        $st = $this->db->prepare(
            "SELECT id, codigo, nombre FROM plan_cuentas
              WHERE id_empresa = :e AND eliminado = false AND CAST(nivel AS TEXT) = '5' AND CAST(status AS TEXT) = '1'
                AND id <> :x AND (codigo ILIKE :t OR nombre ILIKE :t)
              ORDER BY codigo LIMIT " . max(1, min(50, $limite))
        );
        $st->execute([':e' => $idEmpresa, ':x' => $excluir, ':t' => '%' . $texto . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Líneas del Mayor de la cuenta, con lo que decide si se pueden cambiar.
     * `bloquear` toma FOR UPDATE de las líneas (dentro de la transacción del reemplazo).
     *
     * @return list<array{id:int,id_asiento:int,fecha:string,numero:string,debe:float,haber:float,
     *   modulo_origen:string,id_referencia_origen:?int,editado_manual:bool,periodo_cerrado:bool,
     *   anio_cerrado:bool,conciliada:bool}>
     */
    public function lineasDelMayor(int $idEmpresa, int $idCuenta, string $desde, string $hasta,
                                   ?int $idCentroCosto, ?int $idProyecto, bool $bloquear = false): array
    {
        $conciliada = $this->tablaExiste('control_bancario_movimientos')
            ? "EXISTS (SELECT 1 FROM control_bancario_movimientos cbm WHERE cbm.id_asiento_detalle = ad.id AND cbm.eliminado = false)"
            : 'false';
        $anioCerrado = $this->tablaExiste('cierre_ejercicio')
            ? "EXISTS (SELECT 1 FROM cierre_ejercicio ce WHERE ce.id_empresa = ac.id_empresa AND ce.eliminado = false
                        AND ce.estado = 'vigente' AND ce.anio = EXTRACT(YEAR FROM ac.fecha_asiento))"
            : 'false';
        $sql = "SELECT ad.id, ad.id_asiento, ac.fecha_asiento AS fecha, ac.numero_comprobante AS numero,
                       ad.debe, ad.haber, COALESCE(ac.modulo_origen, '') AS modulo_origen, ac.id_referencia_origen,
                       COALESCE(ac.editado_manual, false) AS editado_manual,
                       " . self::sqlPeriodoCerrado('ac') . " AS periodo_cerrado,
                       {$anioCerrado} AS anio_cerrado,
                       {$conciliada} AS conciliada
                  FROM asientos_contables_detalle ad
                  JOIN asientos_contables_cabecera ac ON ac.id = ad.id_asiento
                 WHERE ac.id_empresa = :e AND ad.id_empresa = :e
                   AND ac.estado = 'contabilizado' AND ac.eliminado = false AND ad.eliminado = false
                   AND ac.tipo_ambiente = '2'
                   AND ac.fecha_asiento >= :desde AND ac.fecha_asiento <= :hasta
                   AND ad.id_cuenta_contable = :c
                   AND " . CierreEjercicioSql::rango('ac', ':desde');
        $params = [':e' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta, ':c' => $idCuenta];
        if ($idCentroCosto) {
            $sql .= ' AND ad.id_centro_costo = :cc';
            $params[':cc'] = $idCentroCosto;
        }
        if ($idProyecto) {
            $sql .= ' AND ad.id_proyecto = :pr';
            $params[':pr'] = $idProyecto;
        }
        $sql .= ' ORDER BY ac.fecha_asiento, ac.id, ad.id';
        if ($bloquear) {
            $sql .= ' FOR UPDATE OF ad';
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'id_asiento' => (int) $r['id_asiento'], 'fecha' => (string) $r['fecha'],
            'numero' => (string) ($r['numero'] ?? ''), 'debe' => (float) $r['debe'], 'haber' => (float) $r['haber'],
            'modulo_origen' => (string) $r['modulo_origen'],
            'id_referencia_origen' => $r['id_referencia_origen'] !== null ? (int) $r['id_referencia_origen'] : null,
            'editado_manual' => (bool) $r['editado_manual'], 'periodo_cerrado' => (bool) $r['periodo_cerrado'],
            'anio_cerrado' => (bool) $r['anio_cerrado'], 'conciliada' => (bool) $r['conciliada'],
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Condición SQL: la fecha del asiento cae en un período contable cerrado (status 0). */
    private static function sqlPeriodoCerrado(string $a): string
    {
        return "EXISTS (SELECT 1 FROM periodos_contables pc WHERE pc.id_empresa = {$a}.id_empresa AND pc.eliminado = false
                        AND pc.status = 0 AND {$a}.fecha_asiento BETWEEN pc.fecha_inicial AND pc.fecha_final)";
    }

    /** Cambia la cuenta de las líneas (solo si todavía tienen la cuenta esperada). @return int líneas cambiadas */
    public function cambiarCuenta(int $idEmpresa, array $idsDetalle, int $deCuenta, int $aCuenta, int $idUsuario): int
    {
        if (!$idsDetalle) {
            return 0;
        }
        $st = $this->db->prepare(
            'UPDATE asientos_contables_detalle SET id_cuenta_contable = :a, updated_at = NOW(), updated_by = :u
              WHERE id_empresa = :e AND eliminado = false AND id_cuenta_contable = :de AND id = ANY(CAST(:ids AS INTEGER[]))'
        );
        $st->execute([':a' => $aCuenta, ':u' => $idUsuario, ':e' => $idEmpresa, ':de' => $deCuenta, ':ids' => self::arr($idsDetalle)]);
        return $st->rowCount();
    }

    /** Marca los asientos como editados a mano (el documento ya no los regenera). */
    public function marcarEditadoManual(int $idEmpresa, array $idsAsiento, bool $valor, int $idUsuario): void
    {
        if (!$idsAsiento) {
            return;
        }
        $this->db->prepare(
            'UPDATE asientos_contables_cabecera SET editado_manual = :v, updated_at = NOW(), updated_by = :u
              WHERE id_empresa = :e AND id = ANY(CAST(:ids AS INTEGER[]))'
        )->execute([':v' => $valor ? 'true' : 'false', ':u' => $idUsuario, ':e' => $idEmpresa, ':ids' => self::arr($idsAsiento)]);
    }

    /** Toca la fecha de modificación de los asientos (sin cambiar nada más). */
    public function tocarAsientos(int $idEmpresa, array $idsAsiento, int $idUsuario): void
    {
        if (!$idsAsiento) {
            return;
        }
        $this->db->prepare('UPDATE asientos_contables_cabecera SET updated_at = NOW(), updated_by = :u
                             WHERE id_empresa = :e AND id = ANY(CAST(:ids AS INTEGER[]))')
            ->execute([':u' => $idUsuario, ':e' => $idEmpresa, ':ids' => self::arr($idsAsiento)]);
    }

    public function crearReemplazo(array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            'INSERT INTO asientos_reemplazos_cuenta
                (id_empresa, id_cuenta_origen, id_cuenta_destino, fecha_desde, fecha_hasta, id_centro_costo, id_proyecto,
                 lineas, asientos, total_debe, total_haber, lineas_saltadas, motivo, created_by, updated_by)
             VALUES (:e, :o, :d, :desde, :hasta, :cc, :pr, :l, :a, :td, :th, :s, :m, :u, :u) RETURNING id'
        );
        $st->execute([':e' => $d['id_empresa'], ':o' => $d['id_cuenta_origen'], ':d' => $d['id_cuenta_destino'],
            ':desde' => $d['fecha_desde'], ':hasta' => $d['fecha_hasta'], ':cc' => $d['id_centro_costo'], ':pr' => $d['id_proyecto'],
            ':l' => $d['lineas'], ':a' => $d['asientos'], ':td' => $d['total_debe'], ':th' => $d['total_haber'],
            ':s' => $d['lineas_saltadas'], ':m' => $this->caparTexto('motivo', $d['motivo'], 'asientos_reemplazos_cuenta'), ':u' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    /** @param list<array{id:int,id_asiento:int,editado_manual:bool}> $lineas */
    public function guardarLineas(int $idReemplazo, int $idEmpresa, array $lineas): void
    {
        foreach (array_chunk($lineas, 1000) as $lote) {
            $this->db->prepare(
                'INSERT INTO asientos_reemplazos_cuenta_lineas (id_reemplazo, id_empresa, id_asiento, id_asiento_detalle, editado_manual_antes)
                 SELECT :r, :e, x.a, x.d, x.m
                   FROM unnest(CAST(:as AS INTEGER[]), CAST(:ds AS INTEGER[]), CAST(:ms AS BOOLEAN[])) AS x(a, d, m)'
            )->execute([':r' => $idReemplazo, ':e' => $idEmpresa,
                ':as' => self::arr(array_column($lote, 'id_asiento')), ':ds' => self::arr(array_column($lote, 'id')),
                ':ms' => '{' . implode(',', array_map(fn ($l) => $l['editado_manual'] ? 'true' : 'false', $lote)) . '}']);
        }
    }

    public function getReemplazo(int $id, int $idEmpresa, bool $bloquear = false): ?array
    {
        $st = $this->db->prepare('SELECT * FROM asientos_reemplazos_cuenta r ' . $this->getBaseWhere($idEmpresa, 'r') . ' AND r.id = :id'
            . ($bloquear ? ' FOR UPDATE' : ''));
        $st->execute([':id_empresa' => $idEmpresa, ':id' => $id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Líneas de un reemplazo con su estado actual, para deshacerlo: si la línea sigue viva y con
     * la cuenta destino, y si su asiento está ahora en un período o un año cerrado.
     */
    public function lineasDeReemplazo(int $idReemplazo, int $idEmpresa, int $idCuentaDestino): array
    {
        $anioCerrado = $this->tablaExiste('cierre_ejercicio')
            ? "EXISTS (SELECT 1 FROM cierre_ejercicio ce WHERE ce.id_empresa = ac.id_empresa AND ce.eliminado = false
                        AND ce.estado = 'vigente' AND ce.anio = EXTRACT(YEAR FROM ac.fecha_asiento))"
            : 'false';
        $st = $this->db->prepare(
            "SELECT l.id_asiento_detalle AS id, l.id_asiento, l.editado_manual_antes,
                    (ad.id IS NOT NULL AND ad.eliminado = false AND ad.id_cuenta_contable = :d
                     AND ac.eliminado = false AND ac.estado <> 'anulado') AS vigente,
                    COALESCE(" . self::sqlPeriodoCerrado('ac') . ", false) AS periodo_cerrado,
                    COALESCE({$anioCerrado}, false) AS anio_cerrado
               FROM asientos_reemplazos_cuenta_lineas l
               LEFT JOIN asientos_contables_detalle ad ON ad.id = l.id_asiento_detalle AND ad.id_empresa = l.id_empresa
               LEFT JOIN asientos_contables_cabecera ac ON ac.id = ad.id_asiento
              WHERE l.id_reemplazo = :r AND l.id_empresa = :e
              ORDER BY l.id
              FOR UPDATE OF l"
        );
        $st->execute([':r' => $idReemplazo, ':e' => $idEmpresa, ':d' => $idCuentaDestino]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'id_asiento' => (int) $r['id_asiento'],
            'editado_manual_antes' => (bool) $r['editado_manual_antes'], 'vigente' => (bool) $r['vigente'],
            'periodo_cerrado' => (bool) $r['periodo_cerrado'], 'anio_cerrado' => (bool) $r['anio_cerrado']],
            $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Asientos que conservan otra línea cambiada por OTRO reemplazo vigente (no se les quita la marca). */
    public function asientosConOtroReemplazo(int $idEmpresa, array $idsAsiento, int $idReemplazo): array
    {
        if (!$idsAsiento) {
            return [];
        }
        $st = $this->db->prepare(
            "SELECT DISTINCT l.id_asiento FROM asientos_reemplazos_cuenta_lineas l
               JOIN asientos_reemplazos_cuenta r ON r.id = l.id_reemplazo
              WHERE l.id_empresa = :e AND l.id_reemplazo <> :r AND r.estado = 'aplicado' AND r.eliminado = false
                AND l.id_asiento = ANY(CAST(:ids AS INTEGER[]))"
        );
        $st->execute([':e' => $idEmpresa, ':r' => $idReemplazo, ':ids' => self::arr($idsAsiento)]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function marcarDeshecho(int $id, int $revertidas, int $idUsuario): void
    {
        $this->db->prepare("UPDATE asientos_reemplazos_cuenta SET estado = 'deshecho', lineas_revertidas = :n,
                                   deshecho_at = NOW(), deshecho_by = :u, updated_at = NOW(), updated_by = :u WHERE id = :id")
            ->execute([':n' => $revertidas, ':u' => $idUsuario, ':id' => $id]);
    }

    /** Últimos reemplazos donde la cuenta fue origen o destino. */
    public function historialDeCuenta(int $idEmpresa, int $idCuenta, int $limite = 10): array
    {
        $st = $this->db->prepare(
            "SELECT r.id, r.fecha_desde, r.fecha_hasta, r.lineas, r.asientos, r.total_debe, r.total_haber, r.lineas_saltadas,
                    r.motivo, r.estado, r.lineas_revertidas, r.created_at, r.deshecho_at,
                    r.id_cuenta_origen, o.codigo AS origen_codigo, o.nombre AS origen_nombre,
                    r.id_cuenta_destino, d.codigo AS destino_codigo, d.nombre AS destino_nombre,
                    u.nombre AS usuario
               FROM asientos_reemplazos_cuenta r
               LEFT JOIN plan_cuentas o ON o.id = r.id_cuenta_origen
               LEFT JOIN plan_cuentas d ON d.id = r.id_cuenta_destino
               LEFT JOIN usuarios u ON u.id = r.created_by
              " . $this->getBaseWhere($idEmpresa, 'r') . " AND (r.id_cuenta_origen = :c OR r.id_cuenta_destino = :c)
              ORDER BY r.id DESC LIMIT " . max(1, min(50, $limite))
        );
        $st->execute([':id_empresa' => $idEmpresa, ':c' => $idCuenta]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Literal de arreglo de enteros de PostgreSQL ('{1,2,3}'). */
    private static function arr(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }
}
