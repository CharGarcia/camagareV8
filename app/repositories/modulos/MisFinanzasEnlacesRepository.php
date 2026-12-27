<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\AbonosVentaSql;
use App\Helpers\AmbienteReporte;
use App\Helpers\FiltrosBusqueda;
use App\Helpers\LiquidacionPagoAnterior;
use App\Helpers\TiposComprobanteCompra;
use App\Helpers\TiposFormaPago;
use App\repositories\BaseRepository;
use PDO;

/**
 * Mis Finanzas — enlaces con ventas, compras y rol de pagos. SOLO LEE esos documentos: nunca los modifica.
 *
 * Una «fuente» es un enlace vigente con sus permisos ya resueltos por MisFinanzasEnlacesService:
 *   id_empresa, empresa, tipo (ventas|compras|rol), modo, alcance, desde, id_empleado, con_iva (cómo quiere ver los valores),
 *   docs => [FACTURA|RECIBO|COMPRA|LIQUIDACION => bool solo_propios]
 * Los enteros y las fechas de las fuentes se interpolan ya tipados: salen de la base, no de la petición.
 */
class MisFinanzasEnlacesRepository extends BaseRepository
{
    private const TIPO_FUENTE = ['FACTURA' => 'ventas', 'RECIBO' => 'ventas', 'COMPRA' => 'compras', 'LIQUIDACION' => 'compras'];

    /** Rubro de la compra personal => categoría general. */
    private const RUBROS = ['vivienda' => 'vivienda', 'salud' => 'salud', 'educacion' => 'educacion', 'alimentacion' => 'mercado', 'vestimenta' => 'ropa', 'turismo' => 'diversion'];

    public function __construct()
    {
        parent::__construct('mf_enlaces');
    }

    /** ¿Ya se aplicó database/2026-12-28_mis_finanzas_enlaces.sql? */
    public function disponible(): bool
    {
        return $this->tablaExiste('mf_vinculos_rol');
    }

    private ?bool $conFijos = null;

    /** ¿Ya se aplicó database/2026-12-29_mis_finanzas_fijos.sql? Sin ella todo sigue igual, sin clientes ni proveedores fijos. */
    public function conFijos(): bool
    {
        return $this->conFijos ??= $this->tablaExiste('mf_enlaces_fijos');
    }

    private ?bool $conOpcionIva = null;

    /** ¿Ya se aplicó database/2027-01-03_mis_finanzas_con_iva.sql? Sin ella todo se cuenta sin IVA, como antes. */
    public function conOpcionIva(): bool
    {
        return $this->conOpcionIva ??= $this->columnaExiste('mf_perfil', 'con_iva');
    }

    /** ¿El usuario quiere sus ventas y compras con IVA? null = todavía no se puede elegir. */
    public function conIva(int $idUsuario): ?bool
    {
        return $this->conOpcionIva() ? !empty($this->filas('SELECT con_iva FROM mf_perfil WHERE id_usuario = :u AND eliminado = false', [':u' => $idUsuario])[0]['con_iva']) : null;
    }

    private function filas(string $sql, array $p = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── Enlaces ───────────────────────────────────────────────────────────

    public function enlaces(int $idUsuario): array
    {
        return $this->filas("SELECT e.id, e.id_empresa, e.tipo, e.modo, e.alcance, to_char(e.desde, 'YYYY-MM-DD') AS desde, e.id_empleado,
                                    COALESCE(NULLIF(emp.nombre_comercial, ''), emp.nombre) AS empresa
                               FROM mf_enlaces e
                               JOIN empresas emp ON emp.id = e.id_empresa AND emp.eliminado = false
                              WHERE e.id_usuario = :u AND e.eliminado = false
                                AND (e.tipo <> 'rol' OR EXISTS (SELECT 1 FROM mf_vinculos_rol v JOIN empleados t ON t.id = v.id_empleado AND t.eliminado = false
                                      WHERE v.id_usuario = e.id_usuario AND v.id_empleado = e.id_empleado AND v.estado = 'aprobado' AND v.eliminado = false))
                              ORDER BY e.id", [':u' => $idUsuario]);
    }

    /** Crea o cambia el enlace; $datos = null lo quita. */
    public function guardarEnlace(int $idUsuario, int $idEmpresa, string $tipo, ?int $idEmpleado, ?array $datos): ?int
    {
        $p = [':u' => $idUsuario, ':e' => $idEmpresa, ':t' => $tipo, ':emp' => $idEmpleado ?? 0];
        $a = $this->filas('SELECT id FROM mf_enlaces WHERE id_usuario = :u AND id_empresa = :e AND tipo = :t AND COALESCE(id_empleado, 0) = :emp AND eliminado = false', $p)[0] ?? null;
        if ($datos === null) {
            if ($a) {
                $this->db->prepare('UPDATE mf_enlaces SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u WHERE id = :id')->execute([':u' => $idUsuario, ':id' => $a['id']]);
            }
            return $a ? (int) $a['id'] : null;
        }
        $d = [':modo' => $datos['modo'], ':alcance' => $datos['alcance'], ':desde' => $datos['desde'], ':u' => $idUsuario];
        if ($a) {
            $this->db->prepare('UPDATE mf_enlaces SET modo = :modo, alcance = :alcance, desde = :desde, updated_at = CURRENT_TIMESTAMP, updated_by = :u WHERE id = :id')->execute($d + [':id' => $a['id']]);
            return (int) $a['id'];
        }
        $st = $this->db->prepare('INSERT INTO mf_enlaces (id_usuario, id_empresa, tipo, modo, alcance, desde, id_empleado, created_by)
                                  VALUES (:u, :e, :t, :modo, :alcance, :desde, :emp, :c) RETURNING id');
        $st->execute($d + [':e' => $idEmpresa, ':t' => $tipo, ':emp' => $idEmpleado, ':c' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    public function marcarDocumento(int $idUsuario, int $idEmpresa, string $documento, int $idDocumento, ?bool $incluido, ?int $idCategoria): int
    {
        $st = $this->db->prepare('INSERT INTO mf_enlaces_documentos (id_usuario, id_empresa, documento, id_documento, incluido, id_categoria, created_by)
                                  VALUES (:u, :e, :d, :id, CAST(:inc AS boolean), CAST(:cat AS integer), :c)
                                  ON CONFLICT (id_usuario, documento, id_documento) WHERE eliminado = false
                                  DO UPDATE SET incluido = COALESCE(EXCLUDED.incluido, mf_enlaces_documentos.incluido),
                                                id_categoria = COALESCE(EXCLUDED.id_categoria, mf_enlaces_documentos.id_categoria),
                                                updated_at = CURRENT_TIMESTAMP, updated_by = EXCLUDED.created_by
                                  RETURNING id');
        $st->execute([':u' => $idUsuario, ':e' => $idEmpresa, ':d' => $documento, ':id' => $idDocumento,
            ':inc' => $incluido === null ? null : ($incluido ? 'true' : 'false'), ':cat' => $idCategoria, ':c' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    // ─── Piezas SQL ────────────────────────────────────────────────────────

    /** Documento del que sale el dinero: tabla, IVA, vigencia y quién lo creó. $a = alias; $conIva = contar el valor completo. */
    private function doc(string $documento, string $a, bool $conIva = false): array
    {
        if ($conIva) {
            return ['factor' => '1'] + $this->doc($documento, $a);
        }
        $iva = "GREATEST(0, {$a}.importe_total - {$a}.total_sin_impuestos - COALESCE({$a}.total_ice, 0) - COALESCE({$a}.propina, 0)";
        $sinIva = "(CASE WHEN {$a}.importe_total > 0 THEN 1 - {$iva}) / {$a}.importe_total ELSE 1 END)";
        $num = "{$a}.establecimiento || '-' || {$a}.punto_emision || '-' || {$a}.secuencial";
        $dias = "{$a}.fecha_emision::date + (" . $this->sqlDiasAcotados("{$a}.dias_credito") . ')::int';
        return match ($documento) {
            'FACTURA' => ['tabla' => 'ventas_cabecera', 'tercero' => "LEFT JOIN clientes t ON t.id = {$a}.id_cliente", 'nombre' => 't.nombre', 'num' => $num,
                'propio' => 'id_usuario', 'factor' => $sinIva, 'vigente' => "LOWER({$a}.estado) NOT IN ('anulado', 'anulada')", 'vence' => $dias],
            'RECIBO' => ['tabla' => 'recibos_venta_cabecera', 'tercero' => "LEFT JOIN clientes t ON t.id = {$a}.id_cliente", 'nombre' => 't.nombre', 'num' => $num,
                'propio' => 'id_usuario', 'factor' => $sinIva, 'vigente' => "LOWER({$a}.estado) NOT IN ('anulado', 'facturado')", 'vence' => $dias],
            'COMPRA' => ['tabla' => 'compras_cabecera', 'tercero' => "LEFT JOIN proveedores t ON t.id = {$a}.id_proveedor", 'nombre' => 't.razon_social',
                'num' => "{$a}.establecimiento_prov || '-' || {$a}.punto_emision_prov || '-' || {$a}.secuencial_prov", 'propio' => 'created_by',
                // El IVA de la compra del negocio se recupera; el de la personal, no.
                'factor' => "(CASE WHEN {$a}.deducible = 'gasto_personal' OR COALESCE({$a}.importe_total, 0) <= 0 THEN 1 ELSE 1 - {$iva} - COALESCE({$a}.otros_rubros_terceros, 0)) / {$a}.importe_total END)",
                'vigente' => TiposComprobanteCompra::sqlCompraVigente("{$a}.estado") . ' AND ' . TiposComprobanteCompra::sqlEsCargo("{$a}.tipo_comprobante"),
                'vence' => $this->venceCompra($a, 'compras_pagos', 'id_compra')],
            'LIQUIDACION' => ['tabla' => 'liquidaciones_cabecera', 'tercero' => "LEFT JOIN proveedores t ON t.id = {$a}.id_proveedor", 'nombre' => 't.razon_social', 'num' => $num,
                'propio' => 'id_usuario', 'factor' => "(CASE WHEN {$a}.importe_total > 0 THEN {$a}.total_sin_impuestos / {$a}.importe_total ELSE 1 END)",
                'vigente' => TiposComprobanteCompra::sqlLiquidacionVigente("{$a}.estado"), 'vence' => $this->venceCompra($a, 'liquidaciones_pagos', 'id_cabecera')],
        };
    }

    /** Mismo criterio que Cuentas por pagar: el mayor plazo de las formas de pago. */
    private function venceCompra(string $a, string $tabla, string $fk): string
    {
        return "{$a}.fecha_emision::date + (" . $this->sqlDiasAcotados("SELECT CASE cp.unidad_tiempo WHEN 'meses' THEN cp.plazo::bigint * 30 WHEN 'anos' THEN cp.plazo::bigint * 365 ELSE cp.plazo END
                  FROM {$tabla} cp WHERE cp.{$fk} = {$a}.id ORDER BY cp.plazo DESC LIMIT 1") . ')::int';
    }

    /** Documentos que el usuario puede ver: su empresa, producción, vigentes y, sin acceso total, los propios. */
    private function whereDoc(array $f, string $documento, array $doc, string $a, int $idUsuario): string
    {
        return "{$a}.id_empresa = " . (int) $f['id_empresa'] . " AND {$a}.eliminado = false AND {$doc['vigente']} AND " . AmbienteReporte::condicion($a)
            . ($f['docs'][$documento] ? " AND {$a}.{$doc['propio']} = {$idUsuario}" : '');
    }

    /** ¿Entra? Manda lo que el usuario marcó (x = mf_enlaces_documentos); luego, si es de un cliente o proveedor fijo (fj); luego, el enlace. */
    private static function incluido(array $f, string $documento, string $a): string
    {
        $auto = $f['modo'] !== 'auto' ? 'false'
            : ($f['alcance'] === 'personal' ? ($documento === 'COMPRA' ? "COALESCE({$a}.deducible = 'gasto_personal', false)" : ($documento === 'LIQUIDACION' ? 'false' : 'true')) : 'true');
        return "COALESCE(x.incluido, fj.id IS NOT NULL OR {$auto})";
    }

    private function joinMarca(string $documento, string $a, int $idUsuario): string
    {
        $tipo = self::TIPO_FUENTE[$documento];
        $fijo = $this->conFijos()
            ? "LEFT JOIN mf_enlaces_fijos fj ON fj.id_usuario = {$idUsuario} AND fj.id_empresa = {$a}.id_empresa AND fj.tipo = '{$tipo}' AND fj.id_tercero = {$a}." . self::tercero($documento) . ' AND fj.eliminado = false '
            : 'LEFT JOIN (SELECT NULL::int AS id, NULL::int AS id_categoria) fj ON false ';
        return $fijo . "LEFT JOIN mf_enlaces_documentos x ON x.id_usuario = {$idUsuario} AND x.documento = '{$documento}' AND x.id_documento = {$a}.id AND x.eliminado = false";
    }

    private static function tercero(string $documento): string
    {
        return self::TIPO_FUENTE[$documento] === 'ventas' ? 'id_cliente' : 'id_proveedor';
    }

    /** @param array<string,int> $cat código => id de las categorías generales */
    private static function categoria(string $documento, string $a, array $cat): string
    {
        if (self::TIPO_FUENTE[$documento] === 'ventas') {
            return "COALESCE(x.id_categoria, fj.id_categoria, {$cat['ventas']})";
        }
        if ($documento === 'LIQUIDACION') {
            return "COALESCE(x.id_categoria, fj.id_categoria, {$cat['negocio']})";
        }
        $casos = '';
        foreach (self::RUBROS as $rubro => $codigo) {
            $casos .= " WHEN '{$rubro}' THEN {$cat[$codigo]}";
        }
        return "COALESCE(x.id_categoria, fj.id_categoria, CASE WHEN {$a}.deducible = 'gasto_personal' THEN (CASE {$a}.rubro_gasto_personal{$casos} ELSE {$cat['otro_gasto']} END) ELSE {$cat['negocio']} END)";
    }

    /** Líneas de ingreso o egreso vigentes, con el dinero real (sin la parte pagada con formas no monetarias). */
    private static function dinero(bool $ingreso, int $idEmpresa, string $desde, string $tipos): string
    {
        [$det, $cab, $pag, $fk, $monto, $forma, $extraD, $extraP] = $ingreso
            ? ['ingresos_detalle', 'ingresos_cabecera', 'ingresos_pagos', 'id_ingreso', 'monto_cobrado', 'id_forma_cobro', '', '']
            : ['egresos_detalle', 'egresos_cabecera', 'egresos_pagos', 'id_egreso', 'monto_pagado', 'id_forma_pago', ' AND d.eliminado = false',
                " AND g.eliminado = false AND COALESCE(g.estado_cheque, 'vigente') <> 'anulado'"];
        return "SELECT d.id, d.tipo_documento, d.id_referencia_documento AS id_doc, c.fecha_emision::date AS fecha,
                       d.{$monto} * (1 - LEAST(1, COALESCE((SELECT SUM(g.monto) FROM {$pag} g JOIN empresa_formas_pago fp ON fp.id = g.{$forma} AND fp.tipo IN (" . TiposFormaPago::noMonetariosSql() . ")
                                                              WHERE g.{$fk} = c.id{$extraP}), 0) / NULLIF(c.monto_total, 0))) AS monto_pleno,
                       d.{$monto} AS monto_linea
                  FROM {$cab} c
                  JOIN {$det} d ON d.{$fk} = c.id AND d.tipo_documento IN ({$tipos}){$extraD}
                 WHERE c.id_empresa = {$idEmpresa} AND c.eliminado = false AND LOWER(COALESCE(c.estado, '')) NOT IN ('anulado', 'en_revision')
                   AND c.fecha_emision >= '{$desde}'";
    }

    /**
     * SELECT con las mismas columnas de mf_movimientos que usan el listado y los cálculos, más el origen.
     * estable = llega todos los meses: el sueldo del rol y los clientes marcados «Contar siempre».
     * total = lo que se movió en el banco, siempre con IVA; monto = lo que cuenta para el usuario.
     * Vacío si no hay nada enlazado.
     */
    public function sqlMovimientos(array $fuentes, int $idUsuario, array $cat): string
    {
        $partes = [];
        foreach ($fuentes as $f) {
            $emp = (int) $f['id_empresa'];
            $desde = date('Y-m-d', strtotime($f['desde']));
            $nombre = $this->db->quote((string) $f['empresa']);
            if ($f['tipo'] === 'rol') {
                $partes[] = $this->sqlRol($emp, (int) $f['id_empleado'], $desde, $nombre, $cat);
                continue;
            }
            foreach (array_keys($f['docs']) as $documento) {
                $d = $this->doc($documento, 'v', !empty($f['con_iva']));
                $ing = $f['tipo'] === 'ventas';
                $partes[] = "SELECT -m0.id AS id, '" . ($ing ? 'ingreso' : 'gasto') . "'::varchar AS tipo, " . self::categoria($documento, 'v', $cat) . " AS id_categoria, NULL::int AS id_fijo, NULL::int AS id_deuda,
                                    m0.fecha, date_trunc('month', m0.fecha)::date AS periodo, ROUND(COALESCE(m0.monto_pleno, m0.monto_linea) * {$d['factor']}, 2) AS monto,
                                    NULL::numeric AS capital, NULL::numeric AS interes, LEFT(COALESCE({$d['nombre']}, '') || ' · ' || {$d['num']}, 200) AS descripcion,
                                    '{$f['tipo']}'::varchar AS origen, '{$documento}'::varchar AS documento, v.id AS id_documento, {$emp} AS id_empresa, {$nombre}::varchar AS empresa, (fj.id IS NOT NULL) AS estable,
                                    ROUND(COALESCE(m0.monto_pleno, m0.monto_linea), 2) AS total
                               FROM (" . self::dinero($ing, $emp, $desde, "'{$documento}'") . ") m0
                               JOIN {$d['tabla']} v ON v.id = m0.id_doc
                               {$d['tercero']}
                               " . $this->joinMarca($documento, 'v', $idUsuario) . '
                              WHERE ' . $this->whereDoc($f, $documento, $d, 'v', $idUsuario) . ' AND ' . self::incluido($f, $documento, 'v');
            }
        }
        return $partes ? 'SELECT * FROM (' . implode("\nUNION ALL\n", $partes) . ') enl WHERE enl.monto > 0' : '';
    }

    /** Lo que la empresa pagó al empleado. PRESTAMO9 (desembolso de un préstamo) no es ingreso. */
    private function sqlRol(int $emp, int $idEmpleado, string $desde, string $nombre, array $cat): string
    {
        $docs = "SELECT 'ROL' AS t, rd.id, 'Rol ' || lower(rc.tipo_rol) || ' ' || lpad(rc.periodo_mes::text, 2, '0') || '-' || rc.periodo_anio AS d
                   FROM rol_detalle rd JOIN rol_cabecera rc ON rc.id = rd.id_rol AND rc.eliminado = false
                  WHERE rd.id_empleado = {$idEmpleado} AND rc.id_empresa = {$emp} AND COALESCE(rc.tipo_ambiente, '2') = '2'
                 UNION ALL SELECT 'DECIMO_TERCERO', x3.id, 'Décimo tercero' FROM decimo_tercero_detalle x3 WHERE x3.id_empleado = {$idEmpleado} AND x3.id_empresa = {$emp}
                 UNION ALL SELECT 'DECIMO_CUARTO', x4.id, 'Décimo cuarto' FROM decimo_cuarto_detalle x4 WHERE x4.id_empleado = {$idEmpleado} AND x4.id_empresa = {$emp}
                 UNION ALL SELECT 'UTILIDADES', xu.id, 'Utilidades' FROM utilidades_detalle xu WHERE xu.id_empleado = {$idEmpleado} AND xu.id_empresa = {$emp}
                 UNION ALL SELECT 'ANTICIPO', n.id, CASE WHEN n.tipo_codigo::text = '15' THEN 'Quincena' ELSE 'Anticipo de sueldo' END
                   FROM novedades n WHERE n.id_empleado = {$idEmpleado} AND n.id_empresa = {$emp} AND n.tipo_codigo::text IN ('3', '15') AND n.eliminado = false AND COALESCE(n.tipo_ambiente, '2') = '2'";
        return "SELECT -m0.id AS id, 'ingreso'::varchar AS tipo, {$cat['sueldo']} AS id_categoria, NULL::int AS id_fijo, NULL::int AS id_deuda, m0.fecha, date_trunc('month', m0.fecha)::date AS periodo,
                       ROUND(COALESCE(m0.monto_pleno, m0.monto_linea), 2) AS monto, NULL::numeric AS capital, NULL::numeric AS interes, LEFT(s.d || ' · ' || {$nombre}, 200) AS descripcion,
                       'rol'::varchar AS origen, s.t::varchar AS documento, s.id AS id_documento, {$emp} AS id_empresa, {$nombre}::varchar AS empresa, (s.t IN ('ROL', 'ANTICIPO')) AS estable, ROUND(COALESCE(m0.monto_pleno, m0.monto_linea), 2) AS total
                  FROM (" . self::dinero(false, $emp, $desde, "'ROL','DECIMO_TERCERO','DECIMO_CUARTO','UTILIDADES','ANTICIPO'") . ") m0
                  JOIN ({$docs}) s ON s.t = m0.tipo_documento AND s.id = m0.id_doc";
    }

    /** Lo que falta por descontar de los préstamos que la empresa dio al empleado, desde el período indicado. */
    public function prestamosEmpresa(int $idEmpresa, int $idEmpleado, string $periodo): float
    {
        [$a, $m] = array_map('intval', explode('-', $periodo));
        return (float) ($this->filas("SELECT COALESCE(SUM(q.valor), 0) AS v FROM prestamos_empleado_cuotas q
                                        JOIN prestamos_empleado p ON p.id = q.id_prestamo AND p.eliminado = false
                                       WHERE p.id_empleado = :t AND p.id_empresa = :e AND q.eliminado = false AND q.cobrada_fuera = false AND LOWER(COALESCE(p.estado, '')) <> 'anulado'
                                         AND COALESCE(p.tipo_ambiente, '2') = '2' AND q.periodo_anio * 12 + q.periodo_mes >= :p",
            [':t' => $idEmpleado, ':e' => $idEmpresa, ':p' => $a * 12 + $m])[0]['v'] ?? 0);
    }

    // ─── Pendientes: por cobrar y por pagar ────────────────────────────────

    /**
     * Documentos enlazados con saldo, emitidos desde la fecha del enlace. Mismo saldo que Cuentas por
     * cobrar y Cuentas por pagar; «neto» es la parte que cuenta para el usuario (sin IVA, salvo que el usuario pida verlo con IVA).
     */
    public function pendientes(array $f, int $idUsuario, array $cat): array
    {
        $out = [];
        $emp = (int) $f['id_empresa'];
        $desde = date('Y-m-d', strtotime($f['desde']));
        foreach (array_keys($f['docs'] ?? []) as $documento) {
            $d = $this->doc($documento, 'v', !empty($f['con_iva']));
            $where = $this->whereDoc($f, $documento, $d, 'v', $idUsuario) . ' AND ' . self::incluido($f, $documento, 'v') . " AND v.fecha_emision >= '{$desde}'";
            $extraCol = match ($documento) {
                'FACTURA' => ', v.id_empresa, ' . AbonosVentaSql::numFactura('v') . ' AS num_norm',
                'COMPRA'  => ", v.id_proveedor, CONCAT(v.establecimiento_prov, '-', v.punto_emision_prov, '-', v.secuencial_prov) AS numero, COALESCE(v.total_terceros, 0) AS terceros",
                'LIQUIDACION' => ', ' . LiquidacionPagoAnterior::flag('v') . ' AS pagada_antes',
                default => '',
            };
            // Un borrador todavía no es un cobro esperado.
            $where .= $documento === 'FACTURA' ? " AND LOWER(v.estado) <> 'borrador'" : '';
            $ing = $f['tipo'] === 'ventas';
            $pagado = $ing
                ? "SELECT i.id_referencia_documento AS id, SUM(CASE WHEN i.tipo_documento = '" . AbonosVentaSql::TIPO_TRASLADO_SALDO_FAVOR . "' THEN -i.monto_cobrado ELSE i.monto_cobrado END) AS v
                     FROM docs JOIN ingresos_detalle i ON i.id_referencia_documento = docs.id AND i.tipo_documento IN (" . ($documento === 'FACTURA' ? "'FACTURA', '" . AbonosVentaSql::TIPO_TRASLADO_SALDO_FAVOR . "'" : "'RECIBO'") . ")
                     JOIN ingresos_cabecera c ON c.id = i.id_ingreso AND c.id_empresa = {$emp} AND c.eliminado = false AND c.estado <> 'anulado' GROUP BY 1"
                : "SELECT i.id_referencia_documento AS id, SUM(i.monto_pagado) AS v
                     FROM docs JOIN egresos_detalle i ON i.id_referencia_documento = docs.id AND i.tipo_documento = '{$documento}' AND i.eliminado = false
                     JOIN egresos_cabecera c ON c.id = i.id_egreso AND c.id_empresa = {$emp} AND c.eliminado = false AND c.estado <> 'anulado' GROUP BY 1";
            $retCompra = "r.eliminado = false AND r.id_empresa = {$emp} AND UPPER(r.estado) NOT IN ('ANULADO', 'ANULADA', 'BORRADOR', 'PENDIENTE')";
            $prod = AmbienteReporte::literal();
            [$ctes, $joins, $ajuste] = match ($documento) {
                'FACTURA' => [
                    ', ret AS (' . AbonosVentaSql::cteRetenidoDeDocumentos('docs', (string) $emp) . '), nc AS (' . AbonosVentaSql::cteNotasDeDocumentos('notas_credito_cabecera', 'total_nc', 'docs', "AND (n.tipo_ambiente = {$prod} OR n.tipo_ambiente IS NULL)")
                        . '), nd AS (' . AbonosVentaSql::cteNotasDeDocumentos('nota_debito_cabecera', 'total_nd', 'docs', "AND (n.tipo_ambiente = {$prod} OR n.tipo_ambiente IS NULL)") . ')',
                    'LEFT JOIN ret ON ret.id_venta = docs.id LEFT JOIN nc ON nc.id_venta = docs.id LEFT JOIN nd ON nd.id_venta = docs.id',
                    '- COALESCE(ret.total_retenido, 0) - COALESCE(nc.total_nc, 0) + COALESCE(nd.total_nd, 0)'],
                'COMPRA' => [
                    ", ret AS (SELECT r.id_compra AS id, SUM(r.total_retenido) AS v FROM docs JOIN retencion_compra_cabecera r ON r.id_compra = docs.id AND {$retCompra} GROUP BY 1),
                       notas AS (SELECT docs.id, SUM(CASE WHEN n.tipo_comprobante = '04' THEN -n.importe_total ELSE n.importe_total END) AS v
                                   FROM docs JOIN compras_cabecera n ON n.id_empresa = {$emp} AND n.id_proveedor = docs.id_proveedor AND n.documento_modificado = docs.numero
                                        AND n.tipo_comprobante IN ('04', '05') AND n.eliminado = false GROUP BY 1)",
                    'LEFT JOIN ret ON ret.id = docs.id LEFT JOIN notas ON notas.id = docs.id', '- COALESCE(ret.v, 0) + COALESCE(notas.v, 0) + docs.terceros'],
                'LIQUIDACION' => [", ret AS (SELECT r.id_liquidacion AS id, SUM(r.total_retenido) AS v FROM docs JOIN retencion_compra_cabecera r ON r.id_liquidacion = docs.id AND {$retCompra} GROUP BY 1)",
                    'LEFT JOIN ret ON ret.id = docs.id', '- COALESCE(ret.v, 0)'],
                default => ['', '', ''],
            };
            $filtro = $documento === 'LIQUIDACION' ? ' AND NOT q.pagada_antes' : '';
            $sql = "WITH docs AS MATERIALIZED (
                        SELECT v.id, v.importe_total, {$d['factor']} AS factor, {$d['vence']} AS vence, " . self::categoria($documento, 'v', $cat) . " AS id_categoria,
                               COALESCE({$d['nombre']}, '') AS nombre, {$d['num']} AS num, (fj.id IS NOT NULL) AS fijo{$extraCol}
                          FROM {$d['tabla']} v {$d['tercero']} " . $this->joinMarca($documento, 'v', $idUsuario) . "
                         WHERE {$where}
                    ), pag AS ({$pagado}){$ctes}
                    SELECT * FROM (
                        SELECT docs.id, docs.nombre, docs.num, docs.fijo, to_char(docs.vence, 'YYYY-MM-DD') AS vence, docs.id_categoria" . ($documento === 'LIQUIDACION' ? ', docs.pagada_antes' : '') . ",
                               ROUND(docs.importe_total - COALESCE(pag.v, 0) {$ajuste}, 2) AS saldo,
                               ROUND((docs.importe_total - COALESCE(pag.v, 0) {$ajuste}) * docs.factor, 2) AS neto
                          FROM docs LEFT JOIN pag ON pag.id = docs.id {$joins}
                    ) q WHERE q.saldo > 0.01{$filtro} ORDER BY q.vence";
            foreach ($this->filas($sql) as $r) {
                $out[] = ['documento' => $documento, 'id' => (int) $r['id'], 'nombre' => $r['nombre'], 'numero' => $r['num'], 'vence' => $r['vence'],
                    'id_categoria' => (int) $r['id_categoria'], 'saldo' => (float) $r['saldo'], 'neto' => (float) $r['neto'], 'fijo' => in_array($r['fijo'], [true, 't', 1, '1'], true), 'empresa' => $f['empresa'], 'id_empresa' => $emp];
            }
        }
        return $out;
    }

    // ─── Elegir documentos ─────────────────────────────────────────────────

    /** Los que el usuario puede ver, desde 12 meses antes del enlace, con lo que hoy cuenta. '' si no hay ninguno que mirar. */
    private function sqlDocumentos(array $f, int $idUsuario, array $cat, ?string $documento = null, ?int $id = null): string
    {
        $partes = [];
        $desde = date('Y-m-d', strtotime($f['desde'] . ' -12 months'));
        foreach (array_keys($f['docs']) as $doc) {
            if ($documento !== null && $doc !== $documento) {
                continue;
            }
            $d = $this->doc($doc, 'v');
            $partes[] = "SELECT '{$doc}' AS documento, v.id, v.fecha_emision::date AS fecha, {$d['num']} AS numero, COALESCE({$d['nombre']}, '') AS nombre, v.importe_total AS total,
                                v." . self::tercero($doc) . ' AS id_tercero, (fj.id IS NOT NULL) AS fijo, ' . self::incluido($f, $doc, 'v') . ' AS incluido, ' . self::categoria($doc, 'v', $cat) . " AS id_categoria
                           FROM {$d['tabla']} v {$d['tercero']} " . $this->joinMarca($doc, 'v', $idUsuario) . '
                          WHERE ' . $this->whereDoc($f, $doc, $d, 'v', $idUsuario) . ($id !== null ? ' AND v.id = ' . $id : " AND v.fecha_emision >= '{$desde}'");
        }
        return implode(' UNION ALL ', $partes);
    }

    /** Solo los emitidos en ese mes (AAAA-MM). */
    private static function delMes(string $mes, array &$p): string
    {
        $p[':m1'] = $p[':m2'] = $mes . '-01';
        return "q.fecha >= CAST(:m1 AS date) AND q.fecha < CAST(:m2 AS date) + INTERVAL '1 month'";
    }

    /**
     * Documentos de una fuente para incluir, excluir o cambiar de categoría. Con $id, solo ese (valida el acceso).
     * @param string $mes AAAA-MM o '' = todos
     */
    public function documentos(array $f, int $idUsuario, array $cat, string $buscar, ?string $documento = null, ?int $id = null, string $mes = ''): array
    {
        $sql = $this->sqlDocumentos($f, $idUsuario, $cat, $documento, $id);
        if ($sql === '') {
            return [];
        }
        $p = [];
        $cond = array_filter([$mes !== '' ? self::delMes($mes, $p) : '',
            trim($buscar) !== '' ? FiltrosBusqueda::condicionTexto(['q.nombre', 'q.numero'], trim($buscar), $p, 'doc') : '']);
        $rows = $this->filas('SELECT q.* FROM (' . $sql . ') q' . ($cond ? ' WHERE ' . implode(' AND ', $cond) : '') . ' ORDER BY q.fecha DESC, q.id DESC LIMIT ' . ($mes !== '' ? 300 : 60), $p);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'total' => (float) $r['total'], 'id_categoria' => (int) $r['id_categoria'],
            'id_tercero' => (int) $r['id_tercero'], 'fijo' => in_array($r['fijo'], [true, 't', 1, '1'], true), 'incluido' => in_array($r['incluido'], [true, 't', 1, '1'], true)] + $r, $rows);
    }

    /** @return list<array{mes:string, n:int, marcados:int, total:float, contado:float}> por mes de emisión, el más reciente primero */
    public function mesesDocumentos(array $f, int $idUsuario, array $cat): array
    {
        $sql = $this->sqlDocumentos($f, $idUsuario, $cat);
        $rows = $sql === '' ? [] : $this->filas("SELECT to_char(q.fecha, 'YYYY-MM') AS mes, COUNT(*) AS n, COUNT(*) FILTER (WHERE q.incluido) AS marcados,
                                                          COALESCE(SUM(q.total), 0) AS total, COALESCE(SUM(q.total) FILTER (WHERE q.incluido), 0) AS contado
                                                     FROM ({$sql}) q GROUP BY 1 ORDER BY 1 DESC");
        return array_map(static fn (array $r): array => ['mes' => $r['mes'], 'n' => (int) $r['n'], 'marcados' => (int) $r['marcados'],
            'total' => (float) $r['total'], 'contado' => (float) $r['contado']], $rows);
    }

    /** Incluye o excluye de una vez los documentos de un mes. Conserva la categoría elegida. Devuelve cuántos cambiaron. */
    public function marcarMes(array $f, int $idUsuario, array $cat, string $mes, bool $incluido): int
    {
        $sql = $this->sqlDocumentos($f, $idUsuario, $cat);
        if ($sql === '') {
            return 0;
        }
        $valor = $incluido ? 'true' : 'false';
        $p = [];
        $where = self::delMes($mes, $p);
        $st = $this->db->prepare("INSERT INTO mf_enlaces_documentos (id_usuario, id_empresa, documento, id_documento, incluido, created_by)
                                  SELECT {$idUsuario}, " . (int) $f['id_empresa'] . ", q.documento, q.id, {$valor}, {$idUsuario} FROM ({$sql}) q
                                   WHERE {$where} AND q.incluido <> {$valor}
                                  ON CONFLICT (id_usuario, documento, id_documento) WHERE eliminado = false
                                  DO UPDATE SET incluido = EXCLUDED.incluido, updated_at = CURRENT_TIMESTAMP, updated_by = EXCLUDED.created_by");
        $st->execute($p);
        return $st->rowCount();
    }

    // ─── Clientes y proveedores fijos ──────────────────────────────────────

    /** @return list<array{id:int, nombre:string}> */
    public function fijos(int $idUsuario, int $idEmpresa, string $tipo): array
    {
        if (!$this->conFijos()) {
            return [];
        }
        [$tabla, $col] = $tipo === 'ventas' ? ['clientes', 'nombre'] : ['proveedores', 'razon_social'];
        return $this->filas("SELECT f.id, COALESCE(t.{$col}, '') AS nombre FROM mf_enlaces_fijos f LEFT JOIN {$tabla} t ON t.id = f.id_tercero
                              WHERE f.id_usuario = :u AND f.id_empresa = :e AND f.tipo = :t AND f.eliminado = false ORDER BY 2, 1", [':u' => $idUsuario, ':e' => $idEmpresa, ':t' => $tipo]);
    }

    /** El fijo de ese cliente o proveedor; 0 si no lo es. */
    public function idFijo(int $idUsuario, int $idEmpresa, string $tipo, int $idTercero): int
    {
        return (int) ($this->filas('SELECT id FROM mf_enlaces_fijos WHERE id_usuario = :u AND id_empresa = :e AND tipo = :t AND id_tercero = :ter AND eliminado = false',
            [':u' => $idUsuario, ':e' => $idEmpresa, ':t' => $tipo, ':ter' => $idTercero])[0]['id'] ?? 0);
    }

    /** Cuenta siempre los documentos de ese cliente o proveedor, también los que estaban sin marcar. */
    public function fijar(array $f, int $idUsuario, array $cat, int $idTercero, int $idCategoria): int
    {
        $st = $this->db->prepare('INSERT INTO mf_enlaces_fijos (id_usuario, id_empresa, tipo, id_tercero, id_categoria, created_by) VALUES (:u, :e, :t, :ter, :cat, :c)
                                  ON CONFLICT (id_usuario, id_empresa, tipo, id_tercero) WHERE eliminado = false
                                  DO UPDATE SET id_categoria = EXCLUDED.id_categoria, updated_at = CURRENT_TIMESTAMP, updated_by = EXCLUDED.created_by RETURNING id');
        $st->execute([':u' => $idUsuario, ':e' => $f['id_empresa'], ':t' => $f['tipo'], ':ter' => $idTercero, ':cat' => $idCategoria, ':c' => $idUsuario]);
        $id = (int) $st->fetchColumn();
        $this->db->prepare('UPDATE mf_enlaces_documentos d SET incluido = NULL, updated_at = CURRENT_TIMESTAMP, updated_by = :c
                              FROM (' . $this->sqlDocumentos($f, $idUsuario, $cat) . ') q
                             WHERE d.id_usuario = :u AND d.eliminado = false AND d.incluido = false AND d.documento = q.documento AND d.id_documento = q.id AND q.id_tercero = :ter')
            ->execute([':c' => $idUsuario, ':u' => $idUsuario, ':ter' => $idTercero]);
        return $id;
    }

    /** Deja de contar los próximos. Los que ya contaban quedan marcados, para no cambiar los meses pasados. */
    public function quitarFijo(array $f, int $idUsuario, array $cat, int $id): bool
    {
        $st = $this->db->prepare('SELECT id_tercero FROM mf_enlaces_fijos WHERE id = :id AND id_usuario = :u AND id_empresa = :e AND tipo = :t AND eliminado = false');
        $st->execute([':id' => $id, ':u' => $idUsuario, ':e' => $f['id_empresa'], ':t' => $f['tipo']]);
        $ter = $st->fetchColumn();
        if ($ter === false) {
            return false;
        }
        $this->db->prepare("INSERT INTO mf_enlaces_documentos (id_usuario, id_empresa, documento, id_documento, incluido, id_categoria, created_by)
                            SELECT {$idUsuario}, " . (int) $f['id_empresa'] . ", q.documento, q.id, q.incluido, q.id_categoria, {$idUsuario} FROM (" . $this->sqlDocumentos($f, $idUsuario, $cat) . ') q
                             WHERE q.id_tercero = :ter AND q.incluido
                            ON CONFLICT (id_usuario, documento, id_documento) WHERE eliminado = false
                            DO UPDATE SET incluido = EXCLUDED.incluido, id_categoria = EXCLUDED.id_categoria, updated_at = CURRENT_TIMESTAMP, updated_by = EXCLUDED.created_by')
            ->execute([':ter' => (int) $ter]);
        $this->db->prepare('UPDATE mf_enlaces_fijos SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :u WHERE id = :id')->execute([':u' => $idUsuario, ':id' => $id]);
        return true;
    }

    /** Compras de cada cliente en 24 meses (facturas que el usuario puede ver), para las ideas de ingresos. */
    public function comprasPorCliente(array $f, int $idUsuario, string $hoy): array
    {
        $d = $this->doc('FACTURA', 'v');
        return $this->filas('SELECT MIN(t.nombre) AS nombre, LEFT(t.identificacion, 10) AS ident, v.fecha_emision::date AS fecha, SUM(v.total_sin_impuestos) AS venta
                               FROM ventas_cabecera v JOIN clientes t ON t.id = v.id_cliente
                              WHERE ' . $this->whereDoc($f, 'FACTURA', $d, 'v', $idUsuario) . " AND LOWER(v.estado) <> 'borrador' AND t.identificacion <> '9999999999999'
                                AND v.fecha_emision >= CAST(:h AS date) - INTERVAL '24 months'
                              GROUP BY 2, 3 ORDER BY 2, 3", [':h' => $hoy]);
    }

    // ─── Rol de pagos: ¿el usuario es ese empleado? ────────────────────────

    /** Empleados activos con la cédula del usuario y el estado de su comprobación. */
    public function empleadosDelUsuario(int $idUsuario): array
    {
        return $this->filas("SELECT t.id AS id_empleado, t.id_empresa, t.nombres_apellidos, COALESCE(t.email, '') AS email,
                                    COALESCE(NULLIF(emp.nombre_comercial, ''), emp.nombre) AS empresa, v.id AS id_vinculo, v.estado
                               FROM usuarios u
                               JOIN empleados t ON t.eliminado = false AND LOWER(t.estado) = 'activo' AND t.identificacion IN (TRIM(u.cedula), LEFT(TRIM(u.cedula), 10))
                               JOIN empresas emp ON emp.id = t.id_empresa AND emp.estado = '1' AND emp.eliminado = false
                               LEFT JOIN mf_vinculos_rol v ON v.id_usuario = u.id AND v.id_empleado = t.id AND v.eliminado = false
                              WHERE u.id = :u AND length(TRIM(COALESCE(u.cedula, ''))) >= 10
                              ORDER BY empresa", [':u' => $idUsuario]);
    }

    /** ¿Otro empleado de cualquier empresa usa ese mismo correo? (con otra identificación) */
    public function correoCompartido(string $correo, int $idEmpleado): bool
    {
        return (bool) $this->filas("SELECT 1 FROM empleados o JOIN empleados t ON t.id = :t
                                     WHERE o.eliminado = false AND o.identificacion <> t.identificacion AND LOWER(o.email) LIKE :c LIMIT 1",
            [':t' => $idEmpleado, ':c' => '%' . addcslashes($correo, '%_\\') . '%']);
    }

    /** Un proceso a la vez por empleado (CLAUDE.md §8). */
    public function bloquearVinculo(int $idEmpleado): void
    {
        $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('mf_vinculo:' || :e))")->execute([':e' => (string) $idEmpleado]);
    }

    /** Códigos enviados en la última hora para ese empleado, por cualquier usuario. */
    public function enviosRecientes(int $idEmpleado): int
    {
        return (int) $this->filas("SELECT COALESCE(SUM(envios), 0) AS n FROM mf_vinculos_rol
                                    WHERE id_empleado = :t AND envios_desde > CURRENT_TIMESTAMP - INTERVAL '1 hour'", [':t' => $idEmpleado])[0]['n'];
    }

    public function vinculo(int $idUsuario, int $idEmpleado): ?array
    {
        return $this->filas('SELECT id, estado, codigo_hash, intentos, (expira_at > CURRENT_TIMESTAMP) AS vigente FROM mf_vinculos_rol
                              WHERE id_usuario = :u AND id_empleado = :t AND eliminado = false', [':u' => $idUsuario, ':t' => $idEmpleado])[0] ?? null;
    }

    public function crearVinculo(int $idUsuario, int $idEmpresa, int $idEmpleado, string $estado): int
    {
        $st = $this->db->prepare('INSERT INTO mf_vinculos_rol (id_usuario, id_empresa, id_empleado, estado, created_by) VALUES (:u, :e, :t, :s, :c) RETURNING id');
        $st->execute([':u' => $idUsuario, ':e' => $idEmpresa, ':t' => $idEmpleado, ':s' => $estado, ':c' => $idUsuario]);
        return (int) $st->fetchColumn();
    }

    public function guardarCodigo(int $id, string $hash, int $minutos): void
    {
        $this->db->prepare("UPDATE mf_vinculos_rol SET codigo_hash = :h, intentos = 0, expira_at = CURRENT_TIMESTAMP + make_interval(mins => :m), updated_at = CURRENT_TIMESTAMP,
                                   envios = CASE WHEN envios_desde > CURRENT_TIMESTAMP - INTERVAL '1 hour' THEN envios + 1 ELSE 1 END,
                                   envios_desde = CASE WHEN envios_desde > CURRENT_TIMESTAMP - INTERVAL '1 hour' THEN envios_desde ELSE CURRENT_TIMESTAMP END
                             WHERE id = :id")->execute([':h' => $hash, ':m' => $minutos, ':id' => $id]);
    }

    public function sumarIntento(int $id): void
    {
        $this->db->prepare('UPDATE mf_vinculos_rol SET intentos = intentos + 1 WHERE id = :id')->execute([':id' => $id]);
    }

    public function estadoVinculo(int $id, string $estado, ?int $resueltoPor): void
    {
        $this->db->prepare('UPDATE mf_vinculos_rol SET estado = :s, codigo_hash = NULL, updated_at = CURRENT_TIMESTAMP, updated_by = :p,
                                   resuelto_por = CAST(:p2 AS integer), resuelto_at = CASE WHEN CAST(:p3 AS integer) IS NULL THEN NULL ELSE CURRENT_TIMESTAMP END WHERE id = :id')
            ->execute([':s' => $estado, ':p' => $resueltoPor, ':p2' => $resueltoPor, ':p3' => $resueltoPor, ':id' => $id]);
    }

    public function eliminarVinculo(int $id, int $idUsuario): void
    {
        $this->db->prepare('UPDATE mf_vinculos_rol SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = :d WHERE id = :id AND id_usuario = :u')
            ->execute([':d' => $idUsuario, ':id' => $id, ':u' => $idUsuario]);
    }

    /** Solicitudes que la empresa debe aprobar. Solo identidad: nada de las finanzas de la persona. */
    public function solicitudes(int $idEmpresa, ?int $id = null): array
    {
        return $this->filas("SELECT v.id, v.id_usuario, v.id_empleado, u.nombre AS usuario, u.cedula, u.mail, t.nombres_apellidos AS empleado, to_char(COALESCE(v.updated_at, v.created_at), 'DD-MM-YYYY HH24:MI:SS') AS fecha
                               FROM mf_vinculos_rol v
                               JOIN usuarios u ON u.id = v.id_usuario AND u.eliminado = false
                               JOIN empleados t ON t.id = v.id_empleado AND t.id_empresa = v.id_empresa AND t.eliminado = false
                              WHERE v.id_empresa = :e AND v.estado = 'solicitado' AND v.eliminado = false" . ($id !== null ? ' AND v.id = ' . $id : '') . ' ORDER BY v.id', [':e' => $idEmpresa]);
    }

    public function nivel(int $idUsuario): int
    {
        return (int) ($this->filas('SELECT nivel FROM usuarios WHERE id = :u', [':u' => $idUsuario])[0]['nivel'] ?? 1);
    }
}
