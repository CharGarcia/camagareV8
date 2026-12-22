<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\FacturaVentaRepository;
use App\Rules\modulos\FacturaVentaRules;
use App\Services\LogSistemaService;
use App\Services\modulos\FacturaVentaService;

/**
 * Factura de venta para la anulación en el SRI (fase 1).
 *
 * El portal exige que los datos sean «iguales a la información consignada en el
 * comprobante electrónico», por eso la identificación y el correo se toman del XML
 * guardado en ventas_cabecera.detalle_xml y solo si falta, de la ficha del cliente.
 * Del correo se envía SOLO el primero (Correos::primero()).
 */
final class FacturaVentaAnulable implements DocumentoAnulableSri
{
    private FacturaVentaRepository $repository;
    private FacturaVentaService $service;

    public function __construct(?FacturaVentaRepository $repository = null, ?FacturaVentaService $service = null)
    {
        $this->repository = $repository ?? new FacturaVentaRepository();
        $this->service = $service ?? new FacturaVentaService($this->repository, new FacturaVentaRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'factura_venta';
    }

    public function rutaModulo(): string
    {
        return 'modulos/factura-venta';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id);
        if (!$cab || (int) $cab['id_empresa'] !== $idEmpresa) {
            return null;
        }
        $xml = self::datosDelXml((string) ($cab['detalle_xml'] ?? '')); // getPorId trae v.*
        unset($cab['detalle_xml']);

        $fechaAut = $cab['fecha_autorizacion'] ?? null;
        $fechaAut = $fechaAut ? substr((string) $fechaAut, 0, 10) : ($xml['fecha_autorizacion'] ?? null);

        return [
            'id'                      => $id,
            'estado'                  => (string) ($cab['estado'] ?? ''),
            'tipo_ambiente'           => (string) ($cab['tipo_ambiente'] ?? ''),
            'created_by'              => (int) ($cab['created_by'] ?? 0),
            'id_usuario'              => (int) ($cab['id_usuario'] ?? 0),
            'fecha_emision'           => (string) ($cab['fecha_emision'] ?? ''),
            'numero'                  => trim((string) ($cab['establecimiento'] ?? '') . '-' . ($cab['punto_emision'] ?? '') . '-' . ($cab['secuencial'] ?? ''), '-'),
            'clave_acceso'            => trim((string) ($cab['clave_acceso'] ?? '')),
            'tipo_comprobante'        => '01',
            'tipo_texto'              => 'Factura',
            'fecha_autorizacion'      => $fechaAut,
            'identificacion_receptor' => $xml['identificacion'] ?? trim((string) ($cab['cliente_ruc'] ?? '')),
            'correo_receptor'         => Correos::primero($xml['correo'] ?? null) ?? Correos::primero($cab['cliente_email'] ?? null),
            '_cabecera'               => $cab,
        ];
    }

    public function validar(array $datos, int $idEmpresa): void
    {
        $this->service->validarAnulableEnSri($datos['_cabecera'], $idEmpresa);
    }

    public function anularEnSistema(int $id, int $idEmpresa, int $idUsuario, int $idAnulacionSri): void
    {
        // esSuperAdmin=false: dentro de las reglas del SRI (ya validadas), sin excepción.
        $this->service->anular($id, $idEmpresa, $idUsuario, true, null, false, $idAnulacionSri);
    }

    /** Compatibilidad: el lector vive en XmlComprobanteSri (común a todos los comprobantes). */
    public static function datosDelXml(string $xml): array
    {
        return XmlComprobanteSri::datos($xml);
    }
}
