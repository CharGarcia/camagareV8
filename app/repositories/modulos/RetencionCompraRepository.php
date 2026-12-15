<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class RetencionCompraRepository extends BaseRepository
{
    /**
     * Desglose por impuesto para el buscador (`renta:`, `iva:`, `isd:`).
     *
     * La cabecera de una retención de compra solo guarda `total_retenido`; el reparto
     * entre renta, IVA e ISD está en el detalle, así que se suma desde ahí. El código
     * del impuesto convive en dos formatos —numérico del SRI ('1','2','6') y literal
     * ('RENTA','IVA','ISD'), según si el documento se capturó a mano o se importó—,
     * y hay que aceptar ambos; mismo criterio que ReporteRetencionesController.
     */
    private const SUMA_DETALLE_RENTA = "(SELECT COALESCE(SUM(dr.valor_retenido), 0) FROM retencion_compra_detalle dr
                                          WHERE dr.id_retencion = r.id AND UPPER(COALESCE(dr.codigo_impuesto, '')) IN ('1', 'RENTA'))";
    private const SUMA_DETALLE_IVA   = "(SELECT COALESCE(SUM(dr.valor_retenido), 0) FROM retencion_compra_detalle dr
                                          WHERE dr.id_retencion = r.id AND UPPER(COALESCE(dr.codigo_impuesto, '')) IN ('2', 'IVA'))";
    private const SUMA_DETALLE_ISD   = "(SELECT COALESCE(SUM(dr.valor_retenido), 0) FROM retencion_compra_detalle dr
                                          WHERE dr.id_retencion = r.id AND UPPER(COALESCE(dr.codigo_impuesto, '')) IN ('6', 'ISD'))";

    public function __construct()
    {
        parent::__construct('retencion_compra_cabecera');
    }

    // ── Listado paginado ─────────────────────────────────────────

    public function getListado(
        int $idEmpresa,
        string $buscar,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        ?int $idUsuarioFiltro,
        bool $permitirEliminadas = false
    ): array {
        $colsPermitidas = [
            'fecha_emision', 'secuencial', 'proveedor_nombre', 'proveedor_ruc',
            'num_doc_sustento', 'tipo_doc_sustento', 'periodo_fiscal', 'total_retenido', 'estado', 'estado_correo', 'created_at',
        ];
        if (!in_array($ordenCol, $colsPermitidas, true)) $ordenCol = 'fecha_emision';
        $ordenDir = $ordenDir === 'ASC' ? 'ASC' : 'DESC';

        $mapCols = [
            'proveedor_nombre' => 'p.razon_social',
            'proveedor_ruc'    => 'p.identificacion',
            'num_doc_sustento' => 'r.num_doc_sustento',
            'secuencial'       => 'r.secuencial',
            'fecha_emision'    => 'r.fecha_emision',
        ];
        $colFinal = $mapCols[$ordenCol] ?? "r.{$ordenCol}";

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        // `estado:eliminada` (solo superadministrador): las retenciones ELIMINADAS, para
        // restaurarlas (DocumentoEliminadoSri). Para el resto el filtro sigue su curso y
        // no encuentra nada (no es un valor real de la columna estado).
        $soloEliminadas = \App\Helpers\DocumentoEliminadoSri::extraerFiltro($parsed['filtros'], $permitirEliminadas);

        $where  = 'r.id_empresa = :ie AND r.eliminado = ' . ($soloEliminadas ? 'TRUE' : 'FALSE')
                . ' AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie)';
        $params = [':ie' => $idEmpresa];

        // Texto libre: todas las palabras, en cualquier orden, sobre las columnas del
        // listado — número, fecha, proveedor, identificación, documento sustento, período
        // y total retenido.
        //
        // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar (mismo
        // criterio que Facturas de Venta, Compras y las notas de crédito/débito):
        //   - Tipo Doc., Correo y Estado → modal de filtros (decisión anterior).
        //   - Clave de acceso y número de autorización → filtros `clave:` y
        //     `autorizacion:` (17-09-2026). En un comprobante electrónico son el MISMO
        //     número de 49 dígitos —fecha, RUC, serie, secuencial y un código numérico
        //     aleatorio de 8—, así que al escribir un número de documento caía dentro de
        //     la clave de OTRAS retenciones por puro azar y el listado devolvía filas sin
        //     ninguna coincidencia visible.
        //   - Usuario que registró → filtro `usuario:` (no es columna de este listado).
        //   - Códigos y conceptos de retención de las líneas → pestaña "Detalles" del
        //     modal de filtros (buscarEnDetalles()), que SÍ dice qué línea coincidió. De
        //     paso se va la subconsulta STRING_AGG, que corría por cada retención.
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    \App\Helpers\SecuencialFormato::sqlNumeroCompleto('r.establecimiento', 'r.punto_emision', 'r.secuencial'), // Nº Retención (canónico)
                    'r.secuencial',
                    'r.fecha_emision::text',                                          // Fecha
                    'p.razon_social',                                                 // Proveedor
                    'p.identificacion',                                               // Identificación
                    'r.num_doc_sustento',                                             // Doc. Sustento
                    // Doc. Sustento sin guiones: el número se guarda como 001-001-000000123,
                    // pero el usuario lo suele copiar del RIDE/XML como 001001000000123.
                    "REPLACE(r.num_doc_sustento, '-', '')",
                    'r.periodo_fiscal',                                             // Período
                    'r.total_retenido::text',                                         // Total Ret.
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Filtro sri:novedad (aviso "Documentos con novedad del SRI" del navbar): último envío
        // al SRI devuelto / no autorizado / con error. Ver App\Helpers\NovedadSriFiltro.
        \App\Helpers\NovedadSriFiltro::aplicar($where, $params, $parsed['filtros'], 'retencion_compra', 'r.id', $idEmpresa);

        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto' => [
                'proveedor'      => 'p.razon_social',
                'ruc'            => 'p.identificacion',
                'identificacion' => 'p.identificacion',
                'numero'         => 'r.secuencial',
                'nro'            => 'r.secuencial',
                'doc_sustento'   => 'r.num_doc_sustento',
                'periodo'        => 'r.periodo_fiscal',
                'clave_acceso'   => 'r.clave_acceso',
                // Alias corto, igual que en Facturas, notas y guías: al salir la clave
                // del texto libre, `clave:…` es la forma de buscarla a propósito.
                'clave'          => 'r.clave_acceso',
                'usuario'        => 'u.nombre',
                // Claves nuevas del modal de filtros.
                'autorizacion'   => 'r.numero_autorizacion',
            ],
            'exacto'   => [
                'estado' => 'r.estado',
                // Serie = establecimiento-puntoEmision (ej. "001-001"), tal como se
                // muestra en el selector "Serie" del filtro de retenciones de compra.
                'serie'  => "CONCAT(r.establecimiento,'-',r.punto_emision)",
                'estado_correo' => "COALESCE(NULLIF(r.estado_correo, ''), 'pendiente')",
                'tipo_doc'      => 'r.tipo_doc_sustento',
                'id_usuario'    => 'r.id_usuario',
                'id_sustento'   => 'r.id_sustento_tributario',
                'asiento'       => "CASE WHEN r.id_asiento_contable IS NULL THEN 'no' ELSE 'si' END",
                // Enlazada a una compra o liquidación registrada en el sistema.
                'vinculada'     => "CASE WHEN r.id_compra IS NOT NULL OR r.id_liquidacion IS NOT NULL THEN 'si' ELSE 'no' END",
            ],
            'fecha'    => [
                'fecha' => 'r.fecha_emision', 'fecha_emision' => 'r.fecha_emision',
                'fecha_doc_sustento' => 'r.fecha_emision_doc_sustento',
            ],
            'numerico' => [
                // La cabecera de una retención de COMPRA guarda un único importe
                // (total_retenido); el desglose por impuesto vive en el detalle. Ojo
                // al copiar de RetencionVentaRepository: retencion_venta_cabecera sí
                // tiene total_renta/total_iva/total_isd y esta tabla no — usarlas aquí
                // rompía el listado entero con «no existe la columna r.total_renta».
                'monto' => 'r.total_retenido',
                'total' => 'r.total_retenido',
                'renta' => self::SUMA_DETALLE_RENTA,
                'iva'   => self::SUMA_DETALLE_IVA,
                'isd'   => self::SUMA_DETALLE_ISD,
                // Comparación numérica: "298" encuentra "000000298" sin que el
                // usuario tenga que escribir los ceros a la izquierda, y sigue
                // siendo coincidencia EXACTA (el bucket numérico convierte ILIKE
                // en '=', nunca hace substring).
                'secuencial' => 'r.secuencial::numeric',
                'doc_total'  => 'COALESCE(r.doc_sustento_total, 0)',
            ],
        ]);

        if ($idUsuarioFiltro !== null) {
            $where .= ' AND r.id_usuario = :iu';
            $params[':iu'] = $idUsuarioFiltro;
        }

        $baseJoin = "FROM retencion_compra_cabecera r
                     LEFT JOIN proveedores p ON p.id = r.id_proveedor
                     LEFT JOIN usuarios u    ON u.id  = r.id_usuario
                     WHERE {$where}";

        $stTotal = $this->db->prepare("SELECT COUNT(*) {$baseJoin}");
        $stTotal->execute($params);
        $total = (int) $stTotal->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $limit  = $perPage > 0 ? "LIMIT {$perPage} OFFSET {$offset}" : '';

        $sql = "SELECT
                    r.id, r.fecha_emision, r.establecimiento, r.punto_emision, r.secuencial,
                    r.clave_acceso, r.numero_autorizacion, r.fecha_autorizacion,
                    r.tipo_doc_sustento, r.num_doc_sustento, r.fecha_emision_doc_sustento,
                    r.periodo_fiscal, r.total_retenido, r.estado, r.estado_correo,
                    r.created_at, r.updated_at, r.eliminado, r.deleted_at,
                    " . ($soloEliminadas ? \App\Helpers\DocumentoEliminadoSri::sqlUltimaAccion('retencion_compra', 'r') . ' AS sri_ultima_accion,' : '') . "
                    p.razon_social AS proveedor_nombre,
                    p.identificacion AS proveedor_ruc,
                    p.tipo_id_proveedor AS proveedor_tipo_id,
                    u.nombre AS usuario_nombre
                {$baseJoin}
                ORDER BY {$colFinal} {$ordenDir}, r.id DESC
                {$limit}";

        $st = $this->db->prepare($sql);
        $st->execute($params);

        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * Series (establecimiento-punto_emision) con al menos un documento real
     * registrado, para el filtro "Serie" del buscador. A diferencia de
     * $puntos (armado en el controller para "qué serie puedo usar en un
     * documento NUEVO", solo con el punto configurado con secuencial), esto
     * incluye series de cualquier establecimiento y aunque el punto ya no
     * tenga secuencial configurado (mismo patrón que
     * FacturaVentaRepository::getSeriesDistintas()).
     */
    public function getSeriesDistintas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT establecimiento, punto_emision
                FROM retencion_compra_cabecera
                WHERE id_empresa = :id_empresa AND eliminado = false AND establecimiento IS NOT NULL AND establecimiento != ''
                ORDER BY establecimiento, punto_emision";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios que han registrado alguna retención de compra en la empresa (select "Usuario" del modal de filtros). */
    public function getUsuariosConRetenciones(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM retencion_compra_cabecera r
                JOIN usuarios u ON u.id = r.id_usuario
                WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                ORDER BY u.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Tipos de documento sustento REALMENTE usados en las retenciones de la empresa (select del modal de filtros). */
    public function getTiposDocSustentoUsados(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT r.tipo_doc_sustento AS codigo
                FROM retencion_compra_cabecera r
                WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                  AND r.tipo_doc_sustento IS NOT NULL AND r.tipo_doc_sustento <> ''
                ORDER BY r.tipo_doc_sustento";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Sustentos tributarios REALMENTE usados en las retenciones de la empresa (select del modal de filtros). */
    public function getSustentosUsados(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT st.id, st.codigo, st.nombre
                FROM retencion_compra_cabecera r
                JOIN sustento_tributario st ON st.id = r.id_sustento_tributario
                WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                ORDER BY st.codigo";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de las retenciones (pestaña "Detalles" del modal de
     * filtros): cada línea de retención (código, concepto, impuesto, base,
     * porcentaje, valor, documento sustento de la línea) que coincide con el texto,
     * con la retención a la que pertenece. Mismo alcance que el listado (empresa,
     * no eliminadas, ambiente) y registros propios por r.id_usuario, igual que
     * getListado(). retencion_compra_detalle no tiene columna `eliminado`.
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':ie' => $idEmpresa];
        $whereBase = "r.id_empresa = :ie AND r.eliminado = false
                      AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie)";
        if ($idUsuario !== null) {
            $whereBase .= " AND r.id_usuario = :iu";
            $params[':iu'] = $idUsuario;
        }

        $condDet = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['d.codigo_retencion', 'd.concepto', "(CASE UPPER(COALESCE(d.codigo_impuesto, '')) WHEN '1' THEN 'RENTA' WHEN '2' THEN 'IVA' WHEN '6' THEN 'ISD' ELSE d.codigo_impuesto END)", 'd.base_imponible::text',
             'd.porcentaje_retener::text', 'd.valor_retenido::text', 'd.num_doc_sustento'],
            $q, $params, 'dt'
        );
        if ($condDet === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial,
                           r.fecha_emision, r.estado, p.razon_social AS proveedor
                    FROM retencion_compra_cabecera r
                    LEFT JOIN proveedores p ON p.id = r.id_proveedor
                    WHERE $whereBase
                )
                SELECT 'RETENCION' AS origen,
                       CONCAT_WS(' · ', NULLIF((CASE UPPER(COALESCE(d.codigo_impuesto, '')) WHEN '1' THEN 'RENTA' WHEN '2' THEN 'IVA' WHEN '6' THEN 'ISD' ELSE d.codigo_impuesto END), ''), NULLIF(d.codigo_retencion, '')) AS tipo,
                       d.concepto AS descripcion,
                       d.base_imponible,
                       d.porcentaje_retener,
                       d.valor_retenido AS monto,
                       b.*
                FROM retencion_compra_detalle d
                JOIN base b ON b.id = d.id_retencion
                WHERE $condDet
                ORDER BY b.fecha_emision DESC, b.id DESC, d.id
                LIMIT $limit";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retenciones de compra del rango de fechas para exportación masiva (Descargas Masivas).
     * Sin paginar; el llamador (DescargaMasivaService) valida el límite de cantidad.
     */
    public function getParaDescargaMasiva(int $idEmpresa, ?string $fechaDesde, ?string $fechaHasta, ?int $numeroDesde, ?int $numeroHasta, ?int $idUsuarioFiltro, ?int $idTercero = null): array
    {
        $params = [':id_empresa' => $idEmpresa];
        $where = "WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                   AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                   " . $this->condicionRangoDescargaMasiva('r.', $fechaDesde, $fechaHasta, $numeroDesde, $numeroHasta, $params);
        $where .= $this->condicionTerceroDescargaMasiva('r.id_proveedor', $idTercero, $params);
        if ($idUsuarioFiltro !== null) {
            $where .= ' AND r.id_usuario = :id_usuario_filtro';
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial, r.fecha_emision, r.estado
                FROM retencion_compra_cabecera r
                $where
                ORDER BY r.fecha_emision ASC, r.id ASC";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Obtener por ID ───────────────────────────────────────────

    public function getPorId(int $id, int $idEmpresa = 0): ?array
    {
        $sql = "SELECT
                    r.*,
                    p.razon_social      AS proveedor_razon_social,
                    p.identificacion    AS proveedor_identificacion,
                    p.tipo_id_proveedor AS proveedor_tipo_id,
                    p.direccion         AS proveedor_direccion,
                    p.email             AS proveedor_email,
                    p.telefono          AS proveedor_telefono,
                    uc.nombre           AS creado_por_nombre,
                    uu.nombre           AS actualizado_por_nombre
                FROM retencion_compra_cabecera r
                LEFT JOIN proveedores p  ON p.id  = r.id_proveedor
                LEFT JOIN usuarios   uc  ON uc.id = r.created_by
                LEFT JOIN usuarios   uu  ON uu.id = r.updated_by
                WHERE r.id = :id AND r.eliminado = false";

        $params = [':id' => $id];
        if ($idEmpresa > 0) {
            $sql .= " AND r.id_empresa = :ie";
            $params[':ie'] = $idEmpresa;
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getPorCompra(int $idCompra, int $idEmpresa, ?int $idLiquidacion = null): array
    {
        $where = "r.id_empresa = :ie AND r.eliminado = false";
        $params = [':ie' => $idEmpresa];

        if ($idLiquidacion !== null && $idLiquidacion > 0) {
            $where .= " AND r.id_liquidacion = :id";
            $params[':id'] = $idLiquidacion;
        } else {
            $where .= " AND r.id_compra = :id";
            $params[':id'] = $idCompra;
        }

        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial, 
                       r.fecha_emision, r.total_retenido, r.estado,
                       p.razon_social AS proveedor_nombre
                FROM retencion_compra_cabecera r
                LEFT JOIN proveedores p ON p.id = r.id_proveedor
                WHERE $where
                ORDER BY r.fecha_emision DESC";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // Para SRI — sin filtro eliminado
    public function getPorIdSri(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT r.*,
                    p.razon_social      AS proveedor_razon_social,
                    p.razon_social      AS proveedor_nombre,
                    p.identificacion    AS proveedor_identificacion,
                    p.tipo_id_proveedor AS proveedor_tipo_id,
                    p.direccion         AS proveedor_direccion,
                    p.email             AS proveedor_email,
                    e.nombre            AS empresa_razon_social,
                    e.ruc               AS empresa_ruc,
                    e.direccion         AS empresa_direccion,
                    e.nombre_comercial  AS empresa_nombre_comercial,
                    e.obligado_contabilidad AS empresa_obligado_contabilidad,
                    e.resolucion_contribuyente AS empresa_contribuyente_especial,
                    e.tipo_ambiente     AS empresa_tipo_ambiente,
                    ep.codigo_punto     AS punto_codigo,
                    ep.direccion_punto  AS punto_direccion,
                    ee.codigo           AS estab_codigo,
                    ee.direccion        AS estab_direccion
                FROM retencion_compra_cabecera r
                LEFT JOIN proveedores p           ON p.id  = r.id_proveedor
                LEFT JOIN empresas e              ON e.id  = r.id_empresa
                LEFT JOIN empresa_punto_emision ep ON ep.id = r.id_punto_emision
                LEFT JOIN empresa_establecimiento ee ON ee.id = r.id_establecimiento
                WHERE r.id = :id AND r.id_empresa = :ie";

        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':ie' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Detalle (líneas de retención) ────────────────────────────

    public function getDetalle(int $idRetencion): array
    {
        // codigo_sri: el código que va al XML/RIDE/ATS (renta = código ATS). Se calcula aquí
        // porque las líneas antiguas guardaron codigo_ret (p. ej. 3120 en lugar de 312A).
        $sql = "SELECT d.*,
                    rs.concepto_ret AS sri_concepto,
                    rs.porcentaje_ret AS sri_porcentaje,
                    rs.impuesto_ret AS sri_tipo,
                    " . \App\Helpers\CruceRetencionSri::codigoSri('rsc', 'd.codigo_retencion') . " AS codigo_sri
                FROM retencion_compra_detalle d
                LEFT JOIN retenciones_sri rs ON rs.id = d.id_retencion_sri
                " . \App\Helpers\CruceRetencionSri::joinLateral('d.codigo_retencion', 'd.id_retencion_sri', 'rsc') . "
                WHERE d.id_retencion = :ir
                ORDER BY d.codigo_impuesto, d.codigo_retencion";

        $st = $this->db->prepare($sql);
        $st->execute([':ir' => $idRetencion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Datos económicos del documento sustento (esquema SRI 2.0.0) ───────────

    /**
     * Reúne los datos del documento sustento (compra o liquidación vinculada)
     * que exige el comprobante de retención v2.0.0: código de sustento,
     * totales e impuestos (IVA) del documento que originó la retención.
     *
     * @param array $cabecera Fila de retencion_compra_cabecera (con id_empresa,
     *                        id_compra / id_liquidacion, numero_autorizacion_sustento).
     * @return array{codSustento:?string, numAutDocSustento:?string,
     *               fechaRegistroContable:?string, pagoLocExt:string,
     *               totalSinImpuestos:float, importeTotal:float, impuestos:array}
     */
    public function getDatosDocSustento(array $cabecera): array
    {
        $idEmpresa = (int)($cabecera['id_empresa'] ?? 0);

        $out = [
            'codSustento'             => null,
            'numAutDocSustento'       => $cabecera['numero_autorizacion_sustento'] ?? null,
            'fechaEmisionDocSustento' => null,
            'fechaRegistroContable'   => null,
            'pagoLocExt'            => '01', // 01 = pago a residente/local
            'parteRel'              => 'NO', // parte relacionada (SI/NO)
            'totalSinImpuestos'     => 0.0,
            'importeTotal'          => 0.0,
            'impuestos'             => [],
        ];

        $idCompra      = (int)($cabecera['id_compra'] ?? 0);
        $idLiquidacion = (int)($cabecera['id_liquidacion'] ?? 0);

        if ($idCompra > 0) {
            $sql = "SELECT c.total_sin_impuestos, c.importe_total, c.numero_autorizacion,
                           c.fecha_emision, c.fecha_registro, c.parte_relacionada, st.codigo AS sustento_codigo
                    FROM compras_cabecera c
                    LEFT JOIN sustento_tributario st ON st.id = c.id_sustento_tributario
                    WHERE c.id = :id AND c.id_empresa = :ie";
            $st = $this->db->prepare($sql);
            $st->execute([':id' => $idCompra, ':ie' => $idEmpresa]);
            $doc = $st->fetch(PDO::FETCH_ASSOC);

            if ($doc) {
                $out['totalSinImpuestos']       = (float)$doc['total_sin_impuestos'];
                $out['importeTotal']            = (float)$doc['importe_total'];
                $out['codSustento']             = ($doc['sustento_codigo'] ?? '') !== '' ? $doc['sustento_codigo'] : null;
                $out['fechaEmisionDocSustento'] = $doc['fecha_emision'] ?? null;
                $out['fechaRegistroContable']   = $doc['fecha_registro'] ?? null;
                $pr = $doc['parte_relacionada'] ?? false;
                $out['parteRel'] = ($pr === true || $pr === 't' || $pr === '1' || $pr === 1) ? 'SI' : 'NO';
                if (empty($out['numAutDocSustento'])) {
                    $out['numAutDocSustento'] = $doc['numero_autorizacion'] ?? null;
                }

                $sqlImp = "SELECT ci.codigo_impuesto, ci.codigo_porcentaje, ci.tarifa,
                                  SUM(ci.base_imponible) AS base_imponible, SUM(ci.valor) AS valor
                           FROM compras_detalle_impuestos ci
                           JOIN compras_detalle cd ON cd.id = ci.id_compra_detalle
                           WHERE cd.id_compra = :id AND ci.codigo_impuesto = '2'
                           GROUP BY ci.codigo_impuesto, ci.codigo_porcentaje, ci.tarifa
                           ORDER BY ci.tarifa";
                $sti = $this->db->prepare($sqlImp);
                $sti->execute([':id' => $idCompra]);
                $out['impuestos'] = $sti->fetchAll(PDO::FETCH_ASSOC);
            }
        } elseif ($idLiquidacion > 0) {
            $sql = "SELECT l.total_sin_impuestos, l.importe_total, l.fecha_emision, st.codigo AS sustento_codigo,
                           COALESCE(NULLIF(l.numero_autorizacion, ''), l.clave_acceso) AS numero_autorizacion
                    FROM liquidaciones_cabecera l
                    LEFT JOIN sustento_tributario st ON st.id = l.id_sustento_tributario
                    WHERE l.id = :id AND l.id_empresa = :ie";
            $st = $this->db->prepare($sql);
            $st->execute([':id' => $idLiquidacion, ':ie' => $idEmpresa]);
            $doc = $st->fetch(PDO::FETCH_ASSOC);

            if ($doc) {
                $out['totalSinImpuestos']       = (float)$doc['total_sin_impuestos'];
                $out['importeTotal']            = (float)$doc['importe_total'];
                $out['codSustento']             = ($doc['sustento_codigo'] ?? '') !== '' ? $doc['sustento_codigo'] : null;
                $out['fechaEmisionDocSustento'] = $doc['fecha_emision'] ?? null;
                // La liquidación es un comprobante electrónico propio: su número de
                // autorización (= clave de acceso) es el numAutDocSustento del XML.
                if (empty($out['numAutDocSustento'])) {
                    $out['numAutDocSustento'] = $doc['numero_autorizacion'] ?? null;
                }

                $sqlImp = "SELECT li.codigo_impuesto, li.codigo_porcentaje, li.tarifa,
                                  SUM(li.base_imponible) AS base_imponible, SUM(li.valor) AS valor
                           FROM liquidaciones_detalle_impuestos li
                           JOIN liquidaciones_detalle d ON d.id = li.id_detalle
                           WHERE d.id_cabecera = :id AND li.codigo_impuesto = '2'
                           GROUP BY li.codigo_impuesto, li.codigo_porcentaje, li.tarifa
                           ORDER BY li.tarifa";
                $sti = $this->db->prepare($sqlImp);
                $sti->execute([':id' => $idLiquidacion]);
                $out['impuestos'] = $sti->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        // Código de sustento capturado manualmente (cuando no viene del documento vinculado)
        if (empty($out['codSustento']) && !empty($cabecera['id_sustento_tributario'])) {
            $stSus = $this->db->prepare("SELECT codigo FROM sustento_tributario WHERE id = ?");
            $stSus->execute([(int)$cabecera['id_sustento_tributario']]);
            $codSus = $stSus->fetchColumn();
            if ($codSus) $out['codSustento'] = $codSus;
        }

        // Fallback: documento sustento NO registrado en el sistema → usar los totales
        // capturados manualmente en la retención (doc_sustento_*).
        if ($out['importeTotal'] <= 0 && empty($out['impuestos'])) {
            $subtotal = (float)($cabecera['doc_sustento_subtotal'] ?? 0);
            $iva      = (float)($cabecera['doc_sustento_iva'] ?? 0);
            $total    = (float)($cabecera['doc_sustento_total'] ?? 0);
            if ($total <= 0) $total = $subtotal + $iva;

            if ($total > 0 || $subtotal > 0) {
                $out['totalSinImpuestos'] = $subtotal;
                $out['importeTotal']      = $total;

                if ($iva > 0 && $subtotal > 0) {
                    // La tarifa NO se deduce como iva/subtotal: por el redondeo de
                    // centavos da 14.99 en vez de 15 y el XSD (totalDigits 3) lo
                    // rechaza ("ARCHIVO NO CUMPLE ESTRUCTURA XML").
                    [$tarifa, $baseGravada] = $this->tarifaIvaDesdeTotales($subtotal, $iva);
                    $out['impuestos'][] = [
                        'codigo_impuesto'   => '2',
                        'codigo_porcentaje' => '', // se deriva de la tarifa en el XML
                        'tarifa'            => $tarifa,
                        'base_imponible'    => $baseGravada,
                        'valor'             => $iva,
                    ];
                    // Documento mixto: la parte del subtotal que no paga IVA va como tarifa 0.
                    $baseCero = round($subtotal - $baseGravada, 2);
                    if ($baseCero > 0) {
                        $out['impuestos'][] = [
                            'codigo_impuesto'   => '2',
                            'codigo_porcentaje' => '0',
                            'tarifa'            => 0.0,
                            'base_imponible'    => $baseCero,
                            'valor'             => 0.0,
                        ];
                    }
                } elseif ($subtotal > 0) {
                    // Documento sin IVA (tarifa 0)
                    $out['impuestos'][] = [
                        'codigo_impuesto'   => '2',
                        'codigo_porcentaje' => '0',
                        'tarifa'            => 0.0,
                        'base_imponible'    => $subtotal,
                        'valor'             => 0.0,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Tarifa de IVA (válida en el SRI) y base gravada a partir de los totales
     * capturados a mano del documento sustento.
     *
     * - Si iva/subtotal está a ±0,1 puntos de una tarifa real, todo el subtotal
     *   es base de esa tarifa (caso normal: 14,99 % → 15 %).
     * - Si no (documento mixto 0 % + gravado), se asume la tarifa vigente (15 %)
     *   o la primera cuya base implícita (iva / tarifa) quepa en el subtotal, y el
     *   resto del subtotal lo declara el llamador como tarifa 0.
     *
     * @return array{0: float, 1: float} [tarifa, baseGravada]
     */
    private function tarifaIvaDesdeTotales(float $subtotal, float $iva): array
    {
        $tarifas = [15.0, 12.0, 5.0, 13.0, 14.0, 8.0];
        $ratio   = $iva / $subtotal * 100;

        foreach ($tarifas as $t) {
            if (abs($ratio - $t) <= 0.1) {
                return [$t, $subtotal];
            }
        }
        foreach ($tarifas as $t) {
            $base = round($iva / $t * 100, 2);
            if ($base <= $subtotal) {
                return [$t, $base];
            }
        }
        // IVA mayor al 15 % del subtotal: dato capturado inconsistente; se
        // declara al 15 % para no romper el XSD (el SRI validará las diferencias).
        return [15.0, $subtotal];
    }

    // ── Insertar cabecera ────────────────────────────────────────

    /**
     * Desglose del total retenido por impuesto: columna de la cabecera → clave del
     * arreglo de datos.
     *
     * La migración original declaraba total_retenido_renta / total_retenido_iva,
     * pero el INSERT nunca las escribió y hay instalaciones donde la tabla ni
     * siquiera las tiene (el ISD, además, nunca tuvo columna). Se resuelven contra
     * el esquema real para que el módulo funcione igual antes y después de ejecutar
     * database/migrations/20260909_retencion_compra_totales_por_impuesto.sql.
     */
    private const COLUMNAS_TOTALES_IMPUESTO = [
        'total_retenido_renta' => 'total_retenido_renta',
        'total_retenido_iva'   => 'total_retenido_iva',
        'total_retenido_isd'   => 'total_retenido_isd',
    ];

    private ?array $totalesImpuestoDisponibles = null;

    /** @return string[] Columnas de desglose que existen en la tabla. */
    private function totalesPorImpuestoDisponibles(): array
    {
        if ($this->totalesImpuestoDisponibles === null) {
            $this->totalesImpuestoDisponibles = array_values(array_filter(
                array_keys(self::COLUMNAS_TOTALES_IMPUESTO),
                fn(string $col) => $this->columnaExiste('retencion_compra_cabecera', $col)
            ));
        }
        return $this->totalesImpuestoDisponibles;
    }

    /** Parámetros (`:tot_<columna>`) con el desglose que la tabla sí admite. */
    private function paramsTotalesPorImpuesto(array $d): array
    {
        $params = [];
        foreach ($this->totalesPorImpuestoDisponibles() as $col) {
            $params[':tot_' . $col] = round((float) ($d[self::COLUMNAS_TOTALES_IMPUESTO[$col]] ?? 0), 2);
        }
        return $params;
    }

    public function insertCabecera(array $d): int
    {
        $totales = $this->totalesPorImpuestoDisponibles();
        $colsTot = $totales ? ', ' . implode(', ', $totales) : '';
        $valsTot = $totales ? ', :tot_' . implode(', :tot_', $totales) : '';

        $sql = "INSERT INTO retencion_compra_cabecera (
                    id_empresa, id_proveedor, id_usuario, id_establecimiento, id_punto_emision,
                    fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso,
                    tipo_ambiente, tipo_emision, periodo_fiscal,
                    tipo_doc_sustento, id_compra, id_liquidacion, id_sustento_tributario,
                    num_doc_sustento, fecha_emision_doc_sustento,
                    doc_sustento_subtotal, doc_sustento_iva, doc_sustento_total,
                    total_retenido{$colsTot}, numero_autorizacion,
                    estado, detalle_xml, ruc_proveedor_sistema,
                    created_by, updated_by
                ) VALUES (
                    :ie, :ip, :iu, :iest, :ipt,
                    :fe, :estab, :pto, :sec, :ca,
                    :ta, :tem, :pf,
                    :tds, :idc, :idl, :ist,
                    :nds, :feds,
                    :dss, :dsi, :dst,
                    :tr{$valsTot}, :na,
                    :est, :dxml, :rps,
                    :cb, :ub
                ) RETURNING id";

        $st = $this->db->prepare($sql);
        $st->execute($this->paramsTotalesPorImpuesto($d) + [
            ':ie'   => $d['id_empresa'],
            ':ip'   => $d['id_proveedor'],
            ':iu'   => !empty($d['id_usuario']) ? $d['id_usuario'] : null,
            ':iest' => !empty($d['id_establecimiento']) ? $d['id_establecimiento'] : null,
            ':ipt'  => !empty($d['id_punto_emision']) ? $d['id_punto_emision'] : null,
            ':fe'   => $d['fecha_emision'],
            ':estab'=> $d['establecimiento'] ?? '001',
            ':pto'  => $d['punto_emision']   ?? '001',
            ':sec'  => $d['secuencial']      ?? null,
            ':ca'   => $d['clave_acceso']    ?? null,
            ':ta'   => $d['tipo_ambiente']   ?? '1',
            ':tem'  => $d['tipo_emision']    ?? '1',
            ':pf'   => $d['periodo_fiscal']  ?? null,
            ':tds'  => $d['tipo_doc_sustento'] ?? '01',
            ':idc'  => !empty($d['id_compra']) ? $d['id_compra'] : null,
            ':idl'  => !empty($d['id_liquidacion']) ? $d['id_liquidacion'] : null,
            ':ist'  => !empty($d['id_sustento_tributario']) ? (int)$d['id_sustento_tributario'] : null,
            ':nds'  => $d['num_doc_sustento']  ?? null,
            ':feds' => !empty($d['fecha_emision_doc_sustento']) ? $d['fecha_emision_doc_sustento'] : null,
            ':dss'  => $d['doc_sustento_subtotal'] ?? 0,
            ':dsi'  => $d['doc_sustento_iva']      ?? 0,
            ':dst'  => $d['doc_sustento_total']    ?? 0,
            ':tr'   => $d['total_retenido']       ?? 0,
            ':na'   => $d['clave_acceso']         ?? null,
            ':est'  => $d['estado']    ?? 'borrador',
            ':dxml' => $d['detalle_xml'] ?? null,
            ':rps'  => $d['ruc_proveedor_sistema'] ?? null,
            ':cb'   => !empty($d['id_usuario']) ? $d['id_usuario'] : null,
            ':ub'   => !empty($d['id_usuario']) ? $d['id_usuario'] : null,
        ]);

        return (int) $st->fetchColumn();
    }

    // ── Actualizar cabecera ──────────────────────────────────────

    public function updateCabecera(int $id, int $idEmpresa, array $d): bool
    {
        $setTot = '';
        foreach ($this->totalesPorImpuestoDisponibles() as $col) {
            $setTot .= "\n                    {$col} = :tot_{$col},";
        }

        $sql = "UPDATE retencion_compra_cabecera SET
                    id_proveedor               = :ip,
                    id_establecimiento         = :iest,
                    id_punto_emision           = :ipt,
                    fecha_emision              = :fe,
                    establecimiento            = :estab,
                    punto_emision              = :pto,
                    secuencial                 = :sec,
                    clave_acceso               = :ca,
                    tipo_ambiente              = :ta,
                    periodo_fiscal             = :pf,
                    tipo_doc_sustento          = :tds,
                    id_compra                  = :idc,
                    id_liquidacion             = :idl,
                    id_sustento_tributario     = :ist,
                    num_doc_sustento           = :nds,
                    fecha_emision_doc_sustento = :feds,
                    doc_sustento_subtotal      = :dss,
                    doc_sustento_iva           = :dsi,
                    doc_sustento_total         = :dst,
                    total_retenido             = :tr,{$setTot}
                    numero_autorizacion        = :na,
                    estado                     = :est,
                    updated_by                 = :ub,
                    updated_at                 = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :ie AND eliminado = false";

        $st = $this->db->prepare($sql);
        $st->execute($this->paramsTotalesPorImpuesto($d) + [
            ':ip'   => $d['id_proveedor'],
            ':iest' => !empty($d['id_establecimiento']) ? $d['id_establecimiento'] : null,
            ':ipt'  => !empty($d['id_punto_emision'])   ? $d['id_punto_emision']   : null,
            ':fe'   => $d['fecha_emision'],
            ':estab'=> $d['establecimiento'] ?? '001',
            ':pto'  => $d['punto_emision']   ?? '001',
            ':sec'  => $d['secuencial']      ?? null,
            ':ca'   => $d['clave_acceso']    ?? null,
            ':ta'   => $d['tipo_ambiente']   ?? '1',
            ':pf'   => $d['periodo_fiscal']  ?? null,
            ':tds'  => $d['tipo_doc_sustento'] ?? '01',
            ':idc'  => !empty($d['id_compra']) ? $d['id_compra'] : null,
            ':idl'  => !empty($d['id_liquidacion']) ? $d['id_liquidacion'] : null,
            ':ist'  => !empty($d['id_sustento_tributario']) ? (int)$d['id_sustento_tributario'] : null,
            ':nds'  => $d['num_doc_sustento']  ?? null,
            ':feds' => !empty($d['fecha_emision_doc_sustento']) ? $d['fecha_emision_doc_sustento'] : null,
            ':dss'  => $d['doc_sustento_subtotal'] ?? 0,
            ':dsi'  => $d['doc_sustento_iva']      ?? 0,
            ':dst'  => $d['doc_sustento_total']    ?? 0,
            ':tr'   => $d['total_retenido']       ?? 0,
            ':na'   => $d['clave_acceso']         ?? null,
            ':est'  => $d['estado'] ?? 'borrador',
            ':ub'   => $d['id_usuario'] ?? null,
            ':id'   => $id,
            ':ie'   => $idEmpresa,
        ]);

        return $st->rowCount() > 0;
    }

    // ── Insertar línea de detalle ────────────────────────────────

    public function insertDetalle(array $d): void
    {
        $sql = "INSERT INTO retencion_compra_detalle (
                    id_empresa, id_retencion,
                    codigo_impuesto, id_retencion_sri, codigo_retencion, concepto,
                    base_imponible, porcentaje_retener, valor_retenido,
                    cod_doc_sustento, num_doc_sustento, fecha_emision_doc_sustento
                ) VALUES (
                    :ie, :ir,
                    :ci, :irs, :cr, :con,
                    :bi, :pr, :vr,
                    :cds, :nds, :feds
                )";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':ie'   => $d['id_empresa'],
            ':ir'   => $d['id_retencion'],
            ':ci'   => $d['codigo_impuesto'],
            ':irs'  => !empty($d['id_retencion_sri']) ? $d['id_retencion_sri'] : null,
            ':cr'   => $d['codigo_retencion'],
            ':con'  => $d['concepto'] ?? null,
            ':bi'   => $d['base_imponible'],
            ':pr'   => $d['porcentaje_retener'],
            ':vr'   => $d['valor_retenido'] ?? 0,
            ':cds'  => $d['cod_doc_sustento'] ?? '01',
            ':nds'  => $d['num_doc_sustento'] ?? null,
            ':feds' => !empty($d['fecha_emision_doc_sustento']) ? $d['fecha_emision_doc_sustento'] : null,
        ]);
    }

    // ── Eliminar detalle ─────────────────────────────────────────

    public function deleteDetalle(int $idRetencion): void
    {
        $this->db->prepare("DELETE FROM retencion_compra_detalle WHERE id_retencion = :ir")
                 ->execute([':ir' => $idRetencion]);
    }

    // ── Eliminación lógica ───────────────────────────────────────

    public function eliminarLogico(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE retencion_compra_cabecera
             SET eliminado = true, 
                 deleted_at = CURRENT_TIMESTAMP, 
                 deleted_by = :du,
                 updated_at = CURRENT_TIMESTAMP, 
                 updated_by = :ub
             WHERE id = :id AND id_empresa = :ie AND eliminado = false"
        );
        $st->execute([
            ':du' => $idUsuario, 
            ':ub' => $idUsuario, 
            ':id' => $id, 
            ':ie' => $idEmpresa
        ]);
        return $st->rowCount() > 0;
    }

    // ── Actualizar estado SRI ────────────────────────────────────

    public function actualizarEstadoSri(int $id, array $d): void
    {
        $sets   = ['updated_at = CURRENT_TIMESTAMP'];
        $params = [':id' => $id];

        // La tabla real no siempre tiene todas las columnas de seguimiento SRI de la
        // migración original (p. ej. estado_sri no existe): solo se escriben las que
        // existen, igual que SriEnvioService::actualizarEstadoDocumento().
        $columnas = [
            'estado'              => ':est',
            'numero_autorizacion' => ':na',
            'fecha_autorizacion'  => ':fa',
            'xml_autorizado'      => ':xml',
            'mensajes_sri'        => ':msg',
            'clave_acceso'        => ':ca',
        ];
        foreach ($columnas as $col => $ph) {
            if (array_key_exists($col, $d) && $this->columnaExiste('retencion_compra_cabecera', $col)) {
                $sets[]      = "{$col} = {$ph}";
                $params[$ph] = $d[$col];
            }
        }

        $this->db->prepare("UPDATE retencion_compra_cabecera SET " . implode(', ', $sets) . " WHERE id = :id")
                 ->execute($params);
    }

    // ── Verificar unicidad de clave de acceso ────────────────────

    public function existeClaveAcceso(string $clave, ?int $excluirId = null): bool
    {
        $sql    = "SELECT COUNT(*) FROM retencion_compra_cabecera WHERE clave_acceso = :ca AND eliminado = false";
        $params = [':ca' => $clave];
        if ($excluirId !== null) {
            $sql          .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    /**
     * Verifica si un secuencial ya está en uso para el punto de emisión y ambiente.
     * Segrega por tipo_ambiente (pruebas/producción llevan secuenciales independientes),
     * igual que el generador SecuencialRepository.
     */
    public function existeSecuencial(int $idEmpresa, int $idEstablecimiento, int $idPunto, string $secuencial, string $tipoAmbiente, ?int $excluirId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM retencion_compra_cabecera
                WHERE id_empresa = :ie AND id_establecimiento = :iest AND id_punto_emision = :ipt
                  AND secuencial = :sec AND tipo_ambiente = :amb AND eliminado = false";
        $params = [
            ':ie'   => $idEmpresa,
            ':iest' => $idEstablecimiento,
            ':ipt'  => $idPunto,
            ':sec'  => $secuencial,
            ':amb'  => $tipoAmbiente,
        ];
        if ($excluirId !== null) {
            $sql          .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    /** Catálogo de sustento tributario (tabla 5 SRI), con los tipos de comprobante que aplican. */
    public function getSustentosTributarios(): array
    {
        return $this->db->query(
            "SELECT id, codigo, nombre, tipo_comprobante FROM sustento_tributario WHERE status = 1 ORDER BY codigo ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Buscar compras disponibles para retener ──────────────────

    public function buscarComprasDisponibles(int $idEmpresa, string $buscar): array
    {
        $sql = "SELECT
                    c.id,
                    c.tipo_comprobante,
                    COALESCE(c.establecimiento_prov,'') || '-' || COALESCE(c.punto_emision_prov,'') || '-' || COALESCE(c.secuencial_prov,'') AS num_comprobante,
                    c.fecha_emision,
                    p.razon_social AS proveedor_nombre,
                    p.identificacion AS proveedor_ruc,
                    c.importe_total,
                    c.numero_autorizacion,
                    '01' AS tipo_doc_sri
                FROM compras_cabecera c
                LEFT JOIN proveedores p ON p.id = c.id_proveedor
                WHERE c.id_empresa = :ie
                  AND c.eliminado = false
                  AND c.estado NOT IN ('anulado')
                  AND (
                      p.razon_social ILIKE :b
                      OR p.identificacion ILIKE :b
                      OR c.secuencial_prov ILIKE :b
                      OR c.numero_autorizacion ILIKE :b
                  )
                ORDER BY c.fecha_emision DESC
                LIMIT 20";

        $st = $this->db->prepare($sql);
        $st->execute([':ie' => $idEmpresa, ':b' => '%' . $buscar . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Documento sustento: compras y liquidaciones de compra ────

    /**
     * Documentos sobre los que se puede emitir una retención: compras registradas
     * (factura 01, liquidación recibida 03, nota de débito 05) y liquidaciones de
     * compra emitidas por la propia empresa (codDoc 03). Cada fila trae lo necesario
     * para llenar el modal: proveedor, número, fecha, subtotal, IVA y autorización.
     *
     * @param string|null $origen 'compra' | 'liquidacion' | null (ambos)
     * @param int|null    $id     Documento concreto (requiere $origen). Con id no se
     *                            filtra el tipo de la compra: se abre desde la propia
     *                            compra y, como antes, el servidor avisa al guardar si
     *                            su tipo no corresponde.
     */
    public function buscarDocumentosSustento(
        int $idEmpresa,
        string $buscar = '',
        ?int $idProveedor = null,
        ?string $origen = null,
        ?int $id = null,
        int $limit = 20
    ): array {
        $params = [];
        $partes = [];

        if ($origen === null || $origen === 'compra') {
            $whereC = "c.id_empresa = :ie_c AND c.eliminado = false
                       AND COALESCE(c.estado, '') NOT IN ('anulado', 'anulada')
                       " . ($id ? '' : "AND c.tipo_comprobante IN ('01', '03', '05')") . "
                       AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie_c2)";
            $params[':ie_c']  = $idEmpresa;
            $params[':ie_c2'] = $idEmpresa;
            if ($idProveedor) { $whereC .= ' AND c.id_proveedor = :prov_c'; $params[':prov_c'] = $idProveedor; }
            if ($id)          { $whereC .= ' AND c.id = :id_c';             $params[':id_c']   = $id; }
            $condC = \App\Helpers\FiltrosBusqueda::condicionTexto([
                'p.razon_social', 'p.identificacion', 'c.secuencial_prov', 'c.numero_autorizacion',
                "COALESCE(c.establecimiento_prov,'') || '-' || COALESCE(c.punto_emision_prov,'') || '-' || COALESCE(c.secuencial_prov,'')",
            ], $buscar, $params, 'bc');
            if ($condC !== '') $whereC .= " AND $condC";

            $partes[] = "SELECT 'compra' AS origen, c.id, c.tipo_comprobante AS tipo_doc_sri,
                                COALESCE(c.establecimiento_prov,'') || '-' || COALESCE(c.punto_emision_prov,'') || '-' || COALESCE(c.secuencial_prov,'') AS num_comprobante,
                                c.fecha_emision, c.id_proveedor,
                                p.razon_social AS proveedor_nombre, p.identificacion AS proveedor_ruc,
                                p.direccion AS proveedor_direccion, p.email AS proveedor_email,
                                COALESCE(c.total_sin_impuestos, 0) AS subtotal,
                                COALESCE((SELECT SUM(ci.valor) FROM compras_detalle_impuestos ci
                                          JOIN compras_detalle cd ON cd.id = ci.id_compra_detalle
                                          WHERE cd.id_compra = c.id AND ci.codigo_impuesto = '2'), 0) AS iva,
                                COALESCE(c.importe_total, 0) AS importe_total,
                                c.numero_autorizacion, c.id_sustento_tributario, c.estado,
                                EXISTS (SELECT 1 FROM retencion_compra_cabecera r
                                         WHERE r.id_compra = c.id AND r.id_empresa = c.id_empresa
                                           AND r.eliminado = false AND r.estado <> 'anulada') AS tiene_retencion
                           FROM compras_cabecera c
                           JOIN proveedores p ON p.id = c.id_proveedor
                          WHERE $whereC";
        }

        if ($origen === null || $origen === 'liquidacion') {
            $whereL = "l.id_empresa = :ie_l AND l.eliminado = false
                       AND COALESCE(l.estado, '') NOT IN ('anulado', 'anulada')
                       AND l.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie_l2)";
            $params[':ie_l']  = $idEmpresa;
            $params[':ie_l2'] = $idEmpresa;
            if ($idProveedor) { $whereL .= ' AND l.id_proveedor = :prov_l'; $params[':prov_l'] = $idProveedor; }
            if ($id)          { $whereL .= ' AND l.id = :id_l';             $params[':id_l']   = $id; }
            $condL = \App\Helpers\FiltrosBusqueda::condicionTexto([
                'p.razon_social', 'p.identificacion', 'l.secuencial', 'l.numero_autorizacion', 'l.clave_acceso',
                "COALESCE(l.establecimiento,'') || '-' || COALESCE(l.punto_emision,'') || '-' || COALESCE(l.secuencial,'')",
            ], $buscar, $params, 'bl');
            if ($condL !== '') $whereL .= " AND $condL";

            $partes[] = "SELECT 'liquidacion' AS origen, l.id, '03' AS tipo_doc_sri,
                                COALESCE(l.establecimiento,'') || '-' || COALESCE(l.punto_emision,'') || '-' || COALESCE(l.secuencial,'') AS num_comprobante,
                                l.fecha_emision, l.id_proveedor,
                                p.razon_social AS proveedor_nombre, p.identificacion AS proveedor_ruc,
                                p.direccion AS proveedor_direccion, p.email AS proveedor_email,
                                COALESCE(l.total_sin_impuestos, 0) AS subtotal,
                                COALESCE((SELECT SUM(li.valor) FROM liquidaciones_detalle_impuestos li
                                          JOIN liquidaciones_detalle d ON d.id = li.id_detalle
                                          WHERE d.id_cabecera = l.id AND li.codigo_impuesto = '2'), 0) AS iva,
                                COALESCE(l.importe_total, 0) AS importe_total,
                                COALESCE(NULLIF(l.numero_autorizacion, ''), l.clave_acceso) AS numero_autorizacion,
                                l.id_sustento_tributario, l.estado,
                                EXISTS (SELECT 1 FROM retencion_compra_cabecera r
                                         WHERE r.id_liquidacion = l.id AND r.id_empresa = l.id_empresa
                                           AND r.eliminado = false AND r.estado <> 'anulada') AS tiene_retencion
                           FROM liquidaciones_cabecera l
                           JOIN proveedores p ON p.id = l.id_proveedor
                          WHERE $whereL";
        }

        if (empty($partes)) {
            return [];
        }

        $limit = max(1, min(50, $limit));
        $sql = 'SELECT * FROM (' . implode(' UNION ALL ', $partes) . ") d
                ORDER BY d.fecha_emision DESC, d.id DESC
                LIMIT $limit";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Obtener retenciones_sri activas ──────────────────────────

    /**
     * Catálogo de códigos de retención del SRI para el selector del modal.
     *
     * @param string|null $campoBusqueda Columna del modal desde la que se escribió:
     *                                   'porcentaje' busca solo por porcentaje;
     *                                   cualquier otro valor busca en todas las columnas.
     */
    public function getRetencionesSri(
        ?string $tipo = null,
        ?string $buscar = null,
        ?string $fecha = null,
        ?string $campoBusqueda = null
    ): array {
        $sql    = "SELECT id, codigo_ret, cod_anexo_ret, concepto_ret, porcentaje_ret, impuesto_ret,
                          (CASE WHEN UPPER(impuesto_ret) = 'RENTA' THEN COALESCE(NULLIF(cod_anexo_ret, ''), codigo_ret) ELSE codigo_ret END) AS codigo_sri
                   FROM retenciones_sri WHERE status = 1";
        $params = [];
        if ($tipo !== null) {
            $sql          .= ' AND impuesto_ret = :tipo';
            $params[':tipo'] = $tipo;
        }
        if ($buscar !== null && trim($buscar) !== '') {
            // Busca en TODAS las columnas del catálogo (código, concepto,
            // porcentaje, impuesto y código del anexo), palabra por palabra y sin
            // distinguir mayúsculas ni tildes.
            $cond = $campoBusqueda === 'porcentaje'
                ? \App\Helpers\BusquedaRetencionSri::condicionPorcentaje($buscar, $params)
                : \App\Helpers\BusquedaRetencionSri::condicion(
                    \App\Helpers\BusquedaRetencionSri::COLUMNAS_CATALOGO,
                    $buscar,
                    $params
                );
            if ($cond !== '') {
                $sql .= ' AND ' . $cond;
            }
        }
        if ($fecha !== null) {
            $sql .= ' AND (desde IS NULL OR desde <= :f) AND (hasta IS NULL OR hasta >= :f)';
            $params[':f'] = $fecha;
        }
        $sql .= ' ORDER BY impuesto_ret, codigo_ret::text';

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Verificar si ya existe una retención para un documento de sustento ──

    /**
     * Devuelve la retención que ya cubre ese documento de sustento, o null si no hay
     * ninguna. Sirve para bloquear duplicados diciendo CUÁL es el documento que choca.
     *
     * La identidad de un documento de compra es **proveedor + tipo + número**: cada
     * proveedor numera sus facturas por su cuenta, así que dos proveedores distintos
     * pueden emitir la misma "001-001-000000123" y ninguna de las dos duplica a la
     * otra. Por eso el proveedor forma parte de la condición.
     *
     * Se acota además al ambiente actual de la empresa (mismo criterio que
     * getListado): si no, una retención de pruebas —invisible en el listado— seguiría
     * bloqueando en producción.
     */
    public function buscarRetencionParaDocSustento(
        int $idEmpresa,
        int $idProveedor,
        string $tipoDocSustento,
        string $numDocSustento,
        ?int $excluirId = null
    ): ?array {
        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial,
                       r.fecha_emision, r.estado, p.razon_social AS proveedor
                FROM retencion_compra_cabecera r
                LEFT JOIN proveedores p ON p.id = r.id_proveedor
                WHERE r.id_empresa = :ie
                  AND r.id_proveedor = :ip
                  AND r.tipo_doc_sustento = :tds
                  AND r.num_doc_sustento = :nds
                  AND r.eliminado = false
                  AND r.estado <> 'anulada'
                  AND COALESCE(r.tipo_ambiente, '1') = COALESCE(
                        (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie),
                        COALESCE(r.tipo_ambiente, '1'))";
        $params = [
            ':ie'  => $idEmpresa,
            ':ip'  => $idProveedor,
            ':tds' => $tipoDocSustento,
            ':nds' => $numDocSustento,
        ];
        if ($excluirId !== null) {
            $sql            .= ' AND r.id <> :eid';
            $params[':eid']  = $excluirId;
        }
        $sql .= ' ORDER BY r.id LIMIT 1';

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    // ── Verificar si ya existe una retención para una compra ─────

    public function existeRetencionParaCompra(int $idCompra, int $idEmpresa, ?int $excluirId = null): bool
    {
        $sql    = "SELECT COUNT(*) FROM retencion_compra_cabecera
                   WHERE id_compra = :ic AND id_empresa = :ie AND eliminado = false AND estado <> 'anulada'";
        $params = [':ic' => $idCompra, ':ie' => $idEmpresa];
        if ($excluirId !== null) {
            $sql          .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    // ── Enlazar una retención emitida antes que su compra ─────

    /**
     * Retención hecha cuando la factura de compra aún no estaba registrada: queda con
     * id_compra NULL y solo el número capturado a mano (num_doc_sustento). Al registrar
     * esa compra, se enlaza aquí: mismo proveedor + tipo de documento + número del
     * proveedor (identidad de un documento de compra, ver buscarRetencionParaDocSustento)
     * y mismo ambiente. Mismo cruce que MigracionMysqlService::cruzarRetencionesConCompras,
     * con el número normalizado a 3-3-9 dígitos en ambos lados.
     *
     * Solo si la compra no tiene ya una retención viva (una por documento) y solo la
     * primera candidata. FOR UPDATE: dos registros simultáneos no enlazan la misma.
     *
     * @return array|null Retención enlazada (id, establecimiento, punto_emision, secuencial) o null.
     */
    public function enlazarRetencionPendienteACompra(int $idCompra, int $idEmpresa, int $idUsuario): ?array
    {
        $numRet = "CASE WHEN rc.num_doc_sustento LIKE '%-%-%'
                        THEN LPAD(split_part(rc.num_doc_sustento, '-', 1), 3, '0')
                          || LPAD(split_part(rc.num_doc_sustento, '-', 2), 3, '0')
                          || LPAD(split_part(rc.num_doc_sustento, '-', 3), 9, '0')
                        ELSE regexp_replace(rc.num_doc_sustento, '[^0-9]', '', 'g') END";

        $sql = "WITH cand AS (
                    SELECT rc.id
                    FROM retencion_compra_cabecera rc
                    JOIN compras_cabecera c
                      ON c.id = :ic AND c.id_empresa = :ie AND c.eliminado = false
                    WHERE rc.id_empresa = c.id_empresa
                      AND rc.id_proveedor = c.id_proveedor
                      AND rc.eliminado = false
                      AND rc.estado <> 'anulada'
                      AND rc.id_compra IS NULL
                      AND rc.id_liquidacion IS NULL
                      AND COALESCE(NULLIF(rc.tipo_doc_sustento, ''), '01') = c.tipo_comprobante
                      AND COALESCE(rc.num_doc_sustento, '') <> ''
                      AND $numRet = LPAD(COALESCE(c.establecimiento_prov, ''), 3, '0')
                                 || LPAD(COALESCE(c.punto_emision_prov, ''), 3, '0')
                                 || LPAD(COALESCE(c.secuencial_prov, ''), 9, '0')
                      AND COALESCE(rc.tipo_ambiente::text, '1') = COALESCE(c.tipo_ambiente::text, '1')
                      AND NOT EXISTS (
                            SELECT 1 FROM retencion_compra_cabecera r2
                            WHERE r2.id_compra = c.id AND r2.id_empresa = c.id_empresa
                              AND r2.eliminado = false AND r2.estado <> 'anulada')
                    ORDER BY rc.id
                    LIMIT 1
                    FOR UPDATE OF rc
                )
                UPDATE retencion_compra_cabecera r
                   SET id_compra = :ic_set, updated_at = now(), updated_by = :iu
                  FROM cand
                 WHERE r.id = cand.id
             RETURNING r.id, r.establecimiento, r.punto_emision, r.secuencial, r.num_doc_sustento";

        $st = $this->db->prepare($sql);
        $st->execute([':ic' => $idCompra, ':ic_set' => $idCompra, ':ie' => $idEmpresa, ':iu' => $idUsuario]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    // ── Verificar si ya existe una retención para una liquidación de compra ─────

    public function existeRetencionParaLiquidacion(int $idLiquidacion, int $idEmpresa, ?int $excluirId = null): bool
    {
        $sql    = "SELECT COUNT(*) FROM retencion_compra_cabecera
                   WHERE id_liquidacion = :il AND id_empresa = :ie AND eliminado = false AND estado <> 'anulada'";
        $params = [':il' => $idLiquidacion, ':ie' => $idEmpresa];
        if ($excluirId !== null) {
            $sql          .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    /**
     * Al RESTAURAR una retención eliminada (DocumentoSriRestauracionService): vínculos que,
     * mientras estuvo eliminada, pudieron cambiar y dejarían el sistema inconsistente.
     *  - La compra / liquidación que retenía se eliminó (al borrar la retención, Compras y
     *    Liquidaciones ya permiten eliminar el documento).
     *  - Ese documento ya tiene otra retención vigente (se hizo una nueva en su lugar).
     *  - Otra retención vigente del mismo proveedor ya retiene el mismo documento de
     *    sustento (tipo + número), en el mismo ambiente: es la unicidad de
     *    validarUnicidadDocSustento / uq_retencion_compra_doc_sustento_activo.
     * Devuelve el motivo (para el mensaje) o null si se puede restaurar.
     */
    public function motivoNoRestaurable(int $id, int $idEmpresa): ?string
    {
        $st = $this->db->prepare(
            "SELECT id, id_compra, id_liquidacion, id_proveedor, tipo_doc_sustento, num_doc_sustento,
                    COALESCE(tipo_ambiente, '1') AS tipo_ambiente
               FROM retencion_compra_cabecera
              WHERE id = :id AND id_empresa = :ie AND eliminado = TRUE"
        );
        $st->execute([':id' => $id, ':ie' => $idEmpresa]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return null; // el servicio común ya responde "no se encontró"
        }

        $numero = static fn(array $x): string => trim(implode('-', array_filter([
            $x['establecimiento'] ?? '', $x['punto_emision'] ?? '', $x['secuencial'] ?? '',
        ])), '-');

        // Otra retención vigente (no eliminada ni anulada) que cumpla $cond.
        $otra = function (string $cond, array $params) use ($id, $idEmpresa): ?array {
            $st = $this->db->prepare(
                "SELECT establecimiento, punto_emision, secuencial, estado
                   FROM retencion_compra_cabecera
                  WHERE id_empresa = :ie AND id <> :id AND eliminado = FALSE
                    AND COALESCE(estado, '') <> 'anulada' AND {$cond}
                  ORDER BY id LIMIT 1"
            );
            $st->execute([':ie' => $idEmpresa, ':id' => $id] + $params);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        };

        if (!empty($r['id_compra'])) {
            $st = $this->db->prepare('SELECT 1 FROM compras_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = FALSE');
            $st->execute([(int) $r['id_compra'], $idEmpresa]);
            if (!$st->fetchColumn()) {
                return 'la compra que retenía se eliminó después. Registre la compra de nuevo y emita otra retención.';
            }
            if ($o = $otra('id_compra = :ic', [':ic' => (int) $r['id_compra']])) {
                return 'la compra ya tiene otra retención vigente (' . $numero($o) . ', estado ' . ($o['estado'] ?? '') . ').';
            }
        }
        if (!empty($r['id_liquidacion'])) {
            $st = $this->db->prepare('SELECT 1 FROM liquidaciones_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = FALSE');
            $st->execute([(int) $r['id_liquidacion'], $idEmpresa]);
            if (!$st->fetchColumn()) {
                return 'la liquidación de compra que retenía se eliminó después.';
            }
            if ($o = $otra('id_liquidacion = :il', [':il' => (int) $r['id_liquidacion']])) {
                return 'la liquidación ya tiene otra retención vigente (' . $numero($o) . ', estado ' . ($o['estado'] ?? '') . ').';
            }
        }
        if (!empty($r['id_proveedor']) && trim((string) $r['num_doc_sustento']) !== '' && trim((string) $r['tipo_doc_sustento']) !== '') {
            $o = $otra(
                "id_proveedor = :ip AND tipo_doc_sustento = :tds AND num_doc_sustento = :nds AND COALESCE(tipo_ambiente, '1') = :amb",
                [
                    ':ip'  => (int) $r['id_proveedor'],
                    ':tds' => (string) $r['tipo_doc_sustento'],
                    ':nds' => (string) $r['num_doc_sustento'],
                    ':amb' => (string) $r['tipo_ambiente'],
                ]
            );
            if ($o) {
                return 'el documento de sustento ' . $r['num_doc_sustento'] . ' ya está retenido en la retención '
                    . $numero($o) . ' (estado ' . ($o['estado'] ?? '') . '). Solo se permite una retención por documento y proveedor.';
            }
        }
        return null;
    }

    /**
     * Id del catálogo que corresponde al código de retención de un comprobante (renta por código
     * ATS, IVA por codigo_ret, con respaldo por el otro código). Null si no existe en el catálogo.
     */
    public function getIdRetencionSriPorCodigo(string $codigo): ?int
    {
        $st = $this->db->prepare(
            "SELECT rs.id FROM (SELECT CAST(:c AS varchar) AS cod) v "
            . \App\Helpers\CruceRetencionSri::joinLateral('v.cod', null, 'rs')
        );
        $st->execute([':c' => trim($codigo)]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Conceptos de retención predeterminados del proveedor (ficha → pestaña
     * Retenciones: renta e IVA), para sugerirlos como líneas al emitir la retención
     * desde una compra/liquidación. El SRI cambia tarifas manteniendo el código, así
     * que si la fila asignada ya no está activa o vigente a la fecha se usa la fila
     * vigente del mismo código e impuesto; si no hay ninguna, el concepto se omite.
     */
    public function getRetencionesSugeridasProveedor(int $idProveedor, int $idEmpresa, string $fecha): array
    {
        $st = $this->db->prepare(
            "SELECT r.id, r.codigo_ret, r.cod_anexo_ret, r.concepto_ret, r.porcentaje_ret, r.impuesto_ret,
                    (CASE WHEN UPPER(r.impuesto_ret) = 'RENTA' THEN COALESCE(NULLIF(r.cod_anexo_ret, ''), r.codigo_ret) ELSE r.codigo_ret END) AS codigo_sri
               FROM proveedores p
              CROSS JOIN LATERAL (VALUES (p.id_retencion_renta, 1), (p.id_retencion_iva, 2)) AS a(id_ret, orden)
               JOIN retenciones_sri asig ON asig.id = a.id_ret
               JOIN LATERAL (
                    SELECT x.* FROM retenciones_sri x
                     WHERE x.status = 1
                       AND x.codigo_ret = asig.codigo_ret AND x.impuesto_ret = asig.impuesto_ret
                       AND (x.desde IS NULL OR x.desde <= :f1) AND (x.hasta IS NULL OR x.hasta >= :f2)
                     ORDER BY (x.id = asig.id) DESC, x.desde DESC NULLS LAST
                     LIMIT 1
               ) r ON true
              WHERE p.id = :id AND p.id_empresa = :ie AND p.eliminado = false
              ORDER BY a.orden"
        );
        $st->execute([':id' => $idProveedor, ':ie' => $idEmpresa, ':f1' => $fecha, ':f2' => $fecha]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Serie elegida en la ficha del proveedor (pestaña Retenciones) para sus
     * retenciones, o null si no eligió ninguna o la base aún no tiene la columna
     * (SQL 2026-12-02c_proveedores_serie_retencion).
     */
    public function getSerieRetencionProveedor(int $idProveedor, int $idEmpresa): ?int
    {
        if (!$this->columnaExiste('proveedores', 'id_punto_emision_retencion')) {
            return null;
        }
        $st = $this->db->prepare(
            "SELECT id_punto_emision_retencion FROM proveedores
              WHERE id = :id AND id_empresa = :ie AND eliminado = false"
        );
        $st->execute([':id' => $idProveedor, ':ie' => $idEmpresa]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    public function getRetencionSriPorId(int $id): ?array
    {
        $st = $this->db->prepare("SELECT id, codigo_ret, cod_anexo_ret, concepto_ret, porcentaje_ret, impuesto_ret, (CASE WHEN UPPER(impuesto_ret) = 'RENTA' THEN COALESCE(NULLIF(cod_anexo_ret, ''), codigo_ret) ELSE codigo_ret END) AS codigo_sri FROM retenciones_sri WHERE id = ?");
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Datos de apoyo para las validaciones legales (RetencionCompraRules) ──

    /**
     * Todas las filas del catálogo del SRI que comparten un mismo código de
     * retención. Un código puede repetirse con porcentajes distintos según la
     * vigencia (el SRI cambia la tarifa manteniendo el código), así que la
     * validación necesita el conjunto completo y no una sola fila.
     *
     * Se cruza como CruceRetencionSri: primero por el código propio del impuesto
     * (renta = código ATS, IVA = codigo_ret); si no hay ninguna fila, por el otro.
     */
    public function getRetencionesSriPorCodigo(string $codigo): array
    {
        foreach ([
            \App\Helpers\CruceRetencionSri::condicion('r', 'v.cod'),
            \App\Helpers\CruceRetencionSri::condicionAmplia('r', 'v.cod'),
        ] as $cond) {
            $st = $this->db->prepare(
                "SELECT r.id, r.codigo_ret, r.concepto_ret, r.porcentaje_ret, r.impuesto_ret, r.desde, r.hasta, r.status
                   FROM retenciones_sri r
                  CROSS JOIN (SELECT CAST(:c AS varchar) AS cod) v
                  WHERE {$cond}
                  ORDER BY r.status DESC, r.desde"
            );
            $st->execute([':c' => trim($codigo)]);
            $filas = $st->fetchAll(PDO::FETCH_ASSOC);
            if ($filas) {
                return $filas;
            }
        }
        return [];
    }

    /**
     * Proveedor con los datos que necesitan las validaciones (su identificación,
     * para compararla con el RUC de la empresa). Filtra por empresa: un id de
     * otra empresa devuelve null y la retención se rechaza.
     */
    public function getProveedorValidacion(int $idProveedor, int $idEmpresa): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, razon_social, identificacion, id_empresa
               FROM proveedores
              WHERE id = :id AND id_empresa = :ie AND eliminado = false"
        );
        $st->execute([':id' => $idProveedor, ':ie' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** RUC y número de agente de retención de la empresa emisora. */
    public function getEmpresaValidacion(int $idEmpresa): ?array
    {
        $st = $this->db->prepare("SELECT id, ruc, agente_retencion FROM empresas WHERE id = :ie");
        $st->execute([':ie' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Dueño y estado del documento vinculado (compra o liquidación), para
     * comprobar que la retención se emite sobre un documento de ESE proveedor y
     * de la empresa activa. Devuelve null si el documento no existe en la empresa.
     */
    public function getDocumentoVinculadoValidacion(int $idCompra, int $idLiquidacion, int $idEmpresa): ?array
    {
        if ($idCompra > 0) {
            $st = $this->db->prepare(
                "SELECT c.id, c.id_proveedor, c.estado, c.eliminado, c.tipo_comprobante,
                        c.fecha_emision,
                        COALESCE(c.establecimiento_prov,'') || '-' || COALESCE(c.punto_emision_prov,'') || '-' || COALESCE(c.secuencial_prov,'') AS numero,
                        p.razon_social AS proveedor_razon_social,
                        'compra' AS tipo_documento
                   FROM compras_cabecera c
                   LEFT JOIN proveedores p ON p.id = c.id_proveedor
                  WHERE c.id = :id AND c.id_empresa = :ie"
            );
            $st->execute([':id' => $idCompra, ':ie' => $idEmpresa]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($idLiquidacion > 0) {
            $st = $this->db->prepare(
                "SELECT l.id, l.id_proveedor, l.estado, l.eliminado, '03' AS tipo_comprobante,
                        l.fecha_emision,
                        p.razon_social AS proveedor_razon_social,
                        COALESCE(l.establecimiento,'') || '-' || COALESCE(l.punto_emision,'') || '-' || COALESCE(l.secuencial,'') AS numero,
                        'liquidacion' AS tipo_documento
                   FROM liquidaciones_cabecera l
                   LEFT JOIN proveedores p ON p.id = l.id_proveedor
                  WHERE l.id = :id AND l.id_empresa = :ie"
            );
            $st->execute([':id' => $idLiquidacion, ':ie' => $idEmpresa]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return null;
    }

    // ── XML en base de datos ──────────────────────────────────────────────────

    /** Enlaza el asiento contable generado a la retención. */
    public function updateAsientoContable(int $id, int $idAsiento): void
    {
        $st = $this->db->prepare(
            "UPDATE retencion_compra_cabecera SET id_asiento_contable = :ia, updated_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $st->execute([':ia' => $idAsiento, ':id' => $id]);
    }

    public function updateDetalleXml(int $id, string $xml): void
    {
        try {
            $this->db->exec("ALTER TABLE retencion_compra_cabecera ADD COLUMN IF NOT EXISTS detalle_xml TEXT;");
        } catch (\Throwable) {}

        $st = $this->db->prepare(
            "UPDATE retencion_compra_cabecera SET detalle_xml = ?, updated_at = NOW() WHERE id = ?"
        );
        $st->execute([$xml, $id]);
    }
}
