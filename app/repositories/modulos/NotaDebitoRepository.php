<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;
use App\repositories\BaseRepository;
use PDO;

class NotaDebitoRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('nota_debito_cabecera');
    }

    /**
     * Series (establecimiento-puntoEmision) que REALMENTE tienen al menos una
     * nota de débito guardada, para poblar el filtro "Serie" del buscador. A
     * propósito NO usa los puntos de emisión configurados actualmente (esos
     * solo sirven para elegir la serie de un documento NUEVO).
     */
    public function getSeriesDistintas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT establecimiento, punto_emision
                FROM nota_debito_cabecera
                WHERE id_empresa = :id_empresa AND eliminado = false AND establecimiento IS NOT NULL AND establecimiento != ''
                ORDER BY establecimiento, punto_emision";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll();
    }

    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', ?int $idUsuario = null, bool $permitirEliminadas = false): array
    {
        $offset = ($page - 1) * $perPage;
        $params = [':id_empresa' => $idEmpresa];

        $parsed     = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        $textoLibre = $parsed['texto_libre'];
        $filtros    = $parsed['filtros'];

        // estado:eliminada — SOLO el superadministrador ($permitirEliminadas, lo decide el
        // controlador): lista las notas ELIMINADAS para poder restaurarlas. Para el resto el
        // filtro sigue su curso y no encuentra nada (no existe ese estado).
        $soloEliminadas = \App\Helpers\DocumentoEliminadoSri::extraerFiltro($filtros, $permitirEliminadas);
        $condEliminado  = $soloEliminadas ? 'nd.eliminado = TRUE' : 'nd.eliminado = false';
        $where = "WHERE nd.id_empresa = :id_empresa AND {$condEliminado} AND nd.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        // Texto libre: las columnas del listado (número, fecha, cliente, identificación,
        // documento modificado, subtotal, total y usuario) más las observaciones.
        //
        // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar (mismo
        // criterio que Facturas de Venta, Compras y Notas de Crédito):
        //   - Correo y Estado → modal de filtros (decisión anterior).
        //   - Número de autorización y clave de acceso → filtros `autorizacion:` y
        //     `clave:` (17-09-2026). En un comprobante electrónico son el MISMO número de
        //     49 dígitos —fecha, RUC, serie, secuencial y un código numérico aleatorio de
        //     8—, así que al escribir un número de documento caía dentro de la clave de
        //     OTRAS notas por puro azar y el listado devolvía filas sin coincidencia
        //     visible.
        //   - Motivos (las razones del detalle) → pestaña "Detalles" del modal de filtros
        //     (buscarEnDetalles()), que SÍ dice qué línea coincidió; desde el listado la
        //     nota aparecía sin que se viera el motivo. De paso se va la subconsulta
        //     STRING_AGG, que se evaluaba por cada nota de la empresa.
        if ($textoLibre !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    \App\Helpers\SecuencialFormato::sqlNumeroCompleto('nd.establecimiento', 'nd.punto_emision', 'nd.secuencial'), // Nº Nota (canónico)
                    'nd.secuencial',
                    'nd.fecha_emision::text',                                             // Fecha
                    'c.nombre',                                                           // Cliente
                    'c.identificacion',                                                   // Identificación
                    'nd.num_doc_modificado',                                              // Doc. Modificado
                    'nd.total_sin_impuestos::text',                                       // Subtotal
                    'nd.importe_total::text',                                             // Total
                    'u.nombre',                                                           // Usuario
                    // Fuera del listado, pero identifican la nota:
                    'nd.observaciones',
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
                'numero'         => "CONCAT(nd.establecimiento,'-',nd.punto_emision,'-',nd.secuencial)",
                'nro'            => "CONCAT(nd.establecimiento,'-',nd.punto_emision,'-',nd.secuencial)",
                'doc_modificado' => 'nd.num_doc_modificado',
                'usuario'        => 'u.nombre',
                'obs'            => 'nd.observaciones',
                'observacion'    => 'nd.observaciones',
                'autorizacion'   => 'nd.numero_autorizacion',
                'clave'          => 'nd.clave_acceso',
                'clave_acceso'   => 'nd.clave_acceso',
            ],
            'exacto' => [
                'estado' => 'nd.estado',
                // Serie = establecimiento-puntoEmision (ej. "001-001"), tal como se
                // muestra en el selector "Serie" del modal de nota de débito.
                'serie'  => "CONCAT(nd.establecimiento,'-',nd.punto_emision)",
                'estado_correo' => "COALESCE(NULLIF(nd.estado_correo,''),'pendiente')",
                'correo'        => "COALESCE(NULLIF(nd.estado_correo,''),'pendiente')",
                'id_usuario'    => 'nd.id_usuario',
                // asiento:si / asiento:no
                'asiento'       => "CASE WHEN nd.id_asiento_contable IS NULL THEN 'no' ELSE 'si' END",
                // ambiente:1 (pruebas) / ambiente:2 (producción)
                'ambiente'      => 'nd.tipo_ambiente',
            ],
            'fecha' => [
                'fecha'         => 'nd.fecha_emision',
                'fecha_emision' => 'nd.fecha_emision',
                'fecha_autorizacion' => 'nd.fecha_autorizacion',
                'autorizada'         => 'nd.fecha_autorizacion',
                'fecha_sustento'     => 'nd.fecha_emision_docs_sustento',
            ],
            'numerico' => [
                'monto'    => 'nd.importe_total',
                'total'    => 'nd.importe_total',
                'subtotal' => 'nd.total_sin_impuestos',
                // IVA: no es columna, se deduce de los totales.
                'iva'      => '(nd.importe_total - nd.total_sin_impuestos)',
                // Comparación numérica: "298" encuentra "000000298" sin que el
                // usuario tenga que escribir los ceros a la izquierda, y sigue
                // siendo coincidencia EXACTA (el bucket numérico convierte ILIKE
                // en '=', nunca hace substring).
                'secuencial' => 'nd.secuencial::numeric',
            ],
            'existe' => [
                // motivo:texto → alguna razón de la nota contiene el texto
                'motivo' => [
                    'sql'  => 'EXISTS (SELECT 1 FROM nota_debito_motivos ndm2 WHERE ndm2.id_nota_debito = nd.id AND {cond})',
                    'col'  => 'ndm2.razon',
                    'tipo' => 'texto',
                ],
            ],
        ]);

        if ($idUsuario !== null) {
            $where .= " AND nd.id_usuario = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        $sqlCount = "SELECT COUNT(*) FROM nota_debito_cabecera nd
                     LEFT JOIN clientes c ON nd.id_cliente = c.id
                     LEFT JOIN usuarios u ON nd.id_usuario = u.id
                     $where";
        $stCount = $this->db->prepare($sqlCount);
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        $ordenExpr = match ($ordenCol) {
            'cliente_nombre'  => 'c.nombre',
            'cliente_ruc'     => 'c.identificacion',
            'usuario_nombre'  => 'u.nombre',
            'numero'          => 'nd.secuencial',
            'secuencial', 'fecha_emision', 'total_sin_impuestos',
            'importe_total', 'estado', 'estado_correo', 'num_doc_modificado'
                              => "nd.$ordenCol",
            default           => 'nd.fecha_emision',
        };
        $ordenDir = strtoupper($ordenDir) === 'ASC' ? 'ASC' : 'DESC';

        $sql = "SELECT nd.*, c.nombre as cliente_nombre, c.identificacion as cliente_ruc,
                       c.email as cliente_email,
                       u.nombre as usuario_nombre,
                       e.tipo_ambiente, e.tipo_emision"
                . ($soloEliminadas ? ",
                       " . \App\Helpers\DocumentoEliminadoSri::sqlUltimaAccion('nota_debito', 'nd') . " AS sri_ultima_accion" : '') . "
                FROM nota_debito_cabecera nd
                LEFT JOIN clientes c ON nd.id_cliente = c.id
                LEFT JOIN usuarios u ON nd.id_usuario = u.id
                LEFT JOIN empresas e ON e.id = nd.id_empresa
                $where
                ORDER BY $ordenExpr $ordenDir, nd.id DESC" . ($perPage > 0 ? " LIMIT " . (int)$perPage . " OFFSET " . (int)$offset : "");

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        return [
            'total' => $total,
            'rows'  => $rows
        ];
    }

    /** Usuarios que han registrado alguna nota de débito en la empresa (select "Usuario" del modal de filtros). */
    public function getUsuariosConNotas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM nota_debito_cabecera nd
                JOIN usuarios u ON u.id = nd.id_usuario
                WHERE nd.id_empresa = :id_empresa AND nd.eliminado = false
                ORDER BY u.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de las notas de débito (pestaña "Detalles" del modal de
     * filtros): devuelve cada motivo, forma de pago o campo de información adicional
     * que coincide con el texto, junto con la nota a la que pertenece. Mismo alcance
     * que el listado (empresa, no eliminadas, ambiente, registros propios por id_usuario).
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "nd.id_empresa = :id_empresa AND nd.eliminado = false
                      AND nd.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        if ($idUsuario !== null) {
            $whereBase .= " AND nd.id_usuario = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        $condMot = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['m.razon', 'm.valor::text'],
            $q, $params, 'mt'
        );
        $condPago = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['fp.nombre', 'p.forma_pago', 'p.total::text', 'p.plazo::text', 'p.unidad_tiempo'],
            $q, $params, 'pg'
        );
        $condAdic = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['a.nombre', 'a.valor'],
            $q, $params, 'ad'
        );
        if ($condMot === '' || $condPago === '' || $condAdic === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT nd.id, CONCAT(nd.establecimiento,'-',nd.punto_emision,'-',nd.secuencial) AS numero,
                           nd.fecha_emision, nd.estado, nd.num_doc_modificado, c.nombre AS cliente
                    FROM nota_debito_cabecera nd
                    LEFT JOIN clientes c ON c.id = nd.id_cliente
                    WHERE $whereBase
                )
                SELECT * FROM (
                    SELECT 'MOTIVO' AS origen,
                           NULL AS tipo,
                           m.razon AS descripcion,
                           m.valor AS monto,
                           b.id AS id_nota, b.numero, b.fecha_emision, b.estado, b.num_doc_modificado, b.cliente
                    FROM nota_debito_motivos m
                    JOIN base b ON b.id = m.id_nota_debito
                    WHERE $condMot
                    UNION ALL
                    SELECT 'PAGO' AS origen,
                           COALESCE(fp.nombre, p.forma_pago) AS tipo,
                           NULLIF(CONCAT_WS(' ', p.plazo::text, p.unidad_tiempo), '') AS descripcion,
                           p.total AS monto,
                           b.id AS id_nota, b.numero, b.fecha_emision, b.estado, b.num_doc_modificado, b.cliente
                    FROM nota_debito_pagos p
                    JOIN base b ON b.id = p.id_nota_debito
                    LEFT JOIN formas_pago_sri fp ON fp.codigo = p.forma_pago
                    WHERE $condPago
                    UNION ALL
                    SELECT 'ADICIONAL' AS origen,
                           a.nombre AS tipo,
                           a.valor AS descripcion,
                           NULL AS monto,
                           b.id AS id_nota, b.numero, b.fecha_emision, b.estado, b.num_doc_modificado, b.cliente
                    FROM nota_debito_adicional a
                    JOIN base b ON b.id = a.id_nota_debito
                    WHERE $condAdic
                ) x
                ORDER BY x.fecha_emision DESC, x.id_nota DESC, x.origen
                LIMIT $limit";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Notas de débito del rango de fechas para exportación masiva (Descargas Masivas).
     * Sin paginar; el llamador (DescargaMasivaService) valida el límite de cantidad.
     */
    public function getParaDescargaMasiva(int $idEmpresa, ?string $fechaDesde, ?string $fechaHasta, ?int $numeroDesde, ?int $numeroHasta, ?int $idUsuarioFiltro, ?int $idTercero = null): array
    {
        $params = [':id_empresa' => $idEmpresa];
        $where = "WHERE nd.id_empresa = :id_empresa AND nd.eliminado = false
                   AND nd.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                   " . $this->condicionRangoDescargaMasiva('nd.', $fechaDesde, $fechaHasta, $numeroDesde, $numeroHasta, $params);
        $where .= $this->condicionTerceroDescargaMasiva('nd.id_cliente', $idTercero, $params);
        if ($idUsuarioFiltro !== null) {
            $where .= ' AND nd.id_usuario = :id_usuario_filtro';
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $sql = "SELECT nd.id, nd.establecimiento, nd.punto_emision, nd.secuencial, nd.fecha_emision, nd.estado
                FROM nota_debito_cabecera nd
                $where
                ORDER BY nd.fecha_emision ASC, nd.id ASC";
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPorId(int $id): ?array
    {
        $sql = "SELECT nd.*, c.nombre as cliente_nombre, c.identificacion as cliente_ruc,
                       c.direccion as cliente_direccion, c.telefono as cliente_telefono,
                       c.email as cliente_email, c.tipo_id as cliente_tipo_id
                FROM nota_debito_cabecera nd
                LEFT JOIN clientes c ON nd.id_cliente = c.id
                WHERE nd.id = ? AND nd.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function getMotivos(int $idND): array
    {
        $sql = "SELECT * FROM nota_debito_motivos WHERE id_nota_debito = ? ORDER BY id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
        return $st->fetchAll();
    }

    public function getImpuestos(int $idND): array
    {
        $sql = "SELECT * FROM nota_debito_impuestos WHERE id_nota_debito = ? ORDER BY id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
        return $st->fetchAll();
    }

    public function getPagos(int $idND): array
    {
        $sql = "SELECT * FROM nota_debito_pagos WHERE id_nota_debito = ? ORDER BY id ASC";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
        return $st->fetchAll();
    }

    // ── Información adicional ──────────────────────────────────────────────────

    public function getInfoAdicional(int $idND): array
    {
        try {
            $sql = "SELECT * FROM nota_debito_adicional WHERE id_nota_debito = ? ORDER BY id ASC";
            $st = $this->db->prepare($sql);
            $st->execute([$idND]);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function insertInfoAdicional(array $data): void
    {
        $sql = "INSERT INTO nota_debito_adicional (id_nota_debito, nombre, valor) VALUES (?, ?, ?)";
        $st = $this->db->prepare($sql);
        $st->execute([$data['id_nota_debito'], $data['nombre'], $data['valor']]);
    }

    public function deleteInfoAdicional(int $idND): void
    {
        $st = $this->db->prepare("DELETE FROM nota_debito_adicional WHERE id_nota_debito = ?");
        $st->execute([$idND]);
    }

    public function updateAsientoContable(int $idNotaDebito, int $idAsiento): void
    {
        $st = $this->db->prepare("UPDATE nota_debito_cabecera SET id_asiento_contable = ? WHERE id = ?");
        $st->execute([$idAsiento, $idNotaDebito]);
    }

    public function insertCabecera(array $data): int
    {
        $sql = "INSERT INTO nota_debito_cabecera (
                    id_empresa, id_establecimiento, id_punto_emision, id_cliente, id_usuario,
                    fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso,
                    cod_doc_modificado, num_doc_modificado, fecha_emision_docs_sustento,
                    total_sin_impuestos, importe_total, estado, observaciones,
                    created_by, updated_by, tipo_ambiente
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                ) RETURNING id";

        $st = $this->db->prepare($sql);
        $st->execute([
            $data['id_empresa'],
            $data['id_establecimiento'],
            $data['id_punto_emision'],
            $data['id_cliente'],
            $data['id_usuario'],
            $data['fecha_emision'],
            $data['establecimiento'],
            $data['punto_emision'],
            $data['secuencial'],
            $data['clave_acceso'] ?? null,
            $data['cod_doc_modificado'] ?? '01',
            $data['num_doc_modificado'],
            $data['fecha_emision_docs_sustento'],
            $data['total_sin_impuestos'],
            $data['importe_total'],
            $data['estado'] ?? 'borrador',
            $data['observaciones'] ?? null,
            $data['id_usuario'],
            $data['id_usuario'],
            $data['tipo_ambiente'] ?? '1'
        ]);

        return (int) $st->fetchColumn();
    }

    public function updateCabecera(int $id, array $data): void
    {
        $sql = "UPDATE nota_debito_cabecera SET
                    id_establecimiento = ?, id_punto_emision = ?, id_cliente = ?,
                    fecha_emision = ?, establecimiento = ?, punto_emision = ?, secuencial = ?,
                    cod_doc_modificado = ?, num_doc_modificado = ?, fecha_emision_docs_sustento = ?,
                    total_sin_impuestos = ?, importe_total = ?,
                    observaciones = ?, updated_at = CURRENT_TIMESTAMP, updated_by = ?
                WHERE id = ?";

        $st = $this->db->prepare($sql);
        $st->execute([
            $data['id_establecimiento'],
            $data['id_punto_emision'],
            $data['id_cliente'],
            $data['fecha_emision'],
            $data['establecimiento'],
            $data['punto_emision'],
            $data['secuencial'],
            $data['cod_doc_modificado'] ?? '01',
            $data['num_doc_modificado'],
            $data['fecha_emision_docs_sustento'],
            $data['total_sin_impuestos'],
            $data['importe_total'],
            $data['observaciones'] ?? null,
            $data['id_usuario'],
            $id
        ]);
    }

    public function insertMotivo(array $data): void
    {
        $sql = "INSERT INTO nota_debito_motivos (
                    id_nota_debito, razon, valor
                ) VALUES (?, ?, ?)";

        $st = $this->db->prepare($sql);
        $st->execute([
            $data['id_nota_debito'],
            $data['razon'],
            $data['valor']
        ]);
    }

    public function deleteMotivos(int $idND): void
    {
        $sql = "DELETE FROM nota_debito_motivos WHERE id_nota_debito = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
    }

    public function insertImpuesto(array $data): void
    {
        $sql = "INSERT INTO nota_debito_impuestos (
                    id_nota_debito, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor
                ) VALUES (?, ?, ?, ?, ?, ?)";

        $st = $this->db->prepare($sql);
        $st->execute([
            $data['id_nota_debito'],
            $data['codigo_impuesto'],
            $data['codigo_porcentaje'],
            $data['tarifa'],
            $data['base_imponible'],
            $data['valor']
        ]);
    }

    public function deleteImpuestos(int $idND): void
    {
        $sql = "DELETE FROM nota_debito_impuestos WHERE id_nota_debito = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
    }

    public function insertPago(array $data): void
    {
        $sql = "INSERT INTO nota_debito_pagos (
                    id_nota_debito, forma_pago, total, plazo, unidad_tiempo
                ) VALUES (?, ?, ?, ?, ?)";

        $st = $this->db->prepare($sql);
        $st->execute([
            $data['id_nota_debito'],
            $data['forma_pago'],
            $data['total'],
            $data['plazo'] ?? 0,
            $data['unidad_tiempo'] ?? 'dias'
        ]);
    }

    public function deletePagos(int $idND): void
    {
        $sql = "DELETE FROM nota_debito_pagos WHERE id_nota_debito = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$idND]);
    }

    public function getFormasPago(): array
    {
        $sql = "SELECT * FROM formas_pago_sri WHERE status = 1 ORDER BY nombre ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTarifasIva(): array
    {
        $sql = "SELECT * FROM tarifa_iva ORDER BY status DESC, porcentaje_iva ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateEstado(int $id, string $estado): void
    {
        $sql = "UPDATE nota_debito_cabecera SET estado = ? WHERE id = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$estado, $id]);
    }

    public function updateAutorizacion(int $id, string $numero, string $fecha): void
    {
        $sql = "UPDATE nota_debito_cabecera SET numero_autorizacion = ?, fecha_autorizacion = ?, estado = 'autorizado' WHERE id = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$numero, $fecha, $id]);
    }

    public function eliminarLogico(int $id, int $idUsuario): void
    {
        $sql = "UPDATE nota_debito_cabecera SET eliminado = true, deleted_at = CURRENT_TIMESTAMP, deleted_by = ? WHERE id = ?";
        $st = $this->db->prepare($sql);
        $st->execute([$idUsuario, $id]);
    }

    public function getPorDocumentoModificado(string $numeroFactura, int $idEmpresa): array
    {
        $sql = "SELECT nd.*, u.nombre as usuario_nombre
                FROM nota_debito_cabecera nd
                LEFT JOIN usuarios u ON nd.id_usuario = u.id
                WHERE nd.num_doc_modificado = ?
                  AND nd.id_empresa = ?
                  AND nd.eliminado = false
                ORDER BY nd.fecha_emision DESC";
        $st = $this->db->prepare($sql);
        $st->execute([$numeroFactura, $idEmpresa]);
        return $st->fetchAll();
    }

    public function getSumaImporteNotasDebito(string $numeroFactura, int $idEmpresa, ?int $exceptoId = null): float
    {
        $sql = "SELECT SUM(importe_total) FROM nota_debito_cabecera
                WHERE num_doc_modificado = ?
                  AND id_empresa = ?
                  AND eliminado = false
                  AND estado != 'anulado'";
        $params = [$numeroFactura, $idEmpresa];
        if ($exceptoId !== null) {
            $sql .= " AND id != ?";
            $params[] = $exceptoId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return (float) $st->fetchColumn();
    }

    // ── XML en base de datos ──────────────────────────────────────────────────

    public function updateDetalleXml(int $id, string $xml): void
    {
        $st = $this->db->prepare(
            "UPDATE nota_debito_cabecera SET detalle_xml = ?, updated_at = NOW() WHERE id = ?"
        );
        $st->execute([$xml, $id]);
    }

    /**
     * Número y fecha de autorización de un comprobante registrado desde su XML (descarga del
     * SRI, carga de XML o ingreso manual), tomados del sobre de autorización. No cambia el estado.
     */
    public function actualizarAutorizacionImportada(int $id, int $idEmpresa, string $numero, ?string $fecha): void
    {
        $st = $this->db->prepare(
            "UPDATE nota_debito_cabecera
                SET numero_autorizacion = :numero,
                    fecha_autorizacion  = COALESCE(:fecha, fecha_autorizacion)
              WHERE id = :id AND id_empresa = :id_empresa"
        );
        $st->execute([':numero' => $numero, ':fecha' => $fecha, ':id' => $id, ':id_empresa' => $idEmpresa]);
    }
}
