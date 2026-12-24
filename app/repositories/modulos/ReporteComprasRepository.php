<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class ReporteComprasRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('compras_cabecera');
    }

    // ── Alcance por empresa (una empresa o varios establecimientos del mismo RUC) ──
    //
    // Los reportes reciben `int|array $idEmpresa`: la empresa activa (int, normal) o los
    // establecimientos del grupo RUC cuando la matriz pide el consolidado (lo resuelve el
    // controller con EmpresaRepository::getIdsConsolidadoDesdeMatriz, nunca el cliente).

    /** Lista `1,2,3` de ids validados, para interpolar en `IN (...)`. */
    private string $inEmp = '0';

    private function setAlcance(int|array $idEmpresa): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idEmpresa), static fn ($i) => $i > 0)));
        if (!$ids) {
            throw new \InvalidArgumentException('Reporte de compras: id_empresa requerido.');
        }
        $this->inEmp = implode(',', $ids);
    }

    /**
     * Regla de reportes: solo documentos de PRODUCCIÓN (ver App\Helpers\AmbienteReporte).
     * La API de la app móvil llama usarAmbienteEmpresa() y conserva el comportamiento anterior
     * hasta confirmar el impacto en la cuenta demo de Apple (CLAUDE.md §13).
     */
    private bool $ambienteDeEmpresa = false;

    public function usarAmbienteEmpresa(bool $si = true): static
    {
        $this->ambienteDeEmpresa = $si;
        return $this;
    }

    private function condAmbiente(string $alias): string
    {
        if ($this->ambienteDeEmpresa) {
            return "{$alias}.tipo_ambiente = (SELECT CAST(e.tipo_ambiente AS VARCHAR(1)) FROM empresas e WHERE e.id = {$alias}.id_empresa)";
        }
        return \App\Helpers\AmbienteReporte::condicion($alias);
    }

    /**
     * Consolidado: `productos` es por establecimiento, así que el filtro por id de producto
     * se expande a los productos hermanos con el MISMO código en las demás empresas del
     * alcance. Devuelve la unión con los ids originales.
     */
    public function expandirProductosPorCodigo(array $idsProducto, int|array $idsEmpresa): array
    {
        $idsProducto = array_values(array_unique(array_filter(array_map('intval', $idsProducto))));
        $idsEmp      = array_values(array_unique(array_filter(array_map('intval', (array) $idsEmpresa))));
        if (!$idsProducto || !$idsEmp) {
            return $idsProducto;
        }
        $params = [];
        $inP = []; foreach ($idsProducto as $i => $id) { $inP[] = ":xp{$i}"; $params[":xp{$i}"] = $id; }
        $inE = []; foreach ($idsEmp as $i => $id)      { $inE[] = ":xe{$i}"; $params[":xe{$i}"] = $id; }
        $st = $this->db->prepare("SELECT DISTINCT p2.id
                                  FROM productos p1
                                  JOIN productos p2 ON p2.codigo = p1.codigo AND p2.eliminado = false
                                                   AND p2.id_empresa IN (" . implode(',', $inE) . ")
                                  WHERE p1.id IN (" . implode(',', $inP) . ") AND COALESCE(TRIM(p1.codigo), '') <> ''");
        $st->execute($params);
        return array_values(array_unique(array_merge($idsProducto, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)))));
    }

    /**
     * Rubros de la cabecera que están DENTRO del importe total pero fuera de bases, IVA e
     * ICE: la propina y los <otrosRubrosTerceros> del XML (p. ej. tasa de pernoctación).
     * Sin esta columna, Base 0% + Base IVA + IVA + ICE no llegaba al Total del documento.
     */
    private const SQL_OTROS_RUBROS = '(COALESCE(c.propina, 0) + COALESCE(c.otros_rubros_terceros, 0))';

    /**
     * Valores recaudados para terceros en planillas (bomberos, basura): van FUERA del
     * importe total declarado al SRI, pero se pagan con el documento (suman en CxP).
     */
    private const SQL_VALORES_TERCEROS = 'COALESCE(c.total_terceros, 0)';

    /**
     * Gran total del documento en el reporte: importe total del comprobante MÁS los valores
     * de terceros de planillas, es decir, todo lo que se paga al proveedor (lo mismo que suma
     * Cuentas por Pagar). Así Base 0% + Base IVA + IVA + ICE + Otros rubros + Val. terceros =
     * Gran Total. La vista por producto no lo usa: su total sale de las líneas.
     */
    private const SQL_TOTAL_DOC = '(c.importe_total + COALESCE(c.total_terceros, 0))';

    /**
     * Fuente de documentos del reporte: compras recibidas (compras_cabecera) MÁS las
     * liquidaciones de compra que emite la propia empresa (liquidaciones_cabecera, tipo 03).
     * Las liquidaciones viven en su propia tabla y el reporte leía solo compras_cabecera,
     * así que nunca aparecían (reporte del usuario, 2026-11-16). Cada fila lleva `origen`
     * ('COMPRA' | 'LIQUIDACION') porque los id de ambas tablas se repiten: todo cruce con
     * detalle, impuestos, adicionales o retenciones debe ir por (origen, id).
     * De las liquidaciones solo entran las vigentes (autorizada/aprobada/contabilizada):
     * un borrador o una anulada no es una compra real.
     * Requiere setAlcance() previo (lo hace buildWhereYParams).
     */
    private function sqlDocumentos(): string
    {
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        return "(
            SELECT 'COMPRA'::varchar AS origen, cc.id, cc.id_empresa, cc.fecha_emision, cc.fecha_registro,
                   cc.establecimiento_prov::varchar AS establecimiento_prov,
                   cc.punto_emision_prov::varchar AS punto_emision_prov,
                   cc.secuencial_prov::varchar AS secuencial_prov,
                   cc.id_proveedor, cc.tipo_comprobante::varchar AS tipo_comprobante, cc.id_usuario,
                   cc.numero_autorizacion::varchar AS numero_autorizacion,
                   cc.propina, cc.otros_rubros_terceros, cc.total_terceros,
                   cc.importe_total, cc.total_sin_impuestos, cc.tipo_ambiente::varchar AS tipo_ambiente, cc.eliminado
              FROM compras_cabecera cc
             WHERE cc.id_empresa IN ({$this->inEmp})
            UNION ALL
            SELECT 'LIQUIDACION'::varchar, l.id, l.id_empresa, l.fecha_emision, l.fecha_emision,
                   l.establecimiento::varchar, l.punto_emision::varchar, l.secuencial::varchar,
                   l.id_proveedor, '03'::varchar, l.id_usuario,
                   COALESCE(NULLIF(l.numero_autorizacion, ''), l.clave_acceso)::varchar,
                   0, 0, 0,
                   l.importe_total, l.total_sin_impuestos, l.tipo_ambiente::varchar, l.eliminado
              FROM liquidaciones_cabecera l
             WHERE l.id_empresa IN ({$this->inEmp})
               AND {$liqVigente}
        )";
    }

    /**
     * Expresión de signo por tipo de comprobante para netear las compras.
     * Solo en la vista "Todas las compras" (sin filtro de tipo) las Notas de
     * Crédito de compra (04) RESTAN; si se filtra por un tipo específico, cada
     * documento se muestra con su valor natural (signo = 1).
     */
    private function signoNc(array $filtros): string
    {
        if (!empty($filtros['tipo_comprobante'])) {
            return "1";
        }
        return "CASE WHEN c.tipo_comprobante = '04' THEN -1 ELSE 1 END";
    }

    /**
     * Obtiene los años disponibles con compras registradas para la empresa.
     */
    public function getAniosDisponibles(int $idEmpresa): array
    {
        $sql = "SELECT anio FROM (
                    SELECT EXTRACT(YEAR FROM fecha_emision) as anio
                    FROM compras_cabecera
                    WHERE id_empresa = :id_empresa
                      AND eliminado = false
                    UNION
                    SELECT EXTRACT(YEAR FROM fecha_emision)
                    FROM liquidaciones_cabecera
                    WHERE id_empresa = :id_empresa2
                      AND eliminado = false
                ) x
                ORDER BY anio DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id_empresa' => $idEmpresa, ':id_empresa2' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [date('Y')];
    }

    /**
     * CTE de bases e impuestos para compras.
     * Se une contra la cabecera y se filtra por id_empresa: sin este JOIN, el GROUP BY
     * agregaba el detalle de TODOS los documentos del sistema (todas las empresas) en
     * cada consulta del reporte — el costo crecía con el tamaño de la BD completa, no
     * con los datos de la empresa activa (mismo problema encontrado y corregido en
     * ReporteVentasRepository). Requiere que el llamador incluya :id_empresa en sus
     * params (ya lo hace vía buildWhereYParams).
     */
    private function getCteBasesImpuestos(): string
    {
        // Antes esto sumaba TODOS los impuestos de la línea sin distinguir código: en un
        // documento con ICE (código 3) además de IVA (código 2), valor_iva terminaba
        // mostrando IVA+ICE mezclados, y su base caía en base_0/base_iva según la tarifa
        // del ICE (a menudo 0% por ser específico, no ad-valorem). Se filtra explícitamente
        // por codigo_impuesto = '2' para IVA y se agrega valor_ice (código 3) aparte.
        //
        // Caso Nota de Débito (tipo_comprobante='05'): el motivo (<motivos><motivo>) no
        // trae su propio desglose de impuesto — el/los impuesto(s) de <infoNotaDebito>
        // se adjuntan a la primera línea (ver insertarCompra()). Cuando el motivo no está
        // sujeto a IVA (p. ej. "Interés por mora", codigoPorcentaje='6' No objeto), el SRI
        // declara ese impuesto con base_imponible=0 Y valor=0 — el monto real solo vive en
        // compras_cabecera.total_sin_impuestos. Sin este fallback, esas ND mostraban Base 0%,
        // Base IVA, IVA e ICE en cero y solo el Total (columna aparte, de importe_total)
        // tenía valor. El fallback solo aplica cuando TODO el desglose de IVA del documento
        // suma cero (no hay ninguna línea con base o valor real) — si la ND sí trae una
        // parte gravada, esa parte ya cae en base_iva/valor_iva normalmente y no se toca.
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('lc.estado');
        return "
            SELECT
                'COMPRA'::varchar AS origen,
                d.id_compra,
                CASE
                    WHEN cbc.tipo_comprobante = '05'
                         AND COALESCE(SUM(CASE WHEN i.codigo_impuesto = '2' THEN i.base_imponible ELSE 0 END), 0) = 0
                         AND COALESCE(SUM(CASE WHEN i.codigo_impuesto = '2' THEN i.valor ELSE 0 END), 0) = 0
                    THEN COALESCE(cbc.total_sin_impuestos, 0)
                    ELSE SUM(CASE WHEN i.codigo_impuesto = '2' AND i.tarifa = 0 THEN i.base_imponible ELSE 0 END)
                END as base_0,
                SUM(CASE WHEN i.codigo_impuesto = '2' AND i.tarifa > 0 THEN i.base_imponible ELSE 0 END) as base_iva,
                SUM(CASE WHEN i.codigo_impuesto = '2' THEN i.valor ELSE 0 END) as valor_iva,
                SUM(CASE WHEN i.codigo_impuesto = '3' THEN i.valor ELSE 0 END) as valor_ice
            FROM compras_detalle d
            JOIN compras_cabecera cbc ON cbc.id = d.id_compra AND cbc.id_empresa IN ({$this->inEmp})
            LEFT JOIN compras_detalle_impuestos i ON i.id_compra_detalle = d.id
            GROUP BY d.id_compra, cbc.tipo_comprobante, cbc.total_sin_impuestos
            UNION ALL
            SELECT
                'LIQUIDACION'::varchar,
                d.id_cabecera,
                SUM(CASE WHEN i.codigo_impuesto = '2' AND i.tarifa = 0 THEN i.base_imponible ELSE 0 END),
                SUM(CASE WHEN i.codigo_impuesto = '2' AND i.tarifa > 0 THEN i.base_imponible ELSE 0 END),
                SUM(CASE WHEN i.codigo_impuesto = '2' THEN i.valor ELSE 0 END),
                SUM(CASE WHEN i.codigo_impuesto = '3' THEN i.valor ELSE 0 END)
            FROM liquidaciones_detalle d
            JOIN liquidaciones_cabecera lc ON lc.id = d.id_cabecera AND lc.id_empresa IN ({$this->inEmp})
                                          AND lc.eliminado = false AND {$liqVigente}
            LEFT JOIN liquidaciones_detalle_impuestos i ON i.id_detalle = d.id
            GROUP BY d.id_cabecera
        ";
    }

    /**
     * Líneas de detalle de compras y liquidaciones con su IVA (una fila por impuesto IVA de
     * la línea, como antes) y su ICE ya sumado, para la vista agrupada por producto.
     */
    private function sqlLineas(): string
    {
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('lx.estado');
        return "(
            SELECT 'COMPRA'::varchar AS origen, d.id_compra AS id_doc, d.id_producto,
                   d.descripcion::text AS descripcion, d.cantidad, d.precio_total_sin_impuesto,
                   iva.tarifa AS iva_tarifa, iva.base_imponible AS iva_base, iva.valor AS iva_valor,
                   COALESCE((SELECT SUM(i3.valor) FROM compras_detalle_impuestos i3
                              WHERE i3.id_compra_detalle = d.id AND i3.codigo_impuesto = '3'), 0) AS ice_valor
              FROM compras_detalle d
              JOIN compras_cabecera cx ON cx.id = d.id_compra AND cx.id_empresa IN ({$this->inEmp})
              LEFT JOIN compras_detalle_impuestos iva ON iva.id_compra_detalle = d.id AND iva.codigo_impuesto = '2'
            UNION ALL
            SELECT 'LIQUIDACION'::varchar, d.id_cabecera, d.id_producto,
                   d.descripcion::text, d.cantidad, d.precio_total_sin_impuesto,
                   iva.tarifa, iva.base_imponible, iva.valor,
                   COALESCE((SELECT SUM(i3.valor) FROM liquidaciones_detalle_impuestos i3
                              WHERE i3.id_detalle = d.id AND i3.codigo_impuesto = '3'), 0)
              FROM liquidaciones_detalle d
              JOIN liquidaciones_cabecera lx ON lx.id = d.id_cabecera AND lx.id_empresa IN ({$this->inEmp}) AND {$liqVigente}
              LEFT JOIN liquidaciones_detalle_impuestos iva ON iva.id_detalle = d.id AND iva.codigo_impuesto = '2'
        )";
    }

    /**
     * Construye condiciones WHERE y parámetros desde los filtros.
     */
    private function buildWhereYParams(int|array $idEmpresa, array $filtros, string $aliasVenta, string $aliasDetalle = null): array
    {
        $this->setAlcance($idEmpresa);
        $where = "{$aliasVenta}.id_empresa IN ({$this->inEmp})
                  AND {$aliasVenta}.eliminado = false
                  AND " . $this->condAmbiente($aliasVenta);

        $params = [];

        if (!empty($filtros['fecha_desde'])) {
            $where .= " AND {$aliasVenta}.fecha_emision >= :fecha_desde";
            $params[':fecha_desde'] = $filtros['fecha_desde'] . ' 00:00:00';
        }
        if (!empty($filtros['fecha_hasta'])) {
            $where .= " AND {$aliasVenta}.fecha_emision <= :fecha_hasta";
            $params[':fecha_hasta'] = $filtros['fecha_hasta'] . ' 23:59:59';
        }
        if (!empty($filtros['id_proveedor'])) {
            $proveedores = is_array($filtros['id_proveedor']) ? $filtros['id_proveedor'] : [$filtros['id_proveedor']];
            $inNames = [];
            foreach ($proveedores as $i => $id) {
                $pName = ":prov$i";
                $inNames[] = $pName;
                $params[$pName] = $id;
            }
            $where .= " AND {$aliasVenta}.id_proveedor IN (" . implode(',', $inNames) . ")";
        }
        if (!empty($filtros['id_producto'])) {
            $productos = is_array($filtros['id_producto']) ? $filtros['id_producto'] : [$filtros['id_producto']];
            $inNames = [];
            foreach ($productos as $i => $id) {
                $pName = ":prod$i";
                $inNames[] = $pName;
                $params[$pName] = $id;
            }
            if ($aliasDetalle) {
                $where .= " AND {$aliasDetalle}.id_producto IN (" . implode(',', $inNames) . ")";
            } else {
                $in = implode(',', $inNames);
                $where .= " AND (EXISTS (SELECT 1 FROM compras_detalle cd WHERE {$aliasVenta}.origen = 'COMPRA' AND cd.id_compra = {$aliasVenta}.id AND cd.id_producto IN ({$in}))
                              OR EXISTS (SELECT 1 FROM liquidaciones_detalle ld WHERE {$aliasVenta}.origen = 'LIQUIDACION' AND ld.id_cabecera = {$aliasVenta}.id AND ld.id_producto IN ({$in})))";
            }
        }
        if (!empty($filtros['tipo_comprobante'])) {
            $where .= " AND {$aliasVenta}.tipo_comprobante = :tipo_comprobante";
            $params[':tipo_comprobante'] = $filtros['tipo_comprobante'];
        }

        // Registros propios (§6): solo lo que registró ese usuario. Lo usa Pronósticos.
        if (!empty($filtros['solo_usuario'])) {
            $where .= " AND {$aliasVenta}.id_usuario = :solo_usuario";
            $params[':solo_usuario'] = (int) $filtros['solo_usuario'];
        }

        // Filtro por Producto = texto de los ítems de las compras (descripción o código de línea)
        if (!empty($filtros['producto_texto'])) {
            $where .= " AND (EXISTS (
                SELECT 1 FROM compras_detalle cdp
                WHERE {$aliasVenta}.origen = 'COMPRA' AND cdp.id_compra = {$aliasVenta}.id
                  AND (cdp.descripcion ILIKE :prodtxt OR cdp.codigo_principal ILIKE :prodtxt)
            ) OR EXISTS (
                SELECT 1 FROM liquidaciones_detalle ldp
                WHERE {$aliasVenta}.origen = 'LIQUIDACION' AND ldp.id_cabecera = {$aliasVenta}.id
                  AND (ldp.descripcion ILIKE :prodtxt2 OR ldp.codigo_principal ILIKE :prodtxt2)
            ))";
            $params[':prodtxt2'] = '%' . trim($filtros['producto_texto']) . '%';
            $params[':prodtxt'] = '%' . trim($filtros['producto_texto']) . '%';
        }

        // Filtro por Información Adicional del documento (campos adicionales nombre/valor)
        if (!empty($filtros['buscar_info'])) {
            $where .= " AND (EXISTS (
                SELECT 1 FROM compras_adicional ca
                WHERE {$aliasVenta}.origen = 'COMPRA' AND ca.id_compra = {$aliasVenta}.id
                  AND (ca.nombre ILIKE :info OR ca.valor ILIKE :info)
            ) OR EXISTS (
                SELECT 1 FROM liquidaciones_adicional la
                WHERE {$aliasVenta}.origen = 'LIQUIDACION' AND la.id_cabecera = {$aliasVenta}.id
                  AND (la.nombre ILIKE :info2 OR la.valor ILIKE :info2)
            ))";
            $params[':info2'] = '%' . trim($filtros['buscar_info']) . '%';
            $params[':info'] = '%' . trim($filtros['buscar_info']) . '%';
        }

        return [$where, $params];
    }

    /**
     * Reporte detallado (por comprobante).
     */
    public function getReporteDetallado(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sgn = $this->signoNc($filtros);

        $sql = "
            WITH bases AS (" . $this->getCteBasesImpuestos() . ")
            SELECT
                c.id,
                c.origen,
                c.id_empresa,
                (SELECT COALESCE(e.establecimiento, '') FROM empresas e WHERE e.id = c.id_empresa) AS establecimiento,
                c.fecha_emision,
                c.fecha_registro,
                CONCAT(c.establecimiento_prov, '-', c.punto_emision_prov, '-', c.secuencial_prov) as numero_documento,
                p.identificacion  as proveedor_ruc,
                p.razon_social    as proveedor_nombre,
                COALESCE(ca.comprobante, c.tipo_comprobante) as tipo_comprobante_nombre,
                COALESCE(usr.nombre, '') as usuario_nombre,
                COALESCE(c.numero_autorizacion, '') as numero_autorizacion,
                (COALESCE(b.base_0, 0)    * {$sgn}) as base_0,
                (COALESCE(b.base_iva, 0)  * {$sgn}) as base_iva,
                (COALESCE(b.valor_iva, 0) * {$sgn}) as valor_iva,
                (COALESCE(b.valor_ice, 0) * {$sgn}) as valor_ice,
                (" . self::SQL_OTROS_RUBROS . " * {$sgn}) as otros_rubros,
                (" . self::SQL_VALORES_TERCEROS . " * {$sgn}) as valores_terceros,
                (" . self::SQL_TOTAL_DOC . " * {$sgn}) as total,
                COALESCE(CASE WHEN c.origen = 'LIQUIDACION' THEN (
                    SELECT SUM(r.total_retenido)
                    FROM retencion_compra_cabecera r
                    WHERE r.id_liquidacion = c.id AND r.eliminado = false AND r.estado != 'anulada'
                ) ELSE (
                    SELECT SUM(r.total_retenido)
                    FROM retencion_compra_cabecera r
                    WHERE r.id_compra = c.id AND r.eliminado = false AND r.estado != 'anulada'
                ) END, 0) as retenciones
            FROM " . $this->sqlDocumentos() . " c
            JOIN proveedores p ON p.id = c.id_proveedor
            LEFT JOIN bases b ON b.origen = c.origen AND b.id_compra = c.id
            LEFT JOIN usuarios usr ON usr.id = c.id_usuario
            LEFT JOIN comprobantes_autorizados ca ON ca.codigo_comprobante = c.tipo_comprobante
            WHERE {$where}
            ORDER BY c.fecha_emision DESC, c.secuencial_prov DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Reporte agrupado por proveedor.
     */
    public function getReporteAgrupadoProveedor(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sgn = $this->signoNc($filtros);

        $sql = "
            WITH bases AS (" . $this->getCteBasesImpuestos() . ")
            SELECT
                p.id as id_proveedor,
                p.identificacion  as proveedor_ruc,
                p.razon_social    as proveedor_nombre,
                COUNT(c.id) as cantidad_comprobantes,
                SUM(COALESCE(b.base_0, 0)   * {$sgn}) as base_0,
                SUM(COALESCE(b.base_iva, 0) * {$sgn}) as base_iva,
                SUM(COALESCE(b.valor_iva, 0) * {$sgn}) as valor_iva,
                SUM(COALESCE(b.valor_ice, 0) * {$sgn}) as valor_ice,
                SUM(" . self::SQL_OTROS_RUBROS . " * {$sgn}) as otros_rubros,
                SUM(" . self::SQL_VALORES_TERCEROS . " * {$sgn}) as valores_terceros,
                SUM(" . self::SQL_TOTAL_DOC . " * {$sgn}) as total
            FROM " . $this->sqlDocumentos() . " c
            JOIN proveedores p ON p.id = c.id_proveedor
            LEFT JOIN bases b ON b.origen = c.origen AND b.id_compra = c.id
            WHERE {$where}
            GROUP BY p.id, p.identificacion, p.razon_social
            ORDER BY total DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Reporte agrupado por producto.
     */
    public function getReporteAgrupadoProducto(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c', 'd');
        $sgn = $this->signoNc($filtros);

        // A diferencia de las demás vistas (que usan getCteBasesImpuestos()), esta agrupa
        // por tarifa de IVA a nivel de línea, así que el JOIN a impuestos debe acotarse a
        // codigo_impuesto = '2' (IVA): si se unieran TODOS los impuestos de la línea sin
        // filtrar, una línea con ICE además de IVA aparecería dos veces (una fila por
        // impuesto) y tanto cantidad_comprada como total quedarían duplicados. El ICE de
        // la línea se suma aparte con una subconsulta correlacionada (no duplica filas).
        // Las líneas (compras + liquidaciones) ya vienen con su IVA e ICE desde sqlLineas().
        $sql = "
            SELECT
                d.id_producto,
                COALESCE(prod.codigo, '') as producto_codigo,
                COALESCE(prod.nombre, d.descripcion) as producto_nombre,
                COALESCE(d.iva_tarifa, 0) as tarifa_iva,
                SUM(d.cantidad * {$sgn}) as cantidad_comprada,
                SUM((CASE WHEN d.iva_tarifa = 0 THEN d.iva_base ELSE 0 END) * {$sgn}) as base_0,
                SUM((CASE WHEN d.iva_tarifa > 0 THEN d.iva_base ELSE 0 END) * {$sgn}) as base_iva,
                SUM(COALESCE(d.iva_valor, 0) * {$sgn}) as valor_iva,
                SUM(d.ice_valor * {$sgn}) as valor_ice,
                SUM((d.precio_total_sin_impuesto + COALESCE(d.iva_valor, 0) + d.ice_valor) * {$sgn}) as total
            FROM " . $this->sqlLineas() . " d
            JOIN " . $this->sqlDocumentos() . " c ON c.origen = d.origen AND c.id = d.id_doc
            LEFT JOIN productos prod ON prod.id = d.id_producto
            WHERE {$where}
            GROUP BY d.id_producto, prod.codigo, COALESCE(prod.nombre, d.descripcion), COALESCE(d.iva_tarifa, 0)
            ORDER BY cantidad_comprada DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lo pagado por cada ítem de cada proveedor, por día, sin IVA y con descuentos (Pronósticos,
     * pestaña Precios de compra). Sin notas de crédito ni de débito: no son un precio de compra.
     * El ítem se identifica por proveedor y descripción, porque casi ninguna línea de compra
     * está vinculada a un producto y el código del proveedor se repite entre artículos.
     */
    public function getPreciosPagados(int|array $idEmpresa, array $filtros): array
    {
        [$where, $params] = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sql = "
            SELECT p.identificacion AS ruc, p.razon_social AS proveedor,
                   COALESCE(d.codigo, '') AS codigo, d.descripcion, c.fecha_emision::date AS fecha,
                   MAX(CONCAT_WS('-', c.establecimiento_prov, c.punto_emision_prov, c.secuencial_prov)) AS documento,
                   SUM(d.cantidad) AS cantidad, SUM(d.total) AS total
            FROM " . $this->sqlDocumentos() . " c
            JOIN (
                SELECT 'COMPRA'::varchar AS origen, cd.id_compra AS id_doc, cd.codigo_principal::text AS codigo,
                       cd.descripcion::text AS descripcion, cd.cantidad, cd.precio_total_sin_impuesto AS total
                  FROM compras_detalle cd
                  JOIN compras_cabecera cx ON cx.id = cd.id_compra AND cx.id_empresa IN ({$this->inEmp})
                UNION ALL
                SELECT 'LIQUIDACION'::varchar, ld.id_cabecera, ld.codigo_principal::text,
                       ld.descripcion::text, ld.cantidad, ld.precio_total_sin_impuesto
                  FROM liquidaciones_detalle ld
                  JOIN liquidaciones_cabecera lx ON lx.id = ld.id_cabecera AND lx.id_empresa IN ({$this->inEmp})
            ) d ON d.origen = c.origen AND d.id_doc = c.id
            JOIN proveedores p ON p.id = c.id_proveedor
            WHERE {$where}
              AND c.tipo_comprobante NOT IN ('04', '05')
              AND d.cantidad > 0 AND d.total > 0 AND COALESCE(TRIM(d.descripcion), '') <> ''
            GROUP BY p.identificacion, p.razon_social, COALESCE(d.codigo, ''), d.descripcion, c.fecha_emision::date
            ORDER BY c.fecha_emision::date
        ";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Reporte agrupado por fecha.
     */
    public function getReporteAgrupadoFecha(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sgn = $this->signoNc($filtros);

        $sql = "
            WITH bases AS (" . $this->getCteBasesImpuestos() . ")
            SELECT
                c.fecha_emision as fecha,
                COUNT(c.id) as cantidad_comprobantes,
                SUM(COALESCE(b.base_0, 0)   * {$sgn}) as base_0,
                SUM(COALESCE(b.base_iva, 0) * {$sgn}) as base_iva,
                SUM(COALESCE(b.valor_iva, 0) * {$sgn}) as valor_iva,
                SUM(COALESCE(b.valor_ice, 0) * {$sgn}) as valor_ice,
                SUM(" . self::SQL_OTROS_RUBROS . " * {$sgn}) as otros_rubros,
                SUM(" . self::SQL_VALORES_TERCEROS . " * {$sgn}) as valores_terceros,
                SUM(" . self::SQL_TOTAL_DOC . " * {$sgn}) as total
            FROM " . $this->sqlDocumentos() . " c
            LEFT JOIN bases b ON b.origen = c.origen AND b.id_compra = c.id
            WHERE {$where}
            GROUP BY c.fecha_emision
            ORDER BY c.fecha_emision DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Reporte agrupado por mes (año-mes).
     */
    public function getReporteAgrupadoMes(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sgn = $this->signoNc($filtros);

        $sql = "
            WITH bases AS (" . $this->getCteBasesImpuestos() . ")
            SELECT
                TO_CHAR(c.fecha_emision, 'YYYY-MM') as mes,
                COUNT(c.id) as cantidad_comprobantes,
                SUM(COALESCE(b.base_0, 0)   * {$sgn}) as base_0,
                SUM(COALESCE(b.base_iva, 0) * {$sgn}) as base_iva,
                SUM(COALESCE(b.valor_iva, 0) * {$sgn}) as valor_iva,
                SUM(COALESCE(b.valor_ice, 0) * {$sgn}) as valor_ice,
                SUM(" . self::SQL_OTROS_RUBROS . " * {$sgn}) as otros_rubros,
                SUM(" . self::SQL_VALORES_TERCEROS . " * {$sgn}) as valores_terceros,
                SUM(" . self::SQL_TOTAL_DOC . " * {$sgn}) as total
            FROM " . $this->sqlDocumentos() . " c
            LEFT JOIN bases b ON b.origen = c.origen AND b.id_compra = c.id
            WHERE {$where}
            GROUP BY TO_CHAR(c.fecha_emision, 'YYYY-MM')
            ORDER BY mes DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Autocompletado: descripciones distintas de los ítems de compra (compras_detalle).
     */
    public function buscarItems(int $idEmpresa, string $q, int $limit = 15): array
    {
        // Busca por nombre (descripción) o por código de línea, igual que el filtro
        // producto_texto del reporte (ver buildWhereYParams: descripcion OR codigo_principal).
        $sql = "SELECT descripcion, codigo FROM (
                    SELECT TRIM(d.descripcion) AS descripcion, TRIM(COALESCE(d.codigo_principal, '')) AS codigo
                    FROM compras_detalle d
                    JOIN compras_cabecera c ON c.id = d.id_compra
                    WHERE c.id_empresa = :ie AND c.eliminado = false
                      AND d.descripcion IS NOT NULL AND TRIM(d.descripcion) <> ''
                      AND (d.descripcion ILIKE :q OR d.codigo_principal ILIKE :q)
                    UNION
                    SELECT TRIM(d.descripcion), TRIM(COALESCE(d.codigo_principal, ''))
                    FROM liquidaciones_detalle d
                    JOIN liquidaciones_cabecera l ON l.id = d.id_cabecera
                    WHERE l.id_empresa = :ie2 AND l.eliminado = false
                      AND d.descripcion IS NOT NULL AND TRIM(d.descripcion) <> ''
                      AND (d.descripcion ILIKE :q2 OR d.codigo_principal ILIKE :q2)
                ) x
                ORDER BY descripcion
                LIMIT {$limit}";
        $st = $this->db->prepare($sql);
        $st->execute([':ie' => $idEmpresa, ':q' => '%' . $q . '%', ':ie2' => $idEmpresa, ':q2' => '%' . $q . '%']);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        // valor = lo que queda escrito en el buscador al elegir: siempre el nombre
        // (descripción), igual que si el usuario lo hubiera tecleado a mano — así el
        // filtro producto_texto (que ya busca por descripcion OR codigo_principal)
        // encuentra TODAS las líneas con ese nombre, no solo las que comparten el
        // código exacto de la línea elegida (un mismo producto puede aparecer con
        // código vacío o distinto entre documentos). El código solo se muestra como
        // referencia (sub) en la lista, para que el usuario pueda buscar por código
        // sin que eso reduzca el resultado a una sola variante.
        return array_map(fn($r) => [
            'valor' => $r['descripcion'],
            'label' => $r['descripcion'],
            'sub'   => $r['codigo'],
        ], $rows);
    }

    /**
     * Autocompletado: info adicional (nombre/valor distintos de compras_adicional).
     */
    public function buscarInfoAdicional(int $idEmpresa, string $q, int $limit = 15): array
    {
        $sql = "SELECT nombre, valor FROM (
                    SELECT ca.nombre::text AS nombre, ca.valor::text AS valor
                    FROM compras_adicional ca
                    JOIN compras_cabecera c ON c.id = ca.id_compra
                    WHERE c.id_empresa = :ie AND c.eliminado = false
                      AND COALESCE(ca.valor, '') <> ''
                      AND (ca.nombre ILIKE :q OR ca.valor ILIKE :q)
                    UNION
                    SELECT la.nombre::text, la.valor::text
                    FROM liquidaciones_adicional la
                    JOIN liquidaciones_cabecera l ON l.id = la.id_cabecera
                    WHERE l.id_empresa = :ie2 AND l.eliminado = false
                      AND COALESCE(la.valor, '') <> ''
                      AND (la.nombre ILIKE :q2 OR la.valor ILIKE :q2)
                ) x
                ORDER BY nombre, valor
                LIMIT {$limit}";
        $st = $this->db->prepare($sql);
        $st->execute([':ie' => $idEmpresa, ':q' => '%' . $q . '%', ':ie2' => $idEmpresa, ':q2' => '%' . $q . '%']);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(fn($r) => [
            'valor' => $r['valor'],
            'label' => $r['valor'],
            'sub'   => $r['nombre'],
        ], $rows);
    }

    /**
     * Estadísticas globales para el rango de fechas.
     */
    public function getEstadisticas(int|array $idEmpresa, array $filtros): array
    {
        list($where, $params) = $this->buildWhereYParams($idEmpresa, $filtros, 'c');
        $sgn = $this->signoNc($filtros);

        $sql = "
            WITH bases AS (" . $this->getCteBasesImpuestos() . ")
            SELECT
                SUM(COALESCE(b.base_0, 0)    * {$sgn}) as total_base_0,
                SUM(COALESCE(b.base_iva, 0)  * {$sgn}) as total_base_iva,
                -- Subtotal general (sin impuestos, todas las tarifas juntas).
                SUM(COALESCE(c.total_sin_impuestos, 0) * {$sgn}) as total_subtotal,
                SUM(COALESCE(b.valor_iva, 0) * {$sgn}) as total_iva,
                SUM(COALESCE(b.valor_ice, 0) * {$sgn}) as total_ice,
                SUM(" . self::SQL_OTROS_RUBROS . " * {$sgn}) as total_otros_rubros,
                SUM(" . self::SQL_VALORES_TERCEROS . " * {$sgn}) as total_terceros,
                SUM(" . self::SQL_TOTAL_DOC . " * {$sgn}) as gran_total,
                COUNT(c.id)                    as total_documentos
            FROM " . $this->sqlDocumentos() . " c
            LEFT JOIN bases b ON b.origen = c.origen AND b.id_compra = c.id
            WHERE {$where}
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return [
            'total_base_0'     => (float)($row['total_base_0']  ?? 0),
            'total_base_iva'   => (float)($row['total_base_iva'] ?? 0),
            'total_subtotal'   => (float)($row['total_subtotal'] ?? 0),
            'total_iva'        => (float)($row['total_iva']      ?? 0),
            'total_ice'        => (float)($row['total_ice']      ?? 0),
            'total_otros_rubros' => (float)($row['total_otros_rubros'] ?? 0),
            'total_terceros'   => (float)($row['total_terceros'] ?? 0),
            'gran_total'       => (float)($row['gran_total']     ?? 0),
            'total_documentos' => (int)($row['total_documentos'] ?? 0),
        ];
    }

    /**
     * Tipos de comprobante para el selector "Tipo de Documento" del reporte:
     * SOLO los que tengan compras registradas en la empresa y ambiente activo
     * (facturas 01, notas de crédito 04, notas de venta 02, etc.). Un tipo sin
     * compras no se ofrece. El nombre sale sin los espacios/saltos de línea
     * que arrastran algunos registros del catálogo.
     */
    public function getTiposComprobante(int $idEmpresa): array
    {
        // Las liquidaciones de compra (03) viven en su propia tabla: se ofrecen si la
        // empresa tiene alguna vigente en producción (ver sqlDocumentos()).
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        $sql = "SELECT t.tipo_comprobante,
                       BTRIM(COALESCE(ca.comprobante, t.tipo_comprobante), E' \\t\\r\\n') as nombre
                FROM (
                    SELECT DISTINCT c.tipo_comprobante::varchar AS tipo_comprobante
                    FROM compras_cabecera c
                    WHERE c.id_empresa = :id_empresa AND c.eliminado = false
                      AND c.tipo_ambiente = '2'
                    UNION
                    SELECT '03'::varchar
                    WHERE EXISTS (SELECT 1 FROM liquidaciones_cabecera l
                                   WHERE l.id_empresa = :id_empresa2 AND l.eliminado = false
                                     AND l.tipo_ambiente = '2' AND {$liqVigente})
                ) t
                LEFT JOIN comprobantes_autorizados ca ON ca.codigo_comprobante = t.tipo_comprobante
                ORDER BY t.tipo_comprobante";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id_empresa' => $idEmpresa, ':id_empresa2' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
