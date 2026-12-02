<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class ProveedorRepository extends BaseRepository
{
    use \App\Traits\LineasDocumentoTrait;
    use \App\Traits\ExpansionTerceroTrait;

    /**
     * Columnas ordenables del listado: clave que manda la vista (`data-sort`) =>
     * expresión SQL con la que se ordena. Es la whitelist del ORDER BY y el mapa que
     * necesita `OrdenListado::clausula()` para encadenar varias columnas.
     */
    public const MAPA_ORDEN = [
        'razon_social'        => 'p.razon_social',
        'identificacion'      => 'p.identificacion',
        'email'               => 'p.email',
        'telefono'            => 'p.telefono',
        'nombre_comercial'    => 'p.nombre_comercial',
        'direccion'           => 'p.direccion',
        'plazo'               => 'p.plazo',
        'relacionado'         => 'p.relacionado',
        'status'              => 'p.status',
        // Columnas que vienen de un JOIN: se prefija la tabla correcta.
        'nombre_tipo_id'      => 'icv.nombre',
        'nombre_banco'        => 'b.nombre_banco',
        'nombre_provincia'    => 'prov.nombre',
        'nombre_ciudad'       => 'ciu.nombre',
        'nombre_tipo_empresa' => 'te.nombre',
    ];

    public function __construct()
    {
        parent::__construct('proveedores');
    }

    /**
     * Devuelve el listado paginado y con búsqueda para Proveedores.
     */
    public function getListado(
        int $idEmpresa,
        string $buscar,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        ?int $idUsuarioFiltro = null,
        array $ordenMulti = []
    ): array {
        // Una o varias columnas (Shift+clic en el listado), siempre validadas contra
        // MAPA_ORDEN, con p.id como desempate para que las filas empatadas no bailen
        // entre páginas.
        $ordenMulti = \App\Helpers\OrdenListado::normalizar(
            $ordenMulti !== [] ? $ordenMulti : [['col' => $ordenCol, 'dir' => $ordenDir]]
        );
        $orderBy = \App\Helpers\OrdenListado::clausula(
            $ordenMulti,
            self::MAPA_ORDEN,
            'p.razon_social',
            'p.id DESC'
        );

        $whereSql = $this->getBaseWhere($idEmpresa, 'p', $idUsuarioFiltro);
        $params   = [':id_empresa' => $idEmpresa];
        if ($idUsuarioFiltro !== null) {
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }

        // JOINs de catálogos que participan del WHERE: se usan igual en el COUNT y en
        // el SELECT de filas para que ambos filtren exactamente lo mismo.
        $joinsFiltro = "LEFT JOIN identificador_comprador_vendedor icv ON icv.codigo = p.tipo_id_proveedor
                    LEFT JOIN bancos_ecuador b ON b.id = p.id_banco
                    LEFT JOIN provincia prov ON prov.codigo = p.provincia
                    LEFT JOIN ciudad ciu ON ciu.codigo = p.ciudad AND ciu.cod_prov = p.provincia
                    LEFT JOIN tipo_empresa te ON te.id = p.tipo_empresa";

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre sobre las columnas visibles del listado, incluidas las que
            // vienen de catálogos por JOIN: por palabras, en cualquier orden y sin
            // distinguir mayúsculas ni tildes. También lo usan los buscadores de
            // proveedor de otros módulos (egresos, declaraciones, reportes…).
            // Decisión del usuario: las columnas de tipo/clasificación (Tipo Id., Tipo
            // Empresa, Rela. SRI) y Estado NO entran en el texto libre; se filtran desde
            // el modal de filtros (antes "activo"/"si"/"no" escritos solos filtraban por
            // esas columnas).
            $cond = \App\Helpers\FiltrosBusqueda::condicionTexto([
                'p.identificacion',        // Identificación
                'p.razon_social',          // Razón Social
                'p.nombre_comercial',      // Nombre Comercial
                'p.email',                 // Correo
                'p.telefono',              // Teléfono
                'p.direccion',             // Dirección
                'p.plazo::text',           // Plazo (Días)
                'b.nombre_banco',          // Banco
                'prov.nombre',             // Provincia
                'ciu.nombre',              // Ciudad
                'p.numero_cta',            // Nº de cuenta bancaria (ficha, identifica al proveedor)
            ], $parsed['texto_libre'], $params, 'prov_b');

            if ($cond !== '') {
                $whereSql .= ' AND ' . $cond;
            }
        }

        // Filtros booleanos con sintaxis clave:valor (estado:activo, relacionado:no).
        // Se resuelven aquí porque el helper compara contra un placeholder de texto y
        // la columna real es booleana (además, p.estado no existe: es p.status).
        // NULL se lee igual que en la tabla del listado: estado NULL = Activo,
        // relacionado NULL = No.
        foreach (['estado' => 'COALESCE(p.status, true)', 'relacionado' => 'COALESCE(p.relacionado, false)'] as $claveBool => $colBool) {
            if (!isset($parsed['filtros'][$claveBool])) {
                continue;
            }
            $valBool = $parsed['filtros'][$claveBool]['valor'];
            $valBool = is_array($valBool) ? (string)($valBool[0] ?? '') : (string)$valBool;
            $valBool = strtr(mb_strtolower(trim($valBool), 'UTF-8'), ['í' => 'i']);

            $literal = in_array($valBool, ['activo', 'si', '1', 'true', 't'], true) ? 'true'
                     : (in_array($valBool, ['inactivo', 'no', '0', 'false', 'f'], true) ? 'false' : null);
            if ($literal === null) {
                continue;
            }
            // Con el COALESCE de arriba las filas con NULL (proveedores migrados sin el
            // dato) entran en el lado que muestra la tabla; antes `= false` las dejaba
            // fuera de "relacionado:no" y "sí + no" no sumaba el total.
            $esTrue = ($literal === 'true') !== (bool) $parsed['filtros'][$claveBool]['neg'];
            $whereSql .= " AND {$colBool} = " . ($esTrue ? 'true' : 'false');
            unset($parsed['filtros'][$claveBool]);
        }

        \App\Helpers\FiltrosBusqueda::aplicarFiltros($whereSql, $params, $parsed['filtros'], [
            'texto' => [
                'nombre'         => 'p.razon_social',
                'razon'          => 'p.razon_social',
                'proveedor'      => 'p.razon_social',
                'comercial'      => 'p.nombre_comercial',
                'ruc'            => 'p.identificacion',
                'identificacion' => 'p.identificacion',
                'email'          => 'p.email',
                'correo'         => 'p.email',
                'telefono'       => 'p.telefono',
                'direccion'      => 'p.direccion',
                'ciudad'         => 'ciu.nombre',
                'provincia'      => 'prov.nombre',
                'tipo_empresa'   => 'te.nombre',
                'banco'          => 'b.nombre_banco',
                'tipo_id'        => 'icv.nombre',
            ],
            'exacto'   => [
                'tipo'        => 'p.tipo_id_proveedor',
                // Selects del modal de filtros (catálogos por id/código).
                'id_tipo_empresa'  => 'p.tipo_empresa',
                'id_banco'         => 'p.id_banco',
                'cod_provincia'    => 'p.provincia',
                'cod_ciudad'       => "CONCAT(p.provincia, '-', p.ciudad)",
                'id_retencion_renta' => 'p.id_retencion_renta',
                'id_retencion_iva' => 'p.id_retencion_iva',
                'id_sustento'      => 'p.id_sustento_tributario',
                'usuario'          => 'p.created_by',
                // Sí/No calculados.
                'con_email'        => "CASE WHEN NULLIF(TRIM(COALESCE(p.email, '')), '') IS NULL THEN 'no' ELSE 'si' END",
                'ubicacion'        => "CASE WHEN p.latitud IS NOT NULL AND p.longitud IS NOT NULL THEN 'si' ELSE 'no' END",
                'pago_auto'        => "CASE WHEN p.id_forma_pago_predeterminada IS NOT NULL THEN 'si' ELSE 'no' END",
            ],
            'fecha'    => [
                'registro'   => 'p.created_at',
                'created_at' => 'p.created_at',
            ],
            'numerico' => [ 'plazo' => 'p.plazo' ],
        ]);

        // 1. Contar total
        $sqlCount = "SELECT COUNT(*) FROM {$this->table} p {$joinsFiltro} {$whereSql}";
        $stCount  = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        // 2. Obtener filas
        $offset = ($page - 1) * $perPage;
        
        $sqlRows = "SELECT p.*, icv.nombre AS nombre_tipo_id,
                           b.nombre_banco AS nombre_banco,                            prov.nombre AS nombre_provincia,
                           ciu.nombre AS nombre_ciudad,
                           te.nombre AS nombre_tipo_empresa,
                           rs_renta.codigo_ret || ' - ' || rs_renta.concepto_ret || ' (' || rs_renta.porcentaje_ret || '%)' AS nombre_retencion_renta,
                           rs_iva.codigo_ret || ' - ' || rs_iva.concepto_ret || ' (' || rs_iva.porcentaje_ret || '%)' AS nombre_retencion_iva,
                           st.codigo || ' - ' || st.nombre AS nombre_sustento_tributario
                    FROM {$this->table} p
                    {$joinsFiltro}
                    LEFT JOIN retenciones_sri rs_renta ON rs_renta.id = p.id_retencion_renta
                    LEFT JOIN retenciones_sri rs_iva ON rs_iva.id = p.id_retencion_iva
                    LEFT JOIN sustento_tributario st ON st.id = p.id_sustento_tributario
                    {$whereSql}
                    $orderBy";
                    
        if ($perPage > 0) {
            $sqlRows .= " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
        }

        $stRows = $this->db->prepare($sqlRows);
        $stRows->execute($params);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total' => $total,
            'rows'  => $rows
        ];
    }

    /**
     * Opciones de los selects del modal de filtros del listado: solo los valores que
     * la empresa realmente usa en sus proveedores (no eliminados).
     *
     * @return array{tipos_empresa: array, bancos: array, provincias: array, ciudades: array,
     *               retenciones_renta: array, retenciones_iva: array, sustentos: array, usuarios: array}
     */
    public function getOpcionesFiltroListado(int $idEmpresa): array
    {
        $p = [':id_empresa' => $idEmpresa];
        $base = "FROM proveedores p %s WHERE p.id_empresa = :id_empresa AND p.eliminado = false";
        $leer = function (string $select, string $join, string $orden) use ($p, $base): array {
            $st = $this->db->prepare("SELECT DISTINCT {$select} " . sprintf($base, $join) . " ORDER BY {$orden}");
            $st->execute($p);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        };

        return [
            'tipos_empresa'     => $leer('te.id, te.nombre', 'JOIN tipo_empresa te ON te.id = p.tipo_empresa', 'te.nombre'),
            'bancos'            => $leer('b.id, b.nombre_banco AS nombre', 'JOIN bancos_ecuador b ON b.id = p.id_banco', 'nombre'),
            'provincias'        => $leer('pr.codigo, pr.nombre', 'JOIN provincia pr ON pr.codigo = p.provincia', 'pr.nombre'),
            'ciudades'          => $leer("CONCAT(p.provincia, '-', p.ciudad) AS codigo, ciu.nombre, pr.nombre AS provincia",
                                         'JOIN ciudad ciu ON ciu.codigo = p.ciudad AND ciu.cod_prov = p.provincia LEFT JOIN provincia pr ON pr.codigo = p.provincia',
                                         'ciu.nombre, provincia'),
            'retenciones_renta' => $leer("r.id, CONCAT(r.codigo_ret, ' - ', r.concepto_ret, ' (', r.porcentaje_ret, '%)') AS nombre",
                                         'JOIN retenciones_sri r ON r.id = p.id_retencion_renta', 'nombre'),
            'retenciones_iva'   => $leer("r.id, CONCAT(r.codigo_ret, ' - ', r.concepto_ret, ' (', r.porcentaje_ret, '%)') AS nombre",
                                         'JOIN retenciones_sri r ON r.id = p.id_retencion_iva', 'nombre'),
            'sustentos'         => $leer("st.id, CONCAT(st.codigo, ' - ', st.nombre) AS nombre",
                                         'JOIN sustento_tributario st ON st.id = p.id_sustento_tributario', 'nombre'),
            'usuarios'          => $leer('u.id, u.nombre', 'JOIN usuarios u ON u.id = p.created_by', 'u.nombre'),
        ];
    }

    /**
     * Verifica si existe otra identificación igual en la misma empresa, y del mismo tipo
     */
    public function existeIdentificacion(int $idEmpresa, string $tipoId, string $identificacion, ?int $excluirId = null): bool
    {
        $sql = "SELECT 1 FROM {$this->table} 
                WHERE id_empresa = :id_empresa 
                  AND tipo_id_proveedor = :tipo_id 
                  AND identificacion = :identificacion 
                  AND eliminado = false";
        $params = [
            ':id_empresa'    => $idEmpresa,
            ':tipo_id'       => $tipoId,
            ':identificacion' => $identificacion
        ];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= " AND id != :id";
            $params[':id'] = $excluirId;
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    /**
     * Busca un proveedor por identificación dentro de una empresa, INCLUIDOS los
     * eliminados: la replicación entre empresas necesita distinguir "no existe"
     * de "existe pero está eliminado" para reactivarlo en vez de duplicarlo.
     */
    public function findByIdentificacion(int $idEmpresa, string $identificacion): ?array
    {
        $sql = "SELECT * FROM {$this->table}
                WHERE id_empresa = :id_empresa AND identificacion = :identificacion
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa, ':identificacion' => $identificacion]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Reactiva un proveedor eliminado SIN tocar sus datos. Lo usa la replicación
     * entre empresas: si ya existía en la empresa destino pero estaba eliminado, se
     * reactiva tal cual estaba en vez de sobrescribirlo con los datos del origen.
     */
    public function reactivarSoloEliminado(int $id, int $idUsuario): void
    {
        $sql = "UPDATE {$this->table} SET
                    eliminado = false,
                    updated_at = CURRENT_TIMESTAMP, updated_by = :uid
                WHERE id = :id";
        $st = $this->db->prepare($sql);
        $st->execute([':uid' => $idUsuario, ':id' => $id]);
    }

    /**
     * Obtiene el detalle de un proveedor incluyendo nombres de auditoría y las
     * etiquetas de retenciones/sustento, para poder repoblar el modal tal cual
     * quedó guardado sin volver a consultar el listado.
     */
    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT p.*,
                       u_crea.nombre AS creado_por_nombre,
                       u_act.nombre AS actualizado_por_nombre,
                       rs_renta.codigo_ret || ' - ' || rs_renta.concepto_ret || ' (' || rs_renta.porcentaje_ret || '%)' AS nombre_retencion_renta,
                       rs_iva.codigo_ret   || ' - ' || rs_iva.concepto_ret   || ' (' || rs_iva.porcentaje_ret   || '%)' AS nombre_retencion_iva,
                       st.codigo || ' - ' || st.nombre AS nombre_sustento_tributario
                FROM {$this->table} p
                LEFT JOIN usuarios u_crea ON u_crea.id = p.created_by
                LEFT JOIN usuarios u_act ON u_act.id = p.updated_by
                LEFT JOIN retenciones_sri rs_renta ON rs_renta.id = p.id_retencion_renta
                LEFT JOIN retenciones_sri rs_iva   ON rs_iva.id   = p.id_retencion_iva
                LEFT JOIN sustento_tributario st   ON st.id       = p.id_sustento_tributario
                WHERE p.id = :id AND p.id_empresa = :id_empresa AND p.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Resumen comercial del proveedor (solo lectura) para el modal:
     *
     *  - documentos_recibidos: compras (facturas, NC y ND) + liquidaciones de compra.
     *  - total_compras:        neto comprado = facturas + liquidaciones − NC + ND.
     *  - por_pagar:            saldo pendiente con el mismo criterio de Cuentas por
     *                          Pagar (documento − pagado − retenido − NC + ND), más
     *                          los saldos iniciales CXP pendientes.
     *
     * Se limita al ambiente activo de la empresa, igual que el resto de módulos
     * transaccionales. Si algo falla devuelve ceros sin romper el modal.
     */
    public function getEstadisticas(int|array $id, int $idEmpresa): array
    {
        $stats = [
            'documentos_recibidos' => 0,
            'total_compras'        => 0.00,
            'por_pagar'            => 0.00,
        ];

        // El mismo contribuyente puede tener dos fichas (cédula y RUC = esa cédula + '001'):
        // el resumen suma las dos, para que cuadre con el Estado de cuenta y con CxP.
        $inProv = $this->sqlInTercero((array) $id);
        $params = [':id_empresa' => $idEmpresa];

        try {
            // Ambiente activo de la empresa ('1' pruebas | '2' producción)
            $stA = $this->db->prepare("SELECT CAST(tipo_ambiente AS VARCHAR) FROM empresas WHERE id = :id_empresa LIMIT 1");
            $stA->execute([':id_empresa' => $idEmpresa]);
            $amb = $stA->fetchColumn();
            $amb = $amb !== false && $amb !== null ? (string) $amb : null;

            $filtroAmbC = '';
            $filtroAmbL = '';
            if ($amb !== null) {
                $filtroAmbC = " AND CAST(c.tipo_ambiente AS VARCHAR) = :amb";
                $filtroAmbL = " AND (l.tipo_ambiente IS NULL OR CAST(l.tipo_ambiente AS VARCHAR) = :amb)"; // NULL = registro antiguo/migrado, igual que CxP
                $params[':amb'] = $amb;
            }

             $esCargo = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante'); // todo comprobante con deuda, no solo '01'

             $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado'); // anuladas/rechazadas no son deuda

             $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado'); // incluye 'contabilizado', igual que CxP
            $sql = "
                WITH pagado AS (
                    SELECT ed.tipo_documento,
                           ed.id_referencia_documento AS id_doc,
                           SUM(ed.monto_pagado)       AS total_pagado
                    FROM egresos_detalle ed
                    INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                    WHERE ed.tipo_documento IN ('COMPRA','LIQUIDACION')
                      AND ec.estado   != 'anulado'
                      AND ec.eliminado = false
                      AND ed.eliminado = false
                    GROUP BY ed.tipo_documento, ed.id_referencia_documento
                ),
                nc_nd AS (
                    SELECT nc.documento_modificado,
                           SUM(CASE WHEN nc.tipo_comprobante = '04' THEN nc.importe_total ELSE 0 END) AS total_nc,
                           SUM(CASE WHEN nc.tipo_comprobante = '05' THEN nc.importe_total ELSE 0 END) AS total_nd
                    FROM compras_cabecera nc
                    WHERE nc.tipo_comprobante IN ('04','05')
                      AND nc.eliminado    = false
                      AND nc.id_empresa   = :id_empresa
                      AND nc.id_proveedor IN {$inProv}
                    GROUP BY nc.documento_modificado
                ),
                ret AS (
                    SELECT r.id_compra, r.id_liquidacion, SUM(r.total_retenido) AS total_retenido
                    FROM retencion_compra_cabecera r
                    WHERE r.eliminado = false
                      AND UPPER(r.estado) NOT IN ('ANULADO','BORRADOR','PENDIENTE')
                    GROUP BY r.id_compra, r.id_liquidacion
                ),
                docs AS (
                    -- Facturas de compra
                    -- total = lo declarado al SRI (base del total comprado); el saldo por
                    -- pagar suma además total_terceros: los rubros que las planillas de
                    -- luz/agua recaudan para terceros (bomberos, tasa de basura), fuera del
                    -- importeTotal pero pagados igual. Mismo criterio que Egresos y CxP.
                    SELECT c.importe_total                                          AS total,
                           c.importe_total
                             + COALESCE(c.total_terceros, 0)
                             - COALESCE(pg.total_pagado, 0)
                             - COALESCE(rt.total_retenido, 0)
                             - COALESCE(nn.total_nc, 0)
                             + COALESCE(nn.total_nd, 0)                             AS saldo
                    FROM compras_cabecera c
                    LEFT JOIN pagado pg ON pg.tipo_documento = 'COMPRA' AND pg.id_doc = c.id
                    LEFT JOIN nc_nd  nn ON nn.documento_modificado =
                              CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                    LEFT JOIN ret    rt ON rt.id_compra = c.id AND rt.id_liquidacion IS NULL
                    WHERE c.id_empresa       = :id_empresa
                      AND c.id_proveedor IN {$inProv}
                      AND c.eliminado        = false
                      AND {$esCargo} AND {$compraVigente}
                      {$filtroAmbC}

                    UNION ALL

                    -- Liquidaciones de compra
                    SELECT l.importe_total                                          AS total,
                           " . \App\Helpers\LiquidacionPagoAnterior::saldo('l', 'l.importe_total - COALESCE(pg.total_pagado, 0) - COALESCE(rt.total_retenido, 0)') . " AS saldo
                    FROM liquidaciones_cabecera l
                    LEFT JOIN pagado pg ON pg.tipo_documento = 'LIQUIDACION' AND pg.id_doc = l.id
                    LEFT JOIN ret    rt ON rt.id_liquidacion = l.id
                    WHERE l.id_empresa   = :id_empresa
                      AND l.id_proveedor IN {$inProv}
                      AND l.eliminado    = false
                      AND {$liqVigente}
                      {$filtroAmbL}
                )
                SELECT COALESCE(SUM(total), 0)                                   AS total_bruto,
                       COALESCE(SUM(CASE WHEN saldo > 0 THEN saldo ELSE 0 END), 0) AS saldo
                FROM docs";

            $st = $this->db->prepare($sql);
            $st->execute($params);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            // Neto comprado: al bruto de facturas/liquidaciones se le restan las NC
            // y se le suman las ND del proveedor.
            $sqlNcNd = "SELECT
                            COALESCE(SUM(CASE WHEN c.tipo_comprobante = '04' THEN c.importe_total ELSE 0 END), 0) AS total_nc,
                            COALESCE(SUM(CASE WHEN c.tipo_comprobante = '05' THEN c.importe_total ELSE 0 END), 0) AS total_nd
                        FROM compras_cabecera c
                        WHERE c.id_empresa   = :id_empresa
                          AND c.id_proveedor IN {$inProv}
                          AND c.eliminado    = false
                          AND c.tipo_comprobante IN ('04','05')
                          {$filtroAmbC}";
            $stN = $this->db->prepare($sqlNcNd);
            $stN->execute($params);
            $rowN = $stN->fetch(PDO::FETCH_ASSOC) ?: ['total_nc' => 0, 'total_nd' => 0];

            $stats['total_compras'] = (float) ($row['total_bruto'] ?? 0)
                                    - (float) ($rowN['total_nc'] ?? 0)
                                    + (float) ($rowN['total_nd'] ?? 0);
            $stats['por_pagar']     = (float) ($row['saldo'] ?? 0);

            // Cantidad de documentos recibidos (compras de cualquier tipo + liquidaciones)
            $sqlDocs = "SELECT
                            (SELECT COUNT(*) FROM compras_cabecera c
                              WHERE c.id_empresa = :id_empresa AND c.id_proveedor IN {$inProv}
                                AND c.eliminado = false {$filtroAmbC})
                          + (SELECT COUNT(*) FROM liquidaciones_cabecera l
                              WHERE l.id_empresa = :id_empresa AND l.id_proveedor IN {$inProv}
                                AND l.eliminado = false {$filtroAmbL}) AS docs";
            $stD = $this->db->prepare($sqlDocs);
            $stD->execute($params);
            $stats['documentos_recibidos'] = (int) $stD->fetchColumn();
        } catch (\Throwable $e) {
            // Alguna tabla transaccional aún no existe en esta instalación
        }

        // Saldos iniciales CXP pendientes (tabla independiente, sin ambiente)
        try {
            $sqlSi = "SELECT COALESCE(SUM(CASE WHEN saldo_pendiente > 0 THEN saldo_pendiente ELSE 0 END), 0)
                      FROM saldos_iniciales_cxp
                      WHERE id_empresa = :id_empresa AND id_proveedor IN {$inProv} AND eliminado = false";
            $stSi = $this->db->prepare($sqlSi);
            $stSi->execute([':id_empresa' => $idEmpresa]);
            $stats['por_pagar'] += (float) $stSi->fetchColumn();
        } catch (\Throwable $e) {
            // Módulo de saldos iniciales no instalado
        }

        return $stats;
    }

    /**
     * Pestaña "Transacciones" del modal: los productos o servicios de las
     * compras y liquidaciones de compra del proveedor, con el buscador y las
     * vistas (detalle / por producto) de LineasDocumentoTrait.
     *
     * Mismo alcance de documentos que el Resumen Comercial: ambiente activo, sin
     * eliminados ni compras anuladas/rechazadas, y liquidaciones solo en sus
     * estados vigentes. Las notas de crédito se listan (son devoluciones) y
     * RESTAN en las cantidades y totales.
     *
     * @param array<string,?int> $fuentes Orígenes a incluir: 'COMPRA' y/o
     *        'LIQUIDACION' => id de usuario para "registros propios" (null = todos).
     *        Un origen ausente no se consulta (el usuario no tiene ese permiso).
     * @return array{rows: array, total: int, total_neto: float}
     */
    public function getTransacciones(
        int|array $idProveedor,
        int $idEmpresa,
        string $buscar,
        string $vista,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir,
        array $fuentes
    ): array {
        $params = [];
        $ramas  = $this->ramasTransacciones($idProveedor, $idEmpresa, $fuentes, $params);

        return $this->consultarLineasDocumento($ramas, $params, $buscar, $vista, $page, $perPage, $ordenCol, $ordenDir);
    }

    /**
     * ¿El proveedor tiene alguna transacción que este usuario pueda ver? Misma unión que
     * getTransacciones(), sin traer filas: la ficha lo usa para no pintar la pestaña vacía.
     */
    public function tieneTransacciones(int|array $idProveedor, int $idEmpresa, array $fuentes): bool
    {
        $params = [];
        return $this->existenLineasDocumento(
            $this->ramasTransacciones($idProveedor, $idEmpresa, $fuentes, $params),
            $params
        );
    }

    /**
     * Ramas del UNION de la pestaña "Transacciones": una por tipo de documento permitido
     * (compras y liquidaciones), con su filtro de ambiente y el de registros propios.
     * Única fuente para el listado y para la comprobación de si hay datos.
     */
    private function ramasTransacciones(int|array $idProveedor, int $idEmpresa, array $fuentes, array &$params): array
    {
        $amb    = $this->ambienteLineasDocumento($idEmpresa); // null = no se conoce: sin filtro, como getEstadisticas()
        // Todas las fichas del mismo proveedor (cédula y RUC), igual que el resumen.
        $inProv = $this->sqlInTercero((array) $idProveedor);
        $ramas  = [];

        if (array_key_exists('COMPRA', $fuentes)) {
            $nombreTipo    = \App\Helpers\TiposComprobanteCompra::sqlNombre('c.tipo_comprobante');
            $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado');
            $listaSql      = static fn(array $cods): string => "'" . implode("','", $cods) . "'";
            $tiposNc       = $listaSql(\App\Helpers\TiposComprobanteCompra::NOTAS_CREDITO);
            $tiposSinLineas = $listaSql(\App\Helpers\TiposComprobanteCompra::SIN_CARTERA); // guía de remisión / retención
            // compras_detalle.info_adicional llega con database/2026-10-29_compras_detalle_info_adicional.sql:
            // mientras una base no lo tenga, la columna sale vacía en lugar de romper la pestaña.
            // Texto vacío y no NULL: así "-adicional:x" del buscador no descarta las líneas sin detalle.
            $adicCompra = $this->comprasDetalleTieneAdicional() ? "COALESCE(BTRIM(d.info_adicional), '')::text" : "''::text";

            $sql = "SELECT 'COMPRA'::text AS origen, c.id AS id_documento, d.id AS id_linea,
                           c.fecha_emision::date AS fecha,
                           CONCAT(c.establecimiento_prov, '-', c.punto_emision_prov, '-', c.secuencial_prov) AS numero_documento,
                           ({$nombreTipo})::text AS tipo_documento,
                           COALESCE(TRIM(d.codigo_principal), '') AS codigo,
                           COALESCE(TRIM(d.descripcion), '') AS descripcion,
                           d.cantidad, d.precio_unitario, d.descuento,
                           d.precio_total_sin_impuesto AS subtotal,
                           COALESCE(imp.iva, 0) AS iva,
                           COALESCE(imp.tarifa, 0) AS tarifa_iva,
                           CASE WHEN COALESCE(TRIM(c.tipo_comprobante), '') IN ({$tiposNc}) THEN -1 ELSE 1 END AS signo,
                           {$adicCompra} AS info_adicional,
                           COALESCE(c.importe_total, 0) AS total_documento
                    FROM compras_detalle d
                    INNER JOIN compras_cabecera c ON c.id = d.id_compra
                    LEFT JOIN LATERAL (
                        SELECT SUM(i.valor) AS iva, MAX(i.tarifa) AS tarifa
                        FROM compras_detalle_impuestos i
                        WHERE i.id_compra_detalle = d.id AND i.codigo_impuesto = '2'
                    ) imp ON true
                    WHERE c.id_empresa = :emp_c AND c.id_proveedor IN {$inProv}
                      AND c.eliminado = false AND {$compraVigente}
                      AND COALESCE(NULLIF(TRIM(c.tipo_comprobante), ''), '01') NOT IN ({$tiposSinLineas})";
            $params[':emp_c']  = $idEmpresa;
            if ($amb !== null) {
                $sql .= " AND CAST(c.tipo_ambiente AS VARCHAR) = :amb_c";
                $params[':amb_c'] = $amb;
            }
            if ($fuentes['COMPRA'] !== null) {
                $sql .= " AND c.created_by = :usr_c";
                $params[':usr_c'] = (int) $fuentes['COMPRA'];
            }
            $ramas[] = $sql;
        }

        if (array_key_exists('LIQUIDACION', $fuentes)) {
            $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');

            // Con alias propios: si el usuario no ve Compras, esta es la primera rama
            // del UNION y es la que da nombre a las columnas.
            $sql = "SELECT 'LIQUIDACION'::text AS origen, l.id AS id_documento, d.id AS id_linea,
                           l.fecha_emision::date AS fecha,
                           CONCAT(l.establecimiento, '-', l.punto_emision, '-', l.secuencial) AS numero_documento,
                           'Liquidación de Compra'::text AS tipo_documento,
                           COALESCE(TRIM(d.codigo_principal), '') AS codigo,
                           COALESCE(TRIM(d.descripcion), '') AS descripcion,
                           d.cantidad, d.precio_unitario, d.descuento,
                           d.precio_total_sin_impuesto AS subtotal,
                           COALESCE(imp.iva, 0) AS iva,
                           COALESCE(imp.tarifa, 0) AS tarifa_iva,
                           1 AS signo,
                           COALESCE(BTRIM(d.info_adicional), '')::text AS info_adicional,
                           COALESCE(l.importe_total, 0) AS total_documento
                    FROM liquidaciones_detalle d
                    INNER JOIN liquidaciones_cabecera l ON l.id = d.id_cabecera
                    LEFT JOIN LATERAL (
                        SELECT SUM(i.valor) AS iva, MAX(i.tarifa) AS tarifa
                        FROM liquidaciones_detalle_impuestos i
                        WHERE i.id_detalle = d.id AND i.codigo_impuesto = '2'
                    ) imp ON true
                    WHERE l.id_empresa = :emp_l AND l.id_proveedor IN {$inProv}
                      AND l.eliminado = false AND {$liqVigente}";
            $params[':emp_l']  = $idEmpresa;
            if ($amb !== null) {
                // NULL = registro antiguo/migrado, igual que CxP
                $sql .= " AND (l.tipo_ambiente IS NULL OR CAST(l.tipo_ambiente AS VARCHAR) = :amb_l)";
                $params[':amb_l'] = $amb;
            }
            if ($fuentes['LIQUIDACION'] !== null) {
                // Mismo criterio que el listado de Liquidaciones: "registros propios" por id_usuario
                $sql .= " AND l.id_usuario = :usr_l";
                $params[':usr_l'] = (int) $fuentes['LIQUIDACION'];
            }
            $ramas[] = $sql;
        }

        return $ramas;
    }

    /** Las ramas exponen info_adicional y total_documento (vista "Por documento" de LineasDocumentoTrait). */
    protected function lineasDocumentoConExtras(): bool
    {
        return true;
    }

    private ?bool $comprasDetalleConAdicional = null;

    /** ¿Ya existe compras_detalle.info_adicional en esta base? (se consulta una vez por petición) */
    private function comprasDetalleTieneAdicional(): bool
    {
        if ($this->comprasDetalleConAdicional === null) {
            try {
                $this->comprasDetalleConAdicional = $this->db->query(
                    "SELECT 1 FROM information_schema.columns
                     WHERE table_name = 'compras_detalle' AND column_name = 'info_adicional'"
                )->fetchColumn() !== false;
            } catch (\Throwable $e) {
                $this->comprasDetalleConAdicional = false;
            }
        }
        return $this->comprasDetalleConAdicional;
    }

    /**
     * Un documento de la pestaña Transacciones (se abre con un clic): cabecera, líneas e
     * información adicional. Las líneas salen de la MISMA unión que la pestaña, así que si
     * el documento no es de este proveedor, no está vigente o el usuario no puede verlo
     * (permiso o registros propios), devuelve null.
     *
     * @param array<string,?int> $fuentes Igual que en getTransacciones().
     * @return array{cabecera: array, lineas: array, adicional: array}|null
     */
    public function getDocumentoTransaccion(int|array $idProveedor, int $idEmpresa, array $fuentes, string $origen, int $idDocumento): ?array
    {
        if (!array_key_exists($origen, $fuentes)) {
            return null;
        }
        $params = [];
        $ramas  = $this->ramasTransacciones($idProveedor, $idEmpresa, [$origen => $fuentes[$origen]], $params);
        $lineas = $this->lineasDeDocumento($ramas, $params, $origen, $idDocumento);
        if ($lineas === []) {
            return null;
        }

        if ($origen === 'COMPRA') {
            $nombreTipo = \App\Helpers\TiposComprobanteCompra::sqlNombre('c.tipo_comprobante');
            $st = $this->db->prepare("SELECT c.id, ({$nombreTipo})::text AS tipo_documento,
                                             CONCAT(c.establecimiento_prov, '-', c.punto_emision_prov, '-', c.secuencial_prov) AS numero_documento,
                                             c.fecha_emision::date AS fecha, c.numero_autorizacion,
                                             c.total_sin_impuestos, c.total_descuento, c.importe_total,
                                             c.observaciones, c.estado, c.documento_modificado, c.motivo,
                                             (COALESCE(BTRIM(c.detalle_xml), '') <> '') AS tiene_xml
                                      FROM compras_cabecera c
                                      WHERE c.id = :id AND c.id_empresa = :emp AND c.eliminado = false");
            $stA = $this->db->prepare("SELECT nombre, valor FROM compras_adicional WHERE id_compra = :id ORDER BY id");
        } else {
            $st = $this->db->prepare("SELECT l.id, 'Liquidación de Compra'::text AS tipo_documento,
                                             CONCAT(l.establecimiento, '-', l.punto_emision, '-', l.secuencial) AS numero_documento,
                                             l.fecha_emision::date AS fecha, l.numero_autorizacion,
                                             l.total_sin_impuestos, l.total_descuento, l.importe_total,
                                             l.observaciones, l.estado, NULL::text AS documento_modificado, NULL::text AS motivo,
                                             true AS tiene_xml
                                      FROM liquidaciones_cabecera l
                                      WHERE l.id = :id AND l.id_empresa = :emp AND l.eliminado = false");
            $stA = $this->db->prepare("SELECT nombre, valor FROM liquidaciones_adicional WHERE id_cabecera = :id ORDER BY id");
        }
        $st->execute([':id' => $idDocumento, ':emp' => $idEmpresa]);
        $cabecera = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cabecera) {
            return null;
        }
        $stA->execute([':id' => $idDocumento]);

        $cabecera['origen'] = $origen;
        return [
            'cabecera'  => $cabecera,
            'lineas'    => $lineas,
            'adicional' => $stA->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    public function create(array $data): int
    {
        // Serie de la retención automática: solo si ya se aplicó su SQL.
        $conSerie = $this->soportaSerieRetencion();
        $colSerie = $conSerie ? ', id_punto_emision_retencion' : '';
        $valSerie = $conSerie ? ', :id_punto_emision_retencion' : '';
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_usuario, created_by, razon_social, nombre_comercial, tipo_id_proveedor,
                    identificacion, email, direccion, provincia, ciudad, telefono, tipo_empresa, plazo, unidad_tiempo, relacionado,
                    id_banco, tipo_cta, numero_cta,
                    status, eliminado, created_at, id_forma_pago_predeterminada,
                    monto_minimo_auto_pago, monto_maximo_auto_pago,
                    id_retencion_renta, id_retencion_iva, id_sustento_tributario,
                    tipo_operacion_bancaria_predeterminada, id_egreso_concepto_predeterminado,
                    latitud, longitud, geocodificado_en{$colSerie}
                ) VALUES (
                    :id_empresa, :id_usuario, :created_by, :razon_social, :nombre_comercial, :tipo_id_proveedor,
                    :identificacion, :email, :direccion, :provincia, :ciudad, :telefono, :tipo_empresa, :plazo, :unidad_tiempo, :relacionado,
                    :id_banco, :tipo_cta, :numero_cta,
                    :status, :eliminado, CURRENT_TIMESTAMP, :id_forma_pago_predeterminada,
                    :monto_minimo_auto_pago, :monto_maximo_auto_pago,
                    :id_retencion_renta, :id_retencion_iva, :id_sustento_tributario,
                    :tipo_operacion_bancaria_predeterminada, :id_egreso_concepto_predeterminado,
                    :latitud::numeric, :longitud::numeric, :geocodificado_en::timestamp{$valSerie}
                )";
        $params = [
            ':id_empresa'         => $data['id_empresa'],
            ':id_usuario'         => $data['id_usuario'],
            ':created_by'         => $data['created_by'],
            // Los campos de texto se capan al largo real de su columna: cuando el
            // proveedor nace de un XML del SRI (registro automático de compras) la
            // razón social o la dirección pueden venir más largas que la columna y
            // PostgreSQL abortaría el INSERT con SQLSTATE[22001].
            ':razon_social'       => $this->caparTexto('razon_social', $data['razon_social']),
            ':nombre_comercial'   => $this->caparTexto('nombre_comercial', $data['nombre_comercial'] ?? null),
            ':tipo_id_proveedor'  => $data['tipo_id_proveedor'],
            ':identificacion'     => $this->caparTexto('identificacion', $data['identificacion']),
            ':email'              => $this->caparTexto('email', $data['email'] ?? null),
            ':direccion'          => $this->caparTexto('direccion', $data['direccion'] ?? null),
            ':provincia'          => $this->caparTexto('provincia', $data['provincia'] ?? null),
            ':ciudad'             => $this->caparTexto('ciudad', $data['ciudad'] ?? null),
            ':telefono'           => $this->caparTexto('telefono', $data['telefono'] ?? null),
            ':tipo_empresa'       => $data['tipo_empresa'] ?? null,
            ':plazo'              => $data['plazo'] ?? 0,
            ':unidad_tiempo'      => $data['unidad_tiempo'] ?? 'DIAS',
            ':relacionado'        => !empty($data['relacionado']) ? 'true' : 'false',
            ':id_banco'           => !empty($data['id_banco']) ? $data['id_banco'] : null,
            ':tipo_cta'           => !empty($data['tipo_cta']) ? $data['tipo_cta'] : null,
            ':numero_cta'         => $data['numero_cta'] ?? null,
            ':status'             => !empty($data['status']) ? 'true' : 'false',
            ':eliminado'          => !empty($data['eliminado']) ? 'true' : 'false',
            ':id_forma_pago_predeterminada' => $data['id_forma_pago_predeterminada'] ?? null,
            ':monto_minimo_auto_pago'       => $data['monto_minimo_auto_pago'] ?? null,
            ':monto_maximo_auto_pago'       => $data['monto_maximo_auto_pago'] ?? null,
            ':id_retencion_renta'           => !empty($data['id_retencion_renta']) ? $data['id_retencion_renta'] : null,
            ':id_retencion_iva'             => !empty($data['id_retencion_iva']) ? $data['id_retencion_iva'] : null,
            ':id_sustento_tributario'       => !empty($data['id_sustento_tributario']) ? $data['id_sustento_tributario'] : null,
            ':tipo_operacion_bancaria_predeterminada' => $data['tipo_operacion_bancaria_predeterminada'] ?? null,
            ':id_egreso_concepto_predeterminado' => !empty($data['id_egreso_concepto_predeterminado']) ? (int)$data['id_egreso_concepto_predeterminado'] : null,
            ':latitud'           => isset($data['latitud'])  && $data['latitud']  !== '' ? $data['latitud']  : null,
            ':longitud'          => isset($data['longitud']) && $data['longitud'] !== '' ? $data['longitud'] : null,
            ':geocodificado_en'  => (isset($data['latitud']) && $data['latitud'] !== null && $data['latitud'] !== '') ? date('Y-m-d H:i:s') : null,
        ];
        if ($conSerie) {
            $params[':id_punto_emision_retencion'] = !empty($data['id_punto_emision_retencion']) ? (int) $data['id_punto_emision_retencion'] : null;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $this->lastInsertId();
    }

    public function update(int $id, int $idEmpresa, array $data): bool
    {
        $tieneCoordenadas = isset($data['latitud']) && $data['latitud'] !== null && $data['latitud'] !== '';
        $camposGeo = $tieneCoordenadas
            ? "latitud = :latitud::numeric, longitud = :longitud::numeric, geocodificado_en = CURRENT_TIMESTAMP,"
            : "latitud = :latitud::numeric, longitud = :longitud::numeric,";
        $conSerie   = $this->soportaSerieRetencion();
        $campoSerie = $conSerie ? 'id_punto_emision_retencion = :id_punto_emision_retencion,' : '';

        $sql = "UPDATE {$this->table} SET
                razon_social = :razon_social,
                nombre_comercial = :nombre_comercial,
                tipo_id_proveedor = :tipo_id_proveedor,
                identificacion = :identificacion,
                email = :email,
                direccion = :direccion,
                provincia = :provincia,
                ciudad = :ciudad,
                telefono = :telefono,
                tipo_empresa = :tipo_empresa,
                plazo = :plazo,
                unidad_tiempo = :unidad_tiempo,
                relacionado = :relacionado,
                id_banco = :id_banco,
                tipo_cta = :tipo_cta,
                numero_cta = :numero_cta,
                id_forma_pago_predeterminada = :id_forma_pago_predeterminada,
                tipo_operacion_bancaria_predeterminada = :tipo_operacion_bancaria_predeterminada,
                monto_minimo_auto_pago = :monto_minimo_auto_pago,
                monto_maximo_auto_pago = :monto_maximo_auto_pago,
                id_retencion_renta = :id_retencion_renta,
                id_retencion_iva = :id_retencion_iva,
                id_sustento_tributario = :id_sustento_tributario,
                id_egreso_concepto_predeterminado = :id_egreso_concepto_predeterminado,
                {$campoSerie}
                {$camposGeo}
                status = :status,
                updated_by = :updated_by,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $params = [
            ':razon_social'       => $data['razon_social'],
            ':nombre_comercial'   => $data['nombre_comercial'] ?? null,
            ':tipo_id_proveedor'  => $data['tipo_id_proveedor'],
            ':identificacion'     => $data['identificacion'],
            ':email'              => $data['email'] ?? null,
            ':direccion'          => $data['direccion'] ?? null,
            ':provincia'          => $data['provincia'] ?? null,
            ':ciudad'             => $data['ciudad'] ?? null,
            ':telefono'           => $data['telefono'] ?? null,
            ':tipo_empresa'       => $data['tipo_empresa'] ?? null,
            ':plazo'              => $data['plazo'] ?? 0,
            ':unidad_tiempo'      => $data['unidad_tiempo'] ?? 'DIAS',
            ':relacionado'        => !empty($data['relacionado']) ? 'true' : 'false',
            ':id_banco'           => !empty($data['id_banco']) ? $data['id_banco'] : null,
            ':tipo_cta'           => !empty($data['tipo_cta']) ? $data['tipo_cta'] : null,
            ':numero_cta'         => $data['numero_cta'] ?? null,
            ':id_forma_pago_predeterminada' => $data['id_forma_pago_predeterminada'] ?? null,
            ':tipo_operacion_bancaria_predeterminada' => $data['tipo_operacion_bancaria_predeterminada'] ?? null,
            ':monto_minimo_auto_pago'       => $data['monto_minimo_auto_pago'] ?? null,
            ':monto_maximo_auto_pago'       => $data['monto_maximo_auto_pago'] ?? null,
            ':id_retencion_renta'           => !empty($data['id_retencion_renta']) ? $data['id_retencion_renta'] : null,
            ':id_retencion_iva'             => !empty($data['id_retencion_iva']) ? $data['id_retencion_iva'] : null,
            ':id_sustento_tributario'       => !empty($data['id_sustento_tributario']) ? $data['id_sustento_tributario'] : null,
            ':id_egreso_concepto_predeterminado' => !empty($data['id_egreso_concepto_predeterminado']) ? (int)$data['id_egreso_concepto_predeterminado'] : null,
            ':latitud'            => isset($data['latitud'])  && $data['latitud']  !== '' ? $data['latitud']  : null,
            ':longitud'           => isset($data['longitud']) && $data['longitud'] !== '' ? $data['longitud'] : null,
            ':status'             => !empty($data['status']) ? 'true' : 'false',
            ':updated_by'         => $data['updated_by'],
            ':id'                 => $id,
            ':id_empresa'         => $idEmpresa
        ];
        if ($conSerie) {
            $params[':id_punto_emision_retencion'] = !empty($data['id_punto_emision_retencion']) ? (int) $data['id_punto_emision_retencion'] : null;
        }
        $st = $this->db->prepare($sql);
        return $st->execute($params);
    }

    // ── Serie de la retención automática ─────────────────────────────────────

    /** ¿Ya existe proveedores.id_punto_emision_retencion? (SQL 2026-12-02c_proveedores_serie_retencion) */
    public function soportaSerieRetencion(): bool
    {
        return $this->columnaExiste('proveedores', 'id_punto_emision_retencion');
    }

    /**
     * Series (puntos de emisión activos) de la empresa que tienen configurado el
     * secuencial "Retenciones de compras": las únicas desde las que se puede emitir
     * una retención (mismo filtro que el selector Serie de Retenciones en Compras).
     * Ordenadas por establecimiento y punto: la primera es la serie por defecto.
     */
    public function getSeriesRetencionCompras(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT p.id, p.id_establecimiento, e.codigo AS cod_establecimiento, p.codigo_punto,
                    e.codigo || '-' || p.codigo_punto AS serie
               FROM empresa_punto_emision p
               JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
              WHERE e.id_empresa = :ie
                AND e.eliminado = false
                AND p.eliminado = false
                AND LOWER(p.estado) = 'activo'
                AND EXISTS (SELECT 1 FROM empresa_secuencial s
                             WHERE s.id_punto_emision = p.id
                               AND s.tipo_documento = 'Retenciones de compras'
                               AND s.eliminado = false)
              ORDER BY e.codigo ASC, p.codigo_punto ASC"
        );
        $st->execute([':ie' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Una serie de retención válida para la empresa (ver getSeriesRetencionCompras), o null. */
    public function getSerieRetencionCompras(int $idPunto, int $idEmpresa): ?array
    {
        foreach ($this->getSeriesRetencionCompras($idEmpresa) as $serie) {
            if ((int) $serie['id'] === $idPunto) {
                return $serie;
            }
        }
        return null;
    }

    /**
     * Actualiza solo las coordenadas de un proveedor.
     */
    public function updateCoordenadas(int $id, int $idEmpresa, float $lat, float $lng, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table} SET
                latitud = :lat::numeric,
                longitud = :lng::numeric,
                geocodificado_en = CURRENT_TIMESTAMP,
                updated_by = :uid,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        return $st->execute([':lat' => $lat, ':lng' => $lng, ':uid' => $idUsuario, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }

    /**
     * Devuelve proveedores con coordenadas geocodificadas (para el mapa).
     */
    public function getConCoordenadas(int $idEmpresa): array
    {
        $sql = "SELECT p.id, p.razon_social, p.nombre_comercial, p.identificacion,
                       p.email, p.telefono, p.direccion, p.status,
                       p.latitud, p.longitud, p.geocodificado_en,
                       prov.nombre AS nombre_provincia,
                       ciu.nombre  AS nombre_ciudad
                FROM {$this->table} p
                LEFT JOIN provincia prov ON prov.codigo = p.provincia
                LEFT JOIN ciudad ciu ON ciu.codigo = p.ciudad AND ciu.cod_prov = p.provincia
                WHERE p.id_empresa = :id_empresa
                  AND p.eliminado = false
                  AND p.latitud IS NOT NULL
                  AND p.longitud IS NOT NULL
                ORDER BY p.razon_social ASC";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cuenta proveedores sin coordenadas.
     */
    public function countSinCoordenadas(int $idEmpresa): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table}
                WHERE id_empresa = :id_empresa AND eliminado = false
                  AND (latitud IS NULL OR longitud IS NULL)";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return (int) $st->fetchColumn();
    }

    /**
     * Eliminación lógica con campos de auditoría.
     */
    public function delete(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE {$this->table} SET 
                eliminado = true, 
                deleted_by = :id_u,
                deleted_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':id'         => $id, 
            ':id_empresa' => $idEmpresa,
            ':id_u'       => $idUsuario
        ]);
    }

    /**
     * Verifica si el proveedor tiene transacciones asociadas (compras o liquidaciones).
     */
    public function estaEnUso(int $id, int $idEmpresa): bool
    {
        // 1. Verificar en compras
        $sqlC = "SELECT 1 FROM compras_cabecera WHERE id_proveedor = :id AND id_empresa = :id_e AND eliminado = false LIMIT 1";
        $stC = $this->db->prepare($sqlC);
        $stC->execute([':id' => $id, ':id_e' => $idEmpresa]);
        if ($stC->fetch()) {
            return true;
        }

        // 2. Verificar en liquidaciones de compra
        $sqlL = "SELECT 1 FROM liquidaciones_cabecera WHERE id_proveedor = :id AND id_empresa = :id_e AND eliminado = false LIMIT 1";
        $stL = $this->db->prepare($sqlL);
        $stL->execute([':id' => $id, ':id_e' => $idEmpresa]);
        if ($stL->fetch()) {
            return true;
        }

        return false;
    }

    /**
     * Revisa todas las tablas que referencian al proveedor y devuelve los módulos
     * donde está siendo usado (solo registros NO eliminados).
     *
     * Respeta la separación de entornos: las tablas con tipo_ambiente solo cuentan
     * documentos del ambiente activo de la empresa; las que no lo tienen se revisan siempre.
     *
     * @return array<string,int> [etiqueta del módulo => cantidad de registros]
     */
    public function getUsosProveedor(int $id, int $idEmpresa): array
    {
        // Ambiente activo de la empresa ('1' pruebas | '2' producción)
        $stA = $this->db->prepare("SELECT tipo_ambiente FROM empresas WHERE id = ? LIMIT 1");
        $stA->execute([$idEmpresa]);
        $amb = $stA->fetchColumn();
        $amb = $amb !== false ? (string) $amb : null;

        $usos = [];

        // Documentos transaccionales con tipo_ambiente
        $conAmbiente = [
            'compras_cabecera'          => 'Compras',
            'egresos_cabecera'          => 'Egresos / pagos',
            'liquidaciones_cabecera'    => 'Liquidaciones de compra',
            'ordenes_compra'            => 'Órdenes de compra',
            'retencion_compra_cabecera' => 'Retenciones de compra',
        ];
        foreach ($conAmbiente as $tabla => $etiqueta) {
            $sql    = "SELECT COUNT(*) FROM {$tabla}
                       WHERE id_proveedor = :id AND id_empresa = :ide AND eliminado = false";
            $params = [':id' => $id, ':ide' => $idEmpresa];
            // Filtrar por ambiente activo solo si se conoce (la columna es varchar; comparar como texto)
            if ($amb !== null) {
                $sql .= " AND CAST(tipo_ambiente AS VARCHAR) = :amb";
                $params[':amb'] = $amb;
            }
            $st = $this->db->prepare($sql);
            $st->execute($params);
            $n = (int) $st->fetchColumn();
            if ($n > 0) {
                $usos[$etiqueta] = $n;
            }
        }

        // Catálogos sin tipo_ambiente: se revisan siempre
        $sinAmbiente = [
            'productos_homologacion' => 'Homologación de productos',
        ];
        foreach ($sinAmbiente as $tabla => $etiqueta) {
            $sql = "SELECT COUNT(*) FROM {$tabla}
                    WHERE id_proveedor = :id AND id_empresa = :ide AND eliminado = false";
            $st = $this->db->prepare($sql);
            $st->execute([':id' => $id, ':ide' => $idEmpresa]);
            $n = (int) $st->fetchColumn();
            if ($n > 0) {
                $usos[$etiqueta] = $n;
            }
        }

        return $usos;
    }
}
