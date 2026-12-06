<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

/**
 * Acceso a datos (solo lectura) para la carga masiva de proveedores vía Excel.
 *
 * Precarga en pocas consultas los proveedores y los catálogos para validar miles
 * de filas sin una consulta por fila. La escritura la hace ProveedorService, para
 * conservar sus reglas, su transacción y su auditoría.
 */
class CargaProveedoresRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('proveedores');
    }

    /** ¿La BD ya tiene proveedores.id_punto_emision_retencion (2026-12-02c)? */
    public function tieneSerieRetencion(): bool
    {
        return $this->columnaExiste('proveedores', 'id_punto_emision_retencion');
    }

    /**
     * Proveedores vigentes de la empresa, en orden alfabético. Con $idUsuarioFiltro
     * solo los que creó ese usuario (§6).
     */
    public function getProveedores(int $idEmpresa, ?int $idUsuarioFiltro = null): array
    {
        $serie = $this->tieneSerieRetencion() ? 'p.id_punto_emision_retencion' : 'NULL::integer';

        $sql = "SELECT p.id, p.identificacion, p.tipo_id_proveedor, p.razon_social, p.nombre_comercial,
                       p.email, p.telefono, p.direccion, p.provincia, p.ciudad, p.tipo_empresa,
                       p.plazo, p.unidad_tiempo, p.relacionado, p.status,
                       p.id_banco, p.tipo_cta, p.numero_cta,
                       p.id_retencion_renta, p.id_retencion_iva, p.id_sustento_tributario,
                       p.id_forma_pago_predeterminada, p.tipo_operacion_bancaria_predeterminada,
                       p.monto_minimo_auto_pago, p.monto_maximo_auto_pago,
                       p.id_egreso_concepto_predeterminado, p.latitud, p.longitud,
                       {$serie} AS id_punto_emision_retencion,
                       p.created_by
                FROM proveedores p
                " . $this->getBaseWhere($idEmpresa, 'p', $idUsuarioFiltro) . "
                ORDER BY p.razon_social, p.id";

        $params = [':id_empresa' => $idEmpresa];
        if ($idUsuarioFiltro !== null) {
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }

        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Provincias (catálogo global), en orden alfabético. */
    public function getProvincias(): array
    {
        $st = $this->db->query("SELECT codigo, nombre FROM provincia ORDER BY nombre");
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Ciudades (catálogo global) con su provincia. */
    public function getCiudades(): array
    {
        $st = $this->db->query(
            "SELECT c.codigo, c.cod_prov, c.nombre, p.nombre AS provincia
             FROM ciudad c
             LEFT JOIN provincia p ON p.codigo = c.cod_prov
             ORDER BY p.nombre, c.nombre"
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Tipos de empresa (catálogo global), activos e inactivos. */
    public function getTiposEmpresa(): array
    {
        $st = $this->db->query("SELECT id, nombre, status FROM tipo_empresa ORDER BY nombre");
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Bancos del Ecuador (catálogo global), activos e inactivos. */
    public function getBancos(): array
    {
        $st = $this->db->query(
            "SELECT id, nombre_banco AS nombre, status FROM bancos_ecuador ORDER BY nombre_banco, id"
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Retenciones del SRI de renta e IVA (catálogo global), activas e inactivas. */
    public function getRetenciones(): array
    {
        $st = $this->db->query(
            "SELECT id, TRIM(codigo_ret) AS codigo, porcentaje_ret AS porcentaje,
                    concepto_ret AS concepto, UPPER(TRIM(impuesto_ret)) AS impuesto, status
             FROM retenciones_sri
             WHERE UPPER(TRIM(impuesto_ret)) IN ('RENTA', 'IVA')
             ORDER BY codigo_ret, id"
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Sustentos tributarios (catálogo global), activos e inactivos. */
    public function getSustentos(): array
    {
        $st = $this->db->query(
            "SELECT id, TRIM(codigo) AS codigo, nombre, status FROM sustento_tributario ORDER BY codigo, id"
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Datos de la empresa para rotular la plantilla. */
    public function getEmpresa(int $idEmpresa): ?array
    {
        $sql = "SELECT id, COALESCE(NULLIF(nombre_comercial, ''), nombre) AS nombre, ruc
                FROM empresas WHERE id = :id LIMIT 1";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
