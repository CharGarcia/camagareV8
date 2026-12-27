<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\Helpers\OrdenListado;
use App\repositories\BaseRepository;
use PDO;

/**
 * Mis Finanzas: datos personales del USUARIO (tablas mf_*).
 *
 * Excepción aprobada a CLAUDE.md §4 y §6: aquí el dueño del dato es la persona, no la empresa. Toda
 * consulta filtra por id_usuario + eliminado = false, sin excepción para ningún nivel (tampoco el 3):
 * por eso no se usa getBaseWhere() y todos los métodos exigen $idUsuario.
 */
class MisFinanzasRepository extends BaseRepository
{
    /** De dónde viene el movimiento: «Venta · Empresa», «Compra · Empresa», «Rol de pagos · Empresa» o anotado a mano. */
    private const SQL_PROVIENE = "CASE m.origen WHEN 'ventas' THEN 'Venta' WHEN 'compras' THEN 'Compra' WHEN 'rol' THEN 'Rol de pagos' ELSE 'Anotado por usted' END || COALESCE(' · ' || m.empresa, '')";

    public const MAPA_ORDEN = [
        'proviene'    => self::SQL_PROVIENE,
        'fecha'       => 'm.fecha',
        'tipo'        => 'm.tipo',
        'categoria'   => "COALESCE(c.nombre, d.nombre)",
        'descripcion' => 'm.descripcion',
        'tarjeta'     => "CASE WHEN m.tipo = 'gasto' THEN d.nombre END",
        'monto'       => 'm.monto',
    ];

    /** SELECT de los documentos enlazados (MisFinanzasEnlacesRepository::sqlMovimientos); '' = ninguno. */
    private string $enlazados = '';

    public function __construct()
    {
        parent::__construct('mf_movimientos');
    }

    /** ¿Ya se aplicó database/2026-12-27_mis_finanzas.sql? */
    public function disponible(): bool
    {
        return $this->tablaExiste('mf_movimientos');
    }

    /** Un guardado a la vez por persona (CLAUDE.md §8). Exige una transacción abierta. */
    public function bloquear(int $idUsuario): void
    {
        $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('mis_finanzas:' || :u))")->execute([':u' => (string) $idUsuario]);
    }

    private function filas(string $sql, array $p): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fila(string $sql, array $p): ?array
    {
        return $this->filas($sql, $p)[0] ?? null;
    }

    /** Inserta en una tabla mf_* con sus campos de auditoría. Las claves de $datos son del código, nunca del usuario. */
    private function insertar(string $tabla, int $idUsuario, array $datos): int
    {
        $datos += ['id_usuario' => $idUsuario, 'created_by' => $idUsuario];
        $cols = array_keys($datos);
        $st = $this->db->prepare("INSERT INTO {$tabla} (" . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ') RETURNING id');
        $st->execute($datos);
        return (int) $st->fetchColumn();
    }

    private function actualizar(string $tabla, int $id, int $idUsuario, array $datos): bool
    {
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($datos)));
        $st = $this->db->prepare("UPDATE {$tabla} SET {$set}, updated_at = CURRENT_TIMESTAMP, updated_by = :usr_mod
                                   WHERE id = :id AND id_usuario = :id_usuario AND eliminado = false");
        $st->execute($datos + ['usr_mod' => $idUsuario, 'id' => $id, 'id_usuario' => $idUsuario]);
        return $st->rowCount() === 1;
    }

    private function eliminar(string $tabla, int $id, int $idUsuario): bool
    {
        $st = $this->db->prepare("UPDATE {$tabla} SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :usr_del
                                   WHERE id = :id AND id_usuario = :id_usuario AND eliminado = false");
        $st->execute(['usr_del' => $idUsuario, 'id' => $id, 'id_usuario' => $idUsuario]);
        return $st->rowCount() === 1;
    }

    // ─── Perfil y categorías ───────────────────────────────────────────────

    // ─── Cuentas ───────────────────────────────────────────────────────────

    private ?bool $conCuentas = null;

    /** ¿Ya se aplicó database/2027-01-02_mis_finanzas_cuentas.sql? */
    public function conCuentas(): bool
    {
        return $this->conCuentas ??= $this->tablaExiste('mf_cuentas');
    }

    public function cuentas(int $idUsuario): array
    {
        return $this->conCuentas() ? $this->filas('SELECT id, nombre, uso, saldo, fecha, ultimo_mov FROM mf_cuentas
                                                    WHERE id_usuario = :u AND eliminado = false ORDER BY uso DESC, id', [':u' => $idUsuario]) : [];
    }

    public function crearCuenta(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_cuentas', $idUsuario, $datos);
    }

    public function actualizarCuenta(int $id, int $idUsuario, array $datos): bool
    {
        return $this->actualizar('mf_cuentas', $id, $idUsuario, $datos);
    }

    public function eliminarCuenta(int $id, int $idUsuario): bool
    {
        return $this->eliminar('mf_cuentas', $id, $idUsuario);
    }

    public function ultimoMovimiento(int $idUsuario): int
    {
        return (int) $this->fila('SELECT COALESCE(MAX(id), 0) AS m FROM mf_movimientos WHERE id_usuario = :u', [':u' => $idUsuario])['m'];
    }

    /**
     * Lo que entró menos lo que salió desde que dijo sus saldos. Comprar con tarjeta no saca dinero; pagarla, sí.
     * Lo enlazado de ese mismo día se da por incluido en el saldo. Va con IVA aunque lo vea sin IVA: es lo que llegó al banco.
     */
    public function movidoDesde(int $idUsuario, string $fecha, int $ultimoMov): float
    {
        return (float) $this->fila("SELECT COALESCE(SUM(CASE WHEN m.tipo = 'ingreso' THEN m.total WHEN m.tipo = 'pago' OR m.id_deuda IS NULL THEN -m.total ELSE 0 END), 0) AS v
                                      FROM {$this->origen()} WHERE m.fecha > :f OR (m.fecha = :f2 AND m.origen IS NULL AND m.id > :m)",
            [':u' => $idUsuario, ':f' => $fecha, ':f2' => $fecha, ':m' => $ultimoMov])['v'];
    }

    /** Ahorros para emergencias; null = no lo ha dicho. */
    public function reserva(int $idUsuario): ?float
    {
        if ($this->conCuentas()) {
            $a = array_filter($this->cuentas($idUsuario), static fn (array $c): bool => $c['uso'] === 'ahorro');
            return $a ? round(array_sum(array_column($a, 'saldo')), 2) : null;
        }
        $r = $this->fila('SELECT reserva FROM mf_perfil WHERE id_usuario = :u AND eliminado = false', [':u' => $idUsuario]);
        return isset($r['reserva']) ? (float) $r['reserva'] : null;
    }

    public function guardarReserva(int $idUsuario, ?float $reserva): int
    {
        return $this->guardarPerfil($idUsuario, ['reserva' => $reserva]);
    }

    /** Contar las ventas y compras enlazadas con IVA. */
    public function guardarConIva(int $idUsuario, bool $conIva): int
    {
        return $this->guardarPerfil($idUsuario, ['con_iva' => $conIva ? 'true' : 'false']);
    }

    private function guardarPerfil(int $idUsuario, array $datos): int
    {
        $r = $this->fila('SELECT id FROM mf_perfil WHERE id_usuario = :u AND eliminado = false', [':u' => $idUsuario]);
        if ($r) {
            $this->actualizar('mf_perfil', (int) $r['id'], $idUsuario, $datos);
            return (int) $r['id'];
        }
        return $this->insertar('mf_perfil', $idUsuario, $datos);
    }

    // ─── Recordatorios ─────────────────────────────────────────────────────

    /** ¿Ya se aplicó database/2026-12-30_mis_finanzas_recordatorios.sql? */
    public function conRecordatorios(): bool
    {
        return $this->tablaExiste('mf_recordatorios');
    }

    /** Los pendientes. «avisa» = ya se debe mostrar en los avisos de hoy. */
    public function recordatorios(int $idUsuario, string $hoy): array
    {
        return $this->filas("SELECT id, tipo, titulo, a_quien, monto, fecha, repite, anticipacion, recordar_desde, id_categoria,
                                    COALESCE(recordar_desde, fecha - anticipacion) <= :hoy AS avisa
                               FROM mf_recordatorios
                              WHERE id_usuario = :u AND eliminado = false AND estado = 'pendiente'
                              ORDER BY fecha, id", [':u' => $idUsuario, ':hoy' => $hoy]);
    }

    public function recordatorio(int $id, int $idUsuario): ?array
    {
        return $this->fila("SELECT id, tipo, titulo, a_quien, monto, fecha, dia, repite, anticipacion, recordar_desde, id_categoria
                              FROM mf_recordatorios
                             WHERE id = :id AND id_usuario = :u AND eliminado = false AND estado = 'pendiente'", [':id' => $id, ':u' => $idUsuario]);
    }

    public function crearRecordatorio(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_recordatorios', $idUsuario, $datos);
    }

    public function actualizarRecordatorio(int $id, int $idUsuario, array $datos): bool
    {
        return $this->actualizar('mf_recordatorios', $id, $idUsuario, $datos);
    }

    public function eliminarRecordatorio(int $id, int $idUsuario): bool
    {
        return $this->eliminar('mf_recordatorios', $id, $idUsuario);
    }

    /** ¿Tiene algo que pueda generar un aviso? Evita calcular la situación de quien no usa el módulo. */
    public function usaAvisos(int $idUsuario): bool
    {
        $partes = [];
        foreach (['mf_fijos', 'mf_deudas', 'mf_enlaces', 'mf_recordatorios'] as $t) {
            if ($this->tablaExiste($t)) {
                $partes[] = "EXISTS (SELECT 1 FROM {$t} WHERE id_usuario = :u AND eliminado = false)";
            }
        }
        // :u se repite: un solo valor en una subconsulta evita los marcadores repetidos de PDO.
        $sql = 'SELECT (' . str_replace(':u', 'q.u', implode(' OR ', $partes)) . ') AS usa FROM (SELECT CAST(:u AS int) AS u) q';
        return $partes !== [] && !empty($this->fila($sql, [':u' => $idUsuario])['usa']);
    }

    /** Correo del usuario y si pidió el aviso diario. */
    public function avisoCorreo(int $idUsuario): array
    {
        $r = $this->fila('SELECT u.mail, COALESCE(p.avisar_correo, false) AS activo FROM usuarios u
                              LEFT JOIN mf_perfil p ON p.id_usuario = u.id AND p.eliminado = false WHERE u.id = :u', [':u' => $idUsuario]);
        return ['correo' => trim((string) ($r['mail'] ?? '')), 'activo' => !empty($r['activo'])];
    }

    /** Al activarlo se da por revisado el día: el primer correo sale al día siguiente. */
    public function guardarAvisoCorreo(int $idUsuario, bool $activo, string $hoy): int
    {
        return $this->guardarPerfil($idUsuario, ['avisar_correo' => $activo ? 'true' : 'false', 'correo_ultimo' => $hoy]);
    }

    /**
     * Aparta a quienes les toca el correo de hoy y los marca como revisados en la misma sentencia, así
     * ninguno recibe dos aunque el cron se cruce o falle el envío.
     *
     * @return array<int, array{id_usuario:int, mail:string, nombre:string, nivel:int}>
     */
    public function apartarCorreosDelDia(string $hoy): array
    {
        return $this->filas("UPDATE mf_perfil p SET correo_ultimo = :hoy
                                FROM usuarios u
                               WHERE u.id = p.id_usuario AND u.eliminado = false AND u.estado = 1
                                 AND p.eliminado = false AND p.avisar_correo = true
                                 AND (p.correo_ultimo IS NULL OR p.correo_ultimo < :hoy2)
                           RETURNING p.id_usuario, u.mail, u.nombre, u.nivel", [':hoy' => $hoy, ':hoy2' => $hoy]);
    }

    /** Generales + propias del usuario. */
    /** ¿Ya se aplicó database/2026-12-31_mis_finanzas_categorias.sql? */
    public function conCategorias(): bool
    {
        return $this->tablaExiste('mf_categorias_ajustes');
    }

    /** Las categorías como las ve la persona: las generales con sus cambios y las propias. Se usa como tabla. */
    private function sqlCategorias(int $idUsuario): string
    {
        $cols = 'k.id, k.id_usuario, k.codigo, k.tipo, k.icono, k.orden, k.nombre AS original, k.clase AS clase_original';
        return $this->conCategorias()
            ? "(SELECT {$cols}, COALESCE(j.nombre, k.nombre) AS nombre, COALESCE(j.clase, k.clase) AS clase, COALESCE(j.oculta, false) AS oculta
                  FROM mf_categorias k LEFT JOIN mf_categorias_ajustes j ON j.id_categoria = k.id AND j.id_usuario = {$idUsuario} AND j.eliminado = false
                 WHERE (k.id_usuario IS NULL OR k.id_usuario = {$idUsuario}) AND k.eliminado = false)"
            : "(SELECT {$cols}, k.nombre, k.clase, false AS oculta
                  FROM mf_categorias k WHERE (k.id_usuario IS NULL OR k.id_usuario = {$idUsuario}) AND k.eliminado = false)";
    }

    public function categorias(int $idUsuario): array
    {
        return $this->filas('SELECT c.id, c.codigo, c.tipo, c.clase, c.nombre, c.icono, c.oculta, c.original, (c.id_usuario IS NOT NULL) AS propia
                               FROM ' . $this->sqlCategorias($idUsuario) . ' c ORDER BY c.tipo, c.orden, c.nombre', []);
    }

    /** Guarda los cambios de la persona: en su propia categoría, o aparte si es una general. */
    public function guardarCategoria(int $idUsuario, array $c, string $nombre, ?string $clase, bool $oculta): void
    {
        if ($c['propia']) {
            $this->actualizar('mf_categorias', (int) $c['id'], $idUsuario, ['nombre' => $nombre, 'clase' => $clase]);
        }
        $st = $this->db->prepare('INSERT INTO mf_categorias_ajustes (id_usuario, id_categoria, nombre, clase, oculta, created_by)
                                   SELECT :u, k.id, CASE WHEN k.id_usuario IS NULL THEN NULLIF(CAST(:n AS varchar), k.nombre) END,
                                          CASE WHEN k.id_usuario IS NULL THEN NULLIF(CAST(:c AS varchar), k.clase) END, CAST(:o AS boolean), :u2
                                     FROM mf_categorias k WHERE k.id = :id
                                   ON CONFLICT (id_usuario, id_categoria) WHERE eliminado = false
                                   DO UPDATE SET nombre = EXCLUDED.nombre, clase = EXCLUDED.clase, oculta = EXCLUDED.oculta,
                                                 updated_at = CURRENT_TIMESTAMP, updated_by = EXCLUDED.created_by');
        $st->execute([':u' => $idUsuario, ':n' => $nombre, ':c' => $clase, ':o' => $oculta ? 't' : 'f', ':u2' => $idUsuario, ':id' => (int) $c['id']]);
    }

    public function categoria(int $id, int $idUsuario): ?array
    {
        return $this->fila('SELECT c.id, c.codigo, c.tipo, c.clase, c.nombre FROM ' . $this->sqlCategorias($idUsuario) . ' c WHERE c.id = :id', [':id' => $id]);
    }

    public function categoriaPorNombre(string $tipo, string $nombre, int $idUsuario): ?array
    {
        return $this->fila('SELECT c.id, c.nombre, c.clase, c.oculta, (c.id_usuario IS NOT NULL) AS propia FROM ' . $this->sqlCategorias($idUsuario) . ' c
                             WHERE c.tipo = :t AND lower(c.nombre) = lower(:n) LIMIT 1', [':t' => $tipo, ':n' => $nombre]);
    }

    public function crearCategoria(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_categorias', $idUsuario, $datos);
    }

    // ─── Movimientos ───────────────────────────────────────────────────────

    public function usarEnlazados(string $sql): void
    {
        $this->enlazados = $sql;
    }

    /** Lo anotado por la persona (:u) más lo enlazado, con las mismas columnas. Se usa como tabla «m». */
    private function origen(): string
    {
        $propios = "SELECT id, tipo, id_categoria, id_fijo, id_deuda, fecha, periodo, monto, capital, interes, descripcion,
                           NULL::varchar AS origen, NULL::varchar AS documento, NULL::int AS id_documento, NULL::int AS id_empresa, NULL::varchar AS empresa, false AS estable, monto AS total
                      FROM mf_movimientos WHERE id_usuario = :u AND eliminado = false";
        return '(' . $propios . ($this->enlazados !== '' ? " UNION ALL {$this->enlazados}" : '') . ') m';
    }

    /** Fecha del primer documento enlazado que cuenta, o null. */
    public function inicioEnlazado(): ?string
    {
        return $this->enlazados === '' ? null : ($this->fila("SELECT MIN(z.fecha) AS f FROM ({$this->enlazados}) z", [])['f'] ?? null);
    }

    public function movimiento(int $id, int $idUsuario): ?array
    {
        return $this->fila('SELECT id, tipo, id_categoria, id_fijo, id_deuda, fecha, periodo, monto, capital, interes, descripcion
                              FROM mf_movimientos WHERE id = :id AND id_usuario = :u AND eliminado = false', [':id' => $id, ':u' => $idUsuario]);
    }

    public function crearMovimiento(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_movimientos', $idUsuario, $datos);
    }

    public function actualizarMovimiento(int $id, int $idUsuario, array $datos): bool
    {
        return $this->actualizar('mf_movimientos', $id, $idUsuario, $datos);
    }

    public function eliminarMovimiento(int $id, int $idUsuario): bool
    {
        return $this->eliminar('mf_movimientos', $id, $idUsuario);
    }

    /** Fecha del primer registro, o null si no hay ninguno. */
    public function inicio(int $idUsuario): ?string
    {
        $r = $this->fila('SELECT MIN(fecha) AS f FROM mf_movimientos WHERE id_usuario = :u AND eliminado = false', [':u' => $idUsuario]);
        return $r['f'] ?? null;
    }

    /** Movimientos de los meses desde $periodo ('YYYY-MM'), para los cálculos. */
    public function movimientosDesde(int $idUsuario, string $periodo): array
    {
        return $this->filas("SELECT m.id, m.tipo, m.id_categoria, m.id_fijo, m.id_deuda, m.fecha, to_char(m.periodo, 'YYYY-MM') AS periodo,
                                    m.monto, m.descripcion, d.tipo AS deuda_tipo, m.origen, m.estable
                               FROM {$this->origen()}
                               LEFT JOIN mf_deudas d ON d.id = m.id_deuda
                              WHERE m.periodo >= :p",
            [':u' => $idUsuario, ':p' => $periodo . '-01']);
    }

    /** Compras y pagos de cada tarjeta por mes, de toda la historia (también de tarjetas eliminadas). */
    public function movimientosTarjetas(int $idUsuario): array
    {
        return $this->filas("SELECT m.id_deuda, m.tipo, to_char(m.periodo, 'YYYY-MM') AS periodo, SUM(m.monto) AS monto
                               FROM mf_movimientos m
                               JOIN mf_deudas d ON d.id = m.id_deuda AND d.tipo = 'tarjeta'
                              WHERE m.id_usuario = :u AND m.eliminado = false
                              GROUP BY 1, 2, 3", [':u' => $idUsuario]);
    }

    /** @return array{0:string, 1:array} WHERE y parámetros del listado */
    private function whereListado(int $idUsuario, string $buscar, string $mes, string $tipo): array
    {
        $where = 'WHERE true';
        $p = [':u' => $idUsuario];
        if ($mes !== '') {
            $where .= ' AND m.periodo = :mes';
            $p[':mes'] = $mes . '-01';
        } else {
            $where .= ' AND NOT (m.monto = 0 AND m.periodo > m.fecha)';   // «ese mes no» de un mes futuro
        }
        if ($tipo !== '') {
            $where .= ' AND m.tipo = :tipo_mov';
            $p[':tipo_mov'] = $tipo;
        }
        $parsed = FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $cond = FiltrosBusqueda::condicionTexto(['c.nombre', 'd.nombre', 'm.descripcion', 'm.empresa'], $parsed['texto_libre'], $p, 'libre');
            $where .= $cond !== '' ? ' AND ' . $cond : '';
        }
        FiltrosBusqueda::aplicarFiltros($where, $p, $parsed['filtros'], [
            'texto'    => ['categoria' => 'c.nombre', 'descripcion' => 'm.descripcion', 'deuda' => 'd.nombre', 'tarjeta' => 'd.nombre', 'proviene' => self::SQL_PROVIENE],
            'exacto'   => ['tipo' => 'm.tipo'],
            'fecha'    => ['fecha' => 'm.fecha'],
            'numerico' => ['monto' => 'm.monto'],
        ]);
        return [$where, $p];
    }

    /** @param int $porPagina 0 = todos (exportaciones) */
    public function listado(int $idUsuario, string $buscar, string $mes, string $tipo, array $orden, int $pagina, int $porPagina): array
    {
        [$where, $p] = $this->whereListado($idUsuario, $buscar, $mes, $tipo);
        $desde = 'FROM ' . $this->origen() . '
                  LEFT JOIN ' . $this->sqlCategorias($idUsuario) . ' c ON c.id = m.id_categoria
                  LEFT JOIN mf_deudas d ON d.id = m.id_deuda ' . $where;
        $tot = $this->fila("SELECT COUNT(*) AS n,
                                   COALESCE(SUM(m.monto) FILTER (WHERE m.tipo = 'ingreso'), 0) AS ingresos,
                                   COALESCE(SUM(m.monto) FILTER (WHERE m.tipo = 'gasto'), 0) AS gastos,
                                   COALESCE(SUM(m.monto) FILTER (WHERE m.tipo = 'pago'), 0) AS pagos {$desde}", $p);
        $orderBy = OrdenListado::clausula($orden, self::MAPA_ORDEN, 'm.fecha', 'm.id DESC');
        $limite = $porPagina > 0 ? ' LIMIT ' . $porPagina . ' OFFSET ' . max(0, ($pagina - 1) * $porPagina) : '';
        $rows = $this->filas("SELECT m.id, m.tipo, m.id_categoria, m.id_fijo, m.id_deuda, m.fecha, m.monto, m.capital, m.interes, m.descripcion,
                                     m.origen, m.documento, m.id_documento, m.id_empresa, m.empresa, m.estable, " . self::SQL_PROVIENE . " AS proviene,
                                     COALESCE(c.nombre, d.nombre) AS categoria, c.icono,
                                     CASE WHEN m.tipo = 'gasto' THEN d.nombre END AS tarjeta {$desde} {$orderBy}{$limite}", $p);
        return ['rows' => $rows, 'total' => (int) $tot['n'], 'ingresos' => (float) $tot['ingresos'], 'gastos' => (float) $tot['gastos'], 'pagos' => (float) $tot['pagos']];
    }

    /** Meses con movimientos, para el filtro. */
    public function meses(int $idUsuario): array
    {
        return array_column($this->filas("SELECT DISTINCT to_char(m.periodo, 'YYYY-MM') AS m FROM {$this->origen()} WHERE NOT (m.monto = 0 AND m.periodo > m.fecha) ORDER BY 1 DESC LIMIT 36", [':u' => $idUsuario]), 'm');
    }

    // ─── Fijos ─────────────────────────────────────────────────────────────

    private function sqlFijo(int $idUsuario): string
    {
        return "SELECT f.id, f.tipo, f.id_categoria, f.id_deuda, f.descripcion, f.monto, f.dia,
                                     to_char(f.desde, 'YYYY-MM') AS desde, to_char(f.hasta, 'YYYY-MM') AS hasta,
                                     c.nombre AS categoria, c.icono, c.clase, d.nombre AS tarjeta,
                                     (SELECT count(*) FROM mf_movimientos mm WHERE mm.id_fijo = f.id AND mm.id_usuario = f.id_usuario AND mm.eliminado = false AND mm.monto > 0) AS registrados
                                FROM mf_fijos f
                                JOIN {$this->sqlCategorias($idUsuario)} c ON c.id = f.id_categoria
                                LEFT JOIN mf_deudas d ON d.id = f.id_deuda
                               WHERE f.id_usuario = :u AND f.eliminado = false";
    }

    public function fijos(int $idUsuario): array
    {
        return $this->filas($this->sqlFijo($idUsuario) . ' ORDER BY f.tipo DESC, f.dia, f.id', [':u' => $idUsuario]);
    }

    public function fijo(int $id, int $idUsuario): ?array
    {
        return $this->fila($this->sqlFijo($idUsuario) . ' AND f.id = :id', [':u' => $idUsuario, ':id' => $id]);
    }

    public function crearFijo(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_fijos', $idUsuario, $datos);
    }

    public function actualizarFijo(int $id, int $idUsuario, array $datos): bool
    {
        return $this->actualizar('mf_fijos', $id, $idUsuario, $datos);
    }

    public function eliminarFijo(int $id, int $idUsuario): bool
    {
        return $this->eliminar('mf_fijos', $id, $idUsuario);
    }

    /** @return array<int, float> lo registrado de cada fijo en ese mes; 0 = «este mes no» */
    public function fijosDelMes(int $idUsuario, string $periodo): array
    {
        return array_map('floatval', array_column($this->filas('SELECT id_fijo, SUM(monto) AS monto FROM mf_movimientos
             WHERE id_usuario = :u AND periodo = :p AND id_fijo IS NOT NULL AND eliminado = false GROUP BY id_fijo', [':u' => $idUsuario, ':p' => $periodo . '-01']), 'monto', 'id_fijo'));
    }

    /** Al eliminar un fijo: sus registros se eliminan también, o quedan sueltos. Los «este mes no» siempre se van. */
    public function soltarMovimientosDeFijo(int $idFijo, int $idUsuario, bool $eliminar): void
    {
        $p = ['usr' => $idUsuario, 'f' => $idFijo, 'u' => $idUsuario];
        $this->db->prepare('UPDATE mf_movimientos SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :usr
                              WHERE id_fijo = :f AND id_usuario = :u AND eliminado = false' . ($eliminar ? '' : ' AND monto = 0'))->execute($p);
        $this->db->prepare('UPDATE mf_movimientos SET id_fijo = NULL, updated_at = CURRENT_TIMESTAMP, updated_by = :usr
                              WHERE id_fijo = :f AND id_usuario = :u AND eliminado = false')->execute($p);
    }

    public function fijoRegistrado(int $idFijo, int $idUsuario, string $periodo): bool
    {
        return (bool) $this->fila('SELECT 1 AS x FROM mf_movimientos WHERE id_fijo = :f AND id_usuario = :u AND periodo = :p AND eliminado = false',
            [':f' => $idFijo, ':u' => $idUsuario, ':p' => $periodo . '-01']);
    }

    // ─── Deudas ────────────────────────────────────────────────────────────

    private const SQL_DEUDA = "SELECT d.id, d.tipo, d.nombre, d.saldo_inicial, d.tasa_anual, d.cuota, d.primer_pago,
                                      to_char(d.created_at, 'YYYY-MM') AS creada,
                                      d.saldo_inicial + COALESCE(s.neto, 0) AS saldo
                                 FROM mf_deudas d
                                 LEFT JOIN (SELECT m.id_deuda, SUM(CASE WHEN m.tipo = 'pago' THEN -m.capital ELSE m.monto END) AS neto
                                              FROM mf_movimientos m
                                             WHERE m.id_usuario = :u2 AND m.eliminado = false AND m.id_deuda IS NOT NULL
                                             GROUP BY m.id_deuda) s ON s.id_deuda = d.id
                                WHERE d.id_usuario = :u AND d.eliminado = false";

    /** ¿Ya está la columna de seguros (2027-01-01_mis_finanzas_seguros.sql)? */
    public function conSeguros(): bool
    {
        return $this->conSeguros ??= (bool) $this->fila("SELECT 1 AS x FROM pg_attribute WHERE attrelid = to_regclass('mf_deudas') AND attname = 'seguros' AND NOT attisdropped", []);
    }

    private ?bool $conSeguros = null;

    private function sqlDeuda(): string
    {
        return str_replace('d.cuota,', 'd.cuota, ' . ($this->conSeguros() ? 'd.seguros' : '0') . ' AS seguros,', self::SQL_DEUDA);
    }

    public function deudas(int $idUsuario): array
    {
        return $this->filas($this->sqlDeuda() . ' ORDER BY d.id', [':u' => $idUsuario, ':u2' => $idUsuario]);
    }

    public function deuda(int $id, int $idUsuario): ?array
    {
        return $this->fila($this->sqlDeuda() . ' AND d.id = :id', [':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function crearDeuda(int $idUsuario, array $datos): int
    {
        return $this->insertar('mf_deudas', $idUsuario, $datos);
    }

    public function actualizarDeuda(int $id, int $idUsuario, array $datos): bool
    {
        return $this->actualizar('mf_deudas', $id, $idUsuario, $datos);
    }

    public function eliminarDeuda(int $id, int $idUsuario): bool
    {
        return $this->eliminar('mf_deudas', $id, $idUsuario);
    }

    /** Meses ya pagados de cada deuda: [id_deuda => ['YYYY-MM' => true]]. */
    public function mesesPagados(int $idUsuario): array
    {
        $out = [];
        foreach ($this->filas("SELECT DISTINCT id_deuda, to_char(periodo, 'YYYY-MM') AS p FROM mf_movimientos
                                WHERE id_usuario = :u AND eliminado = false AND tipo = 'pago'", [':u' => $idUsuario]) as $r) {
            $out[(int) $r['id_deuda']][$r['p']] = true;
        }
        return $out;
    }

    /** ¿Algún gasto fijo vigente se paga con esta tarjeta? */
    public function tarjetaEnFijos(int $idDeuda, int $idUsuario, string $periodo): bool
    {
        return (bool) $this->fila('SELECT 1 AS x FROM mf_fijos WHERE id_deuda = :d AND id_usuario = :u AND eliminado = false
                                      AND (hasta IS NULL OR hasta >= :p) LIMIT 1', [':d' => $idDeuda, ':u' => $idUsuario, ':p' => $periodo . '-01']);
    }
}
