<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class CajaSesionRepository extends BaseRepository
{
    protected string $table = 'caja_sesiones';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function getAbiertaPorPuntoEmision(int $idEmpresa, int $idPuntoEmision): ?array
    {
        // El punto de emisión (código y establecimiento) viaja con el turno: el
        // salón puede tener varios y el mesero necesita ver por cuál trabaja.
        $sql = "SELECT cs.*, u.nombre AS cajero_nombre,
                       pe.codigo_punto, pe.id_establecimiento,
                       est.codigo AS codigo_establecimiento
                FROM {$this->table} cs
                LEFT JOIN usuarios u ON u.id = cs.id_usuario
                LEFT JOIN empresa_punto_emision pe ON pe.id = cs.id_punto_emision
                LEFT JOIN empresa_establecimiento est ON est.id = pe.id_establecimiento
                WHERE cs.id_empresa = :id_empresa
                  AND cs.id_punto_emision = :id_punto_emision
                  AND cs.estado = 'abierta'
                  AND cs.eliminado = false
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => $idEmpresa,
            ':id_punto_emision' => $idPuntoEmision,
        ]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Cualquier turno abierto de la empresa, sin importar el punto de emisión
     * — usado por el portal público QR (el cliente que escanea no elige punto
     * de emisión, solo necesita que el restaurante esté operando) y como último
     * recurso al cobrar comandas antiguas que quedaron sin turno.
     *
     * NO es la vía del salón: ahí cada usuario elige su punto de emisión al
     * abrir el turno en Cajas y la comanda se ata a ESE turno (ver
     * ComandasController::abrirAjax). Una empresa puede tener varios puntos
     * abiertos a la vez, así que aquí el orden es explícito —el turno abierto
     * más reciente— y no lo que devuelva el motor: sin ORDER BY, dos llamadas
     * seguidas podían resolver puntos de emisión distintos.
     */
    public function getAbiertaPorEmpresa(int $idEmpresa): ?array
    {
        $sql = "SELECT cs.*, u.nombre AS cajero_nombre,
                       pe.codigo_punto, pe.id_establecimiento,
                       est.codigo AS codigo_establecimiento
                FROM {$this->table} cs
                LEFT JOIN usuarios u ON u.id = cs.id_usuario
                LEFT JOIN empresa_punto_emision pe ON pe.id = cs.id_punto_emision
                LEFT JOIN empresa_establecimiento est ON est.id = pe.id_establecimiento
                WHERE cs.id_empresa = :id_empresa
                  AND cs.estado = 'abierta'
                  AND cs.eliminado = false
                ORDER BY cs.fecha_apertura DESC, cs.id DESC
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * El turno con el nombre de quien lo abrió (`cajero_nombre`), para el correo
     * del cierre. Aparte de findById() a propósito: ese es el que alimenta el
     * "antes" de log_sistema, y sumarle una columna de otra tabla haría aparecer
     * un campo que no es de caja_sesiones en la auditoría.
     */
    public function findConCajero(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT cs.*, u.nombre AS cajero_nombre
                FROM {$this->table} cs
                LEFT JOIN usuarios u ON u.id = cs.id_usuario
                WHERE cs.id = :id
                  AND cs.id_empresa = :id_empresa
                  AND cs.eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * ¿Ese turno existe, sigue abierto y es de esta empresa? Lo usa quien recibe
     * un id_caja_sesion de afuera (abrir comanda) antes de atarle un documento:
     * de ese turno sale el punto de emisión con el que se factura.
     */
    public function esAbiertaDeEmpresa(int $id, int $idEmpresa): bool
    {
        $sql = "SELECT 1 FROM {$this->table}
                WHERE id = :id
                  AND id_empresa = :id_empresa
                  AND estado = 'abierta'
                  AND eliminado = false
                LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
                    id_empresa, id_punto_emision, id_usuario, fondo_inicial,
                    estado, created_by, eliminado
                ) VALUES (
                    :id_empresa, :id_punto_emision, :id_usuario, :fondo_inicial,
                    'abierta', :created_by, false
                )";
        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa' => $data['id_empresa'],
            ':id_punto_emision' => $data['id_punto_emision'],
            ':id_usuario' => $data['id_usuario'],
            ':fondo_inicial' => $data['fondo_inicial'],
            ':created_by' => $data['created_by'],
        ]);
        return (int) $this->lastInsertId();
    }

    /**
     * Efectivo cobrado durante el turno (Facturas + Recibos del POS enlazados
     * a esta sesión, forma_pago = '01' = efectivo). Es la base del arqueo:
     * monto_esperado = fondo_inicial + este valor. Protegido: si la columna
     * id_caja_sesion aún no existe (migración pendiente), devuelve 0 en vez
     * de romper el cierre de caja.
     */
    public function getEfectivoCobradoEnTurno(int $idCajaSesion): float
    {
        try {
            $stF = $this->db->prepare(
                "SELECT COALESCE(SUM(vp.total), 0)
                 FROM ventas_pagos vp
                 JOIN ventas_cabecera v ON v.id = vp.id_venta
                 WHERE v.id_caja_sesion = :id AND v.eliminado = false
                   AND v.estado != 'anulado' AND vp.forma_pago = '01'"
            );
            $stF->execute([':id' => $idCajaSesion]);
            $totalFacturas = (float) $stF->fetchColumn();

            $stR = $this->db->prepare(
                "SELECT COALESCE(SUM(rp.total), 0)
                 FROM recibos_venta_pagos rp
                 JOIN recibos_venta_cabecera r ON r.id = rp.id_recibo
                 WHERE r.id_caja_sesion = :id AND r.eliminado = false
                   AND r.estado != 'anulado' AND rp.forma_pago = '01'"
            );
            $stR->execute([':id' => $idCajaSesion]);
            $totalRecibos = (float) $stR->fetchColumn();

            return round($totalFacturas + $totalRecibos, 2);
        } catch (\Throwable $e) {
            error_log('[CajaSesion] No se pudo calcular el efectivo cobrado del turno (¿migración id_caja_sesion pendiente?): ' . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Cobros del turno agrupados por forma de pago de la empresa (Efectivo, un
     * banco, Payphone…), que es lo que eligió quien cobró.
     *
     * El documento NO guarda esa forma —en `forma_pago` lleva el código SRI—,
     * así que se llega por el Ingreso que generó cada cobro. Va como
     * LEFT JOIN LATERAL ... LIMIT 1 y no como JOIN llano: un ingreso puede tener
     * varias filas de pago y un documento varios ingresos (cobros parciales), y
     * un JOIN duplicaría los importes del arqueo.
     *
     * Los documentos sin Ingreso registrado caen en "Sin forma de pago
     * registrada": no se pierden del total, pero se ven aparte porque son los
     * que hay que corregir en el módulo Ingresos.
     *
     * @return list<array{id_forma_pago:int, nombre:string, tipo:string, documentos:int, total:float}>
     */
    public function getCobrosPorFormaPagoEnTurno(int $idCajaSesion): array
    {
        $sql = "
            SELECT COALESCE(fp.id, 0)                                  AS id_forma_pago,
                   COALESCE(fp.nombre, 'Sin forma de pago registrada') AS nombre,
                   COALESCE(fp.tipo, '')                               AS tipo,
                   COUNT(*)                                            AS documentos,
                   COALESCE(SUM(t.total), 0)                           AS total
            FROM (
                SELECT v.id AS id_doc, 'FACTURA' AS tipo_doc, v.importe_total AS total
                  FROM ventas_cabecera v
                 WHERE v.id_caja_sesion = :id1 AND v.eliminado = false AND v.estado <> 'anulado'
                UNION ALL
                SELECT r.id, 'RECIBO', r.importe_total
                  FROM recibos_venta_cabecera r
                 WHERE r.id_caja_sesion = :id2 AND r.eliminado = false AND r.estado <> 'anulado'
            ) t
            LEFT JOIN LATERAL (
                SELECT ip.id_forma_cobro
                  FROM ingresos_detalle idet
                  JOIN ingresos_cabecera ic ON ic.id = idet.id_ingreso
                                           AND ic.eliminado = false
                                           AND ic.estado NOT IN ('anulado', 'en_revision')
                  JOIN ingresos_pagos ip ON ip.id_ingreso = ic.id
                 WHERE idet.id_referencia_documento = t.id_doc
                   AND idet.tipo_documento = t.tipo_doc
                 ORDER BY ic.id DESC, ip.id ASC
                 LIMIT 1
            ) f ON true
            LEFT JOIN empresa_formas_pago fp ON fp.id = f.id_forma_cobro
            GROUP BY COALESCE(fp.id, 0), COALESCE(fp.nombre, 'Sin forma de pago registrada'), COALESCE(fp.tipo, '')
            ORDER BY total DESC
        ";

        try {
            $st = $this->db->prepare($sql);
            $st->execute([':id1' => $idCajaSesion, ':id2' => $idCajaSesion]);
            return array_map(static fn(array $r): array => [
                'id_forma_pago' => (int) $r['id_forma_pago'],
                'nombre'        => (string) $r['nombre'],
                'tipo'          => (string) $r['tipo'],
                'documentos'    => (int) $r['documentos'],
                'total'         => round((float) $r['total'], 2),
            ], $st->fetchAll(PDO::FETCH_ASSOC));
        } catch (\Throwable $e) {
            // Mismo criterio defensivo que getEfectivoCobradoEnTurno(): si falta
            // alguna columna por una migración pendiente, el cierre sigue
            // funcionando sin el desglose en vez de romperse.
            error_log('[CajaSesion] No se pudo calcular el desglose por forma de pago del turno: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Propina generada en el turno: lo que se reparte al personal.
     *
     * Suma las DOS propinas que maneja el sistema, porque viajan en sitios
     * distintos del comprobante:
     *   · **Recargo por servicio** (el 10%): va en el campo `propina` del
     *     documento, que es el único que tiene el comprobante electrónico.
     *   · **Propina voluntaria** del cliente: como ese campo ya está ocupado,
     *     se emite como una LÍNEA más, con el producto configurado en el
     *     establecimiento (`id_producto_propina`).
     *
     * No se suma al total cobrado: ya está dentro de él. Es un "de lo cobrado,
     * esto es propina".
     */
    /** Suma de las dos (lo que se reparte al personal). */
    public function getPropinaDelTurno(int $idCajaSesion): float
    {
        $p = $this->getPropinasDelTurno($idCajaSesion);

        return round($p['servicio'] + $p['voluntaria'], 2);
    }

    /**
     * Lo que se reparte al personal, separado por origen: el **recargo por
     * servicio** (el 10% del local, que viaja en el campo `propina` del
     * comprobante) y la **propina voluntaria** (la que deja el cliente, que se
     * factura como una línea del producto configurado para ello). Son dos cosas
     * distintas para el cajero y para quien reparte, aunque las dos salgan del
     * mismo bolsillo del cliente.
     *
     * @return array{servicio: float, voluntaria: float}
     */
    public function getPropinasDelTurno(int $idCajaSesion): array
    {
        $servicio   = 0.0;
        $voluntaria = 0.0;

        // 1) Campo <propina> del comprobante (recargo por servicio).
        try {
            $st = $this->db->prepare(
                "SELECT COALESCE((SELECT SUM(v.propina) FROM ventas_cabecera v
                                   WHERE v.id_caja_sesion = :id1 AND v.eliminado = false
                                     AND v.estado <> 'anulado'), 0)
                      + COALESCE((SELECT SUM(r.propina) FROM recibos_venta_cabecera r
                                   WHERE r.id_caja_sesion = :id2 AND r.eliminado = false
                                     AND r.estado <> 'anulado'), 0)"
            );
            $st->execute([':id1' => $idCajaSesion, ':id2' => $idCajaSesion]);
            $servicio = (float) $st->fetchColumn();
        } catch (\Throwable $e) {
            error_log('[CajaSesion] No se pudo sumar el recargo por servicio del turno: ' . $e->getMessage());
        }

        // 2) Líneas de propina voluntaria. El producto se configura por
        //    establecimiento y la columna llegó después (comandas_propina_
        //    voluntaria.sql), así que solo se consulta si ya existe.
        try {
            if (!(new EmpresaRepository())->tieneColumnaProductoPropina()) {
                return ['servicio' => round($servicio, 2), 'voluntaria' => 0.0];
            }

            $st = $this->db->prepare(
                "SELECT COALESCE((SELECT SUM(vd.precio_total_sin_impuesto)
                                    FROM ventas_detalle vd
                                    JOIN ventas_cabecera v ON v.id = vd.id_venta
                                   WHERE v.id_caja_sesion = cs.id AND v.eliminado = false
                                     AND v.estado <> 'anulado' AND vd.id_producto = ee.id_producto_propina), 0)
                      + COALESCE((SELECT SUM(rd.precio_total_sin_impuesto)
                                    FROM recibos_venta_detalle rd
                                    JOIN recibos_venta_cabecera r ON r.id = rd.id_recibo
                                   WHERE r.id_caja_sesion = cs.id AND r.eliminado = false
                                     AND r.estado <> 'anulado' AND rd.id_producto = ee.id_producto_propina), 0)
                   FROM caja_sesiones cs
                   JOIN empresa_punto_emision pe ON pe.id = cs.id_punto_emision
                   JOIN empresa_establecimiento ee ON ee.id = pe.id_establecimiento
                  WHERE cs.id = :id AND ee.id_producto_propina IS NOT NULL"
            );
            $st->execute([':id' => $idCajaSesion]);
            $voluntaria = (float) ($st->fetchColumn() ?: 0);
        } catch (\Throwable $e) {
            error_log('[CajaSesion] No se pudo sumar la propina voluntaria del turno: ' . $e->getMessage());
        }

        return ['servicio' => round($servicio, 2), 'voluntaria' => round($voluntaria, 2)];
    }

    /**
     * Detalle de impuestos de los comprobantes del turno, para el correo del
     * cierre: mismo cálculo que la tirilla del Reporte Restaurante
     * (ReporteRestauranteRepository::getResumenImpuestos()), solo que los
     * comprobantes salen del turno y no de los filtros del reporte. Mismos
     * documentos que el arqueo: facturas y recibos del turno, sin anulados ni
     * eliminados.
     *
     * Una línea sin fila de IVA se cuenta como base 0%, igual que el RIDE: así
     * las bases siempre suman el subtotal.
     *
     * @return array{documentos:int, subtotal:float, servicio:float, total:float,
     *               impuestos: list<array{codigo_impuesto:string, codigo_porcentaje:string,
     *                                     tarifa:float, base:float, valor:float}>}
     */
    public function getResumenImpuestosDelTurno(int $idCajaSesion): array
    {
        $vacio = ['documentos' => 0, 'subtotal' => 0.0, 'servicio' => 0.0, 'total' => 0.0, 'impuestos' => []];

        $cte = "
            WITH docs AS (
                SELECT 'FACTURA' AS tipo, v.id, v.total_sin_impuestos, v.propina, v.importe_total
                  FROM ventas_cabecera v
                 WHERE v.id_caja_sesion = :id1 AND v.eliminado = false AND v.estado <> 'anulado'
                UNION ALL
                SELECT 'RECIBO', r.id, r.total_sin_impuestos, r.propina, r.importe_total
                  FROM recibos_venta_cabecera r
                 WHERE r.id_caja_sesion = :id2 AND r.eliminado = false AND r.estado <> 'anulado'
            )";
        $params = [':id1' => $idCajaSesion, ':id2' => $idCajaSesion];

        try {
            $st = $this->db->prepare($cte . "
                SELECT COUNT(*) AS documentos,
                       COALESCE(SUM(total_sin_impuestos), 0) AS subtotal,
                       COALESCE(SUM(propina), 0) AS servicio,
                       COALESCE(SUM(importe_total), 0) AS total
                FROM docs
            ");
            $st->execute($params);
            $tot = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            $st = $this->db->prepare($cte . ",
                impuestos AS (
                    SELECT vi.codigo_impuesto, vi.codigo_porcentaje, vi.tarifa, vi.base_imponible AS base, vi.valor
                      FROM docs d
                      JOIN ventas_detalle vd ON vd.id_venta = d.id
                      JOIN ventas_detalle_impuestos vi ON vi.id_venta_detalle = vd.id
                     WHERE d.tipo = 'FACTURA'
                    UNION ALL
                    SELECT '2', '0', 0, vd.precio_total_sin_impuesto, 0
                      FROM docs d
                      JOIN ventas_detalle vd ON vd.id_venta = d.id
                     WHERE d.tipo = 'FACTURA'
                       AND NOT EXISTS (SELECT 1 FROM ventas_detalle_impuestos vi
                                        WHERE vi.id_venta_detalle = vd.id AND TRIM(vi.codigo_impuesto) = '2')
                    UNION ALL
                    SELECT ri.codigo_impuesto, ri.codigo_porcentaje, ri.tarifa, ri.base_imponible, ri.valor
                      FROM docs d
                      JOIN recibos_venta_detalle rd ON rd.id_recibo = d.id
                      JOIN recibos_venta_detalle_impuestos ri ON ri.id_recibo_detalle = rd.id
                     WHERE d.tipo = 'RECIBO'
                    UNION ALL
                    SELECT '2', '0', 0, rd.precio_total_sin_impuesto, 0
                      FROM docs d
                      JOIN recibos_venta_detalle rd ON rd.id_recibo = d.id
                     WHERE d.tipo = 'RECIBO'
                       AND NOT EXISTS (SELECT 1 FROM recibos_venta_detalle_impuestos ri
                                        WHERE ri.id_recibo_detalle = rd.id AND TRIM(ri.codigo_impuesto) = '2')
                )
                SELECT TRIM(codigo_impuesto) AS codigo_impuesto,
                       TRIM(codigo_porcentaje) AS codigo_porcentaje,
                       COALESCE(tarifa, 0) AS tarifa,
                       COALESCE(SUM(base), 0) AS base,
                       COALESCE(SUM(valor), 0) AS valor
                FROM impuestos
                GROUP BY TRIM(codigo_impuesto), TRIM(codigo_porcentaje), COALESCE(tarifa, 0)
                ORDER BY 1, 3 DESC, 2
            ");
            $st->execute($params);
            $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            // Mismo criterio defensivo que el resto del arqueo: el correo sale
            // igual, solo sin este bloque.
            error_log('[CajaSesion] No se pudo calcular el detalle de impuestos del turno: ' . $e->getMessage());
            return $vacio;
        }

        return [
            'documentos' => (int) ($tot['documentos'] ?? 0),
            'subtotal'   => round((float) ($tot['subtotal'] ?? 0), 2),
            'servicio'   => round((float) ($tot['servicio'] ?? 0), 2),
            'total'      => round((float) ($tot['total'] ?? 0), 2),
            'impuestos'  => array_map(static fn(array $r): array => [
                'codigo_impuesto'   => (string) $r['codigo_impuesto'],
                'codigo_porcentaje' => (string) $r['codigo_porcentaje'],
                'tarifa'            => (float) $r['tarifa'],
                'base'              => round((float) $r['base'], 2),
                'valor'             => round((float) $r['valor'], 2),
            ], $filas),
        ];
    }

    public function cerrar(int $id, int $idEmpresa, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET
                    estado = 'cerrada',
                    fecha_cierre = CURRENT_TIMESTAMP,
                    monto_esperado = :monto_esperado,
                    monto_contado = :monto_contado,
                    diferencia = :diferencia,
                    observaciones_cierre = :observaciones_cierre,
                    updated_by = :updated_by,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false AND estado = 'abierta'";
        $st = $this->db->prepare($sql);
        return $st->execute([
            ':monto_esperado' => $data['monto_esperado'],
            ':monto_contado' => $data['monto_contado'],
            ':diferencia' => $data['diferencia'],
            ':observaciones_cierre' => $data['observaciones_cierre'],
            ':updated_by' => $data['updated_by'],
            ':id' => $id,
            ':id_empresa' => $idEmpresa,
        ]);
    }
}
