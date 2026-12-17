<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\FiltrosBusqueda;
use App\repositories\BaseRepository;
use App\Traits\AmbienteEmpresaTrait;
use App\Traits\ExpansionTerceroTrait;
use PDO;

class CuentasPorPagarRepository extends BaseRepository
{
    use AmbienteEmpresaTrait;
    use ExpansionTerceroTrait;

    public function __construct()
    {
        parent::__construct('compras_cabecera');
    }

    // ─────────────────────────────────────────────────────────────────────
    // ALCANCE POR EMPRESA (una empresa o varios establecimientos del mismo RUC)
    //
    // Los listados/agregados reciben `int|array $idsEmpresa`: la empresa activa
    // (int, comportamiento normal) o los establecimientos del grupo RUC cuando
    // la matriz pide el consolidado (lo resuelve el controller con
    // EmpresaRepository::getIdsConsolidadoDesdeMatriz, nunca el cliente).
    // ─────────────────────────────────────────────────────────────────────

    /** Normaliza el alcance a lista de ids enteros positivos, sin repetidos y nunca vacía. */
    private function idsEmpresa(int|array $idsEmpresa): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsEmpresa), static fn ($i) => $i > 0)));
        if (!$ids) {
            throw new \InvalidArgumentException('Cuentas por Pagar: id_empresa requerido.');
        }
        return $ids;
    }

    /** Lista para interpolar en `IN (...)` (ids ya validados como enteros por idsEmpresa()). */
    private function sqlIn(array $ids): string
    {
        return implode(',', $ids);
    }

    /**
     * Placeholders `:prefijo0,:prefijo1,…` para un IN con PDO (pgsql no admite repetir un
     * placeholder, por eso cada IN lleva su prefijo). Registra los valores en $params.
     */
    private function phIn(array $ids, string $prefijo, array &$params): string
    {
        $ph = [];
        foreach (array_values($ids) as $i => $id) {
            $k = ":{$prefijo}{$i}";
            $ph[] = $k;
            $params[$k] = $id;
        }
        return implode(',', $ph);
    }

    /**
     * El documento pertenece al ambiente actual de SU PROPIA empresa: en el consolidado
     * cada establecimiento puede estar en un ambiente distinto y debe filtrarse contra
     * el suyo.
     *
     * Lo resuelve AmbienteEmpresaTrait con pares literales `(id_empresa, tipo_ambiente)`
     * en vez de una subconsulta correlacionada por fila. La versión correlacionada le
     * impedía a PostgreSQL estimar cuántas filas sobreviven (calculaba 30 donde había
     * 6.193), y con esa estimación elegía un Nested Loop contra el CTE de pagos: 38,7
     * millones de comparaciones y 10.922 ms para devolver 4 documentos, frente a 102 ms
     * con el ambiente como literal. Ver el trait para el detalle.
     */
    private function condAmbiente(string $alias, array $ids): string
    {
        // Regla de reportes: solo documentos de PRODUCCIÓN, en todos los establecimientos
        // del consolidado (ver App\Helpers\AmbienteReporte). Literal: el planificador
        // estima bien la selectividad, igual que con los pares de AmbienteEmpresaTrait.
        return \App\Helpers\AmbienteReporte::condicion($alias);
    }

    /**
     * Columnas que identifican el establecimiento dueño de la fila (badge en el consolidado).
     * `id_empresa` sale del documento ($aliasDoc), no de `empresas`: el JOIN a empresas es
     * LEFT para que un documento nunca desaparezca del listado por su empresa.
     */
    private function colsEstablecimiento(string $aliasDoc, string $aliasEmp = 'emp'): string
    {
        return "{$aliasDoc}.id_empresa AS id_empresa,
                COALESCE({$aliasEmp}.establecimiento, '') AS establecimiento,
                COALESCE(NULLIF({$aliasEmp}.nombre_comercial, ''), {$aliasEmp}.nombre, '') AS empresa_nombre";
    }

    // ─────────────────────────────────────────────────────────────────────
    // CTEs reutilizables
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Saldo de una liquidación (alias `l`): 0 si está marcada como pagada en el sistema anterior
     * (liquidaciones migradas hasta 2020, ver App\Helpers\LiquidacionPagoAnterior).
     */
    private function saldoLiq(string $expr): string
    {
        return \App\Helpers\LiquidacionPagoAnterior::saldo('l', $expr);
    }

    /**
     * CTE que acumula lo pagado desde egresos_detalle hasta una fecha de corte opcional.
     * $idEmpresa: filtra por empresa (multiempresa, §4) — sin esto el GROUP BY sumaba
     * los pagos de TODAS las empresas del sistema en cada consulta del reporte (mismo
     * problema encontrado y corregido en ReporteVentasRepository/CuentasPorCobrarRepository
     * y afines). Se interpola directo (int validado por el tipo del parámetro).
     */
    private function getCtePagado(array $idsEmpresa, ?string $fechaHasta = null): string
    {
        $filtroFecha = $fechaHasta ? "AND ec.fecha_emision <= :pagado_hasta" : '';
        return "
            SELECT ed.tipo_documento,
                   ed.id_referencia_documento AS id_doc,
                   SUM(ed.monto_pagado)        AS total_pagado
            FROM egresos_detalle ed
            INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
            WHERE ed.tipo_documento IN ('COMPRA','LIQUIDACION','IMPORTACION')
              AND ec.estado    != 'anulado'
              AND ec.eliminado  = false
              AND ed.eliminado  = false
              AND ec.id_empresa IN ({$this->sqlIn($idsEmpresa)})
              {$filtroFecha}
            GROUP BY ed.tipo_documento, ed.id_referencia_documento
        ";
    }

    /**
     * CTE que suma NC/ND de compras_cabecera hasta una fecha de corte opcional.
     * $idEmpresa: mismo motivo que getCtePagado. El JOIN externo ya comparaba
     * nn.id_empresa = c.id_empresa (no había bug de datos cruzados entre empresas),
     * pero igual agregaba TODAS las NC/ND del sistema en cada consulta.
     */
    private function getCteNcNd(array $idsEmpresa, ?string $fechaHasta = null): string
    {
        $filtroFecha = $fechaHasta ? "AND nc.fecha_emision <= :nc_nd_hasta" : '';
        return "
            SELECT nc.id_empresa,
                   nc.id_proveedor,
                   nc.documento_modificado,
                   SUM(CASE WHEN nc.tipo_comprobante = '04' THEN nc.importe_total ELSE 0 END) AS total_nc,
                   SUM(CASE WHEN nc.tipo_comprobante = '05' THEN nc.importe_total ELSE 0 END) AS total_nd
            FROM compras_cabecera nc
            WHERE nc.tipo_comprobante IN ('04','05')
              AND nc.eliminado = false
              AND nc.id_empresa IN ({$this->sqlIn($idsEmpresa)})
              {$filtroFecha}
            GROUP BY nc.id_empresa, nc.id_proveedor, nc.documento_modificado
        ";
    }

    /**
     * CTE que suma retenciones autorizadas hasta una fecha de corte opcional.
     * $idEmpresa: mismo motivo que getCtePagado.
     */
    private function getCteRetenciones(array $idsEmpresa, ?string $fechaHasta = null): string
    {
        $filtroFecha = $fechaHasta ? "AND r.fecha_emision <= :ret_hasta" : '';
        // Cubre dos vías de enlace: id_compra/id_liquidacion directo (flujo normal) y
        // num_doc_sustento por dígitos contra compras_cabecera (retenciones migradas, sin id_compra).
        return "
            SELECT tmp.id_compra, tmp.id_liquidacion, SUM(tmp.monto) AS total_retenido
            FROM (
                SELECT r.id_compra, r.id_liquidacion, r.total_retenido AS monto, r.id AS id_ret
                FROM retencion_compra_cabecera r
                WHERE r.eliminado = false
                  AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                  AND (r.id_compra IS NOT NULL OR r.id_liquidacion IS NOT NULL)
                  AND r.id_empresa IN ({$this->sqlIn($idsEmpresa)})
                  {$filtroFecha}

                UNION

                SELECT c2.id AS id_compra, NULL::int AS id_liquidacion, r.total_retenido AS monto, r.id AS id_ret
                FROM retencion_compra_cabecera r
                JOIN compras_cabecera c2
                     ON regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g')
                        = regexp_replace(CONCAT(c2.establecimiento_prov,'-',c2.punto_emision_prov,'-',c2.secuencial_prov), '[^0-9]', '', 'g')
                    AND c2.id_empresa = r.id_empresa
                    AND c2.id_proveedor = r.id_proveedor -- el número se repite entre proveedores
                    AND c2.eliminado  = false
                WHERE r.eliminado = false
                  AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                  AND r.id_compra IS NULL AND r.id_liquidacion IS NULL
                  AND r.num_doc_sustento IS NOT NULL AND r.num_doc_sustento <> ''
                  AND r.id_empresa IN ({$this->sqlIn($idsEmpresa)})
                  {$filtroFecha}
            ) tmp
            GROUP BY tmp.id_compra, tmp.id_liquidacion
        ";
    }

    /**
     * Agrega los parámetros de fecha de corte para los tres CTEs y devuelve la fecha.
     */
    private function aplicarFechaCorteCtEs(array $filtros, array &$params): ?string
    {
        $fechaHasta = $filtros['fecha_hasta'] ?? null;
        if ($fechaHasta) {
            $params[':pagado_hasta'] = $fechaHasta;
            $params[':nc_nd_hasta']  = $fechaHasta;
            $params[':ret_hasta']    = $fechaHasta;
        }
        return $fechaHasta ?: null;
    }

    // ─────────────────────────────────────────────────────────────────────
    // VENCIMIENTO (selector "Vencimiento según" de la pantalla)
    //   - DOCUMENTO (por defecto): el plazo de las formas de pago del documento
    //     (compras_pagos / liquidaciones_pagos; importación: plazo_dias); el saldo
    //     inicial, su fecha de vencimiento.
    //   - PROVEEDOR: el plazo configurado HOY en la ficha del proveedor
    //     (`proveedores.plazo`, en días), contado desde la emisión.
    //   - EMISION: sin crédito; vence el mismo día de emisión.
    // Decide la mora, Vencidas / Al día, las tarjetas y la vista Por antigüedad.
    // ─────────────────────────────────────────────────────────────────────

    /** Modo de vencimiento normalizado (lista blanca: se interpola en el SQL). */
    public static function modoVencimiento(array $filtros): string
    {
        $m = strtoupper(trim((string) ($filtros['vencimiento'] ?? '')));
        return in_array($m, ['PROVEEDOR', 'EMISION'], true) ? $m : 'DOCUMENTO';
    }

    /**
     * Fecha de vencimiento para los modos PROVEEDOR y EMISION (null en DOCUMENTO, que
     * sigue con la expresión propia de cada tipo de documento). Mismo tipo que las
     * expresiones de siempre (fecha + intervalo = timestamp).
     */
    private function vencimientoAlterno(array $filtros, string $exprEmision, string $exprIdProveedor): ?string
    {
        return match (self::modoVencimiento($filtros)) {
            'PROVEEDOR' => "(({$exprEmision}) + INTERVAL '1 day' * " . $this->sqlDiasAcotados("(SELECT pv_dc.plazo FROM proveedores pv_dc WHERE pv_dc.id = {$exprIdProveedor})") . ")",
            'EMISION'   => "(({$exprEmision}) + INTERVAL '0 day')",
            default     => null,
        };
    }

    /** Fecha de vencimiento (date) de un saldo inicial `s` según el modo. */
    private function vencimientoSaldoInicial(array $filtros): string
    {
        $alt = $this->vencimientoAlterno($filtros, 's.fecha_emision', 's.id_proveedor');
        return $alt === null ? 's.fecha_vencimiento' : "({$alt})::date";
    }

    /**
     * Expresión SQL para calcular la fecha de vencimiento de una compra.
     * Toma el mayor plazo registrado en compras_pagos.
     */
    private function exprFechaVencCompra(string $aliasC = 'c', array $filtros = []): string
    {
        if ($alt = $this->vencimientoAlterno($filtros, "{$aliasC}.fecha_emision", "{$aliasC}.id_proveedor")) {
            return $alt;
        }
        $dias = $this->sqlDiasAcotados(
            "SELECT CASE cp.unidad_tiempo
                        WHEN 'meses' THEN cp.plazo::bigint * 30
                        WHEN 'anos'  THEN cp.plazo::bigint * 365
                        ELSE cp.plazo
                    END
             FROM compras_pagos cp
             WHERE cp.id_compra = {$aliasC}.id
             ORDER BY cp.plazo DESC LIMIT 1"
        );
        return "(
            SELECT {$aliasC}.fecha_emision + INTERVAL '1 day' * {$dias}
        )";
    }

    /**
     * Expresión SQL para calcular la fecha de vencimiento de una liquidación.
     */
    private function exprFechaVencLiquid(string $aliasL = 'l', array $filtros = []): string
    {
        if ($alt = $this->vencimientoAlterno($filtros, "{$aliasL}.fecha_emision", "{$aliasL}.id_proveedor")) {
            return $alt;
        }
        $dias = $this->sqlDiasAcotados(
            "SELECT CASE lp.unidad_tiempo
                        WHEN 'meses' THEN lp.plazo::bigint * 30
                        WHEN 'anos'  THEN lp.plazo::bigint * 365
                        ELSE lp.plazo
                    END
             FROM liquidaciones_pagos lp
             WHERE lp.id_cabecera = {$aliasL}.id
             ORDER BY lp.plazo DESC LIMIT 1"
        );
        return "(
            SELECT {$aliasL}.fecha_emision + INTERVAL '1 day' * {$dias}
        )";
    }

    /**
     * Expresión SQL para calcular la fecha de vencimiento de una factura del
     * proveedor del exterior (importaciones_factura_exterior.plazo_dias ya
     * está en días, a diferencia de compras_pagos/liquidaciones_pagos que
     * distinguen días/meses/años).
     */
    private function exprFechaVencImportacion(string $aliasF = 'fe', string $aliasIc = 'ic', array $filtros = []): string
    {
        $emision = "COALESCE({$aliasF}.fecha_factura, {$aliasIc}.fecha_nacionalizacion, {$aliasIc}.created_at::date)";
        if ($alt = $this->vencimientoAlterno($filtros, $emision, "{$aliasF}.id_proveedor")) {
            return $alt;
        }
        return "(
            COALESCE({$aliasF}.fecha_factura, {$aliasIc}.fecha_nacionalizacion, {$aliasIc}.created_at::date)
            + INTERVAL '1 day' * {$this->sqlDiasAcotados("{$aliasF}.plazo_dias")}
        )";
    }

    // ─────────────────────────────────────────────────────────────────────
    // REGISTROS PROPIOS (§6)
    //
    // Si el usuario NO tiene acceso total ('t') en el módulo, la deuda se limita a
    // los documentos que él registró. El id lo resuelve el controller desde el
    // permiso (CuentasPorPagarController::idUsuarioFiltro()) y viaja dentro de los
    // filtros: NUNCA llega del cliente.
    //
    // Cada fuente guarda al creador en la misma columna que filtra su módulo de
    // origen: compras e importaciones en `created_by`, liquidaciones en
    // `id_usuario`, y los saldos iniciales en `created_by`.
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Devuelve " AND {alias}.{columna} = :{ph}" cuando hay filtro de registros
     * propios, o cadena vacía si el usuario ve toda la empresa.
     *
     * Cada llamada usa su propio placeholder ($ph): el listado une tres consultas
     * en un mismo SQL y PDO no admite repetir un nombre de parámetro.
     */
    private function condUsuarioPropio(array $filtros, string $alias, string $columna, string $ph, array &$params): string
    {
        $idUsuario = (int) ($filtros['id_usuario_filtro'] ?? 0);
        if ($idUsuario <= 0) {
            return '';
        }
        $params[":{$ph}"] = $idUsuario;
        return " AND {$alias}.{$columna} = :{$ph}";
    }

    // ─────────────────────────────────────────────────────────────────────
    // ORDEN DE LAS FILAS
    //
    // El listado mezcla los documentos del SQL (compras, liquidaciones e
    // importaciones) con los saldos iniciales, así que el ORDER BY de la consulta
    // no manda: el orden final se aplica sobre el arreglo ya unido (ver el
    // controller). Como la pantalla, el Excel y el PDF parten de ese mismo
    // arreglo, los tres salen igual.
    //
    // La pantalla ordena haciendo clic en las cabeceras y manda la columna elegida
    // en `orden_col`/`orden_dir`; la lista blanca de abajo es la que decide qué se
    // acepta. El gemelo en el navegador es CXP_ORDEN (public/js/modulos/cuentas_por_pagar.js).
    // ─────────────────────────────────────────────────────────────────────

    /** Orden por defecto: cartera alfabética por proveedor (A-Z). */
    public const ORDEN_DEFECTO = ['proveedor_nombre', 'ASC'];

    /** A igualdad de la columna elegida, el documento más próximo a vencer primero. */
    private const ORDEN_DESEMPATES = ['fecha_vencimiento' => 'ASC', 'numero_documento' => 'ASC'];

    /**
     * Columnas por las que se puede ordenar el listado: clave (la misma que la vista
     * manda en `data-sort`) => definición para App\Helpers\OrdenFilas.
     */
    private static function ordenColumnas(): array
    {
        return [
            'numero_documento'  => ['tipo' => 'texto'],
            'tipo_fuente'       => ['tipo' => 'texto'],
            'proveedor_nombre'  => ['tipo' => 'texto'],
            'fecha_emision'     => ['tipo' => 'fecha'],
            'fecha_vencimiento' => ['tipo' => 'fecha'],
            'total'             => ['tipo' => 'numero'],
            'total_pagado'      => ['tipo' => 'numero'],
            // Columna "NC/Ret." de la tabla: notas de crédito + retenciones − notas de débito.
            'nc_ret'            => ['tipo' => 'numero', 'valor' => static fn (array $f): float =>
                (float) ($f['total_nc'] ?? 0) + (float) ($f['total_retenido'] ?? 0) - (float) ($f['total_nd'] ?? 0)],
            'saldo'             => ['tipo' => 'numero'],
            'dias_vencido'      => ['tipo' => 'numero'],
        ];
    }

    /** Aplica a las filas ya unificadas el orden pedido en los filtros. */
    public function ordenarFilas(array $filas, array $filtros): array
    {
        return \App\Helpers\OrdenFilas::aplicar(
            $filas,
            self::ordenColumnas(),
            self::ORDEN_DEFECTO,
            $filtros['orden_col'] ?? '',
            $filtros['orden_dir'] ?? '',
            self::ORDEN_DESEMPATES
        );
    }

    // ─────────────────────────────────────────────────────────────────────
    // CONSULTA PRINCIPAL
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Listado unificado de cuentas por pagar (facturas de compra + liquidaciones).
     */
    public function getListado(int|array $idsEmpresa, array $filtros): array
    {
        $ids = $this->idsEmpresa($idsEmpresa);
        [$whereExtra, $params, $in] = $this->buildWhereExtra($ids, $filtros);
        $fh = $this->aplicarFechaCorteCtEs($filtros, $params);

        $fvcExpr = $this->exprFechaVencCompra('c', $filtros);
        $fvlExpr = $this->exprFechaVencLiquid('l', $filtros);
        $fviExpr = $this->exprFechaVencImportacion('fe', 'ic', $filtros);

        // Todo comprobante que genera deuda (factura, nota de venta, doc. financiero, planilla…), no solo '01'.
        $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado'); // anuladas/rechazadas no son deuda
        $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado'); // incluye 'contabilizado'
        $sql = "
            WITH
            pagado AS (" . $this->getCtePagado($ids, $fh) . "),
            nc_nd  AS (" . $this->getCteNcNd($ids, $fh) . "),
            ret    AS (" . $this->getCteRetenciones($ids, $fh) . "),
            docs   AS (
                -- ── FACTURAS DE COMPRA ────────────────────────────────────
                SELECT
                    c.id,
                    'COMPRA'                                                      AS tipo_fuente,
                    {$this->colsEstablecimiento('c')},
                    c.id_proveedor,
                    p.razon_social                                                AS proveedor_nombre,
                    p.identificacion                                              AS proveedor_ruc,
                    COALESCE(p.email,   '')                                       AS proveedor_email,
                    COALESCE(p.telefono,'')                                       AS proveedor_telefono,
                    CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero_documento,
                    c.fecha_emision,
                    -- El total del documento incluye los valores de terceros (bomberos, tasa
                    -- de basura de las planillas de servicios básicos): es lo que se paga.
                    -- importe_total, sin ellos, sigue siendo el valor declarado al SRI.
                    c.importe_total + COALESCE(c.total_terceros, 0)                AS total,
                    COALESCE(pg.total_pagado, 0)                                  AS total_pagado,
                    COALESCE(nn.total_nc, 0)                                      AS total_nc,
                    COALESCE(nn.total_nd, 0)                                      AS total_nd,
                    COALESCE(ret.total_retenido, 0)                               AS total_retenido,
                    -- Valores recaudados por cuenta de terceros (planillas de luz/agua:
                    -- bomberos, tasa de basura). No son parte del importe declarado al SRI
                    -- pero sí se transfieren al proveedor, así que suman al saldo por pagar.
                    ROUND(c.importe_total
                        + COALESCE(c.total_terceros,  0)
                        - COALESCE(pg.total_pagado,   0)
                        - COALESCE(ret.total_retenido,0)
                        - COALESCE(nn.total_nc,       0)
                        + COALESCE(nn.total_nd,       0), 2)                         AS saldo,
                    {$fvcExpr}                                                    AS fecha_vencimiento
                FROM compras_cabecera c
                LEFT JOIN empresas emp
                  ON emp.id = c.id_empresa
                JOIN proveedores p
                  ON p.id = c.id_proveedor
                LEFT JOIN pagado pg
                  ON pg.tipo_documento = 'COMPRA'
                 AND pg.id_doc = c.id
                LEFT JOIN nc_nd nn
                  ON nn.id_empresa         = c.id_empresa
                 AND nn.id_proveedor       = c.id_proveedor
                 AND nn.documento_modificado = CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                LEFT JOIN ret
                  ON ret.id_compra = c.id
                 AND ret.id_liquidacion IS NULL
                WHERE c.id_empresa       IN ({$in['c']})
                  AND c.eliminado        = false
                  AND {$esCargo} AND {$compraVigente}
                  AND {$this->condAmbiente('c', $ids)}
                  {$this->condUsuarioPropio($filtros, 'c', 'created_by', 'prop_com', $params)}

                UNION ALL

                -- ── LIQUIDACIONES DE COMPRA ───────────────────────────────
                SELECT
                    l.id,
                    'LIQUIDACION'                                                 AS tipo_fuente,
                    {$this->colsEstablecimiento('l')},
                    l.id_proveedor,
                    p.razon_social                                                AS proveedor_nombre,
                    p.identificacion                                              AS proveedor_ruc,
                    COALESCE(p.email,   '')                                       AS proveedor_email,
                    COALESCE(p.telefono,'')                                       AS proveedor_telefono,
                    CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial) AS numero_documento,
                    l.fecha_emision,
                    l.importe_total                                               AS total,
                    COALESCE(pg.total_pagado, 0)                                  AS total_pagado,
                    0::numeric                                                    AS total_nc,
                    0::numeric                                                    AS total_nd,
                    COALESCE(ret.total_retenido, 0)                               AS total_retenido,
                    ROUND({$this->saldoLiq('l.importe_total - COALESCE(pg.total_pagado, 0) - COALESCE(ret.total_retenido, 0)')}, 2) AS saldo,
                    {$fvlExpr}                                                    AS fecha_vencimiento
                FROM liquidaciones_cabecera l
                LEFT JOIN empresas emp
                  ON emp.id = l.id_empresa
                JOIN proveedores p
                  ON p.id = l.id_proveedor
                LEFT JOIN pagado pg
                  ON pg.tipo_documento = 'LIQUIDACION'
                 AND pg.id_doc = l.id
                LEFT JOIN ret
                  ON ret.id_liquidacion = l.id
                 AND ret.id_compra IS NULL
                WHERE l.id_empresa    IN ({$in['l']})
                  AND l.eliminado     = false
                  AND {$liqVigente}
                  AND (l.tipo_ambiente IS NULL OR {$this->condAmbiente('l', $ids)})
                  {$this->condUsuarioPropio($filtros, 'l', 'id_usuario', 'prop_liq', $params)}

                UNION ALL

                -- ── FACTURAS DEL PROVEEDOR DEL EXTERIOR (IMPORTACIONES) ───
                SELECT
                    fe.id,
                    'IMPORTACION'                                                  AS tipo_fuente,
                    {$this->colsEstablecimiento('ic')},
                    fe.id_proveedor,
                    p.razon_social                                                 AS proveedor_nombre,
                    p.identificacion                                               AS proveedor_ruc,
                    COALESCE(p.email,   '')                                        AS proveedor_email,
                    COALESCE(p.telefono,'')                                        AS proveedor_telefono,
                    COALESCE(fe.numero_factura, ic.numero_importacion)             AS numero_documento,
                    COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date) AS fecha_emision,
                    fe.monto_usd                                                   AS total,
                    COALESCE(pg.total_pagado, 0)                                   AS total_pagado,
                    0::numeric                                                     AS total_nc,
                    0::numeric                                                     AS total_nd,
                    0::numeric                                                     AS total_retenido,
                    ROUND(fe.monto_usd - COALESCE(pg.total_pagado, 0), 2)                    AS saldo,
                    {$fviExpr}                                                     AS fecha_vencimiento
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic
                  ON ic.id = fe.id_importacion
                LEFT JOIN empresas emp
                  ON emp.id = ic.id_empresa
                JOIN proveedores p
                  ON p.id = fe.id_proveedor
                LEFT JOIN pagado pg
                  ON pg.tipo_documento = 'IMPORTACION'
                 AND pg.id_doc = fe.id
                WHERE fe.eliminado    = false
                  AND ic.eliminado    = false
                  AND ic.id_empresa   IN ({$in['i']})
                  AND {$this->condAmbiente('ic', $ids)}
                  {$this->condUsuarioPropio($filtros, 'fe', 'created_by', 'prop_imp', $params)}
            )
            SELECT
                d.*,
                COALESCE((CURRENT_DATE - d.fecha_vencimiento::date), 0) AS dias_vencido
            FROM docs d
            WHERE 1=1
                  {$whereExtra}
            -- d.id desempata: sin él, las filas con la misma fecha salen en orden
            -- arbitrario y cambian de posición entre cargas (el orden depende del plan).
            ORDER BY d.fecha_vencimiento ASC NULLS LAST, d.fecha_emision DESC, d.id DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Estadísticas para las tarjetas superiores.
     */
    public function getEstadisticas(int|array $idsEmpresa, array $filtros): array
    {
        $ids = $this->idsEmpresa($idsEmpresa);
        $filtrosSinEstado = array_merge($filtros, ['estado' => 'PENDIENTES']);
        [$whereExtra, $params, $in] = $this->buildWhereExtra($ids, $filtrosSinEstado);
        $fh = $this->aplicarFechaCorteCtEs($filtros, $params);

        $fvcExpr = $this->exprFechaVencCompra('c', $filtros);
        $fvlExpr = $this->exprFechaVencLiquid('l', $filtros);
        $fviExpr = $this->exprFechaVencImportacion('fe', 'ic', $filtros);

        // Todo comprobante que genera deuda (factura, nota de venta, doc. financiero, planilla…), no solo '01'.
        $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado'); // anuladas/rechazadas no son deuda
        $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado'); // incluye 'contabilizado'
        $sql = "
            WITH
            pagado AS (" . $this->getCtePagado($ids, $fh) . "),
            nc_nd  AS (" . $this->getCteNcNd($ids, $fh) . "),
            ret    AS (" . $this->getCteRetenciones($ids, $fh) . "),
            docs   AS (
                SELECT c.id_proveedor,
                       'COMPRA'::text                                              AS tipo_fuente,
                       c.fecha_emision,
                       -- + total_terceros: los rubros de terceros de las planillas de
                       -- servicios básicos se pagan junto con la factura (ver listado).
                       ROUND(c.importe_total
                           + COALESCE(c.total_terceros,  0)
                           - COALESCE(pg.total_pagado,   0)
                           - COALESCE(ret.total_retenido,0)
                           - COALESCE(nn.total_nc,       0)
                           + COALESCE(nn.total_nd,       0), 2) AS saldo,
                       {$fvcExpr} AS fecha_vencimiento
                FROM compras_cabecera c
                JOIN proveedores p ON p.id = c.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='COMPRA' AND pg.id_doc=c.id
                LEFT JOIN nc_nd nn  ON nn.id_empresa=c.id_empresa AND nn.id_proveedor=c.id_proveedor
                                   AND nn.documento_modificado=CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                LEFT JOIN ret      ON ret.id_compra=c.id AND ret.id_liquidacion IS NULL
                WHERE c.id_empresa IN ({$in['c']}) AND c.eliminado=false AND {$esCargo} AND {$compraVigente}
                  AND {$this->condAmbiente('c', $ids)}
                  {$this->condUsuarioPropio($filtros, 'c', 'created_by', 'prop_com_ag', $params)}

                UNION ALL

                SELECT l.id_proveedor,
                       'LIQUIDACION'::text                                         AS tipo_fuente,
                       l.fecha_emision,
                       ROUND({$this->saldoLiq('l.importe_total - COALESCE(pg.total_pagado, 0) - COALESCE(ret.total_retenido, 0)')}, 2) AS saldo,
                       {$fvlExpr} AS fecha_vencimiento
                FROM liquidaciones_cabecera l
                JOIN proveedores p ON p.id = l.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='LIQUIDACION' AND pg.id_doc=l.id
                LEFT JOIN ret      ON ret.id_liquidacion=l.id AND ret.id_compra IS NULL
                WHERE l.id_empresa IN ({$in['l']}) AND l.eliminado=false
                  AND {$liqVigente}
                  AND (l.tipo_ambiente IS NULL OR {$this->condAmbiente('l', $ids)})
                  {$this->condUsuarioPropio($filtros, 'l', 'id_usuario', 'prop_liq_ag', $params)}

                UNION ALL

                SELECT fe.id_proveedor,
                       'IMPORTACION'::text                                         AS tipo_fuente,
                       COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date) AS fecha_emision,
                       ROUND(fe.monto_usd - COALESCE(pg.total_pagado, 0), 2) AS saldo,
                       {$fviExpr} AS fecha_vencimiento
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                JOIN proveedores p ON p.id = fe.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='IMPORTACION' AND pg.id_doc=fe.id
                WHERE ic.id_empresa IN ({$in['i']}) AND fe.eliminado=false AND ic.eliminado=false
                  AND {$this->condAmbiente('ic', $ids)}
                  {$this->condUsuarioPropio($filtros, 'fe', 'created_by', 'prop_imp_ag', $params)}
            )
            SELECT
                COUNT(*) AS total_docs,
                SUM(CASE WHEN saldo > 0 THEN saldo ELSE 0 END) AS total_saldo,
                SUM(CASE WHEN saldo > 0 AND fecha_vencimiento::date < CURRENT_DATE THEN saldo ELSE 0 END) AS total_vencido,
                SUM(CASE WHEN saldo > 0 AND fecha_vencimiento::date >= CURRENT_DATE THEN saldo ELSE 0 END) AS total_al_dia,
                COUNT(CASE WHEN saldo > 0 AND fecha_vencimiento::date < CURRENT_DATE THEN 1 END) AS docs_vencidos
            FROM docs d
            WHERE 1=1
                  {$whereExtra}
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);

        // Sumar los saldos iniciales CXP (mismo filtro de proveedor)
        $si = $this->getStatsSaldosInicialesCxp($ids, $filtros);

        return [
            'total_docs'    => (int)($r['total_docs']    ?? 0) + $si['cnt'],
            'total_saldo'   => (float)($r['total_saldo'] ?? 0) + $si['total_saldo'],
            'total_vencido' => (float)($r['total_vencido'] ?? 0) + $si['total_vencido'],
            'total_al_dia'  => (float)($r['total_al_dia']  ?? 0) + $si['total_al_dia'],
            'docs_vencidos' => (int)($r['docs_vencidos']   ?? 0) + $si['vencidas'],
        ];
    }

    /**
     * JOIN LATERAL con lo pagado de un saldo inicial CxP. Alias `pag`, columna
     * `pagado`. Misma regla que el CTE `pagado` de las compras: con "Fecha
     * Hasta", un egreso fechado después del corte NO reduce el saldo (el
     * saldo inicial sigue pendiente hasta el día anterior al pago). Sin corte
     * devuelve el acumulado guardado (monto_pagado, que
     * SaldosInicialesRepository::actualizarMontoPagadoCxp deriva de estos
     * mismos egresos); con corte lo recalcula desde egresos_detalle solo con
     * los egresos fechados hasta la fecha. Registra el parámetro en $params.
     */
    private function lateralPagadoSaldoInicialCxp(array $filtros, array &$params): string
    {
        $fh = !empty($filtros['fecha_hasta']) ? (string)$filtros['fecha_hasta'] : null;
        if ($fh === null) {
            return "
                LEFT JOIN LATERAL (SELECT s.monto_pagado AS pagado) pag ON true";
        }
        $params[':si_pag_hasta'] = $fh;
        return "
                LEFT JOIN LATERAL (
                    SELECT COALESCE(SUM(ed.monto_pagado), 0) AS pagado
                    FROM egresos_detalle ed
                    INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                    WHERE ed.tipo_documento = 'SALDO_INICIAL'
                      AND ed.id_referencia_documento = s.id
                      AND ec.estado    != 'anulado'
                      AND ec.eliminado  = false
                      AND ed.eliminado  = false
                      AND ec.fecha_emision <= :si_pag_hasta
                ) pag ON true";
    }

    /**
     * Agregados de los saldos iniciales CXP pendientes (pendiente =
     * saldo_inicial - pagado al corte) para sumarlos a las tarjetas. Respeta el
     * filtro de proveedor.
     */
    private function getStatsSaldosInicialesCxp(array $idsEmpresa, array $filtros): array
    {
        $params = [];
        $where  = "s.id_empresa IN ({$this->phIn($idsEmpresa, 'si_emp', $params)}) AND s.eliminado = false";
        $where .= $this->condUsuarioPropio($filtros, "s", "created_by", "prop_si_stats", $params);

        if (!empty($filtros['id_proveedor'])) {
            $raw = is_array($filtros['id_proveedor']) ? $filtros['id_proveedor'] : explode(',', (string)$filtros['id_proveedor']);
            $prov = array_filter(array_map('intval', $raw));
            if (!empty($prov)) {
                $in = [];
                foreach (array_values($prov) as $i => $id) { $k = ":sipp{$i}"; $in[] = $k; $params[$k] = $id; }
                $where .= " AND s.id_proveedor IN (" . implode(',', $in) . ")";
            }
        }
        if (!empty($filtros['fecha_desde'])) { $where .= " AND s.fecha_emision >= :sfd"; $params[':sfd'] = $filtros['fecha_desde']; }
        if (!empty($filtros['fecha_hasta'])) { $where .= " AND s.fecha_emision <= :sfh"; $params[':sfh'] = $filtros['fecha_hasta']; }
        $lateralPag = $this->lateralPagadoSaldoInicialCxp($filtros, $params);

        $sql = "
            SELECT
                COUNT(*) FILTER (WHERE sub.pend > 0) AS cnt,
                COALESCE(SUM(CASE WHEN sub.pend > 0 THEN sub.pend ELSE 0 END), 0) AS total_saldo,
                COALESCE(SUM(CASE WHEN sub.pend > 0 AND sub.fecha_vencimiento IS NOT NULL AND sub.fecha_vencimiento < CURRENT_DATE THEN sub.pend ELSE 0 END), 0) AS total_vencido,
                COALESCE(SUM(CASE WHEN sub.pend > 0 AND (sub.fecha_vencimiento IS NULL OR sub.fecha_vencimiento >= CURRENT_DATE) THEN sub.pend ELSE 0 END), 0) AS total_al_dia,
                COUNT(*) FILTER (WHERE sub.pend > 0 AND sub.fecha_vencimiento IS NOT NULL AND sub.fecha_vencimiento < CURRENT_DATE) AS vencidas
            FROM (
                SELECT {$this->vencimientoSaldoInicial($filtros)} AS fecha_vencimiento,
                       ROUND(s.saldo_inicial - pag.pagado, 2) AS pend
                FROM saldos_iniciales_cxp s"
                . $lateralPag . "
                WHERE {$where}
            ) sub
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'cnt'           => (int)($r['cnt']           ?? 0),
            'total_saldo'   => (float)($r['total_saldo'] ?? 0),
            'total_vencido' => (float)($r['total_vencido'] ?? 0),
            'total_al_dia'  => (float)($r['total_al_dia']  ?? 0),
            'vencidas'      => (int)($r['vencidas']      ?? 0),
        ];
    }

    /**
     * Antigüedad del saldo para el gráfico.
     */
    public function getAntiguedad(int|array $idsEmpresa, array $filtros): array
    {
        $ids = $this->idsEmpresa($idsEmpresa);
        $filtrosSinEstado = array_merge($filtros, ['estado' => 'PENDIENTES']);
        [$whereExtra, $params, $in] = $this->buildWhereExtra($ids, $filtrosSinEstado);
        $fh = $this->aplicarFechaCorteCtEs($filtros, $params);

        $fvcExpr = $this->exprFechaVencCompra('c', $filtros);
        $fvlExpr = $this->exprFechaVencLiquid('l', $filtros);
        $fviExpr = $this->exprFechaVencImportacion('fe', 'ic', $filtros);

        // Todo comprobante que genera deuda (factura, nota de venta, doc. financiero, planilla…), no solo '01'.
        $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado'); // anuladas/rechazadas no son deuda
        $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado'); // incluye 'contabilizado'
        $sql = "
            WITH
            pagado AS (" . $this->getCtePagado($ids, $fh) . "),
            nc_nd  AS (" . $this->getCteNcNd($ids, $fh) . "),
            ret    AS (" . $this->getCteRetenciones($ids, $fh) . "),
            docs   AS (
                SELECT c.id_proveedor,
                       'COMPRA'::text                                              AS tipo_fuente,
                       c.fecha_emision,
                       -- + total_terceros: los rubros de terceros de las planillas de
                       -- servicios básicos se pagan junto con la factura (ver listado).
                       ROUND(c.importe_total
                           + COALESCE(c.total_terceros,  0)
                           - COALESCE(pg.total_pagado,   0)
                           - COALESCE(ret.total_retenido,0)
                           - COALESCE(nn.total_nc,       0)
                           + COALESCE(nn.total_nd,       0), 2) AS saldo,
                       {$fvcExpr} AS fecha_vencimiento
                FROM compras_cabecera c
                JOIN proveedores p ON p.id=c.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='COMPRA' AND pg.id_doc=c.id
                LEFT JOIN nc_nd nn  ON nn.id_empresa=c.id_empresa AND nn.id_proveedor=c.id_proveedor
                                   AND nn.documento_modificado=CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                LEFT JOIN ret      ON ret.id_compra=c.id AND ret.id_liquidacion IS NULL
                WHERE c.id_empresa IN ({$in['c']}) AND c.eliminado=false AND {$esCargo} AND {$compraVigente}
                  AND {$this->condAmbiente('c', $ids)}
                  {$this->condUsuarioPropio($filtros, 'c', 'created_by', 'prop_com_ag', $params)}

                UNION ALL

                SELECT l.id_proveedor,
                       'LIQUIDACION'::text                                         AS tipo_fuente,
                       l.fecha_emision,
                       ROUND({$this->saldoLiq('l.importe_total - COALESCE(pg.total_pagado, 0) - COALESCE(ret.total_retenido, 0)')}, 2) AS saldo,
                       {$fvlExpr} AS fecha_vencimiento
                FROM liquidaciones_cabecera l
                JOIN proveedores p ON p.id=l.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='LIQUIDACION' AND pg.id_doc=l.id
                LEFT JOIN ret      ON ret.id_liquidacion=l.id AND ret.id_compra IS NULL
                WHERE l.id_empresa IN ({$in['l']}) AND l.eliminado=false
                  AND {$liqVigente}
                  AND (l.tipo_ambiente IS NULL OR {$this->condAmbiente('l', $ids)})
                  {$this->condUsuarioPropio($filtros, 'l', 'id_usuario', 'prop_liq_ag', $params)}

                UNION ALL

                SELECT fe.id_proveedor,
                       'IMPORTACION'::text                                         AS tipo_fuente,
                       COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date) AS fecha_emision,
                       ROUND(fe.monto_usd - COALESCE(pg.total_pagado, 0), 2) AS saldo,
                       {$fviExpr} AS fecha_vencimiento
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                JOIN proveedores p ON p.id = fe.id_proveedor
                LEFT JOIN pagado pg ON pg.tipo_documento='IMPORTACION' AND pg.id_doc=fe.id
                WHERE ic.id_empresa IN ({$in['i']}) AND fe.eliminado=false AND ic.eliminado=false
                  AND {$this->condAmbiente('ic', $ids)}
                  {$this->condUsuarioPropio($filtros, 'fe', 'created_by', 'prop_imp_ag', $params)}
            )
            SELECT
                SUM(CASE WHEN d.saldo > 0 AND (CURRENT_DATE - d.fecha_vencimiento::date) <= 0              THEN d.saldo ELSE 0 END) AS tramo_vigente,
                SUM(CASE WHEN d.saldo > 0 AND (CURRENT_DATE - d.fecha_vencimiento::date) BETWEEN 1  AND 30 THEN d.saldo ELSE 0 END) AS tramo_1_30,
                SUM(CASE WHEN d.saldo > 0 AND (CURRENT_DATE - d.fecha_vencimiento::date) BETWEEN 31 AND 60 THEN d.saldo ELSE 0 END) AS tramo_31_60,
                SUM(CASE WHEN d.saldo > 0 AND (CURRENT_DATE - d.fecha_vencimiento::date) BETWEEN 61 AND 90 THEN d.saldo ELSE 0 END) AS tramo_61_90,
                SUM(CASE WHEN d.saldo > 0 AND (CURRENT_DATE - d.fecha_vencimiento::date) > 90              THEN d.saldo ELSE 0 END) AS tramo_mas_90
            FROM docs d
            WHERE 1=1
                  {$whereExtra}
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);

        // Sumar los tramos de los saldos iniciales CXP (mismo filtro de proveedor)
        $si = $this->getAntiguedadSaldosInicialesCxp($ids, $filtros);

        return [
            'vigente'     => (float)($r['tramo_vigente'] ?? 0) + $si['vigente'],
            'tramo_1_30'  => (float)($r['tramo_1_30']   ?? 0) + $si['tramo_1_30'],
            'tramo_31_60' => (float)($r['tramo_31_60']  ?? 0) + $si['tramo_31_60'],
            'tramo_61_90' => (float)($r['tramo_61_90']  ?? 0) + $si['tramo_61_90'],
            'mas_90'      => (float)($r['tramo_mas_90'] ?? 0) + $si['mas_90'],
        ];
    }

    /**
     * Tramos de antigüedad de los saldos iniciales CXP pendientes
     * (pendiente = saldo_inicial - pagado al corte). Respeta el filtro de proveedor.
     */
    private function getAntiguedadSaldosInicialesCxp(array $idsEmpresa, array $filtros): array
    {
        $params = [];
        $where  = "s.id_empresa IN ({$this->phIn($idsEmpresa, 'si_emp', $params)}) AND s.eliminado = false";
        $where .= $this->condUsuarioPropio($filtros, "s", "created_by", "prop_si_ant", $params);

        if (!empty($filtros['id_proveedor'])) {
            $raw = is_array($filtros['id_proveedor']) ? $filtros['id_proveedor'] : explode(',', (string)$filtros['id_proveedor']);
            $prov = array_filter(array_map('intval', $raw));
            if (!empty($prov)) {
                $in = [];
                foreach (array_values($prov) as $i => $id) { $k = ":sipa{$i}"; $in[] = $k; $params[$k] = $id; }
                $where .= " AND s.id_proveedor IN (" . implode(',', $in) . ")";
            }
        }
        if (!empty($filtros['fecha_desde'])) { $where .= " AND s.fecha_emision >= :sfd"; $params[':sfd'] = $filtros['fecha_desde']; }
        if (!empty($filtros['fecha_hasta'])) { $where .= " AND s.fecha_emision <= :sfh"; $params[':sfh'] = $filtros['fecha_hasta']; }
        $lateralPag = $this->lateralPagadoSaldoInicialCxp($filtros, $params);

        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN dv <= 0           THEN pend ELSE 0 END), 0) AS tramo_vigente,
                COALESCE(SUM(CASE WHEN dv BETWEEN 1 AND 30  THEN pend ELSE 0 END), 0) AS tramo_1_30,
                COALESCE(SUM(CASE WHEN dv BETWEEN 31 AND 60 THEN pend ELSE 0 END), 0) AS tramo_31_60,
                COALESCE(SUM(CASE WHEN dv BETWEEN 61 AND 90 THEN pend ELSE 0 END), 0) AS tramo_61_90,
                COALESCE(SUM(CASE WHEN dv > 90            THEN pend ELSE 0 END), 0) AS tramo_mas_90
            FROM (
                SELECT ROUND(s.saldo_inicial - pag.pagado, 2) AS pend,
                       CASE WHEN {$this->vencimientoSaldoInicial($filtros)} IS NULL THEN 0
                            ELSE (CURRENT_DATE - {$this->vencimientoSaldoInicial($filtros)})::int END AS dv
                FROM saldos_iniciales_cxp s"
                . $lateralPag . "
                WHERE {$where}
            ) sub
            WHERE sub.pend > 0
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'vigente'     => (float)($r['tramo_vigente'] ?? 0),
            'tramo_1_30'  => (float)($r['tramo_1_30']   ?? 0),
            'tramo_31_60' => (float)($r['tramo_31_60']  ?? 0),
            'tramo_61_90' => (float)($r['tramo_61_90']  ?? 0),
            'mas_90'      => (float)($r['tramo_mas_90'] ?? 0),
        ];
    }

    /**
     * Historial de pagos de un documento específico.
     */
    public function getHistorialPagos(int $idDoc, string $tipoFuente, int $idEmpresa): array
    {
        $tipoDocEgreso = $tipoFuente === 'LIQUIDACION' ? 'LIQUIDACION' : 'COMPRA';

        $sql = "
            SELECT
                ec.id,
                ec.fecha_emision,
                ec.numero_egreso,
                ec.observaciones,
                ed.monto_pagado,
                u.nombre          AS usuario_nombre,
                efp.nombre        AS forma_pago
            FROM egresos_detalle ed
            INNER JOIN egresos_cabecera    ec  ON ec.id  = ed.id_egreso
            LEFT  JOIN usuarios            u   ON u.id   = ec.created_by
            LEFT  JOIN egresos_pagos       ep  ON ep.id_egreso = ec.id AND ep.eliminado = false
            LEFT  JOIN empresa_formas_pago efp ON efp.id = ep.id_forma_pago
            WHERE ed.tipo_documento              = :tipo_doc
              AND ed.id_referencia_documento      = :id_doc
              AND ec.id_empresa                  = :id_empresa
              AND ec.estado                     != 'anulado'
              AND ec.eliminado                   = false
              AND ed.eliminado                   = false
              AND (efp.id IS NULL OR efp.id_empresa = :id_empresa)
            ORDER BY ec.fecha_emision DESC, ec.id DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':tipo_doc'   => $tipoDocEgreso,
            ':id_doc'     => $idDoc,
            ':id_empresa' => $idEmpresa,
        ]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Datos de un documento específico para validar el pago.
     */
    public function getDocumentoParaPago(int $idDoc, string $tipoFuente, int $idEmpresa): ?array
    {
        if ($tipoFuente === 'LIQUIDACION') {
            $sql = "
                SELECT l.id,
                       'LIQUIDACION' AS tipo_fuente,
                       -- Creador del documento, con el mismo nombre en las tres fuentes:
                       -- lo usa el guard de registros propios del controller (§6).
                       l.id_usuario  AS creado_por,
                       l.id_proveedor,
                       p.razon_social        AS proveedor_nombre,
                       p.identificacion      AS proveedor_ruc,
                       COALESCE(p.email,'')  AS proveedor_email,
                       l.fecha_emision,
                       l.importe_total,
                       CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial) AS numero_documento,
                       " . \App\Helpers\LiquidacionPagoAnterior::flag('l') . " AS pagada_sistema_anterior,
                       COALESCE((
                           SELECT SUM(ed.monto_pagado)
                           FROM egresos_detalle ed
                           INNER JOIN egresos_cabecera ec ON ec.id=ed.id_egreso
                           WHERE ed.tipo_documento='LIQUIDACION' AND ed.id_referencia_documento=l.id
                             AND ec.estado!='anulado' AND ec.eliminado=false AND ed.eliminado=false
                       ), 0) AS total_pagado,
                       COALESCE((
                           SELECT SUM(tmp.monto) FROM (
                               SELECT r.total_retenido AS monto, r.id AS id_ret
                               FROM retencion_compra_cabecera r
                               WHERE r.id_liquidacion=l.id AND r.eliminado=false
                                 AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                               UNION
                               SELECT r.total_retenido AS monto, r.id AS id_ret
                               FROM retencion_compra_cabecera r
                               WHERE r.id_liquidacion IS NULL AND r.id_compra IS NULL AND r.eliminado=false
                                 AND r.id_empresa = l.id_empresa
                                 AND r.id_proveedor = l.id_proveedor
                                 AND r.num_doc_sustento IS NOT NULL AND r.num_doc_sustento <> ''
                                 AND regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g')
                                     = regexp_replace(CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial), '[^0-9]', '', 'g')
                                 AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                           ) tmp
                       ), 0) AS total_retenido
                FROM liquidaciones_cabecera l
                JOIN proveedores p ON p.id=l.id_proveedor
                WHERE l.id=:id AND l.id_empresa=:id_empresa AND l.eliminado=false
            ";
        } elseif ($tipoFuente === 'IMPORTACION') {
            $sql = "
                SELECT fe.id,
                       'IMPORTACION' AS tipo_fuente,
                       fe.created_by AS creado_por,
                       fe.id_proveedor,
                       p.razon_social        AS proveedor_nombre,
                       p.identificacion      AS proveedor_ruc,
                       COALESCE(p.email,'')  AS proveedor_email,
                       COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date) AS fecha_emision,
                       fe.monto_usd          AS importe_total,
                       COALESCE(fe.numero_factura, ic.numero_importacion) AS numero_documento,
                       COALESCE((
                           SELECT SUM(ed.monto_pagado)
                           FROM egresos_detalle ed
                           INNER JOIN egresos_cabecera ec ON ec.id=ed.id_egreso
                           WHERE ed.tipo_documento='IMPORTACION' AND ed.id_referencia_documento=fe.id
                             AND ec.estado!='anulado' AND ec.eliminado=false AND ed.eliminado=false
                       ), 0) AS total_pagado,
                       0::numeric AS total_retenido
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic ON ic.id=fe.id_importacion
                JOIN proveedores p ON p.id=fe.id_proveedor
                WHERE fe.id=:id AND ic.id_empresa=:id_empresa AND fe.eliminado=false AND ic.eliminado=false
            ";
        } else {
            // Todo comprobante que genera deuda, no solo '01' (mismo criterio que el listado).
            $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
            $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado'); // anuladas/rechazadas no son deuda
            $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado'); // incluye 'contabilizado'
            $sql = "
                SELECT c.id,
                       'COMPRA' AS tipo_fuente,
                       c.created_by AS creado_por,
                       c.id_proveedor,
                       p.razon_social        AS proveedor_nombre,
                       p.identificacion      AS proveedor_ruc,
                       COALESCE(p.email,'')  AS proveedor_email,
                       c.fecha_emision,
                       -- Total pagable = importe declarado al SRI + rubros recaudados para
                       -- terceros (bomberos, tasa de basura de las planillas de servicios
                       -- basicos), que no van dentro del importeTotal pero si se pagan.
                       -- Sin sumarlos aqui, el listado ofrece pagar un saldo que la
                       -- validacion del pago rechaza por superar el saldo del documento.
                       c.importe_total + COALESCE(c.total_terceros, 0) AS importe_total,
                       CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero_documento,
                       COALESCE((
                           SELECT SUM(ed.monto_pagado)
                           FROM egresos_detalle ed
                           INNER JOIN egresos_cabecera ec ON ec.id=ed.id_egreso
                           WHERE ed.tipo_documento='COMPRA' AND ed.id_referencia_documento=c.id
                             AND ec.estado!='anulado' AND ec.eliminado=false AND ed.eliminado=false
                       ), 0) AS total_pagado,
                       COALESCE((
                           SELECT SUM(tmp.monto) FROM (
                               SELECT r.total_retenido AS monto, r.id AS id_ret
                               FROM retencion_compra_cabecera r
                               WHERE r.id_compra=c.id AND r.eliminado=false
                                 AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                               UNION
                               SELECT r.total_retenido AS monto, r.id AS id_ret
                               FROM retencion_compra_cabecera r
                               WHERE r.id_compra IS NULL AND r.id_liquidacion IS NULL AND r.eliminado=false
                                 AND r.id_empresa = c.id_empresa
                                 AND r.id_proveedor = c.id_proveedor
                                 AND r.num_doc_sustento IS NOT NULL AND r.num_doc_sustento <> ''
                                 AND regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g')
                                     = regexp_replace(CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov), '[^0-9]', '', 'g')
                                 AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                           ) tmp
                       ), 0) AS total_retenido,
                       COALESCE((
                           SELECT SUM(nc.importe_total) FROM compras_cabecera nc
                           WHERE nc.tipo_comprobante='04'
                             AND nc.documento_modificado=CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                             AND nc.id_proveedor=c.id_proveedor AND nc.id_empresa=c.id_empresa AND nc.eliminado=false
                       ), 0) AS total_nc,
                       COALESCE((
                           SELECT SUM(nd.importe_total) FROM compras_cabecera nd
                           WHERE nd.tipo_comprobante='05'
                             AND nd.documento_modificado=CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                             AND nd.id_proveedor=c.id_proveedor AND nd.id_empresa=c.id_empresa AND nd.eliminado=false
                       ), 0) AS total_nd
                FROM compras_cabecera c
                JOIN proveedores p ON p.id=c.id_proveedor
                WHERE c.id=:id AND c.id_empresa=:id_empresa AND c.eliminado=false
                  AND {$esCargo} AND {$compraVigente}
            ";
        }

        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idDoc, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        // Calcular saldo. Se redondea a centavos igual que el listado: los importes de
        // egresos son numeric(18,6), así que restar lo pagado puede dejar un residuo por
        // debajo del centavo — y el modal ofrecería pagar una fracción que no existe.
        $saldo = round(
            (float)$row['importe_total']
            - (float)$row['total_pagado']
            - (float)($row['total_retenido'] ?? 0)
            - (float)($row['total_nc'] ?? 0)
            + (float)($row['total_nd'] ?? 0),
            2
        );
        // Liquidación pagada en el sistema anterior (migración, hasta 2020): no admite pagos.
        if (!empty($row['pagada_sistema_anterior'])) { $saldo = 0.0; }
        $row['saldo'] = $saldo;
        return $row;
    }

    // ─────────────────────────────────────────────────────────────────────
    // CATÁLOGOS
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Puntos de emisión activos de la empresa (para el select Serie del pago).
     * Las series inactivas no se ofrecen: el pago siempre emite un egreso nuevo.
     */
    public function getPuntosEmision(int $idEmpresa): array
    {
        try {
            $sql = "SELECT p.id AS id_punto, e.codigo AS cod_establecimiento, p.codigo_punto, p.id_establecimiento
                    FROM empresa_punto_emision p
                    JOIN empresa_establecimiento e ON e.id=p.id_establecimiento
                    WHERE p.id_empresa=:id_empresa AND p.eliminado=false AND e.eliminado=false
                      AND LOWER(COALESCE(p.estado,''))='activo'
                    ORDER BY e.codigo, p.codigo_punto";
            $st = $this->db->prepare($sql);
            $st->execute([':id_empresa' => $idEmpresa]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Punto de emisión para numerar un egreso nuevo: solo si está activo, así el servidor
     * rechaza una serie inactiva aunque llegue en la petición (modal abierto antes de
     * inhabilitarla o petición armada a mano).
     */
    public function getPuntoEmisionPorId(int $idPunto, int $idEmpresa): ?array
    {
        try {
            $sql = "SELECT p.id, e.codigo AS establecimiento, p.codigo_punto AS punto, p.id_establecimiento
                    FROM empresa_punto_emision p
                    JOIN empresa_establecimiento e ON e.id=p.id_establecimiento
                    WHERE p.id=:id AND p.id_empresa=:id_empresa AND p.eliminado=false
                      AND LOWER(COALESCE(p.estado,''))='activo'";
            $st = $this->db->prepare($sql);
            $st->execute([':id' => $idPunto, ':id_empresa' => $idEmpresa]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getConceptos(int $idEmpresa): array
    {
        try {
            $sql = "SELECT id, nombre, comportamiento
                    FROM empresa_opciones_ingreso_egreso
                    WHERE id_empresa=:id_empresa AND aplica_egresos=TRUE
                      AND UPPER(estado)='ACTIVO' AND eliminado=FALSE
                    ORDER BY nombre";
            $st = $this->db->prepare($sql);
            $st->execute([':id_empresa' => $idEmpresa]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getFormasPago(int $idEmpresa): array
    {
        $sql = "SELECT id, nombre, tipo FROM empresa_formas_pago
                WHERE id_empresa=:id_empresa AND eliminado=false AND activo=true
                  AND (aplica_en IN ('AMBAS','EGRESO','PAGO') OR aplica_en IS NULL)
                ORDER BY nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAniosDisponibles(int $idEmpresa): array
    {
        $esCargoSinAlias = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('tipo_comprobante');
        $sql = "SELECT DISTINCT EXTRACT(YEAR FROM fecha_emision)::int AS anio FROM compras_cabecera
                WHERE id_empresa=:id_empresa AND eliminado=false AND {$esCargoSinAlias}
                UNION
                SELECT DISTINCT EXTRACT(YEAR FROM fecha_emision)::int FROM liquidaciones_cabecera
                WHERE id_empresa=:id_empresa2 AND eliminado=false
                ORDER BY anio DESC";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa, ':id_empresa2' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_COLUMN) ?: [(int)date('Y')];
    }

    // ─────────────────────────────────────────────────────────────────────
    // PRIVADOS
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Construye el WHERE extra (aplicado sobre el resultado del UNION)
     * y los parámetros base para empresa + tipo_ambiente.
     */
    private function buildWhereExtra(array $idsEmpresa, array $filtros): array
    {
        $params = [];
        // Un IN por rama del UNION (compras / liquidaciones / importaciones): PDO-pgsql no
        // admite repetir un placeholder, así que cada rama lleva su propio juego.
        $in = [
            'c' => $this->phIn($idsEmpresa, 'ce', $params),
            'l' => $this->phIn($idsEmpresa, 'le', $params),
            'i' => $this->phIn($idsEmpresa, 'ie', $params),
        ];
        $whereExtra = '';

        $estado = $filtros['estado'] ?? 'PENDIENTES';
        if ($estado === 'PENDIENTES') {
            $whereExtra .= " AND d.saldo > 0";
        } elseif ($estado === 'VENCIDAS') {
            $whereExtra .= " AND d.saldo > 0 AND d.fecha_vencimiento::date < CURRENT_DATE";
        } elseif ($estado === 'AL_DIA') {
            $whereExtra .= " AND d.saldo > 0 AND d.fecha_vencimiento::date >= CURRENT_DATE";
        } elseif ($estado === 'PAGADAS') {
            $whereExtra .= " AND d.saldo <= 0";
        }

        if (!empty($filtros['fecha_desde'])) {
            $whereExtra .= " AND d.fecha_emision >= :fecha_desde";
            $params[':fecha_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta'])) {
            $whereExtra .= " AND d.fecha_emision <= :fecha_hasta";
            $params[':fecha_hasta'] = $filtros['fecha_hasta'];
        }
        if (!empty($filtros['id_proveedor'])) {
            $rawProv = is_array($filtros['id_proveedor'])
                ? $filtros['id_proveedor']
                : explode(',', (string)$filtros['id_proveedor']);
            $provs = array_filter(array_map('intval', $rawProv));
            if (!empty($provs)) {
                // Variable propia: $in ya lleva los placeholders de empresa por rama del UNION
                // (c/l/i); reutilizarla aquí los borraba y el listado caía con "IN ()".
                $inProv = [];
                foreach (array_values($provs) as $i => $id) {
                    $k = ":prov{$i}"; $inProv[] = $k; $params[$k] = $id;
                }
                $whereExtra .= " AND d.id_proveedor IN (" . implode(',', $inProv) . ")";
            }
        }
        if (!empty($filtros['tipo_fuente'])) {
            $whereExtra .= " AND d.tipo_fuente = :tipo_fuente";
            $params[':tipo_fuente'] = $filtros['tipo_fuente'];
        }

        return [$whereExtra, $params, $in];
    }

    // ─────────────────────────────────────────────────────────────────────
    // SALDOS INICIALES CXP
    // ─────────────────────────────────────────────────────────────────────

    public function getSaldosInicialesCxp(int|array $idsEmpresa, array $filtros = []): array
    {
        // Pendiente = saldo_inicial - pagado. Con "Fecha Hasta" lo pagado se
        // corta a esa fecha (ver lateralPagadoSaldoInicialCxp), igual que las
        // compras del listado principal; el estado se deriva de ese pendiente.
        $pend = 'ROUND(s.saldo_inicial - pag.pagado, 2)';

        $params = [];
        $where  = "s.id_empresa IN ({$this->phIn($this->idsEmpresa($idsEmpresa), 'si_emp', $params)}) AND s.eliminado = false";
        $where .= $this->condUsuarioPropio($filtros, "s", "created_by", "prop_si", $params);

        if (!empty($filtros['estado']) && $filtros['estado'] !== 'TODOS') {
            if ($filtros['estado'] === 'PAGADO') {
                $where .= " AND {$pend} <= 0";
            } elseif ($filtros['estado'] === 'PARCIAL') {
                $where .= " AND {$pend} > 0 AND pag.pagado > 0";
            } elseif ($filtros['estado'] === 'PENDIENTE') {
                $where .= " AND {$pend} > 0 AND pag.pagado <= 0";
            }
        }
        if (!empty($filtros['tipo_documento'])) {
            $where .= " AND s.tipo_documento = :tipo_documento";
            $params[':tipo_documento'] = $filtros['tipo_documento'];
        }
        // Filtro por proveedor (mismo criterio que el listado principal de CxP)
        if (!empty($filtros['id_proveedor'])) {
            $rawProv = is_array($filtros['id_proveedor']) ? $filtros['id_proveedor'] : explode(',', (string)$filtros['id_proveedor']);
            $provs = array_filter(array_map('intval', $rawProv));
            if (!empty($provs)) {
                $in = [];
                foreach (array_values($provs) as $i => $id) {
                    $k = ":siprov{$i}"; $in[] = $k; $params[$k] = $id;
                }
                $where .= " AND s.id_proveedor IN (" . implode(',', $in) . ")";
            }
        }
        if (!empty($filtros['fecha_desde'])) { $where .= " AND s.fecha_emision >= :sfd"; $params[':sfd'] = $filtros['fecha_desde']; }
        if (!empty($filtros['fecha_hasta'])) { $where .= " AND s.fecha_emision <= :sfh"; $params[':sfh'] = $filtros['fecha_hasta']; }
        $lateralPag = $this->lateralPagadoSaldoInicialCxp($filtros, $params);

        $sql = "SELECT
                    s.id, s.tipo_documento, s.nro_documento, s.fecha_emision, {$this->vencimientoSaldoInicial($filtros)} AS fecha_vencimiento,
                    s.ruc_proveedor, s.nombre_proveedor, s.id_proveedor,
                    {$this->colsEstablecimiento('s')},
                    CAST(s.saldo_inicial AS NUMERIC(16,2)) AS saldo_inicial,
                    CAST(pag.pagado      AS NUMERIC(16,2)) AS monto_pagado,
                    CAST({$pend}         AS NUMERIC(16,2)) AS saldo_pendiente,
                    CASE
                        WHEN {$pend} <= 0    THEN 'PAGADO'
                        WHEN pag.pagado > 0  THEN 'PARCIAL'
                        ELSE 'PENDIENTE'
                    END AS estado,
                    s.observaciones,
                    CASE WHEN {$this->vencimientoSaldoInicial($filtros)} < CURRENT_DATE AND {$pend} > 0
                         THEN CURRENT_DATE - {$this->vencimientoSaldoInicial($filtros)} ELSE 0 END AS dias_vencido
                FROM saldos_iniciales_cxp s
                LEFT JOIN empresas emp ON emp.id = s.id_empresa"
                . $lateralPag . "
                WHERE {$where}
                ORDER BY s.fecha_emision ASC, s.nro_documento ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─────────────────────────────────────────────────────────────────────
    // PROVEEDORES (buscador del filtro)
    //
    // Un mismo proveedor puede estar repartido en varias filas de `proveedores`:
    //   · por establecimiento — la tabla es por empresa, así que en el consolidado
    //     el mismo proveedor existe una vez en cada empresa del grupo RUC;
    //   · por identificación  — el mismo contribuyente registrado dos veces, una
    //     con la cédula y otra con el RUC (esa cédula + '001').
    // En ambos casos se cruza por la clave base de la identificación
    // (IdentificacionTercero): el buscador muestra UNA entrada y el filtro se expande
    // a todas las filas hermanas, para que su cartera no salga partida en dos.
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Buscador del filtro Proveedor. Devuelve UNA fila por proveedor real: las que
     * comparten la clave base de identificación (la cédula y su RUC, más las hermanas de
     * otros establecimientos en el consolidado) colapsan en una sola entrada del dropdown;
     * el filtro se expande después con expandirProveedoresPorIdentificacion().
     *
     * Gana la fila de la empresa activa y, entre la cédula y el RUC del mismo proveedor, la
     * de identificación más larga (el RUC). El LIMIT del SQL se pide holgado porque varias
     * filas colapsan en una sola entrada.
     */
    public function buscarProveedores(int|array $idsEmpresa, int $idEmpresaActual, string $q, int $limite = 15): array
    {
        $ids = $this->idsEmpresa($idsEmpresa);
        $q   = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':actual' => $idEmpresaActual];
        $inEmp  = $this->phIn($ids, 'bpe', $params);
        // Texto por palabras, en cualquier orden y sin distinguir tildes/eñe (regla del sistema).
        $cond   = FiltrosBusqueda::condicionTexto(['razon_social', "COALESCE(identificacion, '')"], $q, $params, 'bpe_t');
        if ($cond === '') {
            return [];
        }
        $sql = "SELECT id, razon_social AS nombre, identificacion, id_empresa
                FROM proveedores
                WHERE id_empresa IN ({$inEmp})
                  AND eliminado  = false
                  AND {$cond}
                ORDER BY (id_empresa = :actual) DESC, razon_social, LENGTH(COALESCE(identificacion, '')) DESC
                LIMIT " . max(30, $limite * 2 * count($ids));
        $st = $this->db->prepare($sql);
        $st->execute($params);

        $out = [];
        foreach ($this->unaFilaPorTercero($st->fetchAll(\PDO::FETCH_ASSOC)) as $p) {
            $out[] = ['id' => (int)$p['id'], 'nombre' => $p['nombre'], 'identificacion' => $p['identificacion']];
            if (count($out) >= $limite) {
                break;
            }
        }
        return $out;
    }

    /**
     * Expande los ids de proveedor elegidos a TODAS las filas que son el MISMO proveedor (el
     * contribuyente registrado con la cédula y con el RUC, y en consolidado sus hermanas de
     * otros establecimientos), para que `id_proveedor IN (...)` alcance los documentos y
     * saldos iniciales de todas ellas. La regla vive en ExpansionTerceroTrait.
     */
    public function expandirProveedoresPorIdentificacion(array $idsProveedor, int|array $idsEmpresa): array
    {
        return $this->expandirTerceroPorIdentificacion('proveedores', $idsProveedor, $this->idsEmpresa($idsEmpresa));
    }

    /**
     * Razón social e identificación de varios proveedores (para describir el filtro en
     * PDF/Excel), buscándolos en cualquiera de los establecimientos del alcance.
     * Devuelve id => ['nombre' => …, 'identificacion' => …].
     */
    public function getProveedoresPorIds(array $idsProveedor, int|array $idsEmpresa): array
    {
        $idsProveedor = array_values(array_unique(array_filter(array_map('intval', $idsProveedor))));
        if (!$idsProveedor) {
            return [];
        }
        $params = [];
        $inProv = $this->phIn($idsProveedor, 'np', $params);
        $inEmp  = $this->phIn($this->idsEmpresa($idsEmpresa), 'ne', $params);
        $st = $this->db->prepare("SELECT id, razon_social, identificacion FROM proveedores
                                  WHERE id IN ({$inProv}) AND id_empresa IN ({$inEmp})");
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $out[(int)$p['id']] = ['nombre' => (string)$p['razon_social'], 'identificacion' => (string)($p['identificacion'] ?? '')];
        }
        return $out;
    }

    public function getDb(): \PDO
    {
        return $this->db;
    }

    // ─────────────────────────────────────────────────────────────────────
    // COMPROBACIÓN CON CONTABILIDAD
    //
    // Definición para App\Services\ComprobacionContableService (formato en
    // App\repositories\ComprobacionContableRepository). El saldo por pagar se descompone en
    // el documento que origina cada parte, con las MISMAS reglas del listado (getListado,
    // getSaldosInicialesCxp): + compra (con valores de terceros), liquidación, factura del
    // exterior, ND y saldo inicial; − pago (por egreso), retención y NC. Las liquidaciones
    // pagadas en el sistema anterior no son deuda (saldo 0 en el listado): quedan fuera con
    // sus pagos. Siempre es la empresa activa completa, sin filtros de proveedor.
    //
    // Lado contable (pasivo: haber − debe): cuentas de los conceptos PORPAGARFACTURACOMPRA y
    // PORPAGARPROVEEDOREXTERIOR en cualquier nivel de la cascada.
    // ─────────────────────────────────────────────────────────────────────

    public function definicionComprobacionContable(): array
    {
        $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado');
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        $pagoAnterior = \App\Helpers\LiquidacionPagoAnterior::flag('l');
        $numCompra = "CONCAT(c.establecimiento_prov, '-', c.punto_emision_prov, '-', c.secuencial_prov)";
        $serie = \App\repositories\ComprobacionContableRepository::NUM_SERIE;
        $retVigente = "UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')";

        $ctes = "com AS (
                    SELECT c.id, c.id_proveedor, c.fecha_emision,
                           c.importe_total + COALESCE(c.total_terceros, 0) AS total, {$numCompra} AS num
                    FROM compras_cabecera c
                    WHERE c.id_empresa = :e AND c.eliminado = FALSE
                      AND {$esCargo} AND {$compraVigente}
                      AND c.tipo_ambiente = (SELECT t FROM amb)
                ),
                liq AS (
                    SELECT l.id, l.fecha_emision, l.importe_total
                    FROM liquidaciones_cabecera l
                    WHERE l.id_empresa = :e AND l.eliminado = FALSE AND {$liqVigente}
                      AND (l.tipo_ambiente IS NULL OR l.tipo_ambiente = (SELECT t FROM amb))
                      AND NOT {$pagoAnterior}
                ),
                imp AS (
                    SELECT fe.id, ic.id AS id_importacion, fe.monto_usd,
                           COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::DATE) AS fecha
                    FROM importaciones_factura_exterior fe
                    JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                    WHERE fe.eliminado = FALSE AND ic.eliminado = FALSE AND ic.id_empresa = :e
                      AND ic.tipo_ambiente = (SELECT t FROM amb)
                ),
                si AS (
                    SELECT s.id, s.fecha_emision, s.saldo_inicial
                    FROM saldos_iniciales_cxp s
                    WHERE s.id_empresa = :e AND s.eliminado = FALSE
                )";

        $docs = "SELECT 'compra' AS tipo, id AS id_doc, fecha_emision AS fecha, total AS monto FROM com
                 UNION ALL
                 SELECT 'liquidacion_compra', id, fecha_emision, importe_total FROM liq
                 UNION ALL
                 SELECT 'importacion', id_importacion, fecha, monto_usd FROM imp
                 UNION ALL
                 SELECT 'saldo_inicial', 0, fecha_emision, saldo_inicial FROM si
                 UNION ALL
                 -- Pagos (getCtePagado / lateralPagadoSaldoInicialCxp), uno por egreso.
                 SELECT 'egreso', ec.id, ec.fecha_emision, -ed.monto_pagado
                 FROM egresos_detalle ed
                 JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                 WHERE ec.id_empresa = :e AND ec.estado NOT IN ('anulado', 'en_revision') AND ec.eliminado = FALSE AND ed.eliminado = FALSE
                   AND (   (ed.tipo_documento = 'COMPRA'        AND ed.id_referencia_documento IN (SELECT id FROM com))
                        OR (ed.tipo_documento = 'LIQUIDACION'   AND ed.id_referencia_documento IN (SELECT id FROM liq))
                        OR (ed.tipo_documento = 'IMPORTACION'   AND ed.id_referencia_documento IN (SELECT id FROM imp))
                        OR (ed.tipo_documento = 'SALDO_INICIAL' AND ed.id_referencia_documento IN (SELECT id FROM si)))
                 UNION ALL
                 -- NC (04) y ND (05) de compras sobre una compra de la cartera (getCteNcNd).
                 SELECT 'compra', nc.id, nc.fecha_emision,
                        CASE WHEN nc.tipo_comprobante = '04' THEN -nc.importe_total ELSE nc.importe_total END
                          * (SELECT COUNT(*) FROM com WHERE com.id_proveedor = nc.id_proveedor AND com.num = nc.documento_modificado)
                 FROM compras_cabecera nc
                 WHERE nc.id_empresa = :e AND nc.eliminado = FALSE AND nc.tipo_comprobante IN ('04', '05')
                   AND EXISTS (SELECT 1 FROM com WHERE com.id_proveedor = nc.id_proveedor AND com.num = nc.documento_modificado)
                 UNION ALL
                 -- Retenciones (getCteRetenciones): por id de compra/liquidación o, las
                 -- migradas sin id, por número de sustento del mismo proveedor.
                 SELECT 'retencion_compra', r.id, r.fecha_emision, -r.total_retenido
                 FROM retencion_compra_cabecera r
                 WHERE r.id_empresa = :e AND r.eliminado = FALSE AND {$retVigente}
                   AND (   (r.id_compra IN (SELECT id FROM com) AND r.id_liquidacion IS NULL)
                        OR (r.id_liquidacion IN (SELECT id FROM liq) AND r.id_compra IS NULL))
                 UNION ALL
                 SELECT 'retencion_compra', r.id, r.fecha_emision, -r.total_retenido
                 FROM retencion_compra_cabecera r
                 WHERE r.id_empresa = :e AND r.eliminado = FALSE AND {$retVigente}
                   AND r.id_compra IS NULL AND r.id_liquidacion IS NULL
                   AND COALESCE(r.num_doc_sustento, '') <> ''
                   AND EXISTS (SELECT 1 FROM com
                               WHERE com.id_proveedor = r.id_proveedor
                                 AND regexp_replace(com.num, '[^0-9]', '', 'g') = regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g'))";

        $migrados = "SELECT id_asiento_contable AS id_asiento, 'compra' AS tipo, id AS id_doc FROM compras_cabecera WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL
                     UNION ALL SELECT id_asiento_contable, 'liquidacion_compra', id FROM liquidaciones_cabecera WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL
                     UNION ALL SELECT id_asiento_contable, 'retencion_compra', id FROM retencion_compra_cabecera WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL
                     UNION ALL SELECT id_asiento_contable, 'importacion', id FROM importaciones_cabecera WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL
                     UNION ALL SELECT id_asiento_contable, 'egreso', id FROM egresos_cabecera WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL";

        return [
            'conceptos' => ['PORPAGARFACTURACOMPRA', 'PORPAGARPROVEEDOREXTERIOR'],
            'conceptos_texto' => 'Cuenta por pagar de Compras y de Importaciones (proveedor del exterior)',
            'signo' => -1,
            'ctes' => $ctes,
            'docs' => $docs,
            'nativos' => [
                'compra' => 'compra', 'liquidacion_compra' => 'liquidacion_compra',
                'retencion_compra' => 'retencion_compra', 'importacion' => 'importacion', 'egreso' => 'egreso',
            ],
            'migrados' => $migrados,
            // Liquidaciones en borrador: aún sin asiento (es lo normal); se ven como «Borrador sin
            // asiento» y no como «Documento sin asiento».
            'borradores' => "SELECT 'liquidacion_compra' AS tipo, id AS id_doc FROM liquidaciones_cabecera
                              WHERE id_empresa = :e AND eliminado = FALSE AND LOWER(estado) = 'borrador'",
            // Compras y liquidaciones migradas del sistema anterior: su asiento acredita la cuenta de
            // proveedores que se usaba allá. Es la línea del grupo 2 por el total (NC de compra: debe).
            'cartera_migrados' => [
                'grupo' => '2',
                'docs' => "SELECT id_asiento_contable AS id_asiento, importe_total AS total,
                                  CASE WHEN tipo_comprobante = '04' THEN 'debe' ELSE 'haber' END AS lado
                           FROM compras_cabecera WHERE id_empresa = :e AND eliminado = FALSE AND id_asiento_contable IS NOT NULL
                           UNION ALL SELECT id_asiento_contable, importe_total, 'haber' FROM liquidaciones_cabecera WHERE id_empresa = :e AND eliminado = FALSE AND id_asiento_contable IS NOT NULL",
            ],
            'apertura' => true,
            'numeros' => [
                'compra' => ['compras_cabecera', "CONCAT(x.establecimiento_prov, '-', x.punto_emision_prov, '-', x.secuencial_prov)"],
                'liquidacion_compra' => ['liquidaciones_cabecera', $serie],
                'retencion_compra' => ['retencion_compra_cabecera', $serie],
                'importacion' => ['importaciones_cabecera', 'x.numero_importacion'],
                'egreso' => ['egresos_cabecera', 'x.numero_egreso'],
            ],
        ];
    }
}
