<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\AbonosVentaSql;
use App\repositories\BaseRepository;
use App\Traits\ExpansionTerceroTrait;
use PDO;

/**
 * Estado de cuenta (kardex) cronológico de un cliente o proveedor: une todos
 * los documentos que cargan saldo (facturas/compras, recibos, ND, saldo
 * inicial) con todos los movimientos que abonan (cobros/pagos, retenciones,
 * NC) y calcula el saldo corriendo.
 *
 * Regla de enlace (misma que Cuentas por Cobrar / Cuentas por Pagar): cada
 * ABONO se atribuye al tercero **del documento que cancela** (la factura que
 * cobra el ingreso, la venta a la que aplica la retención o la NC, la compra
 * que paga el egreso…) y solo si no hay documento enlazado se usa el tercero
 * escrito en el propio abono. Antes se filtraba solo por `id_cliente` /
 * `id_proveedor` del abono, lo que dejaba fuera cobros a saldos iniciales,
 * ingresos registrados con otro cliente, retenciones/NC sin cliente, etc., y
 * el saldo no cuadraba con CxC/CxP.
 *
 * Ambiente: los documentos que generan deuda se limitan al `tipo_ambiente`
 * actual de la empresa (igual que CxC/CxP); los abonos electrónicos (NC, ND,
 * retenciones) toleran `tipo_ambiente` NULL (legacy) para no perderlos.
 *
 * Sin ATTR_EMULATE_PREPARES, cada ocurrencia de un mismo valor en el UNION
 * ALL necesita su propio nombre de parámetro (ver SoporteChatRepository).
 * La única interpolación directa es el ambiente ('1' | '2'), validado.
 */
class ReporteCarteraRepository extends BaseRepository
{
    use ExpansionTerceroTrait;

    public function __construct()
    {
        parent::__construct('ventas_cabecera');
    }

    // ─────────────────────────────────────────────────────────────────────
    // REGISTROS PROPIOS (§6)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * De los terceros recibidos, deja solo aquellos con AL MENOS UN documento
     * registrado por $idUsuario. Es el filtro de registros propios de este
     * reporte: quien no tiene acceso total solo consulta el estado de cuenta de
     * los clientes/proveedores con los que él trabajó.
     *
     * El estado de cuenta en sí NO se filtra por creador a propósito: es el saldo
     * del tercero y debe cuadrar con Cuentas por Cobrar/Pagar y con lo que se le
     * envía al cliente por correo; mostrar solo "los movimientos que yo registré"
     * daría un saldo que no existe.
     *
     * Cada fuente usa la columna de creador de su módulo de origen (ventas y
     * recibos `id_usuario`; compras, importaciones y saldos iniciales `created_by`;
     * liquidaciones `id_usuario`). Los ids van casteados a int e interpolados: sin
     * ATTR_EMULATE_PREPARES cada ocurrencia necesitaría su propio parámetro.
     *
     * @param  int[] $ids
     * @return int[] los mismos ids, en su orden, menos los ajenos
     */
    public function filtrarEntidadesConDocumentosDe(int $idEmpresa, string $tipo, array $ids, int $idUsuario): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || $idUsuario <= 0) {
            return $ids;
        }
        $in = implode(',', $ids);

        if (strtoupper($tipo) === 'PROVEEDOR') {
            $sql = "SELECT id_proveedor AS id FROM compras_cabecera
                     WHERE id_empresa = :e1 AND eliminado = false AND created_by = :u1 AND id_proveedor IN ({$in})
                     UNION
                    SELECT id_proveedor FROM liquidaciones_cabecera
                     WHERE id_empresa = :e2 AND eliminado = false AND id_usuario = :u2 AND id_proveedor IN ({$in})
                     UNION
                    SELECT fe.id_proveedor FROM importaciones_factura_exterior fe
                      JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                     WHERE ic.id_empresa = :e3 AND fe.eliminado = false AND fe.created_by = :u3 AND fe.id_proveedor IN ({$in})
                     UNION
                    SELECT id_proveedor FROM saldos_iniciales_cxp
                     WHERE id_empresa = :e4 AND eliminado = false AND created_by = :u4 AND id_proveedor IN ({$in})";
            $params = [':e1' => $idEmpresa, ':e2' => $idEmpresa, ':e3' => $idEmpresa, ':e4' => $idEmpresa,
                       ':u1' => $idUsuario, ':u2' => $idUsuario, ':u3' => $idUsuario, ':u4' => $idUsuario];
        } else {
            $sql = "SELECT id_cliente AS id FROM ventas_cabecera
                     WHERE id_empresa = :e1 AND eliminado = false AND id_usuario = :u1 AND id_cliente IN ({$in})
                     UNION
                    SELECT id_cliente FROM recibos_venta_cabecera
                     WHERE id_empresa = :e2 AND eliminado = false AND id_usuario = :u2 AND id_cliente IN ({$in})
                     UNION
                    SELECT id_cliente FROM saldos_iniciales_cxc
                     WHERE id_empresa = :e3 AND eliminado = false AND created_by = :u3 AND id_cliente IN ({$in})";
            $params = [':e1' => $idEmpresa, ':e2' => $idEmpresa, ':e3' => $idEmpresa,
                       ':u1' => $idUsuario, ':u2' => $idUsuario, ':u3' => $idUsuario];
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $permitidos = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));

        return array_values(array_filter($ids, static fn (int $id): bool => isset($permitidos[$id])));
    }

    // ─────────────────────────────────────────────────────────────────────
    // DATOS DE LA ENTIDAD
    // ─────────────────────────────────────────────────────────────────────

    public function getClientePorId(int $idEmpresa, int $idCliente): ?array
    {
        $sql = "SELECT id, nombre, identificacion, COALESCE(email,'') AS email, COALESCE(telefono,'') AS telefono
                FROM clientes
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idCliente, ':id_empresa' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getProveedorPorId(int $idEmpresa, int $idProveedor): ?array
    {
        $sql = "SELECT id, razon_social AS nombre, identificacion, COALESCE(email,'') AS email, COALESCE(telefono,'') AS telefono
                FROM proveedores
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idProveedor, ':id_empresa' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ─────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Ambiente de los documentos del reporte: siempre PRODUCCIÓN ('2'), sin importar el
     * ambiente actual de la empresa (regla de reportes, ver App\Helpers\AmbienteReporte).
     */
    private function ambienteEmpresa(int $idEmpresa): string
    {
        return \App\Helpers\AmbienteReporte::PRODUCCION;
    }

    /**
     * Fragmento de fecha; cada subquery del UNION usa su propio sufijo de
     * parámetro (no se puede repetir un :nombre en PDO sin EMULATE_PREPARES).
     */
    private function fechaWhere(string $col, string $suffix, ?string $fechaDesde, ?string $fechaHasta, array &$params): string
    {
        $sql = '';
        if ($fechaDesde) {
            $sql .= " AND {$col} >= :fd_{$suffix}";
            $params[":fd_{$suffix}"] = $fechaDesde;
        }
        if ($fechaHasta) {
            $sql .= " AND {$col} <= :fh_{$suffix}";
            $params[":fh_{$suffix}"] = $fechaHasta;
        }
        return $sql;
    }

    /**
     * Filtro de entidad para una rama del UNION. Con $idEntidad, restringe a
     * ese tercero; sin él (modo "Todos"), no filtra y la expresión se expone
     * como columna id_entidad para agrupar.
     */
    /**
     * Filtro por entidad de una rama del UNION. Acepta un id o VARIOS: el mismo tercero
     * puede tener dos fichas —una con la cédula y otra con el RUC, que es esa cédula +
     * '001'—, y su estado de cuenta debe salir en uno solo, no partido en dos.
     * `null` = todas las entidades (el agregado de "Todos").
     */
    private function entidadWhere(string $expr, string $suffix, int|array|null $idEntidad, array &$params): string
    {
        if ($idEntidad === null) {
            return " AND {$expr} IS NOT NULL";
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idEntidad))));
        if (!$ids) {
            return " AND FALSE";
        }
        if (count($ids) === 1) {
            $params[":ent_{$suffix}"] = $ids[0];
            return " AND {$expr} = :ent_{$suffix}";
        }
        // Un placeholder por id y por rama: PDO-pgsql no admite repetir un nombre.
        $ph = [];
        foreach ($ids as $i => $id) {
            $k = ":ent_{$suffix}_{$i}";
            $ph[] = $k;
            $params[$k] = $id;
        }
        return " AND {$expr} IN (" . implode(',', $ph) . ")";
    }

    /**
     * Filtro por número de documento para una rama del UNION. Cada entrada de
     * $exprs identifica el documento del movimiento: el propio número en los
     * cargos, el número del documento cancelado en los abonos. Una entrada
     * string se compara normalizada (AbonosVentaSql::normalizar, 15 dígitos);
     * una entrada array ['sql' => '... {k} ...', 'raw' => bool] es SQL propio
     * donde {k} se sustituye por el placeholder (raw = comparar el texto tal
     * cual, p. ej. facturas del exterior con números libres). Sin $documento
     * no filtra. Los placeholders llevan sufijo propio por rama.
     */
    private function documentoWhere(array $exprs, string $suffix, ?string $documento, array &$params): string
    {
        $documento = trim((string) $documento);
        if ($documento === '') {
            return '';
        }
        $norm  = AbonosVentaSql::normalizarValor($documento);
        $conds = [];
        foreach (array_values($exprs) as $i => $e) {
            $k = ":doc_{$suffix}_{$i}";
            if (is_string($e)) {
                $conds[]    = AbonosVentaSql::normalizar($e) . " = {$k}";
                $params[$k] = $norm;
                continue;
            }
            $conds[]    = str_replace('{k}', $k, (string) $e['sql']);
            $params[$k] = !empty($e['raw']) ? $documento : $norm;
        }
        return ' AND (' . implode(' OR ', $conds) . ')';
    }

    /**
     * Filtro por vendedor para una rama del UNION: $expr es el vendedor del documento
     * (factura o recibo) del cargo, o el del documento que cancela el abono. Sin
     * vendedor no filtra. Una rama sin vendedor posible (saldos iniciales) pasa $expr
     * null y queda fuera mientras haya un vendedor elegido.
     */
    private function vendedorWhere(?string $expr, string $suffix, ?int $idVendedor, array &$params): string
    {
        if (!$idVendedor) {
            return '';
        }
        if ($expr === null) {
            return ' AND false';
        }
        $k = ":vend_{$suffix}";
        $params[$k] = $idVendedor;
        return " AND {$expr} = {$k}";
    }

    /**
     * CTE de apoyo del kardex de clientes (se anteponen a la consulta que usa
     * unionCliente()).
     *
     * ventas_numeradas: las ventas del ambiente actual con su número ya armado y su
     * versión de solo dígitos.
     * retenciones_cliente: el cliente de cada retención que no apunta a una venta
     * (id_venta IS NULL), resuelto por el número del documento sustento.
     *
     * POR QUÉ EXISTEN: las notas de crédito/débito y esas retenciones se enlazan con su
     * factura por el NÚMERO escrito en el documento, y eso se hacía con un LATERAL que
     * recalculaba el número (CONCAT / regexp_replace, que no pueden usar índice) para
     * TODAS las ventas, una vez por cada nota o retención. El costo crecía como
     * ventas × documentos: medido con datos sintéticos, 20.000 ventas y 2.000
     * retenciones tardaban 83 s solo en esa rama (y 23 s la de notas). Calculando el
     * número una sola vez aquí, el mismo cruce baja a ~0,1 s.
     *
     * Una sola fila por número (DISTINCT ON): cada LATERAL tomaba una venta con LIMIT 1,
     * así que un número repetido no debe multiplicar la fila de la nota.
     */
    private function ctesCliente(int $idEmpresa, array &$params): string
    {
        $amb = $this->ambienteEmpresa($idEmpresa);
        $params[':emp_vnum']   = $idEmpresa;
        $params[':emp_retcli'] = $idEmpresa;

        // COALESCE + || reproduce lo que hacía CONCAT(), que ignora los NULL
        $numero = "COALESCE(vc.establecimiento, '') || '-' || COALESCE(vc.punto_emision, '') || '-' || COALESCE(vc.secuencial, '')";

        return "ventas_numeradas AS MATERIALIZED (
                    SELECT DISTINCT ON (numero) numero, numero_norm, id_cliente, id, id_vendedor
                    FROM (
                        SELECT {$numero} AS numero,
                               regexp_replace({$numero}, '[^0-9]', '', 'g') AS numero_norm,
                               vc.id_cliente, vc.id, vc.id_vendedor
                        FROM ventas_cabecera vc
                        WHERE vc.id_empresa = :emp_vnum AND vc.eliminado = false
                          AND vc.tipo_ambiente = '{$amb}'
                    ) vn
                    ORDER BY numero, id
                ),
                retenciones_cliente AS MATERIALIZED (
                    SELECT DISTINCT ON (rd.id_retencion) rd.id_retencion, vnr.id_cliente, vnr.id_vendedor
                    FROM retencion_venta_cabecera rc
                    JOIN retencion_venta_detalle rd ON rd.id_retencion = rc.id
                    JOIN ventas_numeradas vnr
                      ON vnr.numero_norm = regexp_replace(COALESCE(rd.num_doc_sustento, ''), '[^0-9]', '', 'g')
                    WHERE rc.id_empresa = :emp_retcli AND rc.eliminado = false
                      AND rc.id_venta IS NULL AND COALESCE(rd.num_doc_sustento, '') <> ''
                    ORDER BY rd.id_retencion, rd.id
                )";
    }

    private function sumarSaldo(array $movs): float
    {
        $saldo = 0.0;
        foreach ($movs as $m) {
            $saldo += ((int) $m['signo']) * (float) $m['monto'];
        }
        return $saldo;
    }

    // ─────────────────────────────────────────────────────────────────────
    // CLIENTE (CxC)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Cuerpo UNION ALL de los movimientos de cartera de clientes. Cada rama
     * expone: fecha, tipo_movimiento, signo, origen, numero_documento,
     * detalle, monto, id_orden, id_entidad (cliente al que se atribuye).
     */
    private function unionCliente(int $idEmpresa, int|array|null $idCliente, ?string $fechaDesde, ?string $fechaHasta, array &$params, ?string $documento = null, ?int $idVendedor = null): string
    {
        $amb = $this->ambienteEmpresa($idEmpresa);

        $fVenta  = $this->fechaWhere('v.fecha_emision', 'v',  $fechaDesde, $fechaHasta, $params);
        $fRecibo = $this->fechaWhere('v.fecha_emision', 'rv', $fechaDesde, $fechaHasta, $params);
        $fNd     = $this->fechaWhere('nd.fecha_emision', 'nd', $fechaDesde, $fechaHasta, $params);
        $fSi     = $this->fechaWhere('s.fecha_emision', 'si', $fechaDesde, $fechaHasta, $params);
        $fIc     = $this->fechaWhere('ic.fecha_emision', 'ic', $fechaDesde, $fechaHasta, $params);
        $fR      = $this->fechaWhere('r.fecha_emision', 'r',  $fechaDesde, $fechaHasta, $params);
        $fNc     = $this->fechaWhere('nc.fecha_emision', 'nc', $fechaDesde, $fechaHasta, $params);

        // Expresión del cliente atribuido en cada rama (documento → abono).
        $eVenta  = 'v.id_cliente';
        $eRecibo = 'v.id_cliente';
        $eNd     = 'COALESCE(vm.id_cliente, nd.id_cliente)';
        $eSi     = 's.id_cliente';
        $eIc     = 'COALESCE(vf.id_cliente, rv.id_cliente, si.id_cliente, ic.id_cliente)';
        $eR      = 'COALESCE(v.id_cliente, vs.id_cliente, r.id_cliente)';
        $eNc     = 'COALESCE(vm.id_cliente, nc.id_cliente)';

        $wVenta  = $this->entidadWhere($eVenta,  'v',  $idCliente, $params);
        $wRecibo = $this->entidadWhere($eRecibo, 'rv', $idCliente, $params);
        $wNd     = $this->entidadWhere($eNd,     'nd', $idCliente, $params);
        $wSi     = $this->entidadWhere($eSi,     'si', $idCliente, $params);
        $wIc     = $this->entidadWhere($eIc,     'ic', $idCliente, $params);
        $wR      = $this->entidadWhere($eR,      'r',  $idCliente, $params);
        $wNc     = $this->entidadWhere($eNc,     'nc', $idCliente, $params);

        // Filtro por documento: el número del cargo, o el del documento que
        // cancela cada abono (mismo enlace que la atribución del cliente).
        $numV    = "v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial";
        $dVenta  = $this->documentoWhere([$numV], 'v',  $documento, $params);
        $dRecibo = $this->documentoWhere([$numV], 'rv', $documento, $params);
        $dNd     = $this->documentoWhere(['nd.num_doc_modificado'], 'nd', $documento, $params);
        $dSi     = $this->documentoWhere(['s.nro_documento'], 'si', $documento, $params);
        $dIc     = $this->documentoWhere([
            "vf.establecimiento || '-' || vf.punto_emision || '-' || vf.secuencial",
            "rv.establecimiento || '-' || rv.punto_emision || '-' || rv.secuencial",
            'si.nro_documento',
        ], 'ic', $documento, $params);
        $dR      = $this->documentoWhere([
            $numV,
            ['sql' => "EXISTS (SELECT 1 FROM retencion_venta_detalle rdd WHERE rdd.id_retencion = r.id AND "
                      . AbonosVentaSql::normalizar('rdd.num_doc_sustento') . " = {k})"],
        ], 'r', $documento, $params);
        $dNc     = $this->documentoWhere(['nc.num_doc_modificado'], 'nc', $documento, $params);

        // Monto de la retención: normalmente el total de la cabecera (toda la
        // retención es del mismo cliente). Con filtro por documento, solo lo
        // retenido en las líneas de ESE documento (una retención puede sustentar
        // varias facturas); si ninguna línea enlaza (retención por id_venta sin
        // sustento), se mantiene el total de la cabecera.
        $montoR = "(COALESCE(r.total_renta,0) + COALESCE(r.total_iva,0) + COALESCE(r.total_isd,0))";
        if (trim((string) $documento) !== '') {
            $params[':doc_r_monto'] = AbonosVentaSql::normalizarValor((string) $documento);
            $montoR = "COALESCE((SELECT SUM(rdm.valor_retenido) FROM retencion_venta_detalle rdm
                                  WHERE rdm.id_retencion = r.id
                                    AND " . AbonosVentaSql::normalizar('rdm.num_doc_sustento') . " = :doc_r_monto), {$montoR})";
        }

        $params += [
            ':emp1' => $idEmpresa, ':emp2' => $idEmpresa, ':emp3' => $idEmpresa, ':emp4' => $idEmpresa,
            ':emp5' => $idEmpresa, ':emp6' => $idEmpresa, ':emp7' => $idEmpresa,
        ];

        // Filtro por vendedor: el de la factura o recibo del cargo, o el del documento que
        // cancela cada abono (mismo enlace que la atribución del cliente). Los saldos
        // iniciales no tienen vendedor y quedan fuera, igual que sus cobros.
        $vVenta  = $this->vendedorWhere('v.id_vendedor', 'v', $idVendedor, $params);
        $vRecibo = $this->vendedorWhere('v.id_vendedor', 'rv', $idVendedor, $params);
        $vNd     = $this->vendedorWhere('vm.id_vendedor', 'nd', $idVendedor, $params);
        $vSi     = $this->vendedorWhere(null, 'si', $idVendedor, $params);
        $vIc     = $this->vendedorWhere('COALESCE(vf.id_vendedor, rv.id_vendedor)', 'ic', $idVendedor, $params);
        $vR      = $this->vendedorWhere('COALESCE(v.id_vendedor, vs.id_vendedor)', 'r', $idVendedor, $params);
        $vNc     = $this->vendedorWhere('vm.id_vendedor', 'nc', $idVendedor, $params);
        // Una retención puede sustentar facturas de varios vendedores: con vendedor elegido
        // cuenta solo lo retenido en las líneas de SUS facturas (sin líneas enlazadas, la
        // retención registrada desde la factura conserva su total).
        if ($idVendedor && trim((string) $documento) === '') {
            $params[':vend_r_monto'] = $idVendedor;
            $montoR = "COALESCE((SELECT SUM(rdm.valor_retenido) FROM retencion_venta_detalle rdm
                                  JOIN ventas_numeradas vnm ON vnm.numero_norm = regexp_replace(COALESCE(rdm.num_doc_sustento, ''), '[^0-9]', '', 'g')
                                  WHERE rdm.id_retencion = r.id AND vnm.id_vendedor = :vend_r_monto), {$montoR})";
        }

        // Las NC/ND y las retenciones sin id_venta se enlazan con su factura por el
        // NÚMERO del documento; ese cruce se resuelve en los CTE de ctesCliente().
        return "
                -- FACTURAS DE VENTA (CARGO) — solo el ambiente actual, como CxC
                SELECT v.fecha_emision::date AS fecha, 'CARGO'::text AS tipo_movimiento, 1 AS signo, 'FACTURA'::text AS origen,
                       CONCAT(v.establecimiento,'-',v.punto_emision,'-',v.secuencial) AS numero_documento,
                       'Factura de Venta'::text AS detalle, v.importe_total AS monto, v.id AS id_orden,
                       {$eVenta} AS id_entidad
                FROM ventas_cabecera v
                WHERE v.id_empresa = :emp1 AND v.eliminado = false
                  AND v.estado IN ('autorizado','autorizada')
                  AND v.tipo_ambiente = '{$amb}' {$wVenta} {$fVenta} {$dVenta} {$vVenta}

                UNION ALL

                -- RECIBOS DE VENTA (CARGO)
                SELECT v.fecha_emision::date, 'CARGO', 1, 'RECIBO',
                       CONCAT(v.establecimiento,'-',v.punto_emision,'-',v.secuencial),
                       'Recibo de Venta', v.importe_total, v.id, {$eRecibo}
                FROM recibos_venta_cabecera v
                WHERE v.id_empresa = :emp2 AND v.eliminado = false
                  -- el recibo nace 'borrador' y solo pasa a 'emitido' al quedar pagado: vigente = no anulado ni facturado
                  -- (sus cobros ya entran como ABONO; sin el cargo, el saldo salía de menos)
                  AND v.estado NOT IN ('anulado','facturado')
                  AND (v.tipo_ambiente IS NULL OR v.tipo_ambiente = '{$amb}') {$wRecibo} {$fRecibo} {$dRecibo} {$vRecibo}

                UNION ALL

                -- NOTAS DE DÉBITO EMITIDAS (CARGO) — atribuidas al cliente de la factura modificada
                SELECT nd.fecha_emision::date, 'CARGO', 1, 'NOTA_DEBITO',
                       CONCAT(nd.establecimiento,'-',nd.punto_emision,'-',nd.secuencial),
                       CONCAT('Nota de Débito (ref. ', nd.num_doc_modificado, ')'),
                       nd.importe_total, nd.id, {$eNd}
                FROM nota_debito_cabecera nd
                LEFT JOIN ventas_numeradas vm ON vm.numero = nd.num_doc_modificado
                WHERE nd.id_empresa = :emp3 AND nd.eliminado = false
                  AND nd.estado != 'anulado'
                  AND (nd.tipo_ambiente IS NULL OR nd.tipo_ambiente = '{$amb}') {$wNd} {$fNd} {$dNd} {$vNd}

                UNION ALL

                -- SALDO INICIAL CXC (CARGO)
                SELECT s.fecha_emision::date, 'CARGO', 1, 'SALDO_INICIAL', s.nro_documento,
                       'Saldo Inicial', s.saldo_inicial, s.id, {$eSi}
                FROM saldos_iniciales_cxc s
                WHERE s.id_empresa = :emp4 AND s.eliminado = false {$wSi} {$fSi} {$dSi} {$vSi}
                  -- Con la factura real del mismo número, el cargo es la factura (no dos veces).
                  -- Un cobro hecho al saldo inicial sigue como abono: deja ver el cobro doble.
                  AND " . AbonosVentaSql::saldoInicialSinFacturaReal('s') . "

                UNION ALL

                -- COBROS (ABONO) — atribuidos al cliente del documento cobrado
                -- (factura, recibo o saldo inicial); si no hay documento, al del ingreso
                SELECT ic.fecha_emision::date, 'ABONO', -1, 'COBRO', ic.numero_ingreso,
                       CASE WHEN COALESCE(ic.observaciones,'') <> '' THEN CONCAT('Cobro - ', ic.observaciones) ELSE 'Cobro' END,
                       idet.monto_cobrado, ic.id, {$eIc}
                FROM ingresos_detalle idet
                INNER JOIN ingresos_cabecera ic ON ic.id = idet.id_ingreso
                LEFT JOIN ventas_cabecera vf         ON idet.tipo_documento = 'FACTURA'       AND vf.id = idet.id_referencia_documento
                LEFT JOIN recibos_venta_cabecera rv  ON idet.tipo_documento = 'RECIBO'        AND rv.id = idet.id_referencia_documento
                LEFT JOIN saldos_iniciales_cxc si    ON idet.tipo_documento = 'SALDO_INICIAL' AND si.id = idet.id_referencia_documento
                WHERE ic.id_empresa = :emp5 AND ic.eliminado = false AND ic.estado != 'anulado'
                  AND idet.tipo_documento IN ('FACTURA','RECIBO','SALDO_INICIAL')
                  AND COALESCE(idet.monto_cobrado, 0) <> 0
                  -- el documento cobrado debe ser del ambiente actual (si no, su cargo tampoco está)
                  AND (vf.id IS NULL OR vf.tipo_ambiente = '{$amb}')
                  AND (rv.id IS NULL OR rv.tipo_ambiente IS NULL OR rv.tipo_ambiente = '{$amb}') {$wIc} {$fIc} {$dIc} {$vIc}

                UNION ALL

                -- RETENCIONES DE VENTA (ABONO) — atribuidas al cliente de la venta
                -- (id_venta directo o num_doc_sustento del detalle); si no, al de la retención
                SELECT r.fecha_emision::date, 'ABONO', -1, 'RETENCION',
                       CONCAT(r.establecimiento,'-',r.punto_emision,'-',r.secuencial),
                       'Retención', {$montoR}, r.id, {$eR}
                FROM retencion_venta_cabecera r
                LEFT JOIN ventas_cabecera v ON v.id = r.id_venta
                LEFT JOIN retenciones_cliente vs ON vs.id_retencion = r.id
                WHERE r.id_empresa = :emp6 AND r.eliminado = false
                  AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')
                  AND (v.id IS NULL OR v.tipo_ambiente = '{$amb}') {$wR} {$fR} {$dR} {$vR}

                UNION ALL

                -- NOTAS DE CRÉDITO EMITIDAS (ABONO) — atribuidas al cliente de la factura modificada
                SELECT nc.fecha_emision::date, 'ABONO', -1, 'NOTA_CREDITO',
                       CONCAT(nc.establecimiento,'-',nc.punto_emision,'-',nc.secuencial),
                       CONCAT('Nota de Crédito (ref. ', nc.num_doc_modificado, ')'),
                       nc.importe_total, nc.id, {$eNc}
                FROM notas_credito_cabecera nc
                LEFT JOIN ventas_numeradas vm ON vm.numero = nc.num_doc_modificado
                WHERE nc.id_empresa = :emp7 AND nc.eliminado = false
                  AND nc.estado != 'anulado'
                  AND (nc.tipo_ambiente IS NULL OR nc.tipo_ambiente = '{$amb}') {$wNc} {$fNc} {$dNc} {$vNc}
        ";
    }

    /**
     * Movimientos cronológicos de un cliente: CARGO (factura/recibo/ND/saldo
     * inicial) y ABONO (cobro/retención/NC). $fechaDesde/$fechaHasta son
     * opcionales (null = sin límite).
     */
    public function getMovimientosCliente(int $idEmpresa, int|array $idCliente, ?string $fechaDesde, ?string $fechaHasta, ?string $documento = null): array
    {
        $params = [];
        $ctes   = $this->ctesCliente($idEmpresa, $params);
        $union  = $this->unionCliente($idEmpresa, $idCliente, $fechaDesde, $fechaHasta, $params, $documento);

        $sql = "WITH {$ctes}
                SELECT fecha, tipo_movimiento, signo, origen, numero_documento, detalle, monto, id_orden
                FROM ( {$union} ) mov
                ORDER BY fecha ASC, signo DESC, id_orden ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Saldo acumulado del cliente antes de $fechaDesde (para arrancar el
     * saldo corriente del rango filtrado). Reutiliza getMovimientosCliente
     * con fecha_hasta = fechaDesde - 1 día.
     */
    public function getSaldoAnteriorCliente(int $idEmpresa, int|array $idCliente, string $fechaDesde, ?string $documento = null): float
    {
        $hasta = date('Y-m-d', strtotime($fechaDesde . ' -1 day'));
        return $this->sumarSaldo($this->getMovimientosCliente($idEmpresa, $idCliente, null, $hasta, $documento));
    }

    /**
     * ¿El cliente tiene algún movimiento en cartera? Misma unión que getMovimientosCliente()
     * (sin rango de fechas) envuelta en EXISTS, que corta en la primera fila: la ficha lo usa
     * para no pintar la pestaña "Estado de cuenta" cuando no hay nada que mostrar.
     */
    public function tieneMovimientosCliente(int $idEmpresa, int|array $idCliente): bool
    {
        $params = [];
        $ctes   = $this->ctesCliente($idEmpresa, $params);
        $union  = $this->unionCliente($idEmpresa, $idCliente, null, null, $params);

        $st = $this->db->prepare("WITH {$ctes} SELECT EXISTS (SELECT 1 FROM ( {$union} ) mov) AS hay");
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    /**
     * Clientes de la empresa cuyo saldo acumulado (a la fecha de corte, o a
     * hoy si no se indica) es mayor a cero. Se agrupa en una sola consulta
     * (en vez de calcular el saldo cliente por cliente) para poder ofrecer
     * la opción "Todos" sin un costo N+1. Usa exactamente las mismas ramas
     * que el estado de cuenta individual, así ambos cuadran entre sí.
     */
    public function getClientesConSaldoPendiente(int $idEmpresa, ?string $fechaHasta): array
    {
        $params = [];
        $ctes   = $this->ctesCliente($idEmpresa, $params);
        $union  = $this->unionCliente($idEmpresa, null, null, $fechaHasta, $params);
        $params[':emp_cli'] = $idEmpresa;

        $sql = "
            WITH {$ctes}
            SELECT cli.id, cli.nombre, cli.identificacion
            FROM (
                SELECT id_entidad, SUM(signo * monto) AS saldo
                FROM ( {$union} ) mov
                GROUP BY id_entidad
                HAVING SUM(signo * monto) > 0.005
            ) agg
            JOIN clientes cli ON cli.id = agg.id_entidad
            WHERE cli.id_empresa = :emp_cli AND cli.eliminado = false
            ORDER BY cli.nombre ASC, LENGTH(COALESCE(cli.identificacion, '')) DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        // Una fila por cliente real: si el mismo contribuyente tiene dos fichas (cédula y
        // RUC) se devuelve solo la del RUC, y el estado de cuenta la expande a las dos.
        return $this->unaFilaPorTercero($st->fetchAll(PDO::FETCH_ASSOC));
    }

    // ─────────────────────────────────────────────────────────────────────
    // COMPORTAMIENTO DE PAGO (puntualidad de los clientes)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Documentos que generan deuda de los clientes (facturas, recibos y saldos iniciales
     * de CxC) emitidos en el rango, cada uno con la lista de sus abonos fechados, para
     * medir cuándo se canceló y si fue dentro del crédito (ver PuntualidadPagoService).
     *
     * Abonos de cada documento (mismo enlace que el estado de cuenta y Cuentas por Cobrar):
     *  - cobros: `ingresos_detalle` que apuntan al documento (FACTURA / RECIBO / SALDO_INICIAL);
     *  - retenciones (solo facturas): lo retenido en las líneas cuyo `num_doc_sustento` es la
     *    factura; si la retención se registró desde la factura (`id_venta`) y ninguna línea
     *    enlaza una factura por número, el total de la cabecera (regla de AbonosVentaSql);
     *  - notas de crédito (solo facturas): por `num_doc_modificado` normalizado.
     * Los abonos cuentan con su propia fecha, sin importar el rango: el rango elige qué
     * documentos se analizan (por su emisión), no hasta cuándo se les pudo pagar.
     *
     * Por qué abonos agregados en un CTE y no una subconsulta por documento: una correlacionada
     * sobre un CTE lo recorre entero por cada fila (costo documentos × abonos).
     *
     * @param  int[]|null $idsFichas fichas de cliente a incluir; null = todos los clientes
     * @return array<int, array<string, mixed>> filas con `abonos` ya decodificado: [[fecha, monto], …]
     */
    public function getDocumentosPuntualidad(int $idEmpresa, ?array $idsFichas, ?string $fechaDesde, ?string $fechaHasta, ?string $documento = null, ?int $idVendedor = null): array
    {
        $amb    = $this->ambienteEmpresa($idEmpresa);
        $params = [];

        $fV  = $this->fechaWhere('v.fecha_emision', 'pv', $fechaDesde, $fechaHasta, $params);
        $fR  = $this->fechaWhere('v.fecha_emision', 'pr', $fechaDesde, $fechaHasta, $params);
        $fS  = $this->fechaWhere('s.fecha_emision', 'ps', $fechaDesde, $fechaHasta, $params);
        $wV  = $this->entidadWhere('v.id_cliente', 'pv', $idsFichas, $params);
        $wR  = $this->entidadWhere('v.id_cliente', 'pr', $idsFichas, $params);
        $wS  = $this->entidadWhere('s.id_cliente', 'ps', $idsFichas, $params);
        $numV = "v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial";
        $dV  = $this->documentoWhere([$numV], 'pv', $documento, $params);
        $dR  = $this->documentoWhere([$numV], 'pr', $documento, $params);
        $dS  = $this->documentoWhere(['s.nro_documento'], 'ps', $documento, $params);
        // Vendedor de la factura o recibo; los saldos iniciales no tienen y quedan fuera.
        $vV  = $this->vendedorWhere('v.id_vendedor', 'pv', $idVendedor, $params);
        $vR  = $this->vendedorWhere('v.id_vendedor', 'pr', $idVendedor, $params);
        $vS  = $this->vendedorWhere(null, 'ps', $idVendedor, $params);

        $numFactV = AbonosVentaSql::numFactura('v');
        $numFactX = AbonosVentaSql::numFactura('vx');
        $numSus   = AbonosVentaSql::normalizar('rd.num_doc_sustento');
        $numSusX  = AbonosVentaSql::normalizar('rdx.num_doc_sustento');
        $numNc    = AbonosVentaSql::normalizar('nc.num_doc_modificado');

        foreach (['pe1', 'pe2', 'pe3', 'pe4', 'pe5', 'pe6', 'pe7'] as $k) {
            $params[":{$k}"] = $idEmpresa;
        }

        $sql = "WITH docs AS MATERIALIZED (
                    -- FACTURAS DE VENTA autorizadas (mismo criterio que el estado de cuenta)
                    SELECT 'FACTURA'::text AS tipo, v.id, v.id_cliente,
                           CONCAT(v.establecimiento,'-',v.punto_emision,'-',v.secuencial) AS numero,
                           {$numFactV} AS num_norm,
                           v.fecha_emision::date AS fecha_emision,
                           COALESCE(v.dias_credito, 0) AS dias_documento,
                           NULL::date AS vence_documento,
                           v.importe_total AS monto
                    FROM ventas_cabecera v
                    WHERE v.id_empresa = :pe1 AND v.eliminado = false
                      AND v.estado IN ('autorizado','autorizada')
                      AND v.tipo_ambiente = '{$amb}' {$wV} {$fV} {$dV} {$vV}

                    UNION ALL

                    -- RECIBOS DE VENTA vigentes (el borrador también es deuda; ver estado de cuenta)
                    SELECT 'RECIBO', v.id, v.id_cliente,
                           CONCAT(v.establecimiento,'-',v.punto_emision,'-',v.secuencial),
                           NULL::text,
                           v.fecha_emision::date,
                           COALESCE(v.dias_credito, 0),
                           NULL::date,
                           v.importe_total
                    FROM recibos_venta_cabecera v
                    WHERE v.id_empresa = :pe2 AND v.eliminado = false
                      AND v.estado NOT IN ('anulado','facturado')
                      AND (v.tipo_ambiente IS NULL OR v.tipo_ambiente = '{$amb}') {$wR} {$fR} {$dR} {$vR}

                    UNION ALL

                    -- SALDOS INICIALES CxC: su crédito es su propia fecha de vencimiento
                    SELECT 'SALDO_INICIAL', s.id, s.id_cliente, s.nro_documento, NULL::text,
                           s.fecha_emision::date,
                           COALESCE(s.fecha_vencimiento - s.fecha_emision::date, 0),
                           s.fecha_vencimiento,
                           s.saldo_inicial
                    FROM saldos_iniciales_cxc s
                    WHERE s.id_empresa = :pe3 AND s.eliminado = false {$wS} {$fS} {$dS} {$vS}
                      AND " . AbonosVentaSql::saldoInicialSinFacturaReal('s') . " -- manda la factura real del mismo número
                ),
                abonos AS (
                    -- COBROS
                    SELECT d.tipo, d.id, ic.fecha_emision::date AS fecha, idet.monto_cobrado AS monto
                    FROM docs d
                    JOIN ingresos_detalle idet ON idet.tipo_documento = d.tipo AND idet.id_referencia_documento = d.id
                    JOIN ingresos_cabecera ic  ON ic.id = idet.id_ingreso
                    WHERE ic.id_empresa = :pe4 AND ic.eliminado = false AND ic.estado != 'anulado'
                      AND COALESCE(idet.monto_cobrado, 0) <> 0

                    UNION ALL

                    -- RETENCIONES: líneas cuyo documento sustento es la factura
                    SELECT d.tipo, d.id, r.fecha_emision::date, SUM(rd.valor_retenido)
                    FROM docs d
                    JOIN retencion_venta_detalle rd ON {$numSus} = d.num_norm
                    JOIN retencion_venta_cabecera r ON r.id = rd.id_retencion
                    WHERE d.tipo = 'FACTURA' AND r.id_empresa = :pe5 AND r.eliminado = false
                      AND COALESCE(rd.num_doc_sustento, '') <> ''
                      AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')
                    GROUP BY d.tipo, d.id, r.id, r.fecha_emision

                    UNION ALL

                    -- RETENCIONES registradas desde la factura sin líneas enlazadas por número
                    SELECT d.tipo, d.id, r.fecha_emision::date,
                           COALESCE(r.total_renta,0) + COALESCE(r.total_iva,0) + COALESCE(r.total_isd,0)
                    FROM docs d
                    JOIN retencion_venta_cabecera r ON r.id_venta = d.id
                    WHERE d.tipo = 'FACTURA' AND r.id_empresa = :pe6 AND r.eliminado = false
                      AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')
                      AND NOT EXISTS (
                          SELECT 1
                          FROM retencion_venta_detalle rdx
                          JOIN ventas_cabecera vx
                               ON vx.id_empresa = r.id_empresa AND vx.eliminado = false
                              AND {$numFactX} = {$numSusX}
                          WHERE rdx.id_retencion = r.id AND COALESCE(rdx.num_doc_sustento, '') <> ''
                      )

                    UNION ALL

                    -- NOTAS DE CRÉDITO a la factura
                    SELECT d.tipo, d.id, nc.fecha_emision::date, nc.importe_total
                    FROM docs d
                    JOIN notas_credito_cabecera nc ON {$numNc} = d.num_norm
                    WHERE d.tipo = 'FACTURA' AND nc.id_empresa = :pe7 AND nc.eliminado = false
                      AND nc.estado != 'anulado'
                      AND (nc.tipo_ambiente IS NULL OR nc.tipo_ambiente = '{$amb}')
                ),
                abonos_doc AS (
                    SELECT tipo, id, json_agg(json_build_array(fecha, monto) ORDER BY fecha) AS abonos
                    FROM abonos
                    GROUP BY tipo, id
                )
                SELECT d.tipo, d.id, d.id_cliente AS id_entidad, d.numero, d.fecha_emision, d.dias_documento,
                       d.vence_documento, d.monto, COALESCE(cl.plazo, 0) AS plazo_entidad,
                       COALESCE(ad.abonos, '[]'::json) AS abonos
                FROM docs d
                LEFT JOIN clientes cl ON cl.id = d.id_cliente
                LEFT JOIN abonos_doc ad ON ad.tipo = d.tipo AND ad.id = d.id
                ORDER BY d.fecha_emision ASC, d.numero ASC, d.id ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['abonos'] = json_decode((string) $r['abonos'], true) ?: [];
        }
        unset($r);
        return $rows;
    }

    /**
     * Lo mismo del lado PROVEEDOR: qué tan puntual es la empresa al pagar. Documentos con
     * deuda emitidos en el rango —compras (todo tipo que genera deuda, como el estado de
     * cuenta), liquidaciones, facturas del proveedor del exterior y saldos iniciales de CxP—
     * con sus abonos fechados:
     *  - pagos: `egresos_detalle` que apuntan al documento;
     *  - retenciones de compra: por `id_compra` / `id_liquidacion` (vigentes, como en CxP);
     *  - notas de crédito recibidas (compras '04'): por `documento_modificado` normalizado
     *    y el MISMO proveedor (los números se repiten entre proveedores);
     *  - liquidaciones pagadas en el sistema anterior: lo que les quedaba, a su fecha.
     *
     * Días de crédito del documento: los de Cuentas por Pagar — el plazo más largo de la
     * forma de pago de la compra o liquidación (meses × 30, años × 365), `plazo_dias` de la
     * importación, y la fecha de vencimiento del saldo inicial.
     *
     * @param  int[]|null $idsFichas fichas de proveedor; null = todos
     */
    public function getDocumentosPuntualidadProveedor(int $idEmpresa, ?array $idsFichas, ?string $fechaDesde, ?string $fechaHasta, ?string $documento = null): array
    {
        $amb    = $this->ambienteEmpresa($idEmpresa);
        $params = [];

        $emisionImp = 'COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date)';
        $fC = $this->fechaWhere('c.fecha_emision', 'qc', $fechaDesde, $fechaHasta, $params);
        $fL = $this->fechaWhere('l.fecha_emision', 'ql', $fechaDesde, $fechaHasta, $params);
        $fI = $this->fechaWhere($emisionImp, 'qi', $fechaDesde, $fechaHasta, $params);
        $fS = $this->fechaWhere('s.fecha_emision', 'qs', $fechaDesde, $fechaHasta, $params);
        $wC = $this->entidadWhere('c.id_proveedor', 'qc', $idsFichas, $params);
        $wL = $this->entidadWhere('l.id_proveedor', 'ql', $idsFichas, $params);
        $wI = $this->entidadWhere('fe.id_proveedor', 'qi', $idsFichas, $params);
        $wS = $this->entidadWhere('s.id_proveedor', 'qs', $idsFichas, $params);
        $numC = "c.establecimiento_prov || '-' || c.punto_emision_prov || '-' || c.secuencial_prov";
        $numL = "l.establecimiento || '-' || l.punto_emision || '-' || l.secuencial";
        $dC = $this->documentoWhere([$numC], 'qc', $documento, $params);
        $dL = $this->documentoWhere([$numL], 'ql', $documento, $params);
        $dI = $this->documentoWhere([['sql' => 'COALESCE(fe.numero_factura, ic.numero_importacion) = {k}', 'raw' => true]], 'qi', $documento, $params);
        $dS = $this->documentoWhere(['s.nro_documento'], 'qs', $documento, $params);

        $plazoPago = static fn (string $tabla, string $col, string $ref): string =>
            "(SELECT CASE p.unidad_tiempo WHEN 'meses' THEN p.plazo::bigint * 30 WHEN 'anos' THEN p.plazo::bigint * 365 ELSE p.plazo END
              FROM {$tabla} p WHERE p.{$col} = {$ref} ORDER BY p.plazo DESC LIMIT 1)";
        $diasC = $this->sqlDiasAcotados($plazoPago('compras_pagos', 'id_compra', 'c.id'));
        $diasL = $this->sqlDiasAcotados($plazoPago('liquidaciones_pagos', 'id_cabecera', 'l.id'));
        $diasI = $this->sqlDiasAcotados('fe.plazo_dias');

        $esCargo       = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado');
        $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        $numDoc        = AbonosVentaSql::normalizar($numC);
        $numNc         = AbonosVentaSql::normalizar('nc.documento_modificado');

        foreach (['qe1', 'qe2', 'qe3', 'qe4', 'qe5', 'qe6', 'qe7', 'qe9'] as $k) {
            $params[":{$k}"] = $idEmpresa;
        }

        // Liquidaciones pagadas en el sistema anterior (migración): sin egreso, se abonan por
        // lo que les quedaba a su misma fecha, como en el estado de cuenta.
        $pagadaAnterior = '';
        if (\App\Helpers\LiquidacionPagoAnterior::existe()) {
            $params[':qe8'] = $idEmpresa;
            $pagadaAnterior = "
                    UNION ALL
                    SELECT d.tipo, d.id, l.fecha_emision::date,
                           GREATEST(0, l.importe_total
                               - COALESCE((SELECT SUM(ed.monto_pagado) FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                            WHERE ed.tipo_documento = 'LIQUIDACION' AND ed.id_referencia_documento = l.id
                                              AND ed.eliminado = false AND ec.eliminado = false AND ec.estado != 'anulado'), 0)
                               - COALESCE((SELECT SUM(r.total_retenido) FROM retencion_compra_cabecera r
                                            WHERE r.id_liquidacion = l.id AND r.eliminado = false
                                              AND UPPER(COALESCE(r.estado,'')) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')), 0))
                    FROM docs d
                    JOIN liquidaciones_cabecera l ON l.id = d.id
                    WHERE d.tipo = 'LIQUIDACION' AND l.id_empresa = :qe8
                      AND " . \App\Helpers\LiquidacionPagoAnterior::flag('l');
        }

        $sql = "WITH docs AS MATERIALIZED (
                    -- COMPRAS con deuda (factura, nota de venta, doc. financiero, planilla…)
                    SELECT 'COMPRA'::text AS tipo, c.id, c.id_proveedor AS id_entidad,
                           CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero,
                           {$numDoc} AS num_norm,
                           c.fecha_emision::date AS fecha_emision,
                           {$diasC} AS dias_documento,
                           NULL::date AS vence_documento,
                           -- + valores de terceros (planillas de luz/agua): es lo que se paga, como en CxP
                           c.importe_total + COALESCE(c.total_terceros, 0) AS monto
                    FROM compras_cabecera c
                    WHERE c.id_empresa = :qe1 AND c.eliminado = false
                      AND {$esCargo} AND {$compraVigente}
                      AND c.tipo_ambiente = '{$amb}' {$wC} {$fC} {$dC}

                    UNION ALL

                    -- LIQUIDACIONES DE COMPRA
                    SELECT 'LIQUIDACION', l.id, l.id_proveedor,
                           CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial), NULL::text,
                           l.fecha_emision::date, {$diasL}, NULL::date, l.importe_total
                    FROM liquidaciones_cabecera l
                    WHERE l.id_empresa = :qe2 AND l.eliminado = false
                      AND {$liqVigente}
                      AND (l.tipo_ambiente IS NULL OR l.tipo_ambiente = '{$amb}') {$wL} {$fL} {$dL}

                    UNION ALL

                    -- FACTURAS DEL PROVEEDOR DEL EXTERIOR
                    SELECT 'IMPORTACION', fe.id, fe.id_proveedor,
                           COALESCE(fe.numero_factura, ic.numero_importacion), NULL::text,
                           ({$emisionImp})::date, {$diasI}, NULL::date, fe.monto_usd
                    FROM importaciones_factura_exterior fe
                    JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                    WHERE ic.id_empresa = :qe3 AND fe.eliminado = false AND ic.eliminado = false
                      AND ic.tipo_ambiente = '{$amb}' {$wI} {$fI} {$dI}

                    UNION ALL

                    -- SALDOS INICIALES CxP
                    SELECT 'SALDO_INICIAL', s.id, s.id_proveedor, s.nro_documento, NULL::text,
                           s.fecha_emision::date,
                           COALESCE(s.fecha_vencimiento - s.fecha_emision::date, 0),
                           s.fecha_vencimiento, s.saldo_inicial
                    FROM saldos_iniciales_cxp s
                    WHERE s.id_empresa = :qe4 AND s.eliminado = false {$wS} {$fS} {$dS}
                ),
                abonos AS (
                    -- PAGOS
                    SELECT d.tipo, d.id, ec.fecha_emision::date AS fecha, ed.monto_pagado AS monto
                    FROM docs d
                    JOIN egresos_detalle ed  ON ed.tipo_documento = d.tipo AND ed.id_referencia_documento = d.id
                    JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                    WHERE ec.id_empresa = :qe5 AND ec.eliminado = false AND ec.estado != 'anulado'
                      AND COALESCE(ed.eliminado, false) = false
                      AND COALESCE(ed.monto_pagado, 0) <> 0

                    UNION ALL

                    -- RETENCIONES DE COMPRA (dos ramas: un OR en el JOIN no usa índice)
                    SELECT d.tipo, d.id, r.fecha_emision::date, COALESCE(r.total_retenido, 0)
                    FROM docs d
                    JOIN retencion_compra_cabecera r ON r.id_compra = d.id
                    WHERE d.tipo = 'COMPRA' AND r.id_empresa = :qe6 AND r.eliminado = false
                      AND UPPER(COALESCE(r.estado,'')) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                      AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')

                    UNION ALL

                    SELECT d.tipo, d.id, r.fecha_emision::date, COALESCE(r.total_retenido, 0)
                    FROM docs d
                    JOIN retencion_compra_cabecera r ON r.id_liquidacion = d.id
                    WHERE d.tipo = 'LIQUIDACION' AND r.id_empresa = :qe9 AND r.eliminado = false
                      AND UPPER(COALESCE(r.estado,'')) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                      AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')

                    UNION ALL

                    -- NOTAS DE CRÉDITO RECIBIDAS del mismo proveedor a la compra
                    SELECT d.tipo, d.id, nc.fecha_emision::date, nc.importe_total
                    FROM docs d
                    JOIN compras_cabecera nc ON {$numNc} = d.num_norm AND nc.id_proveedor = d.id_entidad
                    WHERE d.tipo = 'COMPRA' AND nc.id_empresa = :qe7 AND nc.eliminado = false
                      AND nc.tipo_comprobante = '04'
                      AND (nc.tipo_ambiente IS NULL OR nc.tipo_ambiente = '{$amb}')
                    {$pagadaAnterior}
                ),
                abonos_doc AS (
                    SELECT tipo, id, json_agg(json_build_array(fecha, monto) ORDER BY fecha) AS abonos
                    FROM abonos
                    GROUP BY tipo, id
                )
                SELECT d.tipo, d.id, d.id_entidad, d.numero, d.fecha_emision, d.dias_documento,
                       d.vence_documento, d.monto, COALESCE(pv.plazo, 0) AS plazo_entidad,
                       COALESCE(ad.abonos, '[]'::json) AS abonos
                FROM docs d
                LEFT JOIN proveedores pv ON pv.id = d.id_entidad
                LEFT JOIN abonos_doc ad ON ad.tipo = d.tipo AND ad.id = d.id
                ORDER BY d.fecha_emision ASC, d.numero ASC, d.id ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['abonos'] = json_decode((string) $r['abonos'], true) ?: [];
        }
        unset($r);
        return $rows;
    }

    // ─────────────────────────────────────────────────────────────────────
    // PROVEEDOR (CxP)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Cuerpo UNION ALL de los movimientos de cartera de proveedores. NC y ND
     * de compra viven como filas de compras_cabecera (tipo_comprobante
     * 04/05), no en tablas propias. Los cargos son TODOS los tipos que generan
     * deuda (ver TiposComprobanteCompra), no solo la factura '01'.
     */
    private function unionProveedor(int $idEmpresa, int|array|null $idProveedor, ?string $fechaDesde, ?string $fechaHasta, array &$params, ?string $documento = null): string
    {
        $amb = $this->ambienteEmpresa($idEmpresa);

        $fCompra = $this->fechaWhere('c.fecha_emision', 'c',  $fechaDesde, $fechaHasta, $params);
        $fLiquid = $this->fechaWhere('l.fecha_emision', 'l',  $fechaDesde, $fechaHasta, $params);
        $fImport = $this->fechaWhere('COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date)', 'fe', $fechaDesde, $fechaHasta, $params);
        $fNd     = $this->fechaWhere('nd.fecha_emision', 'nd', $fechaDesde, $fechaHasta, $params);
        $fSi     = $this->fechaWhere('s.fecha_emision', 'si', $fechaDesde, $fechaHasta, $params);
        $fEc     = $this->fechaWhere('ec.fecha_emision', 'ec', $fechaDesde, $fechaHasta, $params);
        $fR      = $this->fechaWhere('r.fecha_emision', 'r',  $fechaDesde, $fechaHasta, $params);
        $fNc     = $this->fechaWhere('nc.fecha_emision', 'nc', $fechaDesde, $fechaHasta, $params);

        $eCompra = 'c.id_proveedor';
        $eLiquid = 'l.id_proveedor';
        $eImport = 'fe.id_proveedor';
        $eNd     = 'nd.id_proveedor';
        $eSi     = 's.id_proveedor';
        $eEc     = 'COALESCE(pc.id_proveedor, pl.id_proveedor, pf.id_proveedor, ps.id_proveedor, ec.id_proveedor)';
        $eR      = 'COALESCE(rc.id_proveedor, rl.id_proveedor, r.id_proveedor)';
        $eNc     = 'nc.id_proveedor';

        $wCompra = $this->entidadWhere($eCompra, 'c',  $idProveedor, $params);
        $wLiquid = $this->entidadWhere($eLiquid, 'l',  $idProveedor, $params);
        $wImport = $this->entidadWhere($eImport, 'fe', $idProveedor, $params);
        $wNd     = $this->entidadWhere($eNd,     'nd', $idProveedor, $params);
        $wSi     = $this->entidadWhere($eSi,     'si', $idProveedor, $params);
        $wEc     = $this->entidadWhere($eEc,     'ec', $idProveedor, $params);
        $wR      = $this->entidadWhere($eR,      'r',  $idProveedor, $params);
        $wNc     = $this->entidadWhere($eNc,     'nc', $idProveedor, $params);

        // Filtro por documento (número del cargo o del documento pagado/retenido/modificado)
        $numC    = "c.establecimiento_prov || '-' || c.punto_emision_prov || '-' || c.secuencial_prov";
        $dCompra = $this->documentoWhere([$numC], 'c', $documento, $params);
        $dLiquid = $this->documentoWhere(["l.establecimiento || '-' || l.punto_emision || '-' || l.secuencial"], 'l', $documento, $params);
        $dImport = $this->documentoWhere([['sql' => 'COALESCE(fe.numero_factura, ic.numero_importacion) = {k}', 'raw' => true]], 'fe', $documento, $params);
        $dNd     = $this->documentoWhere(['nd.documento_modificado'], 'nd', $documento, $params);
        $dSi     = $this->documentoWhere(['s.nro_documento'], 'si', $documento, $params);
        $dEc     = $this->documentoWhere([
            "pc.establecimiento_prov || '-' || pc.punto_emision_prov || '-' || pc.secuencial_prov",
            "pl.establecimiento || '-' || pl.punto_emision || '-' || pl.secuencial",
            ['sql' => 'pf.numero_factura = {k}', 'raw' => true],
            'ps.nro_documento',
        ], 'ec', $documento, $params);
        $dR      = $this->documentoWhere([
            "rc.establecimiento_prov || '-' || rc.punto_emision_prov || '-' || rc.secuencial_prov",
            "rl.establecimiento || '-' || rl.punto_emision || '-' || rl.secuencial",
        ], 'r', $documento, $params);
        $dNc     = $this->documentoWhere(['nc.documento_modificado'], 'nc', $documento, $params);

        $params += [
            ':emp1' => $idEmpresa, ':emp2' => $idEmpresa, ':emp3' => $idEmpresa, ':emp4' => $idEmpresa,
            ':emp5' => $idEmpresa, ':emp6' => $idEmpresa, ':emp7' => $idEmpresa, ':emp8' => $idEmpresa,
        ];

        // Liquidaciones PAGADAS EN EL SISTEMA ANTERIOR (migración, hasta 2020): no tienen egreso, así
        // que se abonan aquí por lo que les quedaba pendiente, a su misma fecha (saldo 0 como en CxP).
        $pagadaAnterior = '';
        if (\App\Helpers\LiquidacionPagoAnterior::existe()) {
            $fLa = $this->fechaWhere('l.fecha_emision', 'la', $fechaDesde, $fechaHasta, $params);
            $wLa = $this->entidadWhere('l.id_proveedor', 'la', $idProveedor, $params);
            $dLa = $this->documentoWhere(["l.establecimiento || '-' || l.punto_emision || '-' || l.secuencial"], 'la', $documento, $params);
            $params[':emp9'] = $idEmpresa;
            $liqVigenteLa = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
            $pagadaAnterior = "
                UNION ALL

                -- LIQUIDACIONES PAGADAS EN EL SISTEMA ANTERIOR (ABONO por el saldo que les quedaba)
                SELECT l.fecha_emision::date, 'ABONO', -1, 'PAGO_SISTEMA_ANTERIOR',
                       CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial),
                       'Pagada en el sistema anterior',
                       GREATEST(0, l.importe_total
                           - COALESCE((SELECT SUM(ed.monto_pagado) FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                        WHERE ed.tipo_documento = 'LIQUIDACION' AND ed.id_referencia_documento = l.id
                                          AND ed.eliminado = false AND ec.eliminado = false AND ec.estado != 'anulado'), 0)
                           - COALESCE((SELECT SUM(r.total_retenido) FROM retencion_compra_cabecera r
                                        WHERE r.id_liquidacion = l.id AND r.eliminado = false
                                          AND UPPER(COALESCE(r.estado,'')) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')), 0)),
                       l.id, l.id_proveedor
                FROM liquidaciones_cabecera l
                WHERE l.id_empresa = :emp9 AND l.eliminado = false
                  AND {$liqVigenteLa}
                  AND " . \App\Helpers\LiquidacionPagoAnterior::flag('l') . "
                  AND (l.tipo_ambiente IS NULL OR l.tipo_ambiente = '{$amb}') {$wLa} {$fLa} {$dLa}";
        }

        // Todo comprobante que genera deuda (factura, nota de venta, doc. financiero, planilla…),
        // no solo '01': mismo criterio que Cuentas por Pagar y que el asiento de compra.
        $esCargo       = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
        $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado');
        $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        $nombreTipo    = \App\Helpers\TiposComprobanteCompra::sqlNombre('c.tipo_comprobante');

        return "
                -- COMPRAS (CARGO): facturas, notas de venta y demás comprobantes con deuda — solo el ambiente actual, como CxP
                SELECT c.fecha_emision::date AS fecha, 'CARGO'::text AS tipo_movimiento, 1 AS signo, 'COMPRA'::text AS origen,
                       CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero_documento,
                       ({$nombreTipo})::text AS detalle,
                       -- + valores de terceros (bomberos, tasa de basura de las planillas de luz/agua):
                       -- es lo que se paga y lo que suma Cuentas por Pagar; sin ellos, el pago completo
                       -- dejaba el saldo por debajo del real (o negativo)
                       c.importe_total + COALESCE(c.total_terceros, 0) AS monto, c.id AS id_orden,
                       {$eCompra} AS id_entidad
                FROM compras_cabecera c
                WHERE c.id_empresa = :emp1 AND c.eliminado = false
                  AND {$esCargo} AND {$compraVigente}
                  AND c.tipo_ambiente = '{$amb}' {$wCompra} {$fCompra} {$dCompra}

                UNION ALL

                -- LIQUIDACIONES DE COMPRA (CARGO)
                SELECT l.fecha_emision::date, 'CARGO', 1, 'LIQUIDACION',
                       CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial),
                       'Liquidación de Compra', l.importe_total, l.id, {$eLiquid}
                FROM liquidaciones_cabecera l
                WHERE l.id_empresa = :emp2 AND l.eliminado = false
                  AND {$liqVigente}
                  AND (l.tipo_ambiente IS NULL OR l.tipo_ambiente = '{$amb}') {$wLiquid} {$fLiquid} {$dLiquid}

                UNION ALL

                -- FACTURAS DEL PROVEEDOR DEL EXTERIOR (CARGO)
                SELECT COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date), 'CARGO', 1, 'IMPORTACION',
                       COALESCE(fe.numero_factura, ic.numero_importacion),
                       'Factura Proveedor Exterior', fe.monto_usd, fe.id, {$eImport}
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                WHERE ic.id_empresa = :emp3 AND fe.eliminado = false AND ic.eliminado = false
                  -- solo el ambiente del reporte, como Cuentas por Pagar (sin esto entraban las de pruebas)
                  AND ic.tipo_ambiente = '{$amb}' {$wImport} {$fImport} {$dImport}

                UNION ALL

                -- NOTAS DE DÉBITO RECIBIDAS (CARGO) — filas de compras_cabecera, tipo_comprobante '05'
                SELECT nd.fecha_emision::date, 'CARGO', 1, 'NOTA_DEBITO',
                       CONCAT(nd.establecimiento_prov,'-',nd.punto_emision_prov,'-',nd.secuencial_prov),
                       CONCAT('Nota de Débito (ref. ', nd.documento_modificado, ')'),
                       nd.importe_total, nd.id, {$eNd}
                FROM compras_cabecera nd
                WHERE nd.id_empresa = :emp4 AND nd.eliminado = false
                  AND nd.tipo_comprobante = '05'
                  AND (nd.tipo_ambiente IS NULL OR nd.tipo_ambiente = '{$amb}') {$wNd} {$fNd} {$dNd}

                UNION ALL

                -- SALDO INICIAL CXP (CARGO)
                SELECT s.fecha_emision::date, 'CARGO', 1, 'SALDO_INICIAL', s.nro_documento,
                       'Saldo Inicial', s.saldo_inicial, s.id, {$eSi}
                FROM saldos_iniciales_cxp s
                WHERE s.id_empresa = :emp5 AND s.eliminado = false {$wSi} {$fSi} {$dSi}

                UNION ALL

                -- PAGOS (ABONO) — atribuidos al proveedor del documento pagado (compra,
                -- liquidación, importación o saldo inicial); si no hay documento, al del egreso
                SELECT ec.fecha_emision::date, 'ABONO', -1, 'PAGO', ec.numero_egreso,
                       CASE WHEN COALESCE(ec.observaciones,'') <> '' THEN CONCAT('Pago - ', ec.observaciones) ELSE 'Pago' END,
                       ed.monto_pagado, ec.id, {$eEc}
                FROM egresos_detalle ed
                INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                LEFT JOIN compras_cabecera pc                ON ed.tipo_documento = 'COMPRA'        AND pc.id = ed.id_referencia_documento
                LEFT JOIN liquidaciones_cabecera pl          ON ed.tipo_documento = 'LIQUIDACION'   AND pl.id = ed.id_referencia_documento
                LEFT JOIN importaciones_factura_exterior pf  ON ed.tipo_documento = 'IMPORTACION'   AND pf.id = ed.id_referencia_documento
                LEFT JOIN saldos_iniciales_cxp ps            ON ed.tipo_documento = 'SALDO_INICIAL' AND ps.id = ed.id_referencia_documento
                WHERE ec.id_empresa = :emp6 AND ec.eliminado = false AND ec.estado != 'anulado'
                  AND COALESCE(ed.eliminado, false) = false
                  AND ed.tipo_documento IN ('COMPRA','LIQUIDACION','IMPORTACION','SALDO_INICIAL')
                  AND COALESCE(ed.monto_pagado, 0) <> 0
                  -- el documento pagado debe ser del ambiente actual (si no, su cargo tampoco está)
                  AND (pc.id IS NULL OR pc.tipo_ambiente = '{$amb}')
                  AND (pl.id IS NULL OR pl.tipo_ambiente IS NULL OR pl.tipo_ambiente = '{$amb}') {$wEc} {$fEc} {$dEc}

                UNION ALL

                -- RETENCIONES DE COMPRA (ABONO) — atribuidas al proveedor de la compra/liquidación
                -- retenida; si no hay enlace, al de la retención
                SELECT r.fecha_emision::date, 'ABONO', -1, 'RETENCION',
                       CONCAT(r.establecimiento,'-',r.punto_emision,'-',r.secuencial),
                       'Retención', COALESCE(r.total_retenido, 0), r.id, {$eR}
                FROM retencion_compra_cabecera r
                LEFT JOIN compras_cabecera rc       ON rc.id = r.id_compra
                LEFT JOIN liquidaciones_cabecera rl ON rl.id = r.id_liquidacion
                WHERE r.id_empresa = :emp7 AND r.eliminado = false
                  AND UPPER(COALESCE(r.estado,'')) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                  AND (r.tipo_ambiente IS NULL OR r.tipo_ambiente = '{$amb}')
                  AND (rc.id IS NULL OR rc.tipo_ambiente = '{$amb}')
                  AND (rl.id IS NULL OR rl.tipo_ambiente IS NULL OR rl.tipo_ambiente = '{$amb}') {$wR} {$fR} {$dR}

                UNION ALL

                -- NOTAS DE CRÉDITO RECIBIDAS (ABONO) — filas de compras_cabecera, tipo_comprobante '04'
                SELECT nc.fecha_emision::date, 'ABONO', -1, 'NOTA_CREDITO',
                       CONCAT(nc.establecimiento_prov,'-',nc.punto_emision_prov,'-',nc.secuencial_prov),
                       CONCAT('Nota de Crédito (ref. ', nc.documento_modificado, ')'),
                       nc.importe_total, nc.id, {$eNc}
                FROM compras_cabecera nc
                WHERE nc.id_empresa = :emp8 AND nc.eliminado = false
                  AND nc.tipo_comprobante = '04'
                  AND (nc.tipo_ambiente IS NULL OR nc.tipo_ambiente = '{$amb}') {$wNc} {$fNc} {$dNc}
                {$pagadaAnterior}
        ";
    }

    /**
     * Movimientos cronológicos de un proveedor: CARGO (factura/liquidación/
     * importación/ND recibida/saldo inicial) y ABONO (pago/retención/NC
     * recibida).
     */
    public function getMovimientosProveedor(int $idEmpresa, int|array $idProveedor, ?string $fechaDesde, ?string $fechaHasta, ?string $documento = null): array
    {
        $params = [];
        $union  = $this->unionProveedor($idEmpresa, $idProveedor, $fechaDesde, $fechaHasta, $params, $documento);

        $sql = "SELECT fecha, tipo_movimiento, signo, origen, numero_documento, detalle, monto, id_orden
                FROM ( {$union} ) mov
                ORDER BY fecha ASC, signo DESC, id_orden ASC";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSaldoAnteriorProveedor(int $idEmpresa, int|array $idProveedor, string $fechaDesde, ?string $documento = null): float
    {
        $hasta = date('Y-m-d', strtotime($fechaDesde . ' -1 day'));
        return $this->sumarSaldo($this->getMovimientosProveedor($idEmpresa, $idProveedor, null, $hasta, $documento));
    }

    /**
     * ¿El proveedor tiene algún movimiento en cartera? Misma unión que
     * getMovimientosProveedor() (sin rango de fechas) envuelta en EXISTS, que corta en la
     * primera fila: la ficha lo usa para no pintar la pestaña "Estado de cuenta" vacía.
     */
    public function tieneMovimientosProveedor(int $idEmpresa, int|array $idProveedor): bool
    {
        $params = [];
        $union  = $this->unionProveedor($idEmpresa, $idProveedor, null, null, $params);

        $st = $this->db->prepare("SELECT EXISTS (SELECT 1 FROM ( {$union} ) mov) AS hay");
        $st->execute($params);
        return (bool) $st->fetchColumn();
    }

    /**
     * Proveedores de la empresa cuyo saldo acumulado (a la fecha de corte, o
     * a hoy si no se indica) es mayor a cero. Espejo de
     * getClientesConSaldoPendiente(), con las mismas ramas que el estado de
     * cuenta individual.
     */
    public function getProveedoresConSaldoPendiente(int $idEmpresa, ?string $fechaHasta): array
    {
        $params = [];
        $union  = $this->unionProveedor($idEmpresa, null, null, $fechaHasta, $params);
        $params[':emp_prov'] = $idEmpresa;

        $sql = "
            SELECT prov.id, prov.razon_social AS nombre, prov.identificacion
            FROM (
                SELECT id_entidad, SUM(signo * monto) AS saldo
                FROM ( {$union} ) mov
                GROUP BY id_entidad
                HAVING SUM(signo * monto) > 0.005
            ) agg
            JOIN proveedores prov ON prov.id = agg.id_entidad
            WHERE prov.id_empresa = :emp_prov AND prov.eliminado = false
            ORDER BY prov.razon_social ASC, LENGTH(COALESCE(prov.identificacion, '')) DESC
        ";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        // Una fila por proveedor real: si el mismo contribuyente tiene dos fichas (cédula y
        // RUC) se devuelve solo la del RUC, y el estado de cuenta la expande a las dos.
        return $this->unaFilaPorTercero($st->fetchAll(PDO::FETCH_ASSOC));
    }

    // ─────────────────────────────────────────────────────────────────────
    // ESTADOS DE CUENTA POR LOTE (Reporte de Cartera)
    // ─────────────────────────────────────────────────────────────────────

    /** Con más fichas que estas no se filtra por entidad en el SQL (ver getEstadosCuenta()). */
    private const MAX_ENTIDADES_EN_SQL = 300;

    /**
     * Movimientos del período y saldo anterior de VARIOS terceros en UNA sola consulta.
     *
     * POR QUÉ: el reporte pedía getMovimientos*() y getSaldoAnterior*() una vez por cada
     * cliente/proveedor, y cada una de esas consultas recorre los cobros/pagos y las
     * retenciones de TODA la empresa (su tercero sale de un COALESCE sobre el documento
     * cancelado, que no puede usar índice) y, del lado cliente, vuelve a armar el número
     * de todas las ventas (CTE ventas_numeradas). Con "Todos" eran 2 × N consultas
     * pesadas; aquí es una, y el saldo anterior sale del mismo recorrido.
     *
     * La unión se calcula sin fecha inicial y se materializa una vez: lo anterior a
     * $fechaDesde se suma por entidad (saldo anterior) y el resto es el detalle. Las
     * ramas, la atribución y el orden son los de getMovimientos*(), así que el resultado
     * es el mismo.
     *
     * Con muchas fichas (opción "Todos") no se filtra por entidad en el SQL —serían
     * miles de parámetros por rama— y las filas ajenas se descartan al leer.
     *
     * @param  int[] $ids Fichas a incluir (ya expandidas a cédula + RUC).
     * @return array<int, array{saldo_anterior: float, movimientos: array<int, array<string, mixed>>}>
     *         por id de ficha; las fichas sin movimientos no aparecen.
     */
    public function getEstadosCuenta(int $idEmpresa, string $tipo, array $ids, ?string $fechaDesde, ?string $fechaHasta, ?string $documento = null, ?int $idVendedor = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $filtroSql = count($ids) <= self::MAX_ENTIDADES_EN_SQL ? $ids : null;

        $params = [];
        if (strtoupper($tipo) === 'PROVEEDOR') {
            $ctes  = '';
            $union = $this->unionProveedor($idEmpresa, $filtroSql, null, $fechaHasta, $params, $documento);
        } else {
            $ctes  = $this->ctesCliente($idEmpresa, $params) . ',';
            $union = $this->unionCliente($idEmpresa, $filtroSql, null, $fechaHasta, $params, $documento, $idVendedor);
        }

        $cols = 'id_entidad, fecha, tipo_movimiento, signo, origen, numero_documento, detalle, monto, id_orden';
        if ($fechaDesde) {
            $params[':desde_det'] = $fechaDesde;
            $params[':desde_ant'] = $fechaDesde;
            $sql = "WITH {$ctes} mov AS MATERIALIZED ( {$union} )
                    SELECT 0 AS es_anterior, {$cols}
                    FROM mov WHERE fecha >= :desde_det
                    UNION ALL
                    SELECT 1, id_entidad, NULL::date, NULL::text, 0, NULL::text, NULL::text, NULL::text,
                           SUM(signo * monto), 0
                    FROM mov WHERE fecha < :desde_ant
                    GROUP BY id_entidad
                    ORDER BY 1 DESC, fecha ASC, signo DESC, id_orden ASC";
        } else {
            $sql = "WITH {$ctes} mov AS ( {$union} )
                    SELECT 0 AS es_anterior, {$cols}
                    FROM mov
                    ORDER BY fecha ASC, signo DESC, id_orden ASC";
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);

        $solo = array_flip($ids);
        $out  = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $id = (int) $r['id_entidad'];
            if (!isset($solo[$id])) {
                continue;
            }
            $out[$id] ??= ['saldo_anterior' => 0.0, 'movimientos' => []];
            if ((int) $r['es_anterior'] === 1) {
                $out[$id]['saldo_anterior'] += (float) $r['monto'];
                continue;
            }
            unset($r['es_anterior'], $r['id_entidad']);
            $out[$id]['movimientos'][] = $r;
        }
        return $out;
    }

    /**
     * Datos de cabecera de varias fichas en una consulta: id => [id, nombre,
     * identificacion, email, telefono]. Las eliminadas o de otra empresa no vienen.
     *
     * @param  int[] $ids
     * @return array<int, array<string, mixed>>
     */
    public function getEntidadesPorIds(int $idEmpresa, string $tipo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        [$tabla, $nombre] = strtoupper($tipo) === 'PROVEEDOR' ? ['proveedores', 'razon_social'] : ['clientes', 'nombre'];
        $out = [];
        foreach (array_chunk($ids, 5000) as $lote) {
            $st = $this->db->prepare(
                "SELECT id, {$nombre} AS nombre, identificacion, COALESCE(email,'') AS email, COALESCE(telefono,'') AS telefono
                 FROM {$tabla}
                 WHERE id IN {$this->sqlInTercero($lote)} AND id_empresa = :id_empresa AND eliminado = false"
            );
            $st->execute([':id_empresa' => $idEmpresa]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $out[(int) $fila['id']] = $fila;
            }
        }
        return $out;
    }

    /**
     * Para cada ficha recibida, todas las que son el MISMO tercero (ella incluida): lo
     * mismo que expandirEntidades() ficha por ficha, resuelto en dos consultas para todo
     * el lote. Se compara la identificación tal cual está guardada (índice
     * uk_{tabla}_empresa_identificacion) y se agrupa en PHP por su clave base.
     *
     * @param  int[] $ids
     * @return array<int, int[]> id recibido => ids de su grupo
     */
    public function gruposDeEntidades(int $idEmpresa, string $tipo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $tabla = strtoupper($tipo) === 'PROVEEDOR' ? 'proveedores' : 'clientes';

        // Clave base de cada ficha pedida ('' = sin identificación: solo cruza consigo misma).
        $base = [];
        foreach (array_chunk($ids, 5000) as $lote) {
            $st = $this->db->query("SELECT id, identificacion FROM {$tabla} WHERE id IN {$this->sqlInTercero($lote)}");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $base[(int) $f['id']] = \App\Helpers\IdentificacionTercero::claveBase($f['identificacion']);
            }
        }

        // Fichas vigentes de la empresa con alguna de esas identificaciones (cédula o RUC).
        $hermanas  = [];
        $variantes = \App\Helpers\IdentificacionTercero::variantesDeVarias(array_filter($base, static fn (string $b): bool => $b !== ''));
        foreach (array_chunk($variantes, 5000) as $lote) {
            $params = [':id_empresa' => $idEmpresa];
            $ph     = [];
            foreach ($lote as $i => $v) {
                $ph[] = ":v{$i}";
                $params[":v{$i}"] = $v;
            }
            $st = $this->db->prepare("SELECT id, identificacion FROM {$tabla}
                                      WHERE id_empresa = :id_empresa AND eliminado = false
                                        AND identificacion IN (" . implode(',', $ph) . ")");
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $hermanas[\App\Helpers\IdentificacionTercero::claveBase($f['identificacion'])][] = (int) $f['id'];
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $b = $base[$id] ?? '';
            $out[$id] = array_values(array_unique(array_merge([$id], $b !== '' ? ($hermanas[$b] ?? []) : [])));
        }
        return $out;
    }

    // ─────────────────────────────────────────────────────────────────────
    // DOCUMENTOS (CARGOS) DE LAS ENTIDADES SELECCIONADAS — para el filtro
    // "Documento" del reporte
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Documentos que generan deuda (los mismos CARGOS del estado de cuenta)
     * de los clientes o proveedores indicados, para el buscador del filtro
     * por documento. $ids vacío = sin filtro de entidad (modo "Todos").
     * Devuelve: origen, numero, fecha, total, id_entidad, nombre_entidad.
     */
    /**
     * Todas las fichas que son el MISMO tercero que las recibidas: el contribuyente
     * registrado dos veces, una con la cédula y otra con el RUC (esa cédula + '001').
     * El estado de cuenta se arma sobre el conjunto para que no salga partido en dos.
     *
     * @param  int[] $ids
     * @return int[]
     */
    public function expandirEntidades(int $idEmpresa, string $tipo, array $ids): array
    {
        $tabla = strtoupper($tipo) === 'PROVEEDOR' ? 'proveedores' : 'clientes';
        return $this->expandirTerceroPorIdentificacion($tabla, $ids, [$idEmpresa]);
    }

    public function getDocumentosEntidad(int $idEmpresa, string $tipo, array $ids, string $q, int $limite = 20): array
    {
        $amb    = $this->ambienteEmpresa($idEmpresa);
        $ids    = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $params = [];

        // IN (...) con placeholders propios por rama (no repetir nombres)
        $in = static function (string $col, string $suffix) use ($ids, &$params): string {
            if (empty($ids)) return '';
            $ph = [];
            foreach ($ids as $i => $id) { $k = ":e_{$suffix}_{$i}"; $ph[] = $k; $params[$k] = $id; }
            return " AND {$col} IN (" . implode(',', $ph) . ")";
        };

        if ($tipo === 'PROVEEDOR') {
            $esCargo       = \App\Helpers\TiposComprobanteCompra::sqlEsCargo('c.tipo_comprobante');
            $compraVigente = \App\Helpers\TiposComprobanteCompra::sqlCompraVigente('c.estado');
            $liqVigente    = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
            $params += [':emp1' => $idEmpresa, ':emp2' => $idEmpresa, ':emp3' => $idEmpresa, ':emp4' => $idEmpresa, ':emp_n' => $idEmpresa];
            $union = "
                SELECT 'COMPRA'::text AS origen,
                       (c.establecimiento_prov || '-' || c.punto_emision_prov || '-' || c.secuencial_prov) AS numero,
                       c.fecha_emision::date AS fecha, c.importe_total AS total, c.id_proveedor AS id_entidad
                FROM compras_cabecera c
                WHERE c.id_empresa = :emp1 AND c.eliminado = false AND {$esCargo} AND {$compraVigente}
                  AND c.tipo_ambiente = '{$amb}' {$in('c.id_proveedor', 'c')}
                UNION ALL
                SELECT 'LIQUIDACION', (l.establecimiento || '-' || l.punto_emision || '-' || l.secuencial),
                       l.fecha_emision::date, l.importe_total, l.id_proveedor
                FROM liquidaciones_cabecera l
                WHERE l.id_empresa = :emp2 AND l.eliminado = false
                  AND {$liqVigente}
                  AND (l.tipo_ambiente IS NULL OR l.tipo_ambiente = '{$amb}') {$in('l.id_proveedor', 'l')}
                UNION ALL
                SELECT 'IMPORTACION', COALESCE(fe.numero_factura, ic.numero_importacion),
                       COALESCE(fe.fecha_factura, ic.fecha_nacionalizacion, ic.created_at::date), fe.monto_usd, fe.id_proveedor
                FROM importaciones_factura_exterior fe
                JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                WHERE ic.id_empresa = :emp3 AND fe.eliminado = false AND ic.eliminado = false {$in('fe.id_proveedor', 'fe')}
                UNION ALL
                SELECT 'SALDO_INICIAL', s.nro_documento, s.fecha_emision::date, s.saldo_inicial, s.id_proveedor
                FROM saldos_iniciales_cxp s
                WHERE s.id_empresa = :emp4 AND s.eliminado = false {$in('s.id_proveedor', 'si')}
            ";
            $joinNombre = "LEFT JOIN proveedores ent ON ent.id = d.id_entidad AND ent.id_empresa = :emp_n";
            $nombre     = 'ent.razon_social';
        } else {
            $params += [':emp1' => $idEmpresa, ':emp2' => $idEmpresa, ':emp3' => $idEmpresa, ':emp_n' => $idEmpresa];
            $union = "
                SELECT 'FACTURA'::text AS origen,
                       (v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial) AS numero,
                       v.fecha_emision::date AS fecha, v.importe_total AS total, v.id_cliente AS id_entidad
                FROM ventas_cabecera v
                WHERE v.id_empresa = :emp1 AND v.eliminado = false
                  AND v.estado IN ('autorizado','autorizada') AND v.tipo_ambiente = '{$amb}' {$in('v.id_cliente', 'v')}
                UNION ALL
                SELECT 'RECIBO', (v.establecimiento || '-' || v.punto_emision || '-' || v.secuencial),
                       v.fecha_emision::date, v.importe_total, v.id_cliente
                FROM recibos_venta_cabecera v
                WHERE v.id_empresa = :emp2 AND v.eliminado = false
                  AND v.estado NOT IN ('anulado','facturado')
                  AND (v.tipo_ambiente IS NULL OR v.tipo_ambiente = '{$amb}') {$in('v.id_cliente', 'rv')}
                UNION ALL
                SELECT 'SALDO_INICIAL', s.nro_documento, s.fecha_emision::date, s.saldo_inicial, s.id_cliente
                FROM saldos_iniciales_cxc s
                WHERE s.id_empresa = :emp3 AND s.eliminado = false {$in('s.id_cliente', 'si')}
            ";
            $joinNombre = "LEFT JOIN clientes ent ON ent.id = d.id_entidad AND ent.id_empresa = :emp_n";
            $nombre     = 'ent.nombre';
        }

        // Búsqueda: por texto del número y por número normalizado (ceros/guiones opcionales)
        $q = trim($q);
        $wq = '';
        if ($q !== '') {
            $params[':q_like'] = '%' . $q . '%';
            $wq = " AND (d.numero ILIKE :q_like";
            $digitos = preg_replace('/[^0-9]/', '', $q) ?? '';
            if ($digitos !== '') {
                $params[':q_norm'] = '%' . $digitos . '%';
                $wq .= " OR " . AbonosVentaSql::normalizar('d.numero') . " LIKE :q_norm";
            }
            $wq .= ")";
        }

        $limite = max(1, min(100, $limite));
        $sql = "SELECT d.origen, d.numero, d.fecha, d.total, d.id_entidad, COALESCE({$nombre}, '') AS nombre_entidad
                FROM ( {$union} ) d
                {$joinNombre}
                WHERE d.numero IS NOT NULL AND d.numero <> '' {$wq}
                ORDER BY d.fecha DESC, d.numero DESC
                LIMIT {$limite}";

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
