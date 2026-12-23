<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;

class DeclaracionIvaRepository extends BaseRepository
{
    use \App\Traits\CasillerosEditablesTrait;

    /** Formulario de sus filas en casilleros_declaracion_sri (ver CasillerosEditablesTrait). */
    private const FORMULARIO = '104';

    /**
     * Sincronización por lote (botón GENERAR). Cada servicio crea su propio repositorio, por eso
     * el estado es estático. Mientras está activo, limpiarCasillerosDocumento() e
     * insertarCasilleroDeclaracion() solo acumulan y volcarLote() escribe todo en pocas
     * sentencias, y los catálogos se leen una sola vez. null = escritura inmediata (al guardar un
     * documento suelto).
     *
     * @var array{borrar: array<int, array<string, array<int, int>>>, insertar: array<int, array>, cache: array<string, array>}|null
     */
    private static ?array $lote = null;

    /** Filas por INSERT (hasta 10 parámetros cada una; PostgreSQL admite 65.535 por sentencia). */
    private const FILAS_POR_INSERT = 500;

    /**
     * De dónde sale lo que necesita sincronizarCasilleros() de cada tipo de documento: las mismas
     * uniones de getPorId()/getDetalles() de su repositorio, solo con las columnas que usa.
     */
    private const FUENTES_SINCRONIZACION = [
        'ventas_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision
                            FROM ventas_cabecera c JOIN clientes t ON t.id = c.id_cliente',
            'detalles'  => 'SELECT d.id, d.id_venta AS id_documento, d.descripcion,
                                   COALESCE(p.nombre, d.descripcion) AS producto_nombre
                            FROM ventas_detalle d LEFT JOIN productos p ON p.id = d.id_producto
                            WHERE d.id_venta = ANY(CAST(:ids AS int[])) ORDER BY d.id',
            'impuestos' => 'SELECT i.id_venta_detalle AS id_detalle, i.codigo_impuesto, i.codigo_porcentaje, i.base_imponible, i.valor
                            FROM ventas_detalle d JOIN ventas_detalle_impuestos i ON i.id_venta_detalle = d.id
                            WHERE d.id_venta = ANY(CAST(:ids AS int[])) ORDER BY i.id',
        ],
        'compras_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision, c.deducible, c.tipo_comprobante
                            FROM compras_cabecera c JOIN proveedores t ON t.id = c.id_proveedor',
            'detalles'  => 'SELECT d.id, d.id_compra AS id_documento, d.descripcion, d.precio_total_sin_impuesto,
                                   COALESCE(pr.nombre, ph_pr.nombre, d.descripcion) AS producto_nombre
                            FROM compras_detalle d
                            JOIN compras_cabecera c ON c.id = d.id_compra
                            LEFT JOIN productos pr ON pr.id = d.id_producto
                            LEFT JOIN productos_homologacion ph ON ph.id_proveedor = c.id_proveedor
                                 AND ph.id_empresa = c.id_empresa
                                 AND ph.codigo_proveedor = d.codigo_principal
                                 AND ph.eliminado = false
                            LEFT JOIN productos ph_pr ON ph_pr.id = ph.id_producto
                            WHERE d.id_compra = ANY(CAST(:ids AS int[])) ORDER BY d.id',
            'impuestos' => 'SELECT i.id_compra_detalle AS id_detalle, i.codigo_impuesto, i.codigo_porcentaje, i.base_imponible, i.valor
                            FROM compras_detalle d JOIN compras_detalle_impuestos i ON i.id_compra_detalle = d.id
                            WHERE d.id_compra = ANY(CAST(:ids AS int[])) ORDER BY i.id',
        ],
        'liquidaciones_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision
                            FROM liquidaciones_cabecera c JOIN proveedores t ON t.id = c.id_proveedor',
            'detalles'  => 'SELECT d.id, d.id_cabecera AS id_documento, d.descripcion
                            FROM liquidaciones_detalle d
                            WHERE d.id_cabecera = ANY(CAST(:ids AS int[])) ORDER BY d.id',
            'impuestos' => 'SELECT i.id_detalle, i.codigo_impuesto, i.codigo_porcentaje, i.base_imponible, i.valor
                            FROM liquidaciones_detalle d JOIN liquidaciones_detalle_impuestos i ON i.id_detalle = d.id
                            WHERE d.id_cabecera = ANY(CAST(:ids AS int[])) ORDER BY i.id',
        ],
        'notas_credito_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision FROM notas_credito_cabecera c',
            'detalles'  => 'SELECT d.id, d.id_nota_credito AS id_documento, d.descripcion
                            FROM notas_credito_detalle d
                            WHERE d.id_nota_credito = ANY(CAST(:ids AS int[])) ORDER BY d.id',
            'impuestos' => 'SELECT i.id_nota_credito_detalle AS id_detalle, i.codigo_impuesto, i.codigo_porcentaje, i.base_imponible, i.valor
                            FROM notas_credito_detalle d JOIN notas_credito_detalle_impuestos i ON i.id_nota_credito_detalle = d.id
                            WHERE d.id_nota_credito = ANY(CAST(:ids AS int[])) ORDER BY i.id',
        ],
        'nota_debito_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision FROM nota_debito_cabecera c',
            'hijos'     => 'impuestos',
            'detalles'  => 'SELECT i.id_nota_debito AS id_documento, i.codigo_impuesto, i.codigo_porcentaje, i.base_imponible, i.valor
                            FROM nota_debito_impuestos i
                            WHERE i.id_nota_debito = ANY(CAST(:ids AS int[])) ORDER BY i.id',
        ],
        'retencion_compra_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision FROM retencion_compra_cabecera c',
            'hijos'     => 'lineas',
            'detalles'  => 'SELECT d.id_retencion AS id_documento, d.codigo_impuesto, d.codigo_retencion, d.valor_retenido
                            FROM retencion_compra_detalle d
                            WHERE d.id_retencion = ANY(CAST(:ids AS int[])) ORDER BY d.codigo_impuesto, d.codigo_retencion',
        ],
        'retencion_venta_cabecera' => [
            'cabecera'  => 'SELECT c.id, c.id_empresa, c.fecha_emision FROM retencion_venta_cabecera c',
            'hijos'     => 'lineas',
            'detalles'  => 'SELECT d.id_retencion AS id_documento, d.codigo_impuesto, d.codigo_retencion, d.valor_retenido
                            FROM retencion_venta_detalle d
                            WHERE d.id_retencion = ANY(CAST(:ids AS int[])) ORDER BY d.id',
        ],
    ];

    public function __construct()
    {
        parent::__construct('casilleros_declaracion_sri');
    }

    protected function query(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /**
     * Obtiene los IDs de los documentos de un periodo específico.
     */
    public function getDocumentosPeriodo(int $idEmpresa, string $tabla, string $fechaDesde, string $fechaHasta): array
    {

        $estadoFilter = "AND estado = 'autorizado'";
        $fechaCol = 'fecha_emision';
        if ($tabla === 'compras_cabecera') {
            $estadoFilter = "AND COALESCE(deducible, '') = 'declaracion_iva'";
        } elseif ($tabla === 'retencion_venta_cabecera') {
            $estadoFilter = ""; // Estas tablas no tienen columna estado, solo nos guiamos por eliminado
        } elseif ($tabla === 'retencion_compra_cabecera') {
            // Estado en femenino: el CHECK de la tabla solo admite 'autorizada' (así la marca
            // SriEnvioService); con 'autorizado' ninguna retención emitida llegaba al 721-731.
            $estadoFilter = "AND estado = 'autorizada'";
        } elseif ($tabla === 'importaciones_cabecera') {
            // No es comprobante SRI: no tiene fecha_emision, y el crédito solo es real una
            // vez nacionalizada (o cerrada); antes es un borrador sin IVA declarable todavía.
            $fechaCol = 'fecha_nacionalizacion';
            $estadoFilter = "AND estado IN ('registrada', 'nacionalizada', 'cerrada') AND COALESCE(deducible, '') = 'declaracion_iva'";
        }

        $sql = "SELECT id FROM {$tabla} WHERE id_empresa = :emp AND {$fechaCol} BETWEEN :d AND :h {$estadoFilter} AND eliminado = false AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)";
        return $this->query($sql, [':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta])->fetchAll();
    }

    /**
     * Datos de varios documentos a la vez, listos para pasarlos como $data a
     * sincronizarCasilleros() de su servicio (que sin ellos los lee uno por uno).
     *
     * @param int[] $ids
     * @return array<int, array> id del documento => cabecera con sus 'detalles' (cada uno con
     *                           'impuestos'), 'impuestos' (nota de débito) o 'lineas' (retenciones)
     */
    public function getDatosSincronizacion(string $tabla, array $ids): array
    {
        $fuente = self::FUENTES_SINCRONIZACION[$tabla];
        $params = [':ids' => self::arregloIds($ids)];
        $hijos  = $fuente['hijos'] ?? 'detalles';

        $documentos = [];
        $sql = $fuente['cabecera'] . ' WHERE c.id = ANY(CAST(:ids AS int[])) AND c.eliminado = false ORDER BY c.id';
        foreach ($this->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $documentos[(int) $c['id']] = $c + [$hijos => []];
        }

        $impuestos = [];
        if (isset($fuente['impuestos'])) {
            foreach ($this->query($fuente['impuestos'], $params)->fetchAll(\PDO::FETCH_ASSOC) as $i) {
                $impuestos[(int) $i['id_detalle']][] = $i;
            }
        }
        foreach ($this->query($fuente['detalles'], $params)->fetchAll(\PDO::FETCH_ASSOC) as $d) {
            $id = (int) $d['id_documento'];
            if (!isset($documentos[$id])) {
                continue;
            }
            if (isset($fuente['impuestos'])) {
                $d['impuestos'] = $impuestos[(int) $d['id']] ?? [];
            }
            $documentos[$id][$hijos][] = $d;
        }
        return $documentos;
    }

    /** @param int[] $ids */
    private static function arregloIds(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }

    public function iniciarLote(): void
    {
        self::$lote = ['borrar' => [], 'insertar' => [], 'cache' => []];
    }

    /** Descarta lo acumulado y vuelve a la escritura inmediata. Llamar siempre en un finally. */
    public function terminarLote(): void
    {
        self::$lote = null;
    }

    /**
     * Escribe lo acumulado: primero borra los casilleros de todos los documentos del lote y
     * después inserta los nuevos. Los catálogos leídos se conservan para el siguiente lote.
     */
    public function volcarLote(): void
    {
        if (self::$lote === null) {
            return;
        }
        foreach (self::$lote['borrar'] as $idEmpresa => $origenes) {
            foreach ($origenes as $origen => $ids) {
                $this->borrarCasilleros((int) $idEmpresa, (string) $origen, $ids);
            }
        }
        foreach (array_chunk(self::$lote['insertar'], self::FILAS_POR_INSERT) as $filas) {
            $this->insertarFilasCasilleros($filas);
        }
        self::$lote['borrar'] = [];
        self::$lote['insertar'] = [];
    }

    /** Un catálogo: una sola lectura por lote; fuera del lote se lee siempre. */
    private function catalogoLote(string $clave, callable $leer): array
    {
        if (self::$lote === null) {
            return $leer();
        }
        return self::$lote['cache'][$clave] ??= $leer();
    }

    /** Casilleros configurados por la empresa (ver EmpresaRepository::getIvaCasilleros()). */
    public function getConfigCasilleros(int $idEmpresa): array
    {
        return $this->catalogoLote('config_' . $idEmpresa, fn(): array => (new EmpresaRepository())->getIvaCasilleros($idEmpresa));
    }

    /** codigo_ret => id de las retenciones de IVA del catálogo del SRI. */
    public function getMapaRetencionesIva(): array
    {
        return $this->catalogoLote('retenciones_iva', function (): array {
            $mapa = [];
            foreach ($this->query("SELECT id, codigo_ret FROM retenciones_sri WHERE impuesto_ret = 'IVA'")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $mapa[$r['codigo_ret']] = $r['id'];
            }
            return $mapa;
        });
    }

    /**
     * Obtiene facturas autorizadas en un periodo que tienen descuadres 
     * entre lo facturado y lo registrado en casilleros_declaracion_sri.
     */
    public function getDescuadresVentas(int $idEmpresa, string $fechaDesde, string $fechaHasta): array
    {
        // Esta consulta busca facturas autorizadas donde la suma de impuestos de sus detalles
        // no coincide con la suma de valores registrados en casilleros_declaracion_sri.
        // También detecta facturas que no tienen NINGÚN registro en casilleros.
        
        $sql = "WITH impuestos_factura AS (
                    SELECT 
                        v.id AS id_venta,
                        v.establecimiento, v.punto_emision, v.secuencial, v.fecha_emision,
                        COALESCE(SUM(i.base_imponible), 0) AS total_bases_esperadas,
                        COALESCE(SUM(i.valor), 0) AS total_impuestos_esperados,
                        COUNT(i.id) AS num_items_impuestos
                    FROM ventas_cabecera v
                    JOIN ventas_detalle d ON v.id = d.id_venta
                    JOIN ventas_detalle_impuestos i ON d.id = i.id_venta_detalle
                    WHERE v.id_empresa = ? AND v.estado = 'autorizado' 
                      AND v.fecha_emision BETWEEN ? AND ?
                      AND v.eliminado = FALSE
                    GROUP BY v.id
                ),
                casilleros_factura AS (
                    SELECT 
                        id_origen AS id_venta,
                        COALESCE(SUM(valor), 0) AS total_registrado_casilleros
                    FROM casilleros_declaracion_sri
                    WHERE id_empresa = ? AND origen = 'facturas de venta'
                    GROUP BY id_origen
                )
                SELECT 
                    if.*,
                    COALESCE(cf.total_registrado_casilleros, 0) AS total_registrado_casilleros,
                    (if.total_bases_esperadas + if.total_impuestos_esperados) AS total_esperado_total
                FROM impuestos_factura if
                LEFT JOIN casilleros_factura cf ON if.id_venta = cf.id_venta
                WHERE ABS((if.total_bases_esperadas + if.total_impuestos_esperados) - COALESCE(cf.total_registrado_casilleros, 0)) > 0.01
                ORDER BY if.fecha_emision ASC";

        $st = $this->db->prepare($sql);
        $st->execute([$idEmpresa, $fechaDesde, $fechaHasta, $idEmpresa]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Identifica qué tarifas de IVA o códigos de ICE están siendo usados en el periodo
     * pero NO tienen registros en la tabla de declaraciones.
     */
    public function getTarifasSinConfiguracion(int $idEmpresa, string $fechaDesde, string $fechaHasta): array
    {
        $sql = "SELECT DISTINCT i.codigo_impuesto, i.codigo_porcentaje, i.tarifa
                FROM ventas_cabecera v
                JOIN ventas_detalle d ON v.id = d.id_venta
                JOIN ventas_detalle_impuestos i ON d.id = i.id_venta_detalle
                WHERE v.id_empresa = ? AND v.estado = 'autorizado' 
                  AND v.fecha_emision BETWEEN ? AND ?
                  AND v.eliminado = FALSE
                  AND NOT EXISTS (
                      SELECT 1 FROM casilleros_declaracion_sri c
                      WHERE c.id_origen = v.id AND c.origen = 'facturas de venta'
                      -- Esta parte es simplificada, ideally checking specific mapping
                  )
                -- Nota: Esta consulta es orientativa para el auditor";
        // En una implementación más robusta, cruzaríamos con la tabla de mapeo de empresa
        // Pero por ahora buscaremos los que generan descuadre.
        return []; // Placeholder o refinado después
    }
    /**
     * Obtiene el resumen consolidado por casilleros para el periodo. Solo filas del F104: la tabla
     * también guarda las del F103, que reutiliza códigos (402-433, pagos al exterior).
     */
    public function getResumenPorCasilleros(int $idEmpresa, string $fechaDesde, string $fechaHasta): array
    {
        $sql = "SELECT casillero, SUM(valor) as total
                FROM casilleros_declaracion_sri
                WHERE id_empresa = ? AND formulario = '104' AND fecha BETWEEN ? AND ?
                AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)
                GROUP BY casillero
                ORDER BY casillero ASC";
                
        $st = $this->db->prepare($sql);
        $st->execute([$idEmpresa, $fechaDesde, $fechaHasta, $idEmpresa]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }
    /**
     * Notas de crédito de venta autorizadas del período con una tarifa de IVA que la factura que
     * modifican no tiene (p. ej. factura al 0 % y NC como "No objeto"). La NC resta en los
     * casilleros de SU tarifa, así que en ese caso no baja el casillero donde fue la venta.
     *
     * Se compara contra la línea de factura enlazada (notas_credito_detalle.id_venta_detalle)
     * y, si la línea no está enlazada, contra todas las tarifas de la factura. Las NC cuya
     * factura no está en el sistema se omiten: no hay contra qué comparar.
     *
     * @return array<int, array{id_nota_credito:int, nota_credito:string, factura:string,
     *               tarifa_nc:string, tarifas_factura:string, base:float}>
     */
    public function getNotasCreditoTarifaDistinta(int $idEmpresa, string $fechaDesde, string $fechaHasta): array
    {
        $sql = "SELECT nc.id AS id_nota_credito,
                       nc.establecimiento || '-' || nc.punto_emision || '-' || nc.secuencial AS nota_credito,
                       nc.num_doc_modificado AS factura,
                       COALESCE(t_nc.tarifa, 'Código ' || i.codigo_porcentaje) AS tarifa_nc,
                       f.tarifas AS tarifas_factura,
                       SUM(i.base_imponible) AS base
                FROM notas_credito_cabecera nc
                JOIN notas_credito_detalle d ON d.id_nota_credito = nc.id
                JOIN notas_credito_detalle_impuestos i ON i.id_nota_credito_detalle = d.id AND i.codigo_impuesto = '2'
                LEFT JOIN tarifa_iva t_nc ON t_nc.codigo = i.codigo_porcentaje
                JOIN ventas_cabecera v ON v.id_empresa = nc.id_empresa AND v.eliminado = false
                     AND v.establecimiento = split_part(nc.num_doc_modificado, '-', 1)
                     AND v.punto_emision   = split_part(nc.num_doc_modificado, '-', 2)
                     AND ltrim(v.secuencial, '0') = ltrim(split_part(nc.num_doc_modificado, '-', 3), '0')
                CROSS JOIN LATERAL (
                    SELECT array_agg(DISTINCT vi.codigo_porcentaje) AS codigos,
                           string_agg(DISTINCT COALESCE(t.tarifa, 'Código ' || vi.codigo_porcentaje), ', ') AS tarifas
                    FROM ventas_detalle vd
                    JOIN ventas_detalle_impuestos vi ON vi.id_venta_detalle = vd.id AND vi.codigo_impuesto = '2'
                    LEFT JOIN tarifa_iva t ON t.codigo = vi.codigo_porcentaje
                    WHERE vd.id_venta = v.id
                      AND (d.id_venta_detalle IS NULL OR vd.id = d.id_venta_detalle)
                ) f
                WHERE nc.id_empresa = :emp AND nc.estado = 'autorizado' AND nc.eliminado = false
                  AND COALESCE(nc.cod_doc_modificado, '01') = '01'
                  AND nc.fecha_emision BETWEEN :d AND :h
                  AND nc.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :emp)
                  AND f.codigos IS NOT NULL
                  AND NOT (i.codigo_porcentaje = ANY (f.codigos))
                GROUP BY nc.id, nc.establecimiento, nc.punto_emision, nc.secuencial, nc.num_doc_modificado,
                         i.codigo_porcentaje, t_nc.tarifa, f.tarifas
                ORDER BY nc.establecimiento, nc.punto_emision, nc.secuencial";

        return $this->query($sql, [':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta])
            ->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Años con transacciones que alimentan la declaración de IVA, en el ambiente de la empresa:
     * ventas, notas de crédito y de débito, compras, liquidaciones, retenciones (de venta y de
     * compra) e importaciones. Cada fuente usa la misma fecha que la declaración para ubicarla
     * en el período (importaciones: fecha de nacionalización).
     *
     * Cada rama agrupa por separado para que Postgres pueda resolver el DISTINCT de año por
     * tabla antes de unir; el UNION final elimina los repetidos entre fuentes.
     *
     * @return int[] Años de mayor a menor.
     */
    public function getAniosDeclaracion(int $idEmpresa): array
    {
        $fuentes = [
            ['ventas_cabecera',           'fecha_emision'],
            ['notas_credito_cabecera',    'fecha_emision'],
            ['nota_debito_cabecera',      'fecha_emision'],
            ['compras_cabecera',          'fecha_emision'],
            ['liquidaciones_cabecera',    'fecha_emision'],
            ['retencion_venta_cabecera',  'fecha_emision'],
            ['retencion_compra_cabecera', 'fecha_emision'],
            ['importaciones_cabecera',    'fecha_nacionalizacion'],
        ];

        $ramas = [];
        foreach ($fuentes as [$tabla, $campoFecha]) {
            $ramas[] = "SELECT DISTINCT EXTRACT(YEAR FROM {$campoFecha})::int AS anio
                        FROM {$tabla}
                        WHERE id_empresa = :emp AND eliminado = false
                          AND {$campoFecha} IS NOT NULL
                          AND CAST(tipo_ambiente AS VARCHAR) = (SELECT CAST(tipo_ambiente AS VARCHAR) FROM empresas WHERE id = :emp)";
        }

        $sql = "SELECT anio FROM (" . implode("\nUNION\n", $ramas) . ") a ORDER BY anio DESC";

        return array_map('intval', $this->query($sql, [':emp' => $idEmpresa])->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Obtiene todas las etiquetas oficiales y secciones para construir la estructura del PDF.
     */
    public function getEstructuraFormulario(): array
    {
        // Secciones agrupadas: la posición de cada sección la define el menor
        // valor de 'orden' entre sus filas; dentro de la sección manda 'orden'.
        $sql = "SELECT e.*
                FROM sri_casilleros_etiquetas e
                JOIN (
                    SELECT seccion, MIN(orden) AS min_orden
                    FROM sri_casilleros_etiquetas
                    WHERE eliminado = false
                    GROUP BY seccion
                ) s ON s.seccion = e.seccion
                WHERE e.eliminado = false
                ORDER BY s.min_orden ASC, e.seccion ASC, e.orden ASC, e.id ASC";
        return $this->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Limpia los casilleros de un documento específico.
     */
    public function limpiarCasillerosDocumento(int $idEmpresa, string $origen, int $idOrigen): void
    {
        if (self::$lote !== null) {
            self::$lote['borrar'][$idEmpresa][$origen][$idOrigen] = $idOrigen;
            return;
        }
        $this->borrarCasilleros($idEmpresa, $origen, [$idOrigen]);
    }

    /**
     * Limpia los casilleros huérfanos (documentos eliminados o anulados)
     *
     * La retención de compra se autoriza como 'autorizada' (femenino); el resto de documentos,
     * como 'autorizado'. Con el literal equivocado aquí se borran casilleros válidos.
     */
    public function limpiarCasillerosHuerfanos(int $idEmpresa, string $fechaDesde, string $fechaHasta): void
    {
        $sql = "DELETE FROM casilleros_declaracion_sri c
                WHERE c.id_empresa = ? AND c.fecha BETWEEN ? AND ?
                AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)
                AND (
                    (c.origen = 'facturas de venta' AND NOT EXISTS (SELECT 1 FROM ventas_cabecera v WHERE v.id = CAST(c.id_origen AS INTEGER) AND COALESCE(v.eliminado, false) = false AND v.estado = 'autorizado'))
                    OR
                    (c.origen = 'compras' AND NOT EXISTS (SELECT 1 FROM compras_cabecera com WHERE com.id = CAST(c.id_origen AS INTEGER) AND COALESCE(com.eliminado, false) = false AND COALESCE(com.deducible, '') = 'declaracion_iva'))
                    OR
                    (c.origen = 'liquidaciones_compras' AND NOT EXISTS (SELECT 1 FROM liquidaciones_cabecera l WHERE l.id = CAST(c.id_origen AS INTEGER) AND COALESCE(l.eliminado, false) = false AND l.estado = 'autorizado'))
                    OR
                    (c.origen = 'notas_credito' AND NOT EXISTS (SELECT 1 FROM notas_credito_cabecera nc WHERE nc.id = CAST(c.id_origen AS INTEGER) AND COALESCE(nc.eliminado, false) = false AND nc.estado = 'autorizado'))
                    OR
                    (c.origen = 'notas de debito' AND NOT EXISTS (SELECT 1 FROM nota_debito_cabecera nd WHERE nd.id = CAST(c.id_origen AS INTEGER) AND COALESCE(nd.eliminado, false) = false AND nd.estado = 'autorizado'))
                    OR
                    (c.origen = 'retenciones_compras' AND NOT EXISTS (SELECT 1 FROM retencion_compra_cabecera rc WHERE rc.id = CAST(c.id_origen AS INTEGER) AND COALESCE(rc.eliminado, false) = false AND rc.estado = 'autorizada'))
                    OR
                    (c.origen = 'retenciones_ventas' AND NOT EXISTS (SELECT 1 FROM retencion_venta_cabecera rv WHERE rv.id = CAST(c.id_origen AS INTEGER) AND COALESCE(rv.eliminado, false) = false))
                    OR
                    (c.origen = 'importaciones' AND NOT EXISTS (SELECT 1 FROM importaciones_cabecera imp WHERE imp.id = CAST(c.id_origen AS INTEGER) AND COALESCE(imp.eliminado, false) = false AND imp.estado IN ('registrada', 'nacionalizada', 'cerrada') AND COALESCE(imp.deducible, '') = 'declaracion_iva'))
                )";
        $st = $this->db->prepare($sql);
        $st->execute([$idEmpresa, $fechaDesde, $fechaHasta, $idEmpresa]);
    }

    /**
     * Inserta un valor en la tabla de casilleros de declaración.
     */
    public function insertarCasilleroDeclaracion(array $datos): void
    {
        if (self::$lote !== null) {
            self::$lote['insertar'][] = $datos;
            return;
        }
        $this->insertarFilasCasilleros([$datos]);
    }

    private function insertarFilasCasilleros(array $filas): void
    {
        $conOriginal = $this->guardaCasilleroOriginal();
        $fila = '(?, ?, ?, ?, ?, ?, ?, (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)' . ($conOriginal ? ', ?, ?' : '') . ')';
        $sql = 'INSERT INTO casilleros_declaracion_sri (id_empresa, origen, id_origen, fecha, casillero, valor, concepto, tipo_ambiente'
            . ($conOriginal ? ', editado_manualmente, casillero_original' : '') . ')
                VALUES ' . implode(', ', array_fill(0, count($filas), $fila));
        // `concepto` es la descripción del ítem que originó la fila: texto libre y, desde que
        // el nombre del producto admite 300 caracteres, más largo que antes. La columna es
        // `text` en desarrollo pero varchar en bases más viejas, así que se capa al largo real
        // de cada ambiente (caparTexto no toca nada si la columna no tiene límite). `casillero`
        // NO se capa a propósito: un código recortado sería un dato mal declarado, y ahí sí
        // conviene que el error salte.
        $params = [];
        foreach ($filas as $datos) {
            $datos['concepto'] = $this->caparTexto('concepto', $datos['concepto'] ?? null, 'casilleros_declaracion_sri');
            $elegido = $conOriginal ? self::tomarEdicion($datos) : null;
            array_push(
                $params,
                $datos['id_empresa'],
                $datos['origen'],
                $datos['id_origen'],
                $datos['fecha'],
                $elegido ?? $datos['casillero'],
                $datos['valor'],
                $datos['concepto'],
                $datos['id_empresa']
            );
            if ($conOriginal) {
                array_push($params, $elegido !== null ? 'true' : 'false', $elegido !== null ? $datos['casillero'] : null);
            }
        }
        $this->query($sql, $params);
    }

    /**
     * Obtiene los detalles de los documentos para la pestaña de edición de casilleros.
     *
     * Los datos del documento y del tercero se buscan aparte, una consulta por tipo de documento
     * presente en el período: unir las 8 tablas de documentos y sus terceros (16 LEFT JOIN) en una
     * sola consulta obligaba a PostgreSQL a recorrerlas completas, de todas las empresas.
     */
    public function getDetalleDocumentos(int $idEmpresa, string $fechaDesde, string $fechaHasta): array
    {
        $filas = $this->query(
            "SELECT c.id, c.origen, c.id_origen, c.fecha, c.casillero, c.valor, c.editado_manualmente, c.concepto
             FROM casilleros_declaracion_sri c
             WHERE c.id_empresa = ? AND c.formulario = '104' AND c.fecha BETWEEN ? AND ?
               AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)
             ORDER BY c.fecha ASC, c.origen ASC, c.id_origen ASC, c.id ASC",
            [$idEmpresa, $fechaDesde, $fechaHasta, $idEmpresa]
        )->fetchAll(\PDO::FETCH_ASSOC);

        // origen => [tabla, sufijo de las columnas de la serie, tabla del tercero]
        $fuentes = [
            'facturas de venta'     => ['ventas_cabecera', '', 'clientes'],
            'compras'               => ['compras_cabecera', '_prov', 'proveedores'],
            'liquidaciones_compras' => ['liquidaciones_cabecera', '', 'proveedores'],
            'notas_credito'         => ['notas_credito_cabecera', '', 'clientes'],
            'retenciones_compras'   => ['retencion_compra_cabecera', '', 'proveedores'],
            'retenciones_ventas'    => ['retencion_venta_cabecera', '', 'clientes'],
            'notas de debito'       => ['nota_debito_cabecera', '', 'clientes'],
            'importaciones'         => ['importaciones_cabecera', '', 'proveedores'],
        ];

        $ids = [];
        foreach ($filas as $f) {
            $ids[$f['origen']][(int) $f['id_origen']] = (int) $f['id_origen'];
        }

        $documentos = [];
        foreach ($fuentes as $origen => [$tabla, $sufijo, $tablaTercero]) {
            if (empty($ids[$origen])) {
                continue;
            }
            $idTercero = $tablaTercero === 'clientes' ? 'id_cliente' : 'id_proveedor';
            $entidad   = $tablaTercero === 'clientes' ? 't.nombre' : 'COALESCE(t.razon_social, t.nombre_comercial)';
            $documentos[$origen] = $this->query(
                "SELECT d.id, d.establecimiento{$sufijo} AS establecimiento, d.punto_emision{$sufijo} AS punto_emision,
                        d.secuencial{$sufijo} AS secuencial, {$entidad} AS entidad, t.identificacion
                 FROM {$tabla} d
                 LEFT JOIN {$tablaTercero} t ON t.id = d.{$idTercero}
                 WHERE d.id = ANY(CAST(:ids AS int[]))",
                [':ids' => self::arregloIds($ids[$origen])]
            )->fetchAll(\PDO::FETCH_UNIQUE | \PDO::FETCH_ASSOC);
        }

        $sinDocumento = ['establecimiento' => null, 'punto_emision' => null, 'secuencial' => null, 'entidad' => null, 'identificacion' => null];
        foreach ($filas as &$f) {
            $f += $documentos[$f['origen']][(int) $f['id_origen']] ?? $sinDocumento;
        }
        unset($f);
        return $filas;
    }

    /**
     * Cuenta documentos del período según la fuente configurada en la
     * estructura del formulario (filas con fuente_valor de tipo conteo).
     */
    public function getConteoDocumentos(int $idEmpresa, string $fuente, string $fechaDesde, string $fechaHasta): int
    {
        $filtroAmbiente = "AND CAST(tipo_ambiente AS VARCHAR) = (SELECT CAST(tipo_ambiente AS VARCHAR) FROM empresas WHERE id = :emp2)";

        $consultas = [
            'conteo_ventas_emitidas' =>
                "SELECT COUNT(*) FROM ventas_cabecera
                 WHERE id_empresa = :emp AND fecha_emision BETWEEN :d AND :h
                   AND estado = 'autorizado' AND eliminado = false {$filtroAmbiente}",
            'conteo_ventas_anuladas' =>
                "SELECT COUNT(*) FROM ventas_cabecera
                 WHERE id_empresa = :emp AND fecha_emision BETWEEN :d AND :h
                   AND estado = 'anulado' AND eliminado = false {$filtroAmbiente}",
            'conteo_compras_recibidas' =>
                "SELECT COUNT(*) FROM compras_cabecera
                 WHERE id_empresa = :emp AND fecha_emision BETWEEN :d AND :h
                   AND COALESCE(tipo_comprobante, '01') <> '02' AND eliminado = false {$filtroAmbiente}",
            'conteo_notas_venta_recibidas' =>
                "SELECT COUNT(*) FROM compras_cabecera
                 WHERE id_empresa = :emp AND fecha_emision BETWEEN :d AND :h
                   AND tipo_comprobante = '02' AND eliminado = false {$filtroAmbiente}",
            'conteo_liquidaciones_emitidas' =>
                "SELECT COUNT(*) FROM liquidaciones_cabecera
                 WHERE id_empresa = :emp AND fecha_emision BETWEEN :d AND :h
                   AND estado = 'autorizado' AND eliminado = false {$filtroAmbiente}",
        ];

        if (!isset($consultas[$fuente])) {
            return 0;
        }

        try {
            $st = $this->db->prepare($consultas[$fuente]);
            $st->execute([':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta, ':emp2' => $idEmpresa]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Calcula los componentes del IVA a pagar leyendo directamente de cada módulo
     * (no depende de la sincronización de casilleros). Filtra por el ambiente de la empresa.
     *
     *  - iva_ventas:                IVA de facturas de venta AUTORIZADAS (codigo_impuesto = 2) +
     *                                IVA de notas de débito emitidas a clientes AUTORIZADAS (suma, igual que una factura)
     *  - iva_notas_credito:         IVA de notas de crédito de venta AUTORIZADAS (resta del IVA en ventas)
     *  - iva_compras:               IVA de compras deducible='declaracion_iva', excluyendo notas de crédito ('04')
     *  - iva_notas_credito_compra:  IVA de notas de crédito de compra ('04') (resta del crédito tributario)
     *  - retenciones:               IVA que le retuvieron en ventas (retencion_venta_cabecera.total_iva)
     *  - num_ventas:                cantidad de facturas de venta autorizadas en el período
     *
     * @return array{iva_ventas:float,iva_notas_credito:float,iva_compras:float,
     *               iva_notas_credito_compra:float,retenciones:float,num_ventas:int}
     */
    public function getResumenPagoDirecto(int $idEmpresa, string $fechaDesde, string $fechaHasta, string $ambiente): array
    {
        $p = [':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta, ':amb' => $ambiente];

        $ivaVentas = (float) $this->query(
            "SELECT COALESCE(SUM(i.valor), 0)
             FROM ventas_cabecera v
             JOIN ventas_detalle d ON d.id_venta = v.id
             JOIN ventas_detalle_impuestos i ON i.id_venta_detalle = d.id
             WHERE v.id_empresa = :emp AND v.estado = 'autorizado' AND v.eliminado = false
               AND v.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND v.tipo_ambiente = :amb", $p)->fetchColumn();

        $ivaNotasCredito = (float) $this->query(
            "SELECT COALESCE(SUM(i.valor), 0)
             FROM notas_credito_cabecera nc
             JOIN notas_credito_detalle d ON d.id_nota_credito = nc.id
             JOIN notas_credito_detalle_impuestos i ON i.id_nota_credito_detalle = d.id
             WHERE nc.id_empresa = :emp AND nc.estado = 'autorizado' AND nc.eliminado = false
               AND nc.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND nc.tipo_ambiente = :amb", $p)->fetchColumn();

        $ivaCompras = (float) $this->query(
            "SELECT COALESCE(SUM(i.valor), 0)
             FROM compras_cabecera c
             JOIN compras_detalle d ON d.id_compra = c.id
             JOIN compras_detalle_impuestos i ON i.id_compra_detalle = d.id
             WHERE c.id_empresa = :emp AND c.deducible = 'declaracion_iva' AND c.eliminado = false
               AND c.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND c.tipo_ambiente = :amb
               AND COALESCE(c.tipo_comprobante, '01') <> '04'", $p)->fetchColumn();

        // Notas de crédito de compra (tipo_comprobante = '04'): reducen el crédito tributario.
        $ivaNotasCreditoCompra = (float) $this->query(
            "SELECT COALESCE(SUM(i.valor), 0)
             FROM compras_cabecera c
             JOIN compras_detalle d ON d.id_compra = c.id
             JOIN compras_detalle_impuestos i ON i.id_compra_detalle = d.id
             WHERE c.id_empresa = :emp AND c.deducible = 'declaracion_iva' AND c.eliminado = false
               AND c.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND c.tipo_ambiente = :amb
               AND c.tipo_comprobante = '04'", $p)->fetchColumn();

        // Notas de débito emitidas a clientes: aumentan el IVA en ventas (mismo sentido que una factura).
        $ivaNotasDebito = (float) $this->query(
            "SELECT COALESCE(SUM(i.valor), 0)
             FROM nota_debito_cabecera nd
             JOIN nota_debito_impuestos i ON i.id_nota_debito = nd.id
             WHERE nd.id_empresa = :emp AND nd.estado = 'autorizado' AND nd.eliminado = false
               AND nd.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND nd.tipo_ambiente = :amb", $p)->fetchColumn();

        $retenciones = (float) $this->query(
            "SELECT COALESCE(SUM(total_iva), 0)
             FROM retencion_venta_cabecera
             WHERE id_empresa = :emp AND eliminado = false
               AND fecha_emision BETWEEN :d AND :h AND tipo_ambiente = :amb", $p)->fetchColumn();

        // IVA pagado en aduana al nacionalizar importaciones: mismo casillero oficial que las
        // compras (605/615 "adquisiciones E IMPORTACIONES"), por eso se suma directo a iva_compras.
        // Cuenta desde "registrada" en adelante, igual que ImportacionesService::sincronizarCasilleros().
        $ivaImportaciones = (float) $this->query(
            "SELECT COALESCE(SUM(total_iva), 0)
             FROM importaciones_cabecera
             WHERE id_empresa = :emp AND deducible = 'declaracion_iva' AND eliminado = false
               AND estado IN ('registrada', 'nacionalizada', 'cerrada')
               AND fecha_nacionalizacion BETWEEN :d AND :h AND tipo_ambiente = :amb", $p)->fetchColumn();

        $numVentas = (int) $this->query(
            "SELECT COUNT(*)
             FROM ventas_cabecera v
             WHERE v.id_empresa = :emp AND v.estado = 'autorizado' AND v.eliminado = false
               AND v.fecha_emision BETWEEN :d AND :h AND v.tipo_ambiente = :amb", $p)->fetchColumn();

        return [
            'iva_ventas'               => $ivaVentas + $ivaNotasDebito,
            'iva_notas_credito'        => $ivaNotasCredito,
            'iva_compras'              => $ivaCompras + $ivaImportaciones,
            'iva_notas_credito_compra' => $ivaNotasCreditoCompra,
            'retenciones'              => $retenciones,
            'num_ventas'               => $numVentas,
        ];
    }

    /**
     * Total de transferencias gravadas con tarifa distinta de cero del período (base imponible),
     * usado como el total fijo que los casilleros 480 (a contado) + 481 (a crédito) deben sumar,
     * en el régimen de liquidación diferida de IVA por ventas a plazo.
     */
    public function getTotalTransferenciasGravadas(int $idEmpresa, string $fechaDesde, string $fechaHasta, string $ambiente): float
    {
        return (float) $this->query(
            "SELECT COALESCE(SUM(i.base_imponible), 0)
             FROM ventas_cabecera v
             JOIN ventas_detalle d ON d.id_venta = v.id
             JOIN ventas_detalle_impuestos i ON i.id_venta_detalle = d.id
             WHERE v.id_empresa = :emp AND v.estado = 'autorizado' AND v.eliminado = false
               AND v.fecha_emision BETWEEN :d AND :h
               AND i.codigo_impuesto = '2' AND i.codigo_porcentaje <> '0' AND v.tipo_ambiente = :amb",
            [':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta, ':amb' => $ambiente]
        )->fetchColumn();
    }

    /**
     * Parte A CRÉDITO (casillero 481) de las transferencias gravadas con tarifa distinta de
     * cero del período: la base gravada de cada factura autorizada, en la proporción de sus
     * formas de pago (ventas_pagos, las mismas del XML) que tienen un plazo de UN MES O MÁS.
     * Es el criterio del art. 67 de la LRTI: solo el IVA de las ventas con plazo de un mes o
     * más puede liquidarse en el mes siguiente (485 → 483). El plazo se normaliza a días
     * (meses × 30, años × 365, semanas × 7); un plazo menor a 30 días es venta de contado.
     */
    public function getTransferenciasGravadasCredito(int $idEmpresa, string $fechaDesde, string $fechaHasta, string $ambiente): float
    {
        return round((float) $this->query(
            "WITH base AS (
                 SELECT v.id, SUM(i.base_imponible) AS base
                 FROM ventas_cabecera v
                 JOIN ventas_detalle d ON d.id_venta = v.id
                 JOIN ventas_detalle_impuestos i ON i.id_venta_detalle = d.id
                 WHERE v.id_empresa = :emp AND v.estado = 'autorizado' AND v.eliminado = false
                   AND v.fecha_emision BETWEEN :d AND :h
                   AND i.codigo_impuesto = '2' AND i.codigo_porcentaje <> '0' AND v.tipo_ambiente = :amb
                 GROUP BY v.id
             ),
             pagos AS (
                 SELECT p.id_venta,
                        SUM(p.total) AS total,
                        SUM(CASE WHEN COALESCE(p.plazo, 0) * CASE
                                     WHEN lower(COALESCE(p.unidad_tiempo, '')) LIKE 'mes%' THEN 30
                                     WHEN lower(COALESCE(p.unidad_tiempo, '')) LIKE 'a%o%' THEN 365
                                     WHEN lower(COALESCE(p.unidad_tiempo, '')) LIKE 'semana%' THEN 7
                                     ELSE 1 END >= 30
                                 THEN p.total ELSE 0 END) AS credito
                 FROM ventas_pagos p
                 WHERE p.id_venta IN (SELECT id FROM base)
                 GROUP BY p.id_venta
             )
             SELECT COALESCE(SUM(b.base * pg.credito / NULLIF(pg.total, 0)), 0)
             FROM base b
             JOIN pagos pg ON pg.id_venta = b.id",
            [':emp' => $idEmpresa, ':d' => $fechaDesde, ':h' => $fechaHasta, ':amb' => $ambiente]
        )->fetchColumn(), 2);
    }

    public function getMapaTarifasIva(): array
    {
        return $this->catalogoLote('tarifas_iva', function (): array {
            $mapa = [];
            foreach ($this->query('SELECT id, codigo FROM tarifa_iva')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $mapa[(string) $row['codigo']] = (string) $row['id'];
            }
            return $mapa;
        });
    }

    /**
     * Busca la fila de tarifa_iva activa cuyo porcentaje coincide (p. ej. 15).
     * A diferencia de getMapaTarifasIva() (indexado por 'codigo' SRI, no por %),
     * esto resuelve directamente por el porcentaje real de la tarifa.
     */
    public function getTarifaPorPorcentaje(int $porcentaje): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, porcentaje_iva FROM tarifa_iva WHERE porcentaje_iva = :p AND status = 1 ORDER BY id LIMIT 1"
        );
        $stmt->execute([':p' => $porcentaje]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ==========================================================================
    // Declaración guardada (declaracion_iva_cabecera)
    // ==========================================================================

    public function existsDeclaracion(int $idEmpresa, string $tipoAmbiente, string $tipoPeriodo, int $anio, int $periodoValor, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM declaracion_iva_cabecera
                WHERE id_empresa = :emp AND tipo_ambiente = :amb AND tipo_periodo = :tp
                  AND periodo_anio = :anio AND periodo_valor = :periodo AND eliminado = false";
        $params = [':emp' => $idEmpresa, ':amb' => $tipoAmbiente, ':tp' => $tipoPeriodo, ':anio' => $anio, ':periodo' => $periodoValor];
        if ($excludeId !== null) {
            $sql .= " AND id != :exid";
            $params[':exid'] = $excludeId;
        }
        return (int) $this->query($sql, $params)->fetchColumn() > 0;
    }

    public function findDeclaracion(int $idEmpresa, string $tipoAmbiente, string $tipoPeriodo, int $anio, int $periodoValor): ?array
    {
        $sql = "SELECT d.*, u.nombre AS usuario_nombre
                FROM declaracion_iva_cabecera d
                LEFT JOIN usuarios u ON u.id = COALESCE(d.updated_by, d.created_by)
                WHERE d.id_empresa = :emp AND d.tipo_ambiente = :amb AND d.tipo_periodo = :tp
                  AND d.periodo_anio = :anio AND d.periodo_valor = :periodo AND d.eliminado = false
                LIMIT 1";
        $row = $this->query($sql, [':emp' => $idEmpresa, ':amb' => $tipoAmbiente, ':tp' => $tipoPeriodo, ':anio' => $anio, ':periodo' => $periodoValor])->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findDeclaracionById(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT * FROM declaracion_iva_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = false";
        $row = $this->query($sql, [$id, $idEmpresa])->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Trae la declaración del período inmediatamente anterior (para leer su saldo_favor
     * y arrastrarlo al período actual). El período anterior ya se calcula en el Service
     * (mes-1 o semestre-1) y se pasa listo aquí.
     */
    public function getDeclaracionAnterior(int $idEmpresa, string $tipoAmbiente, string $tipoPeriodo, int $anioAnterior, int $periodoValorAnterior): ?array
    {
        return $this->findDeclaracion($idEmpresa, $tipoAmbiente, $tipoPeriodo, $anioAnterior, $periodoValorAnterior);
    }

    public function insertDeclaracion(array $data): int
    {
        $sql = "INSERT INTO declaracion_iva_cabecera (
                    id_empresa, tipo_ambiente, tipo_periodo, periodo_anio, periodo_valor,
                    fecha_desde, fecha_hasta,
                    iva_ventas, notas_credito_venta, credito_tributario_compras, notas_credito_compra,
                    retenciones_iva, credito_anterior_aplicado, iva_a_pagar, total_a_pagar, saldo_favor,
                    credito_anterior_compras, credito_anterior_retenciones,
                    saldo_favor_compras, saldo_favor_retenciones,
                    transferencias_contado, transferencias_credito, mes_pago_credito,
                    liquidacion_diferida_483, liquidacion_diferida_484, liquidacion_diferida_485, liquidacion_diferida_499,
                    valores_casilleros, estado, observaciones, created_by, updated_by
                ) VALUES (
                    :id_empresa, :amb, :tp, :anio, :periodo,
                    :fdesde, :fhasta,
                    :iva_ventas, :nc_venta, :credito_compras, :nc_compra,
                    :retenciones, :credito_ant, :a_pagar, :total_pagar, :saldo_favor,
                    :credito_ant_compras, :credito_ant_retenciones,
                    :saldo_favor_compras, :saldo_favor_retenciones,
                    :transf_contado, :transf_credito, :mes_pago,
                    :liq483, :liq484, :liq485, :liq499,
                    :valores, :estado, :obs, :usr, :usr2
                ) RETURNING id";
        $params = $this->mapDeclaracionParams($data);
        $params[':usr2'] = $params[':usr'];
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    public function updateDeclaracion(int $id, int $idEmpresa, array $data): void
    {
        $sql = "UPDATE declaracion_iva_cabecera SET
                    fecha_desde = :fdesde, fecha_hasta = :fhasta,
                    iva_ventas = :iva_ventas, notas_credito_venta = :nc_venta,
                    credito_tributario_compras = :credito_compras, notas_credito_compra = :nc_compra,
                    retenciones_iva = :retenciones, credito_anterior_aplicado = :credito_ant,
                    iva_a_pagar = :a_pagar, total_a_pagar = :total_pagar, saldo_favor = :saldo_favor,
                    credito_anterior_compras = :credito_ant_compras, credito_anterior_retenciones = :credito_ant_retenciones,
                    saldo_favor_compras = :saldo_favor_compras, saldo_favor_retenciones = :saldo_favor_retenciones,
                    transferencias_contado = :transf_contado, transferencias_credito = :transf_credito, mes_pago_credito = :mes_pago,
                    liquidacion_diferida_483 = :liq483, liquidacion_diferida_484 = :liq484,
                    liquidacion_diferida_485 = :liq485, liquidacion_diferida_499 = :liq499,
                    valores_casilleros = :valores, estado = :estado, observaciones = :obs,
                    updated_by = :usr, updated_at = now()
                WHERE id = :id AND id_empresa = :id_empresa2";
        $params = $this->mapDeclaracionParams($data);
        unset($params[':id_empresa'], $params[':amb'], $params[':tp'], $params[':anio'], $params[':periodo']);
        $params[':id'] = $id;
        $params[':id_empresa2'] = $idEmpresa;
        $this->query($sql, $params);
    }

    private function mapDeclaracionParams(array $data): array
    {
        return [
            ':id_empresa'      => (int) $data['id_empresa'],
            ':amb'             => (string) $data['tipo_ambiente'],
            ':tp'              => (string) $data['tipo_periodo'],
            ':anio'            => (int) $data['periodo_anio'],
            ':periodo'         => (int) $data['periodo_valor'],
            ':fdesde'          => $data['fecha_desde'],
            ':fhasta'          => $data['fecha_hasta'],
            ':iva_ventas'      => (float) $data['iva_ventas'],
            ':nc_venta'        => (float) $data['notas_credito_venta'],
            ':credito_compras' => (float) $data['credito_tributario_compras'],
            ':nc_compra'       => (float) $data['notas_credito_compra'],
            ':retenciones'     => (float) $data['retenciones_iva'],
            ':credito_ant'     => (float) $data['credito_anterior_aplicado'],
            ':a_pagar'         => (float) $data['iva_a_pagar'],
            ':total_pagar'     => (float) ($data['total_a_pagar'] ?? $data['iva_a_pagar']),
            ':saldo_favor'     => (float) $data['saldo_favor'],
            ':credito_ant_compras'     => (float) ($data['credito_anterior_compras'] ?? 0),
            ':credito_ant_retenciones' => (float) ($data['credito_anterior_retenciones'] ?? 0),
            ':saldo_favor_compras'     => (float) ($data['saldo_favor_compras'] ?? 0),
            ':saldo_favor_retenciones' => (float) ($data['saldo_favor_retenciones'] ?? 0),
            ':transf_contado'  => (float) ($data['transferencias_contado'] ?? 0),
            ':transf_credito'  => (float) ($data['transferencias_credito'] ?? 0),
            ':mes_pago'        => (int) ($data['mes_pago_credito'] ?? 0),
            ':liq483'          => (float) ($data['liquidacion_diferida_483'] ?? 0),
            ':liq484'          => (float) ($data['liquidacion_diferida_484'] ?? 0),
            ':liq485'          => (float) ($data['liquidacion_diferida_485'] ?? 0),
            ':liq499'          => (float) ($data['liquidacion_diferida_499'] ?? 0),
            ':valores'         => json_encode($data['valores_casilleros'] ?? [], JSON_UNESCAPED_UNICODE),
            ':estado'          => (string) ($data['estado'] ?? 'guardado'),
            ':obs'             => $data['observaciones'] ?? null,
            ':usr'             => (int) $data['usuario_id'],
        ];
    }

    public function marcarAsiento(int $id, int $idEmpresa, int $idAsiento, int $idUsuario): void
    {
        $sql = "UPDATE declaracion_iva_cabecera
                SET id_asiento = ?, estado = CASE WHEN estado = 'guardado' THEN 'contabilizado' ELSE estado END,
                    updated_by = ?, updated_at = now()
                WHERE id = ? AND id_empresa = ?";
        $this->query($sql, [$idAsiento, $idUsuario, $id, $idEmpresa]);
    }

    /**
     * Igual que marcarAsiento() pero sin tocar el estado de la declaración: se usa cuando el
     * asiento vinculado todavía es un borrador (temporal, sin cuadrar), para que el botón
     * "Generar Asiento" lo encuentre y lo reabra, sin dar por contabilizada la declaración.
     */
    public function vincularAsientoSinEstado(int $id, int $idEmpresa, int $idAsiento, int $idUsuario): void
    {
        $sql = "UPDATE declaracion_iva_cabecera
                SET id_asiento = ?, updated_by = ?, updated_at = now()
                WHERE id = ? AND id_empresa = ?";
        $this->query($sql, [$idAsiento, $idUsuario, $id, $idEmpresa]);
    }

    public function marcarEgreso(int $id, int $idEmpresa, int $idEgreso, int $idUsuario): void
    {
        $sql = "UPDATE declaracion_iva_cabecera
                SET id_egreso = ?, estado = 'pagado', updated_by = ?, updated_at = now()
                WHERE id = ? AND id_empresa = ?";
        $this->query($sql, [$idEgreso, $idUsuario, $id, $idEmpresa]);
    }

    /**
     * Reabre una declaración 'pagado' (cerrada): limpia el asiento/egreso ya anulados por el
     * Service y la regresa a 'guardado' para poder recalcularla. Ver
     * DeclaracionIvaService::reabrirDeclaracion().
     */
    public function reabrir(int $id, int $idEmpresa, int $idUsuario): void
    {
        $sql = "UPDATE declaracion_iva_cabecera
                SET estado = 'guardado', id_asiento = NULL, id_egreso = NULL,
                    updated_by = ?, updated_at = now()
                WHERE id = ? AND id_empresa = ?";
        $this->query($sql, [$idUsuario, $id, $idEmpresa]);
    }
}
