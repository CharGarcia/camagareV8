<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\CruceRetencionSri;
use App\repositories\BaseRepository;
use PDO;

class RetencionVentaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('retencion_venta_cabecera');
    }

    // ── Listado paginado ─────────────────────────────────────────

    public function getListado(
        int $idEmpresa,
        string $buscar,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        ?int $idUsuarioFiltro
    ): array {
        $colsPermitidas = [
            'fecha_emision', 'secuencial', 'cliente_nombre', 'cliente_ruc',
            'periodo_fiscal', 'total_renta', 'total_iva', 'total_isd', 'origen', 'created_at',
        ];
        if (!in_array($ordenCol, $colsPermitidas, true)) $ordenCol = 'fecha_emision';
        $ordenDir = $ordenDir === 'ASC' ? 'ASC' : 'DESC';

        $mapCols = [
            'cliente_nombre' => 'c.nombre',
            'cliente_ruc'    => 'c.identificacion',
            'secuencial'     => 'r.secuencial',
            'fecha_emision'  => 'r.fecha_emision',
        ];
        $colFinal = $mapCols[$ordenCol] ?? "r.{$ordenCol}";

        $where  = 'r.id_empresa = :ie AND r.eliminado = false AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie)';
        $params = [':ie' => $idEmpresa];

        $parsed     = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        $textoLibre = $parsed['texto_libre'];
        $filtros    = $parsed['filtros'];

        // Texto libre: las columnas del listado — número, fecha, cliente, identificación,
        // período fiscal y los totales (renta, IVA, ISD y su suma).
        //
        // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar (mismo
        // criterio que Facturas de Venta, Compras y las notas de crédito/débito):
        //   - Origen (tipo) → modal de filtros (decisión anterior).
        //   - Clave de acceso → filtro `clave:` (17-09-2026). Son 49 dígitos —fecha, RUC,
        //     serie, secuencial y un código numérico aleatorio de 8—, así que al escribir
        //     un número de documento caía dentro de la clave de OTRAS retenciones por
        //     puro azar y el listado devolvía filas sin ninguna coincidencia visible.
        //   - Usuario que registró → filtro `usuario:` (no es columna de este listado).
        //   - Códigos de retención de las líneas → pestaña "Detalles" del modal de
        //     filtros (buscarEnDetalles()), que SÍ dice qué línea coincidió.
        //
        // El Nº de documento sustento SÍ entra (04-10-2026, a pedido del usuario): vive en
        // las líneas, así que va como EXISTS correlacionado (idx_ret_vta_det_retencion) y
        // solo para palabras con dígitos. Se compara con y sin guiones: se guarda como
        // 001-001-000000123 y del RIDE/XML suele copiarse como 001001000000123.
        if ($textoLibre !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    \App\Helpers\SecuencialFormato::sqlNumeroCompleto('r.establecimiento', 'r.punto_emision', 'r.secuencial'), // Nº Retención (canónico)
                    'r.secuencial',
                    'r.fecha_emision::text',                                          // Fecha
                    'c.nombre',                                                       // Cliente
                    'c.identificacion',                                               // Identificación
                    'r.periodo_fiscal',                                               // Período
                    'r.total_renta::text',                                            // Total Renta
                    'r.total_iva::text',                                              // Total IVA
                    'r.total_isd::text',                                              // Total ISD
                    '(r.total_renta + r.total_iva + r.total_isd)::text',              // Total Ret.
                    [                                                                 // Doc. Sustento (líneas)
                        'col' => "CONCAT_WS(' ', rvd1.num_doc_sustento, REPLACE(rvd1.num_doc_sustento, '-', ''))",
                        'sql' => 'EXISTS (SELECT 1 FROM retencion_venta_detalle rvd1 WHERE rvd1.id_retencion = r.id AND {cond})',
                        'si'  => \App\Helpers\FiltrosBusqueda::SI_DIGITOS,
                    ],
                ],
                $textoLibre,
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }

        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $filtros, [
            'texto' => [
                'cliente'        => 'c.nombre',
                'ruc'            => 'c.identificacion',
                'ci'             => 'c.identificacion',
                'identificacion' => 'c.identificacion',
                // Nº completo (001-001-000000123): también encuentra solo el secuencial,
                // como antes, porque es una coincidencia parcial (ILIKE).
                'numero'         => "CONCAT(r.establecimiento,'-',r.punto_emision,'-',r.secuencial)",
                'nro'            => "CONCAT(r.establecimiento,'-',r.punto_emision,'-',r.secuencial)",
                'periodo'        => 'r.periodo_fiscal',
                'clave_acceso'   => 'r.clave_acceso',
                'clave'          => 'r.clave_acceso',
                'usuario'        => 'u.nombre',
            ],
            'exacto' => [
                // Valores reales: manual / electronico
                'origen' => 'r.origen',
                // Serie = establecimiento-puntoEmision (ej. "001-001"), tal como se
                // muestra en el selector "Serie" del buscador (mismo patrón que
                // FacturaVentaRepository::getListado()).
                'serie'  => "CONCAT(r.establecimiento,'-',r.punto_emision)",
                'id_usuario' => 'r.created_by',
                // asiento:si / asiento:no
                'asiento'    => "CASE WHEN r.id_asiento_contable IS NULL THEN 'no' ELSE 'si' END",
                // ambiente:1 (pruebas) / ambiente:2 (producción)
                'ambiente'   => 'r.tipo_ambiente',
            ],
            'fecha' => [
                'fecha'         => 'r.fecha_emision',
                'fecha_emision' => 'r.fecha_emision',
            ],
            'numerico' => [
                'renta' => 'r.total_renta',
                'iva'   => 'r.total_iva',
                'isd'   => 'r.total_isd',
                'total' => '(r.total_renta + r.total_iva + r.total_isd)',
                'monto' => '(r.total_renta + r.total_iva + r.total_isd)',
                // Comparación numérica: "298" encuentra "000000298" sin que el
                // usuario tenga que escribir los ceros a la izquierda, y sigue
                // siendo coincidencia EXACTA (el bucket numérico convierte ILIKE
                // en '=', nunca hace substring).
                'secuencial' => 'r.secuencial::numeric',
            ],
            'existe' => [
                // doc_sustento:001-001-000000123 → alguna línea retiene ese documento
                'doc_sustento' => [
                    'sql'  => 'EXISTS (SELECT 1 FROM retencion_venta_detalle rvd2 WHERE rvd2.id_retencion = r.id AND {cond})',
                    'col'  => 'rvd2.num_doc_sustento',
                    'tipo' => 'texto',
                ],
                // codigo_retencion:312 → alguna línea usa ese código de retención
                'codigo_retencion' => [
                    'sql'  => 'EXISTS (SELECT 1 FROM retencion_venta_detalle rvd3 WHERE rvd3.id_retencion = r.id AND {cond})',
                    'col'  => 'rvd3.codigo_retencion',
                    'tipo' => 'exacto',
                ],
                // fecha_sustento:2026-01..2026-03 → fecha del documento sustento de alguna línea
                'fecha_sustento' => [
                    'sql'  => 'EXISTS (SELECT 1 FROM retencion_venta_detalle rvd4 WHERE rvd4.id_retencion = r.id AND {cond})',
                    'col'  => 'rvd4.fecha_emision_doc_sustento',
                    'tipo' => 'fecha',
                ],
            ],
        ]);

        if ($idUsuarioFiltro !== null) {
            $where .= ' AND r.created_by = :iu';
            $params[':iu'] = $idUsuarioFiltro;
        }

        $baseJoin = "FROM retencion_venta_cabecera r
                     LEFT JOIN clientes c  ON c.id = r.id_cliente
                     LEFT JOIN usuarios u  ON u.id = r.created_by
                     WHERE {$where}";

        $stTotal = $this->db->prepare("SELECT COUNT(*) {$baseJoin}");
        $stTotal->execute($params);
        $total = (int) $stTotal->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $limit  = $perPage > 0 ? "LIMIT {$perPage} OFFSET {$offset}" : '';

        $sql = "SELECT
                    r.id, r.fecha_emision, r.establecimiento, r.punto_emision, r.secuencial,
                    r.clave_acceso, r.periodo_fiscal,
                    r.total_renta, r.total_iva, r.total_isd,
                    (r.total_renta + r.total_iva + r.total_isd) AS total_retenido,
                    r.origen, r.created_at, r.updated_at,
                    c.nombre AS cliente_nombre,
                    c.identificacion AS cliente_ruc,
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
     * $puntos (armado en el controller: todos los puntos de emisión activos
     * de la empresa, sin cruzar contra documentos reales), esto trae solo
     * las series que efectivamente tienen retenciones registradas, de
     * cualquier establecimiento (mismo patrón que
     * FacturaVentaRepository::getSeriesDistintas()).
     */
    public function getSeriesDistintas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT establecimiento, punto_emision
                FROM retencion_venta_cabecera
                WHERE id_empresa = :id_empresa AND eliminado = false AND establecimiento IS NOT NULL AND establecimiento != ''
                ORDER BY establecimiento, punto_emision";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Usuarios que han registrado alguna retención en la empresa (select "Usuario" del modal de filtros). */
    public function getUsuariosConRetenciones(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM retencion_venta_cabecera r
                JOIN usuarios u ON u.id = r.created_by
                WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                ORDER BY u.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de las retenciones (pestaña "Detalles" del modal de
     * filtros): devuelve cada línea retenida (documento sustento, impuesto, código,
     * base, porcentaje, valor) que coincide con el texto, junto con la retención a la
     * que pertenece. Mismo alcance que el listado (empresa, no eliminadas, ambiente,
     * registros propios por created_by).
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
            $whereBase .= " AND r.created_by = :iu";
            $params[':iu'] = $idUsuario;
        }

        $condDet = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['d.num_doc_sustento', 'd.codigo_impuesto', 'd.codigo_retencion', 'd.base_imponible::text',
             'd.porcentaje_retencion::text', 'd.valor_retenido::text', 'd.fecha_emision_doc_sustento::text'],
            $q, $params, 'dt'
        );
        if ($condDet === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT r.id, CONCAT(r.establecimiento,'-',r.punto_emision,'-',r.secuencial) AS numero,
                           r.fecha_emision, r.origen, c.nombre AS cliente
                    FROM retencion_venta_cabecera r
                    LEFT JOIN clientes c ON c.id = r.id_cliente
                    WHERE $whereBase
                )
                SELECT d.num_doc_sustento, d.codigo_impuesto, d.codigo_retencion,
                       d.base_imponible, d.porcentaje_retencion, d.valor_retenido,
                       b.id AS id_retencion, b.numero, b.fecha_emision, b.origen, b.cliente
                FROM retencion_venta_detalle d
                JOIN base b ON b.id = d.id_retencion
                WHERE $condDet
                ORDER BY b.fecha_emision DESC, b.id DESC, d.id
                LIMIT $limit";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retenciones de venta del rango de fechas para exportación masiva (Descargas Masivas).
     * Sin paginar; el llamador (DescargaMasivaService) valida el límite de cantidad.
     * No filtra por estado: la tabla no tiene esa columna (ver origen 'manual'/'electronico').
     */
    public function getParaDescargaMasiva(int $idEmpresa, ?string $fechaDesde, ?string $fechaHasta, ?int $numeroDesde, ?int $numeroHasta, ?int $idUsuarioFiltro, ?int $idTercero = null): array
    {
        $params = [':id_empresa' => $idEmpresa];
        $where = "WHERE r.id_empresa = :id_empresa AND r.eliminado = false
                   AND r.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                   " . $this->condicionRangoDescargaMasiva('r.', $fechaDesde, $fechaHasta, $numeroDesde, $numeroHasta, $params);
        $where .= $this->condicionTerceroDescargaMasiva('r.id_cliente', $idTercero, $params);
        if ($idUsuarioFiltro !== null) {
            $where .= ' AND r.created_by = :id_usuario_filtro';
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial, r.fecha_emision
                FROM retencion_venta_cabecera r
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
                    (r.total_renta + r.total_iva + r.total_isd) AS total_retenido,
                    c.nombre      AS cliente_nombre,
                    c.identificacion    AS cliente_identificacion,
                    c.tipo_id AS cliente_tipo_id,
                    c.direccion         AS cliente_direccion,
                    c.email             AS cliente_email,
                    c.telefono          AS cliente_telefono,
                    uc.nombre           AS creado_por_nombre,
                    uu.nombre           AS actualizado_por_nombre
                FROM retencion_venta_cabecera r
                LEFT JOIN clientes  c   ON c.id  = r.id_cliente
                LEFT JOIN usuarios  uc  ON uc.id = r.created_by
                LEFT JOIN usuarios  uu  ON uu.id = r.updated_by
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

    // ── Detalle (líneas) ─────────────────────────────────────────

    public function getDetalle(int $idRetencion): array
    {
        $sql = "SELECT d.*,
                    rs.concepto_ret AS sri_concepto,
                    rs.porcentaje_ret AS sri_porcentaje,
                    rs.impuesto_ret AS sri_tipo
                FROM retencion_venta_detalle d
                " . CruceRetencionSri::joinLateral('d.codigo_retencion', null, 'rs') . "
                WHERE d.id_retencion = :ir
                ORDER BY d.id";

        $st = $this->db->prepare($sql);
        $st->execute([':ir' => $idRetencion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Insertar cabecera ────────────────────────────────────────

    public function insertCabecera(array $d): int
    {
        $sql = "INSERT INTO retencion_venta_cabecera (
                    id_empresa, id_cliente, id_venta,
                    fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso,
                    periodo_fiscal,
                    total_isd, total_iva, total_renta,
                    origen, detalle_xml,
                    created_by, updated_by, tipo_ambiente, id_establecimiento
                ) VALUES (
                    :ie, :ic, :iv,
                    :fe, :estab, :pto, :sec, :ca,
                    :pf,
                    :tisd, :tiva, :trenta,
                    :orig, :dxml,
                    :cb, :ub, :ta, :idest
                ) RETURNING id";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':ie'    => $d['id_empresa'],
            ':ic'    => $d['id_cliente'],
            ':iv'    => !empty($d['id_venta'])   ? $d['id_venta']   : null,
            ':fe'    => $d['fecha_emision'],
            ':estab' => $d['establecimiento'] ?? '001',
            ':pto'   => $d['punto_emision']   ?? '001',
            ':sec'   => $d['secuencial'],
            ':ca'    => !empty($d['clave_acceso']) ? $d['clave_acceso'] : null,
            ':pf'    => $d['periodo_fiscal'],
            ':tisd'  => $d['total_isd']   ?? 0,
            ':tiva'  => $d['total_iva']   ?? 0,
            ':trenta'=> $d['total_renta'] ?? 0,
            ':orig'  => $d['origen']      ?? 'manual',
            ':dxml'  => $d['detalle_xml'] ?? null,
            ':cb'    => $d['id_usuario'],
            ':ub'    => $d['id_usuario'],
            ':ta'    => $d['tipo_ambiente'] ?? '1',
            ':idest' => !empty($d['id_establecimiento']) ? (int) $d['id_establecimiento'] : null,
        ]);

        return (int) $st->fetchColumn();
    }

    // ── Actualizar cabecera ──────────────────────────────────────

    public function updateCabecera(int $id, int $idEmpresa, array $d): bool
    {
        $sql = "UPDATE retencion_venta_cabecera SET
                    id_cliente      = :ic,
                    id_venta        = :iv,
                    fecha_emision   = :fe,
                    establecimiento = :estab,
                    punto_emision   = :pto,
                    secuencial      = :sec,
                    clave_acceso    = :ca,
                    periodo_fiscal  = :pf,
                    total_isd       = :tisd,
                    total_iva       = :tiva,
                    total_renta     = :trenta,
                    updated_by      = :ub,
                    updated_at      = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :ie AND eliminado = false";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':ic'    => $d['id_cliente'],
            ':iv'    => !empty($d['id_venta']) ? $d['id_venta'] : null,
            ':fe'    => $d['fecha_emision'],
            ':estab' => $d['establecimiento'] ?? '001',
            ':pto'   => $d['punto_emision']   ?? '001',
            ':sec'   => $d['secuencial'],
            ':ca'    => !empty($d['clave_acceso']) ? $d['clave_acceso'] : null,
            ':pf'    => $d['periodo_fiscal'],
            ':tisd'  => $d['total_isd']   ?? 0,
            ':tiva'  => $d['total_iva']   ?? 0,
            ':trenta'=> $d['total_renta'] ?? 0,
            ':ub'    => $d['id_usuario'],
            ':id'    => $id,
            ':ie'    => $idEmpresa,
        ]);

        return $st->rowCount() > 0;
    }

    // ── Insertar línea de detalle ────────────────────────────────

    public function insertDetalle(array $d): void
    {
        $sql = "INSERT INTO retencion_venta_detalle (
                    id_retencion,
                    cod_doc_sustento, num_doc_sustento, fecha_emision_doc_sustento,
                    codigo_impuesto, codigo_retencion,
                    base_imponible, porcentaje_retencion, valor_retenido
                ) VALUES (
                    :ir,
                    :cds, :nds, :feds,
                    :ci, :cr,
                    :bi, :pr, :vr
                )";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':ir'   => $d['id_retencion'],
            // Vacío => NULL (una cadena vacía no es una fecha válida para PostgreSQL)
            ':cds'  => ($d['cod_doc_sustento'] ?? '') !== '' ? $d['cod_doc_sustento'] : null,
            ':nds'  => ($d['num_doc_sustento'] ?? '') !== '' ? $d['num_doc_sustento'] : null,
            ':feds' => ($d['fecha_emision_doc_sustento'] ?? '') !== '' ? $d['fecha_emision_doc_sustento'] : null,
            ':ci'   => $d['codigo_impuesto'],
            ':cr'   => $d['codigo_retencion'],
            ':bi'   => $d['base_imponible'],
            ':pr'   => $d['porcentaje_retencion'],
            ':vr'   => $d['valor_retenido'] ?? 0,
        ]);
    }

    // ── Eliminar detalle ─────────────────────────────────────────

    public function deleteDetalle(int $idRetencion): void
    {
        $this->db->prepare("DELETE FROM retencion_venta_detalle WHERE id_retencion = :ir")
                 ->execute([':ir' => $idRetencion]);
    }

    // ── Eliminación lógica ───────────────────────────────────────

    public function eliminarLogico(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE retencion_venta_cabecera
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
            ':ie' => $idEmpresa,
        ]);
        return $st->rowCount() > 0;
    }

    // ── Enlazar el asiento contable generado ─────────────────────

    public function updateAsientoContable(int $id, int $idAsiento): void
    {
        $st = $this->db->prepare(
            "UPDATE retencion_venta_cabecera SET id_asiento_contable = :ia, updated_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $st->execute([':ia' => $idAsiento, ':id' => $id]);
    }

    // ── Verificar si ya existe por clave de acceso ───────────────

    public function existeClaveAcceso(string $clave, int $idEmpresa, ?int $excluirId = null, ?string $tipoAmbiente = null): bool
    {
        $sql    = "SELECT COUNT(*) FROM retencion_venta_cabecera WHERE clave_acceso = :ca AND id_empresa = :ie AND eliminado = false";
        $params = [':ca' => $clave, ':ie' => $idEmpresa];
        // Un documento del otro ambiente (pruebas/producción) no debe bloquear el registro.
        if ($tipoAmbiente !== null && $tipoAmbiente !== '') {
            $sql           .= ' AND tipo_ambiente = :ta';
            $params[':ta']  = $tipoAmbiente;
        }
        if ($excluirId !== null) {
            $sql           .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    /** Ambiente activo de la empresa ('1' pruebas / '2' producción). */
    public function getTipoAmbienteEmpresa(int $idEmpresa): string
    {
        $st = $this->db->prepare("SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :ie");
        $st->execute([':ie' => $idEmpresa]);
        $v = $st->fetchColumn();
        return ($v !== false && $v !== null && (string)$v !== '') ? (string)$v : '1';
    }

    // ── Verificar duplicado por número (estab-pto-sec del cliente) ─

    public function existeNumero(
        int $idEmpresa,
        string $establecimiento,
        string $puntoEmision,
        string $secuencial,
        int $idCliente,
        ?int $excluirId = null,
        ?string $tipoAmbiente = null
    ): bool {
        $sql    = "SELECT COUNT(*) FROM retencion_venta_cabecera
                   WHERE id_empresa = :ie AND establecimiento = :estab AND punto_emision = :pto
                     AND secuencial = :sec AND id_cliente = :ic AND eliminado = false";
        $params = [
            ':ie'    => $idEmpresa,
            ':estab' => $establecimiento,
            ':pto'   => $puntoEmision,
            ':sec'   => $secuencial,
            ':ic'    => $idCliente,
        ];
        // Un documento del otro ambiente (pruebas/producción) no debe bloquear el registro.
        if ($tipoAmbiente !== null && $tipoAmbiente !== '') {
            $sql           .= ' AND tipo_ambiente = :ta';
            $params[':ta']  = $tipoAmbiente;
        }
        if ($excluirId !== null) {
            $sql           .= ' AND id <> :eid';
            $params[':eid'] = $excluirId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn() > 0;
    }

    // ── Catálogo retenciones SRI ─────────────────────────────────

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
            // porcentaje, impuesto y código del anexo).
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

    // ── Buscar ventas disponibles ────────────────────────────────

    public function buscarVentasDisponibles(int $idEmpresa, string $buscar): array
    {
        $sql = "SELECT
                    v.id,
                    v.tipo_comprobante,
                    COALESCE(v.establecimiento,'') || '-' || COALESCE(v.punto_emision,'') || '-' || COALESCE(v.secuencial,'') AS num_comprobante,
                    v.fecha_emision,
                    c.nombre AS cliente_nombre,
                    c.identificacion AS cliente_ruc,
                    v.importe_total,
                    v.numero_autorizacion,
                    '01' AS tipo_doc_sri
                FROM ventas_cabecera v
                LEFT JOIN clientes c ON c.id = v.id_cliente
                WHERE v.id_empresa = :ie
                  AND v.eliminado = false
                  AND v.estado NOT IN ('anulado', 'anulada')
                  AND (
                      c.nombre ILIKE :b
                      OR c.identificacion ILIKE :b
                      OR v.secuencial ILIKE :b
                      OR v.numero_autorizacion ILIKE :b
                  )
                ORDER BY v.fecha_emision DESC
                LIMIT 20";

        $st = $this->db->prepare($sql);
        $st->execute([':ie' => $idEmpresa, ':b' => '%' . $buscar . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Retenciones de una venta ─────────────────────────────────

    public function getPorVenta(int $idVenta, int $idEmpresa): array
    {
        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial,
                       r.fecha_emision, r.total_renta, r.total_iva, r.total_isd,
                       (r.total_renta + r.total_iva + r.total_isd) AS total_retenido,
                       r.origen,
                       c.nombre AS cliente_nombre
                FROM retencion_venta_cabecera r
                LEFT JOIN clientes c ON c.id = r.id_cliente
                WHERE r.id_venta = :id AND r.id_empresa = :ie AND r.eliminado = false
                ORDER BY r.fecha_emision DESC";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idVenta, ':ie' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retenciones asociadas a una factura, cada una con su detalle línea por línea.
     *
     * El vínculo es doble, igual que en el cálculo del saldo de la factura:
     *   - `r.id_venta`: retención registrada directamente desde la factura.
     *   - `rd.num_doc_sustento`: retención electrónica recibida del SRI, que referencia
     *     el número de la factura en sus líneas.
     *
     * Una misma retención puede sustentar varios documentos, por eso cada línea conserva
     * su `num_doc_sustento` y se marca con `es_de_esta_factura` para distinguir las que
     * corresponden a esta factura de las que pertenecen a otro documento.
     */
    public function getPorVentaConDetalle(int $idVenta, int $idEmpresa, string $numeroFactura): array
    {
        $sql = "SELECT r.id, r.establecimiento, r.punto_emision, r.secuencial,
                       r.fecha_emision, r.periodo_fiscal, r.clave_acceso,
                       r.total_renta, r.total_iva, r.total_isd,
                       (r.total_renta + r.total_iva + r.total_isd) AS total_retenido,
                       r.origen,
                       c.nombre AS cliente_nombre, c.identificacion AS cliente_identificacion
                FROM retencion_venta_cabecera r
                LEFT JOIN clientes c ON c.id = r.id_cliente
                WHERE r.id_empresa = :ie AND r.eliminado = false
                  AND (r.id_venta = :iv
                       OR EXISTS (SELECT 1 FROM retencion_venta_detalle rd
                                   WHERE rd.id_retencion = r.id
                                     AND rd.num_doc_sustento = :num))
                ORDER BY r.fecha_emision DESC, r.id DESC";
        $st = $this->db->prepare($sql);
        $st->execute([':ie' => $idEmpresa, ':iv' => $idVenta, ':num' => $numeroFactura]);
        $retenciones = $st->fetchAll(PDO::FETCH_ASSOC);

        if (!$retenciones) {
            return [];
        }

        $sqlDet = "SELECT d.id_retencion, d.cod_doc_sustento, d.num_doc_sustento,
                          d.fecha_emision_doc_sustento, d.codigo_impuesto, d.codigo_retencion,
                          d.base_imponible, d.porcentaje_retencion, d.valor_retenido,
                          rs.concepto_ret AS sri_concepto,
                          ca.comprobante  AS doc_sustento_nombre
                   FROM retencion_venta_detalle d
                   " . CruceRetencionSri::joinLateral('d.codigo_retencion', null, 'rs') . "
                   LEFT JOIN comprobantes_autorizados ca ON ca.codigo_comprobante = d.cod_doc_sustento
                   WHERE d.id_retencion = :ir
                   ORDER BY d.codigo_impuesto, d.id";
        $stDet = $this->db->prepare($sqlDet);

        foreach ($retenciones as &$r) {
            $stDet->execute([':ir' => (int) $r['id']]);
            $detalles = $stDet->fetchAll(PDO::FETCH_ASSOC);
            foreach ($detalles as &$d) {
                $d['es_de_esta_factura'] = ((string) ($d['num_doc_sustento'] ?? '') === $numeroFactura);
            }
            unset($d);
            $r['detalles'] = $detalles;
        }
        unset($r);

        return $retenciones;
    }

    public function getComprobantesAutorizados(): array
    {
        return $this->db->query("SELECT codigo_comprobante, comprobante 
                                FROM comprobantes_autorizados 
                                WHERE status = 1
                                ORDER BY codigo_comprobante")->fetchAll(PDO::FETCH_ASSOC);
    }
}
