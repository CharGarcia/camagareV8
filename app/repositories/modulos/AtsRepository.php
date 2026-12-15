<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\CruceRetencionSri;
use App\repositories\BaseRepository;

/**
 * Repositorio del Anexo Transaccional Simplificado (ATS).
 *
 * Provee, filtrando SIEMPRE por id_empresa + eliminado = false, los datos
 * necesarios para construir el bloque <compras> del ats.xml:
 *   - Informante (empresa + nº de establecimientos).
 *   - Compras y liquidaciones del período (con bases IVA/ICE agregadas
 *     desde *_detalle_impuestos, porque compras_cabecera no las almacena).
 *   - Retenciones atadas a cada documento (retencion_compra_cabecera/detalle).
 *   - Formas de pago por documento.
 *
 * Las consultas son de solo lectura (reporte), por lo que no usan transacción.
 */
class AtsRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('compras_cabecera');
    }

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @var array<string, bool> */
    private array $tieneConcepto = [];

    /**
     * Expresión para leer cod_ret_air_exterior (concepto de Renta de un pago al
     * exterior sin retención). La columna llega con
     * database/2026-11-16_pago_exterior_concepto_renta.sql; sin ella se lee NULL y
     * el anexo se genera igual que antes.
     */
    private function columnaConceptoExterior(string $tabla, string $alias): string
    {
        if (!isset($this->tieneConcepto[$tabla])) {
            try {
                $st = $this->db->prepare("SELECT 1 FROM information_schema.columns WHERE table_name = ? AND column_name = 'cod_ret_air_exterior'");
                $st->execute([$tabla]);
                $this->tieneConcepto[$tabla] = $st->fetchColumn() !== false;
            } catch (\Throwable $e) {
                $this->tieneConcepto[$tabla] = false;
            }
        }
        return $this->tieneConcepto[$tabla] ? "{$alias}.cod_ret_air_exterior" : 'NULL::varchar';
    }

    /**
     * Datos del informante: empresa + número de establecimientos activos.
     */
    public function getInformante(int $idEmpresa): ?array
    {
        $sql = "SELECT e.id, e.ruc, e.nombre AS razon_social, e.nombre_comercial,
                       e.tipo_ambiente,
                       (SELECT COUNT(*) FROM empresa_establecimiento est
                          WHERE est.id_empresa = e.id AND est.eliminado = false) AS num_establecimientos
                FROM empresas e
                WHERE e.id = :id AND e.eliminado = false";
        $row = $this->query($sql, [':id' => $idEmpresa])->fetch();
        return $row ?: null;
    }

    /**
     * Compras del período, filtradas por FECHA DE EMISIÓN del comprobante.
     * fechaRegistro del ATS se reporta igual a la fecha de emisión.
     * Las bases IVA/ICE se agregan desde compras_detalle_impuestos.
     *
     * En notas de crédito/débito (04/05) resuelve además el comprobante que modifican,
     * porque el ATS exige SU autorización (autModificado), no la de la nota:
     *  - cod_doc_modificado_xml: <codDocModificado> del XML del SRI guardado en detalle_xml
     *    (NULL si la nota se registró a mano).
     *  - mod_numero_autorizacion / mod_tipo_comprobante: el comprobante registrado en Compras
     *    con el número de documento_modificado, del mismo proveedor (por identificación) y
     *    ambiente. Si el XML trae el tipo, solo vale un comprobante de ese tipo. NULL si no
     *    está registrado.
     *
     * @param int[] $idsGrupo Empresas del mismo RUC a las que el usuario tiene acceso: el ATS
     *        se presenta por RUC y la factura puede estar registrada en otro establecimiento
     *        que la nota. Se prefiere la de la misma empresa. Vacío = solo $idEmpresa.
     */
    public function getCompras(int $idEmpresa, string $desde, string $hasta, array $idsGrupo = []): array
    {
        $params = [
            ':id_empresa' => $idEmpresa,
            ':desde'      => $desde,
            ':hasta'      => $hasta,
        ];
        $grupo = array_values(array_unique(array_map('intval', array_merge([$idEmpresa], $idsGrupo))));
        $place = [];
        foreach ($grupo as $i => $idg) {
            $place[] = ":grp{$i}";
            $params[":grp{$i}"] = $idg;
        }
        $inGrupo = implode(',', $place);

        $sql = "SELECT c.id,
                       'compra' AS origen,
                       c.tipo_comprobante,
                       c.numero_autorizacion,
                       c.establecimiento_prov,
                       c.punto_emision_prov,
                       c.secuencial_prov,
                       c.fecha_emision,
                       c.fecha_emision AS fecha_registro,
                       c.importe_total,
                       c.total_sin_impuestos,
                       -- Solo ND: respaldo de bases cuando la nota no tiene desglose (AtsService::completarBasesNotaDebito).
                       CASE WHEN c.tipo_comprobante = '05' THEN c.detalle_xml END AS nd_detalle_xml,
                       c.parte_relacionada,
                       c.documento_modificado,
                       c.cod_doc_reembolso,
                       c.pago_loc_ext, c.cod_pais_pago,
                       c.aplic_conv_dob_trib, c.pag_ext_suj_ret_nor_leg,
                       " . $this->columnaConceptoExterior('compras_cabecera', 'c') . " AS cod_ret_air_exterior,
                       p.tipo_id_proveedor,
                       p.identificacion AS prov_identificacion,
                       p.razon_social   AS prov_razon_social,
                       p.relacionado    AS prov_relacionado,
                       p.tipo_empresa   AS prov_tipo_empresa,
                       st.codigo        AS cod_sustento,
                       imp.base_no_gra_iva, imp.base_imponible_0, imp.base_imponible_grav,
                       imp.base_imponible_exe, imp.monto_iva, imp.monto_ice,
                       xm.cod_doc_modificado_xml,
                       modif.numero_autorizacion AS mod_numero_autorizacion,
                       modif.tipo_comprobante    AS mod_tipo_comprobante,
                       modif.id                  AS mod_id_compra
                FROM compras_cabecera c
                INNER JOIN proveedores p ON p.id = c.id_proveedor
                LEFT  JOIN sustento_tributario st ON st.id = c.id_sustento_tributario
                LEFT  JOIN LATERAL (
                    SELECT
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '6' THEN di.base_imponible END), 0) AS base_no_gra_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '0' THEN di.base_imponible END), 0) AS base_imponible_0,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.base_imponible END), 0) AS base_imponible_grav,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '7' THEN di.base_imponible END), 0) AS base_imponible_exe,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.valor END), 0) AS monto_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '3' THEN di.valor END), 0) AS monto_ice
                    FROM compras_detalle d
                    INNER JOIN compras_detalle_impuestos di ON di.id_compra_detalle = d.id
                    WHERE d.id_compra = c.id
                ) imp ON true
                -- Solo 04/05: el WHERE sin FROM evita leer detalle_xml en el resto de compras.
                LEFT  JOIN LATERAL (
                    SELECT NULLIF(BTRIM(SUBSTRING(c.detalle_xml FROM '<codDocModificado>([^<]+)</codDocModificado>')), '') AS cod_doc_modificado_xml
                     WHERE c.tipo_comprobante IN ('04', '05')
                ) xm ON true
                LEFT  JOIN LATERAL (
                    SELECT f.id, f.numero_autorizacion, f.tipo_comprobante
                      FROM proveedores pf
                      INNER JOIN compras_cabecera f ON f.id_proveedor = pf.id
                                                   AND f.id_empresa   = pf.id_empresa
                     WHERE c.tipo_comprobante IN ('04', '05')
                       AND pf.id_empresa IN ({$inGrupo})
                       AND pf.identificacion = p.identificacion
                       AND f.eliminado = false
                       AND f.tipo_comprobante NOT IN ('04', '05')
                       AND (xm.cod_doc_modificado_xml IS NULL OR f.tipo_comprobante = xm.cod_doc_modificado_xml)
                       AND COALESCE(f.tipo_ambiente, '1') = COALESCE(c.tipo_ambiente, '1')
                       AND LPAD(f.establecimiento_prov, 3, '0') = LPAD(BTRIM(SPLIT_PART(c.documento_modificado, '-', 1)), 3, '0')
                       AND LPAD(f.punto_emision_prov, 3, '0')   = LPAD(BTRIM(SPLIT_PART(c.documento_modificado, '-', 2)), 3, '0')
                       AND LTRIM(f.secuencial_prov, '0')        = LTRIM(BTRIM(SPLIT_PART(c.documento_modificado, '-', 3)), '0')
                     ORDER BY (f.id_empresa = c.id_empresa) DESC, (f.tipo_comprobante = '01') DESC, f.id DESC
                     LIMIT 1
                ) modif ON true
                WHERE c.id_empresa = :id_empresa
                  AND c.eliminado = false
                  AND COALESCE(c.tipo_ambiente, '1') = '2'
                  AND c.fecha_emision BETWEEN :desde AND :hasta
                ORDER BY c.fecha_emision, c.id";
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Liquidaciones de compra del período (tipoComprobante = 03).
     * Usa fecha_emision como fecha de registro/emisión.
     */
    public function getLiquidaciones(int $idEmpresa, string $desde, string $hasta): array
    {
        $sql = "SELECT l.id,
                       'liquidacion' AS origen,
                       '03' AS tipo_comprobante,
                       l.numero_autorizacion,
                       l.establecimiento AS establecimiento_prov,
                       l.punto_emision   AS punto_emision_prov,
                       l.secuencial      AS secuencial_prov,
                       l.fecha_emision,
                       l.fecha_emision AS fecha_registro,
                       l.importe_total,
                       false AS parte_relacionada,
                       NULL  AS documento_modificado,
                       -- Pago al exterior: servicios de un no residente (proveedor
                       -- con identificación del exterior). Una liquidación anterior a
                       -- estos campos queda en NULL y se reporta como pago local.
                       COALESCE(l.pago_loc_ext, '01') AS pago_loc_ext,
                       l.cod_pais_pago,
                       l.aplic_conv_dob_trib,
                       l.pag_ext_suj_ret_nor_leg,
                       " . $this->columnaConceptoExterior('liquidaciones_cabecera', 'l') . " AS cod_ret_air_exterior,
                       p.tipo_id_proveedor,
                       p.identificacion AS prov_identificacion,
                       p.razon_social   AS prov_razon_social,
                       p.relacionado    AS prov_relacionado,
                       p.tipo_empresa   AS prov_tipo_empresa,
                       st.codigo        AS cod_sustento,
                       imp.base_no_gra_iva, imp.base_imponible_0, imp.base_imponible_grav,
                       imp.base_imponible_exe, imp.monto_iva, imp.monto_ice
                FROM liquidaciones_cabecera l
                INNER JOIN proveedores p ON p.id = l.id_proveedor
                LEFT  JOIN sustento_tributario st ON st.id = l.id_sustento_tributario
                LEFT  JOIN LATERAL (
                    SELECT
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '6' THEN di.base_imponible END), 0) AS base_no_gra_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '0' THEN di.base_imponible END), 0) AS base_imponible_0,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.base_imponible END), 0) AS base_imponible_grav,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '7' THEN di.base_imponible END), 0) AS base_imponible_exe,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.valor END), 0) AS monto_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '3' THEN di.valor END), 0) AS monto_ice
                    FROM liquidaciones_detalle d
                    INNER JOIN liquidaciones_detalle_impuestos di ON di.id_detalle = d.id
                    WHERE d.id_cabecera = l.id
                ) imp ON true
                WHERE l.id_empresa = :id_empresa
                  AND l.eliminado = false
                  AND COALESCE(l.tipo_ambiente, '1') = '2'
                  AND l.fecha_emision BETWEEN :desde AND :hasta
                ORDER BY l.fecha_emision, l.id";
        return $this->query($sql, [
            ':id_empresa' => $idEmpresa,
            ':desde'      => $desde,
            ':hasta'      => $hasta,
        ])->fetchAll();
    }

    /**
     * Retenciones (cabecera + detalle) atadas a un conjunto de documentos.
     *
     * @param string $columnaVinculo 'id_compra' o 'id_liquidacion'
     * @param int[]  $ids            IDs de compras/liquidaciones
     * @return array Filas planas cabecera+detalle (indexar por id en el Service)
     */
    public function getRetenciones(int $idEmpresa, string $columnaVinculo, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === [] || !in_array($columnaVinculo, ['id_compra', 'id_liquidacion'], true)) {
            return [];
        }

        $place = [];
        $params = [':id_empresa' => $idEmpresa];
        foreach ($ids as $i => $idv) {
            $ph = ":d{$i}";
            $place[] = $ph;
            $params[$ph] = $idv;
        }
        $inList = implode(',', $place);

        $sql = "SELECT rc.id AS id_retencion,
                       rc.{$columnaVinculo} AS id_documento,
                       rc.establecimiento, rc.punto_emision, rc.secuencial,
                       rc.numero_autorizacion, rc.fecha_emision,
                       rc.fecha_emision_doc_sustento,
                       rd.codigo_impuesto, rd.codigo_retencion, rd.concepto,
                       rd.base_imponible, rd.porcentaje_retener, rd.valor_retenido,
                       " . CruceRetencionSri::codigoSri('rsc', 'rd.codigo_retencion') . " AS codigo_sri
                FROM retencion_compra_cabecera rc
                INNER JOIN retencion_compra_detalle rd ON rd.id_retencion = rc.id
                " . CruceRetencionSri::joinLateral('rd.codigo_retencion', 'rd.id_retencion_sri', 'rsc') . "
                WHERE rc.id_empresa = :id_empresa
                  AND rc.eliminado = false
                  AND rc.estado <> 'anulada'
                  AND rc.{$columnaVinculo} IN ({$inList})
                ORDER BY rc.{$columnaVinculo}, rc.fecha_emision, rc.id, rd.id";
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Formas de pago de un conjunto de documentos.
     *
     * @param string $tabla     'compras_pagos' o 'liquidaciones_pagos'
     * @param string $columnaFk 'id_compra' o 'id_cabecera'
     * @param int[]  $ids
     * @return array Filas (id_documento, forma_pago)
     */
    public function getFormasPago(string $tabla, string $columnaFk, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []
            || !in_array($tabla, ['compras_pagos', 'liquidaciones_pagos', 'ventas_pagos'], true)
            || !in_array($columnaFk, ['id_compra', 'id_cabecera', 'id_venta'], true)) {
            return [];
        }

        $place = [];
        $params = [];
        foreach ($ids as $i => $idv) {
            $ph = ":p{$i}";
            $place[] = $ph;
            $params[$ph] = $idv;
        }
        $inList = implode(',', $place);

        $sql = "SELECT {$columnaFk} AS id_documento, forma_pago, total
                FROM {$tabla}
                WHERE {$columnaFk} IN ({$inList})
                ORDER BY {$columnaFk}, id";
        return $this->query($sql, $params)->fetchAll();
    }

    // ── VENTAS ───────────────────────────────────────────────────────────────

    /**
     * Ventas (facturas emitidas y autorizadas) del período, por fecha de emisión.
     * Una fila por factura, con bases IVA/ICE agregadas desde ventas_detalle_impuestos.
     * El Service las agrupa por cliente + tipoComprobante + tipoEmisión.
     */
    public function getVentas(int $idEmpresa, string $desde, string $hasta): array
    {
        $sql = "SELECT v.id,
                       v.establecimiento, v.punto_emision, v.secuencial,
                       v.clave_acceso, v.importe_total,
                       c.tipo_id       AS cli_tipo_id,
                       c.identificacion AS cli_identificacion,
                       c.nombre        AS cli_nombre,
                       imp.base_no_gra_iva, imp.base_imponible_0, imp.base_imponible_grav,
                       imp.base_imponible_exe, imp.monto_iva, imp.monto_ice
                FROM ventas_cabecera v
                INNER JOIN clientes c ON c.id = v.id_cliente
                LEFT  JOIN LATERAL (
                    SELECT
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '6' THEN di.base_imponible END), 0) AS base_no_gra_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '0' THEN di.base_imponible END), 0) AS base_imponible_0,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.base_imponible END), 0) AS base_imponible_grav,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '7' THEN di.base_imponible END), 0) AS base_imponible_exe,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.valor END), 0) AS monto_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '3' THEN di.valor END), 0) AS monto_ice
                    FROM ventas_detalle d
                    INNER JOIN ventas_detalle_impuestos di ON di.id_venta_detalle = d.id
                    WHERE d.id_venta = v.id
                ) imp ON true
                WHERE v.id_empresa = :id_empresa
                  AND v.eliminado = false
                  AND v.estado = 'autorizado'
                  AND COALESCE(v.tipo_ambiente, '1') = '2'
                  AND v.fecha_emision BETWEEN :desde AND :hasta
                ORDER BY v.id";
        return $this->query($sql, [
            ':id_empresa' => $idEmpresa,
            ':desde'      => $desde,
            ':hasta'      => $hasta,
        ])->fetchAll();
    }

    /**
     * Terceros reembolsados (bloque <reembolsos> recibido) de un lote de compras,
     * con sus bases agregadas por tarifa — para el bloque *Reemb del ATS-Compras
     * cuando cod_doc_reembolso = 41. Una fila por tercero.
     * @param int[] $idsCompra
     */
    public function getReembolsoTercerosCompras(int $idEmpresa, array $idsCompra): array
    {
        $idsCompra = array_values(array_unique(array_map('intval', $idsCompra)));
        if ($idsCompra === []) {
            return [];
        }
        $place = [];
        $params = [];
        foreach ($idsCompra as $i => $idc) {
            $ph = ":c{$i}";
            $place[] = $ph;
            $params[$ph] = $idc;
        }
        $inList = implode(',', $place);

        $sql = "SELECT rt.id, rt.id_compra,
                       rt.tipo_identificacion_proveedor_reembolso,
                       rt.identificacion_proveedor_reembolso,
                       rt.cod_doc_reembolso,
                       rt.estab_doc_reembolso, rt.pto_emi_doc_reembolso, rt.secuencial_doc_reembolso,
                       rt.fecha_emision_doc_reembolso, rt.numero_autorizacion_doc_reemb,
                       COALESCE(SUM(CASE WHEN ti.codigo_porcentaje = '0' THEN ti.base_imponible END), 0) AS base_imponible_reemb,
                       COALESCE(SUM(CASE WHEN ti.codigo_porcentaje NOT IN ('0','6','7') THEN ti.base_imponible END), 0) AS base_imp_grav_reemb,
                       COALESCE(SUM(CASE WHEN ti.codigo_porcentaje = '6' THEN ti.base_imponible END), 0) AS base_no_gra_iva_reemb,
                       COALESCE(SUM(CASE WHEN ti.codigo_porcentaje = '7' THEN ti.base_imponible END), 0) AS base_imp_exe_reemb,
                       COALESCE(SUM(ti.valor), 0) AS monto_iva_reemb
                FROM compras_reembolso_terceros rt
                LEFT JOIN compras_reembolso_terceros_impuestos ti ON ti.id_compra_tercero = rt.id
                WHERE rt.id_compra IN ($inList) AND rt.eliminado = false
                GROUP BY rt.id
                ORDER BY rt.id_compra, rt.id";
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Facturas de Reembolso emitidas del período (tipoComprobante ATS = 41,
     * "Comprobante de venta emitido por reembolso" — Tabla 4 SRI). Se reportan
     * aparte de las ventas normales (que van con tipoComprobante 18): mismo
     * patrón que getVentas(), agregando bases por tarifa desde
     * factura_reembolso_detalle_impuestos. El código 6 "No objeto de impuesto"
     * (líneas de reembolso puro) cae en base_no_gra_iva, tal como en Compras.
     */
    public function getVentasReembolso(int $idEmpresa, string $desde, string $hasta): array
    {
        $sql = "SELECT fr.id,
                       fr.establecimiento, fr.punto_emision, fr.secuencial,
                       fr.clave_acceso, fr.importe_total,
                       c.tipo_id       AS cli_tipo_id,
                       c.identificacion AS cli_identificacion,
                       c.nombre        AS cli_nombre,
                       imp.base_no_gra_iva, imp.base_imponible_0, imp.base_imponible_grav,
                       imp.base_imponible_exe, imp.monto_iva, imp.monto_ice
                FROM factura_reembolso_cabecera fr
                INNER JOIN clientes c ON c.id = fr.id_cliente
                LEFT  JOIN LATERAL (
                    SELECT
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '6' THEN di.base_imponible END), 0) AS base_no_gra_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '0' THEN di.base_imponible END), 0) AS base_imponible_0,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.base_imponible END), 0) AS base_imponible_grav,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje = '7' THEN di.base_imponible END), 0) AS base_imponible_exe,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '2' AND di.codigo_porcentaje NOT IN ('0','6','7') THEN di.valor END), 0) AS monto_iva,
                        COALESCE(SUM(CASE WHEN di.codigo_impuesto = '3' THEN di.valor END), 0) AS monto_ice
                    FROM factura_reembolso_detalle d
                    INNER JOIN factura_reembolso_detalle_impuestos di ON di.id_factura_reembolso_detalle = d.id
                    WHERE d.id_factura_reembolso = fr.id
                ) imp ON true
                WHERE fr.id_empresa = :id_empresa
                  AND fr.eliminado = false
                  AND fr.estado = 'autorizado'
                  AND COALESCE(fr.tipo_ambiente, '1') = '2'
                  AND fr.fecha_emision BETWEEN :desde AND :hasta
                ORDER BY fr.id";
        return $this->query($sql, [
            ':id_empresa' => $idEmpresa,
            ':desde'      => $desde,
            ':hasta'      => $hasta,
        ])->fetchAll();
    }

    /**
     * Retenciones que los clientes nos practicaron, por venta.
     * @param int[] $idsVenta
     * @return array Filas (id_venta, codigo_impuesto, valor_retenido)
     */
    public function getRetencionesVenta(int $idEmpresa, array $idsVenta): array
    {
        $idsVenta = array_values(array_unique(array_map('intval', $idsVenta)));
        if ($idsVenta === []) {
            return [];
        }
        $place = [];
        $params = [':id_empresa' => $idEmpresa];
        foreach ($idsVenta as $i => $idv) {
            $ph = ":v{$i}";
            $place[] = $ph;
            $params[$ph] = $idv;
        }
        $inList = implode(',', $place);

        $sql = "SELECT rc.id_venta, rd.codigo_impuesto, rd.valor_retenido
                FROM retencion_venta_cabecera rc
                INNER JOIN retencion_venta_detalle rd ON rd.id_retencion = rc.id
                WHERE rc.id_empresa = :id_empresa
                  AND rc.eliminado = false
                  AND rc.id_venta IN ({$inList})";
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Catálogo global de sustentos tributarios: código → tipos de comprobante en
     * los que el SRI lo admite (columna `sustento_tributario.tipo_comprobante`).
     *
     * Es un catálogo GLOBAL del sistema (sin `id_empresa`), por lo que no se
     * filtra por empresa. Lo usan el Service (para no asumir un sustento que el
     * SRI rechaza cuando la compra no lo tiene registrado) y el validador (para
     * detectar combinaciones sustento/comprobante inválidas antes de cargar).
     *
     * @return array<string, string[]>  ['01' => ['01','03','04',…], …]
     */
    public function getSustentosPermitidos(): array
    {
        $sql = "SELECT codigo, tipo_comprobante
                FROM sustento_tributario
                WHERE status = 1";
        $out = [];
        foreach ($this->query($sql)->fetchAll() as $r) {
            $cod = trim((string) $r['codigo']);
            if ($cod === '') {
                continue;
            }
            $tipos = [];
            foreach (explode(',', (string) $r['tipo_comprobante']) as $t) {
                $t = trim($t);
                if ($t !== '') {
                    $tipos[] = strlen($t) < 2 ? str_pad($t, 2, '0', STR_PAD_LEFT) : $t;
                }
            }
            $out[str_pad($cod, 2, '0', STR_PAD_LEFT)] = $tipos;
        }
        ksort($out);
        return $out;
    }

    /** Códigos de establecimiento activos del RUC (para ventasEstablecimiento). */
    public function getEstablecimientos(int $idEmpresa): array
    {
        $sql = "SELECT codigo
                FROM empresa_establecimiento
                WHERE id_empresa = :id_empresa AND eliminado = false
                ORDER BY codigo";
        return array_column($this->query($sql, [':id_empresa' => $idEmpresa])->fetchAll(), 'codigo');
    }

    /**
     * Comprobantes anulados del período (por fecha de emisión).
     * Por ahora, facturas de venta con estado anulado (tipoComprobante 01).
     */
    public function getAnulados(int $idEmpresa, string $desde, string $hasta): array
    {
        $sql = "SELECT '01' AS tipo_comprobante,
                       establecimiento, punto_emision, secuencial, clave_acceso
                FROM ventas_cabecera
                WHERE id_empresa = :id_empresa
                  AND eliminado = false
                  AND estado IN ('anulado','anulada')
                  AND COALESCE(tipo_ambiente, '1') = '2'
                  AND fecha_emision BETWEEN :desde AND :hasta
                ORDER BY establecimiento, punto_emision, secuencial";
        return $this->query($sql, [
            ':id_empresa' => $idEmpresa,
            ':desde'      => $desde,
            ':hasta'      => $hasta,
        ])->fetchAll();
    }

    // ── Historial del periodo y presentaciones en el SRI ─────────────────────

    /** @param int[] $ids @return array{0:string,1:array} "IN (...)" y sus parámetros */
    private function inEmpresas(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $ph = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $ph[] = ":e{$i}";
            $params[":e{$i}"] = $id;
        }
        return [$ph === [] ? '(NULL)' : '(' . implode(',', $ph) . ')', $params];
    }

    /**
     * Generaciones y descargas del ATS de un periodo, tomadas de la auditoría
     * (log_sistema, tabla 'ats', datos_nuevos.periodo = 'mm/aaaa'). Las más
     * recientes primero.
     *
     * @param int[] $idsEmpresa Empresas del mismo RUC accesibles al usuario
     */
    public function getHistorialPeriodo(array $idsEmpresa, string $periodo, int $limite = 20): array
    {
        [$in, $params] = $this->inEmpresas($idsEmpresa);
        $params[':periodo'] = $periodo;
        $params[':limite']  = max(1, $limite);
        $sql = "SELECT l.accion, l.created_at, l.datos_nuevos, u.nombre AS usuario
                  FROM log_sistema l
                  LEFT JOIN usuarios u ON u.id = l.id_usuario
                 WHERE l.tabla_afectada = 'ats'
                   AND l.accion IN ('generar', 'descargar')
                   AND l.id_empresa IN {$in}
                   AND l.datos_nuevos ->> 'periodo' = :periodo
                 ORDER BY l.created_at DESC
                 LIMIT :limite";
        return $this->query($sql, $params)->fetchAll();
    }

    /** ¿Ya corrió el SQL de ats_presentaciones? Sin la tabla, el módulo solo no marca. */
    public function hayTablaPresentaciones(): bool
    {
        return $this->tablaExiste('ats_presentaciones');
    }

    /**
     * Presentaciones vigentes de un periodo en todo el RUC (original y sustitutivas).
     *
     * @param int[] $idsEmpresa
     */
    public function getPresentaciones(array $idsEmpresa, string $anio, string $mes): array
    {
        if (!$this->hayTablaPresentaciones()) {
            return [];
        }
        [$in, $params] = $this->inEmpresas($idsEmpresa);
        $params[':anio'] = (int) $anio;
        $params[':mes']  = $mes;
        $sql = "SELECT p.id, p.id_empresa, p.anio, p.mes, p.semestral, p.tipo, p.fecha_presentacion,
                       p.numero_comprobante, p.observacion, p.created_at, u.nombre AS usuario
                  FROM ats_presentaciones p
                  LEFT JOIN usuarios u ON u.id = p.created_by
                 WHERE p.id_empresa IN {$in}
                   AND p.eliminado = false
                   AND p.anio = :anio
                   AND p.mes = :mes
                 ORDER BY p.fecha_presentacion, p.id";
        return $this->query($sql, $params)->fetchAll();
    }

    /** Una presentación vigente de alguna empresa del grupo (para quitar la marca). */
    public function getPresentacion(int $id, array $idsEmpresa): ?array
    {
        if (!$this->hayTablaPresentaciones()) {
            return null;
        }
        [$in, $params] = $this->inEmpresas($idsEmpresa);
        $params[':id'] = $id;
        $row = $this->query(
            "SELECT * FROM ats_presentaciones WHERE id = :id AND id_empresa IN {$in} AND eliminado = false",
            $params
        )->fetch();
        return $row ?: null;
    }

    public function insertPresentacion(array $d): int
    {
        $this->query(
            "INSERT INTO ats_presentaciones
                (id_empresa, anio, mes, semestral, tipo, fecha_presentacion, numero_comprobante, observacion,
                 created_at, created_by, eliminado)
             VALUES (:id_empresa, :anio, :mes, :semestral, :tipo, :fecha, :numero, :observacion,
                 NOW(), :created_by, false)",
            [
                ':id_empresa'  => $d['id_empresa'],
                ':anio'        => $d['anio'],
                ':mes'         => $d['mes'],
                ':semestral'   => $d['semestral'] ? 'true' : 'false',
                ':tipo'        => $d['tipo'],
                ':fecha'       => $d['fecha_presentacion'],
                ':numero'      => $d['numero_comprobante'],
                ':observacion' => $d['observacion'],
                ':created_by'  => $d['created_by'],
            ]
        );
        return (int) $this->db->lastInsertId('ats_presentaciones_id_seq');
    }

    public function eliminarPresentacion(int $id, int $idUsuario): void
    {
        $this->query(
            "UPDATE ats_presentaciones
                SET eliminado = true, deleted_at = NOW(), deleted_by = :u, updated_at = NOW(), updated_by = :u2
              WHERE id = :id AND eliminado = false",
            [':id' => $id, ':u' => $idUsuario, ':u2' => $idUsuario]
        );
    }
}
